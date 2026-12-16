<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Permissions;

/** Metadata-driven master data (entity definitions shared with the desktop: resources/erp/entities.json). */
class Masters
{
    private static ?array $entities = null;

    /** Supplier bank details: a change needs a second person's approval (questionnaire Q53). */
    public const BANK_FIELDS = ['bank_name', 'bank_account_no', 'bank_iban', 'bank_swift'];

    public static function entities(): array
    {
        if (self::$entities === null) {
            self::$entities = json_decode(file_get_contents(resource_path('erp/entities.json')), true);
        }

        return self::$entities;
    }

    private static function entity(string $name): array
    {
        $e = self::entities()[$name] ?? null;
        if (! $e) {
            throw new AppError('Unknown entity '.$name);
        }

        return $e;
    }

    public static function meta(array $ctx, string $name): array
    {
        $e = self::entity($name);
        Core::requirePerm($ctx, $e['view']);

        return ['name' => $name, 'title' => $e['title'], 'pk' => $e['pk'] ?? 'id', 'fields' => $e['fields'], 'canEdit' => Core::hasPerm($ctx, $e['edit']), 'noCreate' => ! empty($e['noCreate']), 'noDelete' => ! empty($e['noDelete'])];
    }

    public static function list(array $ctx, string $name, array $f = []): array
    {
        $e = self::entity($name);
        Core::requirePerm($ctx, $e['view']);
        $w = [];
        $p = [];
        if (! empty($e['where'])) {
            $w[] = preg_replace('/\bparty_type\b/', 'x.party_type', $e['where']);
        }
        if (! empty($f['search'])) {
            $w[] = '('.implode(' OR ', array_map(fn ($s) => "x.`$s` LIKE ?", $e['search'])).')';
            foreach ($e['search'] as $s) {
                $p[] = '%'.$f['search'].'%';
            }
        }
        $from = ! empty($e['listSql']) ? '('.$e['listSql'].') x' : '`'.$e['table'].'` x';
        $order = ! empty($e['order']) ? implode(',', array_map(fn ($o) => 'x.'.trim($o), explode(',', $e['order']))) : 'x.`'.($e['pk'] ?? 'id').'`';
        $limit = (int) ($f['limit'] ?? 20000) ?: 20000;
        $rows = Db::query("SELECT x.* FROM $from ".($w ? 'WHERE '.implode(' AND ', $w) : '')." ORDER BY $order LIMIT $limit", $p);
        foreach ($rows as &$r) {
            unset($r['password_hash'], $r['security_answer_hash'], $r['approval_pin_hash']);
        }

        return $rows;
    }

    public static function get(array $ctx, string $name, $id): array
    {
        $e = self::entity($name);
        Core::requirePerm($ctx, $e['view']);
        $row = Db::one('SELECT * FROM `'.$e['table'].'` WHERE `'.($e['pk'] ?? 'id').'`=?', [$id]);
        if (! $row) {
            throw new AppError('Record not found');
        }
        unset($row['password_hash'], $row['security_answer_hash'], $row['approval_pin_hash']);
        if (array_key_exists('bank_pending', $row)) {
            $row['bank_pending'] = Db::json($row['bank_pending']);
        }
        if ($name === 'users') {
            $row['branch_ids'] = array_map('intval', array_column(Db::query('SELECT branch_id FROM user_branches WHERE user_id=?', [$id]), 'branch_id'));
        }

        return $row;
    }

