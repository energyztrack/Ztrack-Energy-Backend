<?php

namespace App\Support;

use App\Models\InventoryItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class InventoryStockGuard
{
    public const ADMIN_KPI_CACHE_KEYS = [
        'ztrack:admin:overview:v1',
        'admin_overview_kpis',
        'ztrack:inventory:dropdown:v1',
    ];

    public const INVENTORY_DROPDOWN_CACHE_KEY = 'ztrack:inventory:dropdown:v1';

    /**
     * Invalidate all admin KPI overview & inventory dropdown cache keys after stock changes.
     */
    public static function flushAdminKpiCache(): void
    {
        foreach (self::ADMIN_KPI_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }

    /**
     * Cached inventory items dropdown list (60s Redis/Cache TTL, invalidated on stock writes).
     */
    public static function cachedDropdownItems(): \Illuminate\Support\Collection
    {
        return Cache::remember(self::INVENTORY_DROPDOWN_CACHE_KEY, 60, static function () {
            return InventoryItem::orderBy('item_name')->get([
                'id',
                'sku',
                'item_name',
                'category',
                'panel_capacity_wp',
                'make_model',
                'unit',
                'available_quantity',
            ]);
        });
    }

    /**
     * Resolve display unit for an inventory item with a safe fallback.
     */
    public static function unit(InventoryItem $item): string
    {
        $unit = trim((string) ($item->unit ?? ''));

        return $unit !== '' ? $unit : 'units';
    }

    /**
     * Build the standardized insufficient-stock validation message.
     */
    public static function insufficientMessage(InventoryItem $item, int $requested): string
    {
        $unit = self::unit($item);

        return "Insufficient stock for {$item->item_name}. Available: {$item->available_quantity} {$unit}, Requested: {$requested} {$unit}.";
    }

    /**
     * Throw a 422 ValidationException when available stock cannot satisfy the requested deduction.
     */
    public static function assertSufficient(InventoryItem $item, int $requested, string $field = 'quantity_used'): void
    {
        if ((int) $item->available_quantity < $requested) {
            throw ValidationException::withMessages([
                $field => self::insufficientMessage($item, $requested),
            ]);
        }
    }
}
