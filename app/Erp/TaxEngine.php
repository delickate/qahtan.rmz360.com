<?php

namespace App\Erp;

/** PHP port of shared/tax-engine.js - VAT rules are data, matched by priority and effective date. */
class TaxEngine
{
    private static function inList($list, $value): bool
    {
        if (! $list || $list === 'any') {
            return true;
        }
        $items = array_filter(array_map('trim', explode(',', (string) $list)), fn ($x) => $x !== '');

        return in_array((string) $value, $items, true);
    }

    private static function inDate(array $r, string $date): bool
    {
        if (! empty($r['effective_from']) && $date < substr((string) $r['effective_from'], 0, 10)) {
            return false;
        }
        if (! empty($r['effective_to']) && $date > substr((string) $r['effective_to'], 0, 10)) {
            return false;
        }

        return true;
    }

    public static function findCategory(array $cats, ?string $code, ?string $date = null): ?array
    {
        foreach ($cats as $c) {
            if ($c['code'] === $code && ($c['is_active'] ?? 1) != 0 && self::inDate($c, $date ?: '9999-12-31')) {
                return $c;
            }
        }
        foreach ($cats as $c) {
            if ($c['code'] === $code) {
                return $c;
            }
        }

        return null;
    }

    /** ctx: scope, date, line_kind, division, metal_form, purity, party_registered, party_foreign */
    public static function resolve(array $rules, array $cats, array $ctx): array
    {
        usort($rules, fn ($a, $b) => $a['priority'] <=> $b['priority']);
        foreach ($rules as $r) {
            if (($r['is_active'] ?? 1) == 0) {
                continue;
            }
            if (! self::inDate($r, $ctx['date'])) {
                continue;
            }
            if (! self::inList($r['txn_scope'], $ctx['scope'])) {
                continue;
            }
            if (! self::inList($r['line_kind'], $ctx['line_kind'])) {
                continue;
            }
            if ($r['divisions'] && $r['divisions'] !== 'any' && ! self::inList($r['divisions'], $ctx['division'])) {
                continue;
            }
            if ($r['metal_forms'] && $r['metal_forms'] !== 'any' && ! self::inList($r['metal_forms'], $ctx['metal_form'])) {
                continue;
            }
            if ($r['purity_min'] !== null && $r['purity_min'] !== '' && ! ((float) $ctx['purity'] >= (float) $r['purity_min'])) {
                continue;
            }
            if ($r['purity_max'] !== null && $r['purity_max'] !== '' && ! ((float) $ctx['purity'] <= (float) $r['purity_max'])) {
                continue;
            }
            if ($r['party_registered'] === 'yes' && ! $ctx['party_registered']) {
                continue;
            }
            if ($r['party_registered'] === 'no' && $ctx['party_registered']) {
                continue;
            }
            if (($r['party_foreign'] ?? 'any') === 'yes' && ! $ctx['party_foreign']) {
                continue;
            }
            if (($r['party_foreign'] ?? 'any') === 'no' && $ctx['party_foreign']) {
                continue;
            }
            $cat = self::findCategory($cats, $r['tax_code'], $ctx['date']);
            if ($cat) {
                return ['category' => $cat, 'rule' => $r];
            }
        }
        $std = self::findCategory($cats, 'STD', $ctx['date']);

        return ['category' => $std ?: ['code' => 'STD', 'kind' => 'standard', 'rate' => 5, 'name' => 'Standard'], 'rule' => null];
    }

    /** 916 / 9160 / 999.9 / 9999 -> per-mille with 1 decimal */
    public static function normPurity($p): float
    {
        $v = (float) $p;
        if ($v > 1000) {
            $v = $v / 10;
        }

        return round($v * 10) / 10;
    }

    private static function r2($n)
    {
        return Core::r2($n);
    }

    private static function r3($n)
    {
        return Core::r3($n);
    }

    public static function computeLine(array $line, ?array $cat, array $opts = []): array
    {
        $l = $line;
        // by-reference closure: must see values computed below (e.g. pure_wt) - an arrow fn would capture a stale copy
        $num = function ($k) use (&$l) {
            return isset($l[$k]) && is_numeric($l[$k]) ? (float) $l[$k] : 0.0;
        };
        if (! empty($l['purity'])) {
            $l['purity'] = self::normPurity($l['purity']);
        }
        $wtBase = $num('net_wt') ?: $num('gross_wt');
        if (($l['line_kind'] ?? '') === 'metal') {
            $l['pure_wt'] = self::r3($wtBase * $num('purity') / 1000);
        }
        $rate = $num('rate');
        $base = null;
        switch ($l['rate_basis'] ?? 'lump') {
            case 'pcs': $base = $num('pcs') * $rate;
                break;
            case 'gram': $base = $wtBase * $rate;
                break;
            case 'pure': $base = $num('pure_wt') * $rate;
                break;
            case 'carat': $base = $num('carat') * $rate;
                break;
        }
        if ($base !== null) {
            $l['metal_amount'] = self::r2($base);
        } else {
            $l['metal_amount'] = self::r2(isset($l['metal_amount']) && $l['metal_amount'] !== null && $l['metal_amount'] !== '' ? (float) $l['metal_amount'] : $num('amount'));
        }
        $l['making_amount'] = $num('making_rate') ? self::r2($num('making_rate') * $wtBase) : self::r2($num('making_amount'));
        $l['amount'] = self::r2($l['metal_amount'] + $l['making_amount']);
        $l['discount'] = self::r2($num('discount'));
        $makingOnly = ! empty($opts['discountOnMakingOnly']) && $l['making_amount'] > 0;
        if ($makingOnly && $l['discount'] > $l['making_amount'] + 0.005) {
            throw new AppError(sprintf('Discount %.2f is more than the making charges %.2f%s. Discounts apply to making charges only, not to the gold rate.',
                $l['discount'], $l['making_amount'], ! empty($l['line_no']) ? ' on line '.$l['line_no'] : ''));
        }
        $l['taxable'] = self::r2($l['amount'] - $l['discount']);
        $l['vat_amount'] = 0.0;
        $l['rcm_amount'] = 0.0;
        if ($cat) {
            $l['tax_code'] = $cat['code'];
            $l['tax_kind'] = $cat['kind'];
            $l['vat_rate'] = (float) $cat['rate'];
            $std = (float) ($opts['stdRate'] ?? 5);
            if ($cat['kind'] === 'standard') {
                $l['vat_amount'] = self::r2($l['taxable'] * $l['vat_rate'] / 100);
            } elseif ($cat['kind'] === 'rcm' || $cat['kind'] === 'import_rcm') {
                if (! empty($opts['rcmMakingStandard']) && $l['making_amount'] > 0 && $cat['kind'] === 'rcm') {
                    $makingTaxable = $makingOnly ? self::r2(max(0, $l['making_amount'] - $l['discount'])) : self::r2($l['making_amount'] * ($l['amount'] ? $l['taxable'] / $l['amount'] : 1));
                    $l['vat_amount'] = self::r2($makingTaxable * $std / 100);
                    $l['rcm_amount'] = self::r2(($l['taxable'] - $makingTaxable) * ($l['vat_rate'] ?: $std) / 100);
                } else {
                    $l['rcm_amount'] = self::r2($l['taxable'] * ($l['vat_rate'] ?: $std) / 100);
                }
            }
        }
        $l['total'] = self::r2($l['taxable'] + $l['vat_amount']);

        return $l;
    }
}
