<?php

namespace App\Observers;

use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\ProjectEquipmentSerial;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectEquipmentSerialObserver
{
    /**
     * Atomically decrement warehouse stock and insert an installer_out ledger row
     * whenever an Installer logs equipment serials/quantities.
     */
    public function created(ProjectEquipmentSerial $serial): void
    {
        DB::transaction(function () use ($serial) {
            $item = InventoryItem::where('id', $serial->inventory_item_id)
                ->lockForUpdate()
                ->first();

            if (!$item) {
                throw ValidationException::withMessages([
                    'inventory_item_id' => 'Referenced inventory SKU does not exist.',
                ]);
            }

            $qty = max(1, (int) $serial->quantity_used);
            if ((int) $item->available_quantity < $qty) {
                throw ValidationException::withMessages([
                    'quantity_used' => "Insufficient stock for {$item->item_name} ({$item->sku}). Available: {$item->available_quantity}, requested: {$qty}.",
                ]);
            }

            $newBalance = (int) $item->available_quantity - $qty;
            $item->update([
                'available_quantity' => $newBalance,
                'updated_by' => $serial->installer_id,
            ]);

            InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => $serial->installer_id,
                'project_id' => $serial->project_id,
                'transaction_type' => 'installer_out',
                'quantity_change' => -$qty,
                'balance_after' => $newBalance,
                'supplier_invoice_no' => null,
                'remarks' => "Serial {$serial->serial_number} ({$serial->equipment_type}) installed on project #{$serial->project_id}",
                'created_at' => now(),
            ]);

            AuditLogService::record(
                $serial->installer,
                'LOGGED_EQUIPMENT_SERIAL',
                'project_equipment_serials',
                $serial->id,
                [
                    'project_id' => $serial->project_id,
                    'inventory_item_id' => $item->id,
                    'sku' => $item->sku,
                    'serial_number' => $serial->serial_number,
                    'quantity_used' => $qty,
                    'balance_after' => $newBalance,
                ]
            );
        });
    }
}
