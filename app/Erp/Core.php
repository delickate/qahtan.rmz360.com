<?php

namespace App\Erp;

/**
 * Shared helpers: permissions, settings, system accounts, FY lock, numbering, audit, rounding.
 * $ctx = ['user' => [... 'perms' => [], 'branches' => [], 'all_branches' => bool], 'branchId' => int, 'pcName' => string]
 */
class Core
{
    private static ?array $settings = null;
    private static ?array $accounts = null;

    public static function assert($cond, string $msg, string $code = 'APP_ERROR'): void
    {
        if (!$cond) throw new AppError($msg, $code);
    }

    public static function hasPerm(?array $ctx, string $perm): bool
    {
        return $ctx && isset($ctx['user']) && in_array($perm, $ctx['user']['perms'], true);
    }

    public static function requirePerm(?array $ctx, string $perm): void
    {
        if (!$ctx || !isset($ctx['user'])) throw new AppError('Not logged in', 'AUTH');
        if (!self::hasPerm($ctx, $perm)) throw new AppError("Permission denied: $perm", 'FORBIDDEN');
    }

    public static function requireBranch(array $ctx, $branchId): void
    {
        if (!$ctx['user']['all_branches'] && !in_array((int) $branchId, $ctx['user']['branches'], true)) throw new AppError('You do not have access to this branch', 'FORBIDDEN');
    }

    public static function settings(bool $fresh = false): array
    {
        if (self::$settings === null || $fresh) {
            $s = [];
            foreach (Db::query('SELECT k, v FROM settings') as $r) $s[$r['k']] = $r['v'];
            self::$settings = $s;
        }
        return self::$settings;
    }

    public static function setting(string $k, $def = null)
    {
        $s = self::settings();
        return array_key_exists($k, $s) ? $s[$k] : $def;
    }

    public static function clearCaches(): void
    {
        self::$settings = null;
        self::$accounts = null;
    }

    public static function acc(string $key): int
    {
        if (self::$accounts === null) {
            self::$accounts = [];
            foreach (Db::query('SELECT id, system_key FROM accounts WHERE system_key IS NOT NULL') as $r) self::$accounts[$r['system_key']] = $r['id'];
        }
        if (empty(self::$accounts[$key])) throw new AppError("System account '$key' is not configured", 'CONFIG');
        return self::$accounts[$key];
    }

    public static function fyForDate(string $date, bool $requireOpen = true): array
    {
        $fy = Db::one('SELECT * FROM financial_years WHERE ? BETWEEN start_date AND end_date ORDER BY id LIMIT 1', [$date]);
        if (!$fy) throw new AppError("No financial year defined for date $date", 'FY');
        if ($requireOpen && $fy['status'] !== 'open') throw new AppError("Financial year {$fy['name']} is closed. Transactions dated $date are not allowed.", 'FY_CLOSED');
        return $fy;
    }

    /** PREFIX-YY#### (e.g. GJV-260094) - per voucher type per financial year */
    public static function nextDocNo(string $type, string $prefix, array $fy): string
    {
        Db::exec('INSERT INTO doc_series (voucher_type, fy_id, last_no) VALUES (?,?,0) ON DUPLICATE KEY UPDATE last_no=last_no', [$type, $fy['id']]);
        $row = Db::one('SELECT last_no FROM doc_series WHERE voucher_type=? AND fy_id=? FOR UPDATE', [$type, $fy['id']]);
        $no = $row['last_no'] + 1;
        Db::exec('UPDATE doc_series SET last_no=? WHERE voucher_type=? AND fy_id=?', [$no, $type, $fy['id']]);
        return $prefix . '-' . substr((string) $fy['start_date'], 2, 2) . str_pad((string) $no, 4, '0', STR_PAD_LEFT);
    }

    public static function audit(?array $ctx, string $action, ?string $entity, $entityId, $details = null): void
    {
        try {
            Db::insert('audit_logs', [
                'user_id' => $ctx['user']['id'] ?? null, 'username' => $ctx['user']['username'] ?? null, 'branch_id' => $ctx['branchId'] ?? null,
                'action' => $action, 'entity' => $entity, 'entity_id' => $entityId !== null ? (string) $entityId : null,
                'details' => $details !== null ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, 'pc_name' => 'WEB ' . (request()?->ip() ?? ''),
            ]);
        } catch (\Throwable $e) {
            logger()->error('audit failed: ' . $e->getMessage());
        }
    }

    /** Half away from zero on the decimal value - identical to the desktop engine's rounding */
    public static function r2($n): float { return round((float) $n, 2); }
    public static function r3($n): float { return round((float) $n, 3); }
    public static function today(): string { return date('Y-m-d'); }
    public static function now(): string { return date('Y-m-d H:i:s'); }
    public static function num($v): float { return is_numeric($v) ? (float) $v : 0.0; }
}
