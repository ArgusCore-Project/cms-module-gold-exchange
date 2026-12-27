<?php

namespace Modules\GoldExchange;

use App\Http\Controllers\Controller;
use App\Models\Realm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\GoldExchange\Models\GoldExchange;
use Throwable;

/** The player's page: which character, how many points, and what became of earlier exchanges. */
class ExchangeController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $account = $user->gameAccount();
        $characters = [];
        if ($account) {
            foreach (Realm::shown()->get() as $realm) {
                try {
                    foreach ($realm->characterStore()->ofAccount($account) as $character) {
                        $characters[] = ['value' => $realm->id.':'.$character->guid, 'realm' => $realm->name, 'character' => $character,
                            'gold' => intdiv($character->money, Exchange::COPPER), 'most' => Exchange::affordable($character),
                            'why' => $character->online ? __('in the game: log out first') : ($character->level < Exchange::minLevel() ? __('below level :level', ['level' => Exchange::minLevel()]) : null)];
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return view('gold-exchange::exchange', [
            'problem' => Exchange::problem(),
            'rate' => Exchange::rate(), 'keep' => Exchange::keep(), 'minLevel' => Exchange::minLevel(),
            'targetName' => Exchange::targetName(), 'inGame' => Exchange::target() === 'game',
            'balance' => Exchange::balance($user, $account), 'leftToday' => Exchange::leftToday($user), 'daily' => Exchange::daily(),
            'characters' => $characters,
            'history' => GoldExchange::where('user_id', $user->id)->latest()->limit(10)->get(),
        ]);
    }

    public function exchange(Request $request)
    {
        $user = $request->user();
        $fail = fn (string $message) => back()->withInput()->withErrors(['gold' => $message]);
        if ($problem = Exchange::problem()) {
            return $fail($problem);
        }
        if ($block = $user->writeBlock()) {
            return $fail($block);
        }
        $data = $request->validate([
            'character' => ['required', 'string', 'regex:/^\d{1,10}:\d{1,20}$/'],
            'points' => ['required', 'integer', 'min:1', 'max:'.Exchange::MAX_POINTS],
            'sure' => ['accepted'],
        ], ['sure.accepted' => __('Tick the box: an exchange cannot be undone.')]);
        [$realmId, $guid] = array_map('intval', explode(':', $data['character']));
        $points = (int) $data['points'];

        // The character must be one of the player's own, read from the game server now
        $realm = Realm::shown()->find($realmId);
        $account = $user->gameAccount();
        try {
            $own = $realm && $account ? $realm->characterStore()->ofAccount($account)->first(fn ($c) => $c->guid === $guid) : null;
        } catch (Throwable $e) {
            report($e);
            return $fail(__('The realm cannot be reached right now. Nothing was taken from your gold.'));
        }
        if (! $own) {
            return $fail(__('Choose one of your own characters.'));
        }
        if ($own->level < Exchange::minLevel()) {
            return $fail(__('A character must be level :level or higher to exchange gold.', ['level' => Exchange::minLevel()]));
        }
        if ($own->online) {
            return $fail(__(':character is in the game. Log out of the game first: gold can only be taken from a character that is not playing.', ['character' => $own->name]));
        }
        if ($points > Exchange::affordable($own)) {
            return $fail(Exchange::affordable($own) > 0
                ? trans_choice(':character has gold for :n point at most.|:character has gold for :n points at most.', Exchange::affordable($own), ['character' => $own->name, 'n' => number_format(Exchange::affordable($own))])
                : __(':character does not have enough gold for a point.', ['character' => $own->name]));
        }

        $lock = Cache::lock('gold-exchange:'.$user->id, 30);
        if (! $lock->get()) {
            return $fail(__('Another exchange of yours is still being handled.'));
        }
        try {
            // Counted under the lock, so two requests at once cannot both fit under the day's limit
            $left = Exchange::leftToday($user);
            if ($left !== null && $points > $left) {
                return $fail($left > 0
                    ? trans_choice('You can exchange for :n more point today.|You can exchange for :n more points today.', $left, ['n' => number_format($left)])
                    : __('You have reached today\'s limit. Try again tomorrow.'));
            }
            if (GoldExchange::where('user_id', $user->id)->where('status', 'unclear')->exists()) {
                return $fail(__('One of your exchanges is on hold. The team has to settle it before you can exchange again.'));
            }
            $result = Exchange::run($user, $account, $realm, $own, $points);
        } finally {
            $lock->release();
        }

        return $result['ok'] ? back()->with('status', $result['message']) : $fail($result['message']);
    }
}
