<?php

use App\Enums\CardOrderStatus;
use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Mail\CardOrderUpdateMail;
use App\Models\CardOrder;
use App\Models\CardProduct;
use App\Models\CustomSetting;
use App\Models\User;
use App\Models\WalletLedger;
use App\Services\Card\CardOrderException;
use App\Services\Card\CardOrderService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\Mail;

// The full migration set has MySQL-only SQL, so only the tables cards touch are built here.
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true, '--path' => [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/2025_09_22_145432_add_two_factor_columns_to_users_table.php',
        'database/migrations/2026_02_03_231036_create_permission_tables.php',
        'database/migrations/2026_02_12_104309_create_bots_table.php',
        'database/migrations/2026_02_12_104716_create_bot_licenses_table.php',
        'database/migrations/2026_02_12_113851_create_wallet_ledgers_table.php',
        'database/migrations/2026_02_23_181120_add_balances_to_users_table.php',
        'database/migrations/2026_02_23_181615_add_locked_balance_to_users_table.php',
        'database/migrations/2026_02_26_123313_add_deposit_bonus_balance_to_users.php',
        'database/migrations/2026_02_26_124410_create_custom_settings_table.php',
        'database/migrations/2026_03_27_184151_create_notifications_table.php',
        'database/migrations/2026_03_27_185352_create_notification_user_table.php',
        'database/migrations/2026_03_27_212334_add_seen_at_to_notifications.php',
        'database/migrations/2026_10_27_200000_add_user_id_to_notifications.php',
        'database/migrations/2026_03_08_132738_create_kyc_verifications_table.php',
        'database/migrations/2026_10_19_100000_create_card_tables.php',
        'database/migrations/2026_12_08_150000_add_card_wallet.php',
        'database/migrations/2026_12_08_160000_add_soft_deletes_to_card_orders.php',
        'database/migrations/2026_12_08_170000_add_crypto_payments_to_card_orders.php',
        'database/migrations/2026_02_09_121522_create_payment_settings_table.php',
    ]]);

    Mail::fake();
    CustomSetting::set('cards.enabled', '1');
    \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');

    // stand-in for NOWPayments: hands out addresses and reports whatever status the test sets
    $this->gateway = new class extends \App\Services\NowPaymentsService {
        public bool $fail = false;
        public array $statuses = [];
        public int $next = 1000;

        public function __construct() {}

        public function cachedCurrencies(): array
        {
            return [
                ['currency' => 'USDT', 'label' => 'Tether', 'raw_entries' => ['USDTTRC20'], 'networks' => [['network' => 'TRC20', 'label' => 'TRC20', 'raw' => 'USDTTRC20']]],
                ['currency' => 'BTC', 'label' => 'Bitcoin', 'raw_entries' => ['BTC'], 'networks' => [['network' => 'mainnet', 'label' => 'mainnet', 'raw' => 'BTC']]],
            ];
        }

        public function createPayment(array $payload): array
        {
            if ($this->fail) throw new \Exception('down');

            return [
                'payment_id' => (string) $this->next++, 'payment_status' => 'waiting', 'pay_address' => 'TAddr'.$this->next,
                'pay_amount' => $payload['price_amount'], 'pay_currency' => $payload['pay_currency'],
            ];
        }

        public function getPaymentStatus($id)
        {
            return $this->statuses[$id] ?? ['payment_id' => $id, 'payment_status' => 'waiting', 'actually_paid' => 0];
        }
    };
    $this->app->instance(\App\Services\NowPaymentsService::class, $this->gateway);

    $this->service = app(CardOrderService::class);

    $this->visa = CardProduct::create([
        'name' => 'Invora Visa', 'network' => 'visa', 'form' => 'physical', 'design' => 'sapphire',
        'preorder_fee' => 300, 'spending_limit' => 10000, 'limit_period' => 'monthly', 'max_per_user' => 1,
    ]);

    $this->virtual = CardProduct::create([
        'name' => 'Invora Virtual', 'network' => 'mastercard', 'form' => 'virtual', 'design' => 'gold',
        'preorder_fee' => 500, 'spending_limit' => 100000, 'limit_period' => 'monthly', 'max_per_user' => 1,
    ]);
});

