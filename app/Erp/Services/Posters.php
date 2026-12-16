<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Ledger;

/** Posting rules per voucher category (port of POSTERS in main/services/vouchers.js). */
class Posters
{
    private static function mm(array $l, array $extra): array
    {
        return array_merge(['line_id' => $l['id'], 'metal_type_id' => $l['metal_type_id'], 'purity_id' => $l['purity_id'], 'purity' => $l['purity'], 'metal_form' => $l['metal_form'],
            'gross_wt' => $l['gross_wt'], 'pure_wt' => $l['pure_wt']], $extra);
    }

    public static function post_sales(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        foreach ($P->lines as $l) {
            $tx = $P->base($l['taxable']);
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                if ($p['ownership'] === 'consignment_in') {
                    throw new AppError("Code {$p['code']} is held on consignment from a supplier. Record the purchase (PUR) before selling.");
                }
                $d = $P->div($p['division_code']);
                if ($p['status'] === 'consignment') {
                    if ((int) $p['consignee_id'] !== (int) $v['party_id']) {
                        $sw->warn("Code {$p['code']} is on consignment with another party");
                    }
                    $cm = Db::one("SELECT cost FROM stock_movements WHERE product_id=? AND movement_type='consignment_out' AND reversed=0 ORDER BY id DESC LIMIT 1", [$p['id']]);
                    $cost = $cm ? (float) $cm['cost'] : (float) $p['cost'];
                    $sw->move($p, 0, ['pcs' => 0, 'cost' => 0], ['status' => 'sold', 'consignee_id' => null, 'type' => 'consignment_sale', 'line_id' => $l['id'], 'amount' => $tx]);
                    $gl->cr(Core::acc('CONSIGN_STOCK'), $cost, ['narration' => $p['code']]);
                } else {
                    $sw->check($p, ['available', 'reserved'], $v['branch_id']);
                    $q = $sw->outQty($p, $l);
                    $cost = $q['cost'];
                    $sw->move($p, -1, $q, ['status' => $q['full'] ? 'sold' : ($p['status'] === 'reserved' ? 'reserved' : 'available'), 'type' => 'sale', 'line_id' => $l['id'], 'amount' => $tx, 'move_branch_id' => $v['branch_id']]);
                    $gl->cr($d['inventory_account_id'], $cost, ['narration' => $p['code']]);
                }
                $gl->dr($d['cogs_account_id'], $cost, ['narration' => $p['code']]);
                $gl->cr($d['sales_account_id'], $tx, ['narration' => $p['code']]);
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $avg = Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']);
                $cost = Core::r2($l['pure_wt'] * $avg);
                $split = PostingContext::metalSplit($l);
                $gl->cr($m['sales_account_id'], $P->base($split['metal']), ['narration' => 'Metal sale']);
                $gl->cr(Core::acc('MAKING_INCOME'), $P->base($split['making']), ['narration' => 'Making charges']);
                $gl->dr($m['cogs_account_id'], $cost);
                if (! empty($l['extra']['from_consignment'])) {
                    $gl->cr(Core::acc('CONSIGN_STOCK'), $cost);
                } else {
                    $bal = Ledger::metalBalance($l['metal_type_id'], $l['purity_id'], $v['branch_id']);
                    if ($bal['gross'] - $l['gross_wt'] < -0.0005) {
                        $sw->warn(sprintf('%s %s: stock %.3f g, issuing %.3f g - balance will be negative', $m['name'], $l['purity'], $bal['gross'], $l['gross_wt']));
                    }
                    Ledger::metalMove($v, self::mm($l, ['direction' => -1, 'rate' => $avg, 'value' => $cost, 'type' => 'sale']));
                    $gl->cr($m['inventory_account_id'], $cost, ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt']]);
                }
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'service') {
                $s = $l['service_id'] ? Db::one('SELECT * FROM services WHERE id=?', [$l['service_id']]) : null;
                $gl->cr(($s['income_account_id'] ?? null) ?: Core::acc('SALES_X'), $tx, ['narration' => $l['description']]);
            }
        }
        $gl->cr(Core::acc('OUTPUT_VAT'), $P->base($v['vat_total']), ['narration' => 'Output VAT']);
        $gl->cr(Core::acc('ROUND_OFF'), $P->base($v['round_off']));
        $gl->dr($P->partyAcc, $P->base($v['net_total']), $P->po);
        $paid = $P->settlePayments(1);
        if ($P->party && $P->party['is_walkin'] && $P->base($v['net_total']) - $paid > 0.01) {
            throw new AppError(sprintf('Balance of %.2f is unpaid. Select a customer account for credit / partial-payment sales.', $P->base($v['net_total']) - $paid));
        }
    }