    public static function save(array $ctx, string $name, array $data): array
    {
        $e = self::entity($name);
        Core::requirePerm($ctx, $e['edit']);
        $pk = $e['pk'] ?? 'id';
        $isNew = empty($data['__existing']) && ($pk === 'id' ? empty($data['id']) : ! Db::one('SELECT 1 FROM `'.$e['table']."` WHERE `$pk`=?", [$data[$pk] ?? null]));
        if ($isNew && ! empty($e['noCreate'])) {
            throw new AppError('New records cannot be created here');
        }
        $row = $isNew ? ($e['defaults'] ?? []) : [];
        foreach ($e['fields'] as $f) {
            if (! empty($f['virtual']) || (! empty($f['readonly']) && ! ($isNew && $pk === $f['name']))) {
                continue;
            }
            if (! array_key_exists($f['name'], $data)) {
                continue;
            }
            $v = $data[$f['name']];
            $type = $f['type'] ?? 'text';
            if ($type === 'checkbox') {
                $v = $v ? 1 : 0;
            } elseif ($type === 'number') {
                $v = ($v === '' || $v === null) ? null : (float) $v;
            } elseif ($v === '') {
                $v = null;
            }
            $row[$f['name']] = $v;
            if (! empty($f['required']) && ($v === null || $v === '')) {
                throw new AppError($f['label'].' is required');
            }
        }
        if ($isNew) {
            foreach ($e['fields'] as $f) {
                if (! empty($f['required']) && empty($f['virtual']) && (! isset($row[$f['name']]) || $row[$f['name']] === '')) {
                    throw new AppError($f['label'].' is required');
                }
            }
        }
        if ($name === 'metal_purities' && (float) $row['min_purity'] > (float) $row['max_purity']) {
            throw new AppError('Purity range is invalid');
        }
        if ($name === 'custom_fields' && ! empty($row['field_key']) && ! preg_match('/^[a-z][a-z0-9_]*$/', $row['field_key'])) {
            throw new AppError('Field key must be lowercase letters, digits and underscores');
        }

        return Db::tx(function () use ($ctx, $name, $e, $pk, $isNew, $row, $data) {
            $id = $data[$pk] ?? null;
            if (! empty($e['party'])) {
                if ($isNew) {
                    if (Db::one('SELECT id FROM accounts WHERE code=?', [$row['code']])) {
                        throw new AppError("Code {$row['code']} is already used in the chart of accounts");
                    }
                    $group = $e['party'] === 'worker' ? 'WORKERS' : ($e['party'] === 'supplier' ? 'CREDITORS' : 'DEBTORS');
                    $row['account_id'] = Db::insert('accounts', ['code' => $row['code'], 'name' => $row['name'], 'type' => $group === 'DEBTORS' ? 'asset' : 'liability', 'parent_id' => Core::acc($group), 'sub_type' => 'party', 'currency' => $row['currency'] ?? 'AED']);
                } else {
                    $old = Db::one('SELECT account_id FROM parties WHERE id=?', [$id]);
                    $u = ['is_active' => ($row['is_active'] ?? 1) === 0 ? 0 : 1];
                    if (! empty($row['code'])) {
                        $u['code'] = $row['code'];
                    }
                    if (! empty($row['name'])) {
                        $u['name'] = $row['name'];
                    }
                    Db::update('accounts', $u, 'id=?', [$old['account_id']]);
                }
            }
            if ($name === 'users') {
                if (! empty($data['new_password'])) {
                    Auth::validatePassword($data['new_password']);
                    $row['password_hash'] = Auth::hash($data['new_password']);
                } elseif ($isNew) {
                    throw new AppError('Password is required for a new user');
                }
                if (! empty($data['new_pin'])) {
                    if (! preg_match('/^\d{4,8}$/', (string) $data['new_pin'])) {
                        throw new AppError('Approval PIN must be 4 to 8 digits');
                    }
                    $row['approval_pin_hash'] = Auth::hash((string) $data['new_pin']);
                }
                if (! $isNew && (int) $id === (int) $ctx['user']['id'] && ($row['is_active'] ?? 1) === 0) {
                    throw new AppError('You cannot deactivate yourself');
                }
            }
            $message = null;
            if (! empty($e['party']) && ! $isNew && Core::setting('bank_change_approval', '0') === '1') {
                $old = Db::one('SELECT * FROM parties WHERE id=?', [$id]);
                $changes = [];
                foreach (self::BANK_FIELDS as $k) {
                    if (array_key_exists($k, $row) && (string) ($row[$k] ?? '') !== (string) ($old[$k] ?? '')) {
                        $changes[$k] = $row[$k];
                    }
                    unset($row[$k]);
                }
                if ($changes) {
                    $row['bank_pending'] = json_encode(['changes' => $changes, 'requested_by' => $ctx['user']['id'], 'requested_by_name' => $ctx['user']['username'], 'requested_at' => Core::now()]);
                    Core::audit($ctx, 'bank_change_requested', $name, $id, $changes);
                    $message = 'Saved. The bank details change is waiting for approval by a second person.';
                }
            }
            try {
                if ($isNew) {
                    $nid = Db::insert($e['table'], $row);
                    $id = $pk === 'id' ? $nid : $row[$pk];
                } else {
                    Db::update($e['table'], $row, "`$pk`=?", [$id]);
                }
            } catch (\PDOException $ex) {
                if (($ex->errorInfo[1] ?? 0) == 1062) {
                    throw new AppError('Duplicate code / value - this record already exists');
                }
                throw $ex;
            }
            if ($name === 'users' && isset($data['branch_ids']) && is_array($data['branch_ids'])) {
                Db::exec('DELETE FROM user_branches WHERE user_id=?', [$id]);
                foreach ($data['branch_ids'] as $b) {
                    Db::insert('user_branches', ['user_id' => $id, 'branch_id' => $b]);
                }
            }
            if ($name === 'currencies' && ! empty($row['is_base'])) {
                Db::exec('UPDATE currencies SET is_base=0 WHERE code<>?', [$id]);
            }
            $log = $row;
            unset($log['password_hash'], $log['approval_pin_hash']);
            Core::audit($ctx, $isNew ? 'create' : 'update', $name, $id, $log);
            Core::clearCaches();

            return ['id' => $id, 'message' => $message];
        });
    }

