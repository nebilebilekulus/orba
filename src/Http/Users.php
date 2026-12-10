<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\Db;

/** Read model for the user list (no passwords, no hashes leave this class). */
final class Users
{
    /** @return list<array<string,mixed>> */
    public static function list(string $organizationId): array
    {
        $sql = "SELECT u.id, u.full_name, u.email, u.is_active, u.email_verified_at, u.last_login_at,
                       m.status AS membership_status, m.location_access_scope,
                       (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') FROM membership_roles mr
                          JOIN roles r ON r.id = mr.role_id AND r.organization_id = mr.organization_id
                         WHERE mr.membership_id = m.id) AS roles,
                       (SELECT COUNT(*) FROM membership_location_access a WHERE a.membership_id = m.id) AS locations
                  FROM memberships m JOIN users u ON u.id = m.user_id
                 WHERE m.organization_id = ?
                 ORDER BY u.is_active DESC, u.full_name";
        $st = Db::pdo()->prepare($sql);
        $st->execute([$organizationId]);
        return $st->fetchAll();
    }
}
