<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\Site;
use App\Models\User;

class DevicePolicy
{
    public function viewAny(User $user, Site $site): bool
    {
        return $user->isSuperAdmin()
            || $user->canAccessSite($site);
    }

    public function view(User $user, Device $device): bool
    {
        return $user->isSuperAdmin()
            || $user->canAccessSite($device->site);
    }

    public function create(User $user, Site $site): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Device $device): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Device $device): bool
    {
        return false;
    }

    public function restore(User $user, Device $device): bool
    {
        return false;
    }

    public function forceDelete(User $user, Device $device): bool
    {
        return false;
    }
}
