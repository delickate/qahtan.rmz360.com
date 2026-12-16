<?php

namespace App\Console\Commands;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Services\Auth;
use App\Erp\Services\Vouchers;
use App\Erp\TaxEngine;
use Illuminate\Console\Command;

/**
 * Loads the company's Suntech data (already converted into the MySQL database `qahtan_legacy`) into the ERP:
 * branches, currencies, chart of accounts, customers and suppliers, coded stock on hand, loose metal and
 * opening balances. Past documents are not re-posted (questionnaire Q150) - only balances as at the cut-off.
 *
 * Suntech keeps stock on the periodic method and never closes income / expense into retained earnings, so
 * balance-sheet accounts are carried over, all income and expense is netted into Retained Earnings, and
 * stock enters through the opening stock documents (credit Opening Balance Equity) for the accountant to review.
 * Re-run with --fresh on the final year-end data before go-live.
 */
class ImportSuntech extends Command
{
    protected $signature = 'qj:import-suntech
        {--legacy-db=qahtan_legacy : MySQL database holding the converted Suntech data}
        {--as-of= : Include Suntech transactions up to this date (default: all)}
        {--date=2027-01-01 : Date of the opening balance and opening stock documents}
        {--metal-rate=* : Value of loose metal per pure gram, e.g. --metal-rate=GOLD=480 (default: the metal\'s current rate)}
        {--fresh : Delete existing documents, stock, customers and suppliers first (test data)}
        {--force : Do not ask for confirmation}';

    protected $description = 'Load customers, suppliers, accounts, stock and opening balances from the Suntech (legacy) database';

    /** Suntech account class => ERP account type. */
    private const CLASS_TYPES = [
        'CA01' => 'asset', 'FA01' => 'asset', 'IA01' => 'asset', 'IN01' => 'asset', 'AD01' => 'asset', 'CS01' => 'asset', 'DR01' => 'asset',
        'CL01' => 'liability', 'BO01' => 'liability',
        'CA02' => 'equity', 'RE01' => 'equity', 'RS01' => 'equity',
        'SA01' => 'income', 'OI01' => 'income',
        'PU01' => 'expense', 'DE01' => 'expense', 'DE02' => 'expense', 'IE01' => 'expense', 'OS01' => 'expense', 'AP01' => 'expense',
    ];

    /** Suntech metal division => ERP metal type code. */
    private const METALS = ['G' => 'GOLD', 'S' => 'SILVER', 'T' => 'PLATINUM', 'U' => 'PALLADIUM'];

    private const CODED_DIVISIONS = ['D', 'M', 'W', 'C', 'L', 'P'];

    private const MARK = 'Suntech import';

    private string $L;

    private string $asOf;

    /** @var array<string, int> Suntech branch code => ERP branch id */
    private array $branches = [];

    /** @var array<string, int> Suntech account code => ERP account id */
    private array $accounts = [];

    /** @var array<string, string> Suntech account code => ERP account type */
    private array $accountTypes = [];

    /** @var list<string> */
    private array $notes = [];

    public function handle(): int
    {
        $this->L = '`'.str_replace('`', '', (string) $this->option('legacy-db')).'`';
        if (! Db::one('SELECT 1 FROM information_schema.tables WHERE table_schema=? AND table_name=?', [trim($this->L, '`'), 'account_master'])) {
            $this->error('Legacy database '.$this->L.' with ACCOUNT_MASTER not found.');

            return self::FAILURE;
        }
        $this->asOf = $this->option('as-of') ?: (string) Db::val("SELECT DATE(MAX(VOCDATE)) FROM {$this->L}.ACCOUNT_TRANSACTION");
        $date = (string) $this->option('date');
        $this->info("Suntech data up to {$this->asOf}; opening documents dated $date.");
        if ($this->option('fresh') && ! $this->option('force') && ! $this->confirm('This deletes all documents, stock, customers and suppliers in the ERP database. Continue?')) {
            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            $this->step('Clearing existing documents, stock and parties', fn () => $this->wipe());
        }
        $this->step('Branches', fn () => $this->importBranches());
        $this->step('Currencies', fn () => $this->importCurrencies());
        $this->step('Chart of accounts', fn () => $this->importAccounts());
        $this->step('Customers and suppliers', fn () => $this->importParties());
        Core::clearCaches();

        $adminId = (int) Db::val("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='Administrator' AND u.is_active=1 AND u.all_branches=1 ORDER BY u.id LIMIT 1");
        if (! $adminId) {
            $this->error('An active Administrator user with access to all branches is needed to post the opening documents.');

            return self::FAILURE;
        }
        $ctx = Auth::loadUserCtx($adminId, $this->branches['HO'] ?? null);

        $this->step('Opening balances', fn () => $this->openingBalances($ctx, $date));
        $this->step('Stock codes and opening stock', fn () => $this->openingStock($ctx, $date));
        $this->step('Loose metal', fn () => $this->openingMetal($ctx, $date));

        if ($this->notes) {
            $this->newLine();
            $this->warn('Please review:');
            foreach ($this->notes as $note) {
                $this->line(' - '.$note);
            }
        }

        return self::SUCCESS;
    }

    private function step(string $title, callable $fn): void
    {
        $this->output->write(str_pad($title.' ', 42, '.').' ');
        $started = microtime(true);
        $result = $fn();
        $this->line($result.sprintf('  (%.1fs)', microtime(true) - $started));
    }

    private function wipe(): string
    {
        foreach (['allocations', 'dismantle_items', 'dismantles', 'einvoice_log', 'fixings', 'gl_entries', 'job_card_items', 'job_cards', 'metal_movements', 'pdcs',
            'product_attachments', 'products', 'stock_movements', 'stock_verification_items', 'stock_verifications', 'tax_overrides', 'voucher_lines',
            'voucher_payments', 'vouchers', 'doc_series'] as $table) {
            Db::exec("DELETE FROM `$table`");
        }
        $partyAccounts = array_column(Db::query('SELECT account_id FROM parties WHERE is_walkin=0'), 'account_id');
        Db::exec('DELETE FROM parties WHERE is_walkin=0');
        if ($partyAccounts) {
            Db::exec('DELETE FROM accounts WHERE id IN ('.Db::in($partyAccounts).')', $partyAccounts);
        }
        Db::exec('UPDATE branches SET cash_account_id=NULL WHERE cash_account_id IN (SELECT id FROM accounts WHERE remarks LIKE ?)', [self::MARK.'%']);
        $deleted = Db::exec('DELETE FROM accounts WHERE remarks LIKE ? AND is_group=0', [self::MARK.'%']);
        $deleted += Db::exec('DELETE FROM accounts WHERE remarks LIKE ? AND is_group=1', [self::MARK.'%']);

        return count($partyAccounts).' parties, '.$deleted.' imported accounts removed';
    }

    private function importBranches(): string
    {
        $added = 0;
        foreach (Db::query("SELECT BRANCH_CODE, DESCRIPTION, ADDRESS, PHONE, EMAIL FROM {$this->L}.BRANCH_MASTER") as $b) {
            $code = trim((string) $b['BRANCH_CODE']);
            $id = Db::val('SELECT id FROM branches WHERE code=?', [$code]);
            if (! $id) {
                $id = Db::insert('branches', ['company_id' => (int) Db::val('SELECT id FROM companies ORDER BY id LIMIT 1'), 'code' => $code, 'name' => trim((string) $b['DESCRIPTION']) ?: $code,
                    'address' => trim((string) $b['ADDRESS']) ?: null, 'phone' => trim((string) $b['PHONE']) ?: null, 'email' => trim((string) $b['EMAIL']) ?: null, 'is_active' => 1]);
                foreach (['SHOW' => ['Showcase', 'store'], 'CNTR' => ['Counter', 'store'], 'SAFE' => ['Safe', 'store'], 'TRAY' => ['Tray', 'store'], 'OUT' => ['Out for repair / polishing / certification', 'external']] as $lc => [$ln, $lk]) {
                    Db::insert('locations', ['branch_id' => $id, 'code' => $lc, 'name' => $ln, 'kind' => $lk, 'is_active' => 1]);
                }
                $added++;
                $this->notes[] = "New branch $code ({$b['DESCRIPTION']}) was added - set its country / emirate and give users access to it.";
            }
            $this->branches[$code] = (int) $id;
        }

        return count($this->branches)." branches ($added new)";
    }

    private function importCurrencies(): string
    {
        $n = 0;
        foreach (Db::query("SELECT CURRENCY_CODE, DESCRIPTION, CONV_RATE FROM {$this->L}.CURRENCY_MASTER") as $c) {
            $code = strtoupper(trim((string) $c['CURRENCY_CODE']));
            if ($code === '' || strlen($code) > 5) {
                continue;
            }
            if (Db::one('SELECT 1 FROM currencies WHERE code=?', [$code])) {
                Db::update('currencies', ['rate' => (float) $c['CONV_RATE'] ?: 1], 'code=? AND is_base=0', [$code]);
            } else {
                Db::insert('currencies', ['code' => $code, 'name' => trim((string) $c['DESCRIPTION']) ?: $code, 'rate' => (float) $c['CONV_RATE'] ?: 1, 'is_base' => 0, 'is_active' => 1]);
            }
            $n++;
        }

        return "$n currencies";
    }

    /** Ledger, bank and general accounts (not customers / suppliers), grouped under their Suntech level-2 group. */
    private function importAccounts(): string
    {
        $tree = [];
        foreach (Db::query("SELECT CODE, PARENT_CODE, ACCOUNT_LEVEL, ACCODE, ACCOUNT_HEAD FROM {$this->L}.ACCOUNT_MAIN") as $n) {
            $tree[(int) $n['CODE']] = $n;
        }
        $byAccode = [];
        foreach ($tree as $node) {
            if (trim((string) $node['ACCODE']) !== '') {
                $byAccode[trim((string) $node['ACCODE'])] = $node;
            }
        }
        $roots = [];
        foreach (Db::query('SELECT id, type FROM accounts WHERE parent_id IS NULL AND is_group=1') as $r) {
            $roots[$r['type']] = (int) $r['id'];
        }
        $groups = [];
        $created = 0;
        $renamed = [];
        $rows = Db::query("SELECT ACCODE, ACCOUNT_HEAD, ACCOUNT_MODE, CLASS_CODE, CURRENCY_CODE, IS_CASH_ACCOUNT FROM {$this->L}.ACCOUNT_MASTER
            WHERE ACCOUNT_TYPE='A' AND ACCOUNT_MODE NOT IN ('R','P') AND TRIM(ACCODE)<>''");
        foreach ($rows as $a) {
            $accode = trim((string) $a['ACCODE']);
            $type = self::CLASS_TYPES[$a['CLASS_CODE']] ?? 'asset';
            $node = $byAccode[$accode] ?? null;
            while ($node && (int) $node['ACCOUNT_LEVEL'] > 2 && isset($tree[(int) $node['PARENT_CODE']])) {
                $node = $tree[(int) $node['PARENT_CODE']];
            }
            $groupKey = ($node ? $node['CODE'] : 'X').$type[0];
            if (! isset($groups[$groupKey])) {
                $groupCode = 'SG'.$groupKey;
                $groups[$groupKey] = (int) (Db::val('SELECT id FROM accounts WHERE code=?', [$groupCode]) ?: Db::insert('accounts', ['code' => $groupCode,
                    'name' => ucwords(strtolower(trim((string) ($node['ACCOUNT_HEAD'] ?? 'Other accounts')))).' (Suntech)', 'type' => $type, 'parent_id' => $roots[$type] ?? null,
                    'is_group' => 1, 'remarks' => self::MARK]));
            }
            $code = $accode;
            if (Db::one('SELECT 1 FROM accounts WHERE code=? AND (remarks IS NULL OR remarks NOT LIKE ?)', [$code, self::MARK.'%'])) {
                $code = 'S'.$accode;
                $renamed[] = $accode;
            }
            $subType = $a['ACCOUNT_MODE'] === 'B' ? 'bank' : ((int) $a['IS_CASH_ACCOUNT'] ? 'cash' : null);
            $data = ['name' => trim((string) $a['ACCOUNT_HEAD']), 'type' => $type, 'parent_id' => $groups[$groupKey], 'is_group' => 0, 'sub_type' => $subType,
                'currency' => $this->currency($a['CURRENCY_CODE']), 'is_active' => 1, 'remarks' => self::MARK.': '.$accode];
            $id = Db::val('SELECT id FROM accounts WHERE code=?', [$code]);
            if ($id) {
                Db::update('accounts', $data, 'id=?', [$id]);
            } else {
                $id = Db::insert('accounts', ['code' => $code] + $data);
                $created++;
            }
            $this->accounts[$accode] = (int) $id;
            $this->accountTypes[$accode] = $type;
        }
        foreach (Db::query("SELECT BRANCH_CODE, CASH_ACCODE FROM {$this->L}.BRANCH_MASTER") as $b) {
            $cash = $this->accounts[trim((string) $b['CASH_ACCODE'])] ?? null;
            if ($cash && isset($this->branches[trim((string) $b['BRANCH_CODE'])])) {
                Db::update('branches', ['cash_account_id' => $cash], 'id=?', [$this->branches[trim((string) $b['BRANCH_CODE'])]]);
            }
        }
        if ($renamed) {
            $this->notes[] = count($renamed).' Suntech account codes clashed with ERP system accounts and were prefixed with "S" (e.g. S'.$renamed[0].').';
        }

        return count($rows)." accounts ($created new) in ".count($groups).' groups';
    }

    /** Customers (Suntech mode R) and suppliers (mode P). Accounts unused for 3 years and with no balance are made inactive. */
    private function importParties(): string
    {
        $since = date('Y-m-d', strtotime($this->asOf.' -3 years'));
        $activity = [];
        foreach (Db::query("SELECT ACCODE, MAX(VOCDATE) last, SUM(AMOUNTCC) bal FROM {$this->L}.ACCOUNT_TRANSACTION WHERE VOCDATE<=? GROUP BY ACCODE", [$this->asOf.' 23:59:59']) as $r) {
            $activity[trim((string) $r['ACCODE'])] = $r;
        }
        $debtors = Core::acc('DEBTORS');
        $creditors = Core::acc('CREDITORS');
        $counts = ['customer' => 0, 'supplier' => 0, 'active' => 0];
        $rows = Db::query("SELECT * FROM {$this->L}.ACCOUNT_MASTER WHERE ACCOUNT_TYPE='A' AND ACCOUNT_MODE IN ('R','P') AND TRIM(ACCODE)<>''");
        foreach ($rows as $a) {
            $code = trim((string) $a['ACCODE']);
            $kind = $a['ACCOUNT_MODE'] === 'R' ? 'customer' : 'supplier';
            if (Db::one('SELECT 1 FROM accounts WHERE code=? AND id NOT IN (SELECT account_id FROM parties)', [$code])) {
                $this->notes[] = "Party $code clashes with an account code and was skipped.";

                continue;
            }
            $act = $activity[$code] ?? null;
            $active = $act && (substr((string) $act['last'], 0, 10) >= $since || abs((float) $act['bal']) > 0.005) && ! (int) $a['AC_ONHOLD'];
            $country = strtoupper(trim((string) $a['COUNTRY_CODE']));
            $trn = preg_replace('/\D+/', '', (string) $a['VATNUMBER']);
            $name = trim((string) $a['ACCOUNT_HEAD']);
            $address = trim(implode("\n", array_filter([trim((string) $a['ADDRESS']), trim((string) $a['POBOX_NO']) ? 'P.O. Box '.trim((string) $a['POBOX_NO']) : null])));
            $existing = Db::one('SELECT id, account_id FROM parties WHERE code=?', [$code]);
            $accountId = $existing ? (int) $existing['account_id'] : Db::insert('accounts', ['code' => $code, 'name' => $name, 'type' => $kind === 'customer' ? 'asset' : 'liability',
                'parent_id' => $kind === 'customer' ? $debtors : $creditors, 'sub_type' => 'party', 'currency' => $this->currency($a['CURRENCY_CODE']), 'is_active' => $active ? 1 : 0]);
            $party = ['account_id' => $accountId, 'code' => $code, 'name' => $name, 'party_type' => $kind, 'address' => $address ?: null, 'country' => $country ?: 'UAE',
                'phone' => trim((string) $a['TEL1']) ?: null, 'mobile' => trim((string) $a['TEL2']) ?: null, 'email' => trim((string) $a['EMAIL']) ?: null,
                'trn' => $trn ?: null, 'vat_registered' => strlen($trn) >= 15 ? 1 : 0, 'is_foreign' => $country !== '' && ! in_array($country, ['UAE', 'AE', 'U.A.E', 'DUBAI'], true) ? 1 : 0,
                'credit_limit' => (float) $a['CRLMT_OVERALL'], 'payment_terms' => (int) $a['CREDIT_DAYS'], 'currency' => $this->currency($a['CURRENCY_CODE']),
                'id_type' => trim((string) $a['ID_TYPE']) ?: null, 'id_number' => trim((string) $a['IDNO']) ?: null,
                'bank_name' => trim((string) $a['AC_BANKNAME']) ?: null, 'bank_account_no' => trim((string) $a['AC_BANK_ACNO']) ?: null,
                'bank_iban' => trim((string) $a['IBANNO']) ?: null, 'bank_swift' => trim((string) $a['AC_SWIFTID']) ?: null,
                'remarks' => trim((string) $a['REMARKS']) ?: null, 'is_active' => $active ? 1 : 0];
            if ($existing) {
                Db::update('parties', $party, 'id=?', [$existing['id']]);
                Db::update('accounts', ['name' => $name, 'is_active' => $active ? 1 : 0], 'id=?', [$accountId]);
            } else {
                Db::insert('parties', $party);
            }
            $this->accounts[$code] = $accountId;
            $this->accountTypes[$code] = $kind === 'customer' ? 'asset' : 'liability';
            $counts[$kind]++;
            $counts['active'] += $active ? 1 : 0;
        }

        return "{$counts['customer']} customers, {$counts['supplier']} suppliers ({$counts['active']} active)";
    }

    /** One opening balance document per branch: balance-sheet accounts and parties; income and expense netted into Retained Earnings. */
    private function openingBalances(array $ctx, string $date): string
    {
        $rows = Db::query("SELECT BRANCH_CODE, ACCODE, SUM(AMOUNTCC) bal, SUM(METAL_WT) metal FROM {$this->L}.ACCOUNT_TRANSACTION WHERE VOCDATE<=?
            GROUP BY BRANCH_CODE, ACCODE HAVING ABS(SUM(AMOUNTCC))>0.004 OR ABS(SUM(METAL_WT))>0.0005", [$this->asOf.' 23:59:59']);
        $gold = (int) Db::val("SELECT id FROM metal_types WHERE code='GOLD'");
        $byBranch = [];
        $profit = [];
        $missing = [];
        foreach ($rows as $r) {
            $branch = trim((string) $r['BRANCH_CODE']);
            $accode = trim((string) $r['ACCODE']);
            if (! isset($this->branches[$branch])) {
                $missing['branch '.$branch] = true;

                continue;
            }
            if (! isset($this->accounts[$accode])) {
                $missing['account '.$accode] = true;

                continue;
            }
            $bal = round((float) $r['bal'], 2);
            if (in_array($this->accountTypes[$accode], ['income', 'expense'], true)) {
                $profit[$branch] = ($profit[$branch] ?? 0) + $bal;

                continue;
            }
            $metal = round((float) $r['metal'], 3);
            $line = ['line_kind' => 'account', 'account_id' => $this->accounts[$accode], 'debit' => $bal > 0 ? $bal : 0, 'credit' => $bal < 0 ? -$bal : 0, 'description' => 'Opening balance (Suntech '.$accode.')'];
            if (abs($metal) >= 0.0005) {
                $line += ['metal_type_id' => $gold, 'extra' => ['metal_debit' => $metal > 0 ? $metal : 0, 'metal_credit' => $metal < 0 ? -$metal : 0]];
            }
            $byBranch[$branch][] = $line;
        }
        $docs = [];
        foreach ($byBranch as $branch => $lines) {
            $net = round($profit[$branch] ?? 0, 2);
            if (abs($net) > 0.004) {
                $lines[] = ['line_kind' => 'account', 'account_id' => Core::acc('RETAINED'), 'debit' => $net > 0 ? $net : 0, 'credit' => $net < 0 ? -$net : 0,
                    'description' => 'Accumulated profit / loss to '.$this->asOf.' (Suntech income and expense)'];
            }
            $v = $this->post($ctx, ['voucher_type' => 'AOB', 'voucher_date' => $date, 'branch_id' => $this->branches[$branch], 'extra' => ['auto_balance' => true, 'source' => 'suntech', 'as_of' => $this->asOf],
                'narration' => "Opening balances from Suntech as at {$this->asOf}", 'lines' => $lines]);
            $docs[] = "$branch {$v['voucher_no']} (".count($lines).' lines)';
        }
        if ($missing) {
            $this->notes[] = 'Balances skipped (unknown '.implode(', ', array_slice(array_keys($missing), 0, 10)).(count($missing) > 10 ? ' ...' : '').').';
        }
        $this->notes[] = 'Differences in each branch\'s opening balances were posted to Opening Balance Equity - check it with the accountant.';

        return implode('; ', $docs) ?: 'no balances';
    }

    /** Coded items (jewellery, watches, stones, pearls, manufactured) with stock on hand at the cut-off. */
    private function openingStock(array $ctx, string $date): string
    {
        $balances = Db::query("SELECT t.STOCK_CODE, t.BRANCH_CODE, MAX(t.DIVISION_CODE) division, SUM(t.PCS) pcs, SUM(t.GROSSWT) gross, SUM(t.CARAT) carat,
            SUM(CASE WHEN t.VOCTYPE IN ('CPU','CPR') THEN t.PCS ELSE 0 END) consigned_in
            FROM {$this->L}.STOCK_TRANSACTION t WHERE t.DIVISION_CODE IN (".Db::in(self::CODED_DIVISIONS).') AND t.VOCDATE<=?
            GROUP BY t.STOCK_CODE, t.BRANCH_CODE', [...self::CODED_DIVISIONS, $this->asOf.' 23:59:59']);
        $onHand = [];
        $negative = 0;
        foreach ($balances as $b) {
            $isLot = $b['division'] === 'L';
            $qty = $isLot ? (float) $b['gross'] : (float) $b['pcs'];
            if ($qty < -0.0005) {
                $negative++;
            }
            if ($qty <= 0.0005) {
                continue;
            }
            $code = trim((string) $b['STOCK_CODE']);
            if (isset($onHand[$code]) && $onHand[$code]['qty'] >= $qty) {
                continue;
            }
            $onHand[$code] = ['branch' => trim((string) $b['BRANCH_CODE']), 'division' => $b['division'], 'qty' => $qty, 'pcs' => max(1, (float) $b['pcs']),
                'carat' => $isLot ? round($qty, 3) : 0.0, 'consigned_in' => (float) $b['consigned_in'] > 0];
        }
        $byBranch = [];
        $consignedIn = 0;
        foreach (array_chunk(array_keys($onHand), 500) as $chunk) {
            $master = [];
            foreach (Db::query("SELECT * FROM {$this->L}.DIAMOND_STOCK_MASTER WHERE STOCK_CODE IN (".Db::in($chunk).')', $chunk) as $m) {
                $master[trim((string) $m['STOCK_CODE'])] = $m;
            }
            $costs = [];
            foreach (Db::query("SELECT * FROM {$this->L}.BRANCH_DIAMOND_COST WHERE BDC_STOCK_CODE IN (".Db::in($chunk).')', $chunk) as $c) {
                $costs[trim((string) $c['BDC_STOCK_CODE'])][trim((string) $c['BDC_BRANCH_CODE'])] = $c;
            }
            foreach ($chunk as $code) {
                $s = $onHand[$code];
                if (! isset($this->branches[$s['branch']])) {
                    continue;
                }
                $m = $master[$code] ?? [];
                $bc = $costs[$code][$s['branch']] ?? (isset($costs[$code]) ? reset($costs[$code]) : []);
                $cost = round((float) (($bc['BDC_STOCK_LCCOST'] ?? 0) ?: ($m['STOCK_LCCOST'] ?? 0)), 2);
                $price = round((float) (($bc['BDC_PRICE1LC'] ?? 0) ?: ($m['PRICE1LC'] ?? 0)), 2);
                $productId = $this->upsertProduct($code, $s, $m, $cost, $price);
                if ($s['consigned_in'] && ! $this->purchased($code)) {
                    Db::update('products', ['ownership' => 'consignment_in', 'origin' => 'consignment_in'], 'id=?', [$productId]);
                    $consignedIn++;

                    continue;
                }
                $byBranch[$s['branch']][] = ['line_kind' => 'product', 'product_id' => $productId, 'pcs' => $s['pcs'], 'carat' => $s['carat'],
                    'gross_wt' => (float) ($m['METAL_TOTALGROSSWT'] ?? 0), 'metal_amount' => $cost, 'rate_basis' => 'lump', 'description' => mb_substr(trim((string) ($m['STOCK_DESCRIPTION'] ?? $code)), 0, 255)];
            }
        }
        $docs = [];
        $items = 0;
        foreach ($byBranch as $branch => $lines) {
            foreach (array_chunk($lines, 400) as $part) {
                $v = $this->post($ctx, ['voucher_type' => 'OPS', 'voucher_date' => $date, 'branch_id' => $this->branches[$branch], 'extra' => ['source' => 'suntech', 'as_of' => $this->asOf],
                    'narration' => "Opening stock from Suntech as at {$this->asOf}", 'lines' => $part]);
                $docs[] = "$branch {$v['voucher_no']}";
                $items += count($part);
            }
        }
        if ($negative) {
            $this->notes[] = "$negative Suntech stock codes have a negative balance and were not loaded (see Suntech stock balance report).";
        }
        if ($consignedIn) {
            $this->notes[] = "$consignedIn codes held on consignment from suppliers were created without stock value - receive them with a Consignment Purchase (CPU).";
        }
        $this->notes[] = 'Loose stone lots (division L) were loaded with their remaining carat weight and the Suntech cost of the lot - confirm partly-sold lot costs.';

        return "$items codes in stock (".implode(', ', $docs).')';
    }

    private function purchased(string $code): bool
    {
        return (bool) Db::one("SELECT 1 FROM {$this->L}.STOCK_TRANSACTION WHERE STOCK_CODE=? AND VOCTYPE IN ('DPU','DOP','IP1','OS1','RPU','ISP') LIMIT 1", [$code]);
    }

    private function upsertProduct(string $code, array $s, array $m, float $cost, float $price): int
    {
        $str = fn ($k, $len = 255) => ($v = trim((string) ($m[$k] ?? ''))) !== '' ? mb_substr($v, 0, $len) : null;
        $num = fn ($k) => isset($m[$k]) && is_numeric($m[$k]) ? (float) $m[$k] : 0.0;
        $date = fn ($k) => ! empty($m[$k]) ? substr((string) $m[$k], 0, 10) : null;
        $supplier = $str('SUPPLIER_CODE') ? Db::val('SELECT id FROM parties WHERE code=?', [$str('SUPPLIER_CODE')]) : null;
        $karat = $num('METALKARAT');
        $row = [
            'code' => $code, 'division_code' => $s['division'], 'description' => $str('STOCK_DESCRIPTION') ?? $code, 'category' => $str('CATEGORY_CODE', 80), 'brand' => $str('BRAND_CODE', 80),
            'product_type' => $str('TYPE_CODE', 80), 'metal_type_id' => $num('METAL_TOTALGROSSWT') > 0 ? Db::val("SELECT id FROM metal_types WHERE code='GOLD'") : null,
            'purity' => $karat > 0 ? TaxEngine::normPurity($karat <= 24 ? $karat / 24 * 1000 : $karat) : null,
            'gross_wt' => $num('METAL_TOTALGROSSWT'), 'net_wt' => $num('METAL_GROSSWT'), 'diamond_wt' => $num('DIA_CARAT'), 'colorstone_wt' => $num('COLOR_CARAT'),
            'carat_wt' => $s['division'] === 'L' ? $s['carat'] : $num('TOTCARAT'), 'pcs' => (int) max(1, round($s['pcs'])),
            'certificate_no' => $str('CERT_NO', 60), 'laboratory' => $str('CERT_BY', 60), 'certificate_date' => $date('CERT_DATE'), 'model_no' => $str('MODEL_NO', 80),
            'purchase_date' => $date('PURDATE'), 'supplier_id' => $supplier, 'purchase_invoice_no' => $str('PURVOCTYPE_NO', 60), 'cost' => $cost,
            'tag_description' => $str('TAG_LINES'), 'tag_price' => $price, 'selling_amount' => $price, 'branch_id' => $this->branches[$s['branch']],
            'picture_path' => null, 'barcode' => $code, 'remarks' => $str('COMMENTS', 2000), 'status' => 'draft', 'origin' => 'opening',
            'attrs' => json_encode(array_filter(['color' => $str('COLOR'), 'clarity' => $str('CLARITY'), 'shape' => $str('SHAPE'), 'size' => $str('SIZE'), 'pearl_type' => $str('PEARL_TYPE'),
                'strap_type' => $str('STRAP_TYPE'), 'watch_type' => $str('WATCH_TYPE'), 'suntech_item' => $str('ITEM'), 'suntech_picture' => $str('PICTURE_NAME')]), JSON_UNESCAPED_UNICODE),
        ];
        $id = Db::val('SELECT id FROM products WHERE code=?', [$code]);
        if ($id) {
            if (Db::one("SELECT 1 FROM products WHERE id=? AND status<>'draft'", [$id])) {
                throw new AppError("Code $code is already in stock in the ERP - run with --fresh to reload stock.");
            }
            Db::update('products', $row, 'id=?', [$id]);

            return (int) $id;
        }

        return Db::insert('products', $row);
    }

    /** Loose metal (gold, silver, platinum) per branch and karat, valued per pure gram. */
    private function openingMetal(array $ctx, string $date): string
    {
        $rates = [];
        foreach ((array) $this->option('metal-rate') as $opt) {
            [$metal, $rate] = array_pad(explode('=', (string) $opt, 2), 2, null);
            $rates[strtoupper(trim((string) $metal))] = (float) $rate;
        }
        $metals = [];
        foreach (Db::query('SELECT id, code, current_rate FROM metal_types') as $m) {
            $metals[$m['code']] = $m;
        }
        $master = [];
        foreach (Db::query("SELECT STOCK_CODE, DIVISION_CODE, PURITY FROM {$this->L}.METAL_STOCK_MASTER") as $m) {
            $master[trim((string) $m['STOCK_CODE'])] = $m;
        }
        $rows = Db::query("SELECT BRANCH_CODE, STOCK_CODE, DIVISION_CODE, SUM(GROSSWT) gross FROM {$this->L}.STOCK_TRANSACTION
            WHERE DIVISION_CODE IN ('G','S','T','U') AND VOCDATE<=? GROUP BY BRANCH_CODE, STOCK_CODE, DIVISION_CODE", [$this->asOf.' 23:59:59']);
        $byBranch = [];
        $skipped = [];
        $usedRates = [];
        foreach ($rows as $r) {
            $code = trim((string) $r['STOCK_CODE']);
            $branch = trim((string) $r['BRANCH_CODE']);
            $gross = round((float) $r['gross'], 3);
            if (abs($gross) < 0.0005) {
                continue;
            }
            if (! isset($master[$code]) || $gross < 0 || ! isset($this->branches[$branch])) {
                $skipped[] = "$branch $code ".number_format($gross, 3).' g';

                continue;
            }
            $metalCode = self::METALS[$master[$code]['DIVISION_CODE']] ?? self::METALS[$r['DIVISION_CODE']] ?? null;
            $metal = $metals[$metalCode] ?? null;
            if (! $metal) {
                $skipped[] = "$branch $code";

                continue;
            }
            $purity = TaxEngine::normPurity((float) $master[$code]['PURITY'] * 1000);
            $form = preg_match('/SCP|SCRAP/i', $code) ? 'scrap' : (preg_match('/^(995|999|9999|TTB)$|BAR/i', $code) ? 'bullion' : 'jewellery');
            $purityRow = Db::one('SELECT id FROM metal_purities WHERE metal_type_id=? AND is_active=1 AND is_scrap=? AND ? BETWEEN min_purity AND max_purity ORDER BY sort_order LIMIT 1',
                [$metal['id'], $form === 'scrap' ? 1 : 0, $purity]) ?: Db::one('SELECT id FROM metal_purities WHERE metal_type_id=? AND is_active=1 AND ? BETWEEN min_purity AND max_purity ORDER BY is_scrap, sort_order LIMIT 1', [$metal['id'], $purity]);
            $rate = $rates[$metalCode] ?? (float) $metal['current_rate'];
            $usedRates[$metalCode] = $rate;
            $pure = round($gross * $purity / 1000, 3);
            $byBranch[$branch][] = ['line_kind' => 'metal', 'metal_type_id' => $metal['id'], 'purity_id' => $purityRow['id'] ?? null, 'purity' => $purity, 'metal_form' => $form,
                'gross_wt' => $gross, 'rate_basis' => 'lump', 'metal_amount' => round($pure * $rate, 2), 'description' => "Suntech $code"];
        }
        $docs = [];
        foreach ($byBranch as $branch => $lines) {
            $v = $this->post($ctx, ['voucher_type' => 'OPM', 'voucher_date' => $date, 'branch_id' => $this->branches[$branch], 'extra' => ['source' => 'suntech', 'as_of' => $this->asOf],
                'narration' => "Opening metal from Suntech as at {$this->asOf}", 'lines' => $lines]);
            $docs[] = "$branch {$v['voucher_no']} (".count($lines).' lines)';
        }
        if ($skipped) {
            $this->notes[] = 'Metal balances not loaded (negative, fixing positions or unknown codes): '.implode('; ', $skipped).'.';
        }
        if ($usedRates) {
            $this->notes[] = 'Loose metal valued per pure gram at '.implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($usedRates), $usedRates)).' - re-run with --metal-rate=GOLD=<rate> for the correct cost.';
        }

        return implode('; ', $docs) ?: 'no metal';
    }

    private function post(array $ctx, array $voucher): array
    {
        return Vouchers::save($ctx, $voucher + ['post' => true, 'confirm_negative' => true]);
    }

    private function currency($code): string
    {
        $code = strtoupper(trim((string) $code));

        return $code !== '' && Db::one('SELECT 1 FROM currencies WHERE code=?', [$code]) ? $code : 'AED';
    }
}
