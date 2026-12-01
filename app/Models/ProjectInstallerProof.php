<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectInstallerProof extends Model
{
    use HasFactory;

    public const PROOF_DEFINITIONS = [
        'clamp_tightness' => ['en' => 'Clamp Tightness', 'hi' => 'क्लैंप टाइटनेस'],
        'mc4_connector_panel' => ['en' => 'MC4 Connector (Panel)', 'hi' => 'MC4 कनेक्टर (पैनल)'],
        'inverter_mc4_tightness' => ['en' => 'Inverter MC4 Tightness', 'hi' => 'इन्वर्टर MC4 टाइटनेस'],
        'inverter_make_type' => ['en' => 'Inverter Make & Type', 'hi' => 'इन्वर्टर मेक और प्रकार'],
        'inverter_serial_photo' => ['en' => 'Inverter Serial Photo', 'hi' => 'इन्वर्टर सीरियल फोटो'],
        'inverter_with_acdb_dcdb' => ['en' => 'Inverter with ACDB & DCDB', 'hi' => 'ACDB और DCDB के साथ इन्वर्टर'],
        'inverter_earthing' => ['en' => 'Inverter Earthing', 'hi' => 'इन्वर्टर अर्थिंग'],
        'structure_earthing' => ['en' => 'Structure Earthing', 'hi' => 'स्ट्रक्चर अर्थिंग'],
        'panel_to_panel_earthing' => ['en' => 'Panel to Panel Earthing', 'hi' => 'पैनल से पैनल अर्थिंग'],
        'earthing_pit_photo' => ['en' => 'Earthing Pit Photo', 'hi' => 'अर्थिंग पिट फोटो'],
        'earthing_pit_connection' => ['en' => 'Earthing Pit Connection', 'hi' => 'अर्थिंग पिट कनेक्शन'],
        'la_earthing_connection' => ['en' => 'LA Earthing Connection', 'hi' => 'LA अर्थिंग कनेक्शन'],
        'la_with_solar_modules' => ['en' => 'LA with Solar Modules', 'hi' => 'सोलर मॉड्यूल के साथ LA'],
        'wire_to_earthing_pit' => ['en' => 'Wire to Earthing Pit', 'hi' => 'अर्थिंग पिट तक तार'],
        'acdb_termination' => ['en' => 'ACDB Termination', 'hi' => 'ACDB टर्मिनेशन'],
        'acdb_spd_earthing' => ['en' => 'ACDB SPD Earthing', 'hi' => 'ACDB SPD अर्थिंग'],
        'dcdb_spd_earthing' => ['en' => 'DCDB SPD Earthing', 'hi' => 'DCDB SPD अर्थिंग'],
        'data_logger_photo' => ['en' => 'Data Logger Photo', 'hi' => 'डेटा लॉगर फोटो'],
        'data_logger_serial_photo' => ['en' => 'Data Logger Serial Photo', 'hi' => 'डेटा लॉगर सीरियल फोटो'],
        'state_subsidy_security_cheque' => ['en' => 'State Subsidy Security Cheque', 'hi' => 'राज्य सब्सिडी सिक्योरिटी चेक'],
        'central_subsidy_security_cheque' => ['en' => 'Central Subsidy Security Cheque', 'hi' => 'केंद्रीय सब्सिडी सिक्योरिटी चेक'],
    ];

    public const PROOF_CODES = [
        'clamp_tightness',
        'mc4_connector_panel',
        'inverter_mc4_tightness',
        'inverter_make_type',
        'inverter_serial_photo',
        'inverter_with_acdb_dcdb',
        'inverter_earthing',
        'structure_earthing',
        'panel_to_panel_earthing',
        'earthing_pit_photo',
        'earthing_pit_connection',
        'la_earthing_connection',
        'la_with_solar_modules',
        'wire_to_earthing_pit',
        'acdb_termination',
        'acdb_spd_earthing',
        'dcdb_spd_earthing',
        'data_logger_photo',
        'data_logger_serial_photo',
        'state_subsidy_security_cheque',
        'central_subsidy_security_cheque',
    ];

    protected $fillable = [
        'project_id',
        'installer_id',
        'proof_code',
        'photo_r2_url',
        'latitude',
        'longitude',
        'captured_at',
        'remarks',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'captured_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function installer()
    {
        return $this->belongsTo(User::class, 'installer_id');
    }
}
