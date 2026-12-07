<?php

namespace Database\Seeders;

use App\Models\DataKapal;
use App\Services\KontrakPeriodeService;
use App\Services\KurvaSService;
use Database\Seeders\Support\SeedFileFactory;
use Illuminate\Database\Seeder;

/**
 * Seed contoh adendum perpanjangan waktu kontrak pada SATU data kapal yang
 * masih punya sisa progress (kontrak berjalan) — Crew Boat 50 PAX. Plan
 * adendum membagi sisa bobot per work group ke bulan-bulan lanjutan (pola
 * input per bulan seperti Kurva-S utama); nilai diambil dari
 * KurvaSService::getAdendumFormData sehingga konsisten dengan realisasi
 * hasil seeding.
 */
class KurvaSAdendumSeeder extends Seeder
{
    private const DURASI_HARI = 45;

    public const NAMA_KAPAL = 'Crew Boat 50 PAX';

    public function run(): void
    {
        $dataKapal = DataKapal::where('nama', self::NAMA_KAPAL)->first();
        if (! $dataKapal) {
            $this->command->warn('Data Kapal '.self::NAMA_KAPAL.' tidak ditemukan. Jalankan DataKapalSeeder terlebih dahulu.');

            return;
        }

        if ($dataKapal->kurvaSAdendums()->exists()) {
            $this->command->line("  Skip: {$dataKapal->nama} sudah memiliki adendum.");

            return;
        }

        $kurvaService = app(KurvaSService::class);
        $kontrakService = app(KontrakPeriodeService::class);

        if (! $dataKapal->hasPelaksanaan() || $dataKapal->kurvaSWorkGroups()->doesntExist()) {
            $this->command->warn("  Skip: {$dataKapal->nama} belum memiliki kontrak/work group.");

            return;
        }

        $formData = $kurvaService->getAdendumFormData($dataKapal);
        if (empty($formData['work_groups']) || $formData['sisa'] <= 0.05) {
            $this->command->line("  Skip: {$dataKapal->nama} tidak punya sisa progress untuk adendum.");

            return;
        }

        // Bulan-bulan adendum diturunkan dari durasi + kalender (aturan sama
        // seperti kontrak). Sisa bobot per work group didistribusikan ke
        // minggu-minggu lokal adendum dengan bentuk logistic (ramp-up
        // remobilisasi → puncak → ramp-down closeout), bulanan = Σ minggunya
        // — konsisten dengan pola "mingguan menang" di saveAdendum.
        $bulanList = $kontrakService->getAdendumBulanDraft($dataKapal, null, self::DURASI_HARI, null)['bulan'];
        $jumlahBulan = count($bulanList);
        if ($jumlahBulan === 0) {
            $this->command->warn("  Skip: {$dataKapal->nama} durasi adendum tidak menghasilkan bulan.");

            return;
        }

        $jumlahMinggu = (int) collect($bulanList)->sum('total_minggu');
        $cdf = fn (float $t): float => 1 / (1 + exp(-8 * ($t - 0.5)));
        $weights = [];
        $sumW = 0.0;
        for ($i = 0; $i < $jumlahMinggu; $i++) {
            $weights[$i + 1] = $cdf(($i + 1) / $jumlahMinggu) - $cdf($i / $jumlahMinggu);
            $sumW += $weights[$i + 1];
        }

        $plan = [];
        $planMingguan = [];
        foreach ($formData['work_groups'] as $wg) {
            $sisa = (float) ($formData['sisa_per_group'][$wg['id']] ?? 0);
            if ($sisa <= 0) {
                continue;
            }

            // Distribusi logistic per minggu lokal (residual di minggu terakhir)
            $akumulasi = 0.0;
            $mingguKe = 1;
            foreach ($weights as $w) {
                $pct = $mingguKe === $jumlahMinggu
                    ? round($sisa - $akumulasi, 3)
                    : round($sisa * $w / $sumW, 3);
                $akumulasi += $pct;
                $planMingguan[$wg['id']][$mingguKe++] = $pct;
            }

            // Plan bulanan = Σ minggunya per bulan (konsisten dgn mingguan)
            foreach ($bulanList as $b) {
                $pctBulan = 0.0;
                for ($m = $b['minggu_dari']; $m <= $b['minggu_sampai']; $m++) {
                    $pctBulan += $planMingguan[$wg['id']][$m] ?? 0;
                }
                $plan[$wg['id']][$b['bulan_ke']] = round($pctBulan, 3);
            }
        }

        $adendum = $kurvaService->saveAdendum($dataKapal, [
            'durasi_hari' => self::DURASI_HARI,
            'plan' => $plan,
            'plan_mingguan' => $planMingguan,
        ]);

        // Lampiran PDF nyata di disk (pola LaporanExternal) — skip di
        // testing agar suite tidak menulis file ke storage dev.
        if (! app()->environment('testing')) {
            [$filePath, $fileSize] = SeedFileFactory::storePdf(
                'kurva-s-adendum',
                'Adendum 1 — '.$dataKapal->nama,
                [
                    ['heading' => 'Perihal', 'lines' => [
                        'Perpanjangan waktu pelaksanaan pekerjaan pembangunan '.$dataKapal->nama,
                        'Tambahan waktu: '.self::DURASI_HARI.' hari kalender.',
                    ]],
                    ['heading' => 'Dasar', 'lines' => [
                        'Keterlambatan karena faktor cuaca dan keterlambatan material di luar kendali galangan.',
                        'Disepakati kedua belah pihak tanpa mengubah lingkup pekerjaan.',
                    ]],
                ]
            );

            $adendum->files()->create([
                'judul' => 'Adendum 1 — Perpanjangan Waktu Pelaksanaan '.self::DURASI_HARI.' Hari',
                'file_path' => $filePath,
                'file_name' => 'adendum-1-'.$dataKapal->nama.'.pdf',
                'file_size' => $fileSize,
                'file_status' => 'completed',
                'file_processed_at' => now(),
            ]);
        }

        $this->command->line("  Seeded: {$dataKapal->nama} — Adendum 1, {$adendum->jumlahMinggu()} minggu ({$jumlahBulan} bulan, sisa {$formData['sisa']}%).");
        $this->command->info('KurvaSAdendum seeded successfully.');
    }
}
