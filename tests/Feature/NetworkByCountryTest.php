<?php

use App\Livewire\Dashboard\Referral\NetworkByCountry;
use App\Models\Deposit;
use App\Models\Referral;
use App\Models\User;
use App\Services\NetworkCountries;
use App\Support\Countries;
use Livewire\Livewire;

beforeEach(function () {
    $this->artisan('migrate', ['--force' => true, '--path' => [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2025_09_22_145432_add_two_factor_columns_to_users_table.php',
        'database/migrations/2026_02_03_231036_create_permission_tables.php',
        'database/migrations/2026_02_09_115608_create_deposits_table.php',
        'database/migrations/2026_02_12_104716_create_bot_licenses_table.php',
        'database/migrations/2026_02_24_003751_create_referrals.php',
        'database/migrations/2026_05_20_140025_add_receipt_fields_to_deposits_table.php',
        'database/migrations/2026_11_28_120000_add_source_to_deposits_table.php',
        'database/migrations/2026_12_27_120000_add_excluded_from_volume_to_deposits.php',
    ]]);
});

function countryUser(?string $country, array $uplines = [], string $name = 'Member'): User
{
    $user = User::forceCreate(['name' => $name, 'email' => uniqid('c', true) . '@example.com', 'password' => bcrypt('x'), 'country' => $country]);

    $levels = [];
    foreach ($uplines as $i => $upline) {
        $levels['level_' . ($i + 1) . '_id'] = $upline->id;
    }

    Referral::create(['user_id' => $user->id, 'referred_by_id' => $uplines[0]->id ?? null] + $levels);

    return $user;
}

it('reads a country however it was typed', function (string $typed, ?string $code) {
    expect(Countries::code($typed))->toBe($code);
})->with([
    ['Nigeria', 'ng'], [' NIGERIA ', 'ng'], ['ng', 'ng'], ['U.K.', 'gb'], ['usa', 'us'],
    ['Türkiye', 'tr'], ['Österreich', 'at'], ["Cote d'Ivoire", 'ci'], ['Ivory Coast', 'ci'],
    ['somewhere', null], ['', null],
]);

it('groups the whole network by country', function () {
    $me = countryUser('Nigeria');
    $a = countryUser('Germany', [$me]);
    countryUser('deutschland', [$a, $me]);
    countryUser('Ghana', [$me]);
    countryUser(null, [$me]);
    countryUser('Lagos street', [$me]);
    countryUser('France');

    foreach ([300 => false, 100 => true] as $paid => $excluded) {
        Deposit::forceCreate([
            'user_id' => $a->id, 'amount' => $paid, 'actually_paid' => $paid, 'currency' => 'usdt', 'status' => 'finished',
            'reference' => uniqid('D'), 'source' => 'admin', 'excluded_from_volume' => $excluded,
        ]);
    }

    $all = NetworkCountries::summary($me->id);

    expect($all['total'])->toBe(5)
        ->and($all['unknown']['members'])->toBe(2)
        ->and(array_column($all['countries'], 'members', 'code'))->toBe(['de' => 2, 'gh' => 1])
        ->and($all['countries'][0]['volume'])->toBe(300.0)
        ->and(array_column(NetworkCountries::summary($me->id, 2)['countries'], 'members', 'code'))->toBe(['de' => 1]);
});

it('works out the next milestone', function () {
    expect(NetworkCountries::milestone(0))->toMatchArray(['current' => null, 'next' => 'Local', 'left' => 1])
        ->and(NetworkCountries::milestone(4))->toMatchArray(['current' => 'Regional', 'next' => 'International', 'left' => 1])
        ->and(NetworkCountries::milestone(60))->toMatchArray(['current' => 'Worldwide', 'next' => null]);
});

it('shows the page and the members of one country', function () {
    $me = countryUser('Nigeria');
    countryUser('Ghana', [$me], 'Kofi');
    countryUser('germany', [$me], 'Hans');
    countryUser('Ghana', [], 'Stranger');
    countryUser(null, [$me], 'Nowhere');

    Livewire::actingAs($me)->test(NetworkByCountry::class)
        ->assertSee('Ghana')->assertSee('Germany')->assertSee('100%')
        ->call('showCountry', 'gh')->assertSee('Kofi')->assertDontSee('Hans')->assertDontSee('Stranger')
        ->call('showCountry', 'none')->assertSee('Nowhere')->assertDontSee('Kofi')
        ->call('setLevel', 2)->assertSee('No countries yet')
        ->call('setLevel', 99)->assertSet('level', 10);
});

it('opens with an empty network', function () {
    Livewire::actingAs(countryUser(null))->test(NetworkByCountry::class)
        ->assertSee('No countries yet')
        ->assertSee('Add your country to your profile');
});
