<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Approval;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Gl;
use App\Erp\Ledger;
use App\Erp\Permissions;
use App\Erp\StockWriter;
use App\Erp\TaxEngine;

/** Unified voucher engine (port of main/services/vouchers.js). Same tables & posting rules as the desktop app. */
class Vouchers
{
    const NO_TAX = ['consignment_out', 'consignment_return', 'consignment_in', 'consignment_in_return', 'transfer_out', 'transfer_in', 'transfer_return',
        'metal_receipt', 'metal_payment', 'adjustment', 'opening_metal', 'opening_stock', 'journal', 'opening', 'receipt', 'manufacturing', 'dismantle', 'pdc', 'closing'];

    const ACCOUNT_CATS = ['receipt', 'payment', 'journal', 'opening', 'credit_note', 'debit_note', 'pdc', 'closing'];

    const LINE_COLS = ['line_kind', 'product_id', 'division_code', 'metal_type_id', 'purity_id', 'purity', 'metal_form', 'service_id', 'account_id', 'description', 'pcs', 'gross_wt', 'net_wt',
        'pure_wt', 'stone_wt', 'carat', 'rate_basis', 'rate', 'metal_amount', 'making_rate', 'making_amount', 'amount', 'discount', 'taxable', 'tax_code', 'tax_kind', 'vat_rate', 'vat_amount',
        'rcm_amount', 'tax_overridden', 'total', 'debit', 'credit', 'cost_centre_id', 'source_line_id', 'remarks', 'extra'];

    public static function permOf(array $vt, string $action): string
    {
        return (Permissions::CATEGORY_PERM[$vt['category']] ?? 'accounting').'.'.$action;
    }

    public static function getType(string $code): array
    {
        $vt = Db::one('SELECT * FROM voucher_types WHERE code=?', [$code]);
        if (! $vt) {
            throw new AppError("Unknown voucher type $code");
        }

        return $vt;
    }

    private static function taxData(): array
    {
        return ['categories' => Db::query('SELECT * FROM tax_categories'), 'rules' => Db::query('SELECT * FROM tax_rules WHERE is_active=1')];
    }

    private static function n($a, $k): float
    {
        return isset($a[$k]) && is_numeric($a[$k]) ? (float) $a[$k] : 0.0;
    }

    // ------------------------------------------------------------ compute
    public static function compute(array $ctx, array $vt, array $h, array $lines): array
    {
        $s = Core::settings();
        $tax = self::taxData();
        $party = ! empty($h['party_id']) ? Db::one('SELECT * FROM parties WHERE id=?', [$h['party_id']]) : null;
        $registered = $party ? (bool) $party['vat_registered'] : ! empty($h['party_registered']);
        $foreign = $party ? (bool) $party['is_foreign'] : false;
        $out = [];
        $tot = ['gross_total' => 0, 'discount_total' => 0, 'taxable_total' => 0, 'vat_total' => 0, 'rcm_total' => 0, 'exempt_total' => 0, 'zero_total' => 0, 'charges_total' => 0, 'net_total' => 0, 'metal_weight' => 0];
        foreach ($lines as $raw) {
            $l = $raw;
            $kind = $l['line_kind'] ?? '';
            if ($kind === 'charge') {
                $l['amount'] = Core::r2(self::n($l, 'amount'));
                $l['taxable'] = 0;
                $l['total'] = $l['amount'];
                $tot['charges_total'] += $l['amount'];
                $out[] = $l;

                continue;
            }
            if ($kind === 'account') {
                if (in_array($vt['category'], ['journal', 'opening'])) {
                    $l['debit'] = Core::r2(self::n($l, 'debit'));
                    $l['credit'] = Core::r2(self::n($l, 'credit'));
                    $l['amount'] = Core::r2($l['debit'] ?: $l['credit']);
                } else {
                    $l['amount'] = Core::r2(self::n($l, 'amount'));
                    $l['taxable'] = $l['amount'];
                    $l['vat_amount'] = 0;
                    if (! empty($l['tax_code'])) {
                        $cat = null;
                        foreach ($tax['categories'] as $c) {
                            if ($c['code'] === $l['tax_code']) {
                                $cat = $c;
                                break;
                            }
                        }
                        if ($cat) {
                            $l['tax_kind'] = $cat['kind'];
                            $l['vat_rate'] = $cat['rate'];
                            if ($cat['kind'] === 'standard') {
                                $l['vat_amount'] = Core::r2($l['taxable'] * $cat['rate'] / 100);
                            }
                        }
                    }
                    $l['total'] = Core::r2($l['taxable'] + $l['vat_amount']);
                    $tot['taxable_total'] += $l['taxable'];
                    $tot['vat_total'] += $l['vat_amount'];
                    $tot['net_total'] += $l['total'];
                }
                $out[] = $l;

                continue;
            }
            $division = $l['division_code'] ?? null;
            if ($kind === 'product' && ! empty($l['product_id'])) {
                $p = Db::one('SELECT division_code, is_object_of_art FROM products WHERE id=?', [$l['product_id']]);
                if (! $p) {
                    throw new AppError('Product not found on line '.($l['line_no'] ?? ''));
                }
                $division = $p['is_object_of_art'] ? 'A' : $p['division_code'];
                $l['division_code'] = $p['division_code'];
            }
            if ($kind === 'service') {
                $division = 'X';
            }
            $cat = null;
            $tctx = ['scope' => $vt['tax_scope'], 'date' => $h['voucher_date'], 'line_kind' => $kind, 'division' => $division, 'metal_form' => $l['metal_form'] ?? null,
                'purity' => TaxEngine::normPurity($l['purity'] ?? 0), 'party_registered' => $registered, 'party_foreign' => $foreign];
            if (! in_array($vt['category'], self::NO_TAX) && $vt['tax_scope'] !== 'none') {
                $src = ! empty($l['source_line_id']) && $vt['is_return'] ? Db::one('SELECT tax_code FROM voucher_lines WHERE id=?', [$l['source_line_id']]) : null;
                if ($src && $src['tax_code'] && empty($l['tax_overridden'])) {
                    $cat = TaxEngine::findCategory($tax['categories'], $src['tax_code'], $h['voucher_date']);
                } elseif (! empty($l['tax_overridden']) && ! empty($l['tax_code'])) {
                    if (! Core::hasPerm($ctx, 'tax.override')) {
                        throw new AppError('You are not permitted to override VAT treatment', 'FORBIDDEN');
                    }
                    if (empty($l['override_reason'])) {
                        throw new AppError('A reason is required for VAT override on line '.($l['line_no'] ?? ''));
                    }
                    $cat = TaxEngine::findCategory($tax['categories'], $l['tax_code'], $h['voucher_date']);
                    $l['original_tax_code'] = TaxEngine::resolve($tax['rules'], $tax['categories'], $tctx)['category']['code'];
                } else {
                    $cat = TaxEngine::resolve($tax['rules'], $tax['categories'], $tctx)['category'];
                    $l['tax_overridden'] = 0;
                }
            }
            $c = TaxEngine::computeLine($l, $cat, ['stdRate' => (float) ($s['std_vat_rate'] ?? 5), 'rcmMakingStandard' => ($s['rcm_making_standard'] ?? '1') === '1',
                'discountOnMakingOnly' => ($s['discount_on_making_only'] ?? '0') === '1']);
            if (! $cat) {
                $c['tax_code'] = null;
                $c['tax_kind'] = null;
                $c['vat_rate'] = 0;
                $c['vat_amount'] = 0;
                $c['rcm_amount'] = 0;
                $c['total'] = $c['taxable'];
            }
            $tot['gross_total'] += $c['amount'];
            $tot['discount_total'] += $c['discount'];
            $tot['taxable_total'] += $c['taxable'];
            $tot['vat_total'] += $c['vat_amount'];
            $tot['rcm_total'] += $c['rcm_amount'];
            if (($c['tax_kind'] ?? null) === 'exempt') {
                $tot['exempt_total'] += $c['taxable'];
            }
            if (in_array($c['tax_kind'] ?? null, ['zero', 'oos'])) {
                $tot['zero_total'] += $c['taxable'];
            }
            $tot['net_total'] += $c['total'];
            if ($kind === 'metal') {
                $tot['metal_weight'] += (float) ($c['pure_wt'] ?? 0);
            }
            $out[] = $c;
        }
        if ($tot['charges_total'] > 0) {
            $idx = [];
            foreach ($out as $i => $l) {
                if (in_array($l['line_kind'], ['product', 'metal'])) {
                    $idx[] = $i;
                }
            }
            // extra costs (freight, customs, certification) are shared per piece (questionnaire Q16) or by value
            $byPiece = ($s['charge_allocation'] ?? 'value') === 'pcs';
            $weight = fn ($l) => $byPiece ? max(0.0, (float) ($l['pcs'] ?? 0)) : (float) $l['taxable'];
            $base = 0;
            foreach ($idx as $i) {
                $base += $weight($out[$i]);
            }
            $rem = Core::r2($tot['charges_total']);
            foreach ($idx as $k => $i) {
                $share = $k === count($idx) - 1 ? $rem : Core::r2($tot['charges_total'] * ($base ? $weight($out[$i]) / $base : 1 / count($idx)));
                $rem = Core::r2($rem - $share);
                $extra = is_array($out[$i]['extra'] ?? null) ? $out[$i]['extra'] : [];
                $extra['alloc_charges'] = $share;
                $out[$i]['extra'] = $extra;
                if (($out[$i]['tax_kind'] ?? null) === 'import_rcm') {
                    $add = Core::r2($share * $out[$i]['vat_rate'] / 100);
                    $out[$i]['rcm_amount'] = Core::r2($out[$i]['rcm_amount'] + $add);
                    $tot['rcm_total'] += $add;
                }
            }
        }
        foreach ($tot as $k => $v) {
            $tot[$k] = $k === 'metal_weight' ? Core::r3($v) : Core::r2($v);
        }
        $tot['round_off'] = Core::r2($h['round_off'] ?? 0);
        $tot['net_total'] = Core::r2($tot['net_total'] + $tot['round_off']);

        return ['lines' => $out, 'totals' => $tot, 'party' => $party];
    }

