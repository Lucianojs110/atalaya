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
            || (
                $user->can('devices.view')
                && $user->canAccessSite($site)
            );
    }

    public function view(User $user, Device $device): bool
    {
        return $user->isSuperAdmin()
            || (
                $user->can('devices.view')
                && $user->canAccessSite($device->site)
            );
    }

    public function create(User $user, Site $site): bool
    {
        return $user->isSuperAdmin()
            || (
                $user->can('devices.create')
                && $user->canAccessSite($site)
            );
    }

    public function update(User $user, Device $device): bool
    {
        return $user->isSuperAdmin()
            || (
                $user->can('devices.update')
                && $user->canAccessSite($device->site)
            );
    }

    public function check(User $user, Device $device): bool
    {
        return $user->isSuperAdmin()
            || (
                $user->can('devices.check')
                && $user->canAccessSite($device->site)
            );
    }

    public function delete(User $user, Device $device): bool
    {
        return $user->isSuperAdmin();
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
