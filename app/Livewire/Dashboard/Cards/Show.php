<?php

namespace App\Livewire\Dashboard\Cards;

use App\Enums\CardOrderStatus;
use App\Enums\LedgerAsset;
use App\Models\CardOrder;
use App\Services\Card\CardOrderException;
use App\Services\Card\CardOrderService;
use App\Services\Card\CardProgram;
use App\Services\Card\CardWalletService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Show extends Component
{
    use WithPagination;

    public CardOrder $order;

    public string $topupAmount = '';
    public string $topupFrom = '';
    public string $withdrawAmount = '';
    public string $password = '';
    public bool $revealed = false;

    public function mount(CardOrder $order): void
    {
        abort_unless(CardProgram::isEnabled() && $order->user_id === auth()->id(), 404);

        $this->order = $order;
        $this->topupFrom = CardProgram::allowedBalances()[0]->value ?? '';
    }

    public function cancel(CardOrderService $service): void
    {
        try {
            $this->order = $service->cancelByUser($this->order, auth()->user());
            session()->flash('success', 'Pre-order cancelled and the fee returned to your balance.');
        } catch (CardOrderException $e) {
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function topUp(CardWalletService $wallet): void
    {
        $this->validate([
            'topupAmount' => ['required', 'numeric', 'gt:0'],
            'topupFrom' => ['required', 'string'],
        ]);

        try {
            $txn = $wallet->topUp($this->order, auth()->user(), (float) $this->topupAmount, LedgerAsset::from($this->topupFrom));
            $this->reset('topupAmount');
            $this->resetPage();
            $this->dispatch('success', message: '$'.number_format($txn->amount, 2).' added to your card.');
        } catch (CardOrderException $e) {
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function withdraw(CardWalletService $wallet): void
    {
        $this->validate(['withdrawAmount' => ['required', 'numeric', 'gt:0']]);

        try {
            $txn = $wallet->withdraw($this->order, auth()->user(), (float) $this->withdrawAmount);
            $this->reset('withdrawAmount');
            $this->resetPage();
            $this->dispatch('success', message: '$'.number_format($txn->amount, 2).' moved to your main balance.');
        } catch (CardOrderException $e) {
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    // full number and cvv are only shown after the account password is entered
    public function reveal(): void
    {
        $key = 'card-reveal:'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('password', 'Too many attempts. Try again in a minute.');
            return;
        }

        if (! Hash::check($this->password, auth()->user()->password)) {
            RateLimiter::hit($key, 60);
            $this->addError('password', 'Wrong password.');
            return;
        }

        RateLimiter::clear($key);
        $this->reset('password');
        $this->revealed = true;
    }

    public function hide(): void
    {
        $this->revealed = false;
    }

    public function render(CardOrderService $service, CardWalletService $wallet)
    {
        $this->order->refresh();
        $active = $this->order->status === CardOrderStatus::ACTIVE;

        return view('livewire.dashboard.cards.show', [
            'journey' => $this->order->status->isClosed()
                ? [CardOrderStatus::PENDING, $this->order->status]
                : CardOrderStatus::journey($this->order->form),
            'canCancel' => $service->canUserCancel($this->order),
            'active' => $active,
            'transactions' => $active ? $this->order->transactions()->latest('id')->paginate(10) : null,
            'balances' => collect(CardProgram::allowedBalances())->mapWithKeys(fn ($asset) => [
                $asset->value => ['label' => $asset->label(), 'amount' => (float) WalletService::getBalance(auth()->user(), $asset->value)],
            ]),
            'topupFee' => is_numeric($this->topupAmount) ? $wallet->topUpFee((float) $this->topupAmount) : 0,
            'feePercent' => CardProgram::topUpFeePercent(),
            'topupMin' => CardProgram::topUpMin(),
            'topupMax' => CardProgram::topUpMax(),
            'topupEnabled' => CardProgram::topUpEnabled(),
            'withdrawEnabled' => CardProgram::withdrawEnabled(),
        ]);
    }
}
