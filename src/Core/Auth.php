<?php
declare(strict_types=1);
namespace Orba\Core;

use PDO;

/** Sign-in against the PROCURA-compatible users/memberships tables (bcrypt hashes verify as they are). */
final class Auth
{
    private const MAX_FAILS_EMAIL = 5;
    private const MAX_FAILS_IP = 20;
    private const WINDOW_MIN = 15;

    public static function fingerprint(string $value): string
    {
        return hash_hmac('sha256', strtolower(trim($value)), (string)Config::get('secret', ''));
    }

    /** @return array{ok:bool,error:?string} error codes: throttled|invalid|inactive|no_membership */
    public static function attempt(string $email, string $password, string $ip): array
    {
        $pdo = Db::pdo();
        $ef = self::fingerprint($email);
        $ipf = self::fingerprint($ip);
        if (self::fails($pdo, 'email_fingerprint', $ef) >= self::MAX_FAILS_EMAIL || self::fails($pdo, 'ip_fingerprint', $ipf) >= self::MAX_FAILS_IP) {
            return ['ok' => false, 'error' => 'throttled'];
        }
        $st = $pdo->prepare('SELECT id, email, password_hash, full_name, language_preference, is_active FROM users WHERE email = ?');
        $st->execute([trim($email)]);
        $u = $st->fetch();
        // Always run a hash check so timing does not reveal whether the e-mail exists.
        $hash = $u['password_hash'] ?? '$2y$10$usesomesillystringforsaltuYpWmK3o1nRrNn5wQ2m3vX8d7oL2e';
        $okPass = password_verify($password, $hash) && $u !== false;
        self::log($pdo, $ef, $ipf, $okPass);
        if (!$okPass) { return ['ok' => false, 'error' => 'invalid']; }
        if ((int)$u['is_active'] !== 1) { return ['ok' => false, 'error' => 'inactive']; }
        $m = $pdo->prepare("SELECT id, organization_id, location_access_scope FROM memberships WHERE user_id = ? AND status = 'active' ORDER BY created_at LIMIT 1");
        $m->execute([$u['id']]);
        $mem = $m->fetch();
        if (!$mem) { return ['ok' => false, 'error' => 'no_membership']; }
        session_regenerate_id(true);
        Session::put('user', [
            'id' => $u['id'], 'name' => $u['full_name'], 'email' => $u['email'],
            'membership_id' => $mem['id'], 'organization_id' => $mem['organization_id'],
            'locale' => $u['language_preference'],
        ]);
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$u['id']]);
        return ['ok' => true, 'error' => null];
    }

    /**
     * Re-check the signed-in account on every request: a deactivated account is signed out at once (U-08),
     * and the forced password change flag is current (U-06).
     */
    public static function refresh(): void
    {
        $u = Session::get('user');
        if (!is_array($u)) { return; }
        $row = false;
        try {
            $st = Db::pdo()->prepare('SELECT u.is_active, u.must_change_password, u.language_preference, m.status FROM users u JOIN memberships m ON m.id = ? AND m.user_id = u.id WHERE u.id = ?');
            $st->execute([$u['membership_id'] ?? '', $u['id'] ?? '']);
            $row = $st->fetch();
        } catch (\Throwable) { $row = false; }
        if (!$row || (int)$row['is_active'] !== 1 || $row['status'] !== 'active') {
            Session::destroy();
            Session::start();
            return;
        }
        $u['must_change'] = (int)$row['must_change_password'] === 1;
        $u['locale'] = $row['language_preference'];
        Session::put('user', $u);
    }

    public static function mustChangePassword(): bool { return (bool)(self::user()['must_change'] ?? false); }

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        $u = Session::get('user');
        return is_array($u) ? $u : null;
    }

    public static function isSuperAdmin(): bool
    {
        $u = self::user();
        if (!$u) { return false; }
        $emails = array_map('strtolower', (array)Config::get('super_admin_emails', []));
        if (in_array(strtolower($u['email']), $emails, true)) { return true; }
        return self::hasRole('super_admin');
    }

    /**
     * First-install access to the system pages (migrations, import) while the users table is missing or empty.
     * Needs 'setup_token' (20+ chars) in config.php, passed once as ?token=... Ends by itself when users exist.
     */
    public static function setupAccess(): bool
    {
        $tok = (string)Config::get('setup_token', '');
        if (strlen($tok) < 20) { return false; }
        $given = $_GET['token'] ?? Session::get('setup_token');
        if (!is_string($given) || !hash_equals($tok, $given)) { return false; }
        try { $n = (int)Db::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn(); } catch (\Throwable) { $n = 0; }
        if ($n > 0) { Session::forget('setup_token'); return false; }
        Session::put('setup_token', $given);
        return true;
    }

    public static function hasRole(string $code): bool
    {
        $u = self::user();
        if (!$u) { return false; }
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM membership_roles mr JOIN roles r ON r.id = mr.role_id AND r.organization_id = mr.organization_id WHERE mr.membership_id = ? AND r.code = ?');
        $st->execute([$u['membership_id'], $code]);
        return (int)$st->fetchColumn() > 0;
    }

    public static function can(string $permission): bool
    {
        $u = self::user();
        if (!$u) { return false; }
        if (self::isSuperAdmin()) { return true; }
        $sql = 'SELECT COUNT(*) FROM membership_roles mr
                JOIN role_permissions rp ON rp.role_id = mr.role_id AND rp.organization_id = mr.organization_id
                JOIN permissions p ON p.id = rp.permission_id
                WHERE mr.membership_id = ? AND p.code = ?';
        $st = Db::pdo()->prepare($sql);
        $st->execute([$u['membership_id'], $permission]);
        if ((int)$st->fetchColumn() > 0) { return true; }
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM membership_permissions mp JOIN permissions p ON p.id = mp.permission_id WHERE mp.membership_id = ? AND p.code = ?');
        $st->execute([$u['membership_id'], $permission]);
        return (int)$st->fetchColumn() > 0;
    }

    private static function fails(PDO $pdo, string $col, string $fp): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE $col = ? AND was_successful = 0 AND attempted_at > (NOW() - INTERVAL " . self::WINDOW_MIN . ' MINUTE)');
        $st->execute([$fp]);
        return (int)$st->fetchColumn();
    }

    private static function log(PDO $pdo, string $ef, string $ipf, bool $ok): void
    {
        $pdo->prepare('INSERT INTO login_attempts (email_fingerprint, ip_fingerprint, attempted_at, was_successful) VALUES (?, ?, NOW(), ?)')
            ->execute([$ef, $ipf, $ok ? 1 : 0]);
    }
}
