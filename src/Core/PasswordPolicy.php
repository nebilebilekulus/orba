<?php
declare(strict_types=1);
namespace Orba\Core;

use PDO;

/** New-password rules (U-07) and temporary password generation (U-04). */
final class PasswordPolicy
{
    public const FLOOR = 8;
    /** No 0/O, 1/l/I: easy to read aloud and to type from a screen. */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @return list<string> lang keys of the rules that are not met (empty = ok) */
    public static function check(PDO $pdo, string $organizationId, string $password, ?string $currentHash = null): array
    {
        $st = $pdo->prepare('SELECT minimum_length, require_uppercase, require_lowercase, require_number, require_symbol FROM organization_password_policies WHERE organization_id = ?');
        $st->execute([$organizationId]);
        $p = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $min = max(self::FLOOR, (int)($p['minimum_length'] ?? 0));
        $err = [];
        if (mb_strlen($password) < $min) { $err[] = 'account.pw_min:' . $min; }
        if ((int)($p['require_uppercase'] ?? 0) && !preg_match('/\p{Lu}/u', $password)) { $err[] = 'account.pw_upper'; }
        if ((int)($p['require_lowercase'] ?? 0) && !preg_match('/\p{Ll}/u', $password)) { $err[] = 'account.pw_lower'; }
        if ((int)($p['require_number'] ?? 0) && !preg_match('/\d/', $password)) { $err[] = 'account.pw_number'; }
        if ((int)($p['require_symbol'] ?? 0) && !preg_match('/[^\p{L}\d]/u', $password)) { $err[] = 'account.pw_symbol'; }
        if ($currentHash !== null && password_verify($password, $currentHash)) { $err[] = 'account.pw_same'; }
        return $err;
    }

    /** 12 characters with at least one upper-case letter, lower-case letter and digit. It is a one-time password and is not checked against the policy. */
    public static function temporary(int $length = 12): string
    {
        $a = self::ALPHABET; $n = strlen($a);
        do {
            $s = '';
            for ($i = 0; $i < $length; $i++) { $s .= $a[random_int(0, $n - 1)]; }
        } while (!preg_match('/[a-z]/', $s) || !preg_match('/[A-Z]/', $s) || !preg_match('/\d/', $s));
        return $s;
    }
}
