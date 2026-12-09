<?php

namespace App\Livewire\Dashboard;

use App\Support\VideoGuides;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Guides extends Component
{
    public function render()
    {
        return view('livewire.dashboard.guides', ['guides' => VideoGuides::all()]);
    }
}
