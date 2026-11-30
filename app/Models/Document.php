<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'doc_type',
        'title',
        'file_path',
        'mime_type',
        'file_size_kb',
        'uploaded_by',
        'remarks',
    ];

    protected $casts = [
        'file_size_kb' => 'integer',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
