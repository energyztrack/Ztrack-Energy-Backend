<?php

namespace Database\Seeders;

use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', 'admin')->first();

        $items = [
            ['barcode_serial' => 'ZTPNL-550W-0001', 'equipment_type' => 'solar_panel', 'brand' => 'Tata Power Solar', 'model_number' => 'TP550M', 'capacity_spec' => '550Wp Mono PERC'],
            ['barcode_serial' => 'ZTPNL-550W-0002', 'equipment_type' => 'solar_panel', 'brand' => 'Adani Solar', 'model_number' => 'AS550B', 'capacity_spec' => '550Wp Bifacial'],
            ['barcode_serial' => 'ZTINV-3KW-0001', 'equipment_type' => 'solar_inverter', 'brand' => 'Sungrow', 'model_number' => 'SG3.0RS', 'capacity_spec' => '3 kW On-Grid'],
            ['barcode_serial' => 'ZTINV-5KW-0001', 'equipment_type' => 'solar_inverter', 'brand' => 'Growatt', 'model_number' => 'MIN-5000TL', 'capacity_spec' => '5 kW On-Grid'],
            ['barcode_serial' => 'ZTACDB-1PH-0001', 'equipment_type' => 'acdb_box', 'brand' => 'Ztrack', 'model_number' => 'ACDB-1P-32A', 'capacity_spec' => 'Single Phase 32A SPD'],
            ['barcode_serial' => 'ZTACDB-3PH-0001', 'equipment_type' => 'acdb_box', 'brand' => 'Ztrack', 'model_number' => 'ACDB-3P-63A', 'capacity_spec' => 'Three Phase 63A SPD'],
            ['barcode_serial' => 'ZTDCDB-1IN1OUT-0001', 'equipment_type' => 'dcdb_box', 'brand' => 'Ztrack', 'model_number' => 'DCDB-1000V', 'capacity_spec' => '1000V DC 25A SPD'],
            ['barcode_serial' => 'ZTDCDB-2IN2OUT-0001', 'equipment_type' => 'dcdb_box', 'brand' => 'Ztrack', 'model_number' => 'DCDB-2S-1000V', 'capacity_spec' => '1000V DC Dual String'],
        ];

        foreach ($items as $item) {
            InventoryItem::firstOrCreate(
                ['barcode_serial' => $item['barcode_serial']],
                array_merge($item, [
                    'status' => 'in_stock',
                    'added_by' => $admin?->id,
                ])
            );
        }
    }
}
