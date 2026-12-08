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
        'manager_review',
        'installers_onsite',
        'documentation',
        'subsidy_processing',
        'subsidy_collection',
        'closed',
    ];

    public const TEAMS = [
        'tele_sales',
        'sales_executive',
        'manager',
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
        'manager_id',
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
        'installer_checklist_verified_at',
        'installer_checklist_verified_by',
        'installer_checklist_items_json',
        'wiring_video_r2_url',
        'wiring_video_lat',
        'wiring_video_lng',
        'wiring_video_captured_at',
        'wiring_video_watermark_text',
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
        'installer_checklist_verified_at' => 'datetime',
        'installer_checklist_items_json' => 'array',
        'wiring_video_lat' => 'float',
        'wiring_video_lng' => 'float',
        'wiring_video_captured_at' => 'datetime',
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
                $project->project_code = static::generateUniqueProjectCode();
            }
        });
    }

    /**
     * Atomically generate the next sequential ZTR-{YEAR}-0001 project code using lockForUpdate().
     */
    public static function generateUniqueProjectCode(?int $year = null): string
    {
        $targetYear = $year ?? (int) now('Asia/Kolkata')->format('Y');
        $prefix = "ZTR-{$targetYear}-";

        $codes = static::withTrashed()
            ->where('project_code', 'like', $prefix . '%')
            ->lockForUpdate()
            ->pluck('project_code');

        $maxSeq = 0;
        foreach ($codes as $code) {
            $suffix = substr((string) $code, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $maxSeq = max($maxSeq, (int) $suffix);
            }
        }

        $next = $maxSeq + 1;
        $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        while (static::withTrashed()->where('project_code', $candidate)->exists()) {
            $next++;
            $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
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

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function installer()
    {
        return $this->belongsTo(User::class, 'installer_id');
    }

    public function installerChecklistVerifier()
    {
        return $this->belongsTo(User::class, 'installer_checklist_verified_by');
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
        if ($this->relationLoaded('installerProofs')) {
            return $this->installerProofs->pluck('proof_code')->unique()->values()->all();
        }

        return $this->installerProofs()->pluck('proof_code')->unique()->values()->all();
    }

    public function uploadedProofsCount(): int
    {
        return count(array_intersect(ProjectInstallerProof::PROOF_CODES, $this->uploadedProofCodes()));
    }

    public function totalRequiredProofsCount(): int
    {
        return count(ProjectInstallerProof::PROOF_CODES);
    }

    public function missingProofCodes(): array
    {
        return array_values(array_diff(ProjectInstallerProof::PROOF_CODES, $this->uploadedProofCodes()));
    }

    public function allMandatoryProofsUploaded(): bool
    {
        return count($this->missingProofCodes()) === 0;
    }

    public function hasWiringVideo(): bool
    {
        return !empty($this->wiring_video_r2_url);
    }

    public function proofProgressPercent(): int
    {
        $total = $this->totalRequiredProofsCount();
        $uploaded = $this->uploadedProofsCount();

        return $total > 0 ? (int) round(($uploaded / $total) * 100) : 0;
    }

    public function installerChecklistSummary(): array
    {
        $items = is_array($this->installer_checklist_items_json) ? $this->installer_checklist_items_json : [];
        $verified = $this->installer_checklist_verified_at !== null;
        $checkedCount = 0;

        if ($verified) {
            $checkedCount = count(array_filter($items, function ($item) {
                if (is_array($item)) {
                    return ($item['checked'] ?? true) === true;
                }
                return (bool) $item;
            }));
            if ($checkedCount === 0) {
                $checkedCount = count(ProjectInstallerProof::FINAL_CHECKLIST_ITEMS);
            }
        }

        $verifierName = null;
        if ($this->relationLoaded('installerChecklistVerifier') && $this->installerChecklistVerifier) {
            $verifierName = $this->installerChecklistVerifier->name;
        } elseif ($this->relationLoaded('installer') && $this->installer && (int) $this->installer->id === (int) $this->installer_checklist_verified_by) {
            $verifierName = $this->installer->name;
        }

        return [
            'verified' => $verified,
            'verified_at' => optional($this->installer_checklist_verified_at)->toIso8601String(),
            'verified_by_id' => $this->installer_checklist_verified_by,
            'verified_by_name' => $verifierName,
            'checked_count' => $checkedCount,
            'total_count' => count(ProjectInstallerProof::FINAL_CHECKLIST_ITEMS),
            'items' => !empty($items) ? array_values($items) : ($verified ? ProjectInstallerProof::FINAL_CHECKLIST_ITEMS : []),
        ];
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

    /**
     * Apply shared queue search, pincode, and created_at date range filters across field/ops project lists.
     */
    public function scopeFilterByQueueParams($query, \Illuminate\Http\Request $request)
    {
        if ($request->filled('pincode')) {
            $pincode = trim((string) $request->input('pincode'));
            $query->whereHas('lead', fn ($lq) => $lq->where('pincode', $pincode));
        }

        if ($request->filled('date_from')) {
            try {
                $from = \Carbon\Carbon::parse((string) $request->input('date_from'))->toDateString();
                $query->whereDate('created_at', '>=', $from);
            } catch (\Throwable) {
            }
        }

        if ($request->filled('date_to')) {
            try {
                $to = \Carbon\Carbon::parse((string) $request->input('date_to'))->toDateString();
                $query->whereDate('created_at', '<=', $to);
            } catch (\Throwable) {
            }
        }

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('project_code', 'like', $term)
                    ->orWhereHas('lead', function ($lq) use ($term) {
                        $lq->where('consumer_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('ca_number', 'like', $term)
                            ->orWhere('reference_no', 'like', $term)
                            ->orWhere('pincode', 'like', $term);
                    })
                    ->orWhereHas('siteAssessmentForm', fn ($aq) => $aq->where('ca_number', 'like', $term));
            });
        }

        return $query;
    }
}
