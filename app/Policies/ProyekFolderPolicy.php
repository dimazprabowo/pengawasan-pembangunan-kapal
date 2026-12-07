<?php

namespace App\Policies;

use App\Models\ProyekFolder;
use App\Models\User;

class ProyekFolderPolicy
{
    /**
     * Folder proyek juga tampil (read-only) di Manajemen Laporan — user
     * boleh melihatnya bila punya akses ke salah satu halaman tersebut.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('data_kapal_view') || $user->can('laporan_view');
    }

    public function view(User $user, ProyekFolder $folder): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Folder adalah bagian dari manajemen Data Proyek — tidak punya permission
     * sendiri; seluruh aksi mutasi memakai `data_kapal_update`.
     */
    public function create(User $user): bool
    {
        return $user->can('data_kapal_update');
    }

    public function update(User $user, ProyekFolder $folder): bool
    {
        return $user->can('data_kapal_update');
    }

    public function delete(User $user, ProyekFolder $folder): bool
    {
        return $user->can('data_kapal_update');
    }
}
