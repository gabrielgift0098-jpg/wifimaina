<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Voucher extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'minutes',
        'value',
        'used',
        'used_by',
        'issued_by',
        'expires_at',
        'used_at',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'used' => 'boolean',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function isExpired()
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function isUsable()
    {
        return !$this->used && !$this->isExpired();
    }

    public function use($userId)
    {
        if (!$this->isUsable()) {
            return false;
        }

        $this->used = true;
        $this->used_by = $userId;
        $this->used_at = now();
        
        return $this->save();
    }

    public static function generateCode($length = 12)
    {
        do {
            $code = strtoupper(Str::random($length));
        } while (self::where('code', $code)->exists());

        return $code;
    }

    public static function createBulk($count, $minutes, $value, $issuedBy, $expiresAt = null)
    {
        $vouchers = [];
        
        for ($i = 0; $i < $count; $i++) {
            $vouchers[] = [
                'code' => self::generateCode(),
                'minutes' => $minutes,
                'value' => $value,
                'issued_by' => $issuedBy,
                'expires_at' => $expiresAt,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        return self::insert($vouchers);
    }
}
