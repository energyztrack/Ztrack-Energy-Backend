<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    use HasFactory;

    protected $fillable = [
        'quote_number',
        'lead_id',
        'project_id',
        'created_by_user_id',
        'generated_stage',
        'capacity_kw',
        'panel_capacity_wp',
        'no_of_modules',
        'inverter_capacity',
        'system_type',
        'quote_for',
        'state',
        'rate',
        'base_amount',
        'gst_amount',
        'central_subsidy_est',
        'state_subsidy_est',
        'net_payable',
        'pdf_r2_url',
        'shared_via_whatsapp',
        'whatsapp_shared_at',
        'calculations_json',
    ];

    protected $casts = [
        'capacity_kw' => 'decimal:2',
        'panel_capacity_wp' => 'integer',
        'no_of_modules' => 'integer',
        'rate' => 'decimal:2',
        'base_amount' => 'decimal:2',
        'gst_amount' => 'decimal:2',
        'central_subsidy_est' => 'decimal:2',
        'state_subsidy_est' => 'decimal:2',
        'net_payable' => 'decimal:2',
        'shared_via_whatsapp' => 'boolean',
        'whatsapp_shared_at' => 'datetime',
        'calculations_json' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Quotation $quotation) {
            if (empty($quotation->quote_number)) {
                $quotation->quote_number = static::nextQuoteNumber();
            }
        });
    }

    public static function nextQuoteNumber(): string
    {
        $prefix = 'ZTQ-' . date('Y') . '-';
        $last = static::orderBy('id', 'desc')->first();
        $next = $last ? ($last->id + 1) : 1;

        while (static::where('quote_number', $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT))->exists()) {
            $next++;
        }

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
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
