<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReconciliationRecord extends Model
{
    protected $fillable = [
        'batch_id', 'external_reference', 'external_amount', 'external_currency',
        'external_date', 'external_data', 'status', 'transaction_id',
        'amount_difference', 'notes',
    ];

    protected $casts = [
        'external_amount' => 'decimal:2',
        'external_data' => 'array',
        'amount_difference' => 'decimal:2',
        'external_date' => 'date',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}