    private static function hasContent(array $l): bool
    {
        return ! empty($l['product_id']) || ! empty($l['metal_type_id']) || ! empty($l['service_id']) || ! empty($l['account_id']) || ($l['line_kind'] ?? '') === 'charge';
    }

    // ------------------------------------------------------------ save
    public static function save(array $ctx, array $payload): array
    {
        $vt = self::getType($payload['voucher_type'] ?? '');
        Core::requirePerm($ctx, self::permOf($vt, 'create'));
        if (in_array($vt['category'], ['transfer_in', 'manufacturing', 'dismantle', 'closing', 'pdc'])) {
            throw new AppError('This voucher type is system generated');
        }
        $branchId = (int) ($payload['branch_id'] ?? $ctx['branchId']);
        Core::requireBranch($ctx, $branchId);
        Core::assert(! empty($payload['voucher_date']), 'Voucher date is required');
        $lines = array_values(array_filter($payload['lines'] ?? [], fn ($l) => is_array($l) && self::hasContent($l)));
        $payments = array_values(array_filter($payload['payments'] ?? [], fn ($p) => is_array($p) && self::n($p, 'amount')));
        $cat = $vt['category'];
        if (! in_array($cat, self::ACCOUNT_CATS) || in_array($cat, ['credit_note', 'debit_note', 'journal', 'opening'])) {
            Core::assert(count($lines) > 0, 'Add at least one line');
        }
        if (in_array($vt['party_kind'], ['customer', 'supplier']) && ! in_array($vt['code'], ['POS', 'SAL', 'RSL', 'SRT', 'PRF'])) {
            Core::assert(! empty($payload['party_id']), 'Party is required');
        }
        if (in_array($cat, ['credit_note', 'debit_note', 'metal_receipt', 'metal_payment', 'fixing_purchase', 'fixing_sale', 'consignment_out', 'consignment_return'])) {
            Core::assert(! empty($payload['party_id']), 'Party is required');
        }
        if ($cat === 'transfer_out') {
            Core::assert(! empty($payload['to_branch_id']), 'Receiving branch is required');
            Core::assert((int) $payload['to_branch_id'] !== $branchId, 'Receiving branch must differ');
        }

        return Db::tx(function () use ($ctx, $payload, $vt, $branchId, $lines, $payments, $cat) {
            $fy = Core::fyForDate($payload['voucher_date']);
            $c = self::compute($ctx, $vt, $payload, $lines);
            $cl = $c['lines'];
            $totals = $c['totals'];
            $party = $c['party'];
            if ($vt['code'] === 'BRC' && $party && ! $party['vat_registered']) {
                throw new AppError('B2B (RCM) sales require a VAT-registered customer with TRN. Use VAT Sales instead.');
            }
            if ($vt['code'] === 'BRC' && $party && ! $party['trn']) {
                throw new AppError('Customer TRN is missing - capture TRN on the customer master.');
            }
            $rate = (float) ($payload['exchange_rate'] ?? 1) ?: 1;
            $paid = 0;
            foreach ($payments as &$p) {
                $p['base_amount'] = Core::r2((float) $p['amount'] * ((float) ($p['exchange_rate'] ?? 0) ?: $rate));
                $paid += $p['base_amount'];
            }
            unset($p);
            $net = $totals['net_total'];
            if (in_array($cat, ['receipt', 'payment'])) {
                $lineTotal = array_sum(array_map(fn ($l) => (float) ($l['total'] ?? 0), $cl));
                $net = $cl ? Core::r2($lineTotal) : Core::r2($paid / $rate);
                if ($cl && abs(Core::r2($lineTotal * $rate) - Core::r2($paid)) > 0.01) {
                    throw new AppError(sprintf('Payment total (%.2f) must equal allocation lines total (%.2f)', $paid, Core::r2($lineTotal * $rate)));
                }
            }
            if (in_array($cat, ['journal', 'opening'])) {
                $dr = Core::r2(array_sum(array_column($cl, 'debit')));
                $cr = Core::r2(array_sum(array_column($cl, 'credit')));
                $auto = $cat === 'opening' && ! empty($payload['extra']['auto_balance']);
                if (abs($dr - $cr) > 0.005 && ! $auto) {
                    throw new AppError(sprintf('Journal is not balanced: Debit %.2f / Credit %.2f', $dr, $cr));
                }
                $net = max($dr, $cr);
            }
            $g = fn ($k, $d = null) => isset($payload[$k]) && $payload[$k] !== '' ? $payload[$k] : $d;
            $header = array_merge([
                'voucher_type' => $vt['code'], 'voucher_date' => $payload['voucher_date'], 'fy_id' => $fy['id'], 'branch_id' => $branchId, 'to_branch_id' => $g('to_branch_id'),
                'party_id' => $g('party_id'), 'party_name' => $g('party_name', $party['name'] ?? null), 'party_address' => $g('party_address', $party['address'] ?? null),
                'party_phone' => $g('party_phone', $party ? ($party['mobile'] ?: $party['phone']) : null), 'party_trn' => $g('party_trn', $party['trn'] ?? null),
                'party_registered' => $party ? $party['vat_registered'] : (! empty($payload['party_registered']) ? 1 : 0), 'party_country' => $party['country'] ?? $g('party_country'),
                'currency' => $g('currency', 'AED'), 'exchange_rate' => $rate, 'salesperson_id' => $g('salesperson_id'), 'cost_centre_id' => $g('cost_centre_id'),
                'reference' => $g('reference'), 'supplier_invoice_no' => $g('supplier_invoice_no'), 'supplier_invoice_date' => $g('supplier_invoice_date'),
                'payment_terms' => (int) ($g('payment_terms') ?? ($party['payment_terms'] ?? 0)), 'due_date' => $g('due_date'), 'narration' => $g('narration'),
            ], $totals, [
                'net_total' => $net, 'paid_total' => Core::r2($paid), 'base_net_total' => Core::r2($net * $rate), 'linked_voucher_id' => $g('linked_voucher_id'),
                'footer_wording' => $vt['footer_wording'], 'extra' => $payload['extra'] ?? null, 'metal_type_id' => $g('metal_type_id'),
            ]);
            if (! $header['due_date'] && $header['payment_terms']) {
                $header['due_date'] = date('Y-m-d', strtotime($payload['voucher_date'].' +'.(int) $header['payment_terms'].' days'));
            }

            $id = $payload['id'] ?? null;
            if ($id) {
                $old = Db::one('SELECT * FROM vouchers WHERE id=? FOR UPDATE', [$id]);
                Core::assert($old, 'Voucher not found');
                if ($old['status'] !== 'draft') {
                    throw new AppError('Posted vouchers cannot be edited. Cancel it or create a return / adjustment.');
                }
                if ((int) $old['fy_id'] !== (int) $fy['id']) {
                    $header['voucher_no'] = Core::nextDocNo($vt['code'], $vt['prefix'], $fy);
                }
                $header['updated_by'] = $ctx['user']['id'];
                Db::update('vouchers', $header, 'id=?', [$id]);
                Db::exec('DELETE FROM voucher_lines WHERE voucher_id=?', [$id]);
                Db::exec('DELETE FROM voucher_payments WHERE voucher_id=?', [$id]);
                Db::exec('DELETE FROM allocations WHERE voucher_id=?', [$id]);
            } else {
                $header['voucher_no'] = Core::nextDocNo($vt['code'], $vt['prefix'], $fy);
                $header['created_by'] = $ctx['user']['id'];
                $header['status'] = 'draft';
                $id = Db::insert('vouchers', $header);
            }
            $no = 1;
            foreach ($cl as $l) {
                $row = self::pickLine($l);
                $row['voucher_id'] = $id;
                $row['line_no'] = $no++;
                $lid = Db::insert('voucher_lines', $row);
                if (! empty($l['tax_overridden']) && ($l['original_tax_code'] ?? null) !== ($l['tax_code'] ?? null)) {
                    Db::insert('tax_overrides', ['voucher_id' => $id, 'line_id' => $lid, 'original_code' => $l['original_tax_code'] ?? null, 'revised_code' => $l['tax_code'], 'reason' => $l['override_reason'] ?? null, 'user_id' => $ctx['user']['id']]);
                }
            }
            $methods = [];
            foreach (Db::query('SELECT id, kind, commission_pct FROM payment_methods') as $pm) {
                $methods[$pm['id']] = $pm;
            }
            foreach ($payments as $p) {
                $pm = $methods[$p['method_id']] ?? null;
                $commission = 0.0;
                if ($pm && $pm['kind'] === 'card') {
                    // Q70: commission from the card rate, or typed by hand because card types have different rates
                    $commission = isset($p['commission']) && $p['commission'] !== '' && $p['commission'] !== null ? Core::r2($p['commission']) : Core::r2($p['base_amount'] * (float) $pm['commission_pct'] / 100);
                    Core::assert($commission >= 0 && $commission <= $p['base_amount'], 'Card commission must be between zero and the card amount');
                }
                Db::insert('voucher_payments', ['voucher_id' => $id, 'method_id' => $p['method_id'], 'commission' => $commission, 'account_id' => ($p['account_id'] ?? null) ?: null, 'amount' => Core::r2($p['amount']),
                    'currency' => ($p['currency'] ?? null) ?: $header['currency'], 'exchange_rate' => (float) ($p['exchange_rate'] ?? 0) ?: $rate, 'base_amount' => $p['base_amount'],
                    'cheque_no' => ($p['cheque_no'] ?? null) ?: null, 'cheque_date' => ($p['cheque_date'] ?? null) ?: null, 'bank_name' => ($p['bank_name'] ?? null) ?: null, 'reference' => ($p['reference'] ?? null) ?: null]);
            }
            foreach ($payload['allocations'] ?? [] as $a) {
                if (self::n($a, 'amount') > 0) {
                    Db::insert('allocations', ['voucher_id' => $id, 'against_voucher_id' => $a['against_voucher_id'], 'amount' => Core::r2($a['amount'])]);
                }
            }
            Core::audit($ctx, ! empty($payload['id']) ? 'update' : 'create', 'voucher', $id, ['type' => $vt['code'], 'no' => $header['voucher_no'] ?? null, 'net' => $net]);
            $result = ['id' => $id, 'status' => 'draft'];
            if (! empty($payload['post'])) {
                $result = self::postInTx($ctx, $id, ['confirm_negative' => $payload['confirm_negative'] ?? false]);
            }
            $v = Db::one('SELECT id, voucher_no, status, approval_status FROM vouchers WHERE id=?', [$id]);

            return array_merge($v, ['message' => $result['message'] ?? null]);
        });
    }

