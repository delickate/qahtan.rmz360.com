<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;

/** Report registry (port of main/services/reports.js). Parameter definitions: resources/erp/reports.json */
class Reports
{
    private static ?array $defs = null;

    /** Columns holding cost or profit - shown only to owners and accountants (questionnaire Q127). */
    private const COST_COLUMNS = ['cost', 'gp', 'gp_pct', 'bal_cost', 'profit'];

    public static function defs(): array
    {
        if (self::$defs === null) {
            self::$defs = json_decode(file_get_contents(resource_path('erp/reports.json')), true);
        }

        return self::$defs;
    }

    public static function catalogue(array $ctx): array
    {
        $out = [];
        foreach (self::defs() as $k => $r) {
            if (Core::hasPerm($ctx, $r['perm']) && (empty($r['costReport']) || Core::hasPerm($ctx, 'reports.profit'))) {
                $out[] = ['key' => $k, 'title' => $r['title'], 'group' => $r['group'], 'params' => $r['params']];
            }
        }

        return $out;
    }

    public static function run(array $ctx, string $key, array $params): array
    {
        $r = self::defs()[$key] ?? null;
        if (! $r) {
            throw new AppError('Unknown report');
        }
        Core::requirePerm($ctx, $r['perm']);
        if (! empty($r['costReport'])) {
            Core::requirePerm($ctx, 'reports.profit');
        }
        $p = $params;
        if (empty($p['to'])) {
            $p['to'] = Core::today();
        }
        if (empty($p['from'])) {
            $p['from'] = substr($p['to'], 0, 4).'-01-01';
        }
        $b = isset($p['branch_ids']) ? (array) $p['branch_ids'] : [];
        $b = array_values(array_filter(array_map('intval', $b)));
        if ($b) {
            $b = array_values(array_filter($b, fn ($x) => $ctx['user']['all_branches'] || in_array($x, $ctx['user']['branches'], true)));
        } elseif (! $ctx['user']['all_branches']) {
            $b = $ctx['user']['branches'];
        }
        $p['branch_ids'] = $b;
        $method = 'r_'.$key;
        $res = self::$method($ctx, $p);
        if (! Core::hasPerm($ctx, 'reports.profit') && isset($res['columns'])) {
            $res['columns'] = array_values(array_filter($res['columns'], fn ($c) => ! in_array($c['key'] ?? '', self::COST_COLUMNS, true)));
            $res['rows'] = array_map(fn ($row) => array_diff_key($row, array_flip(self::COST_COLUMNS)), $res['rows'] ?? []);
        }

        return array_merge(['title' => $r['title'], 'params' => $p], $res);
    }

    // ---------------------------------------------------------- helpers
    private static function bf(array $p, string $col, array &$params): string
    {
        if (! empty($p['branch_ids'])) {
            array_push($params, ...$p['branch_ids']);

            return " AND $col IN (".Db::in($p['branch_ids']).')';
        }

        return '';
    }

    private static function money($k, $l, $t = true)
    {
        return ['key' => $k, 'label' => $l, 'type' => 'money', 'total' => $t];
    }

    private static function wt($k, $l, $t = true)
    {
        return ['key' => $k, 'label' => $l, 'type' => 'wt', 'total' => $t];
    }

    private static function txt($k, $l, $w = null)
    {
        return ['key' => $k, 'label' => $l, 'type' => 'text', 'width' => $w];
    }

    private static function dt($k, $l = 'Date')
    {
        return ['key' => $k, 'label' => $l, 'type' => 'date'];
    }

    private static function num($k, $l, $t = false)
    {
        return ['key' => $k, 'label' => $l, 'type' => 'num', 'total' => $t];
    }

    private static function drcr($n): string
    {
        return trim(number_format(abs($n), 2).' '.($n > 0.004 ? 'DR' : ($n < -0.004 ? 'CR' : '')));
    }

    private static function mtxt($n): string
    {
        return trim(number_format(abs($n), 3, '.', '').' '.($n > 0.0005 ? 'DR' : ($n < -0.0005 ? 'CR' : '')));
    }

    private static function nz($v)
    {
        return $v ? $v : null;
    }

    // ---------------------------------------------------------- ledger / SOA
    private static function r_soa(array $ctx, array $p): array
    {
        return self::ledger($p);
    }

    private static function r_general_ledger(array $ctx, array $p): array
    {
        return self::ledger($p);
    }

