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

    public const STATUSES = [
        'new',
        'contacted',
        'visit_assigned',
        'visit_completed',
        'quotation_sent',
        'follow_up',
        'reverted',
        'converted',
        'lost',
    ];

    protected $fillable = [
        'custom_id',
        'consumer_name',
        'consumer_phone',
        'consumer_email',
        'consumer_address',
        'city',
        'state',
        'pincode',
        'whatsapp_location_url',
        'latitude',
        'longitude',
        'capacity_kw',
        'system_type',
        'property_type',
        'payment_mode',
        'source',
        'assigned_tele_sales_id',
        'assigned_sales_exec_id',
        'visit_scheduled_date',
        'visit_slot',
        'status',
        'site_selfie_path',
        'site_selfie_latitude',
        'site_selfie_longitude',
        'site_selfie_captured_at',
        'remarks',
        'contacted_at',
        'visit_assigned_at',
        'visit_completed_at',
        'converted_at',
    ];

    protected $casts = [
        'capacity_kw' => 'decimal:2',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'site_selfie_latitude' => 'decimal:7',
        'site_selfie_longitude' => 'decimal:7',
        'visit_scheduled_date' => 'date',
        'site_selfie_captured_at' => 'datetime',
        'contacted_at' => 'datetime',
        'visit_assigned_at' => 'datetime',
        'visit_completed_at' => 'datetime',
        'converted_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Lead $lead) {
            if (empty($lead->custom_id)) {
                $prefix = 'ZTL';
                $lastLead = static::withTrashed()
                    ->where('custom_id', 'like', $prefix . '%')
                    ->orderBy('id', 'desc')
                    ->first();
                $nextNumber = ($lastLead && $lastLead->custom_id)
                    ? ((int) substr($lastLead->custom_id, 3)) + 1
                    : 1;
                $lead->custom_id = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            }
        });

        static::saving(function (Lead $lead) {
            if ($lead->capacity_kw !== null) {
                $lead->payment_mode = static::determinePaymentMode((float) $lead->capacity_kw);
            }
        });
    }

    /**
     * Capacity payment gate: <= 3.00 kW is post_connection; > 3.00 kW is pre_payment.
     */
    public static function determinePaymentMode(float $capacityKw): string
    {
        return $capacityKw <= self::CAPACITY_PAYMENT_GATE_KW
            ? self::PAYMENT_POST_CONNECTION
            : self::PAYMENT_PRE_PAYMENT;
    }

    public function hasValidSiteSelfie(): bool
    {
        return !empty($this->site_selfie_path)
            && $this->site_selfie_latitude !== null
            && $this->site_selfie_longitude !== null;
    }

    public function teleSales()
    {
        return $this->belongsTo(User::class, 'assigned_tele_sales_id');
    }

    public function salesExecutive()
    {
        return $this->belongsTo(User::class, 'assigned_sales_exec_id');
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

    public function siteAssessments()
    {
        return $this->hasMany(SiteAssessment::class)->latest();
    }

    public function latestSiteAssessment()
    {
        return $this->hasOne(SiteAssessment::class)->latestOfMany();
    }

    public function project()
    {
        return $this->hasOne(Project::class);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByPincode($query, string $pincode)
    {
        return $query->where('pincode', $pincode);
    }

    public function scopeForTeleSales($query, int $userId)
    {
        return $query->where(function ($q) use ($userId) {
            $q->where('assigned_tele_sales_id', $userId)
                ->orWhereNull('assigned_tele_sales_id');
        });
    }

    public function scopeForSalesExecutive($query, int $userId)
    {
        return $query->where('assigned_sales_exec_id', $userId);
    }

    public function scopeConverted($query)
    {
        return $query->where('status', 'converted');
    }

    public function scopeCurrent($query)
    {
        return $query->whereIn('status', [
            'new',
            'contacted',
            'visit_assigned',
            'visit_completed',
            'quotation_sent',
            'follow_up',
            'reverted',
        ]);
    }

    public function scopePast($query)
    {
        return $query->whereIn('status', ['converted', 'lost']);
    }
}
