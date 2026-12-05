<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\LedgerAsset;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery {
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable, HasRoles, HasApiTokens;

    public function canAccessPanel(Panel $panel): bool {
        return $this->hasRole('admin');
    }

    // admin panel authenticator (separate from the user-side Fortify 2FA)
    public function getAppAuthenticationSecret(): ?string {
        return $this->admin_2fa_secret;
    }

    public function saveAppAuthenticationSecret(?string $secret): void {
        $this->admin_2fa_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array {
        return $this->admin_2fa_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(?array $codes): void {
        $this->admin_2fa_recovery_codes = $codes;
        $this->save();
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'firstname',
        'lastname',
        'affiliate_code',
        'referrer_id',
        'main_balance',
        'deposit_balance',
        'referral_balance',
        'profit_balance',
        'locked_balance',
        'suspended_at',
        'main_balance',
        'deposit_balance',
        'locked_balance',
        'referral_balance',
        'profit_balance',
        'deposit_bonus_balance',
        'country',
        'phone_number',
        'dob',
        'kyc_status',
        'kyc_submitted_at',
        'two_factor_enable',
        'notify_login_attempts',
        'notify_email_notifications',
        'notify_deposit_alerts',
        'notify_withdrawal_alerts',
        'notify_security_alerts',
        'last_verification_sent_at',
        'email_verified_at',
        'sensitive_actions_locked_until',
        'pss',
        'has_seen_tour',
        'can_receive_referral_bonus',
        'can_distribute_referral_bonus',
        'can_receive_rank_bonus',
        'can_receive_rank_residual_bonus',
        'leader_since',
        'leader_set_by',
        'username_changed_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
        'admin_2fa_secret',
        'admin_2fa_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'sensitive_actions_locked_until' => 'datetime',
            'password' => 'hashed',
            'suspended_at' => 'datetime',
            'dob' => 'date',
            'username_changed_at' => 'datetime',
            // Fortify's TwoFactorAuthenticatable trait writes this column as a
            // timestamp but this model never cast it, so it came back from the
            // database as a plain string — breaking any ->format() call on it
            // (e.g. the "Enabled on :date" line on Settings > Two-Factor).
            'two_factor_confirmed_at' => 'datetime',
            'admin_2fa_secret' => 'encrypted',
            'admin_2fa_recovery_codes' => 'encrypted:array',
            'two_factor_enable' => 'boolean',
            'notify_login_attempts' => 'boolean',
            'notify_email_notifications' => 'boolean',
            'notify_deposit_alerts' => 'boolean',
            'notify_withdrawal_alerts' => 'boolean',
            'notify_security_alerts' => 'boolean',
            'last_verification_sent_at' => 'datetime',
            'has_seen_tour' => 'boolean',
            'can_receive_referral_bonus' => 'boolean',
            'can_distribute_referral_bonus' => 'boolean',
            'can_receive_rank_bonus' => 'boolean',
            'can_receive_rank_residual_bonus' => 'boolean',
            'leader_since' => 'datetime',

        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    // public function syncBalances() {
    //     $this->main_balance = 
    //         $this->deposit_balance +
    //         $this->referral_balance +
    //         $this->profit_balance;

    //     $this->save();
    // }

    public function getTotalBalanceAttribute(): string {

        $sum = bcadd((string) $this->main_balance, (string) $this->profit_balance, 8);

        $sum = bcadd($sum, (string) $this->referral_balance, 8);
        $sum = bcadd($sum, (string) $this->deposit_balance, 8);
        $sum = bcadd($sum, (string) $this->deposit_bonus_balance, 8);

        return $sum;
    }

    public function botLicenses() {
        return $this->hasMany(BotLicense::class);
    }

    public function hasActiveLicense() {
        return $this->botLicenses()->whereFuture('expires_at')->exists();
    }

    public function ledgers() {
        return $this->hasMany(WalletLedger::class);
    }

    public function getBalance(LedgerAsset $asset): float {
        return $this->ledgers()
            ->where('asset', $asset)
            ->latest('id')
            ->value('balance_after') ?? 0;
    }

    public function deposits() {
        return $this->hasMany(Deposit::class);
    }

    public function isAdmin() {
        return $this->hasRole(['admin']) || $this->email === 'fritzdultimate7@gmail.com';
    }

    public function kyc() {
        return $this->hasOne(KycVerification::class);
    }

    public function notifications() {
        return $this->belongsToMany(Notification::class)
            ->withPivot('read_at', 'dismissed_at', 'seen_at')
            ->withTimestamps();
    }

    public function rank() {
        return $this->hasOne(UserRank::class);
    }

    public function referredBy() {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referrals() {
        return $this->hasMany(User::class, 'referrer_id');
    }

    public function botInvestments() {
        return $this->hasMany(BotInvestment::class);
    }

    public function isActive(): bool {
        $monthlyInvestment = BotInvestment::where('user_id', $this->id)
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->whereYear('created_at', now()->year)
            ->sum('amount');

        $hasActiveReferral = $this->referrals()
            ->whereHas('botInvestments')
            ->exists();

        return $monthlyInvestment >= 500 && $hasActiveReferral;
    }

    public function waitlist() {
        return $this->hasOne(Waitlist::class);
    }

    public function cardOrders() {
        return $this->hasMany(CardOrder::class);
    }

    public function challengeEntries() {
        return $this->hasMany(ChallengeEntry::class);
    }

    public function sensitiveActionsLocked(): bool
    {
        return $this->sensitive_actions_locked_until !== null
            && $this->sensitive_actions_locked_until->isFuture();
    }

    public function lockSensitiveActions(int $hours = 24): void
    {
        $this->forceFill(['sensitive_actions_locked_until' => now()->addHours($hours)])->save();
    }

    public function emailChangeRequests()
    {
        return $this->hasMany(\App\Models\EmailChangeRequest::class);
    }
}
