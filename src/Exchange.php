<?php

namespace Modules\GoldExchange;

use App\Game\Contracts\ShopPoints;
use App\Game\Contracts\Wallet;
use App\Game\Data\Character;
use App\Game\Data\GameAccount;
use App\Game\GameManager;
use App\Models\Realm;
use App\Models\User;
use App\Modules\ModuleManager;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Support\Sleep;
use Modules\GoldExchange\Models\GoldExchange;
use Throwable;

/**
 * Gold for points. The gold is taken from a character that is not in the game, in one statement that also checks it
 * is the player's own and has that much; then the exchange waits a moment and looks again, and only when the
 * character is still out of the game with exactly that gold missing are the points given. Every step is written to
 * gold_exchanges first, so an exchange that stops half way is found by the team and never silently lost or doubled.
 */
class Exchange
{
    public const COPPER = 10000;     // one gold

    public const MAX_POINTS = 100000;

    public static function isOpen(): bool
    {
        return (bool) Settings::get('gold.open') && self::rate() > 0;
    }

    /** Gold for one point. */
    public static function rate(): int
    {
        return max(0, (int) Settings::get('gold.rate'));
    }

    public static function minLevel(): int
    {
        return max(1, (int) Settings::get('gold.min_level'));
    }

    /** Gold a character keeps whatever is exchanged. */
    public static function keep(): int
    {
        return max(0, (int) Settings::get('gold.keep'));
    }

    /** Points a player may get in 24 hours; 0 = no limit. */
    public static function daily(): int
    {
        return max(0, (int) Settings::get('gold.daily'));
    }

    /** "site" only while the website's shop is there to spend them in. */
    public static function target(): string
    {
        return Settings::get('gold.target') === 'site' && app(ModuleManager::class)->isEnabled('vote-shop') ? 'site' : 'game';
    }

    public static function targetName(): string
    {
        return self::target() === 'site' ? __('points for the website\'s shop') : __('Shop Points for the shop in the game');
    }

    private static function shop(): ?ShopPoints
    {
        $accounts = app(GameManager::class)->driver()->accounts();
        return $accounts instanceof ShopPoints ? $accounts : null;
    }

    /** Why nobody can exchange right now (for the page and the owner), or null. */
    public static function problem(): ?string
    {
        if (! self::isOpen()) {
            return __('The gold exchange is closed at the moment.');
        }
        if (self::target() === 'game') {
            try {
                if (! self::shop()?->shopPointsReady()) {
                    return __('This game server has no shop in the game to give points for.');
                }
            } catch (Throwable) {
                return __('The game server cannot be reached right now.');
            }
        }
        return null;
    }

