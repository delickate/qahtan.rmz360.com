<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Gl;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** PDC register, FY closing, settings, audit, dashboard, backup/restore, import (port of main/services/admin.js). */
class Admin
{
    // ---------------- PDC ----------------
    public static function pdcList(array $ctx, array $f = []): array
    {
        Core::requirePerm($ctx, 'accounting.view');
        $w = ['1=1'];
        $p = [];
        if (! empty($f['status'])) {
            $w[] = 'd.status=?';
            $p[] = $f['status'];
        }
        if (! empty($f['direction'])) {
            $w[] = 'd.direction=?';
            $p[] = $f['direction'];
        }
        if (! empty($f['due_by'])) {
            $w[] = 'd.cheque_date<=?';
            $p[] = $f['due_by'];
        }

        return Db::query('SELECT d.*, v.voucher_no, v.voucher_date, pa.name party_name, b.code branch_code, s.voucher_no settle_no
            FROM pdcs d JOIN vouchers v ON v.id=d.voucher_id LEFT JOIN parties pa ON pa.id=d.party_id JOIN branches b ON b.id=d.branch_id LEFT JOIN vouchers s ON s.id=d.settle_voucher_id
            WHERE '.implode(' AND ', $w)." AND v.status='posted' ORDER BY d.cheque_date", $p);
    }

    public static function pdcAction(array $ctx, int $id, array $a)
    {
        Core::requirePerm($ctx, 'accounting.pdc');
        $action = $a['action'] ?? '';
        $date = ($a['date'] ?? null) ?: Core::today();

        return Db::tx(function () use ($ctx, $id, $a, $action, $date) {
            $d = Db::one('SELECT * FROM pdcs WHERE id=? FOR UPDATE', [$id]);
            Core::assert($d, 'PDC not found');
            if ($action === 'deposit') {
                Core::assert($d['status'] === 'pending', 'Only pending cheques can be deposited');
                Db::update('pdcs', ['status' => 'deposited', 'status_date' => $date, 'bank_account_id' => ($a['bank_account_id'] ?? null) ?: null, 'remarks' => $a['remarks'] ?? null], 'id=?', [$id]);
                Core::audit($ctx, 'pdc_deposit', 'pdc', $id);

                return true;
            }
            Core::assert(in_array($d['status'], ['pending', 'deposited']), 'Cheque is already '.$d['status']);
            $fy = Core::fyForDate($date);
            $party = $d['party_id'] ? Db::one('SELECT * FROM parties WHERE id=?', [$d['party_id']]) : null;
            $no = Core::nextDocNo('PDS', 'PDS', $fy);
            $vid = Db::insert('vouchers', ['voucher_type' => 'PDS', 'voucher_no' => $no, 'voucher_date' => $date, 'fy_id' => $fy['id'], 'branch_id' => $d['branch_id'], 'party_id' => $d['party_id'],
                'party_name' => $party['name'] ?? null, 'narration' => "PDC {$d['cheque_no']} $action".(! empty($a['remarks']) ? ' - '.$a['remarks'] : ''), 'net_total' => $d['amount'], 'base_net_total' => $d['amount'],
                'status' => 'posted', 'created_by' => $ctx['user']['id'], 'posted_by' => $ctx['user']['id'], 'posted_at' => Core::now(), 'linked_voucher_id' => $d['voucher_id']]);
            $v = Db::one('SELECT * FROM vouchers WHERE id=?', [$vid]);
            $gl = new Gl($v);
            $pdcAcc = Core::acc($d['direction'] === 'receipt' ? 'PDC_RECEIVABLE' : 'PDC_PAYABLE');
            $bank = ($a['bank_account_id'] ?? null) ?: ($d['bank_account_id'] ?: Core::acc('BANK_DEFAULT'));
            $po = ['party_id' => $d['party_id']];
            if ($action === 'clear') {
                if ($d['direction'] === 'receipt') {
                    $gl->dr($bank, $d['amount']);
                    $gl->cr($pdcAcc, $d['amount']);
                } else {
                    $gl->dr($pdcAcc, $d['amount']);
                    $gl->cr($bank, $d['amount']);
                }
            } elseif (in_array($action, ['bounce', 'return'])) {
                Core::assert($party, 'Party missing on PDC');
                if ($d['direction'] === 'receipt') {
                    $gl->dr($party['account_id'], $d['amount'], $po);
                    $gl->cr($pdcAcc, $d['amount']);
                } else {
                    $gl->dr($pdcAcc, $d['amount']);
                    $gl->cr($party['account_id'], $d['amount'], $po);
                }
            } else {
                throw new AppError('Unknown action');
            }
            $gl->flush();
            Db::update('pdcs', ['status' => $action === 'clear' ? 'cleared' : ($action === 'bounce' ? 'bounced' : 'returned'), 'status_date' => $date, 'settle_voucher_id' => $vid, 'remarks' => ($a['remarks'] ?? null) ?: $d['remarks']], 'id=?', [$id]);
            Core::audit($ctx, 'pdc_'.$action, 'pdc', $id, ['voucher' => $no]);

            return ['voucher_no' => $no];
        });
    }

    // ---------------- Financial year ----------------
    public static function fyClose(array $ctx, int $fyId): array
    {
        Core::requirePerm($ctx, 'fy.manage');

        return Db::tx(function () use ($ctx, $fyId) {
            $fy = Db::one('SELECT * FROM financial_years WHERE id=? FOR UPDATE', [$fyId]);
            Core::assert($fy && $fy['status'] === 'open', 'Financial year is not open');
            $drafts = Db::val("SELECT COUNT(*) FROM vouchers WHERE fy_id=? AND status='draft'", [$fyId]);
            if ($drafts) {
                throw new AppError("$drafts draft voucher(s) exist in {$fy['name']}. Post or cancel them before closing.");
            }
            if (! Db::one('SELECT id FROM financial_years WHERE start_date>? ORDER BY start_date LIMIT 1', [$fy['end_date']])) {
                throw new AppError('Create the next financial year before closing this one');
            }
            $rows = Db::query("SELECT g.account_id, g.branch_id, SUM(g.debit-g.credit) bal FROM gl_entries g JOIN accounts a ON a.id=g.account_id
                WHERE a.type IN ('income','expense') AND g.entry_date BETWEEN ? AND ? AND g.cancelled=0 GROUP BY g.account_id, g.branch_id HAVING ABS(bal)>0.004", [$fy['start_date'], $fy['end_date']]);
            $no = 'FYC-'.substr($fy['start_date'], 2, 2).'0001';
            $vid = Db::insert('vouchers', ['voucher_type' => 'FYC', 'voucher_no' => $no, 'voucher_date' => $fy['end_date'], 'fy_id' => $fy['id'], 'branch_id' => $ctx['branchId'],
                'narration' => "Year end closing {$fy['name']} - transfer of profit / loss to retained earnings", 'status' => 'posted', 'created_by' => $ctx['user']['id'], 'posted_by' => $ctx['user']['id'], 'posted_at' => Core::now()]);
            $v = Db::one('SELECT * FROM vouchers WHERE id=?', [$vid]);
            $gl = new Gl($v);
            $re = Core::acc('RETAINED');
            $byBranch = [];
            foreach ($rows as $r) {
                $gl->add($r['account_id'], $r['bal'] < 0 ? -$r['bal'] : 0, $r['bal'] > 0 ? $r['bal'] : 0, ['branch_id' => $r['branch_id'], 'narration' => 'Closing']);
                $byBranch[$r['branch_id']] = ($byBranch[$r['branch_id']] ?? 0) + $r['bal'];
            }
            $profit = 0;
            foreach ($byBranch as $b => $bal) {
                $gl->add($re, $bal > 0 ? $bal : 0, $bal < 0 ? -$bal : 0, ['branch_id' => (int) $b, 'narration' => 'Net result '.$fy['name']]);
                $profit -= $bal;
            }
            $gl->flush(['is_closing' => true]);
            Db::update('vouchers', ['net_total' => Core::r2($profit), 'base_net_total' => Core::r2($profit)], 'id=?', [$vid]);
            Db::update('financial_years', ['status' => 'closed', 'closed_at' => Core::now(), 'closed_by' => $ctx['user']['id'], 'closing_voucher_id' => $vid], 'id=?', [$fyId]);
            Core::audit($ctx, 'fy_close', 'financial_year', $fyId, ['profit' => Core::r2($profit)]);

            return ['profit' => Core::r2($profit), 'voucher_no' => $no];
        });
    }

    public static function fyReopen(array $ctx, int $fyId, $reason): bool
    {
        Core::requirePerm($ctx, 'fy.manage');
        Core::assert($reason, 'Reason required');

        return Db::tx(function () use ($ctx, $fyId, $reason) {
            $fy = Db::one('SELECT * FROM financial_years WHERE id=? FOR UPDATE', [$fyId]);
            Core::assert($fy && $fy['status'] === 'closed', 'Year is not closed');
            if ($fy['closing_voucher_id']) {
                Db::exec('UPDATE gl_entries SET cancelled=1 WHERE voucher_id=?', [$fy['closing_voucher_id']]);
                Db::update('vouchers', ['status' => 'cancelled', 'voucher_no' => 'FYC-X'.(time() % 100000)], 'id=?', [$fy['closing_voucher_id']]);
            }
            Db::update('financial_years', ['status' => 'open', 'closing_voucher_id' => null], 'id=?', [$fyId]);
            Core::audit($ctx, 'fy_reopen', 'financial_year', $fyId, ['reason' => $reason]);

            return true;
        });
    }

    // ---------------- Settings / audit / rates ----------------
    public static function getSettings(array $ctx): array
    {
        Core::requirePerm($ctx, 'master.view');

        return Core::settings(true);
    }

    public static function saveSettings(array $ctx, array $data): bool
    {
        Core::requirePerm($ctx, 'settings.manage');
        foreach ($data as $k => $v) {
            Db::exec('INSERT INTO settings (k, v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, $v === null ? '' : (string) $v]);
        }
        Core::clearCaches();
        Core::audit($ctx, 'update', 'settings', null, array_keys($data));

        return true;
    }

    public static function setMetalRate(array $ctx, int $metalTypeId, $rate): bool
    {
        Core::requirePerm($ctx, 'master.edit');
        Db::update('metal_types', ['current_rate' => (float) $rate], 'id=?', [$metalTypeId]);
        Db::insert('metal_rates', ['metal_type_id' => $metalTypeId, 'rate_date' => Core::today(), 'rate' => (float) $rate, 'created_by' => $ctx['user']['id']]);
        Core::audit($ctx, 'metal_rate', 'metal_type', $metalTypeId, ['rate' => $rate]);

        return true;
    }

    public static function auditList(array $ctx, array $f = []): array
    {
        Core::requirePerm($ctx, 'audit.view');
        $w = ['1=1'];
        $p = [];
        if (! empty($f['from'])) {
            $w[] = 'a.created_at>=?';
            $p[] = $f['from'];
        }
        if (! empty($f['to'])) {
            $w[] = 'a.created_at<?';
            $p[] = $f['to'].' 23:59:59';
        }
        if (! empty($f['username'])) {
            $w[] = 'a.username LIKE ?';
            $p[] = '%'.$f['username'].'%';
        }
        if (! empty($f['entity'])) {
            $w[] = 'a.entity=?';
            $p[] = $f['entity'];
        }
        if (! empty($f['action'])) {
            $w[] = 'a.action LIKE ?';
            $p[] = '%'.$f['action'].'%';
        }

        return Db::query('SELECT a.id, a.created_at, a.username, a.action, a.entity, a.entity_id, b.code branch, a.pc_name, CAST(a.details AS CHAR) details
            FROM audit_logs a LEFT JOIN branches b ON b.id=a.branch_id WHERE '.implode(' AND ', $w).' ORDER BY a.id DESC LIMIT 3000', $p);
    }

    // ---------------- Dashboard ----------------
    public static function dashboard(array $ctx): array
    {
        Core::requirePerm($ctx, 'dashboard.view');
        $b = $ctx['branchId'];
        $t0 = Core::today();
        $m0 = substr($t0, 0, 8).'01';
        $st = "(SELECT code FROM voucher_types WHERE category='sales')";
        $sales = fn ($from) => Db::one("SELECT COUNT(*) n, COALESCE(SUM(base_net_total),0) amt FROM vouchers WHERE status='posted' AND branch_id=? AND voucher_date BETWEEN ? AND ? AND voucher_type IN $st", [$b, $from, $t0]);
        $hr = Core::hasPerm($ctx, 'hr.view');
        $stock = Db::query("SELECT d.code, d.name, COUNT(p.id) codes, COALESCE(SUM(p.cost),0) cost FROM divisions d LEFT JOIN products p ON p.division_code=d.code AND p.status IN ('available','reserved') AND p.branch_id=?
                WHERE d.has_codes=1 GROUP BY d.code, d.name, d.sort_order ORDER BY d.sort_order", [$b]);
        if (! Core::hasPerm($ctx, 'cost.view')) {
            foreach ($stock as &$row) {
                $row['cost'] = null;
            }
        }
        unset($row);

        return [
            'todaySales' => $sales($t0), 'monthSales' => $sales($m0),
            'stock' => $stock,
            'metal' => Db::query('SELECT mt.name, COALESCE(SUM(m.direction*m.gross_wt),0) gross, COALESCE(SUM(m.direction*m.pure_wt),0) pure FROM metal_types mt
                LEFT JOIN metal_movements m ON m.metal_type_id=mt.id AND m.reversed=0 AND m.branch_id=? GROUP BY mt.id, mt.name, mt.sort_order ORDER BY mt.sort_order', [$b]),
            'receivable' => Core::r2(Db::val("SELECT COALESCE(SUM(g.debit-g.credit),0) FROM gl_entries g JOIN accounts a ON a.id=g.account_id JOIN accounts p ON p.id=a.parent_id WHERE p.system_key='DEBTORS' AND g.cancelled=0")),
            'payable' => Core::r2(Db::val("SELECT COALESCE(SUM(g.credit-g.debit),0) FROM gl_entries g JOIN accounts a ON a.id=g.account_id JOIN accounts p ON p.id=a.parent_id WHERE p.system_key IN ('CREDITORS','WORKERS') AND g.cancelled=0")),
            'pdcDue' => Db::query("SELECT d.direction, d.cheque_no, d.cheque_date, d.amount, p.name party FROM pdcs d LEFT JOIN parties p ON p.id=d.party_id
                WHERE d.status IN ('pending','deposited') AND d.cheque_date<=DATE_ADD(CURDATE(), INTERVAL 7 DAY) ORDER BY d.cheque_date LIMIT 20"),
            'pending' => Db::query("SELECT v.id, v.voucher_type, v.voucher_no, v.voucher_date, v.party_name, v.base_net_total FROM vouchers v WHERE v.approval_status='pending' AND v.status='draft' ORDER BY v.id DESC LIMIT 20"),
            'transfers' => Db::query("SELECT v.id, v.voucher_no, v.voucher_date, b.code from_branch FROM vouchers v JOIN branches b ON b.id=v.branch_id WHERE v.voucher_type='BTO' AND v.status='posted' AND v.transfer_status='in_transit' AND v.to_branch_id=?", [$b]),
            'jobs' => (int) Db::val("SELECT COUNT(*) FROM job_cards WHERE status IN ('draft','in_progress')"),
            'expiring' => $hr ? Db::query("SELECT full_name, 'Passport' doc, passport_expiry exp FROM employees WHERE status='active' AND passport_expiry<=DATE_ADD(CURDATE(), INTERVAL 60 DAY)
                UNION ALL SELECT full_name, 'Visa', visa_expiry FROM employees WHERE status='active' AND visa_expiry<=DATE_ADD(CURDATE(), INTERVAL 60 DAY)
                UNION ALL SELECT full_name, 'Emirates ID', emirates_id_expiry FROM employees WHERE status='active' AND emirates_id_expiry<=DATE_ADD(CURDATE(), INTERVAL 60 DAY)
                UNION ALL SELECT full_name, 'Labour Card', labour_card_expiry FROM employees WHERE status='active' AND labour_card_expiry<=DATE_ADD(CURDATE(), INTERVAL 60 DAY) ORDER BY exp") : [],
            'trend' => Db::query("SELECT DATE_FORMAT(voucher_date,'%Y-%m') m, COALESCE(SUM(base_net_total),0) amt FROM vouchers WHERE status='posted' AND branch_id=? AND voucher_type IN $st
                AND voucher_date>=DATE_SUB(CURDATE(), INTERVAL 11 MONTH) GROUP BY m ORDER BY m", [$b]),
            'rates' => Db::query('SELECT id, name, current_rate FROM metal_types WHERE is_active=1 ORDER BY sort_order'),
        ];
    }

    // ---------------- Backup / Restore ----------------
    private static function mysqlBin(): string
    {
        $c = [Core::setting('mysql_bin', '')];
        foreach (glob('C:/wamp64/bin/mysql/*/bin') ?: [] as $d) {
            $c[] = $d;
        }
        $c[] = 'C:/Program Files/MySQL/MySQL Server 8.0/bin';
        foreach (array_reverse(array_filter($c)) as $d) {
            if (is_file(rtrim($d, '\\/').'/mysqldump.exe') || is_file(rtrim($d, '\\/').'/mysqldump')) {
                return rtrim($d, '\\/');
            }
        }
        throw new AppError('mysqldump not found. Set "MySQL bin folder" in Settings.');
    }

    private static function dbArgs(): array
    {
        $c = config('database.connections.mysql');
        $a = ['-h', $c['host'], '-P', (string) $c['port'], '-u', $c['username']];
        if ($c['password'] !== '' && $c['password'] !== null) {
            $a[] = '-p'.$c['password'];
        }

        return [$a, $c['database']];
    }

    public static function backupToFile(array $ctx): string
    {
        Core::requirePerm($ctx, 'backup.manage');
        [$args, $dbName] = self::dbArgs();
        $file = storage_path('app/private/backups/qahtan-backup-'.date('Y-m-d-His').'.sql');
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        $cmd = array_merge([self::mysqlBin().'/mysqldump'], $args, ['--single-transaction', '--routines', '--default-character-set=utf8mb4', '--result-file='.$file, $dbName]);
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($p) !== 0) {
            throw new AppError('Backup failed: '.substr(preg_replace('/.*Using a password.*\n?/', '', $err), 0, 500));
        }
        Core::audit($ctx, 'backup', 'database', null, ['file' => $file, 'channel' => 'web']);

        return $file;
    }

    public static function restoreFromFile(array $ctx, string $file): bool
    {
        Core::requirePerm($ctx, 'backup.manage');
        Core::assert(is_file($file), 'Backup file not found');
        [$args, $dbName] = self::dbArgs();
        $cmd = array_merge([self::mysqlBin().'/mysql'], $args, ['--default-character-set=utf8mb4', $dbName]);
        $p = proc_open($cmd, [0 => ['file', $file, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($p) !== 0) {
            throw new AppError('Restore failed: '.substr(preg_replace('/.*Using a password.*\n?/', '', $err), 0, 500));
        }
        Core::clearCaches();
        Core::audit($ctx, 'restore', 'database', null, ['file' => basename($file), 'channel' => 'web']);

        return true;
    }

    // ---------------- Import ----------------
    const IMPORTS = [
        'products' => ['perm' => 'products.edit', 'columns' => ['code', 'division_code', 'description', 'category', 'brand', 'product_type', 'item_condition', 'metal', 'purity', 'gross_wt', 'net_wt', 'stone_wt', 'diamond_wt',
            'colorstone_wt', 'carat_wt', 'pcs', 'certificate_no', 'laboratory', 'serial_no', 'model_no', 'supplier_code', 'purchase_date', 'purchase_invoice_no', 'cost', 'tag_description', 'tag_amount',
            'selling_amount', 'tag_price', 'branch_code', 'remarks', 'opening_stock']],
        'customers' => ['perm' => 'parties.edit', 'columns' => ['code', 'name', 'address', 'country', 'phone', 'mobile', 'email', 'trn', 'vat_registered', 'credit_limit', 'payment_terms', 'currency', 'contact_person', 'remarks']],
        'suppliers' => ['perm' => 'parties.edit', 'columns' => ['code', 'name', 'address', 'country', 'phone', 'mobile', 'email', 'trn', 'vat_registered', 'credit_limit', 'payment_terms', 'currency', 'contact_person', 'remarks']],
        'opening_balances' => ['perm' => 'accounting.create', 'columns' => ['account_code', 'debit', 'credit', 'metal', 'metal_debit_gms', 'metal_credit_gms', 'narration']],
        'opening_metal' => ['perm' => 'metal.create', 'columns' => ['metal', 'purity_code', 'purity', 'form', 'gross_wt', 'value', 'branch_code']],
    ];

    public static function templateFile(string $kind): string
    {
        $def = self::IMPORTS[$kind] ?? null;
        Core::assert($def, 'Unknown import type');
        $s = new Spreadsheet;
        $s->getActiveSheet()->setTitle(substr($kind, 0, 31))->fromArray([$def['columns']]);
        $file = storage_path("app/private/import-$kind.xlsx");
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        (new Xlsx($s))->save($file);

        return $file;
    }

    private static function normKey($k): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $k))), '_');
    }

    private static function readSheet(string $file): array
    {
        $sheet = IOFactory::load($file)->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);
        if (! $rows) {
            return [];
        }
        $head = array_map([self::class, 'normKey'], array_shift($rows));
        $out = [];
        foreach ($rows as $r) {
            if (! array_filter($r, fn ($x) => $x !== null && $x !== '')) {
                continue;
            }
            $o = [];
            foreach ($head as $i => $k) {
                if ($k !== '') {
                    $o[$k] = is_string($r[$i] ?? null) ? trim($r[$i]) : ($r[$i] ?? '');
                }
            }
            $out[] = $o;
        }

        return $out;
    }

    private static function toDate($v): ?string
    {
        if (! $v) {
            return null;
        }
        $s = (string) $v;
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/', $s, $m)) {
            return sprintf('%s-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s, $m)) {
            return $m[0];
        }
        $t = strtotime($s);

        return $t ? date('Y-m-d', $t) : null;
    }

    private static function num($v): ?float
    {
        if ($v === '' || $v === null) {
            return null;
        }

return (float) str_replace(',', '', (string) $v);
    }

    public static function importData(array $ctx, string $kind, string $file, array $opts = []): array
    {
        $def = self::IMPORTS[$kind] ?? null;
        Core::assert($def, 'Unknown import type');
        Core::requirePerm($ctx, $def['perm']);
        $rows = self::readSheet($file);
        Core::assert($rows, 'The file has no data rows');
        $res = ['total' => count($rows), 'ok' => 0, 'errors' => []];
        $branches = Db::query('SELECT id, code FROM branches');
        $brId = function ($c) use ($branches, $ctx) {
            foreach ($branches as $b) {
                if (strcasecmp($b['code'], (string) $c) === 0) {
                    return $b['id'];
                }
            }

return $ctx['branchId'];
        };
        $metals = Db::query('SELECT id, code, name FROM metal_types');
        $metalId = function ($c) use ($metals) {
            foreach ($metals as $m) {
                if (strcasecmp($m['code'], (string) $c) === 0 || strcasecmp($m['name'], (string) $c) === 0) {
                    return $m['id'];
                }
            }

return null;
        };
        $date = ($opts['date'] ?? null) ?: Core::today();

        if ($kind === 'products') {
            $opening = [];
            foreach ($rows as $i => $r) {
                try {
                    Core::assert(! empty($r['code']), 'code missing');
                    $sup = ! empty($r['supplier_code']) ? Db::val('SELECT id FROM parties WHERE code=?', [$r['supplier_code']]) : null;
                    $d = array_merge($r, ['division_code' => strtoupper((string) (($r['division_code'] ?? '') ?: ($opts['division'] ?? ''))), 'metal_type_id' => $metalId($r['metal'] ?? null), 'supplier_id' => $sup,
                        'branch_id' => $brId($r['branch_code'] ?? null), 'purchase_date' => self::toDate($r['purchase_date'] ?? null), 'item_condition' => preg_match('/second/i', (string) ($r['item_condition'] ?? '')) ? 'second_hand' : 'new']);
                    foreach (['gross_wt', 'net_wt', 'stone_wt', 'diamond_wt', 'colorstone_wt', 'carat_wt', 'pcs', 'cost', 'tag_amount', 'selling_amount', 'tag_price', 'purity'] as $k) {
                        $d[$k] = self::num($r[$k] ?? null);
                    }
                    if ($d['pcs'] === null) {
                        $d['pcs'] = 1;
                    }
                    $saved = Products::save($ctx, $d);
                    if (preg_match('/^(1|y|yes|true)$/i', (string) (($r['opening_stock'] ?? '') ?: ($opts['opening_stock'] ?? '')))) {
                        $opening[$d['branch_id']][] = $saved['id'];
                    }
                    $res['ok']++;
                } catch (\Throwable $e) {
                    $res['errors'][] = 'Row '.($i + 2).': '.$e->getMessage();
                }
            }
            foreach ($opening as $b => $ids) {
                try {
                    $v = Products::openingStock($ctx, $ids, $date, (int) $b);
                    $res['opening'][] = $v['voucher_no'];
                } catch (\Throwable $e) {
                    $res['errors'][] = 'Opening stock: '.$e->getMessage();
                }
            }
        } elseif ($kind === 'customers' || $kind === 'suppliers') {
            foreach ($rows as $i => $r) {
                try {
                    Core::assert(! empty($r['code']) && ! empty($r['name']), 'code and name required');
                    $ex = Db::val('SELECT id FROM parties WHERE code=?', [$r['code']]);
                    Masters::save($ctx, $kind, array_merge($r, ['id' => $ex ?: null, 'vat_registered' => preg_match('/^(1|y|yes|true)$/i', (string) ($r['vat_registered'] ?? '')) ? 1 : 0, 'currency' => ($r['currency'] ?? '') ?: 'AED', 'is_active' => 1]));
                    $res['ok']++;
                } catch (\Throwable $e) {
                    $res['errors'][] = 'Row '.($i + 2).': '.$e->getMessage();
                }
            }
        } elseif ($kind === 'opening_balances') {
            $lines = [];
            foreach ($rows as $i => $r) {
                $a = Db::one('SELECT id, is_group FROM accounts WHERE code=?', [$r['account_code'] ?? '']);
                if (! $a || $a['is_group']) {
                    $res['errors'][] = 'Row '.($i + 2).': account '.($r['account_code'] ?? '').' not found / is a group';

                    continue;
                }
                $mid = $metalId($r['metal'] ?? null);
                $lines[] = ['line_kind' => 'account', 'account_id' => $a['id'], 'debit' => self::num($r['debit'] ?? 0) ?? 0, 'credit' => self::num($r['credit'] ?? 0) ?? 0, 'description' => ($r['narration'] ?? '') ?: 'Opening balance',
                    'metal_type_id' => $mid, 'extra' => $mid ? ['metal_debit' => self::num($r['metal_debit_gms'] ?? 0) ?? 0, 'metal_credit' => self::num($r['metal_credit_gms'] ?? 0) ?? 0] : []];
            }
            if ($lines) {
                $v = Vouchers::save($ctx, ['voucher_type' => 'AOB', 'voucher_date' => $date, 'branch_id' => $ctx['branchId'], 'narration' => 'Opening balances import', 'lines' => $lines, 'extra' => ['auto_balance' => true], 'post' => true]);
                $res['ok'] = count($lines);
                $res['voucher_no'] = $v['voucher_no'];
            }
        } elseif ($kind === 'opening_metal') {
            $byBranch = [];
            foreach ($rows as $i => $r) {
                $mid = $metalId($r['metal'] ?? null);
                if (! $mid) {
                    $res['errors'][] = 'Row '.($i + 2).': metal '.($r['metal'] ?? '').' not found';

                    continue;
                }
                $pur = ! empty($r['purity_code']) ? Db::one('SELECT * FROM metal_purities WHERE metal_type_id=? AND code=?', [$mid, $r['purity_code']]) : null;
                $byBranch[$brId($r['branch_code'] ?? null)][] = ['line_kind' => 'metal', 'metal_type_id' => $mid, 'purity_id' => $pur['id'] ?? null, 'purity' => self::num($r['purity'] ?? null) ?: ($pur['std_purity'] ?? 0),
                    'metal_form' => ($r['form'] ?? '') ?: 'scrap', 'gross_wt' => self::num($r['gross_wt'] ?? 0), 'amount' => self::num($r['value'] ?? 0) ?? 0, 'rate_basis' => 'lump'];
            }
            foreach ($byBranch as $b => $lines) {
                try {
                    $v = Vouchers::save($ctx, ['voucher_type' => 'OPM', 'voucher_date' => $date, 'branch_id' => (int) $b, 'narration' => 'Opening metal import', 'lines' => $lines, 'post' => true]);
                    $res['ok'] += count($lines);
                    $res['voucher_no'] = $v['voucher_no'];
                } catch (\Throwable $e) {
                    $res['errors'][] = $e->getMessage();
                }
            }
        }
        Core::audit($ctx, 'import', $kind, null, ['file' => basename($file), 'ok' => $res['ok'], 'errors' => count($res['errors'])]);

        return $res;
    }
}
