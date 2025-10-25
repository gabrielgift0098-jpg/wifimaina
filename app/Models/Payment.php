<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_id',
        'gateway',
        'status',
        'amount',
        'currency',
        'gateway_transaction_id',
        'response_payload',
        'failure_reason',
        'processed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'response_payload' => 'array',
        'processed_at' => 'datetime',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function isCompleted()
    {
        return $this->status === 'completed';
    }

    public function isPending()
    {
        return $this->status === 'pending';
    }

    public function isFailed()
    {
        return $this->status === 'failed';
    }

    public function markAsCompleted()
    {
        $this->status = 'completed';
        $this->processed_at = now();
        return $this->save();
    }

    public function markAsFailed($reason)
    {
        $this->status = 'failed';
        $this->failure_reason = $reason;
        return $this->save();
    }
}