    /** The player's points where the exchange puts them, or null when that cannot be read. */
    public static function balance(User $user, ?GameAccount $account): ?int
    {
        try {
            if (self::target() === 'site') {
                return \Modules\VoteShop\Points::balance($user);
            }
            return $account && self::shop() ? self::shop()->shopPoints($account->id) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Points the player can still get today; null = no limit. */
    public static function leftToday(User $user): ?int
    {
        if (self::daily() === 0) {
            return null;
        }
        // An exchange nobody could confirm counts too: its points may still be given
        $used = (int) GoldExchange::where('user_id', $user->id)->whereIn('status', ['done', 'unclear', 'started'])
            ->where('created_at', '>=', now()->subDay())->sum('points');
        return max(0, self::daily() - $used);
    }

    /** The most points this character's gold is good for. */
    public static function affordable(Character $character): int
    {
        $spare = intdiv($character->money, self::COPPER) - self::keep();
        return self::rate() > 0 && $spare > 0 ? intdiv($spare, self::rate()) : 0;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function run(User $user, GameAccount $account, Realm $realm, Character $character, int $points): array
    {
        $no = fn (string $message) => ['ok' => false, 'message' => $message];
        $store = $realm->characterStore();
        if (! $store instanceof Wallet) {
            return $no(__('This realm does not support the gold exchange.'));
        }
        $copper = $points * self::rate() * self::COPPER;

        $exchange = GoldExchange::create(['user_id' => $user->id, 'realm_id' => $realm->id, 'character_guid' => $character->guid, 'character' => $character->name,
            'game_account_id' => $account->id, 'copper' => $copper, 'points' => $points, 'target' => self::target(), 'status' => 'started']);
        $end = function (string $status, ?string $note = null) use ($exchange) {
            rescue(fn () => $exchange->update(['status' => $status, 'note' => $note ? mb_substr($note, 0, 500) : null]));
        };

        try {
            $before = $store->find($character->guid);
            if (! $before || $before->online || ! $store->takeMoney($character->guid, $account->gameAccountIds, $copper)) {
                $end('failed', 'Nothing taken: the character was in the game or did not have the gold.');
                return $no(__('Nothing was exchanged: :character must be out of the game and have the gold. Log out of the game and try again.', ['character' => $character->name]));
            }
        } catch (Throwable $e) {
            report($e);
            $end('failed', 'Nothing taken: '.$e->getMessage());
            return $no(__('The realm cannot be reached right now. Nothing was taken from your gold.'));
        }

        // The gold is gone from here on. What happens next is either the points, the gold back, or a line for the team.
        $unclear = function (string $note) use ($end, $exchange, $character) {
            $end('unclear', $note);
            Audit::log('Gold exchange needs a look', ['exchange' => $exchange->id, 'character' => $character->name, 'why' => $note]);
            return ['ok' => false, 'message' => __('The exchange could not be finished safely and is on hold. Tell the team exchange number :number: they give you the points or the gold back.', ['number' => $exchange->id])];
        };

        try {
            Sleep::usleep(max(0, (int) config('gold-exchange.settle_ms')) * 1000);
            $after = $store->find($character->guid);
        } catch (Throwable $e) {
            report($e);
            return $unclear('Gold taken, but the character could not be read again: '.$e->getMessage());
        }
        if (! $after || $after->online || $after->money !== $before->money - $copper) {
            // The game server was loading the character while the gold was taken: it may write the old amount back
            return $unclear('Gold taken, but the character entered the game or its gold changed right afterwards.');
        }

        try {
            if ($exchange->target === 'site') {
                \Modules\VoteShop\Points::add($user, $points, 'Gold exchange: '.number_format($exchange->gold()).' gold from '.$character->name);
            } else {
                self::shop()->addShopPoints($account->id, $points);
            }
        } catch (Throwable $e) {
            report($e);
            // No points: the gold goes back, if the character is still out of the game
            try {
                if ($store->giveMoney($character->guid, $copper)) {
                    $end('failed', 'Points could not be given, gold returned: '.$e->getMessage());
                    return $no(__('The points could not be given, so your gold was put back. Please try again later.'));
                }
            } catch (Throwable $again) {
                report($again);
            }
            return $unclear('Gold taken, points not given, gold not returned: '.$e->getMessage());
        }

        $end('done');
        Audit::log('Gold exchanged', ['exchange' => $exchange->id, 'character' => $character->name, 'gold' => $exchange->gold(), 'points' => $points, 'target' => $exchange->target]);

        return ['ok' => true, 'message' => trans_choice(':gold gold from :character became :n point.|:gold gold from :character became :n points.', $points,
            ['gold' => number_format($exchange->gold()), 'character' => $character->name, 'n' => number_format($points)])];
    }

    /** The team settles an exchange on hold by giving the points. */
    public static function givePoints(GoldExchange $exchange): void
    {
        if ($exchange->target === 'site') {
            \Modules\VoteShop\Points::add($exchange->user, $exchange->points, 'Gold exchange '.$exchange->id.': settled by the team');
        } else {
            self::shop()->addShopPoints((int) $exchange->game_account_id, (int) $exchange->points);
        }
    }
}
