<?php

namespace App\Erp;

/** Balanced GL builder - port of main/services/ledger.js GL class */
class Gl
{
    public array $entries = [];

    public function __construct(public array $v) {}

    public function add($accountId, $debit, $credit, array $o = []): void
    {
        if (!$accountId) throw new AppError('Posting account missing (check master configuration)', 'CONFIG');
        $d = Core::r2($debit); $c = Core::r2($credit);
        if ($d < 0) { $c = Core::r2($c - $d); $d = 0.0; }
        if ($c < 0) { $d = Core::r2($d - $c); $c = 0.0; }
        $md = Core::r3($o['metal_debit'] ?? 0); $mc = Core::r3($o['metal_credit'] ?? 0);
        if ($md < 0) { $mc = Core::r3($mc - $md); $md = 0.0; }
        if ($mc < 0) { $md = Core::r3($md - $mc); $mc = 0.0; }
        if (!$d && !$c && !$md && !$mc) return;
        $this->entries[] = ['account_id' => (int) $accountId, 'debit' => $d, 'credit' => $c, 'metal_type_id' => ($md || $mc) ? ($o['metal_type_id'] ?? null) : null,
            'metal_debit' => $md, 'metal_credit' => $mc, 'party_id' => $o['party_id'] ?? null, 'narration' => $o['narration'] ?? null,
            'branch_id' => $o['branch_id'] ?? $this->v['branch_id'], 'cost_centre_id' => $o['cost_centre_id'] ?? ($this->v['cost_centre_id'] ?? null), 'fc' => $o['fc'] ?? false];
    }

    public function dr($a, $amt, array $o = []): void { $this->add($a, $amt, 0, $o); }
    public function cr($a, $amt, array $o = []): void { $this->add($a, 0, $amt, $o); }

    public function flush(array $opts = []): int
    {
        $v = $this->v;
        $dr = 0; $cr = 0;
        foreach ($this->entries as $e) { $dr += $e['debit']; $cr += $e['credit']; }
        $diff = Core::r2($dr - $cr);
        if (abs($diff) >= 0.005) {
            if (abs($diff) <= 1) {
                $ro = Core::acc('ROUND_OFF');
                if ($diff > 0) $this->cr($ro, $diff, ['narration' => 'Rounding']); else $this->dr($ro, -$diff, ['narration' => 'Rounding']);
            } else {
                throw new AppError(sprintf('Accounting entries do not balance (Dr %.2f / Cr %.2f)', $dr, $cr), 'UNBALANCED');
            }
        }
        foreach ($this->entries as $e) {
            $rate = (float) ($v['exchange_rate'] ?? 1) ?: 1;
            $isFc = $e['fc'] && !empty($v['currency']) && $v['currency'] !== 'AED';
            Db::insert('gl_entries', [
                'voucher_id' => $v['id'], 'voucher_type' => $v['voucher_type'], 'voucher_no' => $v['voucher_no'], 'entry_date' => $opts['date'] ?? $v['voucher_date'],
                'fy_id' => $opts['fy_id'] ?? $v['fy_id'], 'branch_id' => $e['branch_id'], 'account_id' => $e['account_id'], 'debit' => $e['debit'], 'credit' => $e['credit'],
                'currency' => $isFc ? $v['currency'] : 'AED', 'fc_debit' => $isFc ? Core::r2($e['debit'] / $rate) : $e['debit'], 'fc_credit' => $isFc ? Core::r2($e['credit'] / $rate) : $e['credit'],
                'metal_type_id' => $e['metal_type_id'], 'metal_debit' => $e['metal_debit'], 'metal_credit' => $e['metal_credit'], 'cost_centre_id' => $e['cost_centre_id'],
                'party_id' => $e['party_id'], 'narration' => mb_substr((string) ($e['narration'] ?: ($v['narration'] ?? '')), 0, 500),
                'is_opening' => !empty($opts['is_opening']) ? 1 : 0, 'is_closing' => !empty($opts['is_closing']) ? 1 : 0,
            ]);
        }
        return count($this->entries);
    }
}
