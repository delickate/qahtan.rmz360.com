<?php

namespace App\Erp;

/** Coded product movements with state snapshots for reversal - port of StockWriter */
class StockWriter
{
    public array $warnings = [];

    public function __construct(public array $ctx, public ?array $v) {}

    public function warn(string $m): void { $this->warnings[] = $m; }

    public function check(array $p, array $allowed, $branchId): void
    {
        if (!in_array($p['status'], $allowed, true)) $this->warn("Code {$p['code']}: status is '{$p['status']}' (expected " . implode('/', $allowed) . ')');
        elseif ($branchId && $p['branch_id'] && (int) $p['branch_id'] !== (int) $branchId) $this->warn("Code {$p['code']}: located at another branch");
    }

    public function outQty(array $p, array $line): array
    {
        $bal = $p['bal'];
        $lp = (float) ($line['pcs'] ?? 0); $lc = (float) ($line['carat'] ?? 0); $lw = (float) ($line['gross_wt'] ?? 0);
        $pcs = $lp > 0 ? $lp : ($bal['pcs'] > 0 ? $bal['pcs'] : ($p['pcs'] ?: 1));
        $ratio = 1;
        if ($lc > 0 && $bal['carat'] > 0) $ratio = min(1, $lc / $bal['carat']);
        elseif ($bal['pcs'] > 0) $ratio = min(1, $pcs / $bal['pcs']);
        $carat = $lc > 0 ? $lc : Core::r3($bal['carat'] * $ratio);
        $weight = $lw > 0 ? $lw : Core::r3($bal['weight'] * $ratio);
        $cost = Core::r2(($bal['cost'] > 0 ? $bal['cost'] : (float) $p['cost']) * $ratio);
        if ($bal['pcs'] > 0 && $pcs > $bal['pcs'] + 0.0001) $this->warn("Code {$p['code']}: quantity $pcs exceeds balance {$bal['pcs']}");
        return ['pcs' => Core::r3($pcs), 'carat' => $carat, 'weight' => $weight, 'cost' => $cost, 'full' => $ratio >= 0.9999];
    }

    public function move(array &$p, int $dir, array $q, array $o): void
    {
        $v = $this->v;
        $newStatus = array_key_exists('status', $o) ? $o['status'] : $p['status'];
        $newBranch = array_key_exists('branch_id', $o) ? $o['branch_id'] : $p['branch_id'];
        $newConsignee = array_key_exists('consignee_id', $o) ? $o['consignee_id'] : $p['consignee_id'];
        Db::insert('stock_movements', [
            'product_id' => $p['id'], 'voucher_id' => $v['id'] ?? null, 'voucher_type' => $v['voucher_type'] ?? ($o['voucher_type'] ?? null), 'voucher_no' => $v['voucher_no'] ?? ($o['voucher_no'] ?? null),
            'line_id' => $o['line_id'] ?? null, 'job_card_id' => $o['job_card_id'] ?? null, 'move_date' => $o['date'] ?? $v['voucher_date'], 'fy_id' => $o['fy_id'] ?? $v['fy_id'],
            'branch_id' => $o['move_branch_id'] ?? ($p['branch_id'] ?: ($v['branch_id'] ?? null)), 'location_id' => $o['location_id'] ?? $p['location_id'], 'party_id' => $o['party_id'] ?? ($v['party_id'] ?? null),
            'direction' => $dir, 'pcs' => $q['pcs'] ?? 0, 'weight' => $q['weight'] ?? 0, 'carat' => $q['carat'] ?? 0, 'cost' => $q['cost'] ?? 0, 'amount' => $o['amount'] ?? 0,
            'status_after' => $newStatus, 'prev_status' => $p['status'], 'prev_branch_id' => $p['branch_id'], 'prev_consignee_id' => $p['consignee_id'],
            'movement_type' => $o['type'] ?? null, 'remarks' => $o['remarks'] ?? null,
        ]);
        $upd = array_merge(['status' => $newStatus, 'branch_id' => $newBranch, 'consignee_id' => $newConsignee], $o['productUpdate'] ?? []);
        Db::update('products', $upd, 'id=?', [$p['id']]);
        $p = array_merge($p, $upd);
    }
}
