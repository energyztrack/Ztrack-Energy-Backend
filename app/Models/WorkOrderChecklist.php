<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkOrderChecklist extends Model
{
    use HasFactory;

    /**
     * Standard 20-item Ztrack Work Order template:
     * Items 1-4 require unique barcode serial scans; items 5-20 are 16 supply verification items.
     */
    public const DEFAULT_WORK_ORDER_ITEMS = [
        ['item_number' => 1, 'item_code' => 'WO_PANEL', 'item_name' => 'Solar Panel', 'item_name_hi' => 'सोलर पैनल', 'category' => 'barcode_scan', 'requires_barcode' => true, 'unit' => 'nos'],
        ['item_number' => 2, 'item_code' => 'WO_INVERTER', 'item_name' => 'Solar Inverter', 'item_name_hi' => 'सोलर इन्वर्टर', 'category' => 'barcode_scan', 'requires_barcode' => true, 'unit' => 'nos'],
        ['item_number' => 3, 'item_code' => 'WO_ACDB', 'item_name' => 'ACDB Box', 'item_name_hi' => 'ACDB बॉक्स', 'category' => 'barcode_scan', 'requires_barcode' => true, 'unit' => 'nos'],
        ['item_number' => 4, 'item_code' => 'WO_DCDB', 'item_name' => 'DCDB Box', 'item_name_hi' => 'DCDB बॉक्स', 'category' => 'barcode_scan', 'requires_barcode' => true, 'unit' => 'nos'],
        ['item_number' => 5, 'item_code' => 'WO_STRUCT_LEG', 'item_name' => 'GI Mounting Structure Legs & Rafters', 'item_name_hi' => 'जीआई माउंटिंग स्ट्रक्चर लेग और राफ्टर', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'set'],
        ['item_number' => 6, 'item_code' => 'WO_PURLIN', 'item_name' => 'Mounting Purlins & Bracing', 'item_name_hi' => 'माउंटिंग पर्लिन और ब्रेसिंग', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'set'],
        ['item_number' => 7, 'item_code' => 'WO_MID_CLAMP', 'item_name' => 'Aluminum Mid & End Clamps', 'item_name_hi' => 'एल्यूमिनियम मिड और एंड क्लैंप', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'nos'],
        ['item_number' => 8, 'item_code' => 'WO_ANCHOR_BOLT', 'item_name' => 'SS Anchor Fasteners & Hardware', 'item_name_hi' => 'एसएस एंकर फास्टनर और नट-बोल्ट', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'set'],
        ['item_number' => 9, 'item_code' => 'WO_DC_CABLE', 'item_name' => '4 sqmm DC Solar Cable (Red & Black)', 'item_name_hi' => '4 sqmm DC सोलर केबल (लाल और काला)', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'm'],
        ['item_number' => 10, 'item_code' => 'WO_AC_CABLE', 'item_name' => 'AC Armoured / Copper Cable', 'item_name_hi' => 'AC आर्मर्ड / कॉपर केबल', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'm'],
        ['item_number' => 11, 'item_code' => 'WO_MC4', 'item_name' => 'MC4 Connectors (Male/Female)', 'item_name_hi' => 'MC4 कनेक्टर (मेल/फीमेल)', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'pair'],
        ['item_number' => 12, 'item_code' => 'WO_EARTHING_ROD', 'item_name' => 'Chemical Earthing Electrodes (3 Nos)', 'item_name_hi' => 'केमिकल अर्थिंग रॉड (3 नग)', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'nos'],
        ['item_number' => 13, 'item_code' => 'WO_EARTHING_CHEM', 'item_name' => 'Backfill Earthing Compound Bags', 'item_name_hi' => 'अर्थिंग केमिकल कंपाउंड बैग', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'bag'],
        ['item_number' => 14, 'item_code' => 'WO_EARTHING_WIRE', 'item_name' => 'GI / Copper Earthing Strip & Wire', 'item_name_hi' => 'अर्थिंग स्ट्रिप और तार', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'm'],
        ['item_number' => 15, 'item_code' => 'WO_LA', 'item_name' => 'Lightning Arrester (ESE / Spike)', 'item_name_hi' => 'लाइटनिंग अरेस्टर (तड़ित चालक)', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'nos'],
        ['item_number' => 16, 'item_code' => 'WO_CONDUIT', 'item_name' => 'PVC Conduit Pipes, Bends & Clamps', 'item_name_hi' => 'PVC कंड्यूट पाइप और क्लैंप', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'set'],
        ['item_number' => 17, 'item_code' => 'WO_NET_METER_BOX', 'item_name' => 'Net Meter Enclosure / Bi-directional Prep Kit', 'item_name_hi' => 'नेट मीटर बॉक्स और फिटिंग किट', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'nos'],
        ['item_number' => 18, 'item_code' => 'WO_WATERPROOFING', 'item_name' => 'Roof Waterproofing Chemical / Sealant', 'item_name_hi' => 'छत वाटरप्रूफिंग सीलेंट', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'nos'],
        ['item_number' => 19, 'item_code' => 'WO_SAFETY_SIGN', 'item_name' => 'Solar Danger / Caution Stickers & Labels', 'item_name_hi' => 'सोलर सावधानी और लेबल स्टिकर', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'set'],
        ['item_number' => 20, 'item_code' => 'WO_LUGS_TAPE', 'item_name' => 'Copper Lugs, Glands, Ferrules & Insulation Tape', 'item_name_hi' => 'कॉपर लग, ग्लैंड और टेप किट', 'category' => 'supply_verification', 'requires_barcode' => false, 'unit' => 'set'],
    ];

    protected $fillable = [
        'project_id',
        'item_number',
        'item_code',
        'item_name',
        'item_name_hi',
        'category',
        'requires_barcode',
        'barcode_serial',
        'scanned_serials',
        'inventory_item_id',
        'is_verified',
        'quantity_expected',
        'quantity_actual',
        'unit',
        'verified_by',
        'verified_at',
        'remarks',
    ];

    protected $casts = [
        'item_number' => 'integer',
        'requires_barcode' => 'boolean',
        'scanned_serials' => 'array',
        'is_verified' => 'boolean',
        'quantity_expected' => 'decimal:2',
        'quantity_actual' => 'decimal:2',
        'verified_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
