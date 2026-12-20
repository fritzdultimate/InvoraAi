<?php

namespace App\Livewire\Settings;

use App\Services\EmailChangeService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EmailChange extends Component
{
    // idle | awaiting_old | awaiting_new | done
    #[Locked]
    public string $step = 'idle';

    public string $new_email = '';
    public string $old_code = '';
    public string $new_code = '';

    #[Locked]
    public string $pendingEmail = '';

    // shown as a card inside the dashboard profile page instead of its own page
    #[Locked]
    public bool $embedded = false;

    public function mount(EmailChangeService $service): void
    {
        $active = $service->activeFor(Auth::user());

        if ($active) {
            $this->step = $active->status;
            $this->pendingEmail = $active->new_email;
        }
    }

    public function sendOldCode(EmailChangeService $service): void
    {
        $this->validate(['new_email' => ['required', 'email', 'max:255']]);

        try {
            $request = $service->request(Auth::user(), $this->new_email);
        } catch (DomainException $e) {
            $this->addError('new_email', $e->getMessage());

            return;
        }

        $this->pendingEmail = $request->new_email;
        $this->step = 'awaiting_old';
        $this->reset('old_code');
        session()->flash('email-change-status', 'We sent a code to your current email address.');
    }

    public function confirmOldCode(EmailChangeService $service): void
    {
        $this->validate(['old_code' => ['required', 'string', 'size:10']]);

        try {
            $service->confirmOldCode(Auth::user(), $this->old_code);
        } catch (DomainException $e) {
            $this->addError('old_code', $e->getMessage());

            return;
        }

        $this->step = 'awaiting_new';
        $this->reset('new_code');
        session()->flash('email-change-status', 'Code confirmed. We sent a verification code to your new email address.');
    }

    public function verifyNewEmail(EmailChangeService $service): void
    {
        $this->validate(['new_code' => ['required', 'string', 'size:10']]);

        try {
            $service->verifyNewEmail(Auth::user(), $this->new_code);
        } catch (DomainException $e) {
            $this->addError('new_code', $e->getMessage());

            return;
        }

        $this->step = 'done';
        $this->reset('new_email', 'old_code', 'new_code', 'pendingEmail');
        session()->flash('email-change-status', 'Your email address has been changed. Withdrawals are paused for 24 hours for your security.');
    }

    public function cancel(): void
    {
        $this->reset('new_email', 'old_code', 'new_code', 'pendingEmail');
        $this->step = 'idle';
    }

    public function render()
    {
        return view('livewire.settings.email-change');
    }
}
