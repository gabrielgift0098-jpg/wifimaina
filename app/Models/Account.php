<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'balance',
        'credit_limit',
        'currency',
        'billing_mode',
        'auto_recharge',
        'auto_recharge_threshold',
        'auto_recharge_amount',
        'last_billing_date',
        'billing_settings',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'credit_limit' => 'decimal:2',
        'auto_recharge_threshold' => 'decimal:2',
        'auto_recharge_amount' => 'decimal:2',
        'last_billing_date' => 'datetime',
        'billing_settings' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function sessions()
    {
        return $this->hasMany(Session::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function canAfford($amount)
    {
        return $this->balance >= $amount;
    }

    public function deduct($amount)
    {
        if (!$this->canAfford($amount)) {
            return false;
        }

        $this->balance -= $amount;
        return $this->save();
    }

    public function add($amount)
    {
        $this->balance += $amount;
        return $this->save();
    }

    public function getAvailableCredit()
    {
        return $this->balance + $this->credit_limit;
    }
}
