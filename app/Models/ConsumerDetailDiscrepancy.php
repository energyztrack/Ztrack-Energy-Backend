<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConsumerDetailDiscrepancy extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'project_id',
        'reported_by_user_id',
        'telesales_data_json',
        'onsite_data_json',
        'mismatched_fields',
        'discrepancy_pdf_r2_url',
    ];

    protected $casts = [
        'telesales_data_json' => 'array',
        'onsite_data_json' => 'array',
        'mismatched_fields' => 'array',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function reportedBy()
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }
}
