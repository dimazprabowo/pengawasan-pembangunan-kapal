<?php

namespace Tests\Feature;

use App\Livewire\LaporanMingguan\LaporanMingguanCreate;
use App\Models\DataKapal;
use App\Models\KurvaSRencana;
use App\Models\KurvaSWorkGroup;
use App\Models\LaporanBulanan;
use App\Models\LaporanMingguan;
use App\Models\User;
use App\Services\KontrakPeriodeService;
use App\Services\KurvaSService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Adendum = perpanjangan waktu kontrak: menambah minggu lanjutan di luar
 * periode pelaksanaan utama. Rencana tersimpan LOKAL per BULAN (bulan_ke,
 * pola Kurva-S utama) lalu dibagi rata ke minggu-minggu bulan tersebut dan
 * dipetakan ke nomor minggu absolut saat dibaca. Minggu↔bulan lokal bisa
 * di-override lewat kurva_s_adendum.minggu_bulan_map (pola
 * data_kapal.minggu_bulan_map). Hanya adendum terakhir yang boleh dihapus /
 * diubah durasi, map & plan-nya. Total plan per grup ≤ sisa bobot grup.
 */
class KurvaSAdendumTest extends TestCase
{
    use RefreshDatabase;

    /** Kontrak 5 Jan 2026 + 140 hari = 20 minggu (selesai 24 Mei 2026). */
    private function dataKapalKontrak(): DataKapal
    {
        return DataKapal::create([
            'nama' => 'Kapal Uji',
            'status' => 'active',
            'tanggal_mulai_pelaksanaan' => '2026-01-05',
            'waktu_pelaksanaan_hari' => 140,
        ]);
    }

    private function service(): KurvaSService
    {
        return app(KurvaSService::class);
    }

    private function kontrak(): KontrakPeriodeService
    {
        return app(KontrakPeriodeService::class);
    }

    private function seedWorkGroup(DataKapal $dk, float $bobot, array $months = []): KurvaSWorkGroup
    {
        $wg = KurvaSWorkGroup::create([
            'data_kapal_id' => $dk->id,
            'nama' => 'Grup '.$bobot,
            'bobot' => $bobot,
            'sort_order' => 0,
        ]);
        foreach ($months as $bulan => $pct) {
            KurvaSRencana::create(['work_group_id' => $wg->id, 'bulan_ke' => $bulan, 'pct_rencana' => $pct]);
        }

        return $wg;
    }

    private function laporanDenganProgress(DataKapal $dk, KurvaSWorkGroup $wg, int $minggu, float $pct): void
    {
        $laporan = LaporanMingguan::create([
            'user_id' => User::factory()->create()->id,
            'data_kapal_id' => $dk->id,
            'tanggal_laporan' => '2026-01-21',
            'minggu_ke' => $minggu,
        ]);
        $this->service()->saveProgress($laporan, [$wg->id => $pct]);
    }

