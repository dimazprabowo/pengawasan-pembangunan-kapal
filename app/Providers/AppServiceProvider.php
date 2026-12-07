<?php

namespace App\Providers;

use App\Models\CctvCamera;
use App\Models\CctvConfiguration;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Cuaca;
use App\Models\DrawingRegister;
use App\Models\DrawingStatus;
use App\Models\DrawingType;
use App\Models\Kelembaban;
use App\Models\LaporanBulanan;
use App\Models\LaporanHarian;
use App\Models\LaporanMingguan;
use App\Models\LaporanNc;
use App\Models\LaporanNcForm;
use App\Models\MaterialCategory;
use App\Models\MaterialStatus;
use App\Models\Notification;
use App\Models\Owner;
use App\Models\Pengujian;
use App\Models\PengujianStatus;
use App\Models\ProjectMaterial;
use App\Models\ProjectVendor;
use App\Models\ProyekFolder;
use App\Models\Rapat;
use App\Models\RapatJenis;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Models\VendorLingkup;
use App\Policies\CctvCameraPolicy;
use App\Policies\CctvConfigurationPolicy;
use App\Policies\ChatPolicy;
use App\Policies\CuacaPolicy;
use App\Policies\DashboardPolicy;
use App\Policies\DataProyekPolicy;
use App\Policies\DrawingStatusPolicy;
use App\Policies\DrawingTypePolicy;
use App\Policies\KelembabanPolicy;
use App\Policies\LaporanBulananPolicy;
use App\Policies\LaporanHarianPolicy;
use App\Policies\LaporanMingguanPolicy;
use App\Policies\LaporanNcFormPolicy;
use App\Policies\LaporanNcPolicy;
use App\Policies\MaterialCategoryPolicy;
use App\Policies\MaterialStatusPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\OwnerPolicy;
use App\Policies\PengujianStatusPolicy;
use App\Policies\ProyekFolderPolicy;
use App\Policies\RapatJenisPolicy;
use App\Policies\RolePolicy;
use App\Policies\SystemConfigurationPolicy;
use App\Policies\UserPolicy;
use App\Policies\VendorLingkupPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register Policies
        Gate::policy(CctvConfiguration::class, CctvConfigurationPolicy::class);
        Gate::policy(CctvCamera::class, CctvCameraPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Owner::class, OwnerPolicy::class);
        Gate::policy(SystemConfiguration::class, SystemConfigurationPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Notification::class, NotificationPolicy::class);
        Gate::policy(Chat::class, ChatPolicy::class);
        Gate::policy(ChatMessage::class, ChatPolicy::class);
        Gate::policy(LaporanHarian::class, LaporanHarianPolicy::class);
        Gate::policy(LaporanNc::class, LaporanNcPolicy::class);
        Gate::policy(LaporanNcForm::class, LaporanNcFormPolicy::class);
        Gate::policy(LaporanMingguan::class, LaporanMingguanPolicy::class);
        Gate::policy(LaporanBulanan::class, LaporanBulananPolicy::class);
        Gate::policy(Kelembaban::class, KelembabanPolicy::class);
        Gate::policy(Cuaca::class, CuacaPolicy::class);
        Gate::policy(DrawingRegister::class, DataProyekPolicy::class);
        Gate::policy(DrawingType::class, DrawingTypePolicy::class);
        Gate::policy(DrawingStatus::class, DrawingStatusPolicy::class);
        Gate::policy(MaterialCategory::class, MaterialCategoryPolicy::class);
        Gate::policy(MaterialStatus::class, MaterialStatusPolicy::class);
        Gate::policy(ProjectVendor::class, DataProyekPolicy::class);
        Gate::policy(VendorLingkup::class, VendorLingkupPolicy::class);
        Gate::policy(ProjectMaterial::class, DataProyekPolicy::class);
        Gate::policy(Pengujian::class, DataProyekPolicy::class);
        Gate::policy(PengujianStatus::class, PengujianStatusPolicy::class);
        Gate::policy(Rapat::class, DataProyekPolicy::class);
        Gate::policy(RapatJenis::class, RapatJenisPolicy::class);
        Gate::policy(ProyekFolder::class, ProyekFolderPolicy::class);

        // Dashboard policy — bound to a string key (no Eloquent model)
        Gate::define('viewStats', [DashboardPolicy::class, 'viewStats']);

        // Super admin bypasses all permission checks
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super admin') ? true : null;
        });

        // Override Laravel config with database system configurations
        $this->applySystemConfigurations();
    }

    /**
     * Apply system configurations from database to Laravel config.
     */
    private function applySystemConfigurations(): void
    {
        try {
            if (! Schema::hasTable('system_configurations')) {
                return;
            }

            // Map of system_configuration keys to Laravel config keys
            $configMap = [
                'app.name' => 'app.name',
                'app.timezone' => 'app.timezone',
            ];

            foreach ($configMap as $dbKey => $laravelKey) {
                $value = SystemConfiguration::get($dbKey);
                if ($value !== null) {
                    config([$laravelKey => $value]);
                }
            }

            // Nama pengirim email mengikuti nama aplikasi (konvensi template
            // MAIL_FROM_NAME="${APP_NAME}") — nilai env lama tidak boleh bocor.
            if (config('mail.from.name') === env('APP_NAME')) {
                config(['mail.from.name' => config('app.name')]);
            }

            // Apply timezone if set
            $timezone = config('app.timezone');
            if ($timezone) {
                date_default_timezone_set($timezone);
            }
        } catch (\Exception $e) {
            // Silently fail if database is not available (e.g. during migrations)
        }
    }
}
