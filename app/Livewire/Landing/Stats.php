<?php

namespace App\Livewire\Landing;

use App\Services\LandingStats;
use Livewire\Component;

// live totals on the landing page, refreshed every 30 seconds while the visitor can see them
class Stats extends Component
{
    public array $stats = [];

    public function render()
    {
        $this->stats = LandingStats::visible();

        return view('livewire.landing.stats');
    }
}
