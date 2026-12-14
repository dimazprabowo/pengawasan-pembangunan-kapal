<?php

namespace App\Livewire\Traits;

use App\Models\CctvConfiguration;
use App\Models\Chat;
use App\Models\Cuaca;
use App\Models\DataKapal;
use App\Models\Galangan;
use App\Models\Kelembaban;
use App\Models\LaporanHarian;
use App\Models\Notification;
use App\Models\Owner;
use App\Models\SystemConfiguration;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

trait HasMenuItems
{
    public function getMenuItems(): array
    {
        $user = Auth::user();

        // Cache per request — Sidebar and Navigation both call this, avoid double DB hit
        $request = request();
        $cacheKey = 'menu_'.$user->id;
        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        // All checks go through Gate → policies (respects Gate::before super-admin bypass)
        $perms = [
            'dashboard_view' => Gate::allows('viewStats'),
            'owners_view' => Gate::allows('viewAny', Owner::class),
            'data_kapal_view' => Gate::allows('viewAny', DataKapal::class),
            'galangan_view' => Gate::allows('viewAny', Galangan::class),
            'kelembaban_view' => Gate::allows('viewAny', Kelembaban::class),
            'cuaca_view' => Gate::allows('viewAny', Cuaca::class),
            'notifications_view' => Gate::allows('viewAny', Notification::class),
            'notifications_send' => Gate::allows('send', Notification::class),
            'chat_view' => Gate::allows('viewAny', Chat::class),
            'laporan_view' => Gate::allows('viewAny', LaporanHarian::class),
            'configuration_view' => Gate::allows('viewAny', SystemConfiguration::class),
            'users_view' => Gate::allows('viewAny', User::class),
            'roles_view' => Gate::allows('viewAny', Role::class),
        ];

        $req = request();
        $items = [];

        // Dashboard — all roles
        $items[] = [
            'name' => 'Dashboard',
            'route' => 'dashboard',
            'icon' => 'home',
            'active' => $req->routeIs('dashboard'),
        ];

        // Master Data
        $masterDataChildren = [];
        if ($perms['owners_view']) {
            $masterDataChildren[] = [
                'name' => 'Owner',
                'route' => 'master-data.owner',
                'active' => $req->routeIs('master-data.owner'),
            ];
        }
        if ($perms['data_kapal_view']) {
            $masterDataChildren[] = [
                'name' => 'Data Proyek',
                'route' => 'master-data.data-kapal',
                'active' => $req->routeIs('master-data.data-kapal*'),
            ];
        }
        if ($perms['galangan_view']) {
            $masterDataChildren[] = [
                'name' => 'Galangan',
                'route' => 'master-data.galangan',
                'active' => $req->routeIs('master-data.galangan'),
            ];
        }
        if ($perms['kelembaban_view']) {
            $masterDataChildren[] = [
                'name' => 'Kelembaban',
                'route' => 'master-data.kelembaban',
                'active' => $req->routeIs('master-data.kelembaban'),
            ];
        }
        if ($perms['cuaca_view']) {
            $masterDataChildren[] = [
                'name' => 'Cuaca',
                'route' => 'master-data.cuaca',
                'active' => $req->routeIs('master-data.cuaca'),
            ];
        }
        if (! empty($masterDataChildren)) {
            $items[] = [
                'name' => 'Master Data',
                'icon' => 'database',
                'active' => $req->routeIs('master-data.*'),
                'children' => $masterDataChildren,
            ];
        }

        // Notifikasi
        $canView = $perms['notifications_view'];
        $canSend = $perms['notifications_send'];

        if ($canView || $canSend) {
            $notifChildren = [];
            if ($canView) {
                $notifChildren[] = [
                    'name' => 'Kotak Masuk',
                    'route' => 'notifications.index',
                    'active' => $req->routeIs('notifications.index'),
                ];
            }
            if ($canSend) {
                $notifChildren[] = [
                    'name' => 'Kirim Notifikasi',
                    'route' => 'notifications.send',
                    'active' => $req->routeIs('notifications.send'),
                ];
            }

            if ($canView && $canSend) {
                $items[] = [
                    'name' => 'Notifikasi',
                    'icon' => 'bell',
                    'active' => $req->routeIs('notifications.*'),
                    'children' => $notifChildren,
                ];
            } else {
                $items[] = [
                    'name' => 'Notifikasi',
                    'route' => $canView ? 'notifications.index' : 'notifications.send',
                    'icon' => 'bell',
                    'active' => $req->routeIs('notifications.*'),
                ];
            }
        }

        // Chat
        if ($perms['chat_view']) {
            $items[] = [
                'name' => 'Chat',
                'route' => 'chat.index',
                'icon' => 'chat',
                'active' => $req->routeIs('chat.*'),
                'badge' => Chat::totalUnreadCountForUser($user->id),
            ];
        }

        // Manajemen Laporan (per data kapal)
        if ($perms['laporan_view']) {
            $items[] = [
                'name' => 'Manajemen Laporan',
                'route' => 'laporan.index',
                'icon' => 'document-report',
                'active' => $req->routeIs('laporan.*') || $req->routeIs('laporan-harian.*') || $req->routeIs('laporan-mingguan.*') || $req->routeIs('laporan-bulanan.*'),
            ];
        }

        // Pengaturan
        $settingsChildren = [];
        if (Gate::allows('viewAny', CctvConfiguration::class)) {
            $settingsChildren[] = ['name' => 'CCTV', 'route' => 'settings.cctv', 'active' => $req->routeIs('settings.cctv*')];
        }
        if ($perms['configuration_view']) {
            $settingsChildren[] = [
                'name' => 'Konfigurasi System',
                'route' => 'settings.system',
                'active' => $req->routeIs('settings.system'),
            ];
        }
        if ($perms['users_view']) {
            $pendingUsers = app(UserService::class)->getPendingApprovalCount();
            $settingsChildren[] = [
                'name' => 'Manajemen User',
                'route' => 'settings.users',
                'active' => $req->routeIs('settings.users'),
                'badge' => $pendingUsers,
                'badgeTitle' => 'pendaftaran menunggu persetujuan',
            ];
        }
        if ($perms['roles_view']) {
            $settingsChildren[] = [
                'name' => 'Roles & Permissions',
                'route' => 'settings.roles',
                'active' => $req->routeIs('settings.roles'),
            ];
        }
        if (! empty($settingsChildren)) {
            $items[] = [
                'name' => 'Pengaturan',
                'icon' => 'cog',
                'active' => $req->routeIs('settings.*'),
                'children' => $settingsChildren,
                // Badge di parent agar tetap terlihat saat grup menu collapsed
                'badge' => collect($settingsChildren)->sum('badge'),
                'badgeTitle' => 'pendaftaran menunggu persetujuan',
            ];
        }

        $result = array_filter($items);
        $request->attributes->set($cacheKey, $result);

        return $result;
    }

    /**
     * Listener realtime badge — diwarisi Sidebar & Navigation.
     * NewChatMessage / chat-unread-changed: badge unread chat naik-turun.
     * UserRegistered / UserApprovalStatusChanged: badge pending approval
     * naik saat pendaftaran, turun saat approve/reject/hapus user.
     */
    public function getListeners(): array
    {
        $userId = Auth::id();

        return [
            "echo-private:user.{$userId},NewChatMessage" => 'refreshMenuBadges',
            'chat-unread-changed' => 'refreshMenuBadges',
            'echo-private:users.management,UserRegistered' => 'refreshMenuBadges',
            'echo-private:users.management,UserApprovalStatusChanged' => 'refreshMenuBadges',
            // Livewire-side fallback dari aksi UserManagement — badge tetap
            // refresh walau subscription Echo/Reverb tidak jalan.
            'user-management-changed' => 'refreshMenuBadges',
        ];
    }

    public function refreshMenuBadges(): void
    {
        // Re-render: getMenuItems() menghitung ulang badge unread chat & pending users
    }
}
