<?php

namespace App\Livewire\Dashboard\Cards;

use App\Enums\CardForm;
use App\Models\CardOrder;
use App\Models\CardProduct;
use App\Services\Card\CardOrderException;
use App\Services\Card\CardOrderService;
use App\Services\Card\CardPaymentService;
use App\Services\Card\CardProgram;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Opening the sheet, switching tabs and moving between steps all happen in the
 * browser (Alpine). Only place() talks to the server, and it re-checks everything.
 */
#[Layout('components.layouts.app')]
class Index extends Component
{
    public string $name_on_card = '';
    public string $phone = '';
    public string $address_line1 = '';
    public string $address_line2 = '';
    public string $city = '';
    public string $state = '';
    public string $postal_code = '';
    public string $country = '';
    public string $coin = '';
    public bool $agree = false;

    public function mount(): void
    {
        abort_unless(CardProgram::isEnabled(), 404);

        $this->name_on_card = strtoupper(substr(auth()->user()->name ?? '', 0, 26));
        $this->country = auth()->user()->kyc?->country ?? '';
    }

    public function place(int $productId, string $form, CardOrderService $service)
    {
        $product = CardProduct::available()->find($productId);
        $type = CardForm::tryFrom($form);

        if (! $product || ! $type || ! $product->offers($type)) {
            $this->dispatch('error', message: 'This card is not available.');
            return;
        }

        // an unpaid order for this card already exists: finish that one instead of opening another
        if ($pending = $service->unpaidOrderFor(auth()->user(), $product)) {
            session()->flash('success', 'You already have this card waiting for payment. Finish paying below.');

            return $this->redirectRoute('cards.order', $pending);
        }

        try {
            $this->validate($this->rules($type), ['agree.accepted' => 'Please confirm the pre-order terms.']);
        } catch (ValidationException $e) {
            // send the errors to the sheet so it can jump back to the right step
            $this->dispatch('ic-invalid', errors: collect($e->errors())->map(fn ($m) => $m[0])->all());
            return;
        }

        try {
            $order = $service->placeOrder(auth()->user(), $product, $this->coin, [
                'form' => $type->value,
                'name_on_card' => $this->name_on_card,
                'phone' => $this->phone,
                'address_line1' => $this->address_line1,
                'address_line2' => $this->address_line2,
                'city' => $this->city,
                'state' => $this->state,
                'postal_code' => $this->postal_code,
                'country' => $this->country,
            ]);
        } catch (CardOrderException $e) {
            $this->dispatch('error', message: $e->getMessage());
            return;
        }

        session()->flash('success', 'Pre-order created. Send the payment below to lock it in.');

        return $this->redirectRoute('cards.order', $order);
    }

    protected function rules(CardForm $type): array
    {
        $rules = [
            'name_on_card' => ['required', 'string', 'min:3', 'max:26', 'regex:/^[A-Za-z .\'-]+$/'],
            'coin' => ['required', 'in:'.implode(',', app(CardPaymentService::class)->coinCodes())],
            'agree' => ['accepted'],
        ];

        if ($type === CardForm::PHYSICAL) {
            $rules += [
                'phone' => ['required', 'string', 'max:30'],
                'address_line1' => ['required', 'string', 'max:255'],
                'address_line2' => ['nullable', 'string', 'max:255'],
                'city' => ['required', 'string', 'max:100'],
                'state' => ['required', 'string', 'max:100'],
                'postal_code' => ['nullable', 'string', 'max:20'],
                'country' => ['required', 'string', 'max:100'],
            ];
        }

        return $rules;
    }

    protected function validationAttributes(): array
    {
        return ['name_on_card' => 'name on card', 'address_line1' => 'address', 'coin' => 'coin'];
    }

    public function render(CardOrderService $service)
    {
        $user = auth()->user();
        $products = CardProduct::available()->get();

        $orders = CardOrder::where('user_id', $user->id)->latest()->get();

        return view('livewire.dashboard.cards.index', [
            'products' => $products,
            // unpaid orders by card, so the card offers "Complete payment" instead of a new order
            'unpaidOrders' => $orders->where('status', \App\Enums\CardOrderStatus::AWAITING_PAYMENT)->keyBy('card_product_id'),
            // why each card can't be ordered right now (null = it can)
            'reasons' => $products->mapWithKeys(fn ($p) => [$p->id => $service->blockReason($user, $p)]),
            'orders' => $orders,
            'blocked' => $service->blockReason($user),
            'notice' => CardProgram::notice(),
            'coins' => app(CardPaymentService::class)->coinOptions(),
        ]);
    }
}
