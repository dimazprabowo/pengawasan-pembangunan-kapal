<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * Single source of truth untuk semua permissions.
     *
     * Idempotent — aman dijalankan berulang kali di production:
     *   php artisan db:seed --class=PermissionSeeder
     *
     * Konvensi penamaan:
     *   {entity}_{action}
     *   entity : dashboard, owners, configuration, users, roles, notifications, chat, laporan
     *   action : view, create, update, delete, export_excel, export_pdf, send
     *
     * Format ini memudahkan grouping otomatis di UI berdasarkan entity prefix.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // Dashboard
            'dashboard_view',

            // Master Data — Owner
            'owners_view',
            'owners_create',
            'owners_update',
            'owners_delete',
            'owners_export_excel',
            'owners_export_pdf',

            // Master Data — Data Proyek
            'data_kapal_view',
            'data_kapal_create',
            'data_kapal_update',
            'data_kapal_delete',
            'data_kapal_export_excel',
            'data_kapal_export_pdf',
            'data_kapal_upload_template',
            'data_kapal_download_template',
            'data_kapal_manage_kurva_s',

            // Master Data — Data Umum (drawing, vendor, material, pengujian, rapat)
            'proyek_data_view',
            'proyek_data_create',
            'proyek_data_update',
            'proyek_data_delete',
            'drawing_types_view',
            'drawing_types_create',
            'drawing_types_update',
            'drawing_types_delete',
            'drawing_statuses_view',
            'drawing_statuses_create',
            'drawing_statuses_update',
            'drawing_statuses_delete',
            'material_categories_view',
            'material_categories_create',
            'material_categories_update',
            'material_categories_delete',
            'material_statuses_view',
            'material_statuses_create',
            'material_statuses_update',
            'material_statuses_delete',
            'vendor_lingkups_view',
            'vendor_lingkups_create',
            'vendor_lingkups_update',
            'vendor_lingkups_delete',
            'pengujian_statuses_view',
            'pengujian_statuses_create',
            'pengujian_statuses_update',
            'pengujian_statuses_delete',
            'rapat_jenis_view',
            'rapat_jenis_create',
            'rapat_jenis_update',
            'rapat_jenis_delete',

            // Master Data — Galangan
            'galangan_view',
            'galangan_create',
            'galangan_update',
            'galangan_delete',
            'galangan_export_excel',
            'galangan_export_pdf',

            // Master Data — Kelembaban
            'kelembaban_view',
            'kelembaban_create',
            'kelembaban_update',
            'kelembaban_delete',
            'kelembaban_export_excel',
            'kelembaban_export_pdf',

            // Master Data — Cuaca
            'cuaca_view',
            'cuaca_create',
            'cuaca_update',
            'cuaca_delete',
            'cuaca_export_excel',
            'cuaca_export_pdf',

            // Konfigurasi System
            'cctv_view',
            'cctv_update',
            'cctv_watch',
            'configuration_view',
            'configuration_update',
            'configuration_export_excel',
            'configuration_export_pdf',

            // Manajemen User
            'users_view',
            'users_create',
            'users_update',
            'users_delete',
            'users_approve',
            'users_export_excel',
            'users_export_pdf',
            'users_impersonate',

            // Manajemen Owner Sendiri
            'manage_own_owner',

            // Roles & Permissions
            'roles_view',
            'roles_create',
            'roles_update',
            'roles_delete',
            'roles_export_excel',
            'roles_export_pdf',

            // Notifikasi
            'notifications_view',
            'notifications_send',

            // Chat / Pesan
            'chat_view',
            'chat_create',
            'chat_delete',

            // Manajemen Laporan
            'laporan_view',
            'laporan_show',
            'laporan_create',
            'laporan_update',
            'laporan_delete',
            'laporan_download',
            'laporan_lampiran_preview',
            'laporan_lampiran_download',
            'laporan_export_excel',
            'laporan_export_pdf',
            'laporan_view_all_data_kapal',
            'laporan_nc_update',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
