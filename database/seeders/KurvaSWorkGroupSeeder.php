<?php

namespace Database\Seeders;

use App\Models\DataKapal;
use App\Models\KurvaSRencana;
use App\Models\KurvaSRencanaMingguan;
use App\Models\KurvaSWorkGroup;
use App\Services\KontrakPeriodeService;
use Illuminate\Database\Seeder;

class KurvaSWorkGroupSeeder extends Seeder
{
    /**
     * Get the template for 7 standard shipbuilding work groups — total bobot = 100%.
     * Rencana dibentuk per MINGGU (logistic CDF) lalu nilai bulanan dihitung
     * sebagai Σ minggunya — "mingguan menang" di getWeeklyPlanMap membuat
     * kurva rencana benar-benar berbentuk S (ramp halus tiap minggu), bukan
     * linear-step dari bagi-rata bulanan.
     * Bobot = porsi maksimal work group terhadap total proyek (total semua bobot = 100%).
     *
     * @param  int  $dataKapalId  - used to generate different curve patterns per ship type
     * @param  int  $totalWeeks  - jumlah minggu proyek dari kontrak
     */
    private function getTemplate(int $dataKapalId, int $totalWeeks): array
    {
        // Kemiringan kurva-S (steepness logistic) sedikit bervariasi per kapal.
        $steepness = 8 + ($dataKapalId % 3); // Range: 8-10

        // Window aktif tiap work group sebagai fraksi durasi kontrak — fase
        // pekerjaan galangan: desain di awal, lambung & permesinan di tengah,
        // outfitting/pengecatan/uji coba di akhir. Kombinasi window staggered
        // + bentuk logistic menghasilkan kurva kumulatif berbentuk S nyata
        // (rendah di awal, curam di tengah, melandai di akhir).
        $win = function (float $startFrac, float $endFrac) use ($totalWeeks): array {
            $start = max(1, (int) floor($totalWeeks * $startFrac) + 1);
            $end = min($totalWeeks, max($start, (int) ceil($totalWeeks * $endFrac)));

            return [$start, $end];
        };

        $group = function (string $nama, float $bobot, float $startFrac, float $endFrac) use ($win, $totalWeeks, $steepness): array {
            [$start, $end] = $win($startFrac, $endFrac);

            return [
                'nama' => $nama,
                'bobot' => $bobot,
                'weeks' => $this->generateWeeks($start, $end, $totalWeeks, $steepness, $bobot),
            ];
        };

        return [
            $group('Engineering & Design', 10.00, 0.00, 0.30),
            $group('Konstruksi Lambung', 30.00, 0.05, 0.60),
            $group('Permesinan & Perpipaan', 20.00, 0.15, 0.85),
            $group('Kelistrikan & Instrumentasi', 15.00, 0.30, 0.90),
            $group('Perlengkapan Kapal (Outfitting)', 15.00, 0.45, 0.98),
            $group('Pengecatan & Surface Treatment', 5.00, 0.65, 1.00),
            $group('Uji Coba & Komisioning', 5.00, 0.85, 1.00),
        ];
    }

    /**
     * Generate distribusi mingguan berbentuk S (logistic CDF) untuk satu work
     * group di dalam window aktifnya. Minggu di tepi window mendapat porsi
     * kecil (ramp-up / ramp-down), minggu tengah mendapat porsi terbesar —
     * sehingga kumulatifnya benar-benar berbentuk S, bukan linear.
     * Sum of all weeks = $totalPct poin % proyek (= bobot group).
     *
     * @return array - array of $totalWeeks float values (sum = $totalPct)
     */
    private function generateWeeks(int $startWeek, int $endWeek, int $totalWeeks, int $steepness, float $totalPct): array
    {
        $weeks = array_fill(0, $totalWeeks, 0.0);
        $startWeek = min(max(1, $startWeek), $totalWeeks);
        $endWeek = min($totalWeeks, max($startWeek, $endWeek));
        $activeWeeks = $endWeek - $startWeek + 1;

        // Logistic CDF: F(t) = 1 / (1 + e^(-k(t - 0.5))) — porsi minggu ke-i
        // = F(tepi kanan) - F(tepi kiri) dalam koordinat window [0..1].
        $cdf = fn (float $t): float => 1 / (1 + exp(-$steepness * ($t - 0.5)));

        $sum = 0.0;
        for ($i = 0; $i < $activeWeeks; $i++) {
            $weight = $cdf(($i + 1) / $activeWeeks) - $cdf($i / $activeWeeks);
            $weeks[$startWeek - 1 + $i] = $weight;
            $sum += $weight;
        }

        if ($sum <= 0) {
            return $weeks;
        }

        for ($i = $startWeek - 1; $i < $endWeek; $i++) {
            $weeks[$i] = round(($weeks[$i] / $sum) * $totalPct, 3);
        }

        // Koreksi residual pembulatan pada minggu bernilai terbesar
        // agar total distribusi = $totalPct persis (= bobot group).
        $diff = round($totalPct - array_sum($weeks), 3);
        if ($diff != 0.0) {
            $peakIndex = array_keys($weeks, max($weeks))[0];
            $weeks[$peakIndex] = round($weeks[$peakIndex] + $diff, 3);
        }

        return $weeks;
    }

