<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectStage extends Model
{
    use HasFactory;

    public const SOLAR_STAGES = [
        1 => [
            'stage_key' => 'before_site',
            'name' => 'Before Site Inspection',
            'name_hi' => 'साइट निरीक्षण (कार्य से पहले)',
        ],
        2 => [
            'stage_key' => 'structure',
            'name' => 'Mounting Structure',
            'name_hi' => 'सोलर स्ट्रक्चर स्थापना',
        ],
        3 => [
            'stage_key' => 'panels_clamps',
            'name' => 'Solar Panels & Clamps',
            'name_hi' => 'सोलर पैनल और क्लैंप फिटिंग',
        ],
        4 => [
            'stage_key' => 'inverter_acdb_dcdb',
            'name' => 'Inverter, ACDB & DCDB',
            'name_hi' => 'इन्वर्टर, ACDB और DCDB वायरिंग',
        ],
        5 => [
            'stage_key' => 'earthing_la',
            'name' => 'Earthing & Lightning Arrester',
            'name_hi' => 'अर्थिंग और लाइटनिंग अरेस्टर',
        ],
        6 => [
            'stage_key' => 'completed_site',
            'name' => 'Completed Site Handover',
            'name_hi' => 'पूर्ण साइट और जांच',
        ],
    ];

    protected $fillable = [
        'project_id',
        'order',
        'stage_key',
        'name',
        'name_hi',
        'is_completed',
        'notes',
        'voice_note_path',
        'photo_path',
        'latitude',
        'longitude',
        'captured_at',
        'completed_at',
        'completed_by',
    ];

    protected $casts = [
        'order' => 'integer',
        'is_completed' => 'boolean',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'captured_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function photos()
    {
        return $this->hasMany(InstallationPhoto::class, 'project_stage_id');
    }
}