    public static function remove(array $ctx, string $name, $id): bool
    {
        $e = self::entity($name);
        Core::requirePerm($ctx, $e['edit']);
        if (! empty($e['noDelete'])) {
            throw new AppError('Records of this type cannot be deleted. Mark inactive instead.');
        }
        $party = ['SELECT 1 FROM vouchers WHERE party_id=? LIMIT 1', 'SELECT 1 FROM gl_entries WHERE party_id=? LIMIT 1'];
        $checks = ['accounts' => ['SELECT 1 FROM gl_entries WHERE account_id=? LIMIT 1', 'SELECT 1 FROM accounts WHERE id=? AND system_key IS NOT NULL', 'SELECT 1 FROM accounts WHERE parent_id=? LIMIT 1', 'SELECT 1 FROM parties WHERE account_id=?'],
            'customers' => $party, 'suppliers' => $party, 'workers' => array_merge($party, ['SELECT 1 FROM job_cards WHERE goldsmith_id=? OR setter_id=? LIMIT 1']),
            'branches' => ['SELECT 1 FROM vouchers WHERE branch_id=? LIMIT 1'], 'users' => ['SELECT 1 FROM vouchers WHERE created_by=? LIMIT 1']];
        foreach ($checks[$name] ?? [] as $sql) {
            if (Db::one($sql, array_fill(0, substr_count($sql, '?'), $id))) {
                throw new AppError('This record is in use and cannot be deleted. Mark it inactive instead.');
            }
        }
        if ($name === 'users' && (int) $id === (int) $ctx['user']['id']) {
            throw new AppError('You cannot delete yourself');
        }
        Db::tx(function () use ($ctx, $name, $e, $id) {
            if (! empty($e['party'])) {
                $acc = Db::val('SELECT account_id FROM parties WHERE id=?', [$id]);
                Db::exec('DELETE FROM parties WHERE id=?', [$id]);
                if ($acc) {
                    Db::exec('DELETE FROM accounts WHERE id=?', [$acc]);
                }
            } else {
                Db::exec('DELETE FROM `'.$e['table'].'` WHERE `'.($e['pk'] ?? 'id').'`=?', [$id]);
            }
            if ($name === 'roles') {
                Db::exec('DELETE FROM role_permissions WHERE role_id=?', [$id]);
            }
            Core::audit($ctx, 'delete', $name, $id);
        });
        Core::clearCaches();

        return true;
    }

