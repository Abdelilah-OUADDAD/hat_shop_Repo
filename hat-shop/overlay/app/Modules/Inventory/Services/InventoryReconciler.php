<?php

namespace App\Modules\Inventory\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Integrity check: counters must equal what the reservations and the movement ledger say.
 * Run after incidents or from a scheduled health check. Returns offending variants (empty = healthy).
 */
final class InventoryReconciler
{
    /** @return Collection<int, object> */
    public function findDiscrepancies(): Collection
    {
        return collect(DB::select(<<<'SQL'
            SELECT l.variant_id, l.on_hand, l.reserved,
                   COALESCE((SELECT SUM(r.quantity) FROM inventory_reservations r WHERE r.variant_id = l.variant_id AND r.status = 'active'), 0) AS active_reserved,
                   COALESCE((SELECT SUM(m.on_hand_delta) FROM inventory_movements m WHERE m.variant_id = l.variant_id), 0) AS ledger_on_hand,
                   COALESCE((SELECT SUM(m.reserved_delta) FROM inventory_movements m WHERE m.variant_id = l.variant_id), 0) AS ledger_reserved
            FROM inventory_levels l
            WHERE l.reserved <> COALESCE((SELECT SUM(r.quantity) FROM inventory_reservations r WHERE r.variant_id = l.variant_id AND r.status = 'active'), 0)
               OR l.on_hand  <> COALESCE((SELECT SUM(m.on_hand_delta) FROM inventory_movements m WHERE m.variant_id = l.variant_id), 0)
               OR l.reserved <> COALESCE((SELECT SUM(m.reserved_delta) FROM inventory_movements m WHERE m.variant_id = l.variant_id), 0)
        SQL));
    }
}
