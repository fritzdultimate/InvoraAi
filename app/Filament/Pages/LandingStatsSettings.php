<?php

namespace App\Filament\Pages;

use App\Services\LandingStats;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class LandingStatsSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;
    protected static ?string $navigationLabel = 'Landing page stats';
    protected static ?string $title = 'Landing page stats';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(LandingStats::settings());
    }

    public function form(Schema $schema): Schema
    {
        $on = fn (Get $get) => (bool) $get('enabled');

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Status')
                    ->description('Real totals shown under the banner on the home page. They update every 30 seconds while a visitor is on the page.')
                    ->icon('heroicon-o-power')
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Show stats on the landing page')
                            ->onColor('success')
                            ->live(),
                    ]),

                Section::make('Registered users')
                    ->description(fn () => 'Right now: ' . number_format(LandingStats::users()) . ' users (admins not counted).')
                    ->icon('heroicon-o-users')
                    ->columns(2)
                    ->visible($on)
                    ->schema([
                        Toggle::make('show_users')->label('Show the user count'),
                        TextInput::make('users_min')
                            ->label('Only show from')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('users')
                            ->helperText('Hidden until the count reaches this. 0 = always show.'),
                    ]),

                Section::make('Total deposited')
                    ->description(fn () => 'Right now: $' . number_format(LandingStats::depositVolume(), 2) . ' (paid deposits, without the ones excluded on the Deposits page).')
                    ->icon('heroicon-o-banknotes')
                    ->columns(2)
                    ->visible($on)
                    ->schema([
                        Toggle::make('show_deposits')->label('Show the deposit total'),
                        TextInput::make('deposits_min')
                            ->label('Only show from')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('$')
                            ->helperText('Hidden until the total reaches this. 0 = always show.'),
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
        // hidden sections are not in the state when switched off, keep what was saved
        LandingStats::save(array_merge(LandingStats::settings(), $this->form->getState()));

        Notification::make()->title('Landing page stats saved')->success()->send();
    }
}
