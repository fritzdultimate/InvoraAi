<?php

namespace App\Livewire\Dashboard;

use App\Services\Bonus\MatchingBonus;
use Illuminate\Support\Carbon;
use Livewire\Component;

// Matching deposit campaign card on the overview, set up on the admin Matching deposit page
class MatchingBonusBanner extends Component
{
    public bool $hidden = false;

    public function mount(): void
    {
        $this->hidden = session()->has($this->sessionKey());
    }

    public function dismiss(): void
    {
        session()->put($this->sessionKey(), true);
        $this->hidden = true;
    }

    private function sessionKey(): string
    {
        return 'matching_banner_hidden_' . MatchingBonus::settings()['campaign_version'];
    }

    public function render()
    {
        $s = MatchingBonus::settings();
        $status = MatchingBonus::status($s);

        $show = ! $this->hidden
            && $s['banner_enabled']
            && ($status === 'live' || ($status === 'upcoming' && $s['show_before_start']))
            && MatchingBonus::eligible(auth()->user(), $s);

        $target = $status === 'upcoming' ? $s['starts_at'] : $s['ends_at'];

        return view('livewire.dashboard.matching-bonus-banner', [
            'show' => $show,
            's' => $s,
            'live' => $status === 'live',
            'target' => $target ? Carbon::parse($target) : null,
        ]);
    }
}
