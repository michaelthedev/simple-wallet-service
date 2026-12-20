<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TransactionType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReconcileWallets extends Command
{
    protected $signature = 'wallet:reconcile';

    protected $description = 'Report wallets whose stored balances differ from the sum of their transaction history';

    public function handle(): int
    {
        $credits = collect(TransactionType::cases())->filter->isCredit()->map->value->all();
        $signed = 'CASE WHEN t.type IN ('.implode(',', array_fill(0, count($credits), '?')).') THEN t.amount ELSE -t.amount END';

        $mismatches = DB::table('wallets as w')
            ->leftJoin('wallet_transactions as t', 't.wallet_id', '=', 'w.id')
            ->groupBy('w.id', 'w.cash_balance', 'w.bonus_balance')
            ->select('w.id', 'w.cash_balance', 'w.bonus_balance')
            ->selectRaw("COALESCE(SUM(CASE WHEN t.balance_type = 'cash' THEN {$signed} END), 0) AS history_cash", $credits)
            ->selectRaw("COALESCE(SUM(CASE WHEN t.balance_type = 'bonus' THEN {$signed} END), 0) AS history_bonus", $credits)
            ->get()
            ->filter(fn ($row) => $row->cash_balance != $row->history_cash || $row->bonus_balance != $row->history_bonus);

        if ($mismatches->isEmpty()) {
            $this->info('All wallet balances match their transaction history.');

            return self::SUCCESS;
        }

        $this->error("{$mismatches->count()} wallet(s) do not match their transaction history:");
        $this->table(
            ['Wallet', 'Cash', 'History cash', 'Bonus', 'History bonus'],
            $mismatches->map(fn ($row) => [$row->id, $row->cash_balance, $row->history_cash, $row->bonus_balance, $row->history_bonus]),
        );

        return self::FAILURE;
    }
}
