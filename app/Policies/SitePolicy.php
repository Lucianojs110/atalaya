<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\User;

class SitePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->accessibleSites()->active()->exists();
    }

    public function view(User $user, Site $site): bool
    {
        return $user->canAccessSite($site);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Site $site): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Site $site): bool
    {
        return $user->isSuperAdmin();
    }

    public function restore(User $user, Site $site): bool
    {
        return $user->isSuperAdmin();
    }

    public function forceDelete(User $user, Site $site): bool
    {
        return false;
    }
}
