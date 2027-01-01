<?php

use App\Http\Controllers\TradeController;
use App\Livewire\Dashboard\Cards\Index as CardsIndex;
use App\Livewire\Dashboard\Cards\Show as CardOrderShow;
use App\Livewire\Dashboard\AppComingSoon;
use App\Livewire\Dashboard\Bot;
use App\Livewire\Dashboard\Deposit;
use App\Livewire\Dashboard\DepositDetails;
use App\Livewire\Dashboard\DepositPage;
use App\Livewire\Dashboard\FundingRatesPage;
use App\Livewire\Dashboard\Investment;
use App\Livewire\Dashboard\InvestmentCalculator;
use App\Livewire\Dashboard\InvestmentItem;
use App\Livewire\Dashboard\LeaderboardWidget;
use App\Livewire\Dashboard\LiveTrading;
use App\Livewire\Dashboard\MarketHub;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Dashboard\Profile;
use App\Livewire\Dashboard\Referral\DirectReferrals;
use App\Livewire\Dashboard\Referral\Ranking;
use App\Livewire\Dashboard\Settings;
use App\Livewire\Dashboard\Support\CreateTicket;
use App\Livewire\Dashboard\Support\Tickets;
use App\Livewire\Dashboard\Support\ViewTicket;
use App\Livewire\Dashboard\TradeDashboard;
use App\Livewire\Dashboard\Wallet;
use App\Livewire\Dashboard\Withdrawal;
use App\Livewire\Dashboard\WithdrawalDetails;
use App\Livewire\Dashboard\WithdrawalPage;
use App\Models\Notification;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('dashboard')->group(function () {
    Route::get('/', Overview::class)->name('dashboard');
    Route::get('/overview', Overview::class)->name('dashboard');

    Route::get('/deposit', Deposit::class)->name('deposit');

    Route::get('/deposit/{deposit}', DepositPage::class)->name('deposit.page');

    Route::get('/wallet', Wallet::class)->name('wallet');
    Route::get('/withdrawal', Withdrawal::class)->name('withdrawal');
    Route::get('/withdrawal/details', WithdrawalDetails::class)->name('withdrawal.details');
    Route::get('/withdrawal/{withdrawal}', WithdrawalPage::class)->name('withdrawal.page');

    Route::get('/bot', Bot::class)->name('bot');

    Route::get('/investment',  Investment::class)->name('investments.create');

    Route::get('/investment/{id}',  InvestmentItem::class)->name('investments.item');


    Route::get('/investment-calculator',  InvestmentCalculator::class)->name('calc');
    Route::get('/app/coming-soon',  AppComingSoon::class)->name('app-coming-soon');

    Route::get('/live-trading',  LiveTrading::class)->name('dex.live-trading');

    Route::get('/live-trading-track',  TradeDashboard::class)->name('cex.live-trading');
Route::get('/account/funding-rates', FundingRatesPage::class)->name('funding.live-trading');    

    Route::get('/market-hub',  MarketHub::class)->name('market-hub');


    Route::get('/profile',  Profile::class)->name('profile');
    Route::get('/settings',  Settings::class)->name('settings');


    
    Route::get('/referrals', \App\Livewire\Dashboard\Referral\Overview::class)->name('dashboard.referrals');
    Route::get('/bonuses', \App\Livewire\Dashboard\Referral\Bonuses::class)->name('dashboard.bonuses');
    Route::get('/referrals/direct', DirectReferrals::class)->name('dashboard.referrals.direct');
    Route::get('/referrals/network', \App\Livewire\Dashboard\Referral\MyNetwork::class)->name('dashboard.referrals.network');
    Route::get('/referrals/countries', \App\Livewire\Dashboard\Referral\NetworkByCountry::class)->name('dashboard.referrals.countries');
    Route::get('/referrals/tree', \App\Livewire\Dashboard\Referral\TreeView::class)->name('dashboard.referrals.tree');

    Route::get('/ranking', Ranking::class)->name('ranking');

    Route::get('/guides', \App\Livewire\Dashboard\Guides::class)->name('dashboard.guides');

    Route::get('/cards', CardsIndex::class)->name('cards');
    Route::get('/cards/{order:reference}', CardOrderShow::class)->name('cards.order');


    Route::prefix('support')->group(function () {
        Route::get('/', Tickets::class)->name('support.index');
        Route::get('/create', CreateTicket::class)->name('support.create');
        Route::get('/{ticket}', ViewTicket::class)->name('support.view');
    });

    Route::prefix('leaderboard')->group(function() {
        Route::get('/', LeaderboardWidget::class)->name('leaderboard');
    });


});

Route::middleware('auth')->post('/notifications/read/{id}', function ($id) {
    $notification = Notification::visibleTo(auth()->user())->findOrFail($id);

    auth()->user()->notifications()->syncWithoutDetaching([
        $notification->id => [
            'read_at' => now()
        ]
    ]);

    return response()->json($notification);
});
