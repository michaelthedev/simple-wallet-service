<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransactionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    use HasUlids;

    protected $guarded = ['id', 'reference'];

    protected $attributes = [
        'status' => 'pending',
    ];

    public function uniqueIds(): array
    {
        return ['reference'];
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'bonus_amount' => 'integer',
            'cash_amount' => 'integer',
            'status' => TransactionStatus::class,
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
