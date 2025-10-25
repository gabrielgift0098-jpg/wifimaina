<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RadAccounting extends Model
{
    use HasFactory;

    protected $table = 'rad_accounting';

    protected $fillable = [
        'raw_packet',
        'parsed_fields',
        'acct_session_id',
        'username',
        'nas_ip',
        'acct_status_type',
        'packet_time',
    ];

    protected $casts = [
        'parsed_fields' => 'array',
        'packet_time' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(Session::class, 'acct_session_id', 'session_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'username', 'email');
    }
}