    private static function pickLine(array $l): array
    {
        $r = [];
        foreach (self::LINE_COLS as $k) {
            if (array_key_exists($k, $l) && $l[$k] !== '' && $l[$k] !== null) {
                $r[$k] = $l[$k];
            }
        }
        if (isset($r['rate_basis']) && ! in_array($r['rate_basis'], ['lump', 'pcs', 'gram', 'pure', 'carat'])) {
            $r['rate_basis'] = 'lump';
        }
        if (isset($r['tax_overridden'])) {
            $r['tax_overridden'] = $r['tax_overridden'] ? 1 : 0;
        }

        return $r;
    }

    // ------------------------------------------------------------ post
    public static function post(array $ctx, int $id, array $opts = []): array
    {
        return Db::tx(fn () => self::postInTx($ctx, $id, $opts));
    }

    public static function postInTx(array $ctx, int $id, array $opts = []): array
    {
        $v = Db::one('SELECT * FROM vouchers WHERE id=? FOR UPDATE', [$id]);
        Core::assert($v, 'Voucher not found');
        if ($v['status'] !== 'draft') {
            throw new AppError('Voucher is already '.$v['status']);
        }
        $v['extra'] = Db::json($v['extra']) ?? [];
        $vt = self::getType($v['voucher_type']);
        Core::requirePerm($ctx, self::permOf($vt, 'post'));
        Core::requireBranch($ctx, $v['branch_id']);
        Core::fyForDate($v['voucher_date']);
        if (empty($opts['approved'])) {
            $limit = (float) Db::val('SELECT approval_limit FROM roles WHERE id=?', [$ctx['user']['role_id']]);
            $over = $limit > 0 && (float) $v['base_net_total'] > $limit;
            if (($vt['requires_approval'] || $over) && ! Core::hasPerm($ctx, 'approve.vouchers')) {
                Db::update('vouchers', ['approval_status' => 'pending'], 'id=?', [$id]);
                Core::audit($ctx, 'approval_request', 'voucher', $id, ['overLimit' => $over]);

                return ['id' => $id, 'status' => 'draft', 'message' => 'Sent for approval'.($over ? ' (amount exceeds your approval limit)' : '')];
            }
        }
        $lines = Db::query('SELECT * FROM voucher_lines WHERE voucher_id=? ORDER BY line_no', [$id]);
        foreach ($lines as &$l) {
            $l['extra'] = Db::json($l['extra']) ?? [];
        }
        unset($l);
        $payments = Db::query('SELECT vp.*, pm.kind, pm.account_id pm_account FROM voucher_payments vp JOIN payment_methods pm ON pm.id=vp.method_id WHERE vp.voucher_id=?', [$id]);
        $party = $v['party_id'] ? Db::one('SELECT * FROM parties WHERE id=?', [$v['party_id']]) : null;
        $complianceExtra = self::postingChecks($ctx, $v, $vt, $lines, $payments, $party);
        if (! $v['narration']) {
            $v['narration'] = implode(' - ', array_filter([$vt['name'], $v['supplier_invoice_no'] ? 'Inv# '.$v['supplier_invoice_no'] : null, $v['reference'] ? 'Ref '.$v['reference'] : null,
                in_array($vt['category'], ['sales', 'sales_return']) && $lines ? count($lines).' item(s)' : null]));
        }
        $P = new PostingContext($ctx, $v, $vt, $lines, $payments, $party, $opts);
        if ($complianceExtra) {
            $P->headerUpdate['extra'] = array_merge($v['extra'], $complianceExtra);
        }
        $P->partyAcc = $party ? (int) $party['account_id'] : Core::acc('WALKIN');
        $method = 'post_'.$vt['category'];
        if (! method_exists(Posters::class, $method)) {
            throw new AppError('No posting rule for '.$vt['category']);
        }
        Posters::$method($P);
        Ledger::enforceWarnings($ctx, $P->sw->warnings, $opts['confirm_negative'] ?? false);
        $P->gl->flush(['is_opening' => in_array($vt['category'], ['opening', 'opening_metal', 'opening_stock'])]);
        Db::update('vouchers', array_merge(['status' => 'posted', 'posted_by' => $ctx['user']['id'], 'posted_at' => Core::now(),
            'approval_status' => ! empty($opts['approved']) || $v['approval_status'] === 'pending' ? 'approved' : $v['approval_status'],
            'approved_by' => ! empty($opts['approved']) ? $ctx['user']['id'] : $v['approved_by']], $P->headerUpdate), 'id=?', [$id]);
        Core::audit($ctx, 'post', 'voucher', $id, ['type' => $v['voucher_type'], 'no' => $v['voucher_no'], 'amount' => $v['base_net_total']]);

        return ['id' => $id, 'status' => 'posted'];
    }

