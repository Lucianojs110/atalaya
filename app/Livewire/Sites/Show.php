<?php

namespace App\Livewire\Sites;

use App\Models\Site;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

class Show extends Component
{
    use AuthorizesRequests;

    public Site $site;

    public function mount(Site $site): void
    {
        $this->authorize('view', $site);

        $this->site = $site;
    }

    public function render()
    {
        $this->authorize('view', $this->site);

        $this->site->load('owner');

        $this->site->loadCount([
            'devices',
            'cameras',
            'gateways',
            'users',
        ]);

        return view('livewire.sites.show')
            ->layout('components.layouts.app');
    }
}
