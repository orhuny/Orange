<?php

declare(strict_types=1);

namespace App\Domain\Operator\Models;

use App\Domain\Game\Models\Bet;
use App\Domain\Launch\Models\PlaySession;
use App\Domain\Wallet\Models\WalletTransaction;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'operator_id',
        'external_player_id',
        'username',
        'currency',
        'country',
        'status',
        'risk_score',
    ];

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
        ];
    }

    /** @return BelongsTo<Operator, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    /** @return HasMany<Bet, $this> */
    public function bets(): HasMany
    {
        return $this->hasMany(Bet::class);
    }

    /** @return HasMany<WalletTransaction, $this> */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    /** @return HasMany<PlaySession, $this> */
    public function playSessions(): HasMany
    {
        return $this->hasMany(PlaySession::class);
    }
}