    public static function approve(array $ctx, int $id, array $opts = []): array
    {
        Core::requirePerm($ctx, 'approve.vouchers');

        return Db::tx(function () use ($ctx, $id, $opts) {
            $r = self::postInTx($ctx, $id, array_merge($opts, ['approved' => true]));
            Core::audit($ctx, 'approve', 'voucher', $id);

            return $r;
        });
    }

    public static function reject(array $ctx, int $id, $reason): bool
    {
        Core::requirePerm($ctx, 'approve.vouchers');
        Db::update('vouchers', ['approval_status' => 'rejected'], 'id=? AND status=?', [$id, 'draft']);
        Core::audit($ctx, 'reject', 'voucher', $id, ['reason' => $reason]);

        return true;
    }

    /**
     * Counter rules from the owner's questionnaire, checked when a document is really posted:
     * backdated entries (Q119), sales below cost (Q119), a customer account above the walk-in limit (Q50)
     * and identity checks for large or cash-heavy customers (Q100 / Q104). A missing permission can be
     * granted on the spot by a manager (Approval). Returns compliance notes to keep on the voucher.
     *
     * @return array<string, mixed>
     */
    private static function postingChecks(array $ctx, array $v, array $vt, array $lines, array $payments, ?array $party): array
    {
        $date = substr((string) $v['voucher_date'], 0, 10);
        $system = ['closing', 'pdc', 'manufacturing', 'dismantle', 'transfer_in'];
        if (Core::setting('backdate_requires_approval', '0') === '1' && $date < Core::today() && ! in_array($vt['category'], $system, true)) {
            Approval::require($ctx, 'vouchers.backdate', "{$vt['name']} is dated $date, before today. Backdated entries need a manager's approval.");
        }
        if ($vt['category'] !== 'sales') {
            return [];
        }

        $X = (float) $v['exchange_rate'] ?: 1;
        $below = [];
        foreach ($lines as $l) {
            if ($l['line_kind'] !== 'product' || ! $l['product_id']) {
                continue;
            }
            $p = Db::one('SELECT p.code, p.cost, (SELECT COALESCE(SUM(sm.direction*sm.cost),0) FROM stock_movements sm WHERE sm.product_id=p.id AND sm.reversed=0) bal_cost FROM products p WHERE p.id=?', [$l['product_id']]);
            $cost = (float) $p['bal_cost'] > 0 ? (float) $p['bal_cost'] : (float) $p['cost'];
            if ($cost > 0 && Core::r2((float) $l['taxable'] * $X) < Core::r2($cost) - 0.005) {
                $below[] = "Code {$p['code']} is priced below its cost";
            }
        }
        if ($below) {
            Approval::require($ctx, 'sales.below_cost', "Selling below cost needs a manager's approval.", $below);
        }

        $net = (float) $v['base_net_total'];
        $walkinLimit = (float) Core::setting('walkin_sale_limit', '0');
        $isWalkin = ! $party || $party['is_walkin'];
        if ($walkinLimit > 0 && $isWalkin && $net > $walkinLimit) {
            throw new AppError(sprintf('Sales above AED %s need a customer account (name, contact number, address and ID copy). Select or create the customer before posting.', number_format($walkinLimit, 2)), 'ACCOUNT_REQUIRED');
        }
        if ($isWalkin) {
            return [];
        }

        $cashNow = 0.0;
        foreach ($payments as $p) {
            if ($p['kind'] === 'cash') {
                $cashNow += (float) $p['base_amount'];
            }
        }
        $cashYear = (float) Db::val("SELECT COALESCE(SUM(vp.base_amount),0) FROM voucher_payments vp JOIN payment_methods pm ON pm.id=vp.method_id JOIN vouchers x ON x.id=vp.voucher_id
            JOIN voucher_types t ON t.code=x.voucher_type WHERE pm.kind='cash' AND x.party_id=? AND x.status='posted' AND x.id<>? AND YEAR(x.voucher_date)=YEAR(?) AND t.category IN ('sales','receipt')",
            [$party['id'], $v['id'], $date]) + $cashNow;
        $amlThreshold = (float) Core::setting('aml_cash_threshold', '55000');
        $amlReportable = $amlThreshold > 0 && $cashNow > 0 && $cashYear >= $amlThreshold;

        $missing = [];
        if (! $party['id_type'] || ! $party['id_number']) {
            $missing[] = 'ID type and number';
        }
        if (! $party['id_expiry']) {
            $missing[] = 'ID expiry date';
        } elseif (substr((string) $party['id_expiry'], 0, 10) < $date) {
            $missing[] = 'a valid ID (the ID on file expired '.substr((string) $party['id_expiry'], 0, 10).')';
        }
        if (! $party['id_copy_path']) {
            $missing[] = 'ID copy';
        }
        if (! $party['address']) {
            $missing[] = 'address';
        }
        if (! $party['mobile'] && ! $party['phone']) {
            $missing[] = 'contact number';
        }

        $notes = [];
        if ($missing && ($net > $walkinLimit || $amlReportable)) {
            $why = $amlReportable ? sprintf('Cash received from this customer this year reaches AED %s (AML threshold AED %s).', number_format($cashYear, 2), number_format($amlThreshold, 2)) : 'Identity checks (KYC) are incomplete.';
            $approvedBy = Approval::require($ctx, 'kyc.override', "$why Missing: ".implode(', ', $missing).'. A manager must approve this sale.', $missing);
            $notes['kyc_incomplete'] = $missing;
            $notes['kyc_approved_by'] = $approvedBy ?? $ctx['user']['username'];
        }
        if ($amlReportable) {
            $notes['aml_reportable'] = ['cash_year' => Core::r2($cashYear), 'threshold' => $amlThreshold];
        }

        return $notes;
    }

