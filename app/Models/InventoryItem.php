<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'sku',
        'item_name',
        'category',
        'panel_capacity_wp',
        'make_model',
        'unit',
        'available_quantity',
        'low_stock_threshold',
        'updated_by',
    ];

    protected $casts = [
        'panel_capacity_wp' => 'integer',
        'available_quantity' => 'integer',
        'low_stock_threshold' => 'integer',
    ];

    protected $appends = ['is_low_stock'];

    public function getIsLowStockAttribute(): bool
    {
        return (int) $this->available_quantity <= (int) $this->low_stock_threshold;
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function transactions()
    {
        return $this->hasMany(InventoryTransaction::class)->latest('created_at');
    }

    public function equipmentSerials()
    {
        return $this->hasMany(ProjectEquipmentSerial::class);
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('available_quantity', '<=', 'low_stock_threshold');
    }
}