function cardUser(float $main = 1000, string $kyc = 'approved'): User
{
    $user = User::forceCreate([
        'name' => 'Ada Obi',
        'email' => uniqid('ada').'@example.com',
        'password' => bcrypt('secret'),
        'kyc_status' => $kyc,
    ]);

    if ($main > 0) {
        WalletService::credit($user, $main, LedgerReference::DEPOSIT, null, 'test funds', LedgerAsset::MAIN);
    }

    return $user->fresh();
}

// places an order and, unless $paid is false, lets the crypto payment finish
function placeCard($test, User $user, CardProduct $product, array $details, bool $paid = true): CardOrder
{
    $order = $test->service->placeOrder($user, $product, 'usdttrc20', $details);

    if ($paid) {
        payWith($order, 'finished');
    }

    return $order->fresh();
}

function payWith(CardOrder $order, string $status, ?float $sent = null): \App\Models\CardPayment
{
    $payment = $order->fresh()->latestPayment;

    return app(\App\Services\Card\CardPaymentService::class)->apply($payment, [
        'payment_id' => $payment->payment_id,
        'payment_status' => $status,
        'actually_paid' => $sent ?? (float) $payment->pay_amount,
    ]);
}

function address(): array
{
    return ['name_on_card' => 'Ada Obi', 'phone' => '+2348000000000', 'address_line1' => '1 Marina', 'city' => 'Lagos', 'state' => 'Lagos', 'country' => 'Nigeria'];
}

function mainBalance(User $user): float
{
    return (float) WalletService::getBalance($user, LedgerAsset::MAIN->value);
}

it('creates an order waiting for a crypto payment, without touching balances', function () {
    $user = cardUser(1000);

    $order = placeCard($this, $user, $this->visa, address(), paid: false);

    expect($order->status)->toBe(CardOrderStatus::AWAITING_PAYMENT)
        ->and($order->paid_from)->toBe('crypto')
        ->and($order->isPaid())->toBeFalse()
        ->and($order->name_on_card)->toBe('ADA OBI')
        ->and((float) $order->latestPayment->pay_amount)->toBe(300.0)
        ->and($order->latestPayment->pay_currency)->toBe('usdttrc20')
        ->and(mainBalance($user))->toBe(1000.0);
});

it('moves to review once the payment finishes', function () {
    $order = placeCard($this, cardUser(), $this->visa, address(), paid: false);

    payWith($order, 'confirming');
    expect($order->fresh()->status)->toBe(CardOrderStatus::AWAITING_PAYMENT);

    payWith($order, 'finished');
    $order->refresh();

    expect($order->status)->toBe(CardOrderStatus::PENDING)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->paidFromLabel())->toBe('Crypto (USDTTRC20)');

    Mail::assertSent(CardOrderUpdateMail::class);
});

it('rolls the order back when the payment cannot be opened', function () {
    $this->gateway->fail = true;

    expect(fn () => placeCard($this, cardUser(), $this->visa, address()))->toThrow(CardOrderException::class, 'could not open');
    expect(CardOrder::count())->toBe(0);
});

it('only accepts coins NOWPayments offers', function () {
    expect(fn () => $this->service->placeOrder(cardUser(), $this->visa, 'dogecoin', address()))->toThrow(CardOrderException::class, 'coin');
});

