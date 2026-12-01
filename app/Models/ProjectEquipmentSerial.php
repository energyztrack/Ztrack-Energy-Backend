<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectEquipmentSerial extends Model
{
    use HasFactory;

    public const EQUIPMENT_TYPES = [
        'solar_panel',
        'solar_inverter',
        'data_logger',
        'acdb_box',
        'dcdb_box',
        'dc_wire',
        'earthing_wire',
        'ac_cable_1',
        'ac_cable_2',
        'structure',
        'base_plate',
        'fastener',
        'nut_bolt_washer',
        'end_middle_clamp',
        'mc4_connector',
        'earthing_rod',
        'earthing_la_bag',
        'cable_tray',
        'pvc_pipe',
        'pvc_band',
        'name_plate',
    ];

    protected $fillable = [
        'project_id',
        'inventory_item_id',
        'installer_id',
        'equipment_type',
        'panel_capacity_wp',
        'make_and_type',
        'serial_number',
        'quantity_used',
        'equipment_photo_r2_url',
        'scanned_at',
    ];

    protected $casts = [
        'panel_capacity_wp' => 'integer',
        'quantity_used' => 'integer',
        'scanned_at' => 'datetime',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function installer()
    {
        return $this->belongsTo(User::class, 'installer_id');
    }
}
