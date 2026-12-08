<?php

namespace App\Support;

use App\Models\InventoryTransaction;

class ProjectInventorySummary
{
    public const BATCH_TYPES = [
        'manager_material_issue',
        'manager_material_return',
        'installer_out',
        'installer_return',
    ];

    public static function summarize(int $projectId): array
    {
        return self::summarizeMany([$projectId])[$projectId] ?? self::emptySummary();
    }

    /**
     * Batch-load inventory summaries for multiple projects in one SQL query to avoid N+1 loops.
     *
     * @param  array<int|string>  $projectIds
     * @return array<int, array>
     */
    public static function summarizeMany(array $projectIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $projectIds), static fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $groupedTransactions = InventoryTransaction::with([
            'inventoryItem:id,sku,item_name,category,panel_capacity_wp,make_model,unit,available_quantity',
            'user:id,custom_id,name,sub_role',
        ])
            ->whereIn('project_id', $ids)
            ->whereIn('transaction_type', self::BATCH_TYPES)
            ->where('remarks', 'like', '[INVENTORY_BATCH%')
            ->orderBy('id')
            ->get()
            ->groupBy('project_id');

        $out = [];
        foreach ($ids as $projectId) {
            $out[$projectId] = self::summarizeTransactions($groupedTransactions->get($projectId) ?? collect());
        }

        return $out;
    }

    private static function emptySummary(): array
    {
        return [
            'items' => [],
            'entries' => [],
            'solar_panel_quantity_taken' => 0,
            'solar_inverter_quantity_taken' => 0,
            'data_logger_quantity_taken' => 0,
        ];
    }

    private static function summarizeTransactions(iterable $transactions): array
    {
        $reversedTxIds = [];
        foreach ($transactions as $tx) {
            if (
                in_array($tx->transaction_type, ['manager_material_return', 'installer_return'], true)
                && preg_match('/\[ref_tx:#(\d+)\]/', (string) $tx->remarks, $match)
            ) {
                $reversedTxIds[(int) $match[1]] = true;
            }
        }

        $grouped = [];
        $activeEntries = [];

        foreach ($transactions as $tx) {
            $item = $tx->inventoryItem;
            if (!$item) {
                continue;
            }

            $itemId = (int) $item->id;
            $unit = InventoryStockGuard::unit($item);
            $netDelta = -1 * (int) $tx->quantity_change;

            if (!isset($grouped[$itemId])) {
                $grouped[$itemId] = [
                    'inventory_item_id' => $itemId,
                    'transaction_id' => null,
                    'sku' => $item->sku,
                    'item_name' => $item->item_name,
                    'category' => $item->category,
                    'panel_capacity_wp' => $item->panel_capacity_wp,
                    'make_model' => $item->make_model,
                    'unit' => $unit,
                    'available_quantity' => (int) $item->available_quantity,
                    'quantity_used' => 0,
                ];
            }

            $grouped[$itemId]['quantity_used'] += $netDelta;

            $isIssueRow = in_array($tx->transaction_type, ['manager_material_issue', 'installer_out'], true)
                && str_starts_with((string) $tx->remarks, '[INVENTORY_BATCH]');

            if ($isIssueRow && empty($reversedTxIds[(int) $tx->id]) && abs((int) $tx->quantity_change) > 0) {
                $grouped[$itemId]['transaction_id'] = (int) $tx->id;
                $activeEntries[] = [
                    'transaction_id' => (int) $tx->id,
                    'inventory_item_id' => $itemId,
                    'sku' => $item->sku,
                    'item_name' => $item->item_name,
                    'category' => $item->category,
                    'unit' => $unit,
                    'quantity_used' => abs((int) $tx->quantity_change),
                    'issued_by_user_id' => $tx->user_id,
                    'issued_by_name' => $tx->user?->name,
                    'created_at' => optional($tx->created_at)->toIso8601String(),
                ];
            }
        }

        $items = array_values(array_filter(
            $grouped,
            static fn (array $row): bool => (int) $row['quantity_used'] > 0
        ));

        $sumByCategory = static function (string $category) use ($items): int {
            $sum = 0;
            foreach ($items as $row) {
                if (($row['category'] ?? '') === $category) {
                    $sum += (int) $row['quantity_used'];
                }
            }
            return $sum;
        };

        return [
            'items' => $items,
            'entries' => $activeEntries,
            'solar_panel_quantity_taken' => $sumByCategory('solar_panel'),
            'solar_inverter_quantity_taken' => $sumByCategory('solar_inverter'),
            'data_logger_quantity_taken' => $sumByCategory('data_logger'),
        ];
    }

    public static function netBatchTakenForItem(int $projectId, int $inventoryItemId): int
    {
        $sum = (int) InventoryTransaction::where('project_id', $projectId)
            ->where('inventory_item_id', $inventoryItemId)
            ->whereIn('transaction_type', self::BATCH_TYPES)
            ->where('remarks', 'like', '[INVENTORY_BATCH%')
            ->sum('quantity_change');

        return max(0, -1 * $sum);
    }
}
