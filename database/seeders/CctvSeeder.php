<?php

namespace Database\Seeders;

use App\Services\CctvService;
use Illuminate\Database\Seeder;

class CctvSeeder extends Seeder
{
    public function run(): void
    {
        app(CctvService::class)->seedDefaults([
            ['project' => 'Crew Boat 22 PAX', 'name' => 'CCTV 22 PAX - 01', 'device_serial' => 'BK0118247', 'channel_no' => 1],
            ['project' => 'Crew Boat 50 PAX', 'name' => 'CCTV 50 PAX - 01', 'device_serial' => 'BK0118184', 'channel_no' => 1],
            ['project' => 'Crew Boat 50 PAX', 'name' => 'CCTV 50 PAX - 02', 'device_serial' => 'BK0118208', 'channel_no' => 1],
        ]);
    }
}
