<div class="invora-email-wrapper {{ $embedded ? 'is-embedded' : '' }}">
    <style>
        .invora-email-wrapper { max-width: 640px; margin: 0 auto; }
        .invora-email-wrapper.is-embedded { max-width: none; margin: 0; }
        .invora-email-wrapper.is-embedded .invora-email-current { margin-top: 0; }
        .invora-email-back {
            display: inline-flex; align-items: center; gap: .35rem;
            font-size: .85rem; color: var(--text-secondary, #94a3b8);
            text-decoration: none; margin-bottom: 1rem;
        }
        .invora-email-card {
            background: var(--card, #273142);
            border: 1px solid rgba(148,163,184,.14);
            border-radius: 16px; padding: 1.5rem;
        }
        .invora-email-head h3 { margin: 0; font-size: 1.15rem; font-weight: 700; }
        .invora-email-head p { margin: .25rem 0 0; font-size: .85rem; color: var(--text-secondary, #94a3b8); }
        .invora-email-current {
            margin: 1.25rem 0; padding: .9rem 1rem; border-radius: 12px;
            background: rgba(148,163,184,.08); border: 1px solid rgba(148,163,184,.12);
        }
        .invora-email-current span { display: block; font-size: .72rem; text-transform: uppercase; letter-spacing: .5px; color: var(--text-secondary, #94a3b8); }
        .invora-email-current strong { font-size: 1rem; }
        .invora-email-field { margin-bottom: 1.1rem; }
        .invora-email-field label { display: block; font-size: .8rem; font-weight: 600; margin-bottom: .4rem; }
        .invora-email-field input {
            width: 100%; padding: .75rem .9rem; border-radius: 10px;
            background: rgba(15,23,42,.35); border: 1px solid rgba(148,163,184,.2);
            color: inherit; font-size: .95rem; outline: none;
        }
        .invora-email-field input:focus { border-color: #22c55e; }
        .invora-email-field input.code { letter-spacing: 4px; font-family: 'Courier New', monospace; text-transform: uppercase; font-size: 1.1rem; }
        .invora-email-hint { font-size: .8rem; color: var(--text-secondary, #94a3b8); line-height: 1.6; margin-bottom: 1.1rem; }
        .invora-email-error { color: #f87171; font-size: .8rem; margin-top: .4rem; }
        .invora-email-flash {
            background: rgba(34,197,94,.12); color: #4ade80; border: 1px solid rgba(34,197,94,.25);
            border-radius: 10px; padding: .7rem .9rem; font-size: .85rem; margin-bottom: 1.1rem;
        }
        .invora-email-warn {
            background: rgba(245,158,11,.1); color: #fbbf24; border: 1px solid rgba(245,158,11,.3);
            border-radius: 10px; padding: .7rem .9rem; font-size: .82rem; line-height: 1.6; margin-bottom: 1.1rem;
        }
        .invora-email-actions { display: flex; gap: .6rem; align-items: center; }
        .invora-email-wrapper .invora-btn-primary {
            background: linear-gradient(135deg,#009A76,#22c55e); color: #fff; border: none;
            padding: .75rem 1.4rem; border-radius: 10px; font-size: .9rem; font-weight: 600; cursor: pointer;
        }
        .invora-email-wrapper .invora-btn-primary:hover { opacity: .92; }
        .invora-email-wrapper .invora-btn-ghost {
            background: transparent; color: var(--text-secondary, #94a3b8);
            border: 1px solid rgba(148,163,184,.2); padding: .75rem 1.1rem; border-radius: 10px;
            font-size: .9rem; cursor: pointer;
        }
    </style>

    @unless ($embedded)
        <a href="{{ route('settings') }}" class="invora-email-back" wire:navigate>
            <i class="ri-arrow-left-line"></i> Back to settings
        </a>
    @endunless

    <div class="{{ $embedded ? 'invora-card mt-4' : 'invora-email-card' }}" id="change-email">
        @if ($embedded)
            <div class="invora-card-header">
                <i class="ri-mail-settings-line"></i> Email Address
            </div>
        @else
            <div class="invora-email-head">
                <h3>Email Address</h3>
                <p>Change the email address on your account</p>
            </div>
        @endif

        @if (session('email-change-status'))
            <div class="invora-email-flash" style="margin-top:1.1rem;">{{ session('email-change-status') }}</div>
        @endif

        <div class="invora-email-current">
            <span>Current email</span>
            <strong>{{ auth()->user()->email }}</strong>
        </div>

        @if ($step === 'idle' || $step === 'done')
            <form wire:submit="sendOldCode">
                <div class="invora-email-field">
                    <label>New email address</label>
                    <input type="email" wire:model="new_email" autocomplete="email" placeholder="you@example.com">
                    @error('new_email') <div class="invora-email-error">{{ $message }}</div> @enderror
                </div>
                <p class="invora-email-hint">
                    We'll first send a 10-character code to your current email to confirm it's you,
                    then a code to the new address to verify it. The change only completes once both are confirmed.
                </p>
                <div class="invora-email-actions">
                    <button type="submit" class="invora-btn-primary">Send confirmation code</button>
                </div>
            </form>

        @elseif ($step === 'awaiting_old')
            <form wire:submit="confirmOldCode">
                <p class="invora-email-hint">
                    Enter the code we sent to your <strong>current</strong> email to confirm changing it to
                    <strong>{{ $pendingEmail }}</strong>.
                </p>
                <div class="invora-email-field">
                    <label>Code from current email</label>
                    <input type="text" class="code" maxlength="10" wire:model="old_code" placeholder="XXXXXXXXXX">
                    @error('old_code') <div class="invora-email-error">{{ $message }}</div> @enderror
                </div>
                <div class="invora-email-actions">
                    <button type="submit" class="invora-btn-primary">Confirm</button>
                    <button type="button" class="invora-btn-ghost" wire:click="cancel">Cancel</button>
                </div>
            </form>

        @elseif ($step === 'awaiting_new')
            <form wire:submit="verifyNewEmail">
                <p class="invora-email-hint">
                    Enter the verification code we sent to <strong>{{ $pendingEmail }}</strong>.
                </p>
                <div class="invora-email-warn">
                    After your email changes, withdrawals and other sensitive actions will be paused for 24 hours for your security.
                </div>
                <div class="invora-email-field">
                    <label>Code from new email</label>
                    <input type="text" class="code" maxlength="10" wire:model="new_code" placeholder="XXXXXXXXXX">
                    @error('new_code') <div class="invora-email-error">{{ $message }}</div> @enderror
                </div>
                <div class="invora-email-actions">
                    <button type="submit" class="invora-btn-primary">Verify &amp; change email</button>
                    <button type="button" class="invora-btn-ghost" wire:click="cancel">Cancel</button>
                </div>
            </form>
        @endif
    </div>
</div>
