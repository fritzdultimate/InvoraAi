<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\RequiresSensitiveAccess;
use App\Services\Bonus\MatchingBonus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class MatchingBonusSettings extends Page
{
    use RequiresSensitiveAccess;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;
    protected static UnitEnum|string|null $navigationGroup = 'Bonuses';
    protected static ?string $navigationLabel = 'Matching deposit';
    protected static ?string $title = 'Matching deposit bonus';
    protected static ?int $navigationSort = 98;

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(MatchingBonus::settings());
    }

    public function form(Schema $schema): Schema
    {
        $on = fn (Get $get) => (bool) $get('enabled');

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Status')
                    ->icon('heroicon-o-power')
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Matching deposit bonus switched on')
                            ->helperText('Off: no deposit gets a match. Bonuses already paid are not touched.')
                            ->onColor('success')
                            ->live(),
                    ]),

                Section::make('Percentage')
                    ->description('A deposit gets the % of the highest row it is above. Example: above 0 = 50%, above 500 = 100% means $300 gets $150 and $800 gets $800.')
                    ->icon('heroicon-o-receipt-percent')
                    ->visible($on)
                    ->schema([
                        Repeater::make('tiers')
                            ->hiddenLabel()
                            ->columns(2)
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Add tier')
                            ->reorderable(false)
                            ->schema([
                                TextInput::make('above')
                                    ->label('Deposit above ($)')
                                    ->live(onBlur: true)
                                    ->numeric()
                                    ->minValue(0)
                                    ->required(),
                                TextInput::make('percent')
                                    ->label('Match (%)')
                                    ->live(onBlur: true)
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(1000)
                                    ->suffix('%')
                                    ->required(),
                            ]),
                    ]),

                Section::make('Who qualifies')
                    ->icon('heroicon-o-funnel')
                    ->columns(2)
                    ->visible($on)
                    ->schema([
                        TextInput::make('min_deposit')
                            ->label('Minimum deposit ($)')
                            ->live(onBlur: true)
                            ->numeric()
                            ->minValue(0)
                            ->helperText('0 = no minimum.'),

                        TextInput::make('max_bonus')
                            ->label('Maximum bonus per deposit ($)')
                            ->live(onBlur: true)
                            ->numeric()
                            ->minValue(0)
                            ->helperText('0 = no cap.'),

                        Toggle::make('first_deposit_only')
                            ->label('First deposit only')
                            ->live()
                            ->helperText('On: only a user\'s first paid deposit is matched. Off: every deposit.'),

                        Toggle::make('include_partial')
                            ->label('Match partially paid deposits')
                            ->helperText('Off: a partial payment waits until the deposit is fully paid.'),

                        Toggle::make('include_admin')
                            ->label('Match deposits created by admin')
                            ->helperText('Deposits an admin creates for a user from the panel.'),
                    ]),

                Section::make('Campaign for users')
                    ->description('What users see while the matching bonus is on. Leave the texts empty to use the ones shown in grey, which follow your tiers.')
                    ->icon('heroicon-o-megaphone')
                    ->columns(2)
                    ->collapsible()
                    ->visible($on)
                    ->schema([
                        Toggle::make('banner_enabled')
                            ->label('Show a campaign banner on the dashboard')
                            ->helperText('A card at the top of every user\'s overview page, like the bot booster.')
                            ->live(),

                        Toggle::make('show_on_deposit')
                            ->label('Show the offer on the deposit page')
                            ->helperText('Users see the bonus they get for the amount they type.'),

                        Grid::make(2)
                            ->visible(fn (Get $get) => (bool) $get('banner_enabled'))
                            ->columnSpanFull()
                            ->schema([
                                TextInput::make('campaign_name')
                                    ->label('Campaign name')
                                    ->maxLength(40)
                                    ->placeholder('Matching Deposit'),

                                ToggleButtons::make('banner_theme')
                                    ->label('Theme')
                                    ->options(['emerald' => 'Emerald', 'gold' => 'Gold', 'violet' => 'Violet'])
                                    ->colors(['emerald' => 'success', 'gold' => 'warning', 'violet' => 'info'])
                                    ->default('emerald')
                                    ->inline(),

                                TextInput::make('headline')
                                    ->maxLength(90)
                                    ->columnSpanFull()
                                    ->placeholder(fn (Get $get) => MatchingBonus::headlineText(self::draft($get))),

                                Textarea::make('description')
                                    ->rows(3)
                                    ->maxLength(300)
                                    ->columnSpanFull()
                                    ->placeholder(fn (Get $get) => MatchingBonus::descriptionText(self::draft($get))),

                                TextInput::make('cta_label')
                                    ->label('Button text')
                                    ->maxLength(30)
                                    ->placeholder('Deposit now'),

                                Toggle::make('show_countdown')
                                    ->label('Show countdown')
                                    ->helperText('Counts down to the end date below. Hidden when there is no end date.'),

                                Toggle::make('show_before_start')
                                    ->label('Announce before it starts')
                                    ->helperText('Shows a "starts in" card while the start date is in the future.'),

                                Toggle::make('dismissible')
                                    ->label('Users can hide it')
                                    ->helperText('It comes back when you save new campaign settings.'),
                            ]),
                    ]),

                Section::make('Running window')
                    ->description('Optional. Leave empty to run with no dates.')
                    ->icon('heroicon-o-calendar')
                    ->columns(2)
                    ->visible($on)
                    ->schema([
                        DateTimePicker::make('starts_at')->label('Starts')->seconds(false),
                        DateTimePicker::make('ends_at')->label('Ends')->seconds(false),
                    ]),
            ]);
    }

    // the form's unsaved values, so the grey default texts follow the tiers being edited
    private static function draft(Get $get): array
    {
        $tiers = collect($get('tiers') ?? [])
            ->filter(fn ($t) => is_numeric($t['above'] ?? null) && is_numeric($t['percent'] ?? null))
            ->values()
            ->all();

        return array_merge(MatchingBonus::settings(), [
            'headline' => '',
            'description' => '',
            'tiers' => $tiers ?: MatchingBonus::DEFAULT_TIERS,
            'first_deposit_only' => (bool) $get('first_deposit_only'),
            'max_bonus' => (float) $get('max_bonus'),
            'min_deposit' => (float) $get('min_deposit'),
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

        // hidden sections are not in the state when switched off, keep what was saved
        MatchingBonus::save(array_merge(MatchingBonus::settings(), $data));

        Notification::make()->title('Matching deposit settings saved')->success()->send();
    }
}
