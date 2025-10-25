<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'minutes_included',
        'per_minute_rate',
        'speed_limit_kbps',
        'duration_days',
        'price',
        'currency',
        'is_active',
        'is_popular',
        'sort_order',
        'features',
        'restrictions',
    ];

    protected $casts = [
        'per_minute_rate' => 'decimal:4',
        'price' => 'decimal:2',
        'is_active' => 'boolean',
        'is_popular' => 'boolean',
        'features' => 'array',
        'restrictions' => 'array',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePopular($query)
    {
        return $query->where('is_popular', true);
    }

    public function getFormattedPriceAttribute()
    {
        return number_format($this->price, 2) . ' ' . $this->currency;
    }

    public function getFormattedSpeedAttribute()
    {
        if (!$this->speed_limit_kbps) {
            return 'Unlimited';
        }
        
        if ($this->speed_limit_kbps >= 1000) {
            return round($this->speed_limit_kbps / 1000, 1) . ' Mbps';
        }
        
        return $this->speed_limit_kbps . ' Kbps';
    }

    public function calculateCost($minutes)
    {
        if ($minutes <= $this->minutes_included) {
            return 0;
        }
        
        $extraMinutes = $minutes - $this->minutes_included;
        return $extraMinutes * $this->per_minute_rate;
    }
}
