<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->bigInteger('cash_balance')->default(0);
            $table->bigInteger('bonus_balance')->default(0);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_cash_balance_non_negative CHECK (cash_balance >= 0)');
        DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_bonus_balance_non_negative CHECK (bonus_balance >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
