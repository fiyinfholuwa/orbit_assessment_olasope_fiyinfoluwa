<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Wallet extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id', 'balance', 'currency', 'version',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'version' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function credit(float $amount, string $reference, ?string $description = null): Transaction
    {
        return DB::transaction(function () use ($amount, $reference, $description) {
            $currentBalance = $this->balance;
            $newBalance = $currentBalance + $amount;

            $updated = DB::table('wallets')
                ->where('id', $this->id)
                ->where('version', $this->version)
                ->update([
                    'balance' => $newBalance,
                    'version' => $this->version + 1,
                    'updated_at' => now(),
                ]);

            if (!$updated) {
                throw new \RuntimeException('Wallet update conflict. Please retry.');
            }

            $transaction = Transaction::create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'user_id' => $this->user_id,
                'wallet_id' => $this->id,
                'reference' => $reference,
                'type' => 'credit',
                'status' => 'completed',
                'amount' => $amount,
                'balance_before' => $currentBalance,
                'balance_after' => $newBalance,
                'description' => $description,
                'idempotency_key' => $reference . '_' . time(),
                'processed_at' => now(),
            ]);

            $this->refresh();

            return $transaction;
        });
    }

    public function debit(float $amount, string $reference, ?string $description = null): Transaction
    {
        if ($this->balance < $amount) {
            throw new \DomainException('Insufficient funds');
        }

        return DB::transaction(function () use ($amount, $reference, $description) {
            $currentBalance = $this->balance;
            $newBalance = $currentBalance - $amount;

            $updated = DB::table('wallets')
                ->where('id', $this->id)
                ->where('version', $this->version)
                ->update([
                    'balance' => $newBalance,
                    'version' => $this->version + 1,
                    'updated_at' => now(),
                ]);

            if (!$updated) {
                throw new \RuntimeException('Wallet update conflict. Please retry.');
            }

            $transaction = Transaction::create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'user_id' => $this->user_id,
                'wallet_id' => $this->id,
                'reference' => $reference,
                'type' => 'debit',
                'status' => 'completed',
                'amount' => $amount,
                'balance_before' => $currentBalance,
                'balance_after' => $newBalance,
                'description' => $description,
                'idempotency_key' => $reference . '_' . time(),
                'processed_at' => now(),
            ]);

            $this->refresh();

            return $transaction;
        });
    }
}