    // ------------------------------------------------------------ cancel
    public static function cancel(array $ctx, int $id, $reason): bool
    {
        Core::assert($reason, 'A reason is required to cancel');

        return Db::tx(function () use ($ctx, $id, $reason) {
            $v = Db::one('SELECT * FROM vouchers WHERE id=? FOR UPDATE', [$id]);
            Core::assert($v, 'Voucher not found');
            $vt = self::getType($v['voucher_type']);
            Core::requirePerm($ctx, self::permOf($vt, 'cancel'));
            if ($v['status'] === 'draft') {
                Db::update('vouchers', ['status' => 'cancelled'], 'id=?', [$id]);
                Core::audit($ctx, 'cancel_draft', 'voucher', $id, ['reason' => $reason]);

                return true;
            }
            if ($v['status'] !== 'posted') {
                throw new AppError('Voucher is '.$v['status']);
            }
            Core::fyForDate($v['voucher_date']);
            if (in_array($vt['category'], ['manufacturing', 'dismantle', 'closing'])) {
                throw new AppError('Cancel this document from its own module (job card / dismantling / FY).');
            }
            if ($v['converted_voucher_id']) {
                throw new AppError('Proforma has been converted. Cancel the converted invoice first.');
            }
            if ($vt['category'] === 'transfer_out' && $v['transfer_status'] === 'received') {
                throw new AppError('Transfer already received. Use Branch Transfer Return.');
            }
            $ret = Db::one("SELECT voucher_no FROM vouchers WHERE linked_voucher_id=? AND status='posted' AND voucher_type<>'BTI' LIMIT 1", [$id]);
            if ($ret) {
                throw new AppError("Linked document {$ret['voucher_no']} exists. Cancel it first.");
            }
            foreach (Db::query('SELECT * FROM stock_movements WHERE voucher_id=? AND reversed=0 ORDER BY id DESC', [$id]) as $m) {
                $later = Db::one('SELECT voucher_no, movement_type FROM stock_movements WHERE product_id=? AND id>? AND reversed=0 AND (voucher_id IS NULL OR voucher_id<>?) LIMIT 1', [$m['product_id'], $m['id'], $id]);
                if ($later) {
                    $code = Db::val('SELECT code FROM products WHERE id=?', [$m['product_id']]);
                    throw new AppError("Code $code has a later transaction (".($later['voucher_no'] ?: $later['movement_type']).'). Cancel that first.');
                }
                Db::update('products', ['status' => $m['prev_status'], 'branch_id' => $m['prev_branch_id'], 'consignee_id' => $m['prev_consignee_id']], 'id=?', [$m['product_id']]);
            }
            Db::exec('UPDATE stock_movements SET reversed=1 WHERE voucher_id=?', [$id]);
            Db::exec('UPDATE metal_movements SET reversed=1 WHERE voucher_id=?', [$id]);
            Db::exec('UPDATE gl_entries SET cancelled=1 WHERE voucher_id=?', [$id]);
            Db::exec("UPDATE fixings SET status='cancelled', cancelled_by=?, cancelled_at=NOW(), cancel_reason=? WHERE voucher_id=?", [$ctx['user']['id'], $reason, $id]);
            Db::exec("UPDATE pdcs SET status='cancelled' WHERE voucher_id=?", [$id]);
            Db::exec('DELETE FROM allocations WHERE voucher_id=?', [$id]);
            foreach (Db::query('SELECT * FROM voucher_lines WHERE voucher_id=? AND source_line_id IS NOT NULL', [$id]) as $l) {
                if ($l['line_kind'] === 'product') {
                    Db::exec('UPDATE voucher_lines SET returned_pcs=GREATEST(0, returned_pcs-?) WHERE id=?', [(float) $l['pcs'] ?: 1, $l['source_line_id']]);
                } else {
                    Db::exec('UPDATE voucher_lines SET returned_wt=GREATEST(0, returned_wt-?) WHERE id=?', [$l['gross_wt'], $l['source_line_id']]);
                }
            }
            if ($vt['category'] === 'transfer_in' && $v['linked_voucher_id']) {
                Db::update('vouchers', ['transfer_status' => 'in_transit', 'received_by' => null, 'received_at' => null], 'id=?', [$v['linked_voucher_id']]);
            }
            if ($v['linked_voucher_id'] && $vt['category'] === 'sales') {
                Db::exec('UPDATE vouchers SET converted_voucher_id=NULL WHERE id=? AND converted_voucher_id=?', [$v['linked_voucher_id'], $id]);
            }
            $extra = Db::json($v['extra']) ?? [];
            Db::update('vouchers', ['status' => 'cancelled', 'extra' => array_merge($extra, ['cancel_reason' => $reason, 'cancelled_by' => $ctx['user']['username'], 'cancelled_at' => date('c')])], 'id=?', [$id]);
            Core::audit($ctx, 'cancel', 'voucher', $id, ['reason' => $reason, 'no' => $v['voucher_no']]);

            return true;
        });
    }