it('keeps a part payment open and returns it if the order is cancelled', function () {
    $user = cardUser(0);
    $order = placeCard($this, $user, $this->visa, address(), paid: false);

    payWith($order, 'partially_paid', 120);

    expect($order->fresh()->status)->toBe(CardOrderStatus::AWAITING_PAYMENT)
        ->and((float) $order->fresh()->latestPayment->received_usd)->toBe(120.0);

    $this->service->cancelByUser($order->fresh(), $user);

    expect(mainBalance($user))->toBe(120.0)
        ->and($order->fresh()->refunded_at)->toBeNull();
});

it('credits a payment that lands after the order was cancelled', function () {
    $user = cardUser(0);
    $order = placeCard($this, $user, $this->visa, address(), paid: false);
    $this->service->cancelByUser($order, $user);

    payWith($order, 'finished');

    expect($order->fresh()->status)->toBe(CardOrderStatus::CANCELLED)
        ->and(mainBalance($user))->toBe(300.0);
});

it('expires a forgotten payment, then lets the customer pay again with another coin', function () {
    $user = cardUser(0);
    $order = placeCard($this, $user, $this->visa, address(), paid: false);
    $first = $order->latestPayment;

    $this->travel(40)->minutes();
    app(\App\Services\Card\CardPaymentService::class)->expireStale();

    expect($order->fresh()->status)->toBe(CardOrderStatus::PAYMENT_EXPIRED);

    $order = $this->service->retryPayment($order->fresh(), $user, 'btc');

    expect($order->status)->toBe(CardOrderStatus::AWAITING_PAYMENT)
        ->and($order->payments()->count())->toBe(2)
        ->and($order->latestPayment->pay_currency)->toBe('btc');

    payWith($order, 'finished');
    expect($order->fresh()->status)->toBe(CardOrderStatus::PENDING);

    // the old address gets paid too: that money goes to the balance, not the order
    app(\App\Services\Card\CardPaymentService::class)->apply($first, ['payment_id' => $first->payment_id, 'payment_status' => 'finished', 'actually_paid' => 300]);
    expect(mainBalance($user))->toBe(300.0);
});

it('sends a customer back to their unpaid order instead of opening another', function () {
    $user = cardUser();
    $order = placeCard($this, $user, $this->visa, address(), paid: false);
    $this->actingAs($user);

    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Index::class)
        ->call('place', $this->visa->id, 'physical')
        ->assertRedirect(route('cards.order', $order));

    expect(CardOrder::count())->toBe(1);
});

it('updates the order page while it polls the payment', function () {
    $user = cardUser();
    $order = placeCard($this, $user, $this->visa, address(), paid: false);
    $this->actingAs($user);

    $page = \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Show::class, ['order' => $order])
        ->assertSee('Complete your payment')
        ->assertSee($order->latestPayment->pay_address);

    $this->gateway->statuses[$order->latestPayment->payment_id] = ['payment_status' => 'finished', 'actually_paid' => 300];
    $this->travel(20)->seconds();

    $page->call('checkPayment')->assertDispatched('success');

    expect($order->fresh()->status)->toBe(CardOrderStatus::PENDING);
});

