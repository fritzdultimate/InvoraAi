<?php

namespace App\Support;

// The walkthrough videos, shared by the public Guides page and the dashboard.
// Each slug needs public/assets/videos/{slug}.mp4 and a {slug}.jpg poster.
class VideoGuides
{
    public static function all(): array
    {
        return [
            [
                'slug'  => 'verify-account',
                'step'  => 'Step 1',
                'title' => 'Verify your account',
                'text'  => 'Complete identity verification in a few easy steps so your account is secure and ready to transact.',
                'route' => 'profile',
                'cta'   => 'Go to verification',
            ],
            [
                'slug'  => 'fund-account',
                'step'  => 'Step 2',
                'title' => 'Fund your account',
                'text'  => 'Choose a wallet, scan the deposit address, and fund your account to activate your trading bot.',
                'route' => 'deposit',
                'cta'   => 'Make a deposit',
            ],
            [
                'slug'  => 'withdraw-funds',
                'step'  => 'Step 3',
                'title' => 'Withdraw your funds',
                'text'  => 'Request a secure withdrawal to your wallet and track it from your dashboard until it is processed.',
                'route' => 'withdrawal',
                'cta'   => 'Request a withdrawal',
            ],
            [
                'slug'  => 'refer-earn',
                'step'  => 'Bonus',
                'title' => 'Refer friends & earn',
                'text'  => 'Share your referral link anywhere you like and start earning from everyone who joins through you.',
                'route' => 'dashboard.referrals',
                'cta'   => 'Get my referral link',
            ],
        ];
    }
}
