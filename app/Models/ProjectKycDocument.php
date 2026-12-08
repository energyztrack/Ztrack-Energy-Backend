<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectKycDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'project_id',
        'uploaded_by_user_id',
        'aadhaar_front_r2_url',
        'aadhaar_back_r2_url',
        'pan_front_r2_url',
        'cancelled_cheque_image_r2_url',
        'electricity_bill_pdf_r2_url',
        'vendor_customer_agreement_pdf_r2_url',
        'installation_site_image_r2_url',
        'consumer_signature_image_r2_url',
        'state_subsidy_security_cheque_r2_url',
        'central_subsidy_security_cheque_r2_url',
        'security_cheque_number',
        'aadhaar_number',
        'pan_number',
        'documentator_compiled_pdf_r2_url',
        'notary_document_pdf_r2_url',
        'latitude',
        'longitude',
        'location_map_url',
        'stamped_at',
        'artifact_locations_json',
        'verification_status',
        'verified_by',
        'verified_at',
        'rejection_reason',
    ];

    protected $casts = [
        'aadhaar_number' => 'encrypted',
        'pan_number' => 'encrypted',
        'security_cheque_number' => 'encrypted',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'stamped_at' => 'datetime',
        'artifact_locations_json' => 'array',
        'verified_at' => 'datetime',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