    public static function post_sales_return(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        foreach ($P->lines as $l) {
            $src = $l['source_line_id'] ? Db::one('SELECT * FROM voucher_lines WHERE id=? FOR UPDATE', [$l['source_line_id']]) : null;
            $tx = $P->base($l['taxable']);
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                if ($p['status'] !== 'sold' && ! ($p['status'] === 'available' && $p['bal']['pcs'] < $p['pcs'])) {
                    $sw->warn("Code {$p['code']}: not in sold status ({$p['status']})");
                }
                $pcs = (float) $l['pcs'] ?: ($src ? $src['pcs'] - $src['returned_pcs'] : 1) ?: 1;
                if ($src) {
                    $avail = ((float) $src['pcs'] ?: 1) - $src['returned_pcs'];
                    if ($pcs > $avail + 0.0001 && ! Core::hasPerm($P->ctx, 'sales.return_excess')) {
                        throw new AppError("Return of {$p['code']} exceeds the original sale. Authorization required.");
                    }
                    Db::exec('UPDATE voucher_lines SET returned_pcs=returned_pcs+? WHERE id=?', [$pcs, $src['id']]);
                }
                $cost = $src ? Core::r2($src['cost'] * ($src['pcs'] ? $pcs / $src['pcs'] : 1)) : (float) $p['cost'];
                $d = $P->div($p['division_code']);
                $sw->move($p, 1, ['pcs' => $pcs, 'carat' => (float) $l['carat'] ?: ($src ? $src['carat'] : $p['carat_wt']), 'weight' => (float) $l['gross_wt'] ?: $p['gross_wt'], 'cost' => $cost],
                    ['status' => 'available', 'branch_id' => $v['branch_id'], 'move_branch_id' => $v['branch_id'], 'type' => 'sales_return', 'line_id' => $l['id'], 'amount' => $tx]);
                $gl->dr($d['sales_account_id'], $tx, ['narration' => 'Return '.$p['code']]);
                $gl->dr($d['inventory_account_id'], $cost);
                $gl->cr($d['cogs_account_id'], $cost);
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                if ($src) {
                    $avail = $src['gross_wt'] - $src['returned_wt'];
                    if ($l['gross_wt'] > $avail + 0.0005 && ! Core::hasPerm($P->ctx, 'sales.return_excess')) {
                        throw new AppError('Metal return exceeds the original sale. Authorization required.');
                    }
                    Db::exec('UPDATE voucher_lines SET returned_wt=returned_wt+? WHERE id=?', [$l['gross_wt'], $src['id']]);
                }
                $cost = $src && $src['gross_wt'] ? Core::r2($src['cost'] * $l['gross_wt'] / $src['gross_wt']) : Core::r2($l['pure_wt'] * Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']));
                $split = PostingContext::metalSplit($l);
                $gl->dr($m['sales_account_id'], $P->base($split['metal']));
                $gl->dr(Core::acc('MAKING_INCOME'), $P->base($split['making']));
                Ledger::metalMove($v, self::mm($l, ['direction' => 1, 'value' => $cost, 'type' => 'sales_return']));
                $gl->dr($m['inventory_account_id'], $cost, ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt']]);
                $gl->cr($m['cogs_account_id'], $cost);
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'service') {
                $s = $l['service_id'] ? Db::one('SELECT * FROM services WHERE id=?', [$l['service_id']]) : null;
                $gl->dr(($s['income_account_id'] ?? null) ?: Core::acc('SALES_X'), $tx);
            }
        }
        $gl->dr(Core::acc('OUTPUT_VAT'), $P->base($v['vat_total']), ['narration' => 'Output VAT reversal']);
        $gl->dr(Core::acc('ROUND_OFF'), $P->base($v['round_off']));
        $gl->cr($P->partyAcc, $P->base($v['net_total']), $P->po);
        $P->settlePayments(-1);
    }

    public static function post_purchase(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        foreach ($P->lines as $l) {
            $tx = $P->base($l['taxable']);
            $alloc = $P->base($l['extra']['alloc_charges'] ?? 0);
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                $d = $P->div($p['division_code']);
                $cost = Core::r2($tx + $alloc);
                $upd = ['cost' => $cost, 'supplier_id' => $v['party_id'], 'purchase_date' => $v['voucher_date'], 'purchase_invoice_no' => $v['supplier_invoice_no'] ?: $v['voucher_no'], 'ownership' => 'own',
                    'origin' => $v['voucher_type'] === 'IMP' ? 'imported' : 'purchased'];
                if ($v['voucher_type'] === 'SHP') {
                    $upd['item_condition'] = 'second_hand';
                }
                if ($p['ownership'] === 'consignment_in' && $p['status'] === 'available') {
                    $sw->move($p, 1, ['pcs' => 0, 'carat' => 0, 'weight' => 0, 'cost' => $cost], ['type' => 'consignment_purchase', 'line_id' => $l['id'], 'productUpdate' => $upd, 'amount' => $tx]);
                } else {
                    if ($p['status'] !== 'draft') {
                        throw new AppError("Code {$p['code']} already exists in stock (status {$p['status']}). Use a new product code.");
                    }
                    $sw->move($p, 1, ['pcs' => (float) $l['pcs'] ?: ($p['pcs'] ?: 1), 'carat' => (float) $l['carat'] ?: $p['carat_wt'], 'weight' => (float) $l['gross_wt'] ?: $p['gross_wt'], 'cost' => $cost],
                        ['status' => 'available', 'branch_id' => $v['branch_id'], 'move_branch_id' => $v['branch_id'], 'type' => 'purchase', 'line_id' => $l['id'], 'productUpdate' => $upd, 'amount' => $tx]);
                }
                $gl->dr($d['inventory_account_id'], $cost, ['narration' => $p['code']]);
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $value = Core::r2($tx + $alloc);
                Ledger::metalMove($v, self::mm($l, ['direction' => 1, 'rate' => $l['rate'], 'value' => $value, 'type' => 'purchase']));
                $gl->dr($m['inventory_account_id'], $value, ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt']]);
                Db::update('voucher_lines', ['cost' => $value], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'service') {
                $s = $l['service_id'] ? Db::one('SELECT * FROM services WHERE id=?', [$l['service_id']]) : null;
                $gl->dr(($s['expense_account_id'] ?? null) ?: Core::acc('GEN_EXPENSE'), $tx, ['narration' => $l['description']]);
            } elseif ($l['line_kind'] === 'charge') {
                $gl->cr($l['account_id'] ?: Core::acc('IMPORT_CHARGES'), $P->base($l['amount']), ['narration' => $l['description'] ?: 'Import charges']);
            }
        }
        $gl->dr(Core::acc('INPUT_VAT'), $P->base($v['vat_total']), ['narration' => 'Input VAT']);
        if ((float) $v['rcm_total']) {
            $gl->dr(Core::acc('INPUT_VAT_RCM'), $P->base($v['rcm_total']), ['narration' => 'RCM / Import VAT']);
            $gl->cr(Core::acc('OUTPUT_VAT_RCM'), $P->base($v['rcm_total']), ['narration' => 'RCM / Import VAT']);
        }
        $gl->dr(Core::acc('ROUND_OFF'), $P->base($v['round_off']));
        $gl->cr($P->partyAcc, $P->base($v['net_total']), $P->po);
        $P->settlePayments(-1);
    }

    public static function post_purchase_return(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        foreach ($P->lines as $l) {
            $tx = $P->base($l['taxable']);
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                $sw->check($p, ['available'], $v['branch_id']);
                $q = $sw->outQty($p, $l);
                $d = $P->div($p['division_code']);
                $sw->move($p, -1, $q, ['status' => $q['full'] ? 'returned' : $p['status'], 'type' => 'purchase_return', 'line_id' => $l['id'], 'amount' => $tx, 'move_branch_id' => $v['branch_id']]);
                $gl->cr($d['inventory_account_id'], $q['cost'], ['narration' => 'Return '.$p['code']]);
                $diff = Core::r2($tx - $q['cost']);
                if ($diff > 0) {
                    $gl->cr(Core::acc('STOCK_GAIN'), $diff);
                } else {
                    $gl->dr(Core::acc('STOCK_LOSS'), -$diff);
                }
                Db::update('voucher_lines', ['cost' => $q['cost']], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $bal = Ledger::metalBalance($l['metal_type_id'], $l['purity_id'], $v['branch_id']);
                if ($bal['gross'] - $l['gross_wt'] < -0.0005) {
                    $sw->warn("{$m['name']}: metal balance will be negative");
                }
                Ledger::metalMove($v, self::mm($l, ['direction' => -1, 'value' => $tx, 'type' => 'purchase_return']));
                $gl->cr($m['inventory_account_id'], $tx, ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt']]);
            } elseif ($l['line_kind'] === 'service') {
                $s = $l['service_id'] ? Db::one('SELECT * FROM services WHERE id=?', [$l['service_id']]) : null;
                $gl->cr(($s['expense_account_id'] ?? null) ?: Core::acc('GEN_EXPENSE'), $tx);
            }
        }
        $gl->cr(Core::acc('INPUT_VAT'), $P->base($v['vat_total']));
        if ((float) $v['rcm_total']) {
            $gl->cr(Core::acc('INPUT_VAT_RCM'), $P->base($v['rcm_total']));
            $gl->dr(Core::acc('OUTPUT_VAT_RCM'), $P->base($v['rcm_total']));
        }
        $gl->cr(Core::acc('ROUND_OFF'), $P->base($v['round_off']));
        $gl->dr($P->partyAcc, $P->base($v['net_total']), $P->po);
        $P->settlePayments(1);
    }

    public static function post_consignment_out(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        $cs = Core::acc('CONSIGN_STOCK');
        foreach ($P->lines as $l) {
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                $sw->check($p, ['available'], $v['branch_id']);
                $q = $sw->outQty($p, $l);
                $d = $P->div($p['division_code']);
                $sw->move($p, -1, $q, ['status' => 'consignment', 'consignee_id' => $v['party_id'], 'type' => 'consignment_out', 'line_id' => $l['id'], 'amount' => $P->base($l['taxable']), 'move_branch_id' => $v['branch_id']]);
                $gl->dr($cs, $q['cost'], ['narration' => 'Consignment '.$p['code']]);
                $gl->cr($d['inventory_account_id'], $q['cost']);
                Db::update('voucher_lines', ['cost' => $q['cost']], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $avg = Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']);
                $cost = Core::r2($l['pure_wt'] * $avg);
                $bal = Ledger::metalBalance($l['metal_type_id'], $l['purity_id'], $v['branch_id']);
                if ($bal['gross'] - $l['gross_wt'] < -0.0005) {
                    $sw->warn("{$m['name']}: metal balance will be negative");
                }
                Ledger::metalMove($v, self::mm($l, ['direction' => -1, 'value' => $cost, 'rate' => $avg, 'type' => 'consignment_out']));
                $gl->dr($cs, $cost);
                $gl->cr($m['inventory_account_id'], $cost, ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt']]);
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            }
        }
    }

    public static function post_consignment_return(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        $cs = Core::acc('CONSIGN_STOCK');
        foreach ($P->lines as $l) {
            $src = $l['source_line_id'] ? Db::one('SELECT * FROM voucher_lines WHERE id=?', [$l['source_line_id']]) : null;
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                if ($p['status'] !== 'consignment' || (int) $p['consignee_id'] !== (int) $v['party_id']) {
                    $sw->warn("Code {$p['code']} is not on consignment with this party");
                }
                $cm = Db::one("SELECT cost, pcs, carat, weight FROM stock_movements WHERE product_id=? AND movement_type='consignment_out' AND reversed=0 ORDER BY id DESC LIMIT 1", [$p['id']]);
                $cost = $cm ? (float) $cm['cost'] : (float) $p['cost'];
                $d = $P->div($p['division_code']);
                $sw->move($p, 1, ['pcs' => $cm['pcs'] ?? 1, 'carat' => $cm['carat'] ?? 0, 'weight' => $cm['weight'] ?? 0, 'cost' => $cost], ['status' => 'available', 'consignee_id' => null, 'branch_id' => $v['branch_id'], 'move_branch_id' => $v['branch_id'], 'type' => 'consignment_return', 'line_id' => $l['id']]);
                $gl->dr($d['inventory_account_id'], $cost);
                $gl->cr($cs, $cost);
                if ($src) {
                    Db::exec('UPDATE voucher_lines SET returned_pcs=returned_pcs+1 WHERE id=?', [$src['id']]);
                }
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $cost = $src && $src['gross_wt'] ? Core::r2($src['cost'] * $l['gross_wt'] / $src['gross_wt']) : Core::r2($l['pure_wt'] * Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']));
                Ledger::metalMove($v, self::mm($l, ['direction' => 1, 'value' => $cost, 'type' => 'consignment_return']));
                $gl->dr($m['inventory_account_id'], $cost, ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt']]);
                $gl->cr($cs, $cost);
                if ($src) {
                    Db::exec('UPDATE voucher_lines SET returned_wt=returned_wt+? WHERE id=?', [$l['gross_wt'], $src['id']]);
                }
            }
        }
    }

    public static function post_consignment_in(PostingContext $P): void
    {
        $v = $P->v;
        foreach ($P->lines as $l) {
            $p = Ledger::productState($l['product_id']);
            if ($p['status'] !== 'draft') {
                throw new AppError("Code {$p['code']} already exists in stock");
            }
            $P->sw->move($p, 1, ['pcs' => (float) $l['pcs'] ?: ($p['pcs'] ?: 1), 'carat' => (float) $l['carat'] ?: $p['carat_wt'], 'weight' => (float) $l['gross_wt'] ?: $p['gross_wt'], 'cost' => 0],
                ['status' => 'available', 'branch_id' => $v['branch_id'], 'move_branch_id' => $v['branch_id'], 'type' => 'consignment_in', 'line_id' => $l['id'], 'amount' => $P->base($l['taxable']),
                    'productUpdate' => ['ownership' => 'consignment_in', 'origin' => 'consignment_in', 'supplier_id' => $v['party_id'], 'purchase_date' => $v['voucher_date'], 'purchase_invoice_no' => $v['supplier_invoice_no'] ?: $v['voucher_no']]]);
        }
    }

    public static function post_consignment_in_return(PostingContext $P): void
    {
        foreach ($P->lines as $l) {
            $p = Ledger::productState($l['product_id']);
            if ($p['ownership'] !== 'consignment_in') {
                throw new AppError("Code {$p['code']} is not a consignment-in item (already purchased)");
            }
            $P->sw->check($p, ['available'], $P->v['branch_id']);
            $P->sw->move($p, -1, ['pcs' => $p['bal']['pcs'], 'carat' => $p['bal']['carat'], 'weight' => $p['bal']['weight'], 'cost' => 0], ['status' => 'returned', 'type' => 'consignment_in_return', 'line_id' => $l['id'], 'move_branch_id' => $P->v['branch_id']]);
        }
    }

    public static function post_proforma(PostingContext $P): void
    { /* no stock, revenue, VAT or receivable until converted */
    }

    public static function post_transfer_out(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        $transit = Core::acc('TRANSIT');
        foreach ($P->lines as $l) {
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                $sw->check($p, ['available'], $v['branch_id']);
                $q = ['pcs' => $p['bal']['pcs'], 'carat' => $p['bal']['carat'], 'weight' => $p['bal']['weight'], 'cost' => $p['bal']['cost']];
                $d = $P->div($p['division_code']);
                $sw->move($p, -1, $q, ['status' => 'in_transit', 'type' => 'transfer_out', 'line_id' => $l['id'], 'move_branch_id' => $v['branch_id']]);
                $gl->cr($d['inventory_account_id'], $q['cost'], ['narration' => $p['code']]);
                $gl->dr($transit, $q['cost']);
                Db::update('voucher_lines', ['cost' => $q['cost'], 'pcs' => $q['pcs'], 'carat' => $q['carat']], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $avg = Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']);
                $cost = Core::r2($l['pure_wt'] * $avg);
                $bal = Ledger::metalBalance($l['metal_type_id'], $l['purity_id'], $v['branch_id']);
                if ($bal['gross'] - $l['gross_wt'] < -0.0005) {
                    $sw->warn("{$m['name']}: metal balance at sending branch will be negative");
                }
                Ledger::metalMove($v, self::mm($l, ['direction' => -1, 'value' => $cost, 'rate' => $avg, 'type' => 'transfer_out', 'party_id' => null]));
                $gl->cr($m['inventory_account_id'], $cost, ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt']]);
                $gl->dr($transit, $cost);
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            }
        }
        $P->headerUpdate = ['transfer_status' => 'in_transit'];
    }

    public static function post_transfer_return(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        Core::assert($v['to_branch_id'], 'Original branch missing');
        $ib = Core::acc('INTERBRANCH');
        foreach ($P->lines as $l) {
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                $sw->check($p, ['available'], $v['branch_id']);
                $d = $P->div($p['division_code']);
                $q = ['pcs' => $p['bal']['pcs'], 'carat' => $p['bal']['carat'], 'weight' => $p['bal']['weight'], 'cost' => $p['bal']['cost']];
                $sw->move($p, -1, $q, ['type' => 'transfer_return_out', 'line_id' => $l['id'], 'move_branch_id' => $v['branch_id']]);
                $sw->move($p, 1, $q, ['status' => 'available', 'branch_id' => $v['to_branch_id'], 'move_branch_id' => $v['to_branch_id'], 'type' => 'transfer_return_in', 'line_id' => $l['id']]);
                $gl->cr($d['inventory_account_id'], $q['cost'], ['branch_id' => $v['branch_id']]);
                $gl->dr($ib, $q['cost'], ['branch_id' => $v['branch_id']]);
                $gl->dr($d['inventory_account_id'], $q['cost'], ['branch_id' => $v['to_branch_id']]);
                $gl->cr($ib, $q['cost'], ['branch_id' => $v['to_branch_id']]);
                Db::update('voucher_lines', ['cost' => $q['cost']], 'id=?', [$l['id']]);
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $avg = Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']);
                $cost = Core::r2($l['pure_wt'] * $avg);
                Ledger::metalMove($v, self::mm($l, ['direction' => -1, 'value' => $cost, 'rate' => $avg, 'party_id' => null, 'type' => 'transfer_return_out']));
                Ledger::metalMove($v, self::mm($l, ['direction' => 1, 'value' => $cost, 'rate' => $avg, 'party_id' => null, 'branch_id' => $v['to_branch_id'], 'type' => 'transfer_return_in']));
                $gl->cr($m['inventory_account_id'], $cost, ['branch_id' => $v['branch_id'], 'metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt']]);
                $gl->dr($ib, $cost, ['branch_id' => $v['branch_id']]);
                $gl->dr($m['inventory_account_id'], $cost, ['branch_id' => $v['to_branch_id'], 'metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt']]);
                $gl->cr($ib, $cost, ['branch_id' => $v['to_branch_id']]);
            }
        }
    }

    private static function moneyDocument(PostingContext $P, string $dir): void
    {
        $v = $P->v;
        $gl = $P->gl;
        Core::assert(count($P->payments) > 0, $dir === 'in' ? 'Enter at least one payment / receipt method' : 'Enter at least one payment method');
        $total = 0;
        foreach ($P->payments as $p) {
            $a = $P->paymentAccount($p);
            if ($dir === 'in') {
                $P->debitReceived($a, $p, $p['cheque_no'] ? 'Chq '.$p['cheque_no'] : null);
            } else {
                $gl->cr($a, $p['base_amount'], ['narration' => $p['cheque_no'] ? 'Chq '.$p['cheque_no'] : null]);
            }
            $total += (float) $p['base_amount'];
            if ($p['kind'] === 'pdc') {
                $pdcId = Db::insert('pdcs', ['voucher_id' => $v['id'], 'direction' => $dir === 'in' ? 'receipt' : 'issue', 'party_id' => $v['party_id'], 'branch_id' => $v['branch_id'], 'cheque_no' => $p['cheque_no'],
                    'cheque_date' => $p['cheque_date'] ?: $v['voucher_date'], 'bank_name' => $p['bank_name'], 'amount' => $p['base_amount']]);
                Db::update('voucher_payments', ['pdc_id' => $pdcId], 'id=?', [$p['id']]);
            }
        }
        if ($P->lines) {
            foreach ($P->lines as $l) {
                $o = ['narration' => $l['description'], 'party_id' => PostingContext::partyOfAccount($l['account_id']), 'cost_centre_id' => $l['cost_centre_id']];
                if ($dir === 'in') {
                    $gl->cr($l['account_id'], $P->base($l['amount']), $o);
                } else {
                    $gl->dr($l['account_id'], $P->base($l['taxable']), $o);
                    $gl->dr(Core::acc('INPUT_VAT'), $P->base($l['vat_amount']), ['narration' => 'Input VAT']);
                }
            }
        } else {
            Core::assert($v['party_id'], 'Select a party or enter account lines');
            if ($dir === 'in') {
                $gl->cr($P->partyAcc, Core::r2($total), $P->po);
            } else {
                $gl->dr($P->partyAcc, Core::r2($total), $P->po);
            }
        }
    }

    public static function post_receipt(PostingContext $P): void
    {
        self::moneyDocument($P, 'in');
    }

    public static function post_payment(PostingContext $P): void
    {
        self::moneyDocument($P, 'out');
    }

    public static function post_journal(PostingContext $P): void
    {
        foreach ($P->lines as $l) {
            $P->gl->add($l['account_id'], $P->base($l['debit']), $P->base($l['credit']), ['narration' => $l['description'], 'party_id' => PostingContext::partyOfAccount($l['account_id']), 'cost_centre_id' => $l['cost_centre_id']]);
        }
    }

    public static function post_opening(PostingContext $P): void
    {
        $dr = 0;
        $cr = 0;
        foreach ($P->lines as $l) {
            $P->gl->add($l['account_id'], $P->base($l['debit']), $P->base($l['credit']), ['narration' => $l['description'] ?: 'Opening balance', 'party_id' => PostingContext::partyOfAccount($l['account_id']),
                'metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['extra']['metal_debit'] ?? 0, 'metal_credit' => $l['extra']['metal_credit'] ?? 0]);
            $dr += $P->base($l['debit']);
            $cr += $P->base($l['credit']);
        }
        $diff = Core::r2($dr - $cr);
        if (abs($diff) > 0.005) {
            $oe = Core::acc('OPENING_EQUITY');
            if ($diff > 0) {
                $P->gl->cr($oe, $diff, ['narration' => 'Opening balance offset']);
            } else {
                $P->gl->dr($oe, -$diff, ['narration' => 'Opening balance offset']);
            }
        }
    }

    private static function note(PostingContext $P, string $kind): void
    {
        $isSupplier = $P->party && $P->party['party_type'] === 'supplier';
        $vatAcc = Core::acc($isSupplier ? 'INPUT_VAT' : 'OUTPUT_VAT');
        $total = 0;
        foreach ($P->lines as $l) {
            if ($kind === 'credit') {
                $P->gl->dr($l['account_id'], $P->base($l['taxable']), ['narration' => $l['description']]);
                $P->gl->dr($vatAcc, $P->base($l['vat_amount']));
            } else {
                $P->gl->cr($l['account_id'], $P->base($l['taxable']), ['narration' => $l['description']]);
                $P->gl->cr($vatAcc, $P->base($l['vat_amount']));
            }
            $total += $P->base($l['total']);
        }
        if ($kind === 'credit') {
            $P->gl->cr($P->partyAcc, Core::r2($total), $P->po);
        } else {
            $P->gl->dr($P->partyAcc, Core::r2($total), $P->po);
        }
    }

    public static function post_credit_note(PostingContext $P): void
    {
        self::note($P, 'credit');
    }

    public static function post_debit_note(PostingContext $P): void
    {
        self::note($P, 'debit');
    }

    public static function post_metal_receipt(PostingContext $P): void
    {
        $v = $P->v;
        foreach ($P->lines as $l) {
            $m = $P->metal($l['metal_type_id']);
            $value = $P->base($l['taxable']);
            Ledger::metalMove($v, self::mm($l, ['direction' => 1, 'rate' => $l['rate'], 'value' => $value, 'type' => 'metal_receipt', 'remarks' => $v['extra']['purpose'] ?? null]));
            $P->gl->dr($m['inventory_account_id'], $value, ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt'], 'narration' => "{$m['name']} {$l['gross_wt']}g @{$l['purity']}"]);
            $P->gl->cr($P->partyAcc, $value, $P->po + ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt'], 'narration' => "{$m['name']} received {$l['pure_wt']} g pure"]);
        }
    }

    public static function post_metal_payment(PostingContext $P): void
    {
        $v = $P->v;
        foreach ($P->lines as $l) {
            $m = $P->metal($l['metal_type_id']);
            $bal = Ledger::metalBalance($l['metal_type_id'], $l['purity_id'], $v['branch_id']);
            if ($bal['gross'] - $l['gross_wt'] < -0.0005) {
                $P->sw->warn(sprintf('%s %s: stock %.3f g, issuing %.3f g', $m['name'], $l['purity'], $bal['gross'], $l['gross_wt']));
            }
            $value = $P->base($l['taxable']);
            Ledger::metalMove($v, self::mm($l, ['direction' => -1, 'rate' => $l['rate'], 'value' => $value, 'type' => 'metal_payment']));
            $P->gl->cr($m['inventory_account_id'], $value, ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt'], 'narration' => "{$m['name']} {$l['gross_wt']}g @{$l['purity']}"]);
            $P->gl->dr($P->partyAcc, $value, $P->po + ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt'], 'narration' => "{$m['name']} issued {$l['pure_wt']} g pure"]);
        }
    }

    private static function fixing(PostingContext $P, string $kind): void
    {
        $v = $P->v;
        $gl = $P->gl;
        foreach ($P->lines as $l) {
            $m = $P->metal($l['metal_type_id']);
            $w = Core::r3($l['pure_wt']);
            $bal = Vouchers::partyMetalBalance($v['party_id'], $l['metal_type_id']);
            $unfixed = $kind === 'purchase' ? -$bal : $bal;
            if ($w > $unfixed + 0.0005 && ! Core::hasPerm($P->ctx, 'approve.vouchers')) {
                throw new AppError(sprintf('Fixing %.3f g exceeds the unfixed %s balance of %.3f g for this party. Authorization required.', $w, $m['name'], max(0, $unfixed)), 'FIXING_EXCEEDS');
            }
            $tx = $P->base($l['taxable']);
            if ($kind === 'purchase') {
                $gl->dr($P->partyAcc, 0, $P->po + ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $w, 'narration' => "{$m['name']} fixed $w g @ {$l['rate']}"]);
                $gl->dr($m['inventory_account_id'], $tx, ['narration' => "Fixing $w g @ {$l['rate']}"]);
                Ledger::metalMove($v, ['line_id' => $l['id'], 'metal_type_id' => $l['metal_type_id'], 'purity' => 1000, 'direction' => 1, 'gross_wt' => 0, 'pure_wt' => 0, 'rate' => $l['rate'], 'value' => $tx, 'type' => 'fixing_purchase', 'metal_form' => 'bullion']);
            } else {
                $gl->cr($P->partyAcc, 0, $P->po + ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $w, 'narration' => "{$m['name']} fixed $w g @ {$l['rate']}"]);
                $gl->cr($m['sales_account_id'], $tx, ['narration' => "Fixing $w g @ {$l['rate']}"]);
                $avg = Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']);
                $cost = Core::r2($w * $avg);
                $gl->dr($m['cogs_account_id'], $cost);
                $gl->cr($m['inventory_account_id'], $cost);
                Ledger::metalMove($v, ['line_id' => $l['id'], 'metal_type_id' => $l['metal_type_id'], 'purity' => 1000, 'direction' => -1, 'gross_wt' => 0, 'pure_wt' => 0, 'rate' => $avg, 'value' => $cost, 'type' => 'fixing_sale', 'metal_form' => 'bullion']);
                Db::update('voucher_lines', ['cost' => $cost], 'id=?', [$l['id']]);
            }
            Db::insert('fixings', ['voucher_id' => $v['id'], 'fix_type' => $kind, 'party_id' => $v['party_id'], 'metal_type_id' => $l['metal_type_id'], 'fixed_wt' => $w, 'rate' => $l['rate'], 'amount' => $tx,
                'currency' => $v['currency'], 'related_voucher_id' => $v['linked_voucher_id']]);
        }
        if ($kind === 'purchase') {
            $gl->dr(Core::acc('INPUT_VAT'), $P->base($v['vat_total']));
            if ((float) $v['rcm_total']) {
                $gl->dr(Core::acc('INPUT_VAT_RCM'), $P->base($v['rcm_total']));
                $gl->cr(Core::acc('OUTPUT_VAT_RCM'), $P->base($v['rcm_total']));
            }
            $gl->cr($P->partyAcc, $P->base($v['net_total']), $P->po);
        } else {
            $gl->cr(Core::acc('OUTPUT_VAT'), $P->base($v['vat_total']));
            $gl->dr($P->partyAcc, $P->base($v['net_total']), $P->po);
        }
    }

    public static function post_fixing_purchase(PostingContext $P): void
    {
        self::fixing($P, 'purchase');
    }

    public static function post_fixing_sale(PostingContext $P): void
    {
        self::fixing($P, 'sale');
    }

    public static function post_adjustment(PostingContext $P): void
    {
        $v = $P->v;
        $gl = $P->gl;
        $sw = $P->sw;
        $loss = Core::acc('STOCK_LOSS');
        $gain = Core::acc('STOCK_GAIN');
        foreach ($P->lines as $l) {
            $action = $l['extra']['adjust'] ?? 'write_off';
            if ($l['line_kind'] === 'product') {
                $p = Ledger::productState($l['product_id']);
                $d = $P->div($p['division_code']);
                if ($action === 'damaged') {
                    $sw->move($p, 0, [], ['status' => 'damaged', 'type' => 'adjust_damaged', 'line_id' => $l['id']]);
                } elseif ($action === 'restore') {
                    $sw->move($p, 0, [], ['status' => 'available', 'type' => 'adjust_restore', 'line_id' => $l['id']]);
                } elseif ($action === 'location') {
                    $sw->move($p, 0, [], ['type' => 'location_change', 'line_id' => $l['id'], 'productUpdate' => ['location_id' => $l['extra']['location_id'] ?? null]]);
                } elseif ($action === 'found') {
                    $cost = (float) $l['taxable'] ?: (float) $p['cost'];
                    $sw->move($p, 1, ['pcs' => (float) $l['pcs'] ?: 1, 'carat' => $l['carat'], 'weight' => $l['gross_wt'], 'cost' => $cost], ['status' => 'available', 'branch_id' => $v['branch_id'], 'move_branch_id' => $v['branch_id'], 'type' => 'adjust_in', 'line_id' => $l['id']]);
                    $gl->dr($d['inventory_account_id'], $cost);
                    $gl->cr($gain, $cost);
                } else {
                    $sw->check($p, ['available', 'damaged'], $v['branch_id']);
                    $q = $sw->outQty($p, $l);
                    $sw->move($p, -1, $q, ['status' => $q['full'] ? 'damaged' : $p['status'], 'type' => 'adjust_out', 'line_id' => $l['id'], 'move_branch_id' => $v['branch_id']]);
                    $gl->cr($d['inventory_account_id'], $q['cost']);
                    $gl->dr($loss, $q['cost'], ['narration' => 'Write-off '.$p['code']]);
                    Db::update('voucher_lines', ['cost' => $q['cost']], 'id=?', [$l['id']]);
                }
            } elseif ($l['line_kind'] === 'metal') {
                $m = $P->metal($l['metal_type_id']);
                $avg = Ledger::metalAvgCost($l['metal_type_id'], $v['branch_id'], $v['voucher_date']);
                $value = (float) $l['taxable'] ? $P->base($l['taxable']) : Core::r2($l['pure_wt'] * $avg);
                $dir = in_array($action, ['gain', 'found']) ? 1 : -1;
                if ($dir < 0) {
                    $bal = Ledger::metalBalance($l['metal_type_id'], $l['purity_id'], $v['branch_id']);
                    if ($bal['gross'] - $l['gross_wt'] < -0.0005) {
                        $sw->warn("{$m['name']}: balance will be negative");
                    }
                }
                Ledger::metalMove($v, self::mm($l, ['direction' => $dir, 'value' => $value, 'type' => $dir > 0 ? 'adjust_in' : 'adjust_out', 'party_id' => null]));
                if ($dir > 0) {
                    $gl->dr($m['inventory_account_id'], $value, ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt']]);
                    $gl->cr($gain, $value);
                } else {
                    $gl->cr($m['inventory_account_id'], $value, ['metal_type_id' => $l['metal_type_id'], 'metal_credit' => $l['pure_wt']]);
                    $gl->dr($loss, $value);
                }
            }
        }
    }

    public static function post_opening_metal(PostingContext $P): void
    {
        $oe = Core::acc('OPENING_EQUITY');
        foreach ($P->lines as $l) {
            $m = $P->metal($l['metal_type_id']);
            $value = $P->base($l['taxable']);
            Ledger::metalMove($P->v, self::mm($l, ['direction' => 1, 'rate' => $l['rate'], 'value' => $value, 'type' => 'opening', 'party_id' => null]));
            $P->gl->dr($m['inventory_account_id'], $value, ['metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt'], 'narration' => 'Opening metal']);
            $P->gl->cr($oe, $value, ['narration' => 'Opening metal']);
        }
    }

    public static function post_opening_stock(PostingContext $P): void
    {
        $v = $P->v;
        $oe = Core::acc('OPENING_EQUITY');
        foreach ($P->lines as $l) {
            $p = Ledger::productState($l['product_id']);
            if ($p['status'] !== 'draft') {
                throw new AppError("Code {$p['code']} is already in stock");
            }
            $cost = $P->base($l['taxable']) ?: (float) $p['cost'];
            $d = $P->div($p['division_code']);
            $P->sw->move($p, 1, ['pcs' => (float) $l['pcs'] ?: ($p['pcs'] ?: 1), 'carat' => (float) $l['carat'] ?: $p['carat_wt'], 'weight' => (float) $l['gross_wt'] ?: $p['gross_wt'], 'cost' => $cost],
                ['status' => 'available', 'branch_id' => $v['branch_id'], 'move_branch_id' => $v['branch_id'], 'type' => 'opening', 'line_id' => $l['id'], 'productUpdate' => ['cost' => $cost, 'origin' => $p['origin'] === 'manufactured' ? 'manufactured' : 'opening']]);
            $P->gl->dr($d['inventory_account_id'], $cost, ['narration' => 'Opening '.$p['code']]);
            $P->gl->cr($oe, $cost);
        }
    }
}
