<?php

namespace Tests\Feature;

use App\Enums\LaporanExternalKategori;
use App\Jobs\GenerateLaporanFinalJob;
use App\Jobs\ReleaseLaporanFinalPdfJob;
use App\Livewire\LaporanFinal\LaporanFinalIndex;
use App\Models\DataKapal;
use App\Models\KurvaSRencana;
use App\Models\KurvaSWorkGroup;
use App\Models\LaporanBulanan;
use App\Models\LaporanExternal;
use App\Models\LaporanFinal;
use App\Models\LaporanHarian;
use App\Models\LaporanMingguan;
use App\Models\LaporanNc;
use App\Models\ProyekFolder;
use App\Models\User;
use App\Services\KurvaSService;
use App\Services\LaporanDocumentService;
use App\Services\LaporanFinalService;
use App\Services\WordStyleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpWord\Element\Chart;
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

    #[Test]
    public function test_weekly_progress_memakai_horizon_rencana_penuh_seperti_dashboard(): void
    {
        $folder = ProyekFolder::create(['name' => 'Folder Uji Kurva']);
        $kurvaS = app(KurvaSService::class);
        $service = app(LaporanFinalService::class);
        $user = User::factory()->create();

        $mkKapal = fn (string $nama) => DataKapal::create([
            'nama' => $nama, 'status' => 'active', 'proyek_folder_id' => $folder->id,
            'tanggal_mulai_pelaksanaan' => '2026-01-05', 'waktu_pelaksanaan_hari' => 140,
        ]);
        $mkWg = fn (DataKapal $dk, float $rencanaBulan1) => tap(
            KurvaSWorkGroup::create([
                'data_kapal_id' => $dk->id, 'nama' => 'Grup', 'bobot' => 100, 'sort_order' => 0,
            ]),
            fn ($wg) => KurvaSRencana::create([
                'work_group_id' => $wg->id, 'bulan_ke' => 1, 'pct_rencana' => $rencanaBulan1,
            ])
        );
        $laporan = function (DataKapal $dk, int $minggu, KurvaSWorkGroup $wg, float $pct) use ($user, $kurvaS) {
            $lap = LaporanMingguan::create([
                'user_id' => $user->id, 'data_kapal_id' => $dk->id,
                'tanggal_laporan' => '2026-01-21', 'minggu_ke' => $minggu,
            ]);
            $kurvaS->saveProgress($lap, [$wg->id => $pct]);
        };

        // Kapal A: kontrak 20 minggu + adendum 2 minggu (M21–M22).
        $kapalA = $mkKapal('Kapal A');
        $wgA = $mkWg($kapalA, 80.0);
        foreach (range(1, 20) as $w) {
            $laporan($kapalA, $w, $wgA, 2.0);
        }
        $kurvaS->saveAdendum($kapalA->fresh(), [
            'durasi_hari' => 14,
            'plan' => [$wgA->id => [1 => '10.0', 2 => '10.0']],
        ]);
        $laporan($kapalA, 21, $wgA, 5.0);
        $laporan($kapalA, 22, $wgA, 5.0);

        // Kapal B: tanpa adendum, data berhenti M3 (forward-fill sesudahnya).
        $kapalB = $mkKapal('Kapal B');
        $wgB = $mkWg($kapalB, 60.0);
        foreach (range(1, 3) as $w) {
            $laporan($kapalB, $w, $wgB, 5.0);
        }

        $chartA = $kurvaS->getChartData($kapalA->fresh());
        $chartB = $kurvaS->getChartData($kapalB->fresh());
        $at = fn (array $c, string $key, int $week) => $c[$key][array_search($week, $c['minggu'], true)];

        $rows = $service->weeklyProgress($folder)->keyBy('minggu_ke');

        // Rencana memakai horizon kontrak penuh (sumber = grafik dashboard),
        // bukan hanya minggu yang sudah ada laporannya: kapal B baru melapor
        // s.d. M3 tetapi rencananya tetap ikut sampai akhir kontrak (M20).
        $this->assertSame(22, $rows->count());
        $this->assertEqualsWithDelta(
            ($at($chartA, 'rencana', 20) + $at($chartB, 'rencana', 20)) / 2,
            $rows[20]['cumulative_plan_contract'], 0.01
        );
        // Kontrak semua kapal selesai → seri kontrak berhenti (pola dashboard).
        $this->assertNull($rows[21]['cumulative_plan_contract']);

        // Seri adendum berpangkal di UJUNG REALISASI folder pada minggu
        // kontrak terakhir (pola tab Kurva-S laporan mingguan), lalu naik
        // sebesar rata-rata kenaikan rencana tiap kapal (kapal B tanpa
        // adendum = 0) — tidak pernah melewati 100.
        $this->assertNull($rows[19]['cumulative_plan_adendum']);
        $this->assertEqualsWithDelta($rows[20]['cumulative_actual'], $rows[20]['cumulative_plan_adendum'], 0.01);
        foreach ([21, 22] as $w) {
            $this->assertEqualsWithDelta(
                $rows[$w - 1]['cumulative_plan_adendum']
                    + ($at($chartA, 'rencana_adendum', $w) - $at($chartA, 'rencana_adendum', $w - 1)) / 2,
                $rows[$w]['cumulative_plan_adendum'], 0.02
            );
            $this->assertLessThanOrEqual(100, $rows[$w]['cumulative_plan_adendum']);
            // Rencana yang berlaku di minggu adendum = seri adendum.
            $this->assertSame($rows[$w]['cumulative_plan_adendum'], $rows[$w]['cumulative_plan']);
        }

        // Realisasi: kapal B membawa nilai terakhirnya (increment 0).
        $this->assertEqualsWithDelta(
            ($at($chartA, 'aktual', 22) + $at($chartB, 'aktual', 3)) / 2,
            $rows[22]['cumulative_actual'], 0.01
        );
        $this->assertEqualsWithDelta(1.0, $rows[10]['week_actual'], 0.01);
    }

    #[Test]
    public function test_tidy_chart_xml_membuang_titik_kosong_bukan_menuliskan_nol(): void
    {
        $chart = new Chart(
            'line', ['M1', 'M2', 'M3', 'M4'], [1.0, 2.0, 3.0, 4.0], [], 'Rencana'
        );
        $chart->addSeries(['M1', 'M2', 'M3', 'M4'], [null, null, 88.0, 100.0], 'Rencana Adendum');

        $writer = new \PhpOffice\PhpWord\Writer\Word2007\Part\Chart;
        $writer->setElement($chart);
        $xml = $writer->write();

        $tidy = (new \ReflectionMethod(WordStyleService::class, 'tidyChartXml'))
            ->invoke(null, $xml, $chart);

        // Tidak ada nilai kosong tersisa — Word sebelumnya me-render-nya
        // sebagai 0 (seri adendum tampak "nempel di nol" lalu melonjak).
        $this->assertDoesNotMatchRegularExpression('/<c:v\s*\/>|<c:v><\/c:v>/', $tidy);
        $this->assertStringContainsString('<c:dispBlanksAs val="gap"/>', $tidy);
        // Seri adendum: hanya 2 pt tersisa (idx 2–3), ptCount dikoreksi;
        // kategori & seri kontrak tetap utuh 4 pt.
        $this->assertStringContainsString('<c:ptCount val="2"/>', $tidy);
        $this->assertStringContainsString('<c:pt idx="2"><c:v>88</c:v></c:pt>', $tidy);
        $this->assertStringContainsString('<c:pt idx="3"><c:v>100</c:v></c:pt>', $tidy);
        $this->assertStringNotContainsString('<c:v></c:v>', $tidy);
    }
}
