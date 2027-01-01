<?php

namespace App\Livewire\Dashboard;

use App\Services\UsernameService;
use App\Support\Countries;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Profile extends Component
{
    public $fullname;
    public $phone;
    public $current_password;
    public $password;
    public $password_confirmation;
    public $country;
    public $dob;
    public $username;

    public function updatePassword() {
        $user = auth()->user();

        $this->validate([
            'current_password' => ['required'],
            'password' => ['required', 'min:6', 'confirmed'],
        ]);

        if (!Hash::check($this->current_password, $user->password)) {
            $this->addError('current_password', 'Current password is incorrect.');
            return;
        }

        $user->update([
            'password' => Hash::make($this->password)
        ]);

        $this->reset([
            'current_password',
            'password',
            'password_confirmation'
        ]);

        $this->dispatch('success', message: 'Password updated successfully.');
    }

    public function updateUsername() {
        $user = auth()->user();

        UsernameService::change($user, (string) $this->username);

        $this->username = $user->name;
        $this->dispatch('success', message: 'Username updated successfully.');
    }

    public function updateChanges() {

    try {
            $this->validate([
                'phone' => ['required', 'string', 'min:7', 'max:20'],
                'country' => ['required', Rule::in(config('countries.names'))],
                'dob' => ['required', 'date', 'before:today'],
                'fullname' => ['required', 'string', 'max:255'],
            ], [
                'phone.required' => 'Phone number is required.',
                'phone.min' => 'Phone number looks too short.',
                'country.required' => 'Please select your country.',
                'country.in' => 'Please select your country from the list.',
            ]);

            $nameParts = explode(' ', $this->fullname, 2);
            $firstName = $nameParts[0] ?? '';
            $lastName = $nameParts[1] ?? '';

            auth()->user()->update([
                'country' => $this->country,
                'phone_number' => $this->phone,
                'dob' => $this->dob,
                'firstname' => $firstName,
                'lastname' => $lastName
            ]);

            $this->dispatch('success', message: 'Profile updated successfully.');
        } catch(\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function mount() {
        $user = auth()->user();
        $this->fullname = $user->firstname . ' ' . $user->lastname;
        $this->phone = $user->phone_number;
        $this->username = $user->name;
        // the dropdown needs a name from our list; starts on the detected country until they choose
        $code = Countries::forUser($user);
        $this->country = $code ? Countries::name($code) : '';
        
        $this->dob = $user->dob?->format('Y-m-d');
    }
    public function render() {
        return view('livewire.dashboard.profile', [
            'usernameNextChange' => UsernameService::nextChangeAt(auth()->user()),
        ]);
    }
}
