<?php

namespace App\Livewire\Admin;

use App\Services\AccessControl\ConfigurationCatalog;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ConfigurationHome extends Component
{
    public function render()
    {
        $sections = app(ConfigurationCatalog::class)->visibleSections(auth()->user());

        abort_if($sections->isEmpty(), 403);

        return view('livewire.admin.configuration-home', compact('sections'));
    }
}
