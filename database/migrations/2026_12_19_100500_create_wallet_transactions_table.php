<?php

use App\Enums\BalanceType;
use App\Enums\TransactionType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->ulid('reference')->unique();
            $table->enum('type', array_column(TransactionType::cases(), 'value'));
            $table->enum('balance_type', array_column(BalanceType::cases(), 'value'));
            $table->bigInteger('amount');
            $table->bigInteger('balance_after');
            $table->string('description');
            $table->foreignId('deposit_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('withdrawal_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['wallet_id', 'id']);
            $table->unique(['type', 'balance_type', 'deposit_id']);
            $table->unique(['type', 'balance_type', 'purchase_id']);
            $table->unique(['type', 'balance_type', 'withdrawal_id']);
        });

        DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT wallet_transactions_amount_positive CHECK (amount > 0)');
        DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT wallet_transactions_balance_after_non_negative CHECK (balance_after >= 0)');
        DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT wallet_transactions_single_source CHECK (num_nonnulls(deposit_id, purchase_id, withdrawal_id) <= 1)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION wallet_transactions_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'wallet_transactions is append-only: % is not allowed', TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER wallet_transactions_append_only
                BEFORE UPDATE OR DELETE ON wallet_transactions
                FOR EACH ROW EXECUTE FUNCTION wallet_transactions_append_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        DB::unprepared('DROP FUNCTION IF EXISTS wallet_transactions_append_only()');
    }
};
