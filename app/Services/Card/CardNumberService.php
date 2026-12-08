<?php

namespace App\Services\Card;

use App\Models\CardOrder;

/**
 * Issues Invora card numbers: 16 digits, valid check digit, unique.
 * The 6-digit prefix is set per network on the Card program page. It must start
 * with 9 so the numbers never fall in a real Visa or Mastercard range.
 */
class CardNumberService
{
    public const PREFIX = '904170';
    public const YEARS_VALID = 4;

    // gives the order a number, expiry and cvv if it doesn't have one yet
    public function assign(CardOrder $order): CardOrder
    {
        if ($order->hasNumber()) {
            return $order;
        }

        do {
            $number = $this->generate(CardProgram::numberPrefix($order->network));
            $hash = self::hash($number);
        } while (CardOrder::where('card_number_hash', $hash)->exists());

        $order->update([
            'card_number' => $number,
            'card_number_hash' => $hash,
            'cvv' => str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT),
            'last_four' => substr($number, -4),
            'expiry' => now()->addYears(self::YEARS_VALID)->format('m/y'),
        ]);

        return $order;
    }

    public function generate(string $prefix = self::PREFIX): string
    {
        $body = $prefix;

        while (strlen($body) < 15) {
            $body .= random_int(0, 9);
        }

        return $body.$this->checkDigit($body);
    }

    public function isValid(string $number): bool
    {
        return preg_match('/^\d{16}$/', $number) && $this->checkDigit(substr($number, 0, -1)) === (int) substr($number, -1);
    }

    // Luhn check digit for the first 15 digits
    public function checkDigit(string $body): int
    {
        $sum = 0;
        $double = true;

        for ($i = strlen($body) - 1; $i >= 0; $i--) {
            $digit = (int) $body[$i];

            if ($double) {
                $digit *= 2;
                if ($digit > 9) $digit -= 9;
            }

            $sum += $digit;
            $double = ! $double;
        }

        return (10 - $sum % 10) % 10;
    }

    public static function hash(string $number): string
    {
        return hash_hmac('sha256', $number, (string) config('app.key'));
    }
}
