<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

// country is free text on the profile, so this turns what people typed into one country code
class Countries
{
    private static ?array $lookup = null;

    public static function code(?string $typed): ?string
    {
        return self::lookup()[self::clean((string) $typed)] ?? null;
    }

    // what the user told us first, then what we detected
    public static function forUser(User $user): ?string
    {
        return self::code($user->country) ?? $user->detected_country;
    }

    public static function name(string $code): ?string
    {
        return config("countries.names.$code");
    }

    // where the flag sits in the sprite image, as a CSS background-position
    public static function flagPosition(string $code): string
    {
        $index = (int) array_search($code, array_keys(config('countries.names')), true);

        return round(($index % 16) / 15 * 100, 3) . '% ' . round(intdiv($index, 16) / 15 * 100, 3) . '%';
    }

    private static function lookup(): array
    {
        if (self::$lookup === null) {
            self::$lookup = [];

            foreach (config('countries.names') as $code => $name) {
                self::$lookup[$code] = $code;
                self::$lookup[self::clean($name)] = $code;
            }

            foreach (config('countries.aliases') as $code => $aliases) {
                foreach ($aliases as $alias) {
                    self::$lookup[self::clean($alias)] = $code;
                }
            }
        }

        return self::$lookup;
    }

    private static function clean(string $value): string
    {
        $value = Str::lower(Str::ascii($value));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', str_replace(["'", '.'], '', $value)));
    }
}
