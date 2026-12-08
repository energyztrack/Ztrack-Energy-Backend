<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'role',
        'sub_role',
        'action',
        'target_table',
        'target_id',
        'project_id',
        'changes_json',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'target_id' => 'integer',
        'project_id' => 'integer',
        'changes_json' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Audit logs are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new \LogicException('Audit logs are immutable and cannot be deleted.');
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
