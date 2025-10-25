<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'actor_id',
        'action',
        'object_type',
        'object_id',
        'before_data',
        'after_data',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'before_data' => 'array',
        'after_data' => 'array',
    ];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function object()
    {
        if (!$this->object_type || !$this->object_id) {
            return null;
        }

        $modelClass = 'App\\Models\\' . $this->object_type;
        
        if (class_exists($modelClass)) {
            return $modelClass::find($this->object_id);
        }

        return null;
    }

    public static function log($actorId, $action, $object = null, $beforeData = null, $afterData = null, $ipAddress = null, $userAgent = null)
    {
        return self::create([
            'actor_id' => $actorId,
            'action' => $action,
            'object_type' => $object ? class_basename($object) : null,
            'object_id' => $object ? $object->id : null,
            'before_data' => $beforeData,
            'after_data' => $afterData,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);
    }
}
