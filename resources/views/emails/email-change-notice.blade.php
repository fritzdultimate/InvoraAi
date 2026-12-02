@extends('emails.layouts.app')

@section('content')

    <tr>
        <td style="padding:40px 28px;">

            <div style="margin-bottom:18px;">
                <span style="
                    background:rgba(34,197,94,0.12);
                    color:#22c55e;
                    font-size:11px;
                    padding:6px 12px;
                    border-radius:999px;
                    font-weight:600;
                    letter-spacing:0.5px;
                ">
                    ACCOUNT UPDATE
                </span>
            </div>

            <h1 style="margin:0;color:#ffffff;font-size:24px;font-weight:700;letter-spacing:-0.3px;">
                Your email address was changed
            </h1>

            <p style="color:#94a3b8;margin-top:12px;font-size:14px;line-height:1.7;max-width:420px;">
                The email address on your Invora account was changed from
                <strong style="color:#e2e8f0;">{{ $oldEmail }}</strong> to
                <strong style="color:#e2e8f0;">{{ $newEmail }}</strong>.
            </p>

            <p style="color:#94a3b8;margin-top:16px;font-size:14px;line-height:1.7;max-width:420px;">
                For your security, withdrawals and other sensitive actions are paused on your
                account for 24 hours.
            </p>

            @unless($toNewAddress)
                <p style="color:#f87171;margin-top:16px;font-size:14px;line-height:1.7;max-width:420px;">
                    If you did not make this change, contact our support team immediately.
                </p>
            @endunless

        </td>
    </tr>

@endsection