    // ------------------------------------------------------------ transfer receipt
    public static function receiveTransfer(array $ctx, int $id): array
    {
        Core::requirePerm($ctx, 'transfers.receive');

        return Db::tx(function () use ($ctx, $id) {
            $bto = Db::one('SELECT * FROM vouchers WHERE id=? FOR UPDATE', [$id]);
            Core::assert($bto && $bto['voucher_type'] === 'BTO' && $bto['status'] === 'posted', 'Transfer not found or not posted');
            Core::assert($bto['transfer_status'] === 'in_transit', 'Transfer is '.$bto['transfer_status']);
            Core::requireBranch($ctx, $bto['to_branch_id']);
            $date = Core::today() < $bto['voucher_date'] ? $bto['voucher_date'] : Core::today();
            $fy = Core::fyForDate($date);
            $vt = self::getType('BTI');
            $no = Core::nextDocNo('BTI', $vt['prefix'], $fy);
            $vid = Db::insert('vouchers', ['voucher_type' => 'BTI', 'voucher_no' => $no, 'voucher_date' => $date, 'fy_id' => $fy['id'], 'branch_id' => $bto['to_branch_id'], 'to_branch_id' => $bto['branch_id'],
                'narration' => "Receipt of transfer {$bto['voucher_no']}", 'linked_voucher_id' => $bto['id'], 'status' => 'draft', 'created_by' => $ctx['user']['id'],
                'gross_total' => $bto['gross_total'], 'net_total' => $bto['net_total'], 'base_net_total' => $bto['base_net_total']]);
            $v = Db::one('SELECT * FROM vouchers WHERE id=?', [$vid]);
            $gl = new Gl($v);
            $sw = new StockWriter($ctx, $v);
            $transit = Core::acc('TRANSIT');
            $ib = Core::acc('INTERBRANCH');
            $n = 1;
            foreach (Db::query('SELECT * FROM voucher_lines WHERE voucher_id=?', [$id]) as $l) {
                $copy = $l;
                unset($copy['id']);
                $copy['voucher_id'] = $vid;
                $copy['line_no'] = $n++;
                $copy['source_line_id'] = $l['id'];
                $copy = array_filter($copy, fn ($x) => $x !== null);
                $lid = Db::insert('voucher_lines', $copy);
                if ($l['line_kind'] === 'product') {
                    $p = Ledger::productState($l['product_id']);
                    $d = Db::one('SELECT * FROM divisions WHERE code=?', [$p['division_code']]);
                    $sw->move($p, 1, ['pcs' => $l['pcs'], 'carat' => $l['carat'], 'weight' => $l['gross_wt'] ?: $p['gross_wt'], 'cost' => $l['cost']], ['status' => 'available', 'branch_id' => $bto['to_branch_id'], 'move_branch_id' => $bto['to_branch_id'], 'type' => 'transfer_in', 'line_id' => $lid]);
                    $gl->dr($d['inventory_account_id'], $l['cost'], ['branch_id' => $bto['to_branch_id'], 'narration' => $p['code']]);
                } elseif ($l['line_kind'] === 'metal') {
                    $m = Db::one('SELECT * FROM metal_types WHERE id=?', [$l['metal_type_id']]);
                    Ledger::metalMove($v, ['line_id' => $lid, 'metal_type_id' => $l['metal_type_id'], 'purity_id' => $l['purity_id'], 'purity' => $l['purity'], 'metal_form' => $l['metal_form'], 'direction' => 1, 'gross_wt' => $l['gross_wt'], 'pure_wt' => $l['pure_wt'], 'value' => $l['cost'], 'type' => 'transfer_in', 'party_id' => null]);
                    $gl->dr($m['inventory_account_id'], $l['cost'], ['branch_id' => $bto['to_branch_id'], 'metal_type_id' => $l['metal_type_id'], 'metal_debit' => $l['pure_wt']]);
                }
                $gl->cr($ib, $l['cost'], ['branch_id' => $bto['to_branch_id'], 'narration' => 'Inter-branch '.$bto['voucher_no']]);
                $gl->dr($ib, $l['cost'], ['branch_id' => $bto['branch_id'], 'narration' => 'Inter-branch '.$bto['voucher_no']]);
                $gl->cr($transit, $l['cost'], ['branch_id' => $bto['branch_id']]);
            }
            $gl->flush();
            Db::update('vouchers', ['status' => 'posted', 'posted_by' => $ctx['user']['id'], 'posted_at' => Core::now()], 'id=?', [$vid]);
            Db::update('vouchers', ['transfer_status' => 'received', 'received_by' => $ctx['user']['id'], 'received_at' => Core::now()], 'id=?', [$id]);
            Core::audit($ctx, 'receive_transfer', 'voucher', $id, ['bti' => $no]);

            return ['id' => $vid, 'voucher_no' => $no];
        });
    }

