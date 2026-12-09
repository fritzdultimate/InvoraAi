<?php

namespace App\Http\Controllers;

use App\Models\CardPayment;
use App\Services\Card\CardPaymentService;
use App\Services\NowPaymentsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// NOWPayments IPN for card pre-order payments (separate from deposits)
class CardPaymentWebhookController extends Controller
{
    public function __invoke(Request $request, CardPaymentService $payments)
    {
        $signature = $request->header('x-nowpayments-sig');

        if (! $signature || ! NowPaymentsService::verifySignature($request->getContent(), $signature)) {
            Log::warning('Card payment webhook: invalid signature.');

            return response('Invalid signature', 400);
        }

        $data = $request->json()->all();

        if (! isset($data['payment_id'], $data['payment_status'])) {
            return response('Invalid payload', 400);
        }

        $payment = CardPayment::where('payment_id', (string) $data['payment_id'])->first();

        if (! $payment) {
            Log::warning('Card payment webhook: unknown payment_id.', ['payment_id' => $data['payment_id']]);

            return response('OK', 200);
        }

        $payments->apply($payment, $data);

        return response('OK', 200);
    }
}
