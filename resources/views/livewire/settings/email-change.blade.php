<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout :heading="__('Email address')" :subheading="__('Change the email address on your account')">

        @if (session('email-change-status'))
            <flux:text class="mb-4 font-medium !text-green-600 dark:!text-green-400">
                {{ session('email-change-status') }}
            </flux:text>
        @endif

        <div class="mb-6">
            <flux:text class="text-sm">{{ __('Current email') }}</flux:text>
            <flux:heading size="lg">{{ auth()->user()->email }}</flux:heading>
        </div>

        @if ($step === 'idle' || $step === 'done')
            <form wire:submit="sendOldCode" class="space-y-6 max-w-md">
                <flux:input wire:model="new_email" :label="__('New email address')" type="email" required autocomplete="email" />

                <flux:text class="text-sm text-zinc-500">
                    {{ __('We will first send a 10-character code to your current email to confirm it is you, then a code to the new address to verify it. The change only completes once both are confirmed.') }}
                </flux:text>

                <flux:button variant="primary" type="submit">{{ __('Send confirmation code') }}</flux:button>
            </form>
        @elseif ($step === 'awaiting_old')
            <form wire:submit="confirmOldCode" class="space-y-6 max-w-md">
                <flux:text>
                    {{ __('Enter the code we sent to your current email address to confirm changing it to') }}
                    <strong>{{ $pendingEmail }}</strong>.
                </flux:text>

                <flux:input wire:model="old_code" :label="__('Code from current email')" type="text" maxlength="10" required />

                <div class="flex items-center gap-3">
                    <flux:button variant="primary" type="submit">{{ __('Confirm') }}</flux:button>
                    <flux:button variant="ghost" type="button" wire:click="cancel">{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        @elseif ($step === 'awaiting_new')
            <form wire:submit="verifyNewEmail" class="space-y-6 max-w-md">
                <flux:text>
                    {{ __('Enter the verification code we sent to') }}
                    <strong>{{ $pendingEmail }}</strong>.
                </flux:text>

                <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    {{ __('After your email changes, withdrawals and other sensitive actions will be paused for 24 hours for your security.') }}
                </div>

                <flux:input wire:model="new_code" :label="__('Code from new email')" type="text" maxlength="10" required />

                <div class="flex items-center gap-3">
                    <flux:button variant="primary" type="submit">{{ __('Verify and change email') }}</flux:button>
                    <flux:button variant="ghost" type="button" wire:click="cancel">{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        @endif

    </x-settings.layout>
</section>
