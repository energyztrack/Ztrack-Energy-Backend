<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryItem extends Model
{
    use HasFactory;

    public const EQUIPMENT_TYPES = [
        'solar_panel',
        'solar_inverter',
        'acdb_box',
        'dcdb_box',
        'earthing_kit',
        'la_arrester',
        'cable',
        'structure',
        'other',
    ];

    protected $fillable = [
        'barcode_serial',
        'equipment_type',
        'brand',
        'model_number',
        'capacity_spec',
        'status',
        'assigned_project_id',
        'assigned_to_user_id',
        'dispatched_at',
        'installed_at',
        'added_by',
        'notes',
    ];

    protected $casts = [
        'dispatched_at' => 'datetime',
        'installed_at' => 'datetime',
    ];

    public function assignedProject()
    {
        return $this->belongsTo(Project::class, 'assigned_project_id');
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function scopeInStock($query)
    {
        return $query->where('status', 'in_stock');
    }

    public function scopeByEquipmentType($query, string $type)
    {
        return $query->where('equipment_type', $type);
    }

    /**
     * Ensure a barcode serial is globally unique across both inventory and project work orders.
     */
    public static function isBarcodeAvailableForProject(string $serial, int $projectId): bool
    {
        $usedInWorkOrder = WorkOrderChecklist::where('barcode_serial', $serial)
            ->where('project_id', '!=', $projectId)
            ->exists();

        if ($usedInWorkOrder) {
            return false;
        }

        $inventory = static::where('barcode_serial', $serial)->first();
        if ($inventory && $inventory->assigned_project_id && (int) $inventory->assigned_project_id !== $projectId) {
            return false;
        }

        return true;
    }
}
