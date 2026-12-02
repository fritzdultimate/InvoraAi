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
                    SECURITY VERIFICATION
                </span>
            </div>

            <h1 style="margin:0;color:#ffffff;font-size:24px;font-weight:700;letter-spacing:-0.3px;">
                {{ $heading }}
            </h1>

            <p style="color:#94a3b8;margin-top:12px;font-size:14px;line-height:1.7;max-width:420px;">
                {{ $intro }}
            </p>

            <table width="100%" style="margin-top:30px;">
                <tr>
                    <td align="center">
                        <div style="
                            display:inline-block;
                            padding:18px 32px;
                            border-radius:12px;
                            background:rgba(34,197,94,0.08);
                            border:1px solid rgba(34,197,94,0.25);
                            color:#ffffff;
                            font-size:30px;
                            font-weight:700;
                            letter-spacing:6px;
                            font-family:'Courier New',monospace;
                        ">
                            {{ $code }}
                        </div>
                    </td>
                </tr>
            </table>

            <p style="color:#64748b;margin-top:28px;font-size:12px;line-height:1.7;">
                Never share this code with anyone. Invora staff will never ask you for it.
            </p>

        </td>
    </tr>

@endsection
