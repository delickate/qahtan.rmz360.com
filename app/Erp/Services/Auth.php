<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;

/**
 * Authentication against the shared `users` table (bcrypt hashes are compatible with the desktop app).
 * The logged-in user id and branch are kept in the Laravel session; the context is rebuilt per request
 * so permission or branch changes take effect immediately.
 */
class Auth
{
    public static function loadUserCtx(int $userId, $branchId = null): array
    {
        $u = Db::one('SELECT u.*, r.name role_name, r.approval_limit FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$userId]);
        if (! $u || ! $u['is_active']) {
            throw new AppError('Your session has ended. Please log in again.', 'AUTH');
        }
        $perms = array_column(Db::query('SELECT perm FROM role_permissions WHERE role_id=?', [$u['role_id']]), 'perm');
        $branches = $u['all_branches'] ? array_map('intval', array_column(Db::query('SELECT id FROM branches WHERE is_active=1'), 'id'))
            : array_map('intval', array_column(Db::query('SELECT branch_id FROM user_branches WHERE user_id=?', [$u['id']]), 'branch_id'));
        if (! $u['all_branches'] && $u['default_branch_id'] && ! in_array((int) $u['default_branch_id'], $branches, true)) {
            $branches[] = (int) $u['default_branch_id'];
        }
        $bid = (int) ($branchId ?: $u['default_branch_id'] ?: ($branches[0] ?? 0));
        if (! in_array($bid, $branches, true)) {
            throw new AppError('You are not permitted to log in to this branch', 'FORBIDDEN');
        }

        return [
            'user' => ['id' => $u['id'], 'username' => $u['username'], 'full_name' => $u['full_name'], 'role_id' => $u['role_id'], 'role_name' => $u['role_name'],
                'approval_limit' => $u['approval_limit'], 'all_branches' => (bool) $u['all_branches'], 'branches' => $branches, 'perms' => $perms, 'must_change_password' => (bool) $u['must_change_password']],
            'branchId' => $bid, 'pcName' => 'WEB '.(request()?->ip() ?? ''),
        ];
    }

    public static function current(): ?array
    {
        $uid = session('qj_uid');
        if (! $uid) {
            return null;
        }

        return self::loadUserCtx((int) $uid, session('qj_branch'));
    }

    public static function login(array $a): array
    {
        $username = trim((string) ($a['username'] ?? ''));
        $password = (string) ($a['password'] ?? '');
        Core::assert($username !== '' && $password !== '', 'Enter username and password');
        $u = Db::one('SELECT * FROM users WHERE username=?', [$username]);
        if (! $u || ! $u['is_active']) {
            Core::audit(null, 'login_failed', 'user', $username);
            throw new AppError('Invalid username or password', 'AUTH');
        }
        if ($u['locked_until'] && strtotime($u['locked_until']) > time()) {
            throw new AppError('Account locked after repeated failed attempts. Try again later or ask the administrator.', 'AUTH');
        }
        if (! password_verify($password, $u['password_hash'])) {
            $fails = (int) $u['failed_attempts'] + 1;
            Db::update('users', ['failed_attempts' => $fails, 'locked_until' => $fails >= 5 ? date('Y-m-d H:i:s', time() + 900) : null], 'id=?', [$u['id']]);
            Core::audit(['user' => ['id' => $u['id'], 'username' => $u['username']]], 'login_failed', 'user', $u['id'], ['attempts' => $fails]);
            throw new AppError('Invalid username or password', 'AUTH');
        }
        $ctx = self::loadUserCtx($u['id'], $a['branch_id'] ?? null);
        Db::update('users', ['failed_attempts' => 0, 'locked_until' => null, 'last_login' => Core::now()], 'id=?', [$u['id']]);
        session()->regenerate();
        $fyId = isset($a['fy_id']) && $a['fy_id'] !== '' ? (int) $a['fy_id'] : null;
        if ($fyId !== null) {
            Core::assert((bool) Db::one('SELECT id FROM financial_years WHERE id=?', [$fyId]), 'Select a valid financial year');
        }
        session(['qj_uid' => $u['id'], 'qj_branch' => $ctx['branchId'], 'qj_login_at' => date('c'), 'qj_fy' => $fyId]);
        $sid = Db::insert('user_sessions', ['user_id' => $u['id'], 'pc_name' => $ctx['pcName'], 'login_at' => Core::now(), 'last_seen' => Core::now()]);
        session(['qj_session_id' => $sid]);
        Core::audit($ctx, 'login', 'user', $u['id'], ['branch' => $ctx['branchId'], 'channel' => 'web']);

        return self::publicSession($ctx);
    }

    public static function publicSession(?array $ctx = null): ?array
    {
        $ctx = $ctx ?: self::current();
        if (! $ctx) {
            return null;
        }
        $fy = (session('qj_fy') ? Db::one('SELECT * FROM financial_years WHERE id=?', [session('qj_fy')]) : null)
            ?: Db::one('SELECT * FROM financial_years WHERE CURDATE() BETWEEN start_date AND end_date LIMIT 1') ?: Db::one('SELECT * FROM financial_years ORDER BY end_date DESC LIMIT 1');
        $branches = $ctx['user']['branches'] ? Db::query('SELECT id, code, name FROM branches WHERE id IN ('.Db::in($ctx['user']['branches']).') ORDER BY id', $ctx['user']['branches']) : [];

        return ['user' => $ctx['user'], 'branch' => Db::one('SELECT id, code, name FROM branches WHERE id=?', [$ctx['branchId']]), 'branches' => $branches,
            'company' => Db::one('SELECT * FROM companies ORDER BY id LIMIT 1'), 'fy' => $fy, 'pcName' => $ctx['pcName'], 'loginAt' => session('qj_login_at')];
    }

    public static function logout(): bool
    {
        $ctx = null;
        try {
            $ctx = self::current();
        } catch (\Throwable $e) {
        }
        if ($ctx) {
            Core::audit($ctx, 'logout', 'user', $ctx['user']['id']);
            if (session('qj_session_id')) {
                Db::update('user_sessions', ['logout_at' => Core::now()], 'id=?', [session('qj_session_id')]);
            }
        }
        session()->invalidate();
        session()->regenerateToken();

        return true;
    }

    public static function switchBranch($branchId): array
    {
        $ctx = self::current();
        Core::assert($ctx, 'Not logged in');
        $ctx = self::loadUserCtx($ctx['user']['id'], $branchId);
        session(['qj_branch' => $ctx['branchId']]);
        Core::audit($ctx, 'switch_branch', 'branch', $branchId);

        return self::publicSession($ctx);
    }

    public static function validatePassword($p): void
    {
        if (! $p || strlen($p) < 8 || ! preg_match('/[A-Za-z]/', $p) || ! preg_match('/\d/', $p)) {
            throw new AppError('Password must be at least 8 characters and contain letters and numbers');
        }
    }

    public static function hash(string $p): string
    {
        return password_hash($p, PASSWORD_BCRYPT, ['cost' => 10]);
    }

    public static function changePassword(array $ctx, array $a): bool
    {
        $u = Db::one('SELECT * FROM users WHERE id=?', [$ctx['user']['id']]);
        if (! password_verify((string) ($a['old_password'] ?? ''), $u['password_hash'])) {
            throw new AppError('Current password is incorrect');
        }
        self::validatePassword($a['new_password'] ?? '');
        $upd = ['password_hash' => self::hash($a['new_password']), 'must_change_password' => 0];
        if (! empty($a['security_question']) && ! empty($a['security_answer'])) {
            $upd['security_question'] = $a['security_question'];
            $upd['security_answer_hash'] = self::hash(strtolower(trim($a['security_answer'])));
        }
        Db::update('users', $upd, 'id=?', [$u['id']]);
        Core::audit($ctx, 'change_password', 'user', $u['id']);

        return true;
    }

    public static function recoveryQuestion($username): string
    {
        $u = Db::one('SELECT security_question FROM users WHERE username=? AND is_active=1', [$username]);
        if (! $u || ! $u['security_question']) {
            throw new AppError('No security question configured for this user. Ask the administrator to reset your password.');
        }

        return $u['security_question'];
    }

    public static function recoverPassword(array $a): bool
    {
        $u = Db::one('SELECT * FROM users WHERE username=? AND is_active=1', [$a['username'] ?? '']);
        if (! $u || ! $u['security_answer_hash'] || ! password_verify(strtolower(trim((string) ($a['answer'] ?? ''))), $u['security_answer_hash'])) {
            throw new AppError('Answer is incorrect');
        }
        self::validatePassword($a['new_password'] ?? '');
        Db::update('users', ['password_hash' => self::hash($a['new_password']), 'failed_attempts' => 0, 'locked_until' => null], 'id=?', [$u['id']]);
        Core::audit(['user' => ['id' => $u['id'], 'username' => $u['username']]], 'recover_password', 'user', $u['id']);

        return true;
    }
}
