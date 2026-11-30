<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    use HasFactory;

    protected $fillable = [
        'quotation_number',
        'user_id',
        'lead_id',
        'project_id',
        'quotation_type',
        'customer_name',
        'customer_mobile',
        'state',
        'quote_for',
        'system_type',
        'capacity',
        'rate',
        'maintenance_period',
        'tata_kit',
        'battery_type',
        'battery_backup_hours',
        'state_subsidy',
        'central_subsidy',
        'central_subsidy_amount',
        'state_subsidy_amount',
        'total_subsidy',
        'effective_cost',
        'monthly_energy_generation',
        'yearly_energy_generation',
        'gbi_amount',
        'five_years_gbi',
        'yearly_energy_savings',
        'yearly_gbi_income',
        'total_yearly_savings',
        'roi_years',
        'file_path',
        'total_amount',
        'shared_via_whatsapp',
        'whatsapp_shared_at',
    ];

    protected $casts = [
        'capacity' => 'decimal:2',
        'rate' => 'decimal:2',
        'battery_backup_hours' => 'integer',
        'central_subsidy_amount' => 'decimal:2',
        'state_subsidy_amount' => 'decimal:2',
        'total_subsidy' => 'decimal:2',
        'effective_cost' => 'decimal:2',
        'monthly_energy_generation' => 'decimal:2',
        'yearly_energy_generation' => 'decimal:2',
        'gbi_amount' => 'decimal:2',
        'five_years_gbi' => 'decimal:2',
        'yearly_energy_savings' => 'decimal:2',
        'yearly_gbi_income' => 'decimal:2',
        'total_yearly_savings' => 'decimal:2',
        'roi_years' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'shared_via_whatsapp' => 'boolean',
        'whatsapp_shared_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Quotation $quotation) {
            if (empty($quotation->quotation_number)) {
                $prefix = 'ZTQ-' . date('Y') . '-';
                $last = static::orderBy('id', 'desc')->first();
                $next = $last ? ($last->id + 1) : 1;
                $quotation->quotation_number = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }
}
