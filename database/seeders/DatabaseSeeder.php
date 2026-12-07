<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            OwnerSeeder::class,
            GalanganSeeder::class,
            DataKapalSeeder::class,
            DataProyekSeeder::class,
            KurvaSWorkGroupSeeder::class,
            KelembabanSeeder::class,
            CuacaSeeder::class,
            SystemConfigurationSeeder::class,
            UserSeeder::class,
            CctvSeeder::class,
            LaporanHarianSeeder::class,
            LaporanMingguanSeeder::class,
            KurvaSAdendumSeeder::class,
            LaporanAdendumSeeder::class,
            LaporanBulananSeeder::class,
            LaporanNcSeeder::class,
        ]);
    }
}
