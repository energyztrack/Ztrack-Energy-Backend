<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KycDocument extends Model
{
    use HasFactory;

    public const REQUIRED_TYPES = [
        'electricity_bill',
        'cancelled_cheque_1',
        'cancelled_cheque_2',
        'aadhaar_card',
        'pan_card',
        'consumer_signature',
    ];

    protected $fillable = [
        'project_id',
        'doc_type',
        'document_number',
        'file_path',
        'mime_type',
        'file_size_kb',
        'uploaded_by',
        'verification_status',
        'rejection_reason',
        'verified_at',
        'verified_by',
    ];

    protected $casts = [
        'file_size_kb' => 'integer',
        'verified_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
