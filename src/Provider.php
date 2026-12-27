<?php

namespace Modules\GoldExchange;

use App\Modules\ModuleServiceProvider;
use App\Support\Menu;
use App\Support\Settings;

class Provider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/gold-exchange.php', 'gold-exchange');
    }

    protected function start(): void
    {
        // Closed until the owner has looked at the rate (Admin -> Community -> Gold exchange)
        Settings::defaults(['gold.open' => false, 'gold.rate' => 1000, 'gold.target' => 'game', 'gold.min_level' => 10, 'gold.keep' => 0, 'gold.daily' => 0]);

        Menu::add('account', 'Gold exchange', 'gold.index', 47, 'players');
    }
}
