<?php

namespace Tests\Feature;

use App\Enums\LaporanExternalKategori;
use App\Jobs\GenerateLaporanFinalJob;
use App\Jobs\ReleaseLaporanFinalPdfJob;
use App\Livewire\LaporanFinal\LaporanFinalIndex;
use App\Models\DataKapal;
use App\Models\LaporanBulanan;
use App\Models\LaporanExternal;
use App\Models\LaporanFinal;
use App\Models\LaporanHarian;
use App\Models\LaporanMingguan;
use App\Models\LaporanNc;
use App\Models\ProyekFolder;
use App\Models\User;
use App\Services\LaporanDocumentService;
use App\Services\LaporanFinalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LaporanFinalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return User::firstOrFail();
    }

    private function folder(): ProyekFolder
    {
        return ProyekFolder::firstOrFail();
    }

    private function dataKapal(): DataKapal
    {
        return DataKapal::firstOrFail();
    }

    #[Test]
    public function test_halaman_final_render_dan_menampilkan_info_folder(): void
    {
        $dk = $this->dataKapal();

        Livewire::actingAs($this->admin())
            ->test(LaporanFinalIndex::class, ['dataKapal' => $dk])
            ->assertOk()
            ->assertSee('Laporan Final')
            ->assertSee($dk->proyekFolder->name)
            ->assertSee('Final');
    }

    #[Test]
    public function test_route_final_mengarah_ke_halaman_yang_sama_untuk_semua_kapal_dalam_folder(): void
    {
        $folder = $this->folder();
        $kapals = $folder->dataKapal()->limit(2)->get();
        if ($kapals->count() < 2) {
            $kapals->push(DataKapal::create([
                'nama' => 'Kapal Kedua', 'proyek_folder_id' => $folder->id,
            ]));
        }

        $finals = $kapals->map(
            fn (DataKapal $dk) => app(LaporanFinalService::class)->resolveFinal($dk->proyekFolder)
        );

        $this->assertSame(1, $finals->unique('id')->count());
        $this->assertSame(1, LaporanFinal::count());
    }

    #[Test]
    public function test_tab_final_tersedia_di_ketiga_index_laporan(): void
    {
        $dk = $this->dataKapal();
        $admin = $this->admin();

        foreach (['laporan-harian.index', 'laporan-mingguan.index', 'laporan-bulanan.index'] as $route) {
            $this->actingAs($admin)
                ->get(route($route, $dk))
                ->assertOk()
                ->assertSee(route('laporan-final.index', $dk), false);
        }
    }

    #[Test]
    public function test_job_generate_menghasilkan_dokumen_dan_placeholder_terisi(): void
    {
        $storage = storage_path();
        $isolatedStorage = sys_get_temp_dir().'/final-word-'.bin2hex(random_bytes(8));
        mkdir($isolatedStorage.'/app/private/templates/laporan-final', 0755, true);
        copy(
            base_path('storage/app/private/templates/laporan-final/template-laporan-final.docx'),
            $isolatedStorage.'/app/private/templates/laporan-final/template-laporan-final.docx'
        );
        app()->useStoragePath($isolatedStorage);
        config(['filesystems.disks.local.root' => $isolatedStorage.'/app/private']);
        Storage::forgetDisk('local');

        try {
            $laporan = app(LaporanFinalService::class)->resolveFinal($this->folder());
            GenerateLaporanFinalJob::dispatchSync($laporan);
            $laporan->refresh();

            $this->assertTrue($laporan->isDocCompleted(), 'doc gagal: '.$laporan->doc_error);
            $this->assertNotEmpty($laporan->doc_path);
            $this->assertStringContainsString('Laporan-Final', $laporan->doc_name);

            $zip = new \ZipArchive;
            $this->assertTrue($zip->open(storage_path('app/private/'.$laporan->doc_path)));
            $xml = $zip->getFromName('word/document.xml');
            $this->assertIsString($xml);
            $this->assertStringNotContainsString('${', $xml);
            $this->assertStringContainsString('LAPORAN FINAL', $xml);
            $this->assertStringContainsString('HASIL PENGAWASAN', $xml);
            $this->assertStringContainsString('Laporan Akhir Pelaksanaan Pekerjaan', $xml);

            // Chart disisipkan via setComplexBlock — ref `r:id="rId"` kosong
            // tanpa part word/charts/*.xml membuat Word menolak membuka file.
            $this->assertStringNotContainsString('r:id="rId"', $xml);
            $this->assertStringNotContainsString('wp:docPr id=""', $xml);
            $chartParts = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_starts_with((string) $zip->getNameIndex($i), 'word/charts/chart')) {
                    $chartParts[] = $zip->getNameIndex($i);
                }
            }
            $this->assertNotEmpty($chartParts, 'part chart tidak tertulis ke docx');
            $rels = (string) $zip->getFromName('word/_rels/document.xml.rels');
            $this->assertStringContainsString('relationships/chart', $rels);
            $contentTypes = (string) $zip->getFromName('[Content_Types].xml');
            $this->assertStringContainsString('drawingml.chart+xml', $contentTypes);

            // Chart bersih: tanpa label titik bertumpuk, tanpa dPt per-titik,
            // tanpa c:overlap (invalid di lineChart), warna per-series.
            $chartXml = (string) $zip->getFromName($chartParts[0]);
            $this->assertStringNotContainsString('c:showVal val="1"', $chartXml);
            $this->assertStringNotContainsString('<c:dPt>', $chartXml);
            $this->assertStringNotContainsString('c:overlap', $chartXml);
            $this->assertSame(2, substr_count($chartXml, 'a:ln w="28575"'));
            $zip->close();
        } finally {
            app()->useStoragePath($storage);
        }
    }

    #[Test]
    public function test_aggregasi_nc_dan_sertifikat_lintas_kapal_dan_jenis_laporan(): void
    {
        $folder = $this->folder();
        $kapals = $folder->dataKapal()->get();
        $this->assertGreaterThanOrEqual(1, $kapals->count());

        $kapalA = $kapals->first();
        $kapalB = $kapals->skip(1)->first() ?? $kapalA;

        $admin = $this->admin();
        // Tanggal jauh di masa lalu agar tidak bentrok unique tanggal per kapal.
        $harian = LaporanHarian::create([
            'user_id' => $admin->id, 'data_kapal_id' => $kapalA->id,
            'tanggal_laporan' => today()->subYears(5),
        ]);
        $mingguan = LaporanMingguan::where('data_kapal_id', $kapalB->id)->first()
            ?? LaporanMingguan::create([
                'user_id' => $admin->id, 'data_kapal_id' => $kapalB->id,
                'tanggal_laporan' => today(), 'minggu_ke' => 99,
            ]);
        $bulanan = LaporanBulanan::where('data_kapal_id', $kapalB->id)->first()
            ?? LaporanBulanan::create([
                'user_id' => $admin->id, 'data_kapal_id' => $kapalB->id,
                'tanggal_laporan' => today(), 'bulan_ke' => 1,
            ]);

        $harianB = $kapalB->id === $kapalA->id
            ? $harian
            : LaporanHarian::create([
                'user_id' => $admin->id, 'data_kapal_id' => $kapalB->id,
                'tanggal_laporan' => today()->subYears(5),
            ]);
        LaporanNc::create([
            'laporan_harian_id' => $harian->id, 'data_kapal_id' => $kapalA->id,
            'kendala' => 'NC kapal A', 'status' => 'open',
        ]);
        LaporanNc::create([
            'laporan_harian_id' => $harianB->id, 'data_kapal_id' => $kapalB->id,
            'kendala' => 'NC kapal B', 'status' => 'closed', 'closed_at' => now(),
        ]);

        LaporanExternal::create([
            'laporan_harian_id' => $harian->id, 'kategori' => LaporanExternalKategori::Sertifikat,
            'judul' => 'Sertifikat A', 'nomor_dokumen' => 'CERT-A', 'tempat' => 'Batam',
            'tanggal_terbit' => today(),
        ]);
        LaporanExternal::create([
            'laporan_mingguan_id' => $mingguan->id, 'kategori' => LaporanExternalKategori::Sertifikat,
            'judul' => 'Sertifikat B', 'nomor_dokumen' => 'CERT-B', 'tempat' => 'Batam',
            'tanggal_terbit' => today(),
        ]);
        LaporanExternal::create([
            'laporan_bulanan_id' => $bulanan->id, 'kategori' => LaporanExternalKategori::Galangan,
            'judul' => 'Dokumen Galangan', 'file_status' => 'completed',
        ]);

        $service = app(LaporanFinalService::class);

        $ncKapalIds = $service->ncs($folder)->pluck('data_kapal_id')->unique();
        $this->assertTrue($ncKapalIds->contains($kapalA->id));
        $this->assertTrue($ncKapalIds->contains($kapalB->id));

        $sertifikat = $service->sertifikatDocs($folder);
        $juduls = $sertifikat->pluck('judul');
        $this->assertContains('Sertifikat A', $juduls);
        $this->assertContains('Sertifikat B', $juduls);
        // Kategori lain tidak ikut.
        $this->assertNotContains('Dokumen Galangan', $juduls);
        $this->assertTrue($sertifikat->every(
            fn (LaporanExternal $e) => $e->kategori === LaporanExternalKategori::Sertifikat
        ));

        $kesimpulan = $service->kesimpulanData($folder);
        foreach (['nama_pekerjaan', 'owner', 'jumlah_jenis_kapal', 'hull_no', 'galangan'] as $key) {
            $this->assertArrayHasKey($key, $kesimpulan);
            $this->assertNotSame('', $kesimpulan[$key]);
        }
        $this->assertStringContainsString('Unit', $kesimpulan['jumlah_jenis_kapal']);
    }

    #[Test]
    public function test_release_pdf_dispatch_dan_clear_doc_membersihkan_pdf(): void
    {
        Bus::fake();
        $dk = $this->dataKapal();

        $laporan = app(LaporanFinalService::class)->resolveFinal($this->folder());
        $laporan->update([
            'doc_path' => 'laporan/word/fake.docx', 'doc_name' => 'fake.docx',
            'doc_status' => 'completed', 'doc_generated_at' => now(),
        ]);

        Livewire::actingAs($this->admin())
            ->test(LaporanFinalIndex::class, ['dataKapal' => $dk])
            ->call('releasePdf');

        Bus::assertDispatched(ReleaseLaporanFinalPdfJob::class);
        $this->assertSame('pending', $laporan->refresh()->pdf_status);

        // clearDoc membersihkan doc + pdf sekaligus.
        $laporan->update([
            'pdf_path' => 'laporan/pdf/fake.pdf', 'pdf_name' => 'fake.pdf',
            'pdf_status' => 'completed', 'pdf_generated_at' => now(),
        ]);
        app(LaporanDocumentService::class)->clearDoc($laporan);
        $laporan->refresh();

        $this->assertNull($laporan->doc_path);
        $this->assertNull($laporan->pdf_path);
        $this->assertNull($laporan->pdf_status);
        $this->assertNull($laporan->pdf_name);
    }

    #[Test]
    public function test_authorization_generate_dan_download_memakai_laporan_download(): void
    {
        $dk = $this->dataKapal();

        // User tanpa permission apa pun → halaman final ditolak.
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(LaporanFinalIndex::class, ['dataKapal' => $dk])
            ->assertForbidden();
    }
}
