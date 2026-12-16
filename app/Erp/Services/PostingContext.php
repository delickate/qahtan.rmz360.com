<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Gl;
use App\Erp\StockWriter;

/** State shared by the posting rules for one voucher. */
class PostingContext
{
    public Gl $gl;

    public StockWriter $sw;

    public float $X;

    public int $partyAcc = 0;

    public array $po;

    public array $headerUpdate = [];

    public function __construct(public array $ctx, public array $v, public array $vt, public array $lines, public array $payments, public ?array $party, public array $opts)
    {
        $this->gl = new Gl($v);
        $this->sw = new StockWriter($ctx, $v);
        $this->X = (float) ($v['exchange_rate'] ?? 1) ?: 1;
        $this->po = ['party_id' => $v['party_id'] ?: null, 'fc' => true];
    }

    public function base($amt): float
    {
        return Core::r2((float) $amt * $this->X);
    }

    public function div(string $code): array
    {
        $d = Db::one('SELECT * FROM divisions WHERE code=?', [$code]);
        if (! $d) {
            throw new AppError('Division not configured: '.$code);
        }

        return $d;
    }

    public function metal($id): array
    {
        $m = Db::one('SELECT * FROM metal_types WHERE id=?', [$id]);
        if (! $m) {
            throw new AppError('Metal type not found');
        }

        return $m;
    }

    public function paymentAccount(array $p): int
    {
        if (! empty($p['account_id'])) {
            return (int) $p['account_id'];
        }
        if ($p['kind'] === 'cash') {
            $c = Db::val('SELECT cash_account_id FROM branches WHERE id=?', [$this->v['branch_id']]);

            return $c ? (int) $c : Core::acc('CASH_HO');
        }
        if ($p['kind'] === 'pdc') {
            return Core::acc($this->vt['category'] === 'payment' || str_starts_with($this->vt['category'], 'purchase') ? 'PDC_PAYABLE' : 'PDC_RECEIVABLE');
        }
        if (! empty($p['pm_account'])) {
            return (int) $p['pm_account'];
        }
        if ($p['kind'] === 'card') {
            return Core::acc('CARD_CLEARING');
        }

        return Core::acc('BANK_DEFAULT');
    }

    /**
     * Money received into a bank / card / cash account. For card settlements the bank pays the amount less its
     * commission (questionnaire Q70): the bank is debited with the net amount and the commission is expensed.
     */
    public function debitReceived(int $account, array $p, ?string $narration): void
    {
        $amt = Core::r2($p['base_amount']);
        $commission = $p['kind'] === 'card' ? min($amt, Core::r2($p['commission'] ?? 0)) : 0.0;
        $this->gl->dr($account, Core::r2($amt - $commission), ['narration' => $narration]);
        if ($commission > 0) {
            $this->gl->dr(Core::acc('CARD_COMMISSION'), $commission, ['narration' => 'Card commission - '.$this->v['voucher_no']]);
        }
    }

    /** Splits a metal line's taxable value into metal and making charges (discounts reduce making only when Q37 applies). */
    public static function metalSplit(array $l): array
    {
        $discount = Core::r2((float) $l['amount'] - (float) $l['taxable']);
        if (Core::setting('discount_on_making_only', '0') === '1' && (float) $l['making_amount'] > 0) {
            $making = Core::r2(max(0, (float) $l['making_amount'] - $discount));
        } else {
            $making = $l['amount'] ? Core::r2($l['making_amount'] * ($l['taxable'] / $l['amount'])) : 0.0;
        }

        return ['making' => $making, 'metal' => Core::r2($l['taxable'] - $making)];
    }

    /** Money received (dir=+1) or paid (dir=-1) against the party on sales / purchase documents */
    public function settlePayments(int $dir): float
    {
        $total = 0;
        foreach ($this->payments as $p) {
            $a = $this->paymentAccount($p);
            $amt = Core::r2($p['base_amount']);
            $total += $amt;
            $pn = ($dir > 0 ? 'Received' : 'Paid').' by '.strtoupper($p['kind']).($p['cheque_no'] ? ' #'.$p['cheque_no'] : '').($p['cheque_date'] && $p['kind'] === 'pdc' ? ' dated '.substr($p['cheque_date'], 0, 10) : '').' - '.$this->v['voucher_no'];
            if ($dir > 0) {
                $this->debitReceived($a, $p, $pn);
                $this->gl->cr($this->partyAcc, $amt, $this->po + ['narration' => $pn]);
            } else {
                $this->gl->cr($a, $amt, ['narration' => $pn]);
                $this->gl->dr($this->partyAcc, $amt, $this->po + ['narration' => $pn]);
            }
            if ($p['kind'] === 'pdc') {
                $pdcId = Db::insert('pdcs', ['voucher_id' => $this->v['id'], 'direction' => $dir > 0 ? 'receipt' : 'issue', 'party_id' => $this->v['party_id'], 'branch_id' => $this->v['branch_id'],
                    'cheque_no' => $p['cheque_no'], 'cheque_date' => $p['cheque_date'] ?: $this->v['voucher_date'], 'bank_name' => $p['bank_name'], 'amount' => $amt]);
                Db::update('voucher_payments', ['pdc_id' => $pdcId], 'id=?', [$p['id']]);
            }
        }

        return Core::r2($total);
    }

    public static function partyOfAccount($accountId): ?int
    {
        $id = Db::val('SELECT id FROM parties WHERE account_id=?', [$accountId]);

        return $id ? (int) $id : null;
    }
}
