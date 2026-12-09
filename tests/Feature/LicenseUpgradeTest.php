<?php

use App\Enums\BotInvestmentStatus;
use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Models\Bot;
use App\Models\BotInvestment;
use App\Models\BotLicense;
use App\Models\User;
use App\Models\WalletLedger;
use App\Services\Bot\BotInvestmentService;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Only the tables an upgrade touches; the full migration set has MySQL-only SQL.
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true, '--path' => [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2025_09_22_145432_add_two_factor_columns_to_users_table.php',
        'database/migrations/2026_02_12_104309_create_bots_table.php',
        'database/migrations/2026_02_12_104716_create_bot_licenses_table.php',
        'database/migrations/2026_02_12_105114_create_bot_investments_table.php',
        'database/migrations/2026_02_13_114814_add_price_to_bots_and_meta_to_bot_licenses.php',
        'database/migrations/2026_02_12_113851_create_wallet_ledgers_table.php',
        'database/migrations/2026_02_23_181120_add_balances_to_users_table.php',
        'database/migrations/2026_02_23_181615_add_locked_balance_to_users_table.php',
        'database/migrations/2026_02_26_123313_add_deposit_bonus_balance_to_users.php',
        'database/migrations/2026_03_05_232959_create_bot_license_upgrades_table.php',
        'database/migrations/2026_09_09_115504_add_referral_eligible_amount_to_bot_investments.php',
        'database/migrations/2026_10_08_120000_create_roi_promos_table.php',
        'database/migrations/2026_12_09_120000_add_moved_from_bot_to_bot_investments.php',
    ]]);

    Schema::table('bot_investments', function (Blueprint $table) {
        $table->uuid('uuid')->nullable();
        $table->string('code')->nullable();
    });

    $this->starter = Bot::create([
        'name' => 'Starter Bot', 'slug' => 'starter', 'price' => 50, 'min_amount' => 100, 'max_amount' => 100000,
        'lock_days' => 90, 'license_duration_days' => 365, 'daily_return_percent' => 1, 'payout_interval_hours' => 24,
    ]);

    $this->brilliant = Bot::create([
        'name' => 'Brilliant Bot', 'slug' => 'brilliant', 'price' => 100, 'min_amount' => 5000, 'max_amount' => 500000,
        'lock_days' => 90, 'license_duration_days' => 365, 'daily_return_percent' => 2, 'payout_interval_hours' => 24,
    ]);
});

function upgradeUser(float $main): User
{
    $user = User::forceCreate(['name' => 'Ada Obi', 'email' => uniqid('ada').'@example.com', 'password' => bcrypt('secret')]);

    if ($main > 0) {
        WalletService::credit($user, $main, LedgerReference::DEPOSIT, null, 'test funds', LedgerAsset::MAIN);
    }

    return $user->fresh();
}

function runningInvestment(User $user, BotLicense $license, float $amount, array $extra = []): BotInvestment
{
    WalletService::credit($user, $amount, LedgerReference::BOT_INVESTMENT, null, 'locked investment', LedgerAsset::LOCKEDBALANCE);

    return BotInvestment::create([
        'user_id' => $user->id, 'bot_id' => $license->bot_id, 'bot_license_id' => $license->id,
        'amount' => $amount, 'capital' => $amount, 'started_at' => now()->subDays(5),
        'matures_at' => now()->addDays(85), 'next_cycle_at' => now()->addHours(3), 'status' => 'active',
        ...$extra,
    ]);
}

function starterLicense($test, User $user): BotLicense
{
    return BotLicense::create([
        'user_id' => $user->id, 'bot_id' => $test->starter->id, 'starts_at' => now()->subDays(10),
        'expires_at' => now()->addDays(300), 'status' => 'active',
    ]);
}

function balanceOf(User $user, LedgerAsset $asset): float
{
    return (float) WalletService::getBalance($user, $asset->value);
}

it('moves running investments to the new bot instead of completing them', function () {
    $user = upgradeUser(10000);
    $license = starterLicense($this, $user);
    $big = runningInvestment($user, $license, 6000);
    $small = runningInvestment($user, $license, 3000);
    $maturity = $small->matures_at->toDateTimeString();

    $moved = BotInvestmentService::upgrade($license, $this->brilliant, 'main');

    $big->refresh();
    $small->refresh();

    expect($moved)->toBe(2)
        ->and($big->status)->toBe(BotInvestmentStatus::ACTIVE)
        ->and($small->status)->toBe(BotInvestmentStatus::ACTIVE)
        ->and($big->bot_id)->toBe($this->brilliant->id)
        ->and($small->moved_from_bot_id)->toBe($this->starter->id)
        ->and($small->moved_at)->not->toBeNull()
        ->and($small->matures_at->toDateTimeString())->toBe($maturity)
        ->and((float) $big->amount)->toBe(6000.0)
        ->and((float) $small->amount)->toBe(5000.0)
        ->and((float) $small->capital)->toBe(5000.0)
        ->and($license->fresh()->bot_id)->toBe($this->brilliant->id)
        // fee + one 2000 top-up, and the top-up is locked with the investment
        ->and(balanceOf($user, LedgerAsset::MAIN))->toBe(10000.0 - 100 - 2000)
        ->and(balanceOf($user, LedgerAsset::LOCKEDBALANCE))->toBe(9000.0 + 2000)
        ->and(WalletLedger::where('reference_type', LedgerReference::BOT_INVESTMENT_COMPLETED->value)->count())->toBe(0);
});

it('leaves matured and finished investments alone', function () {
    $user = upgradeUser(1000);
    $license = starterLicense($this, $user);
    $matured = runningInvestment($user, $license, 6000, ['matures_at' => now()->subHour()]);
    $done = runningInvestment($user, $license, 6000, ['status' => 'completed']);

    expect(BotInvestmentService::upgrade($license, $this->brilliant, 'main'))->toBe(0);

    expect($matured->fresh()->bot_id)->toBe($this->starter->id)
        ->and($done->fresh()->bot_id)->toBe($this->starter->id);
});

it('refuses the upgrade until the balance covers the fee and the top-ups', function () {
    $user = upgradeUser(1000);
    $license = starterLicense($this, $user);
    $small = runningInvestment($user, $license, 3000);

    $plan = BotInvestmentService::upgradePlan($license, $this->brilliant);

    expect($plan['top_up'])->toBe(2000.0)
        ->and($plan['total'])->toBe(2100.0)
        ->and(BotInvestmentService::upgradeShortfall($user, 'main', $plan))->toBe(1100.0);

    expect(fn () => BotInvestmentService::upgrade($license, $this->brilliant, 'main'))->toThrow(\Exception::class, 'short');

    expect($small->fresh()->bot_id)->toBe($this->starter->id)
        ->and($license->fresh()->bot_id)->toBe($this->starter->id)
        ->and(balanceOf($user, LedgerAsset::MAIN))->toBe(1000.0);
});

it('tops up to the exact minimum, rounding up to the cent', function () {
    $user = upgradeUser(10000);
    $license = starterLicense($this, $user);
    runningInvestment($user, $license, 4999.991);

    $plan = BotInvestmentService::upgradePlan($license, $this->brilliant);

    expect($plan['rows']->first()['top_up'])->toBe(0.01);
});
