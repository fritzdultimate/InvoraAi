<?php

namespace App\Services;

use App\Models\User;
use App\Support\Countries;
use Illuminate\Http\Request;

// Cloudflare sends the visitor's country with every request (Network > IP Geolocation must be on)
class CountryDetector
{
    public static function fromRequest(Request $request): ?string
    {
        $code = strtolower((string) $request->header('CF-IPCountry'));

        // XX means unknown and T1 means Tor, and neither is in our list
        return Countries::name($code) ? $code : null;
    }

    // fills it once, and only for users we don't have a country for
    public static function assign(User $user, Request $request): void
    {
        if (Countries::forUser($user) || ! $code = self::fromRequest($request)) {
            return;
        }

        // never let this break a page or a registration
        rescue(function () use ($user, $code) {
            User::whereKey($user->id)->toBase()->update(['detected_country' => $code]);
            $user->setAttribute('detected_country', $code)->syncOriginalAttribute('detected_country');
        });
    }
}
