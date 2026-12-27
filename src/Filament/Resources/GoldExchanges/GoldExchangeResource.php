<?php

namespace Modules\GoldExchange\Filament\Resources\GoldExchanges;

use App\Support\Audit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\GoldExchange\Exchange;
use Modules\GoldExchange\Models\GoldExchange;
use Throwable;
use UnitEnum;

/**
 * Every exchange, for the team to read. One that is "on hold" took the gold but could not safely give the points
 * (the character entered the game at that moment, or the database went away): the owner settles it here.
 */
class GoldExchangeResource extends Resource
{
    protected static ?string $model = GoldExchange::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Community';

    protected static ?int $navigationSort = 15;

    protected static ?string $navigationLabel = 'Gold exchanges';

    protected static ?string $modelLabel = 'exchange';

    protected static ?string $slug = 'gold-exchanges';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = GoldExchange::whereIn('status', ['unclear', 'started'])->where('updated_at', '<', now()->subMinutes(2))->count();
        return $open ? (string) $open : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        $onHold = fn (GoldExchange $record) => in_array($record->status, ['unclear', 'started'], true) && (bool) auth()->user()?->isOwner();

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->label('No.'),
                TextColumn::make('created_at')->label('When')->dateTime('Y-m-d H:i')->sortable(),
                TextColumn::make('user.name')->label('Player')->searchable(),
                TextColumn::make('character')->searchable(),
                TextColumn::make('copper')->label('Gold')->formatStateUsing(fn ($state) => number_format(intdiv((int) $state, Exchange::COPPER))),
                TextColumn::make('points')->description(fn (GoldExchange $record) => $record->target === 'site' ? 'website shop' : 'shop in the game'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => match ($state) { 'done' => 'done', 'failed' => 'not exchanged', 'closed' => 'closed', default => 'on hold' })
                    ->color(fn ($state) => match ($state) { 'done' => 'success', 'failed', 'closed' => 'gray', default => 'warning' }),
                TextColumn::make('note')->limit(70)->placeholder('-')->tooltip(fn ($state) => $state),
            ])
            ->filters([SelectFilter::make('status')->options(['unclear' => 'On hold', 'done' => 'Done', 'failed' => 'Not exchanged', 'closed' => 'Closed'])])
            ->recordActions([
                Action::make('give')->label('Give the points')->color('success')->visible($onHold)->requiresConfirmation()
                    ->modalDescription('Do this when the character really lost the gold (look at it in the game or the armory). The player gets the points now.')
                    ->action(function (GoldExchange $record) {
                        // Taken out of "on hold" first, so two clicks cannot give the points twice
                        if (GoldExchange::whereKey($record->id)->whereIn('status', ['unclear', 'started'])->update(['status' => 'done']) !== 1) {
                            return;
                        }
                        try {
                            Exchange::givePoints($record);
                        } catch (Throwable $e) {
                            GoldExchange::whereKey($record->id)->update(['status' => 'unclear']);
                            Notification::make()->title('The points could not be given')->body($e->getMessage())->danger()->send();
                            return;
                        }
                        $record->update(['note' => mb_substr('Points given by '.auth()->user()->name.'. Before: '.$record->note, 0, 500)]);
                        Audit::log('Gold exchange settled: points given', ['exchange' => $record->id]);
                        Notification::make()->title('Points given')->success()->send();
                    }),
                Action::make('close')->label('Close without points')->color('gray')->visible($onHold)->requiresConfirmation()
                    ->modalDescription('Do this when the character kept its gold (the game server wrote the old amount back), or after you gave the gold back in the game yourself. No points are given.')
                    ->action(function (GoldExchange $record) {
                        if (GoldExchange::whereKey($record->id)->whereIn('status', ['unclear', 'started'])->update(['status' => 'closed']) === 1) {
                            $record->update(['note' => mb_substr('Closed without points by '.auth()->user()->name.'. Before: '.$record->note, 0, 500)]);
                            Audit::log('Gold exchange settled: closed without points', ['exchange' => $record->id]);
                            Notification::make()->title('Closed')->success()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageGoldExchanges::route('/')];
    }
}
