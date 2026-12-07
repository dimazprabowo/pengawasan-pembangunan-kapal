<?php

namespace App\Policies;

use App\Models\User;

class LaporanFinalPolicy
{
    /**
     * Determine whether the user can view the laporan final page.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('laporan_view');
    }

    /**
     * Determine whether the user can generate the Word document.
     */
    public function generateWord(User $user): bool
    {
        return $user->can('laporan_download');
    }

    /**
     * Determine whether the user can download the Word document.
     */
    public function downloadWord(User $user): bool
    {
        return $user->can('laporan_download');
    }
}
