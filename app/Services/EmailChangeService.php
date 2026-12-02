<?php

namespace App\Services;

use App\Mail\EmailChangeCodeMail;
use App\Mail\EmailChangeVerifyMail;
use App\Mail\EmailChangedNoticeMail;
use App\Models\EmailChangeRequest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class EmailChangeService
{
    private const OLD_CODE_TTL_MIN = 15;
    private const NEW_CODE_TTL_MIN = 30;
    private const LOCK_HOURS = 24;

    // Step 1: user wants a new email. Prove they own the CURRENT one first.
    public function request(User $user, string $newEmail): EmailChangeRequest
    {
        $newEmail = strtolower(trim($newEmail));
        $this->validateNewEmail($user, $newEmail);

        // Only one request can be in flight at a time.
        EmailChangeRequest::where('user_id', $user->id)
            ->whereIn('status', ['awaiting_old', 'awaiting_new'])
            ->update(['status' => 'cancelled']);

        $request = EmailChangeRequest::create([
            'user_id' => $user->id,
            'new_email' => $newEmail,
            'old_code' => $this->code(),
            'old_code_expires_at' => now()->addMinutes(self::OLD_CODE_TTL_MIN),
            'status' => 'awaiting_old',
        ]);

        Mail::to($user->email)->send(
            new EmailChangeCodeMail($user, $request->old_code, self::OLD_CODE_TTL_MIN)
        );

        return $request;
    }

    // Step 2: user enters the code from their current email. Then a code goes to the NEW email.
    public function confirmOldCode(User $user, string $code): EmailChangeRequest
    {
        $request = $this->activeRequest($user, 'awaiting_old');

        if ($request->old_code_expires_at->isPast()) {
            $request->update(['status' => 'expired']);
            throw new DomainException('That code has expired. Please start the email change again.');
        }

        if (! hash_equals($request->old_code, strtoupper(trim($code)))) {
            throw new DomainException('The code is incorrect. Check your current email and try again.');
        }

        $request->update([
            'old_confirmed_at' => now(),
            'new_code' => $this->code(),
            'new_code_expires_at' => now()->addMinutes(self::NEW_CODE_TTL_MIN),
            'status' => 'awaiting_new',
        ]);

        Mail::to($request->new_email)->send(
            new EmailChangeVerifyMail($user, $request->new_code, $request->new_email, self::NEW_CODE_TTL_MIN)
        );

        return $request;
    }

    // Step 3: user enters the code from the NEW email. Change it and lock sensitive actions.
    public function verifyNewEmail(User $user, string $code): EmailChangeRequest
    {
        $request = $this->activeRequest($user, 'awaiting_new');

        if ($request->new_code_expires_at->isPast()) {
            $request->update(['status' => 'expired']);
            throw new DomainException('That verification code has expired. Please start the email change again.');
        }

        if (! hash_equals($request->new_code, strtoupper(trim($code)))) {
            throw new DomainException('The verification code is incorrect.');
        }

        // Make sure the address is still free before we commit it.
        $this->validateNewEmail($user, $request->new_email);

        $oldEmail = $user->email;

        DB::transaction(function () use ($user, $request) {
            $user->forceFill([
                'email' => $request->new_email,
                'email_verified_at' => now(),
                'sensitive_actions_locked_until' => now()->addHours(self::LOCK_HOURS),
            ])->save();

            $request->update([
                'new_confirmed_at' => now(),
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        });

        Mail::to($oldEmail)->send(new EmailChangedNoticeMail($user, $oldEmail, $request->new_email, false));
        Mail::to($request->new_email)->send(new EmailChangedNoticeMail($user, $oldEmail, $request->new_email, true));

        return $request->fresh();
    }

    public function activeFor(User $user): ?EmailChangeRequest
    {
        return EmailChangeRequest::where('user_id', $user->id)
            ->whereIn('status', ['awaiting_old', 'awaiting_new'])
            ->latest()
            ->first();
    }

    private function activeRequest(User $user, string $status): EmailChangeRequest
    {
        $request = EmailChangeRequest::where('user_id', $user->id)
            ->where('status', $status)
            ->latest()
            ->first();

        if (! $request) {
            throw new DomainException('No email change is in progress. Please start again.');
        }

        return $request;
    }

    private function validateNewEmail(User $user, string $newEmail): void
    {
        Validator::make(['email' => $newEmail], [
            'email' => ['required', 'email', 'max:255'],
        ])->validate();

        if ($newEmail === strtolower($user->email)) {
            throw new DomainException('That is already your email address.');
        }

        $taken = User::whereRaw('LOWER(email) = ?', [$newEmail])
            ->where('id', '!=', $user->id)
            ->exists();

        if ($taken) {
            throw new DomainException('That email address is already in use.');
        }
    }

    private function code(): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $out = '';
        for ($i = 0; $i < 10; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $out;
    }
}
