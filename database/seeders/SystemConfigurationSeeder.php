<?php

namespace Database\Seeders;

use App\Models\SystemConfiguration;
use Illuminate\Database\Seeder;

class SystemConfigurationSeeder extends Seeder
{
    public function run(): void
    {
        $configurations = [
            // General configurations
            [
                'key' => 'app.name',
                'category' => 'general',
                'value' => 'SIMPRO',
                'data_type' => 'string',
                'description' => 'Nama aplikasi',
                'is_editable' => true,
                'is_active' => true,
            ],
            [
                'key' => 'app.timezone',
                'category' => 'general',
                'value' => 'Asia/Jakarta',
                'data_type' => 'string',
                'description' => 'Timezone aplikasi',
                'is_editable' => true,
                'is_active' => true,
            ],
            // Registration configurations
            // Pendaftaran publik dibuka dengan mengisi registration.deadline
            // (is_active=true + tanggal di masa depan) dari halaman Pengaturan.
            [
                'key' => 'registration.deadline',
                'category' => 'registration',
                'value' => '',
                'data_type' => 'datetime',
                'description' => 'Batas waktu pendaftaran publik. Pendaftaran dibuka bila aktif dan belum lewat.',
                'is_editable' => true,
                'is_active' => false,
            ],
            [
                'key' => 'registration.closed_message',
                'category' => 'registration',
                'value' => 'Pendaftaran telah ditutup. Silakan hubungi administrator untuk informasi lebih lanjut.',
                'data_type' => 'string',
                'description' => 'Pesan yang ditampilkan saat pendaftaran ditutup',
                'is_editable' => true,
                'is_active' => true,
            ],
            [
                'key' => 'registration.requires_approval',
                'category' => 'registration',
                'value' => '1',
                'data_type' => 'boolean',
                'description' => 'Bila aktif, pendaftar baru harus disetujui admin sebelum bisa login',
                'is_editable' => true,
                'is_active' => true,
            ],
            [
                'key' => 'registration.default_role',
                'category' => 'registration',
                'value' => 'user',
                'data_type' => 'string',
                'description' => 'Role default yang diberikan ke pendaftar baru (saat aktif/setelah di-approve)',
                'is_editable' => true,
                'is_active' => true,
            ],
        ];

        foreach ($configurations as $config) {
            SystemConfiguration::firstOrCreate(
                ['key' => $config['key']],
                collect($config)->except('key')->toArray()
            );
        }
    }
}
