<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->ulid('reference')->unique();
            $table->string('provider');
            $table->string('provider_reference');
            $table->bigInteger('amount');
            $table->jsonb('payload');
            $table->timestamps();

            $table->unique(['provider', 'provider_reference']);
        });

        DB::statement('ALTER TABLE deposits ADD CONSTRAINT deposits_amount_positive CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('deposits');
    }
};
