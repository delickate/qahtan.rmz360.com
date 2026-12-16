<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Gl;
use App\Erp\Ledger;
use App\Erp\StockWriter;
use App\Erp\TaxEngine;

/** Manufacturing job cards & dismantling (port of main/services/manufacturing.js). */
class Manufacturing
{
    const HEADER = ['job_date', 'branch_id', 'cost_centre_id', 'product_code', 'description', 'category', 'job_type', 'customer_id', 'goldsmith_id', 'setter_id', 'metal_type_id', 'purity',
        'finished_gross_wt', 'finished_net_wt', 'finished_stone_wt', 'tag_description', 'tag_amount', 'tag_price', 'selling_price', 'picture_path', 'remarks'];

    private static function nextJobNo(array $fy): string
    {
        Db::exec('INSERT INTO doc_series (voucher_type, fy_id, last_no) VALUES (?,?,0) ON DUPLICATE KEY UPDATE last_no=last_no', ['JOB', $fy['id']]);
        $r = Db::one('SELECT last_no FROM doc_series WHERE voucher_type=? AND fy_id=? FOR UPDATE', ['JOB', $fy['id']]);
        Db::exec('UPDATE doc_series SET last_no=last_no+1 WHERE voucher_type=? AND fy_id=?', ['JOB', $fy['id']]);

        return 'JOB-'.substr($fy['start_date'], 2, 2).str_pad((string) ($r['last_no'] + 1), 4, '0', STR_PAD_LEFT);
    }

    private static function sysVoucher(array $ctx, string $type, string $date, $branchId, string $narration, array $extra = []): array
    {
        $fy = Core::fyForDate($date);
        $vt = Vouchers::getType($type);
        $no = Core::nextDocNo($type, $vt['prefix'], $fy);
        $id = Db::insert('vouchers', array_merge(['voucher_type' => $type, 'voucher_no' => $no, 'voucher_date' => $date, 'fy_id' => $fy['id'], 'branch_id' => $branchId, 'narration' => $narration,
            'status' => 'posted', 'created_by' => $ctx['user']['id'], 'posted_by' => $ctx['user']['id'], 'posted_at' => Core::now()], $extra));

        return Db::one('SELECT * FROM vouchers WHERE id=?', [$id]);
    }

