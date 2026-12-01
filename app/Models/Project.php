<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    public const STAGES = [
        'lead',
        'follow_up',
        'visit_assigned',
        'installers_onsite',
        'documentation',
        'subsidy_processing',
        'subsidy_collection',
        'closed',
    ];

    public const TEAMS = [
        'tele_sales',
        'sales_executive',
        'installer',
        'documentator',
        'subsidy_team',
        'collection_team',
        'none',
    ];

    public const STATUSES = [
        'upcoming',
        'undergoing',
        'completed',
    ];

    protected $fillable = [
        'project_code',
        'lead_id',
        'approved_quote_id',
        'tele_sales_id',
        'sales_executive_id',
        'installer_id',
        'documentator_id',
        'subsidy_team_id',
        'collection_team_id',
        'current_stage',
        'active_team',
        'status',
        'total_value',
        'estimated_completion',
        'installation_started_at',
        'installation_completed_at',
        'documentation_completed_at',
        'subsidy_collected_at',
        'closed_at',
        'custom_fields_json',
    ];

    protected $casts = [
        'total_value' => 'decimal:2',
        'estimated_completion' => 'date',
        'installation_started_at' => 'datetime',
        'installation_completed_at' => 'datetime',
        'documentation_completed_at' => 'datetime',
        'subsidy_collected_at' => 'datetime',
        'closed_at' => 'datetime',
        'custom_fields_json' => 'array',
    ];

    protected $appends = ['custom_id'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Project $project) {
            if (empty($project->project_code)) {
                $prefix = 'SRP';
                $lastProject = static::withTrashed()
                    ->where('project_code', 'like', $prefix . '%')
                    ->orderBy('id', 'desc')
                    ->first();

                $nextNumber = ($lastProject && $lastProject->project_code)
                    ? ((int) substr($lastProject->project_code, 3)) + 1
                    : 1;

                $project->project_code = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            }
        });
    }

    public function getCustomIdAttribute(): string
    {
        return (string) $this->project_code;
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function approvedQuote()
    {
        return $this->belongsTo(Quotation::class, 'approved_quote_id');
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class)->latest();
    }

    public function teleSales()
    {
        return $this->belongsTo(User::class, 'tele_sales_id');
    }

    public function salesExecutive()
    {
        return $this->belongsTo(User::class, 'sales_executive_id');
    }

    public function installer()
    {
        return $this->belongsTo(User::class, 'installer_id');
    }

    public function documentator()
    {
        return $this->belongsTo(User::class, 'documentator_id');
    }

    public function subsidyTeam()
    {
        return $this->belongsTo(User::class, 'subsidy_team_id');
    }

    public function collectionTeam()
    {
        return $this->belongsTo(User::class, 'collection_team_id');
    }

    public function siteAssessmentForm()
    {
        return $this->hasOne(SiteAssessmentForm::class);
    }

    public function kycDocuments()
    {
        return $this->hasOne(ProjectKycDocument::class);
    }

    public function discrepancies()
    {
        return $this->hasMany(ConsumerDetailDiscrepancy::class)->latest();
    }

    public function equipmentSerials()
    {
        return $this->hasMany(ProjectEquipmentSerial::class)->latest('scanned_at');
    }

    public function installerProofs()
    {
        return $this->hasMany(ProjectInstallerProof::class);
    }

    public function subsidyAndCollection()
    {
        return $this->hasOne(ProjectSubsidyAndCollection::class);
    }

    public function updates()
    {
        return $this->hasMany(ProjectUpdate::class)->latest();
    }

    public function uploadedProofCodes(): array
    {
        return $this->installerProofs()->pluck('proof_code')->unique()->values()->all();
    }

    public function missingProofCodes(): array
    {
        return array_values(array_diff(ProjectInstallerProof::PROOF_CODES, $this->uploadedProofCodes()));
    }

    public function allMandatoryProofsUploaded(): bool
    {
        return count($this->missingProofCodes()) === 0;
    }

    public function proofProgressPercent(): int
    {
        $total = count(ProjectInstallerProof::PROOF_CODES);
        $uploaded = count($this->uploadedProofCodes());

        return $total > 0 ? (int) round(($uploaded / $total) * 100) : 0;
    }

    public function scopeUpcoming($query)
    {
        return $query->where('status', 'upcoming');
    }

    public function scopeUndergoing($query)
    {
        return $query->where('status', 'undergoing');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }
}
