<?php

namespace App\Erp;

/** Product state, metal average cost / balance / movements, negative-stock policy */
class Ledger
{
    public static function productState(int $productId): array
    {
        $p = Db::one('SELECT * FROM products WHERE id=? FOR UPDATE', [$productId]);
        if (! $p) {
            throw new AppError('Product not found', 'NOT_FOUND');
        }
        $b = Db::one('SELECT COALESCE(SUM(direction*pcs),0) pcs, COALESCE(SUM(direction*carat),0) carat, COALESCE(SUM(direction*weight),0) weight, COALESCE(SUM(direction*cost),0) cost
            FROM stock_movements WHERE product_id=? AND reversed=0', [$productId]);
        $p['bal'] = ['pcs' => Core::r3($b['pcs']), 'carat' => Core::r3($b['carat']), 'weight' => Core::r3($b['weight']), 'cost' => Core::r2($b['cost'])];

        return $p;
    }

    public static function metalAvgCost($metalTypeId, $branchId, string $date): float
    {
        $r = Db::one('SELECT COALESCE(SUM(direction*pure_wt),0) w, COALESCE(SUM(direction*value),0) v FROM metal_movements WHERE metal_type_id=? AND branch_id=? AND move_date<=? AND reversed=0', [$metalTypeId, $branchId, $date]);
        if ($r['w'] > 0.001 && $r['v'] > 0) {
            return $r['v'] / $r['w'];
        }
        $a = Db::one('SELECT COALESCE(SUM(direction*pure_wt),0) w, COALESCE(SUM(direction*value),0) v FROM metal_movements WHERE metal_type_id=? AND reversed=0', [$metalTypeId]);
        if ($a['w'] > 0.001 && $a['v'] > 0) {
            return $a['v'] / $a['w'];
        }

        return (float) (Db::val('SELECT current_rate FROM metal_types WHERE id=?', [$metalTypeId]) ?? 0);
    }

    public static function metalBalance($metalTypeId, $purityId, $branchId): array
    {
        $sql = 'SELECT COALESCE(SUM(direction*gross_wt),0) g, COALESCE(SUM(direction*pure_wt),0) p FROM metal_movements WHERE metal_type_id=? AND branch_id=? AND reversed=0'.($purityId ? ' AND purity_id=?' : '');
        $r = Db::one($sql, $purityId ? [$metalTypeId, $branchId, $purityId] : [$metalTypeId, $branchId]);

        return ['gross' => Core::r3($r['g']), 'pure' => Core::r3($r['p'])];
    }

    public static function metalMove(?array $v, array $o): int
    {
        return Db::insert('metal_movements', [
            'voucher_id' => $v['id'] ?? null, 'voucher_type' => $v['voucher_type'] ?? ($o['voucher_type'] ?? null), 'voucher_no' => $v['voucher_no'] ?? ($o['voucher_no'] ?? null),
            'line_id' => $o['line_id'] ?? null, 'job_card_id' => $o['job_card_id'] ?? null, 'move_date' => $o['date'] ?? $v['voucher_date'], 'fy_id' => $o['fy_id'] ?? $v['fy_id'],
            'branch_id' => $o['branch_id'] ?? $v['branch_id'], 'location_id' => $o['location_id'] ?? null,
            'party_id' => array_key_exists('party_id', $o) ? $o['party_id'] : ($v['party_id'] ?? null), 'metal_type_id' => $o['metal_type_id'], 'purity_id' => $o['purity_id'] ?? null,
            'purity' => $o['purity'] ?? 0, 'metal_form' => $o['metal_form'] ?? 'scrap', 'direction' => $o['direction'], 'gross_wt' => Core::r3($o['gross_wt'] ?? 0), 'pure_wt' => Core::r3($o['pure_wt'] ?? 0),
            'rate' => $o['rate'] ?? 0, 'value' => Core::r2($o['value'] ?? 0), 'movement_type' => $o['type'] ?? null, 'remarks' => $o['remarks'] ?? null,
        ]);
    }

    /**
     * Negative / unavailable stock (questionnaire Q10): with the 'block' or 'authorize' policy the document
     * is posted only by a user allowed to authorise it, or with a manager's on-the-spot approval.
     */
    public static function enforceWarnings(array $ctx, array $warnings, $confirmed): void
    {
        if (! $warnings) {
            return;
        }
        $policy = Core::setting('negative_stock', 'warn');
        if ($policy !== 'warn') {
            $approvedBy = Approval::require($ctx, 'inventory.negative', "Stock not available - a manager must approve:\n".implode("\n", $warnings), $warnings);
            if ($approvedBy) {
                return;
            }
        }
        if (! $confirmed) {
            throw new AppError('Stock warning', 'NEGATIVE_STOCK', $warnings);
        }
    }
}