    public static function convertProforma(array $ctx, int $id, ?string $target): array
    {
        $target = $target ?: 'SAL';
        $tv = self::getType($target);
        Core::requirePerm($ctx, self::permOf($tv, 'create'));
        $pf = Db::one('SELECT * FROM vouchers WHERE id=?', [$id]);
        Core::assert($pf && $pf['voucher_type'] === 'PRF', 'Not a proforma invoice');
        Core::assert(in_array($pf['status'], ['posted', 'draft']), 'Proforma is '.$pf['status']);
        Core::assert(! $pf['converted_voucher_id'], 'Proforma already converted');
        $lines = array_map(function ($l) {
            unset($l['id'], $l['voucher_id']);
            $l['extra'] = Db::json($l['extra']);

            return $l;
        }, Db::query('SELECT * FROM voucher_lines WHERE voucher_id=? ORDER BY line_no', [$id]));
        $res = self::save($ctx, ['voucher_type' => $target, 'voucher_date' => Core::today(), 'branch_id' => $pf['branch_id'], 'party_id' => $pf['party_id'], 'party_name' => $pf['party_name'],
            'currency' => $pf['currency'], 'exchange_rate' => $pf['exchange_rate'], 'salesperson_id' => $pf['salesperson_id'], 'reference' => $pf['voucher_no'], 'narration' => $pf['narration'],
            'linked_voucher_id' => $pf['id'], 'lines' => $lines]);
        Db::update('vouchers', ['converted_voucher_id' => $res['id']], 'id=?', [$id]);
        Core::audit($ctx, 'convert_proforma', 'voucher', $id, ['to' => $res['voucher_no']]);

        return $res;
    }

