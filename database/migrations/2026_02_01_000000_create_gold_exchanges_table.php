<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every exchange a player started, whatever became of it
        Schema::create('gold_exchanges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('realm_id');
            $table->unsignedBigInteger('character_guid');
            $table->string('character', 24);
            $table->unsignedBigInteger('game_account_id');
            $table->unsignedBigInteger('copper');                  // what the character paid
            $table->unsignedInteger('points');
            $table->string('target', 10);                          // game (the shop in the game) or site (the website's shop)
            $table->string('status', 20);                          // started, done, failed, unclear
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gold_exchanges');
    }
};
