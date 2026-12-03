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
    ];

    /**
     * Invalidate all admin KPI overview cache keys after inventory stock changes.
     */
    public static function flushAdminKpiCache(): void
    {
        foreach (self::ADMIN_KPI_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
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
