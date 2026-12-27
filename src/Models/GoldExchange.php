<?php

namespace Modules\GoldExchange\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class GoldExchange extends Model
{
    protected $table = 'gold_exchanges';

    protected $fillable = ['user_id', 'realm_id', 'character_guid', 'character', 'game_account_id', 'copper', 'points', 'target', 'status', 'note'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function gold(): int
    {
        return intdiv((int) $this->copper, 10000);
    }
}
