<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\RequiresSensitiveAccess;
use App\Models\CustomSetting;
use App\Services\Bonus\BonusPayout;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class BonusPayoutSettings extends Page
{
    use RequiresSensitiveAccess;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;
    protected static UnitEnum|string|null $navigationGroup = 'Bonuses';
    protected static ?string $navigationLabel = 'Bonus payout';
    protected static ?string $title = 'Bonus payout';
    protected static ?int $navigationSort = 99;

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'rank_mode' => BonusPayout::get('bonuses.rank_mode'),
            'rank_wallet' => BonusPayout::rankWallet()->value,
            'residual_mode' => BonusPayout::get('bonuses.residual_mode'),
            'residual_wallet' => BonusPayout::residualWallet()->value,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Rank bonus')
                    ->description('One-time bonus paid when a user reaches a new rank.')
                    ->icon('heroicon-o-trophy')
                    ->columns(2)
                    ->schema($this->modeFields('rank')),

                Section::make('Daily residual bonus')
                    ->description('Daily bonus paid based on the user\'s current rank.')
                    ->icon('heroicon-o-arrow-path')
                    ->columns(2)
                    ->schema($this->modeFields('residual')),
            ]);
    }

    private function modeFields(string $prefix): array
    {
        return [
            Radio::make("{$prefix}_mode")
                ->label('Payout')
                ->options([
                    'manual' => 'Manual (stays locked until an admin approves it)',
                    'auto' => 'Automatic (credited to the user straight away)',
                ])
                ->helperText('Only applies to new bonuses. Bonuses already locked stay locked for approval.')
                ->live()
                ->required(),

            Select::make("{$prefix}_wallet")
                ->label('Credit to wallet')
                ->options(BonusPayout::WALLETS)
                ->visible(fn (Get $get) => $get("{$prefix}_mode") === 'auto')
                ->required(fn (Get $get) => $get("{$prefix}_mode") === 'auto'),
        ];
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

        CustomSetting::set('bonuses.rank_mode', $data['rank_mode']);
        CustomSetting::set('bonuses.residual_mode', $data['residual_mode']);

        // wallet is only shown (and saved) when the bonus is on auto
        if ($data['rank_mode'] === 'auto') {
            CustomSetting::set('bonuses.rank_wallet', $data['rank_wallet']);
        }

        if ($data['residual_mode'] === 'auto') {
            CustomSetting::set('bonuses.residual_wallet', $data['residual_wallet']);
        }

        Notification::make()->title('Bonus payout saved')->success()->send();
    }
}
