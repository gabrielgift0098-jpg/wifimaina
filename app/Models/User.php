<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'status',
        'avatar',
        'preferences',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'preferences' => 'array',
    ];

    public function account()
    {
        return $this->hasOne(Account::class);
    }

    public function sessions()
    {
        return $this->hasMany(Session::class);
    }

    public function activeSessions()
    {
        return $this->sessions()->where('status', 'active');
    }

    public function transactions()
    {
        return $this->hasManyThrough(Transaction::class, Account::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function events()
    {
        return $this->hasMany(Event::class);
    }

    public function vouchers()
    {
        return $this->hasMany(Voucher::class, 'used_by');
    }

    public function issuedVouchers()
    {
        return $this->hasMany(Voucher::class, 'issued_by');
    }

    public function isActive()
    {
        return $this->status === 'active';
    }

    public function canStartSession()
    {
        return $this->isActive() && 
               $this->account && 
               $this->account->balance > 0;
    }
}
