<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * R-05: which products a member may see and request.
 * A member is restricted only if they hold at least one role and EVERY role they hold is marked restricted;
 * then they see the union of the products linked to those roles (product_roles). Anyone else sees the whole catalogue.
 * Read-only on the catalogue (R-18).
 */
final class CatalogScope
{
    public function __construct(private PDO $pdo) {}

    /** @return ?list<string> allowed product ids; null = whole catalogue */
    public function productIds(string $orgId, string $membershipId): ?array
    {
        $st = $this->pdo->prepare('SELECT r.id, r.restricts_catalog FROM membership_roles mr
                                    JOIN roles r ON r.id = mr.role_id AND r.organization_id = mr.organization_id
                                   WHERE mr.organization_id = ? AND mr.membership_id = ?');
        $st->execute([$orgId, $membershipId]);
        $roles = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($roles === []) { return null; }
        foreach ($roles as $r) { if ((int)$r['restricts_catalog'] === 0) { return null; } }
        $in = implode(',', array_fill(0, count($roles), '?'));
        $st = $this->pdo->prepare("SELECT DISTINCT product_id FROM product_roles WHERE organization_id = ? AND role_id IN ($in)");
        $st->execute(array_merge([$orgId], array_column($roles, 'id')));
        return array_values($st->fetchAll(PDO::FETCH_COLUMN));
    }
}
