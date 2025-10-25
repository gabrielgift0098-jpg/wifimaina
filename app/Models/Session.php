<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Session extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'account_id',
        'session_id',
        'nas_ip',
        'nas_identifier',
        'calling_station_id',
        'framed_ip_address',
        'ap_id',
        'ap_mac',
        'start_time',
        'stop_time',
        'duration_seconds',
        'bytes_in',
        'bytes_out',
        'total_bytes',
        'cost',
        'status',
        'termination_reason',
        'radius_attributes',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'stop_time' => 'datetime',
        'cost' => 'decimal:4',
        'radius_attributes' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function apDevice()
    {
        return $this->belongsTo(ApDevice::class, 'ap_id', 'id');
    }

    public function isActive()
    {
        return $this->status === 'active';
    }

    public function getDurationFormatted()
    {
        $hours = floor($this->duration_seconds / 3600);
        $minutes = floor(($this->duration_seconds % 3600) / 60);
        $seconds = $this->duration_seconds % 60;

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }

    public function getDataUsageFormatted()
    {
        $bytes = $this->total_bytes;
        
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }
        
        return $bytes . ' B';
    }

    public function calculateCost($ratePerMinute)
    {
        $minutes = ceil($this->duration_seconds / 60);
        return $minutes * $ratePerMinute;
    }

    public function terminate($reason = null)
    {
        $this->status = 'terminated';
        $this->stop_time = now();
        $this->termination_reason = $reason;
        $this->duration_seconds = $this->start_time->diffInSeconds($this->stop_time);
        
        return $this->save();
    }
}
