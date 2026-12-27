<?php

return [
    // How long the exchange waits after taking the gold before it gives the points, in milliseconds. In that time a
    // character that was just being loaded by the game server shows up as online, and the exchange is held back.
    'settle_ms' => (int) env('GOLD_EXCHANGE_SETTLE_MS', 2500),
];
