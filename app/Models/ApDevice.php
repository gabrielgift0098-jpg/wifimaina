<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ApDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'mac',
        'ip',
        'name',
        'location',
        'vendor',
        'model',
        'status',
        'last_seen',
        'configuration',
    ];

    protected $casts = [
        'last_seen' => 'datetime',
        'configuration' => 'array',
    ];

    public function sessions()
    {
        return $this->hasMany(Session::class, 'ap_id');
    }

    public function activeSessions()
    {
        return $this->sessions()->where('status', 'active');
    }

    public function isOnline()
    {
        return $this->status === 'online';
    }

    public function updateLastSeen()
    {
        $this->last_seen = now();
        $this->status = 'online';
        return $this->save();
    }

    public function markOffline()
    {
        $this->status = 'offline';
        return $this->save();
    }
}
