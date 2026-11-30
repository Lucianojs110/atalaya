<?php

namespace App\Livewire\Settings;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;

#[Layout('components.layouts.app')]
class Index extends Component
{
    #[Url]
    public string $tab = 'storage';

    public function boot(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    public function mount(): void
    {
        if (! in_array($this->tab, ['storage', 'permissions'], true)) {
            $this->tab = 'storage';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['storage', 'permissions'], true)) {
            $this->tab = $tab;
        }
    }

    public function render()
    {
        return view('livewire.settings.index');
    }
}
