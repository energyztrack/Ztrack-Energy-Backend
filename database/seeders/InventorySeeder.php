<?php

namespace Database\Seeders;

use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $actor = User::whereIn('role', ['super_admin', 'admin'])->first();

        $items = [
            ['sku' => 'ZT-PNL-550-TATA', 'item_name' => 'Solar Panel 550Wp Mono PERC', 'category' => 'solar_panel', 'panel_capacity_wp' => 550, 'make_model' => 'Tata Power Solar TP550M', 'unit' => 'nos', 'available_quantity' => 120, 'low_stock_threshold' => 15],
            ['sku' => 'ZT-PNL-550-ADANI', 'item_name' => 'Solar Panel 550Wp Bifacial', 'category' => 'solar_panel', 'panel_capacity_wp' => 550, 'make_model' => 'Adani Solar AS550B', 'unit' => 'nos', 'available_quantity' => 100, 'low_stock_threshold' => 15],
            ['sku' => 'ZT-INV-3KW-SG', 'item_name' => 'Solar Inverter 3 kW On-Grid', 'category' => 'solar_inverter', 'panel_capacity_wp' => null, 'make_model' => 'Sungrow SG3.0RS', 'unit' => 'nos', 'available_quantity' => 30, 'low_stock_threshold' => 5],
            ['sku' => 'ZT-INV-5KW-GW', 'item_name' => 'Solar Inverter 5 kW On-Grid', 'category' => 'solar_inverter', 'panel_capacity_wp' => null, 'make_model' => 'Growatt MIN-5000TL', 'unit' => 'nos', 'available_quantity' => 25, 'low_stock_threshold' => 5],
            ['sku' => 'ZT-DLG-WIFI-01', 'item_name' => 'WiFi Data Logger Stick', 'category' => 'data_logger', 'panel_capacity_wp' => null, 'make_model' => 'Ztrack SmartLogger WiFi', 'unit' => 'nos', 'available_quantity' => 50, 'low_stock_threshold' => 10],
            ['sku' => 'ZT-ACDB-1P-32A', 'item_name' => 'ACDB Box Single Phase 32A SPD', 'category' => 'acdb_box', 'panel_capacity_wp' => null, 'make_model' => 'Ztrack ACDB-1P', 'unit' => 'nos', 'available_quantity' => 45, 'low_stock_threshold' => 8],
            ['sku' => 'ZT-DCDB-1S-1000V', 'item_name' => 'DCDB Box 1000V DC SPD', 'category' => 'dcdb_box', 'panel_capacity_wp' => null, 'make_model' => 'Ztrack DCDB-1000V', 'unit' => 'nos', 'available_quantity' => 45, 'low_stock_threshold' => 8],
            ['sku' => 'ZT-WIR-DC-4SQMM', 'item_name' => '4 sqmm Solar DC Wire', 'category' => 'dc_wire', 'panel_capacity_wp' => null, 'make_model' => 'Polycab Solar DC 4sqmm', 'unit' => 'meters', 'available_quantity' => 1000, 'low_stock_threshold' => 100],
            ['sku' => 'ZT-EAR-ROD-3M', 'item_name' => 'Chemical Earthing Rod', 'category' => 'earthing_rod', 'panel_capacity_wp' => null, 'make_model' => 'Copper Bonded 3M', 'unit' => 'nos', 'available_quantity' => 90, 'low_stock_threshold' => 15],
            ['sku' => 'ZT-MC4-PAIR', 'item_name' => 'MC4 Connector Pair', 'category' => 'mc4_connector', 'panel_capacity_wp' => null, 'make_model' => 'IP68 TUV MC4', 'unit' => 'pairs', 'available_quantity' => 300, 'low_stock_threshold' => 30],
        ];

        foreach ($items as $item) {
            $created = InventoryItem::firstOrCreate(
                ['sku' => $item['sku']],
                array_merge($item, ['updated_by' => $actor?->id])
            );

            if ($created->wasRecentlyCreated && $actor && $created->available_quantity > 0) {
                InventoryTransaction::create([
                    'inventory_item_id' => $created->id,
                    'user_id' => $actor->id,
                    'project_id' => null,
                    'transaction_type' => 'resupply_in',
                    'quantity_change' => $created->available_quantity,
                    'balance_after' => $created->available_quantity,
                    'supplier_invoice_no' => 'OPENING-STOCK',
                    'remarks' => 'Initial warehouse stock seed',
                    'created_at' => now(),
                ]);
            }
        }
    }
}
