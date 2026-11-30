<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    public const UPCOMING_STATUSES = [
        'upcoming',
        'site_survey_done',
        'awaiting_payment',
        'installation_assigned',
    ];

    public const UNDERGOING_STATUSES = [
        'installation_in_progress',
        'installation_completed',
        'documentation_pending',
        'documentation_completed',
        'subsidy_in_progress',
        'on_hold',
    ];

    public const COMPLETED_STATUSES = ['completed'];

    protected $fillable = [
        'custom_id',
        'lead_id',
        'quotation_id',
        'name',
        'description',
        'consumer_name',
        'consumer_phone',
        'consumer_email',
        'consumer_address',
        'pincode',
        'state',
        'whatsapp_location_url',
        'latitude',
        'longitude',
        'capacity_kw',
        'system_type',
        'property_type',
        'payment_mode',
        'utility_provider',
        'total_value',
        'advance_payment',
        'main_payment',
        'final_payment',
        'assigned_sales_exec_id',
        'assigned_installer_id',
        'assigned_documentator_id',
        'assigned_subsidy_user_id',
        'assigned_to',
        'status',
        'progress',
        'estimated_completion',
        'site_assessment_snapshot',
        'kyc_paths',
        'barcode_data',
        'building_photo_path',
        'roof_photo_path',
        'consumer_signature_path',
        'installer_voice_note_path',
        'security_cheque_number',
        'security_cheque_photo_path',
        'central_subsidy_status',
        'state_subsidy_status',
        'installation_started_at',
        'installation_completed_at',
        'documentation_completed_at',
        'subsidy_closed_at',
    ];

    protected $casts = [
        'capacity_kw' => 'decimal:2',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'total_value' => 'decimal:2',
        'advance_payment' => 'decimal:2',
        'main_payment' => 'decimal:2',
        'final_payment' => 'decimal:2',
        'progress' => 'integer',
        'estimated_completion' => 'date',
        'site_assessment_snapshot' => 'array',
        'kyc_paths' => 'array',
        'barcode_data' => 'array',
        'installation_started_at' => 'datetime',
        'installation_completed_at' => 'datetime',
        'documentation_completed_at' => 'datetime',
        'subsidy_closed_at' => 'datetime',
    ];

    protected $appends = ['overall_progress', 'current_stage'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Project $project) {
            if (empty($project->custom_id)) {
                $prefix = 'SRP';
                $lastProject = static::withTrashed()
                    ->where('custom_id', 'like', $prefix . '%')
                    ->orderBy('id', 'desc')
                    ->first();

                $nextNumber = ($lastProject && $lastProject->custom_id)
                    ? ((int) substr($lastProject->custom_id, 3)) + 1
                    : 1;

                $project->custom_id = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            }
        });

        static::saving(function (Project $project) {
            if ($project->capacity_kw !== null) {
                $project->payment_mode = Lead::determinePaymentMode((float) $project->capacity_kw);
            }
        });
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class)->latest();
    }

    public function salesExecutive()
    {
        return $this->belongsTo(User::class, 'assigned_sales_exec_id');
    }

    public function installer()
    {
        return $this->belongsTo(User::class, 'assigned_installer_id');
    }

    public function documentator()
    {
        return $this->belongsTo(User::class, 'assigned_documentator_id');
    }

    public function subsidyUser()
    {
        return $this->belongsTo(User::class, 'assigned_subsidy_user_id');
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function stages()
    {
        return $this->hasMany(ProjectStage::class)->orderBy('order');
    }

    public function updates()
    {
        return $this->hasMany(ProjectUpdate::class)->latest();
    }

    public function siteAssessment()
    {
        return $this->hasOne(SiteAssessment::class)->latestOfMany();
    }

    public function kycDocuments()
    {
        return $this->hasMany(KycDocument::class);
    }

    public function installationPhotos()
    {
        return $this->hasMany(InstallationPhoto::class)->latest('server_timestamp');
    }

    public function workOrderChecklists()
    {
        return $this->hasMany(WorkOrderChecklist::class)->orderBy('item_number');
    }

    public function subsidyTrackings()
    {
        return $this->hasMany(SubsidyTracking::class);
    }

    public function centralSubsidy()
    {
        return $this->hasOne(SubsidyTracking::class)->where('portal_type', 'central');
    }

    public function stateSubsidy()
    {
        return $this->hasOne(SubsidyTracking::class)->where('portal_type', 'state');
    }

    public function documents()
    {
        return $this->hasMany(Document::class)->latest();
    }

    public function securityCheque()
    {
        return $this->hasOne(SecurityCheque::class);
    }

    public function inventoryItems()
    {
        return $this->hasMany(InventoryItem::class, 'assigned_project_id');
    }

    public function getOverallProgressAttribute(): int
    {
        $stages = $this->relationLoaded('stages') ? $this->stages : $this->stages()->get();
        $totalStages = $stages->count();
        if ($totalStages === 0) {
            return (int) ($this->progress ?? 0);
        }
        $completedStages = $stages->where('is_completed', true)->count();

        return (int) round(($completedStages / $totalStages) * 100);
    }

    public function getCurrentStageAttribute()
    {
        $stages = $this->relationLoaded('stages') ? $this->stages : $this->stages()->get();

        return $stages->where('is_completed', false)->first() ?? $stages->last();
    }

    public function updateProgress(): int
    {
        $completedStages = $this->stages()->where('is_completed', true)->count();
        $totalStages = $this->stages()->count();

        $this->progress = $totalStages > 0 ? (int) round(($completedStages / $totalStages) * 100) : 0;
        $this->save();

        return $this->progress;
    }

    public function allStagesCompleted(): bool
    {
        $total = $this->stages()->count();

        return $total > 0 && $this->stages()->where('is_completed', false)->count() === 0;
    }

    public function allBarcodesScanned(): bool
    {
        return $this->workOrderChecklists()
            ->where('requires_barcode', true)
            ->where(function ($q) {
                $q->whereNull('barcode_serial')->orWhere('is_verified', false);
            })
            ->count() === 0;
    }

    public function hasAllRequiredKyc(): bool
    {
        $required = KycDocument::REQUIRED_TYPES;
        $uploaded = $this->kycDocuments()->whereIn('doc_type', $required)->pluck('doc_type')->unique()->toArray();

        return count(array_diff($required, $uploaded)) === 0;
    }

    public function scopeUpcoming($query)
    {
        return $query->whereIn('status', self::UPCOMING_STATUSES);
    }

    public function scopeUndergoing($query)
    {
        return $query->whereIn('status', self::UNDERGOING_STATUSES);
    }

    public function scopeCompleted($query)
    {
        return $query->whereIn('status', self::COMPLETED_STATUSES);
    }
}