    public static function list(array $ctx, array $f = []): array
    {
        Core::requirePerm($ctx, 'manufacturing.view');
        $w = ['1=1'];
        $p = [];
        if (! empty($f['status'])) {
            $w[] = 'j.status=?';
            $p[] = $f['status'];
        }
        if (! empty($f['from'])) {
            $w[] = 'j.job_date>=?';
            $p[] = $f['from'];
        }
        if (! empty($f['to'])) {
            $w[] = 'j.job_date<=?';
            $p[] = $f['to'];
        }
        if (! empty($f['search'])) {
            $w[] = '(j.job_no LIKE ? OR j.product_code LIKE ? OR j.description LIKE ?)';
            $s = '%'.$f['search'].'%';
            array_push($p, $s, $s, $s);
        }

        return Db::query('SELECT j.*, g.name goldsmith_name, s.name setter_name, c.name customer_name, b.code branch_code
            FROM job_cards j LEFT JOIN parties g ON g.id=j.goldsmith_id LEFT JOIN parties s ON s.id=j.setter_id LEFT JOIN parties c ON c.id=j.customer_id LEFT JOIN branches b ON b.id=j.branch_id
            WHERE '.implode(' AND ', $w).' ORDER BY j.id DESC LIMIT 1000', $p);
    }

    public static function get(array $ctx, int $id): array
    {
        Core::requirePerm($ctx, 'manufacturing.view');
        $j = Db::one('SELECT j.*, u.username entered_by_name, a.username approved_by_name, iv.voucher_no issue_no, cv.voucher_no complete_no
            FROM job_cards j LEFT JOIN users u ON u.id=j.entered_by LEFT JOIN users a ON a.id=j.approved_by LEFT JOIN vouchers iv ON iv.id=j.issue_voucher_id LEFT JOIN vouchers cv ON cv.id=j.complete_voucher_id WHERE j.id=?', [$id]);
        Core::assert($j, 'Job card not found');
        $j['items'] = Db::query('SELECT i.*, p.code product_code, p.division_code, p.description product_description, mt.name metal_name, w.name worker_name
            FROM job_card_items i LEFT JOIN products p ON p.id=i.product_id LEFT JOIN metal_types mt ON mt.id=i.metal_type_id LEFT JOIN parties w ON w.id=i.worker_id WHERE i.job_card_id=? ORDER BY i.id', [$id]);

        return $j;
    }

    public static function save(array $ctx, array $data): array
    {
        Core::requirePerm($ctx, 'manufacturing.create');
        Core::assert(! empty($data['job_date']), 'Job date is required');
        $branchId = $data['branch_id'] ?? $ctx['branchId'];
        Core::requireBranch($ctx, $branchId);

        return Db::tx(function () use ($ctx, $data, $branchId) {
            $fy = Core::fyForDate($data['job_date']);
            $row = [];
            foreach (self::HEADER as $k) {
                if (array_key_exists($k, $data)) {
                    $row[$k] = $data[$k] === '' ? null : $data[$k];
                }
            }
            $row['branch_id'] = $branchId;
            $row['fy_id'] = $fy['id'];
            if (! empty($row['purity'])) {
                $row['purity'] = TaxEngine::normPurity($row['purity']);
            }
            $id = $data['id'] ?? null;
            $items = $data['items'] ?? [];
            if ($id) {
                $old = Db::one('SELECT * FROM job_cards WHERE id=? FOR UPDATE', [$id]);
                Core::assert($old, 'Job card not found');
                if (in_array($old['status'], ['completed', 'cancelled'])) {
                    throw new AppError('Job card is '.$old['status']);
                }
                Db::update('job_cards', $row, 'id=?', [$id]);
                if ($old['status'] === 'draft') {
                    Db::exec('DELETE FROM job_card_items WHERE job_card_id=?', [$id]);
                } else {
                    Db::exec("DELETE FROM job_card_items WHERE job_card_id=? AND item_kind IN ('labour','metal_return')", [$id]);
                    $items = array_filter($items, fn ($i) => in_array($i['item_kind'] ?? '', ['labour', 'metal_return']));
                }
            } else {
                $row['job_no'] = self::nextJobNo($fy);
                $row['entered_by'] = $ctx['user']['id'];
                $row['status'] = 'draft';
                $id = Db::insert('job_cards', $row);
            }
            foreach ($items as $i) {
                $k = $i['item_kind'] ?? null;
                if (! $k) {
                    continue;
                }
                if ($k === 'product' && empty($i['product_id'])) {
                    continue;
                }
                if (in_array($k, ['metal', 'metal_return']) && (empty($i['metal_type_id']) || ! (float) ($i['gross_wt'] ?? 0))) {
                    continue;
                }
                if ($k === 'labour' && ! (float) ($i['cost'] ?? 0)) {
                    continue;
                }
                $purity = ! empty($i['purity']) ? TaxEngine::normPurity($i['purity']) : null;
                Db::insert('job_card_items', ['job_card_id' => $id, 'item_kind' => $k, 'product_id' => ($i['product_id'] ?? null) ?: null, 'metal_type_id' => ($i['metal_type_id'] ?? null) ?: null,
                    'purity_id' => ($i['purity_id'] ?? null) ?: null, 'purity' => $purity, 'metal_form' => ($i['metal_form'] ?? null) ?: 'scrap', 'charge_type' => $i['charge_type'] ?? null,
                    'worker_id' => ($i['worker_id'] ?? null) ?: null, 'description' => $i['description'] ?? null, 'pcs' => (float) ($i['pcs'] ?? 0), 'gross_wt' => (float) ($i['gross_wt'] ?? 0),
                    'pure_wt' => $purity ? Core::r3((float) $i['gross_wt'] * $purity / 1000) : (float) ($i['pure_wt'] ?? 0), 'carat' => (float) ($i['carat'] ?? 0), 'rate' => (float) ($i['rate'] ?? 0),
                    'cost' => $k === 'labour' ? Core::r2($i['cost']) : 0]);
            }
            self::recalc($id);
            Core::audit($ctx, ! empty($data['id']) ? 'update' : 'create', 'job_card', $id, ['job_no' => $row['job_no'] ?? null]);

            return ['id' => $id];
        });
    }

    private static function recalc(int $id): float
    {
        $j = Db::one('SELECT * FROM job_cards WHERE id=?', [$id]);
        $items = Db::query('SELECT i.*, p.division_code, p.cost pcost FROM job_card_items i LEFT JOIN products p ON p.id=i.product_id WHERE i.job_card_id=?', [$id]);
        $metal = $diamond = $stone = $other = $labour = 0;
        foreach ($items as $i) {
            if ($i['item_kind'] === 'metal') {
                $c = $j['status'] === 'draft' ? Core::r2($i['pure_wt'] * Ledger::metalAvgCost($i['metal_type_id'], $j['branch_id'], $j['job_date'])) : (float) $i['cost'];
                if ($j['status'] === 'draft') {
                    Db::update('job_card_items', ['cost' => $c], 'id=?', [$i['id']]);
                }
                $metal += $c;
            } elseif ($i['item_kind'] === 'metal_return') {
                $issued = array_filter($items, fn ($x) => $x['item_kind'] === 'metal' && $x['metal_type_id'] === $i['metal_type_id']);
                $pw = array_sum(array_column($issued, 'pure_wt'));
                $cv = array_sum(array_column($issued, 'cost'));
                $rate = $pw ? $cv / $pw : Ledger::metalAvgCost($i['metal_type_id'], $j['branch_id'], $j['job_date']);
                $c = Core::r2($i['pure_wt'] * $rate);
                Db::update('job_card_items', ['cost' => $c, 'rate' => $rate], 'id=?', [$i['id']]);
                $metal -= $c;
            } elseif ($i['item_kind'] === 'product') {
                $c = $j['status'] === 'draft' ? (float) $i['pcost'] : (float) $i['cost'];
                if ($j['status'] === 'draft') {
                    Db::update('job_card_items', ['cost' => $c], 'id=?', [$i['id']]);
                }
                if ($i['division_code'] === 'L') {
                    $diamond += $c;
                } elseif ($i['division_code'] === 'C') {
                    $stone += $c;
                } else {
                    $other += $c;
                }
            } elseif ($i['item_kind'] === 'labour') {
                $labour += (float) $i['cost'];
            }
        }
        $total = Core::r2($metal + $diamond + $stone + $other + $labour);
        Db::update('job_cards', ['metal_cost' => Core::r2($metal), 'diamond_cost' => Core::r2($diamond), 'stone_cost' => Core::r2($stone), 'other_cost' => Core::r2($other), 'labour_cost' => Core::r2($labour), 'total_cost' => $total], 'id=?', [$id]);

        return $total;
    }

    public static function issue(array $ctx, int $id, array $opts = []): array
    {
        Core::requirePerm($ctx, 'manufacturing.post');

        return Db::tx(fn () => self::issueInTx($ctx, $id, $opts));
    }

    private static function issueInTx(array $ctx, int $id, array $opts): array
    {
        $j = Db::one('SELECT * FROM job_cards WHERE id=? FOR UPDATE', [$id]);
        Core::assert($j && $j['status'] === 'draft', 'Only draft job cards can be issued');
        Core::requireBranch($ctx, $j['branch_id']);
        $items = Db::query("SELECT * FROM job_card_items WHERE job_card_id=? AND item_kind IN ('metal','product')", [$id]);
        Core::assert($items, 'Add metal and/or stone codes to issue');
        $v = self::sysVoucher($ctx, 'MFI', $opts['date'] ?? $j['job_date'], $j['branch_id'], "Material issue for job {$j['job_no']} ({$j['product_code']})", ['reference' => $j['job_no']]);
        $gl = new Gl($v);
        $sw = new StockWriter($ctx, $v);
        $wip = Core::acc('WIP');
        $total = 0;
        foreach ($items as $i) {
            if ($i['item_kind'] === 'metal') {
                $mt = Db::one('SELECT * FROM metal_types WHERE id=?', [$i['metal_type_id']]);
                $bal = Ledger::metalBalance($i['metal_type_id'], $i['purity_id'], $j['branch_id']);
                if ($bal['gross'] - $i['gross_wt'] < -0.0005) {
                    $sw->warn(sprintf('%s %s: stock %.3f g, issuing %.3f g - balance will be negative', $mt['name'], $i['purity'], $bal['gross'], $i['gross_wt']));
                }
                $avg = Ledger::metalAvgCost($i['metal_type_id'], $j['branch_id'], $v['voucher_date']);
                $cost = Core::r2($i['pure_wt'] * $avg);
                Ledger::metalMove($v, ['job_card_id' => $id, 'metal_type_id' => $i['metal_type_id'], 'purity_id' => $i['purity_id'], 'purity' => $i['purity'], 'metal_form' => $i['metal_form'], 'direction' => -1,
                    'gross_wt' => $i['gross_wt'], 'pure_wt' => $i['pure_wt'], 'rate' => $avg, 'value' => $cost, 'type' => 'mfg_issue', 'party_id' => $j['goldsmith_id']]);
                $gl->cr($mt['inventory_account_id'], $cost, ['metal_type_id' => $i['metal_type_id'], 'metal_credit' => $i['pure_wt'], 'narration' => "{$j['job_no']} metal issue"]);
                $gl->dr($wip, $cost, ['narration' => $j['job_no']]);
                Db::update('job_card_items', ['cost' => $cost, 'rate' => $avg], 'id=?', [$i['id']]);
                $total += $cost;
            } else {
                $p = Ledger::productState($i['product_id']);
                $sw->check($p, ['available'], $j['branch_id']);
                $q = $sw->outQty($p, ['pcs' => $i['pcs'], 'carat' => $i['carat']]);
                $d = Db::one('SELECT * FROM divisions WHERE code=?', [$p['division_code']]);
                $sw->move($p, -1, $q, ['status' => $q['full'] ? 'in_manufacturing' : $p['status'], 'type' => 'mfg_issue', 'job_card_id' => $id, 'move_branch_id' => $j['branch_id'], 'productUpdate' => $q['full'] ? ['job_card_id' => $id] : []]);
                $gl->cr($d['inventory_account_id'], $q['cost'], ['narration' => "{$j['job_no']} {$p['code']}"]);
                $gl->dr($wip, $q['cost'], ['narration' => $j['job_no']]);
                Db::update('job_card_items', ['cost' => $q['cost'], 'pcs' => $q['pcs'], 'carat' => $q['carat']], 'id=?', [$i['id']]);
                $total += $q['cost'];
            }
        }
        Ledger::enforceWarnings($ctx, $sw->warnings, $opts['confirm_negative'] ?? false);
        $gl->flush();
        Db::update('vouchers', ['net_total' => Core::r2($total), 'base_net_total' => Core::r2($total), 'gross_total' => Core::r2($total)], 'id=?', [$v['id']]);
        Db::update('job_cards', ['status' => 'in_progress', 'issue_voucher_id' => $v['id']], 'id=?', [$id]);
        self::recalc($id);
        Core::audit($ctx, 'issue', 'job_card', $id, ['voucher' => $v['voucher_no']]);

        return ['id' => $id, 'voucher_no' => $v['voucher_no']];
    }

    public static function complete(array $ctx, int $id, array $opts = []): array
    {
        Core::requirePerm($ctx, 'manufacturing.post');

        return Db::tx(function () use ($ctx, $id, $opts) {
            $j = Db::one('SELECT * FROM job_cards WHERE id=? FOR UPDATE', [$id]);
            Core::assert($j, 'Job card not found');
            if ($j['status'] === 'draft') {
                self::issueInTx($ctx, $id, $opts);
                $j = Db::one('SELECT * FROM job_cards WHERE id=?', [$id]);
            }
            Core::assert($j['status'] === 'in_progress', 'Job card is '.$j['status']);
            Core::assert($j['product_code'], 'Enter the finished Manufacturing Product Code');
            $exists = Db::one('SELECT id, status FROM products WHERE code=?', [$j['product_code']]);
            if ($exists && $exists['status'] !== 'draft') {
                throw new AppError("Product code {$j['product_code']} already exists in stock");
            }
            $date = $opts['date'] ?? (Core::today() > $j['job_date'] ? Core::today() : $j['job_date']);
            $v = self::sysVoucher($ctx, 'MFC', $date, $j['branch_id'], "Completion of job {$j['job_no']} -> {$j['product_code']}", ['reference' => $j['job_no']]);
            $gl = new Gl($v);
            $sw = new StockWriter($ctx, $v);
            $wip = Core::acc('WIP');
            self::recalc($id);
            foreach (Db::query('SELECT * FROM job_card_items WHERE job_card_id=?', [$id]) as $i) {
                if ($i['item_kind'] === 'metal_return') {
                    $mt = Db::one('SELECT * FROM metal_types WHERE id=?', [$i['metal_type_id']]);
                    Ledger::metalMove($v, ['job_card_id' => $id, 'metal_type_id' => $i['metal_type_id'], 'purity_id' => $i['purity_id'], 'purity' => $i['purity'], 'metal_form' => $i['metal_form'], 'direction' => 1,
                        'gross_wt' => $i['gross_wt'], 'pure_wt' => $i['pure_wt'], 'rate' => $i['rate'], 'value' => $i['cost'], 'type' => 'mfg_return', 'party_id' => $j['goldsmith_id']]);
                    $gl->dr($mt['inventory_account_id'], $i['cost'], ['metal_type_id' => $i['metal_type_id'], 'metal_debit' => $i['pure_wt'], 'narration' => "{$j['job_no']} metal return"]);
                    $gl->cr($wip, $i['cost']);
                } elseif ($i['item_kind'] === 'labour') {
                    $credit = $i['worker_id'] ? (int) Db::val('SELECT account_id FROM parties WHERE id=?', [$i['worker_id']]) : Core::acc('ACCRUED');
                    $gl->dr($wip, $i['cost'], ['narration' => "{$j['job_no']} {$i['charge_type']}"]);
                    $gl->cr($credit, $i['cost'], ['party_id' => $i['worker_id'] ?: null, 'narration' => trim("{$j['job_no']} ".($i['charge_type'] ?: 'labour').' '.($i['description'] ?? ''))]);
                } elseif ($i['item_kind'] === 'product') {
                    $p = Ledger::productState($i['product_id']);
                    if ($p['status'] === 'in_manufacturing') {
                        $sw->move($p, 0, [], ['status' => 'consumed', 'type' => 'mfg_consumed', 'job_card_id' => $id]);
                    }
                }
            }
            $fresh = Db::one('SELECT * FROM job_cards WHERE id=?', [$id]);
            $prow = ['code' => $j['product_code'], 'division_code' => 'M', 'description' => $j['description'], 'category' => $j['category'], 'cost_centre_id' => $j['cost_centre_id'], 'metal_type_id' => $j['metal_type_id'],
                'purity' => $j['purity'], 'gross_wt' => $j['finished_gross_wt'], 'net_wt' => $j['finished_net_wt'], 'stone_wt' => $j['finished_stone_wt'], 'tag_description' => $j['tag_description'],
                'tag_amount' => $j['tag_amount'], 'tag_price' => $j['tag_price'], 'selling_amount' => $j['selling_price'], 'picture_path' => $j['picture_path'], 'branch_id' => $j['branch_id'],
                'barcode' => $j['product_code'], 'origin' => 'manufactured', 'job_card_id' => $id, 'purchase_date' => $date, 'pcs' => 1, 'cost' => $fresh['total_cost'], 'status' => 'draft', 'created_by' => $ctx['user']['id'],
                'attrs' => json_encode(['job_no' => $j['job_no'], 'metal_cost' => $fresh['metal_cost'], 'diamond_cost' => $fresh['diamond_cost'], 'stone_cost' => $fresh['stone_cost'], 'other_cost' => $fresh['other_cost'], 'labour_cost' => $fresh['labour_cost']])];
            if ($exists) {
                $pid = $exists['id'];
                Db::update('products', $prow, 'id=?', [$pid]);
            } else {
                $pid = Db::insert('products', $prow);
            }
            $p = Ledger::productState($pid);
            $dia = (float) Db::val("SELECT COALESCE(SUM(i.carat),0) FROM job_card_items i JOIN products x ON x.id=i.product_id WHERE i.job_card_id=? AND x.division_code='L'", [$id]);
            $cs = (float) Db::val("SELECT COALESCE(SUM(i.carat),0) FROM job_card_items i JOIN products x ON x.id=i.product_id WHERE i.job_card_id=? AND x.division_code='C'", [$id]);
            $sw->move($p, 1, ['pcs' => 1, 'weight' => $j['finished_gross_wt'], 'carat' => 0, 'cost' => $fresh['total_cost']], ['status' => 'available', 'branch_id' => $j['branch_id'], 'move_branch_id' => $j['branch_id'],
                'type' => 'mfg_finished', 'job_card_id' => $id, 'productUpdate' => ['diamond_wt' => $dia, 'colorstone_wt' => $cs]]);
            $gl->dr(Core::acc('INV_M'), $fresh['total_cost'], ['narration' => "Finished goods {$j['product_code']}"]);
            $gl->cr($wip, $fresh['total_cost'], ['narration' => $j['job_no']]);
            $gl->flush();
            Db::update('vouchers', ['net_total' => $fresh['total_cost'], 'base_net_total' => $fresh['total_cost'], 'gross_total' => $fresh['total_cost']], 'id=?', [$v['id']]);
            Db::update('job_cards', ['status' => 'completed', 'complete_voucher_id' => $v['id'], 'product_id' => $pid, 'completed_at' => Core::now(), 'approved_by' => $ctx['user']['id']], 'id=?', [$id]);
            Core::audit($ctx, 'complete', 'job_card', $id, ['product' => $j['product_code'], 'cost' => $fresh['total_cost']]);

            return ['id' => $id, 'product_id' => $pid, 'voucher_no' => $v['voucher_no'], 'total_cost' => $fresh['total_cost']];
        });
    }

    public static function cancel(array $ctx, int $id, $reason): bool
    {
        Core::requirePerm($ctx, 'manufacturing.post');
        Core::assert($reason, 'Reason required');

        return Db::tx(function () use ($ctx, $id, $reason) {
            $j = Db::one('SELECT * FROM job_cards WHERE id=? FOR UPDATE', [$id]);
            Core::assert($j, 'Job card not found');
            if ($j['status'] === 'completed') {
                throw new AppError('Completed jobs cannot be cancelled. Use Dismantling for the finished code.');
            }
            if ($j['status'] === 'in_progress' && $j['issue_voucher_id']) {
                $v = Db::one('SELECT * FROM vouchers WHERE id=?', [$j['issue_voucher_id']]);
                Core::fyForDate($v['voucher_date']);
                foreach (Db::query('SELECT * FROM stock_movements WHERE voucher_id=? AND reversed=0 ORDER BY id DESC', [$v['id']]) as $m) {
                    Db::update('products', ['status' => $m['prev_status'], 'branch_id' => $m['prev_branch_id'], 'job_card_id' => null], 'id=?', [$m['product_id']]);
                }
                Db::exec('UPDATE stock_movements SET reversed=1 WHERE voucher_id=?', [$v['id']]);
                Db::exec('UPDATE metal_movements SET reversed=1 WHERE voucher_id=?', [$v['id']]);
                Db::exec('UPDATE gl_entries SET cancelled=1 WHERE voucher_id=?', [$v['id']]);
                Db::update('vouchers', ['status' => 'cancelled'], 'id=?', [$v['id']]);
            }
            Db::update('job_cards', ['status' => 'cancelled', 'remarks' => trim(($j['remarks'] ?? '')."\nCancelled: $reason")], 'id=?', [$id]);
            Core::audit($ctx, 'cancel', 'job_card', $id, ['reason' => $reason]);

            return true;
        });
    }

    public static function dismantlePreview(array $ctx, int $productId): array
    {
        Core::requirePerm($ctx, 'manufacturing.view');
        $p = Db::one('SELECT p.*, b.code branch_code FROM products p LEFT JOIN branches b ON b.id=p.branch_id WHERE p.id=?', [$productId]);
        Core::assert($p, 'Product not found');
        $cost = (float) Db::val('SELECT COALESCE(SUM(direction*cost),0) FROM stock_movements WHERE product_id=? AND reversed=0', [$productId]);
        $job = $p['job_card_id'] ? Db::one('SELECT * FROM job_cards WHERE id=? AND product_id=?', [$p['job_card_id'], $productId]) : null;
        $components = [];
        $metals = [];
        if ($job) {
            $components = Db::query("SELECT x.id product_id, x.code, x.division_code, x.description, x.status, i.pcs, i.carat, i.cost FROM job_card_items i JOIN products x ON x.id=i.product_id WHERE i.job_card_id=? AND i.item_kind='product'", [$job['id']]);
            $metals = Db::query("SELECT i.metal_type_id, i.purity_id, i.purity, mt.name metal_name, SUM(CASE WHEN i.item_kind='metal' THEN i.gross_wt ELSE -i.gross_wt END) gross_wt,
                SUM(CASE WHEN i.item_kind='metal' THEN i.pure_wt ELSE -i.pure_wt END) pure_wt, SUM(CASE WHEN i.item_kind='metal' THEN i.cost ELSE -i.cost END) value
                FROM job_card_items i JOIN metal_types mt ON mt.id=i.metal_type_id WHERE i.job_card_id=? AND i.item_kind IN ('metal','metal_return') GROUP BY i.metal_type_id, i.purity_id, i.purity, mt.name", [$job['id']]);
        } elseif ($p['metal_type_id']) {
            $pur = TaxEngine::normPurity($p['purity'] ?: 0);
            $metals = [['metal_type_id' => $p['metal_type_id'], 'purity' => $pur, 'gross_wt' => $p['net_wt'] ?: $p['gross_wt'], 'pure_wt' => Core::r3(($p['net_wt'] ?: $p['gross_wt']) * $pur / 1000)]];
        }

        return ['product' => $p, 'current_cost' => Core::r2($cost), 'job' => $job, 'components' => $components, 'metals' => $metals];
    }

    public static function dismantle(array $ctx, array $data): array
    {
        Core::requirePerm($ctx, 'manufacturing.dismantle');
        Core::assert(! empty($data['product_id']), 'Select the product to dismantle');
        $date = $data['date'] ?? Core::today();

        return Db::tx(function () use ($ctx, $data, $date) {
            $p = Ledger::productState((int) $data['product_id']);
            Core::requireBranch($ctx, $p['branch_id']);
            $fy = Core::fyForDate($date);
            $last = Db::val('SELECT MAX(move_date) FROM stock_movements WHERE product_id=? AND reversed=0', [$p['id']]);
            if ($last && $date < substr($last, 0, 10)) {
                throw new AppError("Dismantling date cannot be before the last transaction of {$p['code']} (".substr($last, 0, 10).')');
            }
            $v = self::sysVoucher($ctx, 'DSM', $date, $p['branch_id'], "Dismantling of {$p['code']}".(! empty($data['remarks']) ? ' - '.$data['remarks'] : ''), ['reference' => $p['code']]);
            $gl = new Gl($v);
            $sw = new StockWriter($ctx, $v);
            $sw->check($p, ['available', 'damaged', 'returned'], $p['branch_id']);
            $d = Db::one('SELECT * FROM divisions WHERE code=?', [$p['division_code']]);
            $cost = $p['bal']['cost'] > 0 ? $p['bal']['cost'] : (float) $p['cost'];
            $sw->move($p, -1, ['pcs' => $p['bal']['pcs'] ?: 1, 'carat' => $p['bal']['carat'], 'weight' => $p['bal']['weight'], 'cost' => $cost], ['status' => 'dismantled', 'type' => 'dismantle_out', 'move_branch_id' => $p['branch_id']]);
            $gl->cr($d['inventory_account_id'], $cost, ['narration' => "Dismantle {$p['code']}"]);
            $dsId = Db::insert('dismantles', ['doc_no' => $v['voucher_no'], 'doc_date' => $date, 'fy_id' => $fy['id'], 'branch_id' => $p['branch_id'], 'product_id' => $p['id'], 'original_cost' => $cost,
                'wastage_wt' => (float) ($data['wastage_wt'] ?? 0), 'wastage_value' => Core::r2($data['wastage_value'] ?? 0), 'charges' => Core::r2($data['charges'] ?? 0), 'charges_party_id' => ($data['charges_party_id'] ?? null) ?: null,
                'voucher_id' => $v['id'], 'remarks' => $data['remarks'] ?? null, 'created_by' => $ctx['user']['id']]);
            $recovered = 0;
            // Q66: stones of pieces dismantled more than a year after they were made / bought get new codes
            $firstIn = Db::val('SELECT MIN(move_date) FROM stock_movements WHERE product_id=? AND direction=1 AND reversed=0', [$p['id']]);
            $newCodeAfter = (int) Core::setting('dismantle_new_code_after_days', '0');
            $giveNewCodes = $newCodeAfter > 0 && $firstIn && (strtotime($date) - strtotime(substr($firstIn, 0, 10))) / 86400 > $newCodeAfter;
            $newCodes = [];
            $currentRate = Core::setting('dismantle_metal_valuation', 'average') === 'current_rate';
            foreach ($data['metals'] ?? [] as $m) {
                if (empty($m['metal_type_id']) || ! (float) ($m['gross_wt'] ?? 0)) {
                    continue;
                }
                $mt = Db::one('SELECT * FROM metal_types WHERE id=?', [$m['metal_type_id']]);
                $purity = TaxEngine::normPurity($m['purity'] ?? 0);
                $pure = Core::r3((float) $m['gross_wt'] * $purity / 1000);
                // Q67: returned metal is valued at the current rate (or the weighted average cost when configured)
                $rate = $currentRate ? (float) $mt['current_rate'] : Ledger::metalAvgCost($m['metal_type_id'], $p['branch_id'], $date);
                $value = isset($m['value']) && $m['value'] !== '' && $m['value'] !== null ? Core::r2($m['value']) : Core::r2($pure * $rate);
                Ledger::metalMove($v, ['metal_type_id' => $m['metal_type_id'], 'purity_id' => ($m['purity_id'] ?? null) ?: null, 'purity' => $purity, 'metal_form' => ($m['metal_form'] ?? null) ?: 'scrap', 'direction' => 1,
                    'gross_wt' => $m['gross_wt'], 'pure_wt' => $pure, 'value' => $value, 'type' => 'dismantle_in', 'party_id' => null]);
                $gl->dr($mt['inventory_account_id'], $value, ['metal_type_id' => $m['metal_type_id'], 'metal_debit' => $pure, 'narration' => "Recovered from {$p['code']}"]);
                Db::insert('dismantle_items', ['dismantle_id' => $dsId, 'item_kind' => 'metal', 'metal_type_id' => $m['metal_type_id'], 'purity_id' => ($m['purity_id'] ?? null) ?: null, 'purity' => $purity, 'gross_wt' => $m['gross_wt'], 'pure_wt' => $pure, 'value' => $value]);
                $recovered += $value;
            }
            foreach ($data['components'] ?? [] as $c) {
                if (empty($c['product_id'])) {
                    continue;
                }
                $cp = Ledger::productState((int) $c['product_id']);
                if (! in_array($cp['status'], ['consumed', 'in_manufacturing'])) {
                    $sw->warn("Component {$cp['code']} is '{$cp['status']}', expected consumed");
                }
                $out = Db::one("SELECT pcs, carat, weight, cost FROM stock_movements WHERE product_id=? AND movement_type='mfg_issue' AND reversed=0 ORDER BY id DESC LIMIT 1", [$cp['id']]);
                $value = isset($c['value']) && $c['value'] !== '' && $c['value'] !== null ? Core::r2($c['value']) : ($out ? (float) $out['cost'] : (float) $cp['cost']);
                $cd = Db::one('SELECT * FROM divisions WHERE code=?', [$cp['division_code']]);
                if ($giveNewCodes) {
                    $cp = self::recodeComponent($ctx, $cp, $p['branch_id']);
                    $newCodes[] = $cp['code'];
                }
                $sw->move($cp, 1, ['pcs' => $out['pcs'] ?? 1, 'carat' => $out['carat'] ?? $cp['carat_wt'], 'weight' => $out['weight'] ?? 0, 'cost' => $value], ['status' => 'available', 'branch_id' => $p['branch_id'], 'move_branch_id' => $p['branch_id'], 'type' => 'dismantle_in', 'productUpdate' => ['job_card_id' => null]]);
                $gl->dr($cd['inventory_account_id'], $value, ['narration' => "{$cp['code']} recovered from {$p['code']}"]);
                Db::insert('dismantle_items', ['dismantle_id' => $dsId, 'item_kind' => 'product', 'product_id' => $cp['id'], 'pcs' => $out['pcs'] ?? 1, 'carat' => $out['carat'] ?? 0, 'value' => $value]);
                $recovered += $value;
            }
            $wastage = Core::r2($data['wastage_value'] ?? 0);
            if ($wastage) {
                $gl->dr(Core::acc('WASTAGE'), $wastage, ['narration' => 'Wastage '.($data['wastage_wt'] ?? 0)." g on {$p['code']}"]);
            }
            $loss = Core::r2($cost - $recovered - $wastage);
            if ($loss > 0) {
                $gl->dr(Core::acc('DISMANTLE_LOSS'), $loss, ['narration' => "Labour / setting cost written off on dismantling {$p['code']}"]);
            } elseif ($loss < 0) {
                $gl->cr(Core::acc('STOCK_GAIN'), -$loss, ['narration' => "Gain on dismantling {$p['code']}"]);
            }
            if ((float) ($data['charges'] ?? 0)) {
                $credit = ! empty($data['charges_party_id']) ? (int) Db::val('SELECT account_id FROM parties WHERE id=?', [$data['charges_party_id']]) : Core::acc('ACCRUED');
                $gl->dr(Core::acc('DISMANTLE_LOSS'), Core::r2($data['charges']), ['narration' => "Dismantling charges {$p['code']}"]);
                $gl->cr($credit, Core::r2($data['charges']), ['party_id' => ($data['charges_party_id'] ?? null) ?: null, 'narration' => "Dismantling charges {$p['code']}"]);
            }
            Ledger::enforceWarnings($ctx, $sw->warnings, $data['confirm_negative'] ?? false);
            $gl->flush();
            Db::update('dismantles', ['recovered_value' => Core::r2($recovered), 'loss_value' => Core::r2(max(0, $loss))], 'id=?', [$dsId]);
            Db::update('vouchers', ['net_total' => $cost, 'base_net_total' => $cost, 'gross_total' => $cost], 'id=?', [$v['id']]);
            Core::audit($ctx, 'dismantle', 'product', $p['id'], ['code' => $p['code'], 'voucher' => $v['voucher_no'], 'cost' => $cost, 'recovered' => $recovered, 'loss' => $loss]);

            return ['id' => $dsId, 'voucher_no' => $v['voucher_no'], 'cost' => $cost, 'recovered' => Core::r2($recovered), 'loss' => Core::r2($loss), 'new_codes' => $newCodes];
        });
    }

    /** Copies a recovered component to a new code (original code + R1, R2, ...); the old code stays consumed. */
    private static function recodeComponent(array $ctx, array $component, $branchId): array
    {
        $n = 1;
        do {
            $code = $component['code'].'R'.$n++;
        } while (Db::one('SELECT 1 FROM products WHERE code=?', [$code]));
        $copy = array_diff_key($component, array_flip(['id', 'bal', 'created_at', 'updated_at', 'updated_by', 'job_card_id', 'consignee_id', 'barcode']));
        $copy = array_merge($copy, ['code' => $code, 'barcode' => $code, 'status' => 'draft', 'branch_id' => $branchId, 'created_by' => $ctx['user']['id'],
            'remarks' => trim(($component['remarks'] ?? '')." Recovered on dismantling; previously code {$component['code']}.")]);
        $copy = array_filter($copy, fn ($x) => $x !== null);
        $id = Db::insert('products', $copy);
        Core::audit($ctx, 'recode_on_dismantle', 'product', $id, ['code' => $code, 'from' => $component['code']]);

        return Ledger::productState($id);
    }

    public static function dismantleList(array $ctx): array
    {
        Core::requirePerm($ctx, 'manufacturing.view');

        return Db::query('SELECT d.*, p.code product_code, p.description, b.code branch_code FROM dismantles d JOIN products p ON p.id=d.product_id JOIN branches b ON b.id=d.branch_id ORDER BY d.id DESC');
    }
}
