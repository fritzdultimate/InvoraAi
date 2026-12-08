<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\RequiresSensitiveAccess;
use App\Models\CustomSetting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class RegistrationSettings extends Page
{
    use RequiresSensitiveAccess;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;
    protected static ?string $navigationLabel = 'Sign-up settings';
    protected static ?string $title = 'Sign-up settings';

    public ?array $data = [];

    public static function referralRequired(): bool
    {
        return CustomSetting::get('registration.require_referral', '0') === '1';
    }

    public function mount(): void
    {
        $this->form->fill(['require_referral' => static::referralRequired()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Referral code')
                    ->icon('heroicon-o-user-plus')
                    ->schema([
                        Toggle::make('require_referral')
                            ->label('Require a referral code to sign up')
                            ->helperText('On: people can only register with a valid referral code or invite link (website and app). Off: the code is optional.')
                            ->onColor('success'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save settings')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        CustomSetting::set('registration.require_referral', $data['require_referral'] ? '1' : '0');

        Notification::make()->title('Sign-up settings saved')->success()->send();
    }
}
