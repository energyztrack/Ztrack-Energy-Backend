<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use HasFactory, SoftDeletes;

    public const CAPACITY_PAYMENT_GATE_KW = 3.00;
    public const PAYMENT_POST_CONNECTION = 'post_connection';
    public const PAYMENT_PRE_PAYMENT = 'pre_payment';

    public const SOURCES = ['website_form', 'tele_sales_call', 'excel_import'];

    public const CONNECTION_TYPES = [
        'residential',
        'commercial',
        'rwa_society',
    ];

    public const STAGES = [
        'lead',
        'follow_up',
        'tele_follow_up',
        'reverted_follow_up',
        'visit_assigned',
        'manager_review',
        'installers_onsite',
        'documentation',
        'subsidy_processing',
        'subsidy_collection',
        'closed',
        'lost',
    ];

    public const FOLLOW_UP_STAGES = [
        'follow_up',
        'tele_follow_up',
        'reverted_follow_up',
    ];

    public const ASSIGNABLE_STAGES = [
        'lead',
        'follow_up',
        'tele_follow_up',
        'reverted_follow_up',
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

    protected $fillable = [
        'reference_no',
        'source',
        'consumer_name',
        'phone',
        'ca_number',
        'email',
        'address',
        'city',
        'state',
        'pincode',
        'whatsapp_location_link',
        'latitude',
        'longitude',
        'capacity_kw',
        'panel_capacity_wp',
        'connection_type',
        'system_type',
        'property_type',
        'payment_mode',
        'current_stage',
        'active_team',
        'tele_sales_id',
        'claimed_at',
        'sales_executive_id',
        'scheduled_visit_date',
        'scheduled_visit_time',
        'visit_slot',
        'next_follow_up_at',
        'follow_up_remarks',
        'remark',
        'custom_fields_json',
    ];

    protected $casts = [
        'capacity_kw' => 'decimal:2',
        'panel_capacity_wp' => 'integer',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'claimed_at' => 'datetime',
        'scheduled_visit_date' => 'date',
        'next_follow_up_at' => 'datetime',
        'custom_fields_json' => 'array',
    ];

    protected $appends = ['custom_id', 'can_assign_visit'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Lead $lead) {
            if (empty($lead->reference_no)) {
                $lead->reference_no = static::generateUniqueReferenceNo();
            }
        });

        static::saving(function (Lead $lead) {
            if ($lead->capacity_kw !== null) {
                $lead->payment_mode = static::determinePaymentMode((float) $lead->capacity_kw);
            }
        });
    }

    /**
     * Generate the next unique numeric ZTL reference_no safely, ignoring dashed/custom prefixes.
     */
    public static function generateUniqueReferenceNo(int $offset = 0): string
    {
        $prefix = 'ZTL';
        $lastNumeric = static::withTrashed()
            ->where('reference_no', 'like', $prefix . '%')
            ->where('reference_no', 'not like', $prefix . '-%')
            ->orderByRaw('LENGTH(reference_no) DESC, reference_no DESC')
            ->value('reference_no');

        $baseNum = ($lastNumeric && preg_match('/^ZTL(\d+)$/', (string) $lastNumeric, $matches))
            ? (int) $matches[1]
            : 0;

        $nextNumber = $baseNum + 1 + max(0, $offset);
        $candidate = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
        while (static::withTrashed()->where('reference_no', $candidate)->exists()) {
            $nextNumber++;
            $candidate = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    public static function determinePaymentMode(float $capacityKw): string
    {
        return $capacityKw <= self::CAPACITY_PAYMENT_GATE_KW
            ? self::PAYMENT_POST_CONNECTION
            : self::PAYMENT_PRE_PAYMENT;
    }

    public function getCustomIdAttribute(): string
    {
        return (string) $this->reference_no;
    }

    public function canAssignVisit(): bool
    {
        return in_array($this->current_stage, self::ASSIGNABLE_STAGES, true);
    }

    public function getCanAssignVisitAttribute(): bool
    {
        return $this->canAssignVisit();
    }

    public function hasValidSiteSelfie(): bool
    {
        if (array_key_exists('has_valid_site_selfie', $this->attributes)) {
            return (bool) $this->attributes['has_valid_site_selfie'];
        }

        if ($this->relationLoaded('siteVisits')) {
            return $this->siteVisits->contains(fn ($visit) => !empty($visit->executive_selfie_r2_url));
        }

        if ($this->relationLoaded('latestSiteVisit') && !empty($this->latestSiteVisit?->executive_selfie_r2_url)) {
            return true;
        }

        return $this->siteVisits()
            ->whereNotNull('executive_selfie_r2_url')
            ->exists();
    }

    public function teleSales()
    {
        return $this->belongsTo(User::class, 'tele_sales_id');
    }

    public function salesExecutive()
    {
        return $this->belongsTo(User::class, 'sales_executive_id');
    }

    public function followUps()
    {
        return $this->hasMany(LeadFollowUp::class)->latest();
    }

    public function latestFollowUp()
    {
        return $this->hasOne(LeadFollowUp::class)->latestOfMany();
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class)->latest();
    }

    public function siteVisits()
    {
        return $this->hasMany(SiteVisit::class)->latest('visited_at');
    }

    public function latestSiteVisit()
    {
        return $this->hasOne(SiteVisit::class)->latestOfMany('visited_at');
    }

    public function siteAssessmentForm()
    {
        return $this->hasOne(SiteAssessmentForm::class);
    }

    public function kycDocument()
    {
        return $this->hasOne(ProjectKycDocument::class);
    }

    public function discrepancies()
    {
        return $this->hasMany(ConsumerDetailDiscrepancy::class)->latest();
    }

    public function project()
    {
        return $this->hasOne(Project::class);
    }

    public static function hasActiveTeleSalesSupervisor(): bool
    {
        return User::active()
            ->bySubRole('tele_sales')
            ->where('is_supervisor', true)
            ->exists();
    }

    public function scopeForTeleSales($query, User|int $userOrId)
    {
        $user = $userOrId instanceof User ? $userOrId : User::find($userOrId);
        $userId = $user?->id ?? (is_int($userOrId) ? $userOrId : 0);

        if ($user?->isAdmin()) {
            return $query;
        }

        if ($user && $user->isSupervisor() && $user->sub_role === 'tele_sales') {
            return $query->where(function ($q) use ($userId) {
                $q->where('tele_sales_id', $userId)
                    ->orWhereNull('tele_sales_id')
                    ->orWhere('active_team', 'tele_sales')
                    ->orWhereIn('current_stage', [
                        'lead',
                        'new',
                        'follow_up',
                        'tele_follow_up',
                        'reverted_follow_up',
                        'visit_assigned',
                    ]);
            });
        }

        return $query->where('tele_sales_id', $userId);
    }

    public function scopeForSalesExecutive($query, int $userId)
    {
        return $query->where('sales_executive_id', $userId);
    }

    public function scopeByPincode($query, string $pincode)
    {
        return $query->where('pincode', $pincode);
    }

    public function scopeByStage($query, string $stage)
    {
        return $query->where('current_stage', $stage);
    }

    public function scopeCurrent($query)
    {
        return $query->whereIn('current_stage', ['lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned']);
    }

    public function scopeConverted($query)
    {
        return $query->whereIn('current_stage', [
            'manager_review',
            'installers_onsite',
            'documentation',
            'subsidy_processing',
            'subsidy_collection',
            'closed',
        ]);
    }

    public function scopePast($query)
    {
        return $query->whereIn('current_stage', ['closed', 'lost']);
    }
}
