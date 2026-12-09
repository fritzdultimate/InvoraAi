<?php

namespace App\Livewire\Dashboard\Cards;

use App\Enums\CardOrderStatus;
use App\Enums\LedgerAsset;
use App\Models\CardOrder;
use App\Services\Card\CardOrderException;
use App\Services\Card\CardOrderService;
use App\Services\Card\CardPaymentService;
use App\Services\Card\CardProgram;
use App\Services\Card\CardWalletService;
use App\Services\Wallet\WalletService;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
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
    public string $coin = '';
    public bool $changingCoin = false;

    public function mount(CardOrder $order): void
    {
        abort_unless(CardProgram::isEnabled() && $order->user_id === auth()->id(), 404);

        $this->order = $order;
        $this->topupFrom = CardProgram::allowedBalances()[0]->value ?? '';
    }

    public function cancel(CardOrderService $service): void
    {
        try {
            $wasPaid = $this->order->isPaid();
            $this->order = $service->cancelByUser($this->order, auth()->user());
            session()->flash('success', $wasPaid ? 'Pre-order cancelled and the fee added to your main balance.' : 'Pre-order cancelled.');
        } catch (CardOrderException $e) {
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    // called by wire:poll while the order waits for payment
    public function checkPayment(CardPaymentService $payments): void
    {
        $payment = $this->order->latestPayment;

        if (! $payment || $this->order->isPaid()) {
            return;
        }

        $payments->refresh($payment);

        if ($this->order->refresh()->isPaid()) {
            $this->dispatch('success', message: 'Payment received! Your pre-order is now under review.');
        }
    }

    public function newPayment(CardOrderService $service): void
    {
        if (! $this->coin) {
            $this->addError('coin', 'Choose the coin you want to pay with.');
            return;
        }

        try {
            $service->retryPayment($this->order, auth()->user(), $this->coin);
            $this->changingCoin = false;
            $this->reset('coin');
            $this->dispatch('success', message: 'New payment ready. Send the amount shown.');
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

    public function render(CardOrderService $service, CardWalletService $wallet, CardPaymentService $payments)
    {
        $this->order->refresh();
        $active = $this->order->status === CardOrderStatus::ACTIVE;
        $unpaid = $this->order->status->isUnpaid() && ! $this->order->isPaid();
        $payment = $unpaid ? $this->order->latestPayment : null;
        $needsCoin = $unpaid && (! $payment || $payment->isExpired() || $this->changingCoin);

        return view('livewire.dashboard.cards.show', [
            'journey' => $this->order->status->isClosed()
                ? [CardOrderStatus::AWAITING_PAYMENT, $this->order->status]
                : CardOrderStatus::journey($this->order->form),
            'canCancel' => $service->canUserCancel($this->order),
            'unpaid' => $unpaid,
            'payment' => $payment,
            'qr' => $payment && ! $payment->isExpired() ? $this->qr($payment->pay_address) : null,
            'needsCoin' => $needsCoin,
            'coins' => $needsCoin ? $payments->coinOptions() : [],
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

    protected function qr(string $text): string
    {
        $options = new QROptions([
            'outputType' => QRCode::OUTPUT_MARKUP_SVG,
            'eccLevel' => QRCode::ECC_M,
            'quietzoneSize' => 1,
        ]);

        return (new QRCode($options))->render($text);
    }

}
