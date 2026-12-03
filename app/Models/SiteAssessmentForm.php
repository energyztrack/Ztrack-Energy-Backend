<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SiteAssessmentForm extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'project_id',
        'filled_by_user_id',
        'date_of_dev_done',
        'client_name',
        'ca_number',
        'state_name',
        'location',
        'no_of_floors',
        'project_capacity',
        'no_of_modules',
        'module_wp',
        'inverter_capacity',
        'inverter_make',
        'module_make',
        'rcc_slab_thickness',
        'ac_cable_length',
        'dc_cable_length',
        'conduit_length',
        'earthing_cable_length',
        'existing_battery_dg',
        'la_cable_length',
        'metallic_shed_tilt',
        'shed_structure_type',
        'roof_type',
        'shed_tilt_direction',
        'structure_type_rcc',
        'overhang_possibility',
        'structure_height',
        'remark_details',
        'solar_consultant',
        'project_coordinator',
        'dev_done_by_sign_url',
        'client_signature_url',
        'custom_fields_json',
        'onsite_consumer_json',
        'assessment_pdf_r2_url',
        'location_map_url',
        'stamped_at',
    ];

    protected $casts = [
        'date_of_dev_done' => 'date',
        'no_of_floors' => 'integer',
        'project_capacity' => 'decimal:2',
        'no_of_modules' => 'integer',
        'module_wp' => 'integer',
        'custom_fields_json' => 'array',
        'onsite_consumer_json' => 'array',
        'stamped_at' => 'datetime',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function filledBy()
    {
        return $this->belongsTo(User::class, 'filled_by_user_id');
    }
}
