<?php

namespace App\Policies;

use App\Models\DataKapal;
use App\Models\User;

class CctvConfigurationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cctv_view');
    }

    public function viewProject(User $user, DataKapal $project): bool
    {
        return $this->viewAny($user) && $user->canAccessDataKapal($project);
    }

    public function update(User $user, DataKapal $project): bool
    {
        return $this->viewProject($user, $project) && $user->can('cctv_update');
    }

    public function watch(User $user): bool
    {
        return $user->can('dashboard_view') && $user->can('cctv_watch');
    }
}
