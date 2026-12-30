<?php

use App\Livewire\Landing\Stats;
use App\Models\Deposit;
use App\Models\User;
use App\Services\LandingStats;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->artisan('migrate', ['--force' => true, '--path' => [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2025_09_22_145432_add_two_factor_columns_to_users_table.php',
        'database/migrations/2026_02_03_231036_create_permission_tables.php',
        'database/migrations/2026_02_09_115608_create_deposits_table.php',
        'database/migrations/2026_02_26_124410_create_custom_settings_table.php',
        'database/migrations/2026_05_20_140025_add_receipt_fields_to_deposits_table.php',
        'database/migrations/2026_11_28_120000_add_source_to_deposits_table.php',
        'database/migrations/2026_12_27_120000_add_excluded_from_volume_to_deposits.php',
    ]]);

    Cache::flush();
});

function statsUser(): User
{
    return User::forceCreate(['name' => 'T', 'email' => uniqid('u') . '@example.com', 'password' => bcrypt('x')]);
}

function statsDeposit(User $user, float $paid): Deposit
{
    return Deposit::forceCreate([
        'user_id' => $user->id, 'amount' => $paid, 'actually_paid' => $paid, 'currency' => 'usdt',
        'status' => 'finished', 'reference' => uniqid('D'), 'source' => 'admin',
    ]);
}

it('shows nothing until an admin switches the stats on', function () {
    statsUser();

    expect(LandingStats::visible())->toBe([]);
});

it('counts real users and real deposits only', function () {
    $user = statsUser();
    statsUser();

    $admin = statsUser();
    Role::findOrCreate('admin', 'web');
    $admin->assignRole('admin');

    statsDeposit($user, 500);
    statsDeposit($user, 250)->excludeFromVolume('test money');
    Deposit::forceCreate([
        'user_id' => $user->id, 'amount' => 900, 'actually_paid' => 0, 'currency' => 'usdt',
        'status' => 'waiting', 'reference' => uniqid('D'), 'source' => 'admin',
    ]);

    LandingStats::save(['enabled' => true, 'show_users' => true, 'show_deposits' => true]);

    expect(LandingStats::visible())->toBe(['users' => 2, 'deposits' => 500.0]);
});

it('hides a stat until it reaches the admin minimum', function () {
    statsUser();
    statsUser();

    LandingStats::save(['enabled' => true, 'show_users' => true, 'users_min' => 3, 'show_deposits' => false]);
    expect(LandingStats::visible())->toBe([]);

    statsUser();
    Cache::flush();

    expect(LandingStats::visible())->toBe(['users' => 3]);
});

it('renders the live section on the landing page', function () {
    statsUser();
    LandingStats::save(['enabled' => true, 'show_users' => true, 'show_deposits' => true]);

    Livewire::test(Stats::class)
        ->assertSee('Registered users')
        ->assertSee('Total deposited')
        ->assertSeeHtml('wire:poll.30s.visible');
});

it('lets an admin change the stats from the admin page', function () {
    statsUser();
    Filament\Facades\Filament::setCurrentPanel('admin');

    Livewire::test(App\Filament\Pages\LandingStatsSettings::class)
        ->assertSee('Show stats on the landing page')
        ->set('data.enabled', true)
        ->assertSee('Right now: 1 users')
        ->set('data.show_users', true)
        ->set('data.users_min', 10)
        ->set('data.show_deposits', false)
        ->call('save');

    expect(LandingStats::settings())->toMatchArray(['enabled' => true, 'users_min' => 10, 'show_deposits' => false])
        ->and(LandingStats::visible())->toBe([]);
});
