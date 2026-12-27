# Gold exchange

Players turn a character's gold into points: Shop Points for the shop in the game (ArgusCore's in-game Shop), or the
website shop's points when the "Vote and shop" module is on. The owner sets what a point costs.

## For the site's owner

1. Admin -> Site -> Modules: switch "Gold exchange" on.
2. Admin -> Community -> Gold exchange: the rate (gold for one point), where the points go, the lowest character
   level, gold a character always keeps, and the most points a player gets in 24 hours. Then "Players can exchange".
3. The website's database user needs two rights it does not need otherwise:
   - on the realm's characters database: `GRANT UPDATE (money) ON characters.characters TO 'user'@'host';`
     (reading it already has; this lets it change that one column and nothing else)
   - on the login database: reading and writing `battlepay_account_balance` (it already has that when it may write
     the login database, as for creating accounts).
4. For the shop in the game: `FeatureSystem.BpayStore.Enabled = 1` in worldserver.conf, and products with prices in
   `battlepay_product`.

Players find it on their account page, "Gold exchange" (`/gold-exchange`).

## How an exchange goes

1. The player picks one of their own characters and how many points they want. The character must be out of the game.
2. The gold is taken in one statement that also checks that the character belongs to the player, is not in the game,
   is not deleted and has that much. If any of that is not so, nothing happens.
3. The site waits a moment (`GOLD_EXCHANGE_SETTLE_MS`, 2.5 seconds) and reads the character again. Only when it is
   still out of the game, with exactly that gold missing, are the points given.
4. If the character entered the game in that moment, the exchange is put **on hold**: the game server may have loaded
   the old amount and will write it back, so nobody can tell whether the gold is really gone. No points are given;
   the player is told the exchange's number, and cannot exchange again until it is settled.
5. If the points cannot be given (the database went away), the gold is put back; if that fails too, on hold.

Why the wait: the game server keeps the gold of a character in the game in its memory and writes it to the database
when it saves. Gold taken in the database from a character that is being loaded at that very moment would come back
with the next save, and the player would have the points and the gold.

## For the team

Admin -> Community -> Gold exchanges lists every exchange. One on hold shows a badge in the menu. The owner settles it:

- **Give the points**: the character really lost the gold.
- **Close without points**: the character kept its gold, or you gave it back in the game.

Every exchange and every settlement is written to the security log.

## For a driver of another emulator

The exchange uses two small contracts: the realm's characters store implements `App\Game\Contracts\Wallet`
(`takeMoney`, `giveMoney`), and the accounts store implements `App\Game\Contracts\ShopPoints` when the server has a
shop in the game. Without `Wallet` the page says the realm does not support it.

## Install

This is a module for [ArgusCMS](https://github.com/ArgusCore-Project/ArgusCMS), the website for ArgusCore servers.

In the site's admin panel, open Site -> Modules, choose **Install** next to "Gold exchange", then **Switch on**. The setup
wizard offers it too. When a newer release is out, the same page shows **Update**.

On a server that cannot reach GitHub: download this repository as a zip and add it under Site -> Modules -> Add a module.

## Licence

GNU General Public License, version 3 or later (`LICENSE`).
