<?php

namespace Database\Seeders;

use App\Models\DataKapal;
use App\Models\KurvaSWorkGroup;
use App\Models\User;
use App\Services\KontrakPeriodeService;
use App\Services\KurvaSService;
use Illuminate\Database\Seeder;

/**
 * Seed seluruh laporan periode adendum (harian rentang adendum →
 * mingguan minggu-minggu adendum → bulanan bulan-bulan global adendum)
 * seolah periode adendum sudah selesai dilaporkan: realisasi menutup
 * sisa bobot sehingga kumulatif mencapai ±100% di minggu adendum
 * terakhir.
 *
 * Harus dijalankan SETELAH KurvaSAdendumSeeder (butuh adendum + plan
 * tersimpan) — urutan diatur di DatabaseSeeder. Memakai kembali
 * seedForKapal ketiga seeder inti, tetapi melewati filter "periode
 * sudah lewat" karena skenario ini memang "selesai semua".
 */
class LaporanAdendumSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();
        if ($users->isEmpty()) {
            $this->command->warn('No users found. Please run UserSeeder first.');

            return;
        }

        $kapals = DataKapal::whereHas('kurvaSAdendums')->get();
        if ($kapals->isEmpty()) {
            $this->command->line('  Tidak ada data kapal dengan adendum — skip.');

            return;
        }

        $kontrakService = app(KontrakPeriodeService::class);
        $kurvaService = app(KurvaSService::class);

        $harianSeeder = new LaporanHarianSeeder;
        $mingguanSeeder = new LaporanMingguanSeeder;
        $bulananSeeder = new LaporanBulananSeeder;
        foreach ([$harianSeeder, $mingguanSeeder, $bulananSeeder] as $seeder) {
            $seeder->setCommand($this->command);
        }

        foreach ($kapals as $dataKapal) {
            $adendumList = $kontrakService->getAdendumList($dataKapal);
            if (empty($adendumList)) {
                continue;
            }

            // 1. Harian untuk seluruh rentang adendum (mulai adendum
            //    pertama s/d selesai adendum terakhir).
            $harianSeeder->seedForKapal(
                $dataKapal,
                $adendumList[0]['mulai'],
                $adendumList[array_key_last($adendumList)]['selesai'],
                $users
            );

            // 2. Mingguan untuk seluruh minggu adendum (nomor absolut).
            //    Target realisasi per grup = sisa bobot hasil
            //    getAdendumFormData — sama dengan sisa saat adendum
            //    disimpan (progress belum berubah), sehingga kumulatif
            //    akhir = realisasi kontrak + sisa ≈ 100%.
            $mingguList = $kontrakService->getAdendumMingguList($dataKapal);
            $sisaPerGroup = $kurvaService->getAdendumFormData($dataKapal)['sisa_per_group'] ?? [];
            $mingguanSeeder->seedForKapal(
                $dataKapal, $mingguList,
                fn (KurvaSWorkGroup $wg): float => (float) ($sisaPerGroup[$wg->id] ?? 0),
                $users, $kurvaService
            );

            // 3. Bulanan untuk bulan-bulan global adendum (bulan_ke
            //    melanjutkan nomor kontrak).
            $bulanList = collect($kontrakService->getGlobalBulanList($dataKapal))
                ->filter(fn ($b) => isset($b['adendum_id']))
                ->values()
                ->all();
            $bulananSeeder->seedForKapal($dataKapal, $bulanList, $users);

            $this->command->line(
                "  {$dataKapal->nama}: ".count($mingguList).' minggu + '.count($bulanList).' bulan adendum.'
            );
        }

        $this->command->info('Laporan Adendum seeded successfully.');
    }
}
