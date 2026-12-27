<?php

use App\Models\Deposit;
use App\Models\Referral;
use App\Models\UnilevelPercentage;
use App\Models\User;
use App\Services\RankEvaluatorService;
use App\Services\Sprint\TeamVolumeService;

beforeEach(function () {
    $this->artisan('migrate', ['--force' => true, '--path' => [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2025_09_22_145432_add_two_factor_columns_to_users_table.php',
        'database/migrations/2026_02_09_115608_create_deposits_table.php',
        'database/migrations/2026_02_24_003751_create_referrals.php',
        'database/migrations/2026_03_30_011134_create_unilevel_percentages_table.php',
        'database/migrations/2026_05_20_140025_add_receipt_fields_to_deposits_table.php',
        'database/migrations/2026_11_28_120000_add_source_to_deposits_table.php',
        'database/migrations/2026_12_27_120000_add_excluded_from_volume_to_deposits.php',
    ]]);

    UnilevelPercentage::create(['level' => 1, 'percentage' => 100]);
    UnilevelPercentage::create(['level' => 2, 'percentage' => 50]);

    $make = fn () => User::forceCreate(['name' => 'T', 'email' => uniqid('u') . '@example.com', 'password' => bcrypt('x')]);
    $this->leader = $make();
    $this->direct = $make();
    $this->second = $make();

    Referral::create(['user_id' => $this->direct->id, 'referred_by_id' => $this->leader->id, 'level_1_id' => $this->leader->id]);
    Referral::create(['user_id' => $this->second->id, 'referred_by_id' => $this->direct->id, 'level_1_id' => $this->direct->id, 'level_2_id' => $this->leader->id]);
});

function volumeDeposit(User $user, float $paid): Deposit
{
    return Deposit::forceCreate([
        'user_id' => $user->id, 'amount' => $paid, 'actually_paid' => $paid, 'currency' => 'usdt',
        'status' => 'finished', 'reference' => uniqid('D'), 'source' => 'admin',
    ]);
}

it('leaves an excluded deposit out of the upline team volume and counts it again when included', function () {
    volumeDeposit($this->direct, 1000);
    $big = volumeDeposit($this->second, 2000);

    // level 1: 1000 x 100%, level 2: 2000 x 50%
    expect((float) RankEvaluatorService::getTotalTeamVolume($this->leader->id))->toBe(2000.0);

    $big->excludeFromVolume('Internal transfer');

    expect((float) RankEvaluatorService::getTotalTeamVolume($this->leader->id))->toBe(1000.0)
        ->and((float) RankEvaluatorService::getTotalTeamVolume($this->direct->id))->toBe(0.0)
        ->and($big->fresh()->volume_note)->toBe('Internal transfer');

    $big->includeInVolume();

    expect((float) RankEvaluatorService::getTotalTeamVolume($this->leader->id))->toBe(2000.0)
        ->and($big->fresh()->volume_note)->toBeNull();
});

it('leaves an excluded deposit out of challenge volume', function () {
    $deposit = volumeDeposit($this->direct, 500);
    $service = app(TeamVolumeService::class);

    expect($service->getPersonalVolume($this->leader->id, now()->subDay(), now()->addDay()))->toBe(500.0);

    $deposit->excludeFromVolume();

    expect($service->getPersonalVolume($this->leader->id, now()->subDay(), now()->addDay()))->toBe(0.0);
});