it('accepts NOWPayments webhooks for card payments', function () {
    \App\Models\PaymentSetting::forceCreate(['provider' => 'nowpayments', 'api_key' => 'k', 'ipn_secret' => 'secret', 'is_active' => true]);
    $order = placeCard($this, cardUser(), $this->visa, address(), paid: false);

    $body = json_encode(['payment_id' => $order->latestPayment->payment_id, 'payment_status' => 'finished', 'actually_paid' => 300]);

    $this->call('POST', route('webhooks.nowpayments.cards'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_NOWPAYMENTS_SIG' => 'wrong'], $body)->assertStatus(400);

    $this->call('POST', route('webhooks.nowpayments.cards'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_NOWPAYMENTS_SIG' => hash_hmac('sha512', $body, 'secret')], $body)->assertOk();

    expect($order->fresh()->status)->toBe(CardOrderStatus::PENDING);
});

it('lets an admin mark an unpaid order as paid', function () {
    $order = placeCard($this, cardUser(), $this->visa, address(), paid: false);

    app(\App\Services\Card\CardPaymentService::class)->markPaid($order, 'Checked the NOWPayments dashboard');

    expect($order->fresh()->status)->toBe(CardOrderStatus::PENDING)
        ->and($order->fresh()->admin_note)->toContain('Checked the NOWPayments dashboard');
});

it('requires KYC unless the admin switches it off', function () {
    $user = cardUser(1000, 'pending');

    expect(fn () => placeCard($this, $user, $this->visa, address()))
        ->toThrow(CardOrderException::class, 'KYC');

    CustomSetting::set('cards.require_kyc', '0');

    expect(placeCard($this, $user, $this->visa, address())->status)->toBe(CardOrderStatus::PENDING);
});

it('stops new orders when the program is closed', function () {
    CustomSetting::set('cards.program_open', '0');

    expect(fn () => placeCard($this, cardUser(), $this->visa, address()))
        ->toThrow(CardOrderException::class, 'closed');
});

it('hides cards and blocks orders until the admin enables them', function () {
    CustomSetting::set('cards.enabled', '0');
    $user = cardUser();
    $this->actingAs($user);

    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Index::class)->assertNotFound();
    expect(fn () => placeCard($this, $user, $this->visa, address()))->toThrow(CardOrderException::class);
});

it('lets the customer pick physical or virtual when the card offers both', function () {
    $this->visa->update(['form' => 'both']);

    $virtual = placeCard($this, cardUser(), $this->visa, ['name_on_card' => 'Ada Obi', 'form' => 'virtual']);
    $physical = placeCard($this, cardUser(), $this->visa, address() + ['form' => 'physical']);

    expect($virtual->form)->toBe(\App\Enums\CardForm::VIRTUAL)
        ->and($virtual->address_line1)->toBeNull()
        ->and($physical->form)->toBe(\App\Enums\CardForm::PHYSICAL)
        ->and($physical->address_line1)->toBe('1 Marina');
});

it('only sells the type the admin chose', function () {
    expect(fn () => placeCard($this, cardUser(), $this->visa, ['name_on_card' => 'Ada Obi', 'form' => 'virtual']))
        ->toThrow(CardOrderException::class, 'not available');

    expect(fn () => placeCard($this, cardUser(), $this->visa, ['name_on_card' => 'Ada Obi']))
        ->toThrow(CardOrderException::class, 'address');
});


it('enforces the per-customer limit, and a cancelled order frees it', function () {
    $user = cardUser(1000);
    $first = placeCard($this, $user, $this->visa, address());

    expect(fn () => placeCard($this, $user, $this->visa, address()))
        ->toThrow(CardOrderException::class, 'maximum');

    $this->service->cancelByUser($first, $user);

    expect(placeCard($this, $user, $this->visa, address())->status)->toBe(CardOrderStatus::PENDING);
});

it('sells out when the slots are taken', function () {
    $this->visa->update(['stock' => 1]);
    placeCard($this, cardUser(), $this->visa, address());

    expect(fn () => placeCard($this, cardUser(), $this->visa, address()))
        ->toThrow(CardOrderException::class, 'sold out');
});

it('refunds a cancelled order exactly once', function () {
    $user = cardUser(1000);
    $order = placeCard($this, $user, $this->visa, address());

    $order = $this->service->cancelByUser($order, $user);

    expect($order->status)->toBe(CardOrderStatus::CANCELLED)
        ->and($order->refunded_at)->not->toBeNull()
        ->and(mainBalance($user))->toBe(1300.0);

    expect(fn () => $this->service->cancelByUser($order, $user))->toThrow(CardOrderException::class);
    expect(fn () => $this->service->reject($order, 'again'))->toThrow(CardOrderException::class);
    expect(mainBalance($user))->toBe(1300.0)
        ->and(WalletLedger::where('reference_type', 'card_preorder_refund')->count())->toBe(1);
});

it('follows the admin cancel window', function () {
    $user = cardUser(1000);
    $order = placeCard($this, $user, $this->visa, address());
    $order = $this->service->advance($order, CardOrderStatus::APPROVED);

    expect($this->service->canUserCancel($order))->toBeFalse();

    CustomSetting::set('cards.cancel_until', 'approved');
    expect($this->service->canUserCancel($order))->toBeTrue();

    CustomSetting::set('cards.cancel_until', 'never');
    expect(fn () => $this->service->cancelByUser($order, $user))->toThrow(CardOrderException::class);
});

it('does not let another customer cancel your order', function () {
    $order = placeCard($this, cardUser(), $this->visa, address());

    expect(fn () => $this->service->cancelByUser($order, cardUser()))->toThrow(CardOrderException::class);
});

it('rejects with a refund and a reason', function () {
    $user = cardUser(1000);
    $order = placeCard($this, $user, $this->visa, address());

    $order = $this->service->reject($order, 'Address could not be verified.');

    expect($order->status)->toBe(CardOrderStatus::REJECTED)
        ->and($order->user_message)->toBe('Address could not be verified.')
        ->and(mainBalance($user))->toBe(1300.0);
});

it('moves a physical card through every step in order', function () {
    $order = placeCard($this, cardUser(), $this->visa, address());

    expect(fn () => $this->service->advance($order, CardOrderStatus::SHIPPED))->toThrow(CardOrderException::class);

    $order = $this->service->advance($order, CardOrderStatus::APPROVED);
    $order = $this->service->advance($order, CardOrderStatus::PROCESSING);
    $order = $this->service->advance($order, CardOrderStatus::SHIPPED, ['courier' => 'DHL', 'tracking_number' => 'JD0001']);

    $order = $this->service->advance($order, CardOrderStatus::ACTIVE);

    expect($order->status)->toBe(CardOrderStatus::ACTIVE)
        ->and($order->tracking_number)->toBe('JD0001')
        ->and($order->last_four)->toBe(substr($order->card_number, -4))
        ->and($order->shipped_at)->not->toBeNull();

    expect(fn () => $this->service->reject($order, 'too late'))->toThrow(CardOrderException::class);
});

it('skips shipping for virtual cards', function () {
    $order = placeCard($this, cardUser(), $this->virtual, ['name_on_card' => 'Ada Obi']);

    $order = $this->service->advance($order, CardOrderStatus::APPROVED);
    $order = $this->service->advance($order, CardOrderStatus::PROCESSING);

    expect($this->service->nextStatus($order))->toBe(CardOrderStatus::ACTIVE);
    expect(fn () => $this->service->advance($order, CardOrderStatus::SHIPPED))->toThrow(CardOrderException::class);
});



it('places an order from the page and checks the fields on the server', function () {
    $user = cardUser(1000);
    $this->actingAs($user);

    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Index::class)
        ->set('name_on_card', '')
        ->call('place', $this->visa->id, 'physical')
        ->assertDispatched('ic-invalid', fn ($name, $params) => isset($params['errors']['name_on_card'], $params['errors']['address_line1'], $params['errors']['agree']))
        ->set('name_on_card', 'Ada Obi')
        ->set('address_line1', '1 Marina')->set('city', 'Lagos')->set('state', 'Lagos')->set('country', 'Nigeria')->set('phone', '+2348000000000')
        ->set('coin', 'usdttrc20')
        ->set('agree', true)
        ->call('place', $this->visa->id, 'physical')
        ->assertRedirect(route('cards.order', CardOrder::first()));

    expect(CardOrder::first()->address_line1)->toBe('1 Marina')
        ->and(CardOrder::first()->status)->toBe(CardOrderStatus::AWAITING_PAYMENT)
        ->and(mainBalance($user))->toBe(1000.0);
});

it('orders a virtual card without an address', function () {
    $this->visa->update(['form' => 'both']);
    $this->actingAs(cardUser(1000));

    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Index::class)
        ->set('name_on_card', 'Ada Obi')
        ->set('coin', 'btc')
        ->set('agree', true)
        ->call('place', $this->visa->id, 'virtual')
        ->assertNotDispatched('ic-invalid');

    expect(CardOrder::first()->form)->toBe(\App\Enums\CardForm::VIRTUAL);
});

it('refuses a type the card does not offer and blocks unverified users', function () {
    $this->actingAs(cardUser(1000));
    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Index::class)
        ->set('name_on_card', 'Ada Obi')->set('agree', true)->set('coin', 'btc')
        ->call('place', $this->visa->id, 'virtual')
        ->assertDispatched('error');

    $this->actingAs(cardUser(1000, 'pending'));
    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Index::class)
        ->assertSee('Complete identity verification')
        ->set('name_on_card', 'Ada Obi')->set('agree', true)->set('coin', 'btc')
        ->set('address_line1', '1 Marina')->set('city', 'Lagos')->set('state', 'Lagos')->set('country', 'Nigeria')->set('phone', '1')
        ->call('place', $this->visa->id, 'physical')
        ->assertDispatched('error');

    expect(CardOrder::count())->toBe(0);
});

