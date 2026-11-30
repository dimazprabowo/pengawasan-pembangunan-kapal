<?php

namespace App\Policies;

use App\Models\CctvCamera;
use App\Models\User;

class CctvCameraPolicy
{
    public function update(User $user, CctvCamera $camera): bool
    {
        return $user->can('cctv_view') && $user->can('cctv_update') && $user->canAccessDataKapal($camera->dataKapal);
    }

    public function delete(User $user, CctvCamera $camera): bool
    {
        return $this->update($user, $camera);
    }

    public function watch(User $user, CctvCamera $camera): bool
    {
        return $user->can('dashboard_view') && $user->can('cctv_watch') && $camera->is_active && $user->canAccessDataKapal($camera->dataKapal);
    }
}