    public function run(): void
    {
        $dataKapals = DataKapal::all();
        $kontrakService = app(KontrakPeriodeService::class);

        if ($dataKapals->isEmpty()) {
            $this->command->warn('Tidak ada Data Kapal. Jalankan DataKapalSeeder terlebih dahulu.');

            return;
        }

        $now = now();

        foreach ($dataKapals as $dataKapal) {
            if (KurvaSWorkGroup::where('data_kapal_id', $dataKapal->id)->exists()) {
                $this->command->line("  Skip: {$dataKapal->nama} sudah memiliki work group.");

                continue;
            }

            // Rencana memerlukan kontrak (minggu/bulan di-derive dari tanggal & durasi kontrak)
            if (! $dataKapal->hasPelaksanaan()) {
                $this->command->warn("  Skip: {$dataKapal->nama} belum memiliki data kontrak.");

                continue;
            }

            $totalWeeks = $kontrakService->getTotalMinggu($dataKapal);
            $bulanList = $kontrakService->getBulanList($dataKapal);

            foreach ($this->getTemplate($dataKapal->id, $totalWeeks) as $sortOrder => $wgData) {
                $wg = KurvaSWorkGroup::create([
                    'data_kapal_id' => $dataKapal->id,
                    'nama' => $wgData['nama'],
                    'bobot' => $wgData['bobot'],
                    'sort_order' => $sortOrder,
                ]);

                // Rencana bulanan = Σ minggunya — grid bulanan di UI menampilkan
                // total yang konsisten dengan data mingguan.
                $insertRencana = [];
                $insertMingguan = [];
                foreach ($bulanList as $bulan) {
                    $pctBulan = 0.0;
                    for ($m = $bulan['minggu_dari']; $m <= $bulan['minggu_sampai']; $m++) {
                        $pct = $wgData['weeks'][$m - 1];
                        if ($pct > 0) {
                            $insertMingguan[] = [
                                'work_group_id' => $wg->id,
                                'minggu_ke' => $m,
                                'pct_rencana' => $pct,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                        $pctBulan += $pct;
                    }

                    $insertRencana[] = [
                        'work_group_id' => $wg->id,
                        'bulan_ke' => $bulan['bulan_ke'],
                        'pct_rencana' => round($pctBulan, 2),
                        'keterangan' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // Koreksi residual pembulatan Σ bulanan pada bulan terbesar
                // agar Σ bulanan = bobot persis (sama seperti Σ mingguan).
                $diff = round($wgData['bobot'] - array_sum(array_column($insertRencana, 'pct_rencana')), 2);
                if ($diff != 0.0) {
                    $peakIndex = array_keys(array_column($insertRencana, 'pct_rencana'), max(array_column($insertRencana, 'pct_rencana')))[0];
                    $insertRencana[$peakIndex]['pct_rencana'] = round($insertRencana[$peakIndex]['pct_rencana'] + $diff, 2);
                }

                KurvaSRencana::insert($insertRencana);
                if ($insertMingguan !== []) {
                    KurvaSRencanaMingguan::insert($insertMingguan);
                }
            }

            $this->command->line("  Seeded: {$dataKapal->nama} — 7 work groups, {$totalWeeks} minggu.");
        }

        $this->command->info('KurvaSWorkGroup seeded successfully.');
    }
}
