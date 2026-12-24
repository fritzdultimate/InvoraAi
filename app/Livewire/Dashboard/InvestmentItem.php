<?php

namespace App\Livewire\Dashboard;

use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Models\BotInvestment;
use App\Models\BotTermination;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use App\Enums\BotInvestmentStatus;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Number;

#[Layout('components.layouts.app')]
class InvestmentItem extends Component {
    public $investment;

    // 0 = closed, 1 = first confirmation, 2 = final confirmation
    #[Locked]
    public $terminateStep = 0;
    public $terminateAgreed = false;

    public $compoundAmount;
    public $showConfirm = false;
    public $type = 'success';
    public $title = '';
    public $message = '';
    public $confirmText;

    // set by the server only -- the browser must not pick which method confirmAction() runs
    #[Locked]
    public $action;
    public $warning;

    public function mount($id) {
        $mainProfitBalance = WalletService::getBalance(auth()->user(), LedgerAsset::PROFIT->value);
        $this->investment = BotInvestment::where('user_id', auth()->id())
            ->where('uuid', $id)
            ->firstOrFail();

        if (bccomp($this->investment->total_profit, (string)$mainProfitBalance, 8) === 1) {
            $this->investment->total_profit = $mainProfitBalance;
            $this->investment->save();
        }
    }

    public function compoundProfit() {
        $inv = $this->investment;

        if ($inv->status !== BotInvestmentStatus::ACTIVE || $inv->isMatured()) return;

        $amount = (float) $this->compoundAmount;

        if ($amount < 1) {
            $this->dispatch('error', message: 'Minimum reinvest amount is $1');
            return;
        }

        if ($amount > $inv->total_profit) {
            $this->dispatch('error', message: 'Cannot exceed available profit');
            return;
        }

        try {

            DB::transaction(function () use ($inv, $amount) {

                WalletService::debit(
                    $inv->user,
                    $amount,
                    LedgerReference::REINVESTMENT,
                    $inv->id,
                    'reinvestment',
                    LedgerAsset::PROFIT
                );

                WalletService::credit(
                    $inv->user,
                    $amount,
                    LedgerReference::REINVESTMENT,
                    $inv->id,
                    'reinvestment',
                    LedgerAsset::LOCKEDBALANCE
                );

                // 🔥 Reduce profit
                $inv->total_profit = bcsub((string)$inv->total_profit, (string)$amount, 8);

                // 🔥 Increase capital
                $inv->amount = bcadd((string)$inv->amount, (string)$amount, 8);

                $inv->save();

                // Optional: track compounding history
                // DB::table('investment_compounds')->insert([
                //     'bot_investment_id' => $inv->id,
                //     'amount' => $amount,
                //     'created_at' => now(),
                // ]);
            });

            $this->compoundAmount = null;

            $this->dispatch('success', message: 'Profit compounded successfully.');

            $this->investment->refresh();
        } catch(\Throwable $e) {
            $this->dispatch('error', message: $e->getMessage());
            return;
        }
    }

    public function cancelConfirm() {
        $this->showConfirm = false;
    }

    public function confirmAction() {
        if ($this->action === 'compoundProfit') {
            $this->compoundProfit();
        }

        $this->showConfirm = false;
    }


    public function prepareCompoundProfit() {

        $inv = $this->investment;

        if ($inv->isMatured()) return;

        $amount = (float) $this->compoundAmount;

        if ($amount <= 0) {
            $this->dispatch('error', message: 'Invalid amount');
            return;
        }

        if ($amount < 1) {
            $this->dispatch('error', message: 'Minimum reinvest amount is $1');
            return;
        }

        if ($amount > $inv->total_profit) {
            $this->dispatch('error', message: 'Cannot exceed available profit');
            return;
        }

        $this->type = 'success';
        $this->title = 'Reinvest Profit';
        $this->message = 'This amount will be added to your capital and continue earning returns.';
        $this->confirmText = 'Confirm Reinvestment';
        $this->action = 'compoundProfit';

        $this->showConfirm = true;
    }

    protected function terminateInvestment() {
        $inv = $this->investment;
        $termination = BotTermination::where([
            'bot_investment_id' => $inv->id
        ])
        ->whereNotNull('terminated_at')
        ->first();

        if($termination) return;

        if ($inv->status !== BotInvestmentStatus::ACTIVE || $inv->isMatured()) return;

        DB::transaction(function () use($inv) {

            $penalty = $inv->bot->early_withdrawal_penalty_percent;

            $deduction = bcmul(
                (string)$inv->capital,
                bcdiv((string)$penalty, '100', 8),
                8
            );

            $returnAmount = bcsub((string)$inv->capital, $deduction, 8);

            $inv->update([
                'status' => 'termination_requested',
                // 'is_early_terminated' => true,
                // 'matures_at' => now()
            ]);

            // debit locked_balance & credit user

            $termination = BotTermination::create([
                'bot_investment_id' => $inv->id,
                'penalty_percent' => $penalty,
                'penalty_amount' => $deduction,
                'amount_returned' => $returnAmount,
                // 'terminated_at' => now()
            ]);

            // WalletService::debit(
            //     $inv->user,
            //     $deduction,
            //     LedgerReference::BOT_TERMINATION_FEE,
            //     $termination->id,
            //     'bot termination fee',
            //     LedgerAsset::LOCKEDBALANCE
            // );

            // WalletService::debit(
            //     $inv->user,
            //     $returnAmount,
            //     LedgerReference::BOT_TERMINATION,
            //     $inv->id,
            //     'bot termination',
            //     LedgerAsset::LOCKEDBALANCE
            // );

            // WalletService::credit(
            //     $inv->user,
            //     $returnAmount,
            //     LedgerReference::BOT_TERMINATION,
            //     $inv->id,
            //     'bot termination',
            //     LedgerAsset::MAIN
            // );

            session()->flash('success', 'Termination request sent.');
        });
    }

    public function confirmTerminate() {
        if (!$this->canTerminate()) return;

        $this->terminateAgreed = false;
        $this->terminateStep = 1;
    }

    public function continueTerminate() {
        if ($this->terminateStep !== 1) return;

        $this->terminateStep = 2;
    }

    public function cancelTerminate() {
        $this->terminateStep = 0;
        $this->terminateAgreed = false;
    }

    public function terminateInvestmentConfirmed() {
        if ($this->terminateStep !== 2 || !$this->terminateAgreed) return;

        $this->terminateInvestment();
        $this->cancelTerminate();
    }

    protected function canTerminate() {
        return $this->investment->status === BotInvestmentStatus::ACTIVE && !$this->investment->isMatured();
    }

    // same calculation used when the admin approves the request
    protected function earlyExit() {
        $amount = (string) $this->investment->amount;
        $percent = (string) $this->investment->bot->early_withdrawal_penalty_percent;
        $fee = bcdiv(bcmul($amount, $percent, 12), '100', 8);

        return [
            'percent' => rtrim(rtrim(number_format((float) $percent, 2), '0'), '.'),
            'fee' => $fee,
            'return' => bcsub($amount, $fee, 8),
        ];
    }

    public function render() {
        return view('livewire.dashboard.investment-item', [
            'canTerminate' => $this->canTerminate(),
            'exit' => $this->earlyExit(),
        ]);
    }
}
