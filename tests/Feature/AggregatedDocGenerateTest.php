<?php

namespace Tests\Feature;

use App\Jobs\GenerateLaporanHarianJob;
use App\Jobs\GenerateLaporanMingguanJob;
use App\Livewire\LaporanBulanan\LaporanBulananShow;
use App\Livewire\LaporanMingguan\LaporanMingguanShow;
use App\Models\DataKapal;
use App\Models\LaporanBulanan;
use App\Models\LaporanHarian;
use App\Models\LaporanMingguan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Tombol "Generate" per baris di section agregasi: show mingguan menampilkan
 * laporan harian teragregasi, show bulanan menampilkan laporan mingguan —
 * keduanya mendispatch Job generate Word HANYA untuk doc yang belum
 * completed/processing, digate permission laporan_download (policy
 * generateWord).
 */
class AggregatedDocGenerateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private DataKapal $kapal;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['laporan_view', 'laporan_show', 'laporan_download', 'laporan_view_all_data_kapal'] as $perm) {
            Permission::findOrCreate($perm);
        }

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(['laporan_view', 'laporan_show', 'laporan_download', 'laporan_view_all_data_kapal']);

        // Kontrak 5 Jan 2026 + 140 hari = 20 minggu (bulan 1 = minggu 1-4).
        $this->kapal = DataKapal::create([
            'nama' => 'Kapal Uji',
            'status' => 'active',
            'tanggal_mulai_pelaksanaan' => '2026-01-05',
            'waktu_pelaksanaan_hari' => 140,
        ]);
    }

    private function harian(string $tanggal): LaporanHarian
    {
        return LaporanHarian::create([
            'user_id' => $this->user->id,
            'data_kapal_id' => $this->kapal->id,
            'tanggal_laporan' => $tanggal,
        ]);
    }

    private function mingguan(int $mingguKe = 1): LaporanMingguan
    {
        return LaporanMingguan::create([
            'user_id' => $this->user->id,
            'data_kapal_id' => $this->kapal->id,
            'tanggal_laporan' => '2026-01-11',
            'minggu_ke' => $mingguKe,
            'periode_mulai' => '2026-01-05',
            'periode_selesai' => '2026-01-11',
        ]);
    }

    #[Test]
    public function generate_doc_harian_dari_show_mingguan_mendispatch_job(): void
    {
        Queue::fake();

        $harian = $this->harian('2026-01-06');
        $mingguan = $this->mingguan();
        $mingguan->laporanHarian()->attach($harian->id);

        Livewire::actingAs($this->user)
            ->test(LaporanMingguanShow::class, ['dataKapal' => $this->kapal, 'laporanMingguan' => $mingguan])
            ->call('generateHarianDoc', $harian->id);

        $this->assertSame('pending', $harian->fresh()->doc_status);
        Queue::assertPushed(GenerateLaporanHarianJob::class);
    }

    #[Test]
    public function generate_doc_harian_dilewati_bila_completed_atau_processing(): void
    {
        Queue::fake();

        $harianDone = $this->harian('2026-01-06');
        $harianDone->update(['doc_status' => 'completed', 'doc_path' => null, 'doc_name' => null]);
        $harianProses = $this->harian('2026-01-07');
        $harianProses->update(['doc_status' => 'processing']);
        $mingguan = $this->mingguan();
        $mingguan->laporanHarian()->attach([$harianDone->id, $harianProses->id]);

        Livewire::actingAs($this->user)
            ->test(LaporanMingguanShow::class, ['dataKapal' => $this->kapal, 'laporanMingguan' => $mingguan])
            ->call('generateHarianDoc', $harianDone->id)
            ->call('generateHarianDoc', $harianProses->id);

        $this->assertSame('completed', $harianDone->fresh()->doc_status);
        $this->assertSame('processing', $harianProses->fresh()->doc_status);
        Queue::assertNotPushed(GenerateLaporanHarianJob::class);
    }

    #[Test]
    public function generate_doc_harian_ditolak_tanpa_laporan_download(): void
    {
        Queue::fake();

        $harian = $this->harian('2026-01-06');
        $mingguan = $this->mingguan();
        $mingguan->laporanHarian()->attach($harian->id);

        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['laporan_view', 'laporan_show', 'laporan_view_all_data_kapal']);

        Livewire::actingAs($viewer)
            ->test(LaporanMingguanShow::class, ['dataKapal' => $this->kapal, 'laporanMingguan' => $mingguan])
            ->call('generateHarianDoc', $harian->id)
            ->assertForbidden();

        $this->assertNull($harian->fresh()->doc_status);
        Queue::assertNotPushed(GenerateLaporanHarianJob::class);
    }

    #[Test]
    public function generate_doc_mingguan_dari_show_bulanan_mendispatch_job(): void
    {
        Queue::fake();

        $mingguan = $this->mingguan();
        $bulanan = LaporanBulanan::create([
            'user_id' => $this->user->id,
            'data_kapal_id' => $this->kapal->id,
            'tanggal_laporan' => '2026-02-04',
            'bulan_ke' => 1,
            'periode_mulai' => '2026-01-05',
            'periode_selesai' => '2026-02-01',
        ]);

        Livewire::actingAs($this->user)
            ->test(LaporanBulananShow::class, ['dataKapal' => $this->kapal, 'laporanBulanan' => $bulanan])
            ->call('generateMingguanDoc', $mingguan->id);

        $this->assertSame('pending', $mingguan->fresh()->doc_status);
        Queue::assertPushed(GenerateLaporanMingguanJob::class);
    }

    #[Test]
    public function polling_status_aktif_selama_doc_agregasi_diproses(): void
    {
        Queue::fake();

        $harian = $this->harian('2026-01-06');
        $mingguan = $this->mingguan();
        $mingguan->laporanHarian()->attach($harian->id);

        // Tanpa doc agregasi yang diproses: flag poll false.
        $component = Livewire::actingAs($this->user)
            ->test(LaporanMingguanShow::class, ['dataKapal' => $this->kapal, 'laporanMingguan' => $mingguan]);
        $this->assertFalse($component->instance()->hasProcessingHarianDocs());

        // Setelah generate: pending -> poll harus aktif.
        $component->call('generateHarianDoc', $harian->id);
        $this->assertTrue($component->instance()->hasProcessingHarianDocs());

        // Job selesai: poll tick memuat ulang daftar -> flag kembali false.
        $harian->update(['doc_status' => 'completed']);
        $component->call('refreshDocStatus');
        $this->assertFalse($component->instance()->hasProcessingHarianDocs());
    }

    #[Test]
    public function polling_status_bulanan_aktif_selama_doc_mingguan_diproses(): void
    {
        $mingguan = $this->mingguan();
        $mingguan->update(['doc_status' => 'processing']);
        $bulanan = LaporanBulanan::create([
            'user_id' => $this->user->id,
            'data_kapal_id' => $this->kapal->id,
            'tanggal_laporan' => '2026-02-04',
            'bulan_ke' => 1,
        ]);

        Livewire::actingAs($this->user)
            ->test(LaporanBulananShow::class, ['dataKapal' => $this->kapal, 'laporanBulanan' => $bulanan])
            ->assertViewHas('hasProcessingMingguanDocs', true);

        $mingguan->update(['doc_status' => 'completed']);

        Livewire::actingAs($this->user)
            ->test(LaporanBulananShow::class, ['dataKapal' => $this->kapal, 'laporanBulanan' => $bulanan])
            ->assertViewHas('hasProcessingMingguanDocs', false);
    }

    #[Test]
    public function generate_doc_mingguan_ditolak_untuk_kapal_lain(): void
    {
        Queue::fake();

        $kapalLain = DataKapal::create([
            'nama' => 'Kapal Lain', 'status' => 'active',
            'tanggal_mulai_pelaksanaan' => '2026-01-05', 'waktu_pelaksanaan_hari' => 140,
        ]);
        $mingguanLain = LaporanMingguan::create([
            'user_id' => $this->user->id,
            'data_kapal_id' => $kapalLain->id,
            'tanggal_laporan' => '2026-01-11',
            'minggu_ke' => 1,
        ]);
        $bulanan = LaporanBulanan::create([
            'user_id' => $this->user->id,
            'data_kapal_id' => $this->kapal->id,
            'tanggal_laporan' => '2026-02-04',
            'bulan_ke' => 1,
        ]);

        Livewire::actingAs($this->user)
            ->test(LaporanBulananShow::class, ['dataKapal' => $this->kapal, 'laporanBulanan' => $bulanan])
            ->call('generateMingguanDoc', $mingguanLain->id)
            ->assertNotFound();

        $this->assertNull($mingguanLain->fresh()->doc_status);
        Queue::assertNotPushed(GenerateLaporanMingguanJob::class);
    }
}
