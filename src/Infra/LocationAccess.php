<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/** Which active locations a membership may work with (memberships.location_access_scope, membership_location_access). */
final class LocationAccess
{
    /** @return list<string> */
    public static function ids(PDO $pdo, string $orgId, string $membershipId): array
    {
        $st = $pdo->prepare('SELECT location_access_scope FROM memberships WHERE id = ? AND organization_id = ?');
        $st->execute([$membershipId, $orgId]);
        $scope = $st->fetchColumn();
        if ($scope === 'all') {
            $st = $pdo->prepare('SELECT id FROM locations WHERE organization_id = ? AND is_active = 1 ORDER BY name');
            $st->execute([$orgId]);
        } else {
            $st = $pdo->prepare('SELECT l.id FROM membership_location_access a JOIN locations l ON l.id = a.location_id AND l.organization_id = a.organization_id
                                  WHERE a.membership_id = ? AND a.organization_id = ? AND l.is_active = 1 ORDER BY l.name');
            $st->execute([$membershipId, $orgId]);
        }
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<array{id:string,name:string}> */
    public static function named(PDO $pdo, string $orgId, string $membershipId): array
    {
        $ids = self::ids($pdo, $orgId, $membershipId);
        if ($ids === []) { return []; }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id, name FROM locations WHERE organization_id = ? AND id IN ($in) ORDER BY name");
        $st->execute(array_merge([$orgId], $ids));
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
