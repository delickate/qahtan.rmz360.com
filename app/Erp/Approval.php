<?php

namespace App\Erp;

/**
 * On-the-spot approval at the counter (questionnaire Q116 / Q119): when the user lacks a permission,
 * a manager who has it types their username and approval PIN (or password when no PIN is set),
 * and the action goes ahead under the manager's authority. Every approval is written to the audit trail.
 *
 * The PIN is checked by authenticate() before the business transaction starts, so wrong attempts are
 * counted (and lock the approver out after 5) even when the document itself is rolled back.
 */
class Approval
{
    /** @var array{id: int, username: string, role_id: int}|null */
    private static ?array $approver = null;

    /** @param  array{username?: string, pin?: string}  $authorizer */
    public static function authenticate(array $authorizer): void
    {
        self::$approver = null;
        $username = trim((string) ($authorizer['username'] ?? ''));
        $pin = (string) ($authorizer['pin'] ?? '');
        $user = Db::one('SELECT * FROM users WHERE username=? AND is_active=1', [$username]);
        if ($user && $user['locked_until'] && strtotime($user['locked_until']) > time()) {
            throw new AppError('The approver account is locked after repeated wrong PINs. Try again later.', 'APPROVAL_REQUIRED', ['message' => 'Approver account locked']);
        }
        $hash = $user ? ($user['approval_pin_hash'] ?: $user['password_hash']) : null;
        if (! $user || $pin === '' || ! password_verify($pin, (string) $hash)) {
            if ($user) {
                $fails = (int) $user['failed_attempts'] + 1;
                Db::update('users', ['failed_attempts' => $fails, 'locked_until' => $fails >= 5 ? date('Y-m-d H:i:s', time() + 900) : null], 'id=?', [$user['id']]);
            }
            Core::audit(null, 'manager_approval_failed', 'user', $username);
            throw new AppError('Wrong approver username or PIN.', 'APPROVAL_REQUIRED', ['message' => 'Wrong approver username or PIN']);
        }
        Db::update('users', ['failed_attempts' => 0, 'locked_until' => null], 'id=?', [$user['id']]);
        self::$approver = ['id' => (int) $user['id'], 'username' => $user['username'], 'role_id' => (int) $user['role_id']];
    }

    /**
     * Returns null when the current user holds the permission, or the approving manager's username.
     * Otherwise throws APPROVAL_REQUIRED so the UI can ask a manager to approve.
     *
     * @param  list<string>  $details
     */
    public static function require(array $ctx, string $perm, string $message, array $details = []): ?string
    {
        if (Core::hasPerm($ctx, $perm)) {
            return null;
        }
        $approver = self::$approver;
        if ($approver && Db::one('SELECT 1 FROM role_permissions WHERE role_id=? AND perm=?', [$approver['role_id'], $perm])) {
            Core::audit($ctx, 'manager_approval', 'permission', $perm, ['approved_by' => $approver['username'], 'reason' => $message, 'details' => $details]);

            return $approver['username'];
        }
        $message = $approver ? "{$approver['username']} is not allowed to approve this. $message" : $message;
        throw new AppError($message, 'APPROVAL_REQUIRED', ['perm' => $perm, 'message' => $message, 'details' => $details]);
    }

    /** Forget the approver (each request authenticates again). */
    public static function reset(): void
    {
        self::$approver = null;
    }
}
