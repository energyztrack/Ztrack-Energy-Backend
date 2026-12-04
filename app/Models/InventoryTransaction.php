<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    use HasFactory;

    public const TYPES = [
        'resupply_in',
        'manager_material_issue',
        'manager_material_return',
        'installer_out',
        'admin_adjustment',
        'damaged_return',
        'installer_return',
    ];

    public $timestamps = false;

    protected $fillable = [
        'inventory_item_id',
        'user_id',
        'project_id',
        'transaction_type',
        'quantity_change',
        'balance_after',
        'supplier_invoice_no',
        'remarks',
        'created_at',
    ];

    protected $casts = [
        'quantity_change' => 'integer',
        'balance_after' => 'integer',
        'created_at' => 'datetime',
    ];

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }
}