    public static function options(array $ctx, string $source): array
    {
        [$kind, $arg] = array_pad(explode(':', $source, 2), 2, null);
        if ($kind === 'ref') {
            $kind = $arg;
            $arg = null;
        }
        if ($kind === 'lookup') {
            return array_map(fn ($r) => ['value' => $r['value'], 'label' => $r['value']], Db::query('SELECT value FROM lookups WHERE type=? AND is_active=1 ORDER BY sort_order, value', [$arg]));
        }
        $Q = [
            'branches' => 'SELECT id value, CONCAT(code," - ",name) label FROM branches WHERE is_active=1 ORDER BY id',
            'accounts' => 'SELECT id value, CONCAT(code," - ",name) label, type, sub_type FROM accounts WHERE is_group=0 AND is_active=1 ORDER BY code',
            'account_groups' => 'SELECT id value, CONCAT(code," - ",name) label FROM accounts WHERE is_group=1 ORDER BY code',
            'cash_accounts' => "SELECT id value, CONCAT(code,' - ',name) label FROM accounts WHERE sub_type='cash' AND is_group=0 ORDER BY code",
            'bank_accounts' => "SELECT id value, CONCAT(code,' - ',name) label FROM accounts WHERE sub_type IN ('bank','cash','card') AND is_group=0 ORDER BY code",
            'customers' => "SELECT id value, CONCAT(code,' - ',name) label, vat_registered, trn, is_walkin FROM parties WHERE party_type IN ('customer','both') AND is_active=1 ORDER BY is_walkin DESC, name",
            'suppliers' => "SELECT id value, CONCAT(code,' - ',name) label, vat_registered, trn FROM parties WHERE party_type IN ('supplier','both') AND is_active=1 ORDER BY name",
            'parties' => "SELECT id value, CONCAT(code,' - ',name) label, vat_registered, trn, party_type FROM parties WHERE is_active=1 ORDER BY name",
            'workers' => "SELECT id value, CONCAT(code,' - ',name) label, worker_role FROM parties WHERE party_type='worker' AND is_active=1 ORDER BY name",
            'goldsmiths' => "SELECT id value, CONCAT(code,' - ',name) label FROM parties WHERE party_type='worker' AND worker_role='goldsmith' AND is_active=1 ORDER BY name",
            'setters' => "SELECT id value, CONCAT(code,' - ',name) label FROM parties WHERE party_type='worker' AND worker_role='setter' AND is_active=1 ORDER BY name",
            'employees' => "SELECT id value, full_name label FROM employees WHERE status='active' ORDER BY full_name",
            'metal_types' => 'SELECT id value, name label, current_rate FROM metal_types WHERE is_active=1 ORDER BY sort_order',
            'purities' => 'SELECT p.id value, p.name label, p.metal_type_id, p.std_purity, p.min_purity, p.max_purity FROM metal_purities p WHERE p.is_active=1 ORDER BY p.metal_type_id, p.sort_order',
            'services' => 'SELECT id value, CONCAT(code," - ",name) label, default_rate, name FROM services WHERE is_active=1 ORDER BY code',
            'payment_methods' => 'SELECT id value, name label, kind, account_id, commission_pct FROM payment_methods WHERE is_active=1 ORDER BY sort_order',
            'tax_categories' => 'SELECT code value, CONCAT(code," - ",name) label, kind, rate FROM tax_categories WHERE is_active=1 ORDER BY id',
            'cost_centres' => 'SELECT id value, CONCAT(code," - ",name) label FROM cost_centres WHERE is_active=1 ORDER BY code',
            'currencies' => 'SELECT code value, CONCAT(code," - ",name) label, rate FROM currencies WHERE is_active=1 ORDER BY is_base DESC, code',
            'locations' => 'SELECT id value, name label, branch_id FROM locations WHERE is_active=1 ORDER BY branch_id, name',
            'roles' => 'SELECT id value, name label FROM roles ORDER BY name',
            'users' => 'SELECT id value, CONCAT(username, COALESCE(CONCAT(" - ", full_name), "")) label FROM users WHERE is_active=1 ORDER BY username',
            'divisions' => 'SELECT code value, CONCAT(code," - ",name) label FROM divisions ORDER BY sort_order',
            'voucher_types' => 'SELECT code value, CONCAT(code," - ",name) label, category FROM voucher_types WHERE is_active=1 ORDER BY sort_order',
            'financial_years' => 'SELECT id value, name label, start_date, end_date, status FROM financial_years ORDER BY start_date',
        ];
        if (! isset($Q[$kind])) {
            throw new AppError('Unknown option source '.$source);
        }

        return Db::query($Q[$kind]);
    }

