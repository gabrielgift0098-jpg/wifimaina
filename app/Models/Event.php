<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'event_type',
        'metadata',
        'ip_address',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function log($eventType, $userId = null, $metadata = null, $ipAddress = null)
    {
        return self::create([
            'user_id' => $userId,
            'event_type' => $eventType,
            'metadata' => $metadata,
            'ip_address' => $ipAddress,
        ]);
    }
}
