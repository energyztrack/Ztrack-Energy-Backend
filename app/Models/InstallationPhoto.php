<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InstallationPhoto extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'project_stage_id',
        'stage',
        'photo_path',
        'file_size_kb',
        'latitude',
        'longitude',
        'server_timestamp',
        'device_timestamp',
        'uploaded_by',
        'notes',
    ];

    protected $casts = [
        'file_size_kb' => 'integer',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'server_timestamp' => 'datetime',
        'device_timestamp' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function projectStage()
    {
        return $this->belongsTo(ProjectStage::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