    /** Applies a pending supplier bank details change; the approver must be someone other than the requester. */
    public static function approveBankChange(array $ctx, int $partyId): array
    {
        Core::requirePerm($ctx, 'parties.approve_bank');

        return Db::tx(function () use ($ctx, $partyId) {
            $party = Db::one('SELECT id, code, bank_pending FROM parties WHERE id=? FOR UPDATE', [$partyId]);
            $pending = $party ? Db::json($party['bank_pending']) : null;
            Core::assert($pending && ! empty($pending['changes']), 'There is no bank details change waiting for approval');
            if ((int) ($pending['requested_by'] ?? 0) === (int) $ctx['user']['id']) {
                throw new AppError('A second person must approve this change - you requested it yourself.', 'FORBIDDEN');
            }
            $changes = array_intersect_key($pending['changes'], array_flip(self::BANK_FIELDS));
            Db::update('parties', $changes + ['bank_pending' => null], 'id=?', [$partyId]);
            Core::audit($ctx, 'bank_change_approved', 'party', $partyId, ['changes' => $changes, 'requested_by' => $pending['requested_by_name'] ?? null]);

            return ['id' => $partyId];
        });
    }

    public static function rejectBankChange(array $ctx, int $partyId, $reason): bool
    {
        Core::requirePerm($ctx, 'parties.approve_bank');
        Core::assert($reason, 'A reason is required');
        $pending = Db::json(Db::val('SELECT bank_pending FROM parties WHERE id=?', [$partyId]));
        Core::assert($pending, 'There is no bank details change waiting for approval');
        Db::update('parties', ['bank_pending' => null], 'id=?', [$partyId]);
        Core::audit($ctx, 'bank_change_rejected', 'party', $partyId, ['changes' => $pending['changes'] ?? null, 'reason' => $reason]);

        return true;
    }

    public static function rolePermissions(array $ctx, $roleId): array
    {
        Core::requirePerm($ctx, 'roles.manage');

        return ['catalogue' => array_map(fn ($p) => ['key' => $p[0], 'group' => $p[1], 'label' => $p[2]], Permissions::LIST),
            'granted' => array_column(Db::query('SELECT perm FROM role_permissions WHERE role_id=?', [$roleId]), 'perm')];
    }

    public static function saveRolePermissions(array $ctx, $roleId, array $perms): bool
    {
        Core::requirePerm($ctx, 'roles.manage');
        $valid = array_column(Permissions::LIST, 0);
        Db::tx(function () use ($ctx, $roleId, $perms, $valid) {
            Db::exec('DELETE FROM role_permissions WHERE role_id=?', [$roleId]);
            foreach ($perms as $p) {
                if (in_array($p, $valid, true)) {
                    Db::insert('role_permissions', ['role_id' => $roleId, 'perm' => $p]);
                }
            }
            Core::audit($ctx, 'update_permissions', 'role', $roleId, ['perms' => $perms]);
        });

        return true;
    }
}