    #[Test]
    public function save_adendum_membuat_record_dan_rencana_per_bulan_lokal(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // Adendum 30 hari mulai 25 Mei 2026 → 4 minggu:
        //   w1: 25–31 Mei, w2: 1–7 Jun, w3: 8–14 Jun, w4: 15–22 Jun (absorbs sisa)
        // Bulan lokal: 1 = Mei (w1), 2 = Jun (w2–w4).
        $ad = $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.000', 2 => '15.000']],
        ]);

        $this->assertSame(1, $ad->nomor);
        $this->assertSame(4, $ad->jumlahMinggu());
        $this->assertDatabaseHas('kurva_s_adendum_rencana', [
            'adendum_id' => $ad->id, 'work_group_id' => $wg->id, 'bulan_ke' => 1, 'pct_rencana' => 5.0,
        ]);
        $this->assertDatabaseHas('kurva_s_adendum_rencana', [
            'adendum_id' => $ad->id, 'work_group_id' => $wg->id, 'bulan_ke' => 2, 'pct_rencana' => 15.0,
        ]);

        $periode = collect($this->kontrak()->getAdendumList($dk->fresh()))->first();
        $this->assertSame(21, $periode['minggu_dari']);   // kontrak 20 minggu → lanjut M21
        $this->assertSame(24, $periode['minggu_sampai']);
        $this->assertSame('2026-05-25', $periode['mulai']->format('Y-m-d')); // kontrak selesai 24 Mei + 1
    }

    #[Test]
    public function chart_data_diperpanjang_dengan_minggu_adendum(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0, [20 => 80.0]);

        // 14 hari → 2 minggu: w1 (25–31 Mei) = bulan 1, w2 (1–7 Jun) = bulan 2.
        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 14,
            'plan' => [$wg->id => [1 => '10.0', 2 => '10.0']],
        ]);

        $chart = $this->service()->getChartData($dk->fresh());

        $this->assertSame(21, $chart['adendum_from']);
        $this->assertSame(22, count($chart['labels']));
        $this->assertSame('Minggu 22', end($chart['labels']) === 'Minggu 22' ? 'Minggu 22' : null);
        // Rencana adendum = seri terpisah (tidak disambung): seri kontrak null
        // di minggu adendum; seri adendum berpangkal di M20 (basis 0 — belum
        // ada laporan) lalu 10+10 di M21–M22 → kumulatif akhir 20.
        $this->assertNull($chart['rencana'][20]);
        $this->assertNull($chart['rencana'][21]);
        $this->assertEqualsWithDelta(0.0, $chart['rencana_adendum'][19], 0.001);
        $this->assertEqualsWithDelta(10.0, $chart['rencana_adendum'][20], 0.001);
        $this->assertEqualsWithDelta(20.0, $chart['rencana_adendum'][21], 0.001);
    }

    #[Test]
    public function rencana_bulan_dibagi_rata_ke_minggu_minggunya(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // 30 hari → bulan 2 = Jun dengan 3 minggu (w2–w4 lokal).
        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.0', 2 => '10.0']],
        ]);

        $chart = $this->service()->getChartData($dk->fresh());

        // Bulan 1 (1 minggu): 5 → M21. Bulan 2 (3 minggu): 10 dibagi rata
        // → 3.333, 3.333, 3.334 (sisa ke minggu terakhir, pola splitToWeeks).
        $this->assertEqualsWithDelta(5.0, $chart['rencana_adendum'][20], 0.001);
        $this->assertEqualsWithDelta(5.0 + 3.333, $chart['rencana_adendum'][21], 0.01);
        $this->assertEqualsWithDelta(5.0 + 6.666, $chart['rencana_adendum'][22], 0.01);
        $this->assertEqualsWithDelta(15.0, $chart['rencana_adendum'][23], 0.001);
    }

    #[Test]
    public function minggu_bulan_map_menggeser_minggu_batas_antar_bulan(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // 49 hari dari 25 Mei → 7 minggu: w1 25–31 Mei; w2–w5 Jun;
        // w6 29 Jun–5 Jul (lintas bulan, mayoritas Jul); w7 6–12 Jul.
        // Default: bulan1 = w1 (Mei), bulan2 = w2–w5 (Jun), bulan3 = w6–w7 (Jul).
        // Override: w6 dipindah ke bulan 2 → bulan2 = w2–w6, bulan3 = w7.
        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 49,
            'minggu_bulan_map' => [6 => 2],
            'plan' => [$wg->id => [1 => '5.0', 2 => '10.0', 3 => '4.0']],
        ]);

        $ad = $dk->fresh()->kurvaSAdendums->first();
        $bulanList = $this->kontrak()->getAdendumBulanList($ad);

        $this->assertSame([1, 1], [$bulanList[0]['minggu_dari'], $bulanList[0]['minggu_sampai']]);
        $this->assertSame([2, 6], [$bulanList[1]['minggu_dari'], $bulanList[1]['minggu_sampai']]);
        $this->assertSame([7, 7], [$bulanList[2]['minggu_dari'], $bulanList[2]['minggu_sampai']]);

        $chart = $this->service()->getChartData($dk->fresh());
        // Bulan 1: 5 → M21. Bulan 2: 10 dibagi 5 minggu → 2/minggu (M22–M26).
        // Bulan 3: 4 → M27.
        $this->assertEqualsWithDelta(5.0, $chart['rencana_adendum'][20], 0.01);
        $this->assertEqualsWithDelta(7.0, $chart['rencana_adendum'][21], 0.01);
        $this->assertEqualsWithDelta(15.0, $chart['rencana_adendum'][25], 0.01);
        $this->assertEqualsWithDelta(19.0, $chart['rencana_adendum'][26], 0.01);
    }

    #[Test]
    public function rencana_adendum_melanjutkan_dari_progress_real_bukan_atas_rencana_kontrak(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0, [1 => 80.0]);
        $this->laporanDenganProgress($dk, $wg, 1, 80.0); // realisasi 80 → sisa 20

        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 14, // 2 minggu: M21–M22; 2 bulan lokal
            'plan' => [$wg->id => [1 => '10.0', 2 => '10.0']],
        ]);

        $chart = $this->service()->getChartData($dk->fresh());

        // Area adendum: rencana = realisasi kontrak (80) + plan adendum →
        // berakhir tepat di 100%, BUKAN 100% rencana kontrak + 20 = 120%.
        // Seri adendum berpangkal di M20 tepat di progress real (80).
        $this->assertEqualsWithDelta(80.0, $chart['rencana_adendum'][19], 0.001);
        $this->assertEqualsWithDelta(90.0, $chart['rencana_adendum'][20], 0.001);
        $this->assertEqualsWithDelta(100.0, $chart['rencana_adendum'][21], 0.001);
    }

    #[Test]
    public function plan_melebihi_sisa_bobot_grup_ditolak(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0, [1 => 80.0]);
        $this->laporanDenganProgress($dk, $wg, 1, 80.0); // realisasi 80 → sisa 20

        $this->expectException(ValidationException::class);
        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '15.0', 2 => '10.0']], // total 25 > sisa 20
        ]);
    }

    #[Test]
    public function plan_dengan_bulan_di_luar_rentang_diabaikan(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // 14 hari → 2 bulan lokal; key bulan 5 harus di-drop.
        $ad = $this->service()->saveAdendum($dk, [
            'durasi_hari' => 14,
            'plan' => [$wg->id => [1 => '10.0', 5 => '10.0']],
        ]);

        $this->assertDatabaseMissing('kurva_s_adendum_rencana', [
            'adendum_id' => $ad->id, 'bulan_ke' => 5,
        ]);
        $this->assertDatabaseHas('kurva_s_adendum_rencana', [
            'adendum_id' => $ad->id, 'bulan_ke' => 1, 'pct_rencana' => 10.0,
        ]);
    }

    #[Test]
    public function hanya_adendum_terakhir_yang_bisa_dihapus_dan_diubah_plan(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        $a1 = $this->service()->saveAdendum($dk, ['durasi_hari' => 30, 'plan' => []]);
        $a2 = $this->service()->saveAdendum($dk, ['durasi_hari' => 7, 'plan' => []]);

        // Hapus adendum pertama → ditolak
        try {
            $this->service()->deleteAdendum($a1);
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException) {
            $this->assertDatabaseHas('kurva_s_adendum', ['id' => $a1->id]);
        }

        // Ubah plan adendum pertama → ditolak
        try {
            $this->service()->saveAdendum($dk, ['id' => $a1->id, 'durasi_hari' => 30, 'plan' => [$wg->id => [1 => '5']]]);
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException) {
            // ok
        }

        // Hapus yang terakhir → berhasil
        $this->service()->deleteAdendum($a2);
        $this->assertDatabaseMissing('kurva_s_adendum', ['id' => $a2->id]);
    }

    #[Test]
    public function adendum_tidak_bisa_dihapus_bila_sudah_ada_laporan_di_rentangnya(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);
        $ad = $this->service()->saveAdendum($dk, ['durasi_hari' => 14, 'plan' => []]);

        $this->laporanDenganProgress($dk, $wg, 21, 5.0); // M21 = minggu pertama adendum

        try {
            $this->service()->deleteAdendum($ad);
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException) {
            $this->assertDatabaseHas('kurva_s_adendum', ['id' => $ad->id]);
        }
    }

    #[Test]
    public function opsi_minggu_laporan_menyertakan_minggu_adendum(): void
    {
        $dk = $this->dataKapalKontrak();
        $this->service()->saveAdendum($dk, ['durasi_hari' => 14, 'plan' => []]);

        $options = $this->kontrak()->getMingguOptions($dk->fresh());
        $values = array_column($options, 'value');

        $this->assertContains(21, $values);
        $this->assertContains(22, $values);
        $this->assertStringContainsString('Adendum 1', collect($options)->firstWhere('value', 21)['label']);
    }

    #[Test]
    public function form_data_menghitung_sisa_dari_progress_terkini(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0, [1 => 80.0]);
        $this->laporanDenganProgress($dk, $wg, 1, 80.0);

        $form = $this->service()->getAdendumFormData($dk->fresh());

        $this->assertEqualsWithDelta(80.0, $form['progress_terkini'], 0.001);
        $this->assertEqualsWithDelta(20.0, $form['sisa'], 0.001);
        $this->assertEqualsWithDelta(20.0, $form['sisa_per_group'][$wg->id], 0.001);
        $this->assertSame(1, $form['next_nomor']);
    }

    #[Test]
    public function rencana_bulan_lokal_tidak_bergeser_saat_durasi_adendum_berubah(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);
        $ad = $this->service()->saveAdendum($dk, [
            'durasi_hari' => 14,
            'plan' => [$wg->id => [1 => '10.0', 2 => '10.0']],
        ]);

        // Perpanjang durasi → minggu bertambah (bulan 2 kini menampung
        // w2–w3), rencana bulan lokal 1 & 2 tetap utuh.
        $this->service()->saveAdendum($dk, [
            'id' => $ad->id, 'durasi_hari' => 21,
            'plan' => [$wg->id => [1 => '10.0', 2 => '10.0']],
        ]);

        $this->assertDatabaseHas('kurva_s_adendum_rencana', [
            'adendum_id' => $ad->id, 'work_group_id' => $wg->id, 'bulan_ke' => 2, 'pct_rencana' => 10.0,
        ]);
        $periode = collect($this->kontrak()->getAdendumList($dk->fresh()))->first();
        $this->assertSame(23, $periode['minggu_sampai']); // 21 hari → 3 minggu
    }

    #[Test]
    public function tanggal_mulai_manual_menggeser_periode_adendum(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // Default mulai = 25 Mei 2026; diundurkan 7 hari → mulai 1 Jun.
        $ad = $this->service()->saveAdendum($dk, [
            'tanggal_mulai' => '2026-06-01',
            'durasi_hari' => 14,
            'plan' => [$wg->id => [1 => '10.0']],
        ]);

        $periode = collect($this->kontrak()->getAdendumList($dk->fresh()))->first();
        $this->assertSame('2026-06-01', $periode['mulai']->format('Y-m-d'));
        $this->assertSame('2026-06-14', $periode['selesai']->format('Y-m-d'));
        $this->assertSame(21, $periode['minggu_dari']); // nomor minggu absolut tetap lanjut

        // Edit tanggal mulai adendum terakhir tetap diizinkan.
        $this->service()->saveAdendum($dk, [
            'id' => $ad->id, 'tanggal_mulai' => '2026-06-08',
        ]);
        $periode = collect($this->kontrak()->getAdendumList($dk->fresh()))->first();
        $this->assertSame('2026-06-08', $periode['mulai']->format('Y-m-d'));
    }

    #[Test]
    public function tanggal_mulai_lebih_awal_dari_akhir_periode_sebelumnya_ditolak(): void
    {
        $dk = $this->dataKapalKontrak();
        $this->seedWorkGroup($dk, 100.0);

        $this->expectException(ValidationException::class);
        $this->service()->saveAdendum($dk, [
            'tanggal_mulai' => '2026-05-24', // kontrak selesai 24 Mei — overlap
            'durasi_hari' => 14,
        ]);
    }

    #[Test]
    public function adendum_berikutnya_lanjut_dari_tanggal_mulai_manual(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        $this->service()->saveAdendum($dk, [
            'tanggal_mulai' => '2026-06-01',
            'durasi_hari' => 14,
        ]);
        // Adendum 2 default mulai = selesai adendum 1 (14 Jun) + 1 = 15 Jun.
        $ad2 = $this->service()->saveAdendum($dk, [
            'durasi_hari' => 7,
        ]);

        $periods = $this->kontrak()->getAdendumList($dk->fresh());
        $this->assertSame('2026-06-15', $periods[1]['mulai']->format('Y-m-d'));
        $this->assertSame(23, $periods[1]['minggu_dari']);
        $this->assertNull($ad2->tanggal_mulai);
    }

    #[Test]
    public function plan_mingguan_tersimpan_dan_menang_atas_bagi_rata_bulanan(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // 30 hari → w1 = bulan 1 (Mei), w2–w4 = bulan 2 (Jun).
        // Override mingguan bulan 2: 1.0, 4.0, 5.0 — menimpa bagi-rata 10/3.
        $ad = $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.0', 2 => '10.0']],
            'plan_mingguan' => [$wg->id => [2 => '1.0', 3 => '4.0', 4 => '5.0']],
        ]);

        $this->assertDatabaseHas('kurva_s_adendum_rencana_mingguan', [
            'adendum_id' => $ad->id, 'work_group_id' => $wg->id, 'minggu_ke' => 3, 'pct_rencana' => 4.0,
        ]);

        // Nilai mingguan lokal dimuat kembali untuk form.
        $entry = collect($this->service()->getAdendumFormData($dk->fresh())['adendums'])->first();
        $this->assertEqualsWithDelta(4.0, $entry['plan_mingguan'][$wg->id][3], 0.001);

        // Chart: bulan 1 → M21 = 5.0. Bulan 2 memakai override: M22=1, M23=4, M24=5.
        $chart = $this->service()->getChartData($dk->fresh());
        $this->assertEqualsWithDelta(5.0, $chart['rencana_adendum'][20], 0.001);
        $this->assertEqualsWithDelta(6.0, $chart['rencana_adendum'][21], 0.001);
        $this->assertEqualsWithDelta(10.0, $chart['rencana_adendum'][22], 0.001);
        $this->assertEqualsWithDelta(15.0, $chart['rencana_adendum'][23], 0.001);
    }

    #[Test]
    public function plan_mingguan_ikut_dihitung_dalam_batas_sisa_grup(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0, [1 => 80.0]);
        $this->laporanDenganProgress($dk, $wg, 1, 80.0); // sisa 20

        // Bulanan 5 + override mingguan bulan 2 sebesar 16 → total efektif 21 > 20.
        $this->expectException(ValidationException::class);
        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.0']],
            'plan_mingguan' => [$wg->id => [2 => '16.0']],
        ]);
    }

    #[Test]
    public function plan_mingguan_di_luar_rentang_minggu_diabaikan(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // 14 hari → 2 minggu; minggu lokal 9 tidak valid → di-drop.
        $ad = $this->service()->saveAdendum($dk, [
            'durasi_hari' => 14,
            'plan' => [$wg->id => [1 => '5.0', 2 => '5.0']],
            'plan_mingguan' => [$wg->id => [1 => '2.0', 9 => '50.0']],
        ]);

        $this->assertDatabaseHas('kurva_s_adendum_rencana_mingguan', [
            'adendum_id' => $ad->id, 'minggu_ke' => 1, 'pct_rencana' => 2.0,
        ]);
        $this->assertDatabaseMissing('kurva_s_adendum_rencana_mingguan', [
            'adendum_id' => $ad->id, 'minggu_ke' => 9,
        ]);
    }

    #[Test]
    public function global_bulan_list_melanjutkan_nomor_bulan_kontrak(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        // 30 hari → 4 minggu (M21–M24): bulan lokal 1 = Mei (M21),
        // bulan lokal 2 = Jun (M22–M24) → global N+1 & N+2.
        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.0', 2 => '15.0']],
        ]);

        $dk = $dk->fresh();
        $n = count($this->kontrak()->getBulanList($dk));
        $global = $this->kontrak()->getGlobalBulanList($dk);

        $this->assertSame($n + 2, count($global));

        $b1 = $global[$n];
        $this->assertSame($n + 1, $b1['bulan_ke']);
        $this->assertSame(1, $b1['bulan_lokal']);
        $this->assertSame(1, $b1['adendum_nomor']);
        $this->assertSame(21, $b1['minggu_dari']);
        $this->assertSame(21, $b1['minggu_sampai']);

        $b2 = $global[$n + 1];
        $this->assertSame($n + 2, $b2['bulan_ke']);
        $this->assertSame(2, $b2['bulan_lokal']);
        $this->assertSame(22, $b2['minggu_dari']);
        $this->assertSame(24, $b2['minggu_sampai']);

        // getBulanPeriode me-resolve nomor global; map minggu absolut → global.
        $this->assertSame(1, $this->kontrak()->getBulanPeriode($dk, $n + 1)['adendum_nomor']);
        $map = $this->kontrak()->getGlobalMingguBulanMap($dk);
        $this->assertSame($n + 1, $map[21]);
        $this->assertSame($n + 2, $map[24]);
    }

    #[Test]
    public function bulan_options_mencakup_bulan_adendum_dan_ditandai(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.0', 2 => '15.0']],
        ]);

        $dk = $dk->fresh();
        $n = count($this->kontrak()->getBulanList($dk));
        $options = collect($this->kontrak()->getBulanOptions($dk));

        $optAdendum = $options->firstWhere('value', $n + 1);
        $this->assertNotNull($optAdendum);
        $this->assertStringContainsString('— Adendum 1', $optAdendum['label']);
        $this->assertStringNotContainsString('Adendum', $options->firstWhere('value', 1)['label']);

        // Bulan adendum yang sudah punya laporan dikeluarkan dari opsi.
        LaporanBulanan::create([
            'user_id' => User::factory()->create()->id,
            'data_kapal_id' => $dk->id,
            'tanggal_laporan' => '2026-06-30',
            'bulan_ke' => $n + 1,
        ]);
        $this->assertNull(collect($this->kontrak()->getBulanOptions($dk))->firstWhere('value', $n + 1));
    }

    #[Test]
    public function riwayat_bulanan_memasukkan_aktual_dan_rencana_adendum(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0);

        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.0', 2 => '15.0']],
        ]);

        $dk = $dk->fresh();
        $this->laporanDenganProgress($dk, $wg, 21, 4.0); // bulan global N+1
        $this->laporanDenganProgress($dk, $wg, 22, 6.0); // bulan global N+2

        $n = count($this->kontrak()->getBulanList($dk));
        $history = collect($this->service()->getMonthlyProgressHistory($dk));

        $b1 = $history->firstWhere('bulan_ke', $n + 1);
        $this->assertNotNull($b1);
        $this->assertSame(1, $b1['adendum_nomor']);
        $this->assertEqualsWithDelta(4.0, $b1['progress'][$wg->id], 0.001);
        $this->assertEqualsWithDelta(5.0, $b1['plans'][$wg->id], 0.001);

        $b2 = $history->firstWhere('bulan_ke', $n + 2);
        $this->assertNotNull($b2);
        $this->assertEqualsWithDelta(6.0, $b2['progress'][$wg->id], 0.001);
        $this->assertEqualsWithDelta(15.0, $b2['plans'][$wg->id], 0.001);

        // Riwayat mingguan ikut menandai minggu adendum.
        $weekHistory = collect($this->service()->getProgressHistory($dk));
        $this->assertSame(1, $weekHistory->firstWhere('minggu_ke', 21)['adendum_nomor']);
    }

    #[Test]
    public function chart_bulanan_memisahkan_seri_rencana_adendum(): void
    {
        $dk = $this->dataKapalKontrak();
        // Rencana kontrak penuh 100% di bulan 1 (20 minggu → kontrak selesai M20).
        $wg = $this->seedWorkGroup($dk, 100.0, [1 => 100.0]);

        // Adendum 14 hari → 2 minggu: w1 = bulan lokal 1, w2 = bulan lokal 2.
        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 14,
            'plan' => [$wg->id => [1 => '10.0', 2 => '10.0']],
        ]);

        $dk = $dk->fresh();
        // Aktual kontrak hanya 80% → basis seri adendum = 80 (progress real).
        $this->laporanDenganProgress($dk, $wg, 1, 80.0);

        $n = count($this->kontrak()->getBulanList($dk));
        $chart = $this->service()->getMonthlyChartData($dk);

        $this->assertSame($n + 2, count($chart['labels']));
        $this->assertSame($n + 1, $chart['adendum_from']);

        // Rencana kontrak berhenti di bulan kontrak terakhir (tidak menumpuk adendum).
        $this->assertEqualsWithDelta(100.0, $chart['rencana'][$n - 1], 0.001);
        $this->assertNull($chart['rencana'][$n]);
        $this->assertNull($chart['rencana'][$n + 1]);

        // Seri adendum berpangkal di bulan kontrak terakhir = basis aktual 80,
        // lalu 80+10, 80+20 → 100.
        $this->assertEqualsWithDelta(80.0, $chart['rencana_adendum'][$n - 1], 0.001);
        $this->assertEqualsWithDelta(90.0, $chart['rencana_adendum'][$n], 0.001);
        $this->assertEqualsWithDelta(100.0, $chart['rencana_adendum'][$n + 1], 0.001);
    }

    #[Test]
    public function plan_totals_bulanan_mencakup_rencana_adendum(): void
    {
        $dk = $this->dataKapalKontrak();
        $wg = $this->seedWorkGroup($dk, 100.0, [1 => 40.0]);

        $this->service()->saveAdendum($dk, [
            'durasi_hari' => 30,
            'plan' => [$wg->id => [1 => '5.0', 2 => '15.0']],
        ]);

        $dk = $dk->fresh();
        $n = count($this->kontrak()->getBulanList($dk));
        $totals = $this->service()->getMonthlyPlanTotals($dk);

        $this->assertEqualsWithDelta(40.0, $totals[1], 0.001);
        $this->assertEqualsWithDelta(5.0, $totals[$n + 1], 0.001);
        $this->assertEqualsWithDelta(15.0, $totals[$n + 2], 0.001);
    }

    #[Test]
    public function tanggal_selesai_efektif_mengikuti_akhir_adendum_terakhir(): void
    {
        $dk = $this->dataKapalKontrak();
        $selesaiKontrak = $dk->tanggal_selesai_pelaksanaan; // 24 Mei 2026

        $this->assertEquals($selesaiKontrak->toDateString(), $dk->tanggal_selesai_efektif->toDateString());
        $this->assertSame(140, $dk->totalDurasiPelaksanaan());

        $this->service()->saveAdendum($dk, ['durasi_hari' => 30, 'plan' => []]);
        $dk = $dk->fresh();

        $this->assertEquals('2026-06-23', $dk->tanggal_selesai_efektif->toDateString());
        $this->assertSame(170, $dk->totalDurasiPelaksanaan());

        // Adendum kedua berantai — selesai efektif lanjut mengikuti adendum terakhir.
        $this->service()->saveAdendum($dk, ['durasi_hari' => 7, 'plan' => []]);
        $dk = $dk->fresh();

        $this->assertEquals('2026-06-30', $dk->tanggal_selesai_efektif->toDateString());
        $this->assertSame(177, $dk->totalDurasiPelaksanaan());
    }

    #[Test]
    public function sisa_hari_pelaksanaan_tidak_lewat_selama_adendum_berjalan(): void
    {
        $dk = $this->dataKapalKontrak();
        Carbon::setTestNow('2026-06-01'); // kontrak sudah lewat 8 hari (selesai 24 Mei)

        $this->assertSame(-8, $dk->sisaHariPelaksanaan());

        $this->service()->saveAdendum($dk, ['durasi_hari' => 30, 'plan' => []]);

        // Adendum sah sampai 23 Jun → masih berjalan, bukan "lewat".
        $this->assertSame(22, $dk->fresh()->sisaHariPelaksanaan());
    }

    #[Test]
    public function progres_waktu_pelaksanaan_memakai_jangka_efektif(): void
    {
        $dk = $this->dataKapalKontrak();
        $this->service()->saveAdendum($dk, ['durasi_hari' => 30, 'plan' => []]);
        $dk = $dk->fresh();

        [$realisasi, $sisa] = $dk->progresWaktuPelaksanaan(Carbon::parse('2026-05-24'));

        $this->assertSame(140, $realisasi);
        $this->assertSame(30, $sisa); // bukan 0 — sisa = durasi adendum
    }

    #[Test]
    public function hari_ke_menerima_tanggal_di_rentang_adendum(): void
    {
        $dk = $this->dataKapalKontrak();
        $this->service()->saveAdendum($dk, ['durasi_hari' => 30, 'plan' => []]);
        $dk = $dk->fresh();
        $svc = $this->kontrak();

        // Hari ke tetap lanjutan hari kalender sejak mulai pelaksanaan.
        $this->assertSame(140, $svc->getHariKeFromDate($dk, Carbon::parse('2026-05-24'))); // hari kontrak terakhir
        $this->assertSame(141, $svc->getHariKeFromDate($dk, Carbon::parse('2026-05-25'))); // hari adendum pertama
        $this->assertSame(170, $svc->getHariKeFromDate($dk, Carbon::parse('2026-06-23'))); // hari adendum terakhir
        $this->assertNull($svc->getHariKeFromDate($dk, Carbon::parse('2026-06-24'))); // lewat adendum

        // Celah kalender sebelum adendum manual tidak dianggap periode proyek.
        $this->service()->saveAdendum($dk, ['durasi_hari' => 7, 'tanggal_mulai' => '2026-07-01', 'plan' => []]);
        $dk = $dk->fresh();
        $this->assertNull($svc->getHariKeFromDate($dk, Carbon::parse('2026-06-28')));
        $this->assertSame(178, $svc->getHariKeFromDate($dk, Carbon::parse('2026-07-01')));
    }

    #[Test]
    public function validasi_minggu_ke_laporan_mingguan_menerima_minggu_adendum(): void
    {
        $dk = $this->dataKapalKontrak(); // 20 minggu kontrak
        $this->service()->saveAdendum($dk, ['durasi_hari' => 30, 'plan' => []]); // minggu 21-24
        $dk = $dk->fresh();

        $this->assertSame(24, $this->kontrak()->getTotalMingguAkhir($dk));

        $user = User::factory()->create();
        Permission::findOrCreate('laporan_create');
        Permission::findOrCreate('laporan_view_all_data_kapal');
        $user->givePermissionTo(['laporan_create', 'laporan_view_all_data_kapal']);

        // Minggu adendum diterima (field lain boleh error — hanya minggu_ke yang dicek).
        Livewire::actingAs($user)
            ->test(LaporanMingguanCreate::class, ['dataKapal' => $dk])
            ->set('minggu_ke', 24)
            ->call('save')
            ->assertHasNoErrors(['minggu_ke']);

        // Di luar minggu adendum terakhir tetap ditolak.
        Livewire::actingAs($user)
            ->test(LaporanMingguanCreate::class, ['dataKapal' => $dk])
            ->set('minggu_ke', 25)
            ->call('save')
            ->assertHasErrors(['minggu_ke']);
    }
}
