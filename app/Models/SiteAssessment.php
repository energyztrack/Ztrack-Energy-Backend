<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SiteAssessment extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'project_id',
        'assessed_by',
        'roof_type',
        'roof_area_sqft',
        'usable_area_sqft',
        'floors_count',
        'structure_type',
        'structure_height_ft',
        'roof_orientation',
        'tilt_angle_deg',
        'shading_obstructions',
        'shading_percentage',
        'discom_name',
        'consumer_account_number',
        'sanctioned_load_kw',
        'meter_phase',
        'monthly_avg_bill',
        'monthly_avg_units',
        'inverter_location',
        'ac_cable_length_m',
        'dc_cable_length_m',
        'earthing_pit_feasible',
        'wifi_available',
        'net_metering_feasible',
        'building_photo_path',
        'roof_photo_path',
        'meter_photo_path',
        'latitude',
        'longitude',
        'assessed_at',
        'remarks',
        'extra_data',
    ];

    protected $casts = [
        'roof_area_sqft' => 'decimal:2',
        'usable_area_sqft' => 'decimal:2',
        'floors_count' => 'integer',
        'structure_height_ft' => 'decimal:2',
        'tilt_angle_deg' => 'decimal:2',
        'shading_obstructions' => 'array',
        'shading_percentage' => 'integer',
        'sanctioned_load_kw' => 'decimal:2',
        'monthly_avg_bill' => 'decimal:2',
        'monthly_avg_units' => 'integer',
        'ac_cable_length_m' => 'decimal:2',
        'dc_cable_length_m' => 'decimal:2',
        'earthing_pit_feasible' => 'boolean',
        'wifi_available' => 'boolean',
        'net_metering_feasible' => 'boolean',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'assessed_at' => 'datetime',
        'extra_data' => 'array',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function assessor()
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}
