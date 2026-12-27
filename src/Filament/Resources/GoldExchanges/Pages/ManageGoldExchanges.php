<?php

namespace Modules\GoldExchange\Filament\Resources\GoldExchanges\Pages;

use Filament\Resources\Pages\ManageRecords;
use Modules\GoldExchange\Filament\Resources\GoldExchanges\GoldExchangeResource;

class ManageGoldExchanges extends ManageRecords
{
    protected static string $resource = GoldExchangeResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