    private static function ledger(array $p): array
    {
        Core::assert(! empty($p['account_id']) || ! empty($p['party_id']), 'Select an account or party');
        $acc = ! empty($p['party_id'])
            ? Db::one('SELECT a.*, pa.address, pa.country, pa.phone, pa.mobile, pa.email, pa.trn FROM parties pa JOIN accounts a ON a.id=pa.account_id WHERE pa.id=?', [$p['party_id']])
            : Db::one('SELECT a.*, pa.address, pa.country, pa.phone, pa.mobile, pa.email, pa.trn FROM accounts a LEFT JOIN parties pa ON pa.account_id=a.id WHERE a.id=?', [$p['account_id']]);
        Core::assert($acc, 'Account not found');
        $ids = $acc['is_group'] ? array_column(Db::query('WITH RECURSIVE t AS (SELECT id FROM accounts WHERE id=? UNION ALL SELECT a.id FROM accounts a JOIN t ON a.parent_id=t.id) SELECT id FROM t', [$acc['id']]), 'id') : [$acc['id']];
        $af = ' AND g.account_id IN ('.Db::in($ids).')';
        $mt = ! empty($p['metal_type_id']) ? (int) $p['metal_type_id'] : 0;
        $op = ['bal' => 0, 'mbal' => 0];
        if (empty($p['exclude_opening'])) {
            $prm = array_merge($ids, [$p['from']]);
            $bs = self::bf($p, 'g.branch_id', $prm);
            $op = Db::one("SELECT COALESCE(SUM(g.debit-g.credit),0) bal, COALESCE(SUM(CASE WHEN g.metal_type_id=$mt THEN g.metal_debit-g.metal_credit ELSE 0 END),0) mbal FROM gl_entries g WHERE g.cancelled=0 $af AND g.entry_date<? $bs", $prm);
        }
        $prm = array_merge($ids, [$p['from'], $p['to']]);
        $bs = self::bf($p, 'g.branch_id', $prm);
        $order = ($p['order_by'] ?? '') === 'doc' ? 'g.voucher_no, g.id' : 'g.entry_date, g.id';
        $rows = Db::query("SELECT g.entry_date, g.voucher_type, g.voucher_no, g.voucher_id, b.code branch, g.narration, g.debit, g.credit, g.metal_type_id, g.metal_debit, g.metal_credit, v.supplier_invoice_no, a.code acc_code
            FROM gl_entries g JOIN branches b ON b.id=g.branch_id JOIN accounts a ON a.id=g.account_id LEFT JOIN vouchers v ON v.id=g.voucher_id
            WHERE g.cancelled=0 $af AND g.entry_date BETWEEN ? AND ? $bs ".(! empty($p['exclude_opening']) ? 'AND g.is_opening=0' : '')." ORDER BY $order", $prm);
        $bal = (float) $op['bal'];
        $mbal = (float) $op['mbal'];
        $out = [['_bold' => true, 'particulars' => 'Balance Brought Forward', 'balance' => $bal, 'balance_txt' => self::drcr($bal), 'mbalance' => $mbal, 'mbalance_txt' => $mt ? self::mtxt($mbal) : '']];
        $tdr = 0;
        $tcr = 0;
        $tmd = 0;
        $tmc = 0;
        foreach ($rows as $r) {
            $md = $mt && (int) $r['metal_type_id'] === $mt ? (float) $r['metal_debit'] : 0;
            $mc = $mt && (int) $r['metal_type_id'] === $mt ? (float) $r['metal_credit'] : 0;
            $bal += $r['debit'] - $r['credit'];
            $mbal += $md - $mc;
            $tdr += $r['debit'];
            $tcr += $r['credit'];
            $tmd += $md;
            $tmc += $mc;
            $out[] = ['date' => $r['entry_date'], 'doc_ref' => $r['voucher_no'], 'voucher_id' => $r['voucher_id'], 'voucher_type' => $r['voucher_type'], 'branch' => $r['branch'],
                'particulars' => ($r['narration'] ?? '').(! empty($p['show_supplier_inv']) && $r['supplier_invoice_no'] ? " [Inv {$r['supplier_invoice_no']}]" : '').(count($ids) > 1 ? " ({$r['acc_code']})" : ''),
                'debit' => self::nz($r['debit']), 'credit' => self::nz($r['credit']), 'balance' => Core::r2($bal), 'balance_txt' => self::drcr(Core::r2($bal)),
                'mdebit' => self::nz($md), 'mcredit' => self::nz($mc), 'mbalance' => Core::r3($mbal), 'mbalance_txt' => $mt ? self::mtxt($mbal) : ''];
        }
        $out[] = ['_bold' => true, '_total' => true, 'particulars' => 'Balance Carried Forward', 'debit' => Core::r2($tdr), 'credit' => Core::r2($tcr), 'balance' => Core::r2($bal), 'balance_txt' => self::drcr(Core::r2($bal)),
            'mdebit' => self::nz(Core::r3($tmd)), 'mcredit' => self::nz(Core::r3($tmc)), 'mbalance_txt' => $mt ? self::mtxt($mbal) : ''];
        $metalName = $mt ? Db::val('SELECT name FROM metal_types WHERE id=?', [$mt]) : null;
        $cols = [self::dt('date', 'Doc-Ref Date'), self::txt('doc_ref', 'Doc Ref'), self::txt('branch', 'Branch'), self::txt('particulars', 'Particulars', 320), ['key' => 'debit', 'label' => 'Debit', 'type' => 'money'],
            ['key' => 'credit', 'label' => 'Credit', 'type' => 'money'], ['key' => 'balance_txt', 'label' => 'Balance', 'type' => 'text', 'align' => 'right']];
        if ($metalName) {
            array_push($cols, ['key' => 'mdebit', 'label' => "$metalName Dr (g)", 'type' => 'wt'], ['key' => 'mcredit', 'label' => "$metalName Cr (g)", 'type' => 'wt'], ['key' => 'mbalance_txt', 'label' => "$metalName Balance", 'type' => 'text', 'align' => 'right']);
        }

        return ['columns' => $cols, 'rows' => $out, 'layout' => 'soa', 'metalName' => $metalName, 'drill' => 'voucher_id',
            'account' => ['code' => $acc['code'], 'name' => $acc['name'], 'address' => $acc['address'], 'country' => $acc['country'], 'phone' => $acc['mobile'] ?: $acc['phone'], 'email' => $acc['email'], 'trn' => $acc['trn']],
            'subtitle' => "{$acc['code']} - {$acc['name']}"];
    }

    // ---------------------------------------------------------- trial balance / P&L / BS
    private static function r_trial_balance(array $ctx, array $p): array
    {
        $prm = [$p['from'], $p['from'], $p['to'], $p['from'], $p['to'], $p['to']];
        $bs = self::bf($p, 'g.branch_id', $prm);
        $excl = ! empty($p['include_closing']) ? '' : 'AND g.is_closing=0';
        $rows = Db::query("SELECT a.code, a.name, a.type, SUM(CASE WHEN g.entry_date<? THEN g.debit-g.credit ELSE 0 END) opening,
            SUM(CASE WHEN g.entry_date BETWEEN ? AND ? THEN g.debit ELSE 0 END) dr, SUM(CASE WHEN g.entry_date BETWEEN ? AND ? THEN g.credit ELSE 0 END) cr,
            SUM(CASE WHEN g.entry_date<=? THEN g.debit-g.credit ELSE 0 END) closing
            FROM gl_entries g JOIN accounts a ON a.id=g.account_id WHERE g.cancelled=0 $excl $bs GROUP BY a.id, a.code, a.name, a.type ORDER BY a.code", $prm);
        $fy = Db::one('SELECT * FROM financial_years WHERE ? BETWEEN start_date AND end_date', [$p['from']]);
        if ($fy && empty($p['include_closing'])) {
            $pp = [$fy['start_date'], $p['from']];
            $b2 = self::bf($p, 'g.branch_id', $pp);
            $pl = [];
            foreach (Db::query("SELECT a.code, SUM(g.debit-g.credit) bal FROM gl_entries g JOIN accounts a ON a.id=g.account_id WHERE g.cancelled=0 AND a.type IN ('income','expense') AND g.entry_date>=? AND g.entry_date<? $b2 GROUP BY a.code", $pp) as $r) {
                $pl[$r['code']] = (float) $r['bal'];
            }
            $carried = 0;
            foreach ($rows as &$r) {
                if (in_array($r['type'], ['income', 'expense'])) {
                    $o = $pl[$r['code']] ?? 0;
                    $carried += $r['opening'] - $o;
                    $r['closing'] -= ($r['opening'] - $o);
                    $r['opening'] = $o;
                }
            }
            unset($r);
            if (abs($carried) > 0.004) {
                $rows[] = ['code' => '-', 'name' => 'Profit / Loss brought forward (prior years, not yet closed)', 'type' => 'equity', 'opening' => $carried, 'dr' => 0, 'cr' => 0, 'closing' => $carried];
            }
        }
        $out = [];
        foreach ($rows as $r) {
            if (! (abs($r['opening']) > 0.004 || $r['dr'] || $r['cr'] || abs($r['closing']) > 0.004)) {
                continue;
            }
            $out[] = ['code' => $r['code'], 'name' => $r['name'], 'type' => $r['type'], 'op_dr' => $r['opening'] > 0 ? Core::r2($r['opening']) : null, 'op_cr' => $r['opening'] < 0 ? Core::r2(-$r['opening']) : null,
                'dr' => self::nz(Core::r2($r['dr'])), 'cr' => self::nz(Core::r2($r['cr'])), 'cl_dr' => $r['closing'] > 0 ? Core::r2($r['closing']) : null, 'cl_cr' => $r['closing'] < 0 ? Core::r2(-$r['closing']) : null];
        }

        return ['columns' => [self::txt('code', 'Code'), self::txt('name', 'Account', 280), self::txt('type', 'Type'), self::money('op_dr', 'Opening Dr'), self::money('op_cr', 'Opening Cr'), self::money('dr', 'Period Debit'),
            self::money('cr', 'Period Credit'), self::money('cl_dr', 'Closing Dr'), self::money('cl_cr', 'Closing Cr')], 'rows' => $out, 'totals' => true];
    }

    private static function typeSums(array $p, array $types, ?string $from, string $to, bool $exclClosing = true): array
    {
        $prm = $types;
        $ds = 'AND g.entry_date<=?';
        if ($from) {
            $prm[] = $from;
            $ds = 'AND g.entry_date>=? AND g.entry_date<=?';
        }
        $prm[] = $to;
        $bs = self::bf($p, 'g.branch_id', $prm);

        return Db::query('SELECT a.id, a.code, a.name, a.type, pa.name parent_name, pa.code parent_code, SUM(g.debit-g.credit) bal FROM gl_entries g JOIN accounts a ON a.id=g.account_id LEFT JOIN accounts pa ON pa.id=a.parent_id
            WHERE g.cancelled=0 '.($exclClosing ? 'AND g.is_closing=0' : '').' AND a.type IN ('.Db::in($types).") $ds $bs GROUP BY a.id, a.code, a.name, a.type, pa.name, pa.code HAVING ABS(bal)>0.004 ORDER BY a.code", $prm);
    }

    private static function r_profit_loss(array $ctx, array $p): array
    {
        $rows = self::typeSums($p, ['income', 'expense'], $p['from'], $p['to']);
        $out = [['_bold' => true, 'name' => 'INCOME']];
        $inc = 0;
        $cogs = 0;
        $exp = 0;
        foreach ($rows as $r) {
            if ($r['type'] === 'income') {
                $out[] = ['code' => $r['code'], 'name' => $r['name'], 'group' => $r['parent_name'], 'amount' => Core::r2(-$r['bal'])];
                $inc += -$r['bal'];
            }
        }
        $out[] = ['_bold' => true, 'name' => 'Total Income', 'amount' => Core::r2($inc)];
        $out[] = ['_bold' => true, 'name' => 'COST OF SALES'];
        foreach ($rows as $r) {
            if ($r['type'] === 'expense' && $r['parent_code'] === '51') {
                $out[] = ['code' => $r['code'], 'name' => $r['name'], 'group' => $r['parent_name'], 'amount' => Core::r2($r['bal'])];
                $cogs += $r['bal'];
            }
        }
        $out[] = ['_bold' => true, 'name' => 'GROSS PROFIT', 'amount' => Core::r2($inc - $cogs)];
        $out[] = ['_bold' => true, 'name' => 'OPERATING EXPENSES'];
        foreach ($rows as $r) {
            if ($r['type'] === 'expense' && $r['parent_code'] !== '51') {
                $out[] = ['code' => $r['code'], 'name' => $r['name'], 'group' => $r['parent_name'], 'amount' => Core::r2($r['bal'])];
                $exp += $r['bal'];
            }
        }
        $out[] = ['_bold' => true, 'name' => 'Total Expenses', 'amount' => Core::r2($exp + $cogs)];
        $out[] = ['_bold' => true, '_total' => true, 'name' => $inc - $cogs - $exp >= 0 ? 'NET PROFIT' : 'NET LOSS', 'amount' => Core::r2($inc - $cogs - $exp)];

        return ['columns' => [self::txt('code', 'Code'), self::txt('name', 'Account', 320), self::txt('group', 'Group'), self::money('amount', 'Amount (AED)', false)], 'rows' => $out];
    }

    private static function r_balance_sheet(array $ctx, array $p): array
    {
        $rows = self::typeSums($p, ['asset', 'liability', 'equity'], null, $p['to'], false);
        $unclosed = array_sum(array_column(self::typeSums($p, ['income', 'expense'], null, $p['to'], false), 'bal'));
        $out = [];
        $sec = function ($title, $type, $sign) use (&$out, $rows) {
            $out[] = ['_bold' => true, 'name' => $title];
            $t = 0;
            foreach ($rows as $r) {
                if ($r['type'] === $type) {
                    $v = Core::r2($sign * $r['bal']);
                    $out[] = ['code' => $r['code'], 'name' => $r['name'], 'group' => $r['parent_name'], 'amount' => $v];
                    $t += $v;
                }
            }

return $t;
        };
        $a = $sec('ASSETS', 'asset', 1);
        $out[] = ['_bold' => true, 'name' => 'TOTAL ASSETS', 'amount' => Core::r2($a)];
        $l = $sec('LIABILITIES', 'liability', -1);
        $out[] = ['_bold' => true, 'name' => 'Total Liabilities', 'amount' => Core::r2($l)];
        $e = $sec('EQUITY', 'equity', -1);
        $out[] = ['name' => 'Profit / (Loss) not yet closed', 'amount' => Core::r2(-$unclosed)];
        $e += -$unclosed;
        $out[] = ['_bold' => true, 'name' => 'Total Equity', 'amount' => Core::r2($e)];
        $out[] = ['_bold' => true, '_total' => true, 'name' => 'TOTAL LIABILITIES & EQUITY', 'amount' => Core::r2($l + $e)];
        if (abs(Core::r2($a - $l - $e)) > 0.01) {
            $out[] = ['name' => '⚠ Difference', 'amount' => Core::r2($a - $l - $e)];
        }

        return ['columns' => [self::txt('code', 'Code'), self::txt('name', 'Account', 320), self::txt('group', 'Group'), self::money('amount', 'Amount (AED)', false)], 'rows' => $out];
    }

    private static function partyBalances(array $p, string $kind): array
    {
        $keys = $kind === 'receivable' ? ['DEBTORS'] : ['CREDITORS', 'WORKERS'];
        $prm = array_merge($keys, [$p['to']]);
        $bs = self::bf($p, 'g.branch_id', $prm);
        $rows = Db::query('SELECT pa.id, pa.code, pa.name, pa.phone, pa.credit_limit, pa.account_id, SUM(g.debit-g.credit) bal
            FROM gl_entries g JOIN accounts a ON a.id=g.account_id JOIN accounts grp ON grp.id=a.parent_id JOIN parties pa ON pa.account_id=a.id
            WHERE g.cancelled=0 AND grp.system_key IN ('.Db::in($keys).") AND g.entry_date<=? $bs GROUP BY pa.id, pa.code, pa.name, pa.phone, pa.credit_limit, pa.account_id HAVING ABS(bal)>0.004 ORDER BY pa.name", $prm);
        $out = [];
        $sign = $kind === 'receivable' ? 1 : -1;
        foreach ($rows as $r) {
            $rem = $sign * $r['bal'];
            $col = $kind === 'receivable' ? 'g.debit' : 'g.credit';
            $inv = Db::query("SELECT g.entry_date, SUM($col) amt FROM gl_entries g WHERE g.account_id=? AND g.cancelled=0 AND g.entry_date<=? GROUP BY g.entry_date ORDER BY g.entry_date DESC", [$r['account_id'], $p['to']]);
            $b = ['a0' => 0, 'a30' => 0, 'a60' => 0, 'a90' => 0];
            foreach ($inv as $i) {
                if ($rem <= 0) {
                    break;
                }
                $take = min($rem, (float) $i['amt']);
                $rem -= $take;
                $days = (int) floor((strtotime($p['to']) - strtotime($i['entry_date'])) / 86400);
                $b[$days <= 30 ? 'a0' : ($days <= 60 ? 'a30' : ($days <= 90 ? 'a60' : 'a90'))] += $take;
            }
            if ($rem > 0) {
                $b['a90'] += $rem;
            }
            $out[] = ['code' => $r['code'], 'name' => $r['name'], 'phone' => $r['phone'], 'balance' => Core::r2($sign * $r['bal']), 'a0' => self::nz(Core::r2($b['a0'])), 'a30' => self::nz(Core::r2($b['a30'])),
                'a60' => self::nz(Core::r2($b['a60'])), 'a90' => self::nz(Core::r2($b['a90'])), 'credit_limit' => self::nz((float) $r['credit_limit']),
                'over' => (float) $r['credit_limit'] && $sign * $r['bal'] > (float) $r['credit_limit'] ? 'OVER LIMIT' : ''];
        }

        return ['columns' => [self::txt('code', 'Code'), self::txt('name', 'Name', 240), self::txt('phone', 'Phone'), self::money('balance', 'Balance (+ due)'), self::money('a0', '0-30 days'), self::money('a30', '31-60'),
            self::money('a60', '61-90'), self::money('a90', '> 90'), self::money('credit_limit', 'Credit Limit', false), self::txt('over', 'Flag')], 'rows' => $out];
    }

    private static function r_receivables(array $ctx, array $p): array
    {
        return self::partyBalances($p, 'receivable');
    }

    private static function r_payables(array $ctx, array $p): array
    {
        return self::partyBalances($p, 'payable');
    }

    // ---------------------------------------------------------- registers
    private static function register(array $p, string $side): array
    {
        $cats = $side === 'sales' ? ['sales', 'sales_return'] : ['purchase', 'purchase_return'];
        $prm = array_merge($cats, [$p['from'], $p['to']]);
        $w = self::bf($p, 'v.branch_id', $prm);
        if (! empty($p['voucher_type'])) {
            $w .= ' AND v.voucher_type=?';
            $prm[] = $p['voucher_type'];
        }
        if (! empty($p['party_id'])) {
            $w .= ' AND v.party_id=?';
            $prm[] = $p['party_id'];
        }
        if (! empty($p['division'])) {
            $w .= " AND (l.division_code=? OR (l.line_kind='service' AND ?='X'))";
            $prm[] = $p['division'];
            $prm[] = $p['division'];
        }
        if (! empty($p['salesperson_id'])) {
            $w .= ' AND v.salesperson_id=?';
            $prm[] = $p['salesperson_id'];
        }
        if (! empty($p['tax_code'])) {
            $w .= ' AND l.tax_code=?';
            $prm[] = $p['tax_code'];
        }
        $rows = Db::query('SELECT v.id voucher_id, v.voucher_date, v.voucher_type, v.voucher_no, v.party_name, v.party_trn, v.exchange_rate, vt.category, b.code branch, e.full_name salesperson,
            l.line_kind, COALESCE(p.code, s.code, mt.name) item, COALESCE(l.description, p.description) description, l.division_code, l.pcs, l.gross_wt, l.pure_wt, l.carat,
            l.taxable, l.vat_amount, l.rcm_amount, l.total, l.cost, l.tax_code
            FROM voucher_lines l JOIN vouchers v ON v.id=l.voucher_id JOIN voucher_types vt ON vt.code=v.voucher_type JOIN branches b ON b.id=v.branch_id
            LEFT JOIN products p ON p.id=l.product_id LEFT JOIN services s ON s.id=l.service_id LEFT JOIN metal_types mt ON mt.id=l.metal_type_id LEFT JOIN employees e ON e.id=v.salesperson_id
            WHERE v.status=\'posted\' AND vt.category IN ('.Db::in($cats).") AND v.voucher_date BETWEEN ? AND ? AND l.line_kind IN ('product','metal','service') $w
            ORDER BY v.voucher_date, v.voucher_no, l.line_no", $prm);
        $lines = array_map(function ($r) use ($side) {
            $sg = str_ends_with($r['category'], 'return') ? -1 : 1;
            $x = (float) $r['exchange_rate'] ?: 1;
            $amount = Core::r2($sg * $r['taxable'] * $x);
            $vat = Core::r2($sg * $r['vat_amount'] * $x);
            $cost = Core::r2($sg * $r['cost']);

            return $r + ['division' => $r['line_kind'] === 'metal' ? 'Metal' : ($r['line_kind'] === 'service' ? 'X' : $r['division_code']), 'amount' => $amount, 'vat' => $vat, 'rcm' => Core::r2($sg * $r['rcm_amount'] * $x),
                'net' => Core::r2($amount + $vat), 'cost' => $cost, 'gp' => $side === 'sales' ? Core::r2($amount - $cost) : null, 'gp_pct' => $side === 'sales' && $amount ? Core::r2(($amount - $cost) / $amount * 100) : null];
        }, $rows);
        $g = ($p['group_by'] ?? '') ?: 'none';
        if ($g === 'none') {
            $cols = [self::dt('voucher_date'), self::txt('voucher_no', 'Doc No'), self::txt('branch', 'Branch'), self::txt('party_name', $side === 'sales' ? 'Customer' : 'Supplier', 200), self::txt('item', 'Code / Item'),
                self::txt('description', 'Description', 200), self::txt('division', 'Div'), self::wt('gross_wt', 'Gross Wt'), self::wt('carat', 'Carat'), self::txt('tax_code', 'VAT'), self::money('amount', 'Amount'), self::money('vat', 'VAT'), self::money('net', 'Total')];
            if ($side === 'sales') {
                array_push($cols, self::money('cost', 'Cost'), self::money('gp', 'Gross Profit'));
            }

            return ['columns' => $cols, 'rows' => $lines, 'drill' => 'voucher_id'];
        }
        $keyFn = ['day' => fn ($r) => $r['voucher_date'], 'month' => fn ($r) => substr($r['voucher_date'], 0, 7), 'year' => fn ($r) => substr($r['voucher_date'], 0, 4), 'branch' => fn ($r) => $r['branch'],
            'division' => fn ($r) => $r['division'], 'party' => fn ($r) => $r['party_name'] ?: '-', 'salesperson' => fn ($r) => $r['salesperson'] ?: '-', 'product' => fn ($r) => $r['item'], 'type' => fn ($r) => $r['voucher_type'], 'tax' => fn ($r) => $r['tax_code'] ?: '-'][$g];
        $map = [];
        foreach ($lines as $r) {
            $k = (string) $keyFn($r);
            $a = $map[$k] ?? ['key' => $k, 'docs' => [], 'lines' => 0, 'gross_wt' => 0, 'carat' => 0, 'amount' => 0, 'vat' => 0, 'net' => 0, 'cost' => 0, 'gp' => 0];
            $a['docs'][$r['voucher_no']] = 1;
            $a['lines']++;
            $a['gross_wt'] += (float) $r['gross_wt'];
            $a['carat'] += (float) $r['carat'];
            $a['amount'] += $r['amount'];
            $a['vat'] += $r['vat'];
            $a['net'] += $r['net'];
            $a['cost'] += $r['cost'];
            $a['gp'] += $r['gp'] ?? 0;
            $map[$k] = $a;
        }
        ksort($map);
        $out = array_values(array_map(fn ($a) => ['key' => $a['key'], 'docs' => count($a['docs']), 'lines' => $a['lines'], 'gross_wt' => Core::r3($a['gross_wt']), 'carat' => Core::r3($a['carat']), 'amount' => Core::r2($a['amount']),
            'vat' => Core::r2($a['vat']), 'net' => Core::r2($a['net']), 'cost' => Core::r2($a['cost']), 'gp' => Core::r2($a['gp']), 'gp_pct' => $a['amount'] ? Core::r2($a['gp'] / $a['amount'] * 100) : null], $map));
        $cols = [self::txt('key', ucfirst($g), 220), self::num('docs', 'Docs', true), self::num('lines', 'Lines', true), self::wt('gross_wt', 'Gross Wt'), self::wt('carat', 'Carat'), self::money('amount', 'Amount'), self::money('vat', 'VAT'), self::money('net', 'Total')];
        if ($side === 'sales') {
            array_push($cols, self::money('cost', 'Cost'), self::money('gp', 'Gross Profit'), self::num('gp_pct', 'GP %'));
        }

        return ['columns' => $cols, 'rows' => $out];
    }

    private static function r_sales_register(array $ctx, array $p): array
    {
        return self::register($p, 'sales');
    }

    private static function r_purchase_register(array $ctx, array $p): array
    {
        return self::register($p, 'purchase');
    }

    // ---------------------------------------------------------- VAT
    private static function r_vat_return(array $ctx, array $p): array
    {
        $prm = [$p['from'], $p['to']];
        $bs = self::bf($p, 'v.branch_id', $prm);
        $lines = Db::query("SELECT vt.category, v.voucher_type, l.tax_kind, l.tax_code, l.line_kind, SUM(l.taxable*v.exchange_rate) taxable, SUM(l.vat_amount*v.exchange_rate) vat, SUM(l.rcm_amount*v.exchange_rate) rcm
            FROM voucher_lines l JOIN vouchers v ON v.id=l.voucher_id JOIN voucher_types vt ON vt.code=v.voucher_type
            WHERE v.status='posted' AND v.voucher_date BETWEEN ? AND ? $bs AND l.tax_code IS NOT NULL GROUP BY vt.category, v.voucher_type, l.tax_kind, l.tax_code, l.line_kind", $prm);
        $sign = fn ($r) => (str_ends_with($r['category'], 'return') || $r['category'] === 'credit_note') ? -1 : 1;
        $SS = function (callable $f) use ($lines, $sign) {
            $t = ['t' => 0, 'v' => 0, 'r' => 0];
            foreach ($lines as $r) {
                if ($f($r)) {
                    $s = $sign($r);
                    $t['t'] += $s * $r['taxable'];
                    $t['v'] += $s * $r['vat'];
                    $t['r'] += $s * $r['rcm'];
                }
            }

return $t;
        };
        $isSale = fn ($r) => in_array($r['category'], ['sales', 'sales_return', 'fixing_sale']) || (in_array($r['category'], ['credit_note', 'debit_note']) && $r['line_kind'] === 'account');
        $isPurch = fn ($r) => in_array($r['category'], ['purchase', 'purchase_return', 'fixing_purchase', 'payment']);
        $std = $SS(fn ($r) => $isSale($r) && $r['tax_kind'] === 'standard');
        $zr = $SS(fn ($r) => $isSale($r) && $r['tax_kind'] === 'zero' && ! in_array($r['voucher_type'], ['EXS', 'EXR']));
        $exp = $SS(fn ($r) => $isSale($r) && in_array($r['voucher_type'], ['EXS', 'EXR']) && $r['tax_kind'] === 'zero');
        $ex = $SS(fn ($r) => $isSale($r) && $r['tax_kind'] === 'exempt');
        $oos = $SS(fn ($r) => $isSale($r) && $r['tax_kind'] === 'oos');
        $rcmS = $SS(fn ($r) => $isSale($r) && $r['tax_kind'] === 'rcm');
        $pStd = $SS(fn ($r) => $isPurch($r) && $r['tax_kind'] === 'standard');
        $pRcm = $SS(fn ($r) => $isPurch($r) && $r['tax_kind'] === 'rcm');
        $pImp = $SS(fn ($r) => $isPurch($r) && $r['tax_kind'] === 'import_rcm');
        $R = fn ($v) => Core::r2($v);
        $out = [
            ['box' => '1', 'name' => 'Standard rated supplies (incl. making charges VAT on RCM lines)', 'amount' => $R($std['t']), 'vat' => $R($std['v'] + $rcmS['v'])],
            ['box' => '1', 'name' => 'Supplies subject to reverse charge (B2B gold / diamonds) - recipient accounts for VAT', 'amount' => $R($rcmS['t']), 'vat' => 0],
            ['box' => '4', 'name' => 'Zero rated supplies', 'amount' => $R($zr['t']), 'vat' => 0],
            ['box' => '4', 'name' => 'Exports (zero rated) - see export register', 'amount' => $R($exp['t']), 'vat' => 0],
            ['box' => '5', 'name' => 'Exempt supplies', 'amount' => $R($ex['t']), 'vat' => 0],
            ['box' => '-', 'name' => 'Out of scope supplies', 'amount' => $R($oos['t']), 'vat' => 0],
            ['box' => '3', 'name' => 'Supplies subject to reverse charge received (RCM purchases) - output side', 'amount' => $R($pRcm['t']), 'vat' => $R($pRcm['r'])],
            ['box' => '6', 'name' => 'Goods imported into the UAE (import VAT under RCM)', 'amount' => $R($pImp['t']), 'vat' => $R($pImp['r'])],
            ['_bold' => true, 'box' => '8', 'name' => 'TOTAL OUTPUT VAT', 'vat' => $R($std['v'] + $rcmS['v'] + $pRcm['r'] + $pImp['r'])],
            ['box' => '9', 'name' => 'Standard rated expenses / purchases - recoverable input VAT', 'amount' => $R($pStd['t']), 'vat' => $R($pStd['v'])],
            ['box' => '10', 'name' => 'Reverse charge & import VAT recoverable', 'amount' => $R($pRcm['t'] + $pImp['t']), 'vat' => $R($pRcm['r'] + $pImp['r'])],
            ['_bold' => true, 'box' => '11', 'name' => 'TOTAL RECOVERABLE INPUT VAT', 'vat' => $R($pStd['v'] + $pRcm['r'] + $pImp['r'])],
            ['_bold' => true, '_total' => true, 'box' => '12-14', 'name' => 'NET VAT PAYABLE / (REFUNDABLE)', 'vat' => $R($std['v'] + $rcmS['v'] - $pStd['v'])],
        ];
        $gl = Db::one("SELECT COALESCE(SUM(CASE WHEN a.system_key='OUTPUT_VAT' THEN g.credit-g.debit END),0) ov, COALESCE(SUM(CASE WHEN a.system_key='INPUT_VAT' THEN g.debit-g.credit END),0) iv
            FROM gl_entries g JOIN accounts a ON a.id=g.account_id WHERE g.cancelled=0 AND g.entry_date BETWEEN ? AND ?", [$p['from'], $p['to']]);
        $out[] = ['box' => 'chk', 'name' => 'Reconciliation (GL): Output VAT '.$R($gl['ov']).' / Input VAT '.$R($gl['iv'])];

        return ['columns' => [self::txt('box', 'Box'), self::txt('name', 'Description', 460), self::money('amount', 'Amount (AED)', false), self::money('vat', 'VAT (AED)', false)], 'rows' => $out,
            'subtitle' => 'Indicative FTA VAT201 summary - to be reviewed by your tax consultant before filing'];
    }

    private static function vatRegister(array $p, string $side, ?array $kinds = null): array
    {
        $cats = $side === 'sales' ? ['sales', 'sales_return', 'fixing_sale', 'credit_note', 'debit_note'] : ['purchase', 'purchase_return', 'fixing_purchase', 'payment'];
        $prm = array_merge($cats, [$p['from'], $p['to']]);
        $w = self::bf($p, 'v.branch_id', $prm);
        if ($kinds) {
            $w .= ' AND l.tax_kind IN ('.Db::in($kinds).')';
            array_push($prm, ...$kinds);
        }
        if (! empty($p['voucher_type'])) {
            $w .= ' AND v.voucher_type=?';
            $prm[] = $p['voucher_type'];
        }
        $rows = Db::query('SELECT v.id voucher_id, v.voucher_date, v.voucher_no, v.voucher_type, v.party_name, v.party_trn, v.supplier_invoice_no, vt.category, l.tax_code,
            SUM(l.taxable*v.exchange_rate) taxable, SUM(l.vat_amount*v.exchange_rate) vat, SUM(l.rcm_amount*v.exchange_rate) rcm
            FROM voucher_lines l JOIN vouchers v ON v.id=l.voucher_id JOIN voucher_types vt ON vt.code=v.voucher_type
            WHERE v.status=\'posted\' AND vt.category IN ('.Db::in($cats).") AND v.voucher_date BETWEEN ? AND ? AND l.tax_code IS NOT NULL $w
            GROUP BY v.id, v.voucher_date, v.voucher_no, v.voucher_type, v.party_name, v.party_trn, v.supplier_invoice_no, vt.category, l.tax_code ORDER BY v.voucher_date, v.voucher_no", $prm);
        $out = array_map(function ($r) {
            $s = (str_ends_with($r['category'], 'return') || $r['category'] === 'credit_note') ? -1 : 1;

            return array_merge($r, ['taxable' => Core::r2($s * $r['taxable']), 'vat' => Core::r2($s * $r['vat']), 'rcm' => Core::r2($s * $r['rcm']), 'total' => Core::r2($s * ($r['taxable'] + $r['vat']))]);
        }, $rows);
        $cols = [self::dt('voucher_date'), self::txt('voucher_no', 'Doc No'), self::txt('voucher_type', 'Type'), self::txt('party_name', 'Party', 220), self::txt('party_trn', 'TRN')];
        if ($side === 'purchase') {
            $cols[] = self::txt('supplier_invoice_no', 'Supplier Inv');
        }
        array_push($cols, self::txt('tax_code', 'VAT Code'), self::money('taxable', 'Taxable'), self::money('vat', 'VAT'), self::money('rcm', 'RCM VAT'), self::money('total', 'Total'));

        return ['columns' => $cols, 'rows' => $out, 'drill' => 'voucher_id'];
    }

    private static function r_vat_sales(array $c, array $p): array
    {
        return self::vatRegister($p, 'sales');
    }

    private static function r_vat_purchases(array $c, array $p): array
    {
        return self::vatRegister($p, 'purchase');
    }

    private static function r_rcm_register(array $c, array $p): array
    {
        $a = self::vatRegister($p, 'sales', ['rcm']);
        $b = self::vatRegister($p, 'purchase', ['rcm', 'import_rcm']);

        return ['columns' => $a['columns'], 'rows' => array_merge([['_bold' => true, 'party_name' => 'RCM SALES']], $a['rows'], [['_bold' => true, 'party_name' => 'RCM / IMPORT PURCHASES']], $b['rows']), 'drill' => 'voucher_id'];
    }

    private static function r_exempt_zero(array $c, array $p): array
    {
        return self::vatRegister($p, 'sales', ['exempt', 'zero', 'oos']);
    }

    private static function r_vat_notes(array $c, array $p): array
    {
        $r = self::vatRegister($p, 'sales');
        $r['rows'] = array_values(array_filter($r['rows'], fn ($x) => in_array($x['category'], ['credit_note', 'debit_note', 'sales_return'])));

        return $r;
    }

    private static function r_tax_overrides(array $c, array $p): array
    {
        $rows = Db::query('SELECT o.created_at, v.voucher_no, v.id voucher_id, v.voucher_type, o.original_code, o.revised_code, o.reason, u.username, a.username approver FROM tax_overrides o JOIN vouchers v ON v.id=o.voucher_id
            LEFT JOIN users u ON u.id=o.user_id LEFT JOIN users a ON a.id=o.approved_by WHERE DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.id', [$p['from'], $p['to']]);

        return ['columns' => [self::txt('created_at', 'Date / Time'), self::txt('voucher_no', 'Document'), self::txt('original_code', 'Original VAT'), self::txt('revised_code', 'Revised VAT'), self::txt('reason', 'Reason', 300),
            self::txt('username', 'Changed By'), self::txt('approver', 'Approved By')], 'rows' => $rows, 'drill' => 'voucher_id'];
    }

    // ---------------------------------------------------------- inventory
    private static function r_current_stock(array $c, array $p): array
    {
        $prm = [];
        $w = self::bf($p, 'p.branch_id', $prm);
        if (! empty($p['division'])) {
            $w .= ' AND p.division_code=?';
            $prm[] = $p['division'];
        }
        $st = ! empty($p['status']) ? [$p['status']] : ['available', 'reserved', 'consignment', 'in_transit', 'in_manufacturing', 'damaged'];
        $w .= ' AND p.status IN ('.Db::in($st).')';
        array_push($prm, ...$st);
        if (! empty($p['search'])) {
            $w .= ' AND (p.code LIKE ? OR p.description LIKE ? OR p.certificate_no LIKE ?)';
            $s = '%'.$p['search'].'%';
            array_push($prm, $s, $s, $s);
        }
        $rows = Db::query("SELECT p.id, p.code, p.division_code, p.description, p.category, p.brand, p.status, p.item_condition, p.ownership, p.gross_wt, p.net_wt, p.carat_wt, p.purity, p.certificate_no,
            p.purchase_date, p.tag_price, p.selling_amount, b.code branch, l.name location, c.name consignee, p.picture_path,
            (SELECT COALESCE(SUM(direction*pcs),0) FROM stock_movements sm WHERE sm.product_id=p.id AND sm.reversed=0) bal_pcs,
            (SELECT COALESCE(SUM(direction*cost),0) FROM stock_movements sm WHERE sm.product_id=p.id AND sm.reversed=0) bal_cost
            FROM products p LEFT JOIN branches b ON b.id=p.branch_id LEFT JOIN locations l ON l.id=p.location_id LEFT JOIN parties c ON c.id=p.consignee_id WHERE 1=1 $w ORDER BY p.division_code, p.code", $prm);
        foreach ($rows as &$r) {
            $r['cost'] = Core::r2($r['bal_cost']);
        }
        unset($r);
        $cols = array_merge(! empty($p['pictures']) ? [['key' => 'picture_path', 'label' => 'Picture', 'type' => 'image']] : [], [self::txt('code', 'Code'), self::txt('division_code', 'Div'), self::txt('description', 'Description', 240),
            self::txt('category', 'Category'), self::txt('status', 'Status'), self::txt('branch', 'Branch'), self::txt('location', 'Location'), self::num('bal_pcs', 'Pcs', true), self::wt('gross_wt', 'Gross Wt'), self::wt('carat_wt', 'Carat'),
            self::txt('certificate_no', 'Certificate'), self::dt('purchase_date', 'Purchased'), self::money('cost', 'Cost'), self::money('tag_price', 'Tag Price'), self::txt('consignee', 'Consignee')]);

        return ['columns' => $cols, 'rows' => $rows, 'drill' => 'product_code'];
    }

    private static function r_stock_ageing(array $c, array $p): array
    {
        $prm = [];
        $w = self::bf($p, 'p.branch_id', $prm);
        if (! empty($p['division'])) {
            $w .= ' AND p.division_code=?';
            $prm[] = $p['division'];
        }
        $age = 'DATEDIFF(CURDATE(), COALESCE(p.purchase_date, DATE(p.created_at)))';
        $rows = Db::query("SELECT p.division_code, d.name division, SUM(CASE WHEN $age<=90 THEN p.cost ELSE 0 END) a90, SUM(CASE WHEN $age BETWEEN 91 AND 180 THEN p.cost ELSE 0 END) a180,
            SUM(CASE WHEN $age BETWEEN 181 AND 365 THEN p.cost ELSE 0 END) a365, SUM(CASE WHEN $age>365 THEN p.cost ELSE 0 END) aold, COUNT(*) codes, SUM(p.cost) total
            FROM products p JOIN divisions d ON d.code=p.division_code WHERE p.status IN ('available','reserved','consignment') $w GROUP BY p.division_code, d.name ORDER BY p.division_code", $prm);

        return ['columns' => [self::txt('division', 'Division'), self::num('codes', 'Codes', true), self::money('a90', '0-90 days'), self::money('a180', '91-180'), self::money('a365', '181-365'), self::money('aold', '> 1 year'), self::money('total', 'Total Cost')], 'rows' => $rows];
    }

    private static function r_stock_movement(array $c, array $p): array
    {
        $prm = [$p['from'], $p['to']];
        $w = self::bf($p, 'sm.branch_id', $prm);
        if (! empty($p['division'])) {
            $w .= ' AND pr.division_code=?';
            $prm[] = $p['division'];
        }
        if (! empty($p['search'])) {
            $w .= ' AND pr.code LIKE ?';
            $prm[] = '%'.$p['search'].'%';
        }
        $rows = Db::query("SELECT sm.move_date, sm.voucher_no, sm.voucher_id, sm.voucher_type, sm.movement_type, pr.code, pr.division_code, pr.description, b.code branch, pa.name party,
            CASE WHEN sm.direction>0 THEN sm.pcs END in_pcs, CASE WHEN sm.direction<0 THEN sm.pcs END out_pcs, sm.carat, sm.weight, sm.direction*sm.cost cost, sm.amount, sm.status_after
            FROM stock_movements sm JOIN products pr ON pr.id=sm.product_id JOIN branches b ON b.id=sm.branch_id LEFT JOIN parties pa ON pa.id=sm.party_id
            WHERE sm.reversed=0 AND sm.move_date BETWEEN ? AND ? $w ORDER BY sm.move_date, sm.id", $prm);

        return ['columns' => [self::dt('move_date'), self::txt('voucher_no', 'Doc'), self::txt('movement_type', 'Movement'), self::txt('code', 'Code'), self::txt('division_code', 'Div'), self::txt('description', 'Description', 200),
            self::txt('branch', 'Branch'), self::txt('party', 'Party'), self::num('in_pcs', 'In', true), self::num('out_pcs', 'Out', true), self::wt('carat', 'Carat', false), self::money('cost', 'Cost +/-'), self::money('amount', 'Doc Value'), self::txt('status_after', 'Status')], 'rows' => $rows, 'drill' => 'voucher_id'];
    }

    private static function r_inventory_ledger(array $c, array $p): array
    {
        $prm = [$p['from'], $p['from'], $p['to'], $p['from'], $p['to'], $p['to']];
        $bs = self::bf($p, 'sm.branch_id', $prm);
        $w = '';
        if (! empty($p['division'])) {
            $w = ' AND pr.division_code=?';
            $prm[] = $p['division'];
        }
        $rows = Db::query("SELECT pr.code, pr.division_code, pr.description, pr.picture_path, pr.status,
            SUM(CASE WHEN sm.move_date<? THEN sm.direction*sm.pcs ELSE 0 END) op_pcs, SUM(CASE WHEN sm.move_date BETWEEN ? AND ? AND sm.direction>0 THEN sm.pcs ELSE 0 END) in_pcs,
            SUM(CASE WHEN sm.move_date BETWEEN ? AND ? AND sm.direction<0 THEN sm.pcs ELSE 0 END) out_pcs, SUM(CASE WHEN sm.move_date<=? THEN sm.direction*sm.pcs ELSE 0 END) cl_pcs
            FROM stock_movements sm JOIN products pr ON pr.id=sm.product_id WHERE sm.reversed=0 $bs $w
            GROUP BY pr.id, pr.code, pr.division_code, pr.description, pr.picture_path, pr.status HAVING op_pcs<>0 OR in_pcs<>0 OR out_pcs<>0 OR cl_pcs<>0 ORDER BY pr.division_code, pr.code", $prm);

        return ['columns' => array_merge(! empty($p['pictures']) ? [['key' => 'picture_path', 'label' => 'Picture', 'type' => 'image']] : [], [self::txt('code', 'Code'), self::txt('division_code', 'Div'), self::txt('description', 'Description', 240),
            self::num('op_pcs', 'Opening', true), self::num('in_pcs', 'In', true), self::num('out_pcs', 'Out', true), self::num('cl_pcs', 'Closing', true), self::txt('status', 'Status')]), 'rows' => $rows, 'drill' => 'product_code'];
    }

    private static function r_stock_valuation(array $c, array $p): array
    {
        $prm = [$p['to']];
        $bs = self::bf($p, 'sm.branch_id', $prm);
        $coded = Db::query("SELECT d.code, d.name, COUNT(DISTINCT x.product_id) codes, SUM(x.cost) cost FROM (
            SELECT sm.product_id, SUM(sm.direction*sm.cost) cost, SUM(sm.direction*sm.pcs) pcs FROM stock_movements sm WHERE sm.reversed=0 AND sm.move_date<=? $bs GROUP BY sm.product_id HAVING ABS(cost)>0.004 OR pcs>0
            ) x JOIN products pr ON pr.id=x.product_id JOIN divisions d ON d.code=pr.division_code GROUP BY d.code, d.name, d.sort_order ORDER BY d.sort_order", $prm);
        $out = array_map(fn ($r) => ['item' => "{$r['code']} - {$r['name']}", 'qty' => $r['codes'], 'unit' => 'codes', 'value' => Core::r2($r['cost'])], $coded);
        $prm = [$p['to']];
        $b2 = self::bf($p, 'm.branch_id', $prm);
        foreach (Db::query("SELECT mt.name, SUM(m.direction*m.gross_wt) gross, SUM(m.direction*m.pure_wt) pure, SUM(m.direction*m.value) value FROM metal_movements m JOIN metal_types mt ON mt.id=m.metal_type_id
            WHERE m.reversed=0 AND m.move_date<=? $b2 GROUP BY mt.id, mt.name, mt.sort_order ORDER BY mt.sort_order", $prm) as $m) {
            $out[] = ['item' => "Metal - {$m['name']} (pure ".Core::r3($m['pure']).' g)', 'qty' => Core::r3($m['gross']), 'unit' => 'g gross', 'value' => Core::r2($m['value'])];
        }
        $wip = Db::val("SELECT COALESCE(SUM(g.debit-g.credit),0) FROM gl_entries g JOIN accounts a ON a.id=g.account_id WHERE a.system_key='WIP' AND g.cancelled=0 AND g.entry_date<=?", [$p['to']]);
        $cons = Db::val("SELECT COALESCE(SUM(g.debit-g.credit),0) FROM gl_entries g JOIN accounts a ON a.id=g.account_id WHERE a.system_key='CONSIGN_STOCK' AND g.cancelled=0 AND g.entry_date<=?", [$p['to']]);
        $out[] = ['item' => 'Work in progress (GL)', 'value' => Core::r2($wip)];
        $out[] = ['item' => 'Consignment stock with customers (GL, included above per code)', 'value' => Core::r2($cons)];

        return ['columns' => [self::txt('item', 'Item', 380), self::num('qty', 'Quantity'), self::txt('unit', 'Unit'), self::money('value', 'Value (AED)')], 'rows' => $out, 'subtitle' => 'Coded items at specific (actual) cost; metal at weighted average cost'];
    }

    private static function r_metal_stock(array $c, array $p): array
    {
        $prm = [$p['to']];
        $w = self::bf($p, 'm.branch_id', $prm);
        if (! empty($p['metal_type_id'])) {
            $w .= ' AND m.metal_type_id=?';
            $prm[] = $p['metal_type_id'];
        }
        $rows = Db::query("SELECT mt.name metal, COALESCE(mp.name, CONCAT(m.purity,'')) purity_name, m.metal_form, b.code branch, SUM(m.direction*m.gross_wt) gross, SUM(m.direction*m.pure_wt) pure, SUM(m.direction*m.value) value
            FROM metal_movements m JOIN metal_types mt ON mt.id=m.metal_type_id LEFT JOIN metal_purities mp ON mp.id=m.purity_id JOIN branches b ON b.id=m.branch_id
            WHERE m.reversed=0 AND m.move_date<=? $w GROUP BY mt.id, mt.name, purity_name, m.metal_form, b.code HAVING ABS(gross)>0.0005 OR ABS(value)>0.004 ORDER BY mt.name, purity_name, b.code", $prm);

        return ['columns' => [self::txt('metal', 'Metal'), self::txt('purity_name', 'Purity'), self::txt('metal_form', 'Form'), self::txt('branch', 'Branch'), self::wt('gross', 'Gross Wt (g)'), self::wt('pure', 'Pure Wt (g)'), self::money('value', 'Value (AED)')],
            'rows' => $rows, 'subtitle' => 'Negative balances are flagged - review metal issues posted with warning'];
    }

    private static function r_metal_ledger(array $c, array $p): array
    {
        Core::assert(! empty($p['metal_type_id']), 'Select a metal');
        $prm = [$p['metal_type_id'], $p['from']];
        $b0 = self::bf($p, 'm.branch_id', $prm);
        $op = Db::one("SELECT COALESCE(SUM(direction*gross_wt),0) g, COALESCE(SUM(direction*pure_wt),0) pw FROM metal_movements m WHERE reversed=0 AND metal_type_id=? AND move_date<? $b0", $prm);
        $prm = [$p['metal_type_id'], $p['from'], $p['to']];
        $b2 = self::bf($p, 'm.branch_id', $prm);
        $rows = Db::query("SELECT m.move_date, m.voucher_no, m.voucher_id, m.voucher_type, m.movement_type, b.code branch, pa.name party, m.purity, m.metal_form, jc.job_no,
            CASE WHEN m.direction>0 THEN m.gross_wt END in_g, CASE WHEN m.direction<0 THEN m.gross_wt END out_g, m.direction*m.pure_wt pure, m.direction*m.value value
            FROM metal_movements m JOIN branches b ON b.id=m.branch_id LEFT JOIN parties pa ON pa.id=m.party_id LEFT JOIN job_cards jc ON jc.id=m.job_card_id
            WHERE m.reversed=0 AND m.metal_type_id=? AND m.move_date BETWEEN ? AND ? $b2 ORDER BY m.move_date, m.id", $prm);
        $g = (float) $op['g'];
        $pw = (float) $op['pw'];
        $out = [['_bold' => true, 'movement_type' => 'Opening balance', 'bal_g' => Core::r3($g), 'bal_p' => Core::r3($pw)]];
        foreach ($rows as $r) {
            $g += (float) $r['in_g'] - (float) $r['out_g'];
            $pw += (float) $r['pure'];
            $out[] = $r + ['bal_g' => Core::r3($g), 'bal_p' => Core::r3($pw)];
        }

        return ['columns' => [self::dt('move_date'), self::txt('voucher_no', 'Doc'), self::txt('movement_type', 'Type'), self::txt('branch', 'Branch'), self::txt('party', 'Party / Worker'), self::txt('job_no', 'Job'), self::num('purity', 'Purity'),
            self::txt('metal_form', 'Form'), self::wt('in_g', 'In (g)'), self::wt('out_g', 'Out (g)'), self::wt('pure', 'Pure +/-'), self::wt('bal_g', 'Balance (g)', false), self::wt('bal_p', 'Pure Bal', false), self::money('value', 'Value +/-')], 'rows' => $out, 'drill' => 'voucher_id'];
    }

    /** Items sent out for repair, polishing or certification, with the expected return date (questionnaire Q23). */
    private static function r_items_out(array $c, array $p): array
    {
        $prm = [];
        $bs = self::bf($p, 'p.branch_id', $prm);
        $rows = Db::query("SELECT p.code, p.division_code, p.description, l.name location, b.code branch, p.expected_return_date, p.remarks,
            DATEDIFF(CURDATE(), p.expected_return_date) days_overdue
            FROM products p JOIN locations l ON l.id=p.location_id LEFT JOIN branches b ON b.id=p.branch_id
            WHERE l.kind='external' AND p.status NOT IN ('sold','dismantled','consumed') $bs ORDER BY p.expected_return_date IS NULL, p.expected_return_date", $prm);
        foreach ($rows as &$r) {
            $r['days_overdue'] = $r['days_overdue'] !== null && $r['days_overdue'] > 0 ? $r['days_overdue'] : null;
        }
        unset($r);
        if (! empty($p['overdue_only'])) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['days_overdue']));
        }

        return ['columns' => [self::txt('code', 'Code'), self::txt('division_code', 'Div'), self::txt('description', 'Description', 260), self::txt('location', 'Location', 200), self::txt('branch', 'Branch'),
            self::dt('expected_return_date', 'Expected Back'), self::num('days_overdue', 'Days Overdue'), self::txt('remarks', 'Remarks', 200)], 'rows' => $rows, 'drill' => 'product_code'];
    }

    private static function r_consignment_stock(array $c, array $p): array
    {
        $prm = [];
        $w = '';
        if (! empty($p['party_id'])) {
            $w = ' AND p.consignee_id=?';
            $prm[] = $p['party_id'];
        }
        $sub = fn ($col) => "(SELECT sm.$col FROM stock_movements sm WHERE sm.product_id=p.id AND sm.movement_type='consignment_out' AND sm.reversed=0 ORDER BY sm.id DESC LIMIT 1)";
        $rows = Db::query("SELECT c.code party_code, c.name party, p.code, p.division_code, p.description, p.carat_wt, p.gross_wt, b.code branch, {$sub('move_date')} sent_on, {$sub('voucher_no')} doc_no, {$sub('cost')} cost, p.tag_price
            FROM products p JOIN parties c ON c.id=p.consignee_id LEFT JOIN branches b ON b.id=p.branch_id WHERE p.status='consignment' $w ORDER BY c.name, p.code", $prm);
        $mp = [];
        $mw = '';
        if (! empty($p['party_id'])) {
            $mw = ' AND m.party_id=?';
            $mp[] = $p['party_id'];
        }
        foreach (Db::query("SELECT pa.name party, mt.name metal, -SUM(m.direction*m.gross_wt) gross, -SUM(m.direction*m.pure_wt) pure FROM metal_movements m JOIN parties pa ON pa.id=m.party_id JOIN metal_types mt ON mt.id=m.metal_type_id
            WHERE m.reversed=0 AND m.voucher_type IN ('CNS','CNR') $mw GROUP BY pa.id, pa.name, mt.id, mt.name HAVING ABS(gross)>0.0005", $mp) as $m) {
            $rows[] = ['party' => $m['party'], 'code' => 'METAL', 'division_code' => '-', 'description' => "{$m['metal']} on consignment (pure ".Core::r3($m['pure']).' g)', 'gross_wt' => Core::r3($m['gross'])];
        }

        return ['columns' => [self::txt('party', 'Consignee', 200), self::txt('doc_no', 'Consignment Doc'), self::dt('sent_on', 'Sent On'), self::txt('code', 'Code'), self::txt('division_code', 'Div'), self::txt('description', 'Description', 220),
            self::wt('carat_wt', 'Carat'), self::wt('gross_wt', 'Gross Wt'), self::money('cost', 'Cost'), self::money('tag_price', 'Tag Price'), self::txt('branch', 'Branch')], 'rows' => $rows, 'drill' => 'product_code'];
    }

    // ---------------------------------------------------------- manufacturing
    private static function r_job_register(array $c, array $p): array
    {
        $prm = [$p['from'], $p['to']];
        $w = self::bf($p, 'j.branch_id', $prm);
        if (! empty($p['status'])) {
            $w .= ' AND j.status=?';
            $prm[] = $p['status'];
        }
        if (! empty($p['worker_id'])) {
            $w .= ' AND (j.goldsmith_id=? OR j.setter_id=? OR EXISTS (SELECT 1 FROM job_card_items i WHERE i.job_card_id=j.id AND i.worker_id=?))';
            array_push($prm, $p['worker_id'], $p['worker_id'], $p['worker_id']);
        }
        $rows = Db::query("SELECT j.id, j.job_no, j.job_date, j.product_code, j.description, j.status, g.name goldsmith, s.name setter, j.finished_gross_wt, j.metal_cost, j.diamond_cost, j.stone_cost,
            j.other_cost, j.labour_cost, j.total_cost, j.tag_price, j.selling_price,
            (SELECT SUM(CASE WHEN i.item_kind='metal' THEN i.pure_wt WHEN i.item_kind='metal_return' THEN -i.pure_wt ELSE 0 END) FROM job_card_items i WHERE i.job_card_id=j.id) metal_pure,
            (SELECT COALESCE(SUM(l.taxable*v.exchange_rate),0) FROM voucher_lines l JOIN vouchers v ON v.id=l.voucher_id AND v.status='posted' JOIN voucher_types vt ON vt.code=v.voucher_type AND vt.category='sales' WHERE l.product_id=j.product_id) sold_value
            FROM job_cards j LEFT JOIN parties g ON g.id=j.goldsmith_id LEFT JOIN parties s ON s.id=j.setter_id WHERE j.job_date BETWEEN ? AND ? $w ORDER BY j.job_date, j.job_no", $prm);
        foreach ($rows as &$r) {
            $r['profit'] = $r['sold_value'] ? Core::r2($r['sold_value'] - $r['total_cost']) : null;
            $r['sold_value'] = self::nz($r['sold_value']);
        }
        unset($r);

        return ['columns' => [self::txt('job_no', 'Job No'), self::dt('job_date'), self::txt('product_code', 'Product Code'), self::txt('description', 'Description', 180), self::txt('status', 'Status'), self::txt('goldsmith', 'Goldsmith'),
            self::txt('setter', 'Setter'), self::wt('metal_pure', 'Metal Pure (g)'), self::money('metal_cost', 'Metal'), self::money('diamond_cost', 'Diamonds'), self::money('stone_cost', 'Color Stones'), self::money('other_cost', 'Other Codes'),
            self::money('labour_cost', 'Labour'), self::money('total_cost', 'Total Cost'), self::money('tag_price', 'Tag Price'), self::money('sold_value', 'Sold For'), self::money('profit', 'Profit')], 'rows' => $rows];
    }

    private static function r_worker_summary(array $c, array $p): array
    {
        $rows = Db::query("SELECT w.id, w.code, w.name, w.worker_role, COUNT(DISTINCT i.job_card_id) jobs, SUM(i.cost) charges
            FROM job_card_items i JOIN job_cards j ON j.id=i.job_card_id JOIN parties w ON w.id=i.worker_id WHERE i.item_kind='labour' AND j.status<>'cancelled' AND j.job_date BETWEEN ? AND ?
            GROUP BY w.id, w.code, w.name, w.worker_role ORDER BY w.worker_role, w.name", [$p['from'], $p['to']]);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['id']] = array_merge($r, ['charges' => Core::r2($r['charges'])]);
        }
        foreach (Db::query("SELECT pa.id, pa.code, pa.name, pa.worker_role, mt.name metal, SUM(CASE WHEN m.direction<0 THEN m.pure_wt ELSE 0 END) issued, SUM(CASE WHEN m.direction>0 THEN m.pure_wt ELSE 0 END) returned
            FROM metal_movements m JOIN parties pa ON pa.id=m.party_id JOIN metal_types mt ON mt.id=m.metal_type_id WHERE m.reversed=0 AND m.job_card_id IS NOT NULL AND pa.party_type='worker' AND m.move_date BETWEEN ? AND ?
            GROUP BY pa.id, pa.code, pa.name, pa.worker_role, mt.name", [$p['from'], $p['to']]) as $m) {
            if (! isset($out[$m['id']])) {
                $out[$m['id']] = ['code' => $m['code'], 'name' => $m['name'], 'worker_role' => $m['worker_role'], 'jobs' => null, 'charges' => null];
            }
            $out[$m['id']]['metal'] = trim(($out[$m['id']]['metal'] ?? '').'; '.sprintf('%s issued %.3f g / returned %.3f g (net %.3f g pure)', $m['metal'], $m['issued'], $m['returned'], $m['issued'] - $m['returned']), '; ');
        }

        return ['columns' => [self::txt('code', 'Code'), self::txt('name', 'Goldsmith / Setter', 220), self::txt('worker_role', 'Role'), self::num('jobs', 'Jobs', true), self::money('charges', 'Labour Charges'), self::txt('metal', 'Metal (via job cards)', 380)], 'rows' => array_values($out)];
    }

    private static function consumption(array $p, string $division): array
    {
        if ($division === 'metal') {
            $rows = Db::query("SELECT j.job_no, j.job_date, j.product_code, mt.name item, i.purity, CASE WHEN i.item_kind='metal' THEN i.gross_wt ELSE -i.gross_wt END gross, CASE WHEN i.item_kind='metal' THEN i.pure_wt ELSE -i.pure_wt END pure,
                CASE WHEN i.item_kind='metal' THEN i.cost ELSE -i.cost END cost, i.item_kind kind, g.name worker
                FROM job_card_items i JOIN job_cards j ON j.id=i.job_card_id JOIN metal_types mt ON mt.id=i.metal_type_id LEFT JOIN parties g ON g.id=j.goldsmith_id
                WHERE i.item_kind IN ('metal','metal_return') AND j.status IN ('in_progress','completed') AND j.job_date BETWEEN ? AND ? ORDER BY j.job_date, j.job_no", [$p['from'], $p['to']]);

            return ['columns' => [self::txt('job_no', 'Job'), self::dt('job_date'), self::txt('product_code', 'Finished Code'), self::txt('item', 'Metal'), self::num('purity', 'Purity'), self::txt('kind', 'Issue/Return'),
                self::wt('gross', 'Gross (g)'), self::wt('pure', 'Pure (g)'), self::money('cost', 'Cost'), self::txt('worker', 'Goldsmith')], 'rows' => $rows];
        }
        $rows = Db::query("SELECT j.job_no, j.job_date, j.product_code, p.code item, p.description, i.pcs, i.carat, i.cost, j.status FROM job_card_items i JOIN job_cards j ON j.id=i.job_card_id JOIN products p ON p.id=i.product_id
            WHERE i.item_kind='product' AND j.status IN ('in_progress','completed') AND j.job_date BETWEEN ? AND ? AND p.division_code=? ORDER BY j.job_date", [$p['from'], $p['to'], $division]);

        return ['columns' => [self::txt('job_no', 'Job'), self::dt('job_date'), self::txt('product_code', 'Finished Code'), self::txt('item', 'Component Code'), self::txt('description', 'Description', 220), self::num('pcs', 'Pcs', true),
            self::wt('carat', 'Carat'), self::money('cost', 'Cost'), self::txt('status', 'Job Status')], 'rows' => $rows];
    }

    private static function r_metal_consumption(array $c, array $p): array
    {
        return self::consumption($p, 'metal');
    }

    private static function r_diamond_consumption(array $c, array $p): array
    {
        return self::consumption($p, 'L');
    }

    private static function r_stone_consumption(array $c, array $p): array
    {
        return self::consumption($p, 'C');
    }

    private static function r_dismantle_register(array $c, array $p): array
    {
        $rows = Db::query("SELECT d.doc_no, d.doc_date, p.code, p.description, p.origin, YEAR(p.created_at) created_year, b.code branch, d.original_cost, d.recovered_value, d.wastage_wt, d.wastage_value, d.charges, d.loss_value, d.voucher_id, 'DSM' voucher_type
            FROM dismantles d JOIN products p ON p.id=d.product_id JOIN branches b ON b.id=d.branch_id WHERE d.doc_date BETWEEN ? AND ? ORDER BY d.doc_date", [$p['from'], $p['to']]);

        return ['columns' => [self::txt('doc_no', 'Doc No'), self::dt('doc_date'), self::txt('code', 'Product Code'), self::txt('description', 'Description', 200), self::txt('created_year', 'Made In'), self::txt('branch', 'Branch'),
            self::money('original_cost', 'Original Cost'), self::money('recovered_value', 'Recovered'), self::wt('wastage_wt', 'Wastage (g)'), self::money('wastage_value', 'Wastage Value'), self::money('charges', 'Charges'), self::money('loss_value', 'Loss')], 'rows' => $rows, 'drill' => 'voucher_id'];
    }

    // ---------------------------------------------------------- fixing & registers
    private static function r_fixing_register(array $c, array $p): array
    {
        $prm = [];
        $w = '';
        if (! empty($p['party_id'])) {
            $w .= ' AND g.party_id=?';
            $prm[] = $p['party_id'];
        }
        if (! empty($p['metal_type_id'])) {
            $w .= ' AND g.metal_type_id=?';
            $prm[] = $p['metal_type_id'];
        }
        $out = [];
        foreach (Db::query("SELECT pa.id party_id, pa.code, pa.name, mt.id metal_type_id, mt.name metal, SUM(g.metal_debit-g.metal_credit) unfixed FROM gl_entries g JOIN parties pa ON pa.id=g.party_id JOIN metal_types mt ON mt.id=g.metal_type_id
            WHERE g.cancelled=0 AND g.metal_type_id IS NOT NULL $w GROUP BY pa.id, pa.code, pa.name, mt.id, mt.name ORDER BY pa.name", $prm) as $b) {
            $f = Db::one("SELECT COALESCE(SUM(CASE WHEN fix_type='purchase' THEN fixed_wt END),0) fp, COALESCE(SUM(CASE WHEN fix_type='sale' THEN fixed_wt END),0) fs, COALESCE(SUM(amount),0) amt, COUNT(*) n
                FROM fixings WHERE status='active' AND party_id=? AND metal_type_id=?", [$b['party_id'], $b['metal_type_id']]);
            $out[] = ['code' => $b['code'], 'name' => $b['name'], 'metal' => $b['metal'], 'total' => Core::r3(abs($b['unfixed']) + $f['fp'] + $f['fs']), 'fixed_purchase' => self::nz(Core::r3($f['fp'])), 'fixed_sale' => self::nz(Core::r3($f['fs'])),
                'unfixed' => Core::r3($b['unfixed']), 'position' => $b['unfixed'] > 0.0005 ? 'Party owes metal (sale unfixed)' : ($b['unfixed'] < -0.0005 ? 'We owe metal (purchase unfixed)' : 'Settled'), 'fixings' => $f['n'], 'amount' => Core::r2($f['amt'])];
        }

        return ['columns' => [self::txt('code', 'Code'), self::txt('name', 'Party', 220), self::txt('metal', 'Metal'), self::wt('total', 'Total Qty (g)'), self::wt('fixed_purchase', 'Fixed - Purchase'), self::wt('fixed_sale', 'Fixed - Sale'),
            self::wt('unfixed', 'Unfixed Balance (g)'), self::txt('position', 'Position'), self::num('fixings', '# Fixings', true), self::money('amount', 'Fixed Value')], 'rows' => $out];
    }

    private static function r_fixing_list(array $c, array $p): array
    {
        $rows = Db::query('SELECT f.id, v.voucher_no, v.voucher_date, v.id voucher_id, v.voucher_type, f.fix_type, pa.name party, mt.name metal, f.fixed_wt, f.rate, f.amount, f.currency, f.status, rv.voucher_no related, b.code branch, u.username user
            FROM fixings f JOIN vouchers v ON v.id=f.voucher_id JOIN parties pa ON pa.id=f.party_id JOIN metal_types mt ON mt.id=f.metal_type_id JOIN branches b ON b.id=v.branch_id
            LEFT JOIN vouchers rv ON rv.id=f.related_voucher_id LEFT JOIN users u ON u.id=v.created_by WHERE v.voucher_date BETWEEN ? AND ? ORDER BY v.voucher_date', [$p['from'], $p['to']]);

        return ['columns' => [self::dt('voucher_date'), self::txt('voucher_no', 'Fixing Ref'), self::txt('fix_type', 'Type'), self::txt('party', 'Party', 200), self::txt('metal', 'Metal'), self::wt('fixed_wt', 'Fixed Qty (g)'), self::num('rate', 'Rate'),
            self::money('amount', 'Amount'), self::txt('currency', 'Cur'), self::txt('related', 'Related Invoice'), self::txt('branch', 'Branch'), self::txt('user', 'User'), self::txt('status', 'Status')], 'rows' => $rows, 'drill' => 'voucher_id'];
    }

    private static function r_document_register(array $c, array $p): array
    {
        $prm = [$p['from'], $p['to']];
        $w = self::bf($p, 'v.branch_id', $prm);
        if (! empty($p['voucher_type'])) {
            $w .= ' AND v.voucher_type=?';
            $prm[] = $p['voucher_type'];
        }
        if (! empty($p['status'])) {
            $w .= ' AND v.status=?';
            $prm[] = $p['status'];
        }
        $rows = Db::query("SELECT v.id voucher_id, v.voucher_date, v.voucher_type, v.voucher_no, v.party_name, b.code branch, v.currency, v.net_total, v.base_net_total, v.vat_total, v.status, v.narration, u.username created_by
            FROM vouchers v JOIN branches b ON b.id=v.branch_id LEFT JOIN users u ON u.id=v.created_by WHERE v.voucher_date BETWEEN ? AND ? $w ORDER BY v.voucher_date, v.voucher_no", $prm);

        return ['columns' => [self::dt('voucher_date'), self::txt('voucher_type', 'Type'), self::txt('voucher_no', 'Doc No'), self::txt('party_name', 'Party', 200), self::txt('branch', 'Branch'), self::txt('currency', 'Cur'),
            self::money('net_total', 'Amount (doc cur)', false), self::money('base_net_total', 'Amount AED'), self::money('vat_total', 'VAT'), self::txt('status', 'Status'), self::txt('narration', 'Narration', 240), self::txt('created_by', 'User')], 'rows' => $rows, 'drill' => 'voucher_id'];
    }

    private static function r_pdc_register(array $c, array $p): array
    {
        $prm = [$p['from'], $p['to']];
        $w = '';
        if (! empty($p['status'])) {
            $w = ' AND d.status=?';
            $prm[] = $p['status'];
        }
        $rows = Db::query("SELECT d.cheque_date, d.direction, d.cheque_no, d.bank_name, pa.name party, d.amount, d.status, d.status_date, v.voucher_no, v.id voucher_id, v.voucher_type, b.code branch
            FROM pdcs d JOIN vouchers v ON v.id=d.voucher_id AND v.status='posted' LEFT JOIN parties pa ON pa.id=d.party_id JOIN branches b ON b.id=d.branch_id WHERE d.cheque_date BETWEEN ? AND ? $w ORDER BY d.cheque_date", $prm);

        return ['columns' => [self::dt('cheque_date', 'Cheque Date'), self::txt('direction', 'Received / Issued'), self::txt('cheque_no', 'Cheque No'), self::txt('bank_name', 'Bank'), self::txt('party', 'Party', 200), self::money('amount', 'Amount'),
            self::txt('status', 'Status'), self::dt('status_date', 'Status Date'), self::txt('voucher_no', 'Voucher'), self::txt('branch', 'Branch')], 'rows' => $rows, 'drill' => 'voucher_id'];
    }

    private static function r_day_book(array $c, array $p): array
    {
        $prm = [$p['from'], $p['to']];
        $w = self::bf($p, 'g.branch_id', $prm);
        $rows = Db::query("SELECT g.entry_date, g.voucher_no, g.voucher_id, g.voucher_type, a.code, a.name, g.narration, g.debit, g.credit, b.code branch FROM gl_entries g JOIN accounts a ON a.id=g.account_id JOIN branches b ON b.id=g.branch_id
            WHERE g.cancelled=0 AND g.entry_date BETWEEN ? AND ? $w ORDER BY g.entry_date, g.voucher_id, g.id", $prm);

        return ['columns' => [self::dt('entry_date'), self::txt('voucher_no', 'Doc'), self::txt('code', 'A/C'), self::txt('name', 'Account', 220), self::txt('narration', 'Narration', 300), self::money('debit', 'Debit'), self::money('credit', 'Credit'), self::txt('branch', 'Branch')], 'rows' => $rows, 'drill' => 'voucher_id'];
    }
}
