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
        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->ulid('reference')->unique();
            $table->string('idempotency_key');
            $table->bigInteger('amount');
            $table->string('bank_code');
            $table->string('account_number');
            $table->enum('status', array_column(TransactionStatus::cases(), 'value'))->default(TransactionStatus::Pending->value);
            $table->string('reason')->nullable();
            $table->string('provider');
            $table->string('payout_reference')->nullable();
            $table->timestamps();

            $table->unique(['wallet_id', 'idempotency_key']);
        });

        DB::statement('ALTER TABLE withdrawals ADD CONSTRAINT withdrawals_amount_positive CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawals');
    }
};