    // ------------------------------------------------------------ queries
    public static function list(array $ctx, array $f = []): array
    {
        $w = ['1=1'];
        $p = [];
        if (! empty($f['types'])) {
            $w[] = 'v.voucher_type IN ('.Db::in($f['types']).')';
            array_push($p, ...$f['types']);
        }
        if (! empty($f['from'])) {
            $w[] = 'v.voucher_date>=?';
            $p[] = $f['from'];
        }
        if (! empty($f['to'])) {
            $w[] = 'v.voucher_date<=?';
            $p[] = $f['to'];
        }
        if (! empty($f['branch_id'])) {
            $w[] = '(v.branch_id=? OR v.to_branch_id=?)';
            $p[] = $f['branch_id'];
            $p[] = $f['branch_id'];
        }
        if (! $ctx['user']['all_branches']) {
            $b = $ctx['user']['branches'];
            $w[] = '(v.branch_id IN ('.Db::in($b).') OR v.to_branch_id IN ('.Db::in($b).'))';
            array_push($p, ...$b, ...$b);
        }
        if (! empty($f['party_id'])) {
            $w[] = 'v.party_id=?';
            $p[] = $f['party_id'];
        }
        if (! empty($f['status'])) {
            $w[] = 'v.status=?';
            $p[] = $f['status'];
        }
        if (! empty($f['approval'])) {
            $w[] = 'v.approval_status=?';
            $p[] = $f['approval'];
        }
        if (! empty($f['transfer_status'])) {
            $w[] = 'v.transfer_status=?';
            $p[] = $f['transfer_status'];
        }
        if (! empty($f['search'])) {
            $w[] = '(v.voucher_no LIKE ? OR v.party_name LIKE ? OR v.reference LIKE ? OR v.supplier_invoice_no LIKE ? OR v.narration LIKE ?)';
            $s = '%'.$f['search'].'%';
            array_push($p, $s, $s, $s, $s, $s);
        }
        $limit = min((int) ($f['limit'] ?? 500) ?: 500, 5000);

        return Db::query('SELECT v.id, v.voucher_type, v.voucher_no, v.voucher_date, v.party_name, v.net_total, v.base_net_total, v.vat_total, v.currency, v.status, v.approval_status,
            v.transfer_status, v.reference, b.code branch, tb.code to_branch, u.username created_by_name
            FROM vouchers v LEFT JOIN branches b ON b.id=v.branch_id LEFT JOIN branches tb ON tb.id=v.to_branch_id LEFT JOIN users u ON u.id=v.created_by
            WHERE '.implode(' AND ', $w)." ORDER BY v.voucher_date DESC, v.id DESC LIMIT $limit", $p);
    }

    public static function get(array $ctx, int $id): array
    {
        $v = Db::one('SELECT v.*, b.code branch_code, b.name branch_name, tb.name to_branch_name, vt.name type_name, vt.category, u.username created_by_name, pu.username posted_by_name,
            e.full_name salesperson_name, lv.voucher_no linked_no, cv.voucher_no converted_no
            FROM vouchers v JOIN voucher_types vt ON vt.code=v.voucher_type LEFT JOIN branches b ON b.id=v.branch_id LEFT JOIN branches tb ON tb.id=v.to_branch_id
            LEFT JOIN users u ON u.id=v.created_by LEFT JOIN users pu ON pu.id=v.posted_by LEFT JOIN employees e ON e.id=v.salesperson_id
            LEFT JOIN vouchers lv ON lv.id=v.linked_voucher_id LEFT JOIN vouchers cv ON cv.id=v.converted_voucher_id WHERE v.id=?', [$id]);
        Core::assert($v, 'Voucher not found');
        $v['extra'] = Db::json($v['extra']);
        $v['lines'] = array_map(function ($l) {
            $l['extra'] = Db::json($l['extra']);

            return $l;
        }, Db::query('SELECT l.*, p.code product_code, p.picture_path, p.tag_description, p.certificate_no, p.serial_no, p.description product_description,
            mt.name metal_name, s.code service_code, a.code account_code, a.name account_name
            FROM voucher_lines l LEFT JOIN products p ON p.id=l.product_id LEFT JOIN metal_types mt ON mt.id=l.metal_type_id LEFT JOIN services s ON s.id=l.service_id
            LEFT JOIN accounts a ON a.id=l.account_id WHERE l.voucher_id=? ORDER BY l.line_no', [$id]));
        $v['payments'] = Db::query('SELECT vp.*, pm.name method_name, pm.kind FROM voucher_payments vp JOIN payment_methods pm ON pm.id=vp.method_id WHERE vp.voucher_id=?', [$id]);
        $v['allocations'] = Db::query('SELECT a.*, x.voucher_no, x.voucher_date FROM allocations a JOIN vouchers x ON x.id=a.against_voucher_id WHERE a.voucher_id=?', [$id]);
        $v['gl'] = Db::query('SELECT g.*, a.code account_code, a.name account_name, b.code branch_code FROM gl_entries g JOIN accounts a ON a.id=g.account_id JOIN branches b ON b.id=g.branch_id WHERE g.voucher_id=? ORDER BY g.id', [$id]);
        $v['overrides'] = Db::query('SELECT o.*, u.username FROM tax_overrides o LEFT JOIN users u ON u.id=o.user_id WHERE o.voucher_id=?', [$id]);
        if (! Core::hasPerm($ctx, 'cost.view')) {
            foreach ($v['lines'] as &$l) {
                $l['cost'] = null;
            }
            unset($l);
            $v['gl'] = [];
        }

        return $v;
    }

    public static function returnable(array $ctx, int $id): array
    {
        $v = self::get($ctx, $id);
        $v['lines'] = array_values(array_map(fn ($l) => $l + ['remaining_pcs' => Core::r3($l['pcs'] - $l['returned_pcs']), 'remaining_wt' => Core::r3($l['gross_wt'] - $l['returned_wt'])],
            array_filter($v['lines'], fn ($l) => in_array($l['line_kind'], ['product', 'metal', 'service']))));

        return $v;
    }

    public static function openInvoices(array $ctx, int $partyId): array
    {
        Core::assert(Db::one('SELECT id FROM parties WHERE id=?', [$partyId]), 'Party not found');

        return Db::query("SELECT v.id, v.voucher_type, v.voucher_no, v.voucher_date, v.due_date, v.base_net_total, v.paid_total,
            COALESCE((SELECT SUM(amount) FROM allocations a JOIN vouchers r ON r.id=a.voucher_id AND r.status<>'cancelled' WHERE a.against_voucher_id=v.id),0) allocated
            FROM vouchers v JOIN voucher_types vt ON vt.code=v.voucher_type
            WHERE v.party_id=? AND v.status='posted' AND vt.category IN ('sales','purchase','debit_note','credit_note','fixing_sale','fixing_purchase')
            HAVING base_net_total - paid_total - allocated > 0.009 ORDER BY v.voucher_date", [$partyId]);
    }

    public static function partyBalance(array $ctx, int $partyId): ?array
    {
        $p = Db::one('SELECT * FROM parties WHERE id=?', [$partyId]);
        if (! $p) {
            return null;
        }
        $bal = (float) Db::val('SELECT COALESCE(SUM(debit-credit),0) FROM gl_entries WHERE account_id=? AND cancelled=0', [$p['account_id']]);
        $metals = Db::query('SELECT mt.name, SUM(g.metal_debit-g.metal_credit) bal FROM gl_entries g JOIN metal_types mt ON mt.id=g.metal_type_id
            WHERE g.account_id=? AND g.cancelled=0 GROUP BY mt.id, mt.name HAVING ABS(bal)>0.0005', [$p['account_id']]);
        $overdue = (float) Db::val("SELECT COALESCE(SUM(base_net_total-paid_total),0) FROM vouchers WHERE party_id=? AND status='posted' AND due_date IS NOT NULL AND due_date<CURDATE()
            AND voucher_type IN (SELECT code FROM voucher_types WHERE category='sales')", [$partyId]);

        return ['balance' => Core::r2($bal), 'credit_limit' => $p['credit_limit'], 'metals' => $metals, 'overdue' => Core::r2(max(0, min($bal, $overdue))), 'name' => $p['name'], 'code' => $p['code']];
    }

    public static function clone(array $ctx, int $id): array
    {
        $v = self::get($ctx, $id);

        return ['voucher_type' => $v['voucher_type'], 'party_id' => $v['party_id'], 'party_name' => $v['party_name'], 'currency' => $v['currency'], 'exchange_rate' => $v['exchange_rate'],
            'narration' => $v['narration'], 'lines' => array_map(function ($l) {
                unset($l['id'], $l['voucher_id']);

                return $l;
            }, $v['lines']), 'payments' => []];
    }

    public static function types(): array
    {
        return Db::query('SELECT * FROM voucher_types WHERE is_active=1 ORDER BY sort_order');
    }

    public static function partyMetalBalance($partyId, $metalTypeId): float
    {
        return Core::r3(Db::val('SELECT COALESCE(SUM(metal_debit-metal_credit),0) FROM gl_entries WHERE party_id=? AND metal_type_id=? AND cancelled=0', [$partyId, $metalTypeId]));
    }
}
