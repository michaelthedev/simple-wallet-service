<?php

use App\Enums\TransactionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->ulid('reference')->unique();
            $table->string('idempotency_key');
            $table->string('product_code');
            $table->string('product_name');
            $table->string('recipient');
            $table->bigInteger('amount');
            $table->bigInteger('bonus_amount');
            $table->bigInteger('cash_amount');
            $table->enum('status', array_column(TransactionStatus::cases(), 'value'))->default(TransactionStatus::Pending->value);
            $table->string('reason')->nullable();
            $table->string('supplier');
            $table->string('supplier_reference')->nullable();
            $table->timestamps();

            $table->unique(['wallet_id', 'idempotency_key']);
            $table->index(['status', 'created_at']);
        });

        DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_amount_split CHECK (amount > 0 AND bonus_amount >= 0 AND cash_amount >= 0 AND bonus_amount + cash_amount = amount)');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