it('shows an order only to its owner and lets them cancel', function () {
    $user = cardUser(1000);
    $order = placeCard($this, $user, $this->visa, address());

    $this->actingAs(cardUser());
    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Show::class, ['order' => $order])->assertNotFound();

    $this->actingAs($user);
    \Livewire\Livewire::test(\App\Livewire\Dashboard\Cards\Show::class, ['order' => $order])
        ->assertSee($order->reference)
        ->call('cancel');

    expect($order->fresh()->status)->toBe(CardOrderStatus::CANCELLED)->and(mainBalance($user))->toBe(1300.0);
});

it('renders the update email', function () {
    $order = placeCard($this, cardUser(), $this->visa, address());

    $html = (new CardOrderUpdateMail($order, 'Pre-order received', 'We have it.'))->render();

    expect($html)->toContain($order->reference)->toContain('Track your card');
});

describe('admin panel', function () {
    beforeEach(function () {
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $admin = cardUser(0);
        $admin->assignRole('admin');
        $this->actingAs($admin);
    });

    it('creates a card product', function () {
        \Livewire\Livewire::test(\App\Filament\Resources\CardProducts\Pages\CreateCardProduct::class)
            ->fillForm([
                'name' => 'Invora Platinum', 'network' => 'mastercard', 'form' => 'both', 'design' => 'platinum',
                'preorder_fee' => 750, 'spending_limit' => 250000, 'limit_period' => 'monthly', 'max_per_user' => 1,
                'features' => ['Concierge'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = CardProduct::where('name', 'Invora Platinum')->first();
        expect($product->features)->toBe(['Concierge'])->and($product->form)->toBe('both');
    });

    it('runs the order workflow from the table', function () {
        $order = placeCard($this, cardUser(), $this->visa, address());
        $list = \Livewire\Livewire::test(\App\Filament\Resources\CardOrders\Pages\ListCardOrders::class);

        $list->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$order])
            ->callTableAction('to_approved', $order, ['user_message' => 'Welcome aboard'])
            ->callTableAction('to_processing', $order)
            ->callTableAction('ship', $order, ['courier' => 'DHL', 'tracking_number' => 'JD0001'])
            ->callTableAction('activate', $order);

        expect($order->fresh()->status)->toBe(CardOrderStatus::ACTIVE);
    });

    it('rejects and refunds from the view page', function () {
        $user = cardUser(1000);
        $order = placeCard($this, $user, $this->visa, address());

        \Livewire\Livewire::test(\App\Filament\Resources\CardOrders\Pages\ViewCardOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee($order->reference)
            ->callAction('reject', ['reason' => 'Unsupported country'])
            ->assertHasNoActionErrors();

        expect($order->fresh()->status)->toBe(CardOrderStatus::REJECTED)->and(mainBalance($user))->toBe(1300.0);
    });

    it('saves the program settings', function () {
        \Livewire\Livewire::test(\App\Filament\Pages\CardProgramSettings::class)
            ->set('data.enabled', true)
            ->set('data.program_open', false)
            ->set('data.allowed_balances', ['deposit'])
            ->set('data.cancel_until', 'approved')
            ->set('data.notice', 'Shipping starts in November.')
            ->call('save');

        expect(\App\Services\Card\CardProgram::isEnabled())->toBeTrue()
            ->and(\App\Services\Card\CardProgram::isOpen())->toBeFalse()
            ->and(\App\Services\Card\CardProgram::cancelUntil())->toBe('approved')
            ->and(\App\Services\Card\CardProgram::allowedBalances())->toBe([LedgerAsset::DEPOSIT]);
    });
});

it('issues a unique Invora card number on approval', function () {
    $order = placeCard($this, cardUser(), $this->visa, address());

    $order = $this->service->advance($order, CardOrderStatus::APPROVED)->fresh();
    $numbers = app(\App\Services\Card\CardNumberService::class);

    expect($order->card_number)->toStartWith(\App\Services\Card\CardNumberService::PREFIX)
        ->and($numbers->isValid($order->card_number))->toBeTrue()
        ->and($order->last_four)->toBe(substr($order->card_number, -4))
        ->and($order->cvv)->toMatch('/^\d{3}$/')
        ->and($order->expiry)->toBe(now()->addYears(4)->format('m/y'))
        ->and($order->getRawOriginal('card_number'))->not->toBe($order->card_number)
        ->and($order->toArray())->not->toHaveKey('card_number');
});

function activeCard($test, float $main = 1000): CardOrder
{
    $order = placeCard($test, cardUser($main), $test->virtual, ['name_on_card' => 'Ada Obi']);

    foreach ([CardOrderStatus::APPROVED, CardOrderStatus::PROCESSING, CardOrderStatus::ACTIVE] as $step) {
        $order = $test->service->advance($order, $step);
    }

    return $order->fresh();
}

it('tops up the card from the wallet with a fee', function () {
    CustomSetting::set('cards.topup_fee_percent', '2');
    $card = activeCard($this, 1000);
    $user = $card->user;

    $txn = app(\App\Services\Card\CardWalletService::class)->topUp($card, $user, 100, LedgerAsset::MAIN);

    expect((float) $card->fresh()->balance)->toBe(100.0)
        ->and((float) $txn->fee)->toBe(2.0)
        ->and(mainBalance($user))->toBe(1000.0 - 102);
});

it('enforces top-up limits', function () {
    CustomSetting::set('cards.topup_min', '20');
    CustomSetting::set('cards.max_card_balance', '50');
    $card = activeCard($this, 1000);
    $wallet = app(\App\Services\Card\CardWalletService::class);

    expect(fn () => $wallet->topUp($card, $card->user, 10, LedgerAsset::MAIN))->toThrow(CardOrderException::class, 'minimum')
        ->and(fn () => $wallet->topUp($card, $card->user, 60, LedgerAsset::MAIN))->toThrow(CardOrderException::class, 'at most')
        ->and(fn () => $wallet->topUp($card, $card->user, 2000, LedgerAsset::MAIN))->toThrow(CardOrderException::class);
});

it('moves card money back to the main balance', function () {
    $card = activeCard($this, 1000);
    $wallet = app(\App\Services\Card\CardWalletService::class);
    $wallet->topUp($card, $card->user, 200, LedgerAsset::MAIN);

    $wallet->withdraw($card, $card->user, 150);

    expect((float) $card->fresh()->balance)->toBe(50.0)
        ->and(mainBalance($card->user))->toBe(1000.0 - 200 + 150)
        ->and($card->transactions()->count())->toBe(2)
        ->and(fn () => $wallet->withdraw($card, $card->user, 60))->toThrow(CardOrderException::class);
});

it('blocks money movement on frozen or inactive cards', function () {
    $wallet = app(\App\Services\Card\CardWalletService::class);
    $pending = placeCard($this, cardUser(), $this->visa, address());

    expect(fn () => $wallet->topUp($pending, $pending->user, 50, LedgerAsset::MAIN))->toThrow(CardOrderException::class, 'not active');

    $card = activeCard($this, 1000);
    $wallet->freeze($card, 'Checking activity');

    expect(fn () => $wallet->topUp($card, $card->user, 50, LedgerAsset::MAIN))->toThrow(CardOrderException::class, 'frozen');

    $wallet->unfreeze($card->fresh());
    $wallet->topUp($card, $card->user, 50, LedgerAsset::MAIN);

    expect((float) $card->fresh()->balance)->toBe(50.0);
});

it('lets an admin credit and debit the card', function () {
    $card = activeCard($this, 1000);
    $admin = cardUser(0);
    $wallet = app(\App\Services\Card\CardWalletService::class);

    $wallet->adjust($card, 'credit', 80, 'Goodwill credit', $admin);
    $wallet->adjust($card, 'debit', 30, 'Correction', $admin);

    expect((float) $card->fresh()->balance)->toBe(50.0)
        ->and(fn () => $wallet->adjust($card, 'debit', 100, 'Too much', $admin))->toThrow(CardOrderException::class);
});

it('uses the prefix the admin set for the card network', function () {
    CustomSetting::set('cards.prefix_visa', '912345');
    CustomSetting::set('cards.prefix_mastercard', '987654');

    $visa = $this->service->advance(placeCard($this, cardUser(), $this->visa, address()), CardOrderStatus::APPROVED);
    $master = $this->service->advance(placeCard($this, cardUser(), $this->virtual, ['name_on_card' => 'Ada Obi']), CardOrderStatus::APPROVED);

    expect($visa->fresh()->card_number)->toStartWith('912345')
        ->and($master->fresh()->card_number)->toStartWith('987654');

    // a real Visa range is ignored and falls back to the default
    CustomSetting::set('cards.prefix_visa', '411111');
    expect(\App\Services\Card\CardProgram::numberPrefix(\App\Enums\CardNetwork::VISA))->toBe('904170');
});

it('deletes, recovers and permanently deletes a card', function () {
    $card = activeCard($this, 1000);
    $user = $card->user;
    app(\App\Services\Card\CardWalletService::class)->topUp($card, $user, 100, LedgerAsset::MAIN);

    $this->service->delete($card->fresh(), returnBalance: true, refundFee: false);

    expect(CardOrder::find($card->id))->toBeNull()
        ->and(CardOrder::withTrashed()->find($card->id)->trashed())->toBeTrue()
        ->and((float) CardOrder::withTrashed()->find($card->id)->balance)->toBe(0.0)
        ->and(mainBalance($user))->toBe(1000.0);

    $this->service->restore(CardOrder::withTrashed()->find($card->id));
    expect(CardOrder::find($card->id))->not->toBeNull();

    $card = CardOrder::find($card->id);
    $card->delete();
    $this->service->forceDelete($card);

    expect(CardOrder::withTrashed()->find($card->id))->toBeNull()
        ->and(\App\Models\CardTransaction::where('card_order_id', $card->id)->count())->toBe(0);
});

it('can refund the pre-order fee when deleting an open order', function () {
    $user = cardUser(1000);
    $order = placeCard($this, $user, $this->visa, address());

    $this->service->delete($order, returnBalance: false, refundFee: true);

    expect(mainBalance($user))->toBe(1300.0)
        ->and(CardOrder::withTrashed()->find($order->id)->refunded_at)->not->toBeNull();
});
