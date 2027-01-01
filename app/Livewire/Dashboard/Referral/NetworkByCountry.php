<?php

namespace App\Livewire\Dashboard\Referral;

use App\Services\NetworkCountries;
use App\Support\Countries;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', params: ['title' => 'Network by Country'])]
class NetworkByCountry extends Component
{
    use WithPagination;

    public int $level = 0;

    // country code, or "none" for members without a country we recognise
    public string $country = '';

    protected $paginationTheme = 'tailwind';

    public function setLevel(int $level): void
    {
        $this->level = max(0, min(NetworkCountries::LEVELS, $level));
        $this->closeCountry();
    }

    public function showCountry(string $country): void
    {
        $this->country = $country;
        $this->resetPage();
    }

    public function closeCountry(): void
    {
        $this->country = '';
        $this->resetPage();
    }

    public function render()
    {
        $userId = auth()->id();
        $level = max(0, min(NetworkCountries::LEVELS, $this->level));
        $summary = NetworkCountries::summary($userId, $level);
        $countries = $summary['countries'];
        $home = Countries::forUser(auth()->user());

        // reach always counts the whole network, whatever level is being viewed
        $reached = count($level ? NetworkCountries::summary($userId)['countries'] : $countries);

        $abroad = collect($countries)->where('code', '!=', $home)->sum('members');

        $selected = $this->country === 'none'
            ? ['code' => 'none', 'name' => 'Country not set'] + $summary['unknown']
            : collect($countries)->firstWhere('code', $this->country);

        return view('livewire.dashboard.referral.network-by-country', [
            'level' => $level,
            'summary' => $summary,
            'countries' => $countries,
            'home' => $home,
            'reached' => $reached,
            'milestone' => NetworkCountries::milestone($reached),
            'abroadShare' => $home && $summary['known'] ? round($abroad / $summary['known'] * 100) : null,
            'selected' => $selected && $selected['members'] ? $selected : null,
            'members' => $selected && $selected['members'] ? $this->members($userId, $level, $selected, $summary['unmatched']) : null,
            'mapData' => collect($countries)->mapWithKeys(fn ($c) => [strtoupper($c['code']) => ['name' => $c['name'], 'members' => $c['members']]]),
        ]);
    }

    private function members(int $userId, int $level, array $selected, array $unmatched)
    {
        return NetworkCountries::referrals($userId, $level)
            ->whereHas('user', fn ($query) => $query->where(function ($query) use ($selected, $unmatched) {
                $query->whereIn('country', $selected['typed'] ?? []);

                // members without a usable typed country are placed by the detected one
                $query->orWhere(fn ($query) => $query
                    ->where('detected_country', $selected['code'] === 'none' ? null : $selected['code'])
                    ->where(fn ($query) => $query->whereNull('country')->orWhereIn('country', array_filter($unmatched, 'is_string'))));
            }))
            ->with(['user' => fn ($query) => $query->withExists(['botLicenses as is_active' => fn ($q) => $q->whereFuture('expires_at')])])
            ->latest('id')
            ->paginate(12);
    }
}
