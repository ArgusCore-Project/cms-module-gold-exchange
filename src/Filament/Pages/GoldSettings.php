<?php

namespace Modules\GoldExchange\Filament\Pages;

use App\Modules\ModuleManager;
use App\Support\Audit;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\GoldExchange\Exchange;
use UnitEnum;

/** The exchange's rate and limits. Owner only: it decides what gold is worth on the server. */
class GoldSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Community';

    protected static ?int $navigationSort = 14;

    protected static ?string $navigationLabel = 'Gold exchange';

    protected static ?string $title = 'Gold exchange';

    protected static ?string $slug = 'gold-exchange';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isOwner();
    }

    public function mount(): void
    {
        $this->form->fill(['open' => (bool) Settings::get('gold.open'), 'rate' => Exchange::rate(), 'target' => Exchange::target(),
            'min_level' => Exchange::minLevel(), 'keep' => Exchange::keep(), 'daily' => Exchange::daily()]);
    }

    public function form(Schema $schema): Schema
    {
        $targets = ['game' => 'The shop in the game (Shop Points)'];
        if (app(ModuleManager::class)->isEnabled('vote-shop')) {
            $targets['site'] = 'The website\'s shop (the points players also get for voting)';
        }

        return $schema->statePath('data')->components([
            Section::make('Gold for points')
                ->description('Players turn a character\'s gold into points on their account page. The gold is taken from a character that is not in the game; '
                    .'the points go to the player\'s account. An exchange cannot be turned back by the player.')
                ->columns(2)->schema([
                    Toggle::make('open')->label('Players can exchange')->columnSpanFull()
                        ->helperText('Off: the page says the exchange is closed. Set the rate before you switch it on.'),
                    TextInput::make('rate')->label('Gold for one point')->numeric()->integer()->minValue(1)->maxValue(10000000)->required()
                        ->helperText('1000 = a player pays 1,000 gold for each point.'),
                    Select::make('target')->label('The points go to')->options($targets)->required()->native(false)
                        ->helperText('The shop in the game needs it switched on in worldserver.conf (FeatureSystem.BpayStore.Enabled).'),
                    TextInput::make('min_level')->label('Lowest character level')->numeric()->integer()->minValue(1)->maxValue(255)->required()
                        ->helperText('Characters below it cannot exchange.'),
                    TextInput::make('keep')->label('Gold a character keeps')->numeric()->integer()->minValue(0)->maxValue(99999999)->required()
                        ->helperText('Never taken, whatever is exchanged. 0 = a character can exchange all of its gold.'),
                    TextInput::make('daily')->label('Most points a player gets in 24 hours')->numeric()->integer()->minValue(0)->maxValue(Exchange::MAX_POINTS)->required()
                        ->helperText('0 = no limit.'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        Settings::set([
            'gold.open' => (bool) $data['open'], 'gold.rate' => (int) $data['rate'], 'gold.target' => $data['target'] === 'site' ? 'site' : 'game',
            'gold.min_level' => (int) $data['min_level'], 'gold.keep' => (int) $data['keep'], 'gold.daily' => (int) $data['daily'],
        ]);
        Settings::forget();
        Audit::log('Gold exchange settings saved', ['open' => (bool) $data['open'], 'rate' => (int) $data['rate'], 'target' => $data['target']]);

        $problem = Exchange::problem();
        $problem && (bool) $data['open']
            ? Notification::make()->title('Saved, but players cannot exchange yet')->body($problem)->warning()->send()
            : Notification::make()->title('Saved')->success()->send();
    }
}
