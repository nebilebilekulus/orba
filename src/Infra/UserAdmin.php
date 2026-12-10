<?php
declare(strict_types=1);
namespace Orba\Infra;

use Orba\Core\I18n;
use Orba\Core\PasswordPolicy;
use PDO;

/** Thrown with lang keys of everything that is wrong with the input. */
final class UserInputException extends \RuntimeException
{
    /** @param list<string> $keys */
    public function __construct(public readonly array $keys) { parent::__construct(implode(', ', $keys)); }
}

/**
 * Account administration (docs/en/USERS.md, U-01..U-12): create, update, activate/deactivate, reset password.
 * Every change runs in one transaction together with its audit row. Hashes and passwords never go to the audit log.
 */
final class UserAdmin
{
    public function __construct(private PDO $pdo, private ?MailQueue $queue = null) {}

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** @return list<array<string,mixed>> */
    public function roles(string $orgId): array
    {
        $st = $this->pdo->prepare('SELECT id, code, name FROM roles WHERE organization_id = ? ORDER BY name');
        $st->execute([$orgId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string,mixed>> */
    public function locations(string $orgId, bool $activeOnly = true): array
    {
        $st = $this->pdo->prepare('SELECT id, code, name, is_active FROM locations WHERE organization_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY name');
        $st->execute([$orgId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array{q?:string,status?:string,role?:string,location?:string} $f status: active|inactive|never
     * @return list<array<string,mixed>>
     */
    public function search(string $orgId, array $f = []): array
    {
        $w = ['m.organization_id = ?']; $args = [$orgId];
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') { $w[] = '(u.full_name LIKE ? OR u.email LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; $args[] = $like; $args[] = $like; }
        $status = (string)($f['status'] ?? '');
        if ($status === 'active') { $w[] = 'u.is_active = 1'; }
        elseif ($status === 'inactive') { $w[] = 'u.is_active = 0'; }
        elseif ($status === 'never') { $w[] = 'u.is_active = 1 AND u.last_login_at IS NULL'; }
        if (($f['role'] ?? '') !== '') { $w[] = 'EXISTS (SELECT 1 FROM membership_roles mr JOIN roles r ON r.id = mr.role_id AND r.organization_id = mr.organization_id WHERE mr.membership_id = m.id AND r.code = ?)'; $args[] = $f['role']; }
        if (($f['location'] ?? '') !== '') { $w[] = "(m.location_access_scope = 'all' OR EXISTS (SELECT 1 FROM membership_location_access a WHERE a.membership_id = m.id AND a.location_id = ?))"; $args[] = $f['location']; }
        $sql = "SELECT u.id, u.full_name, u.email, u.phone, u.is_active, u.email_verified_at, u.last_login_at, u.must_change_password,
                       m.id AS membership_id, m.status AS membership_status, m.location_access_scope,
                       (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') FROM membership_roles mr
                          JOIN roles r ON r.id = mr.role_id AND r.organization_id = mr.organization_id WHERE mr.membership_id = m.id) AS roles,
                       (SELECT COUNT(*) FROM membership_location_access a WHERE a.membership_id = m.id) AS locations
                  FROM memberships m JOIN users u ON u.id = m.user_id
                 WHERE " . implode(' AND ', $w) . ' ORDER BY u.is_active DESC, u.full_name';
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string,mixed>|null user + membership + role ids + location ids (no hash) */
    public function find(string $orgId, string $userId): ?array
    {
        $st = $this->pdo->prepare('SELECT u.id, u.full_name, u.email, u.phone, u.language_preference, u.is_active, u.email_verified_at, u.last_login_at, u.must_change_password,
                m.id AS membership_id, m.status AS membership_status, m.location_access_scope
            FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.organization_id = ? AND u.id = ?');
        $st->execute([$orgId, $userId]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) { return null; }
        $r = $this->pdo->prepare('SELECT role_id FROM membership_roles WHERE membership_id = ?'); $r->execute([$u['membership_id']]);
        $u['role_ids'] = $r->fetchAll(PDO::FETCH_COLUMN);
        $l = $this->pdo->prepare('SELECT location_id FROM membership_location_access WHERE membership_id = ?'); $l->execute([$u['membership_id']]);
        $u['location_ids'] = $l->fetchAll(PDO::FETCH_COLUMN);
        return $u;
    }

    /** @return array{id:string,password:string} the temporary password is returned once and not stored in clear */
    public function create(string $orgId, ?string $actorMembershipId, array $in, string $ip = '', string $ua = ''): array
    {
        $d = $this->validate($orgId, $in, null);
        $password = PasswordPolicy::temporary();
        $id = self::uuid(); $mid = self::uuid();
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO users (id, email, password_hash, full_name, phone, language_preference, is_active, must_change_password, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, 1, NOW(), NOW())')
                ->execute([$id, $d['email'], password_hash($password, PASSWORD_BCRYPT), $d['name'], $d['phone'], $d['language']]);
            $this->pdo->prepare("INSERT INTO memberships (id, organization_id, user_id, status, location_access_scope, created_at, updated_at) VALUES (?, ?, ?, 'active', ?, NOW(), NOW())")
                ->execute([$mid, $orgId, $id, $d['scope']]);
            $this->writeAccess($orgId, $mid, $d['role_ids'], $d['scope'] === 'assigned' ? $d['location_ids'] : []);
            $this->audit($orgId, $actorMembershipId, 'user.create', $id, null, $this->snapshot($d), $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
        return ['id' => $id, 'password' => $password];
    }

    public function update(string $orgId, ?string $actorMembershipId, string $userId, array $in, string $ip = '', string $ua = ''): void
    {
        $cur = $this->find($orgId, $userId) ?? throw new UserInputException(['users.error_not_found']);
        $self = $actorMembershipId !== null && $actorMembershipId === $cur['membership_id'];
        if ($self) { // U-09: nobody edits their own roles or scope
            $in['roles'] = $cur['role_ids']; $in['scope'] = $cur['location_access_scope']; $in['locations'] = $cur['location_ids'];
        }
        $d = $this->validate($orgId, $in, $userId);
        $before = ['name' => $cur['full_name'], 'email' => $cur['email'], 'phone' => $cur['phone'], 'language' => $cur['language_preference'],
                   'scope' => $cur['location_access_scope'], 'role_ids' => $cur['role_ids'], 'location_ids' => $cur['location_ids']];
        $this->pdo->beginTransaction();
        try {
            $emailChanged = strcasecmp($cur['email'], $d['email']) !== 0;
            $this->pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, language_preference = ?, email_verified_at = ' . ($emailChanged ? 'NULL' : 'email_verified_at') . ', updated_at = NOW() WHERE id = ?')
                ->execute([$d['name'], $d['email'], $d['phone'], $d['language'], $userId]);
            $this->pdo->prepare('UPDATE memberships SET location_access_scope = ?, updated_at = NOW() WHERE id = ?')->execute([$d['scope'], $cur['membership_id']]);
            $this->writeAccess($orgId, $cur['membership_id'], $d['role_ids'], $d['scope'] === 'assigned' ? $d['location_ids'] : []);
            $this->audit($orgId, $actorMembershipId, 'user.update', $userId, $before, $this->snapshot($d), $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    public function setActive(string $orgId, ?string $actorMembershipId, string $userId, bool $active, string $ip = '', string $ua = ''): void
    {
        $cur = $this->find($orgId, $userId) ?? throw new UserInputException(['users.error_not_found']);
        if (!$active && $actorMembershipId !== null && $actorMembershipId === $cur['membership_id']) { throw new UserInputException(['users.error_self']); }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?')->execute([$active ? 1 : 0, $userId]);
            $this->pdo->prepare('UPDATE memberships SET status = ?, updated_at = NOW() WHERE id = ?')->execute([$active ? 'active' : 'inactive', $cur['membership_id']]);
            $this->audit($orgId, $actorMembershipId, $active ? 'user.activate' : 'user.deactivate', $userId, ['is_active' => (int)$cur['is_active']], ['is_active' => $active ? 1 : 0], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** @return string the new temporary password (shown once) */
    public function resetPassword(string $orgId, ?string $actorMembershipId, string $userId, string $ip = '', string $ua = ''): string
    {
        $this->find($orgId, $userId) ?? throw new UserInputException(['users.error_not_found']);
        $password = PasswordPolicy::temporary();
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 1, updated_at = NOW() WHERE id = ?')->execute([password_hash($password, PASSWORD_BCRYPT), $userId]);
            $this->audit($orgId, $actorMembershipId, 'user.password_reset', $userId, null, ['must_change_password' => 1], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
        return $password;
    }

    /** Self-service: phone and language only (U-12). */
    public function updateProfile(string $orgId, ?string $membershipId, string $userId, string $phone, string $language, string $ip = '', string $ua = ''): void
    {
        $phone = trim($phone);
        if (mb_strlen($phone) > 40) { throw new UserInputException(['users.error_phone']); }
        if (!in_array($language, I18n::LOCALES, true)) { throw new UserInputException(['users.error_language']); }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE users SET phone = ?, language_preference = ?, updated_at = NOW() WHERE id = ?')->execute([$phone === '' ? null : $phone, $language, $userId]);
            $this->audit($orgId, $membershipId, 'user.profile_update', $userId, null, ['language' => $language], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** Own password change (U-06/U-07). Clears must_change_password. */
    public function changePassword(string $orgId, ?string $membershipId, string $userId, string $current, string $new, string $confirm, string $ip = '', string $ua = ''): void
    {
        $st = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$userId]);
        $hash = (string)$st->fetchColumn();
        if ($hash === '' || !password_verify($current, $hash)) { throw new UserInputException(['account.pw_wrong_current']); }
        if ($new !== $confirm) { throw new UserInputException(['account.pw_mismatch']); }
        $bad = PasswordPolicy::check($this->pdo, $orgId, $new, $hash);
        if ($bad) { throw new UserInputException($bad); }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = NOW() WHERE id = ?')->execute([password_hash($new, PASSWORD_BCRYPT), $userId]);
            $this->audit($orgId, $membershipId, 'user.password_change', $userId, null, ['must_change_password' => 0], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** Queue the access e-mail (U-05) in the recipient's own language. @return bool queued */
    public function sendAccessMail(string $userId, string $password, string $loginUrl, bool $isReset): bool
    {
        if ($this->queue === null) { return false; }
        $st = $this->pdo->prepare('SELECT email, full_name, language_preference FROM users WHERE id = ?');
        $st->execute([$userId]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u || $u['email'] === '') { return false; }
        $loc = (string)($u['language_preference'] ?: 'sr-Latn');
        $prefix = $isReset ? 'usermail.reset_' : 'usermail.invite_';
        $params = ['name' => $u['full_name'], 'url' => $loginUrl, 'email' => $u['email'], 'password' => $password];
        return $this->queue->enqueue($u['email'], $u['full_name'], I18n::tIn($loc, $prefix . 'subject', $params), I18n::tIn($loc, $prefix . 'body', $params), 'user-access:' . $userId . ':' . bin2hex(random_bytes(4)));
    }

    /** @return array{name:string,email:string,phone:?string,language:string,scope:string,role_ids:list<string>,location_ids:list<string>} */
    private function validate(string $orgId, array $in, ?string $userId): array
    {
        $err = [];
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 190) { $err[] = 'users.error_name'; }
        $email = trim((string)($in['email'] ?? ''));
        if ($email === '' || mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $err[] = 'users.error_email'; }
        else {
            $st = $this->pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?');
            $st->execute([$email, $userId ?? '']);
            if ($st->fetch()) { $err[] = 'users.error_email_taken'; }
        }
        $phone = trim((string)($in['phone'] ?? ''));
        if (mb_strlen($phone) > 40) { $err[] = 'users.error_phone'; }
        $language = (string)($in['language'] ?? 'sr-Latn');
        if (!in_array($language, I18n::LOCALES, true)) { $err[] = 'users.error_language'; }
        $valid = array_column($this->roles($orgId), 'id');
        $roleIds = array_values(array_unique(array_filter((array)($in['roles'] ?? []), 'is_string')));
        if ($roleIds === [] || array_diff($roleIds, $valid)) { $err[] = 'users.error_roles'; }
        $scope = (string)($in['scope'] ?? 'assigned');
        if (!in_array($scope, ['all', 'assigned'], true)) { $err[] = 'users.error_scope'; $scope = 'assigned'; }
        $locIds = array_values(array_unique(array_filter((array)($in['locations'] ?? []), 'is_string')));
        $validLoc = array_column($this->locations($orgId, false), 'id');
        if (array_diff($locIds, $validLoc)) { $err[] = 'users.error_locations'; }
        elseif ($scope === 'assigned' && $locIds === []) { $err[] = 'users.error_locations_required'; }
        if ($err) { throw new UserInputException(array_values(array_unique($err))); }
        return ['name' => $name, 'email' => $email, 'phone' => $phone === '' ? null : $phone, 'language' => $language, 'scope' => $scope, 'role_ids' => $roleIds, 'location_ids' => $locIds];
    }

    private function writeAccess(string $orgId, string $membershipId, array $roleIds, array $locationIds): void
    {
        $this->pdo->prepare('DELETE FROM membership_roles WHERE membership_id = ?')->execute([$membershipId]);
        $this->pdo->prepare('DELETE FROM membership_location_access WHERE membership_id = ?')->execute([$membershipId]);
        $r = $this->pdo->prepare('INSERT INTO membership_roles (organization_id, membership_id, role_id) VALUES (?, ?, ?)');
        foreach ($roleIds as $id) { $r->execute([$orgId, $membershipId, $id]); }
        $l = $this->pdo->prepare('INSERT INTO membership_location_access (organization_id, membership_id, location_id) VALUES (?, ?, ?)');
        foreach ($locationIds as $id) { $l->execute([$orgId, $membershipId, $id]); }
    }

    private function snapshot(array $d): array
    {
        return ['name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'], 'language' => $d['language'], 'scope' => $d['scope'], 'role_ids' => $d['role_ids'], 'location_ids' => $d['location_ids']];
    }

    private function audit(string $orgId, ?string $actor, string $action, string $userId, ?array $before, ?array $after, string $ip, string $ua): void
    {
        $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([self::uuid(), $orgId, $actor, $action, 'user', $userId,
                $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE), $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
                $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
    }
}
