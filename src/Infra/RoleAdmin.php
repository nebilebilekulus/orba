<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Role administration (docs/en/ROLES.md, RL-01..RL-10): create roles, edit name and permissions.
 * Roles are never deleted (they stay for history); every change runs in one transaction together with its audit row.
 */
final class RoleAdmin
{
    /** Permissions an org_admin role can never lose, so the organisation cannot lock itself out (RL-05). */
    private const ADMIN_KEEP = ['roles.manage', 'users.manage'];

    public function __construct(private PDO $pdo)
    {
        class_exists(UserAdmin::class); // loads UserAdmin.php, which also declares UserInputException and uuid()
    }

    /** @return list<array{id:string,code:string,name:string,is_system:int,members:int,perms:int,restricted:int}> */
    public function all(string $orgId): array
    {
        $st = $this->pdo->prepare("SELECT r.id, r.code, r.name, r.is_system, r.restricts_catalog,
                (SELECT COUNT(*) FROM membership_roles mr JOIN memberships m ON m.id = mr.membership_id WHERE mr.role_id = r.id AND mr.organization_id = r.organization_id AND m.status = 'active') AS members,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id AND rp.organization_id = r.organization_id) AS perms
              FROM roles r WHERE r.organization_id = ? ORDER BY r.is_system DESC, r.name");
        $st->execute([$orgId]);
        return array_map(static fn($r) => ['id' => $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'is_system' => (int)$r['is_system'], 'members' => (int)$r['members'], 'perms' => (int)$r['perms'], 'restricted' => (int)$r['restricts_catalog']], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return ?array{id:string,code:string,name:string,is_system:int,codes:list<string>} */
    public function find(string $orgId, string $id): ?array
    {
        $st = $this->pdo->prepare('SELECT id, code, name, is_system FROM roles WHERE id = ? AND organization_id = ?');
        $st->execute([$id, $orgId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) { return null; }
        return ['id' => $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'is_system' => (int)$r['is_system'], 'codes' => $this->codes($orgId, $id)];
    }

    /** @return array{restricts:bool,product_ids:list<string>} R-05: is the role restricted, and which products are linked to it */
    public function catalog(string $orgId, string $roleId): array
    {
        $st = $this->pdo->prepare('SELECT restricts_catalog FROM roles WHERE id = ? AND organization_id = ?');
        $st->execute([$roleId, $orgId]);
        $flag = $st->fetchColumn();
        if ($flag === false) { throw new UserInputException(['roles.error_not_found']); }
        $st = $this->pdo->prepare('SELECT product_id FROM product_roles WHERE organization_id = ? AND role_id = ?');
        $st->execute([$orgId, $roleId]);
        return ['restricts' => (int)$flag === 1, 'product_ids' => array_values($st->fetchAll(PDO::FETCH_COLUMN))];
    }

    /** @return list<array{id:string,name:string,category:string}> active products with their category, for the picker */
    public function pickableProducts(string $orgId): array
    {
        $st = $this->pdo->prepare("SELECT p.id, p.name, COALESCE(c.name, '') AS category FROM products p LEFT JOIN product_categories c ON c.id = p.category_id AND c.organization_id = p.organization_id
                                   WHERE p.organization_id = ? AND p.is_active = 1 ORDER BY (c.name IS NULL), c.name, p.name");
        $st->execute([$orgId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * R-05: mark the role restricted or not and replace its product links. Roles and products are never deleted;
     * only the link rows change, in one transaction with the audit row.
     * @param list<string> $productIds
     */
    public function setCatalog(string $orgId, ?string $actor, string $roleId, bool $restricts, array $productIds, string $ip = '', string $ua = ''): void
    {
        $before = $this->catalog($orgId, $roleId);
        $productIds = array_values(array_unique(array_map('strval', $productIds)));
        if ($productIds !== []) {
            $in = implode(',', array_fill(0, count($productIds), '?'));
            $st = $this->pdo->prepare("SELECT COUNT(*) FROM products WHERE organization_id = ? AND id IN ($in)");
            $st->execute(array_merge([$orgId], $productIds));
            if ((int)$st->fetchColumn() !== count($productIds)) { throw new UserInputException(['roles.error_product']); }
        }
        sort($productIds);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE roles SET restricts_catalog = ? WHERE id = ? AND organization_id = ?')->execute([$restricts ? 1 : 0, $roleId, $orgId]);
            $this->pdo->prepare('DELETE FROM product_roles WHERE organization_id = ? AND role_id = ?')->execute([$orgId, $roleId]);
            $ins = $this->pdo->prepare('INSERT INTO product_roles (organization_id, role_id, product_id, created_at) VALUES (?, ?, ?, NOW())');
            foreach ($productIds as $pid) { $ins->execute([$orgId, $roleId, $pid]); }
            $this->audit($orgId, $actor, 'role.catalog', $roleId,
                ['restricts' => $before['restricts'], 'products' => count($before['product_ids'])],
                ['restricts' => $restricts, 'products' => count($productIds)], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** @return list<array{id:string,code:string,description:string}> every permission the system knows (global table) */
    public function permissions(): array
    {
        return $this->pdo->query('SELECT id, code, description FROM permissions ORDER BY code')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<string> permission codes a member holds through roles or direct grants (used for RL-03) */
    public function heldCodes(string $membershipId): array
    {
        $st = $this->pdo->prepare('SELECT p.code FROM membership_roles mr JOIN role_permissions rp ON rp.role_id = mr.role_id AND rp.organization_id = mr.organization_id JOIN permissions p ON p.id = rp.permission_id WHERE mr.membership_id = ?
                                   UNION SELECT p.code FROM membership_permissions mp JOIN permissions p ON p.id = mp.permission_id WHERE mp.membership_id = ?');
        $st->execute([$membershipId, $membershipId]);
        return array_values(array_unique($st->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @param list<string> $codes requested permission codes
     * @param ?list<string> $grantable codes the actor may grant; null = all (Super Admin)
     * @return string new role id
     */
    public function create(string $orgId, ?string $actor, string $name, array $codes, ?array $grantable, string $ip = '', string $ua = ''): string
    {
        $name = $this->cleanName($name, $orgId, null);
        $final = $this->finalCodes($codes, [], $grantable, false);
        $id = UserAdmin::uuid();
        $code = $this->uniqueCode($orgId, $name);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO roles (id, organization_id, code, name, is_system, created_at) VALUES (?, ?, ?, ?, 0, NOW())')->execute([$id, $orgId, $code, $name]);
            $this->writeCodes($orgId, $id, $final);
            $this->audit($orgId, $actor, 'role.create', $id, null, ['name' => $name, 'code' => $code, 'permissions' => $final], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
        return $id;
    }

    /** @param list<string> $codes @param ?list<string> $grantable */
    public function update(string $orgId, ?string $actor, string $id, string $name, array $codes, ?array $grantable, string $ip = '', string $ua = ''): void
    {
        $cur = $this->find($orgId, $id) ?? throw new UserInputException(['roles.error_not_found']);
        $name = $this->cleanName($name, $orgId, $id);
        $final = $this->finalCodes($codes, $cur['codes'], $grantable, $cur['code'] === 'org_admin');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE roles SET name = ? WHERE id = ? AND organization_id = ?')->execute([$name, $id, $orgId]);
            $this->writeCodes($orgId, $id, $final);
            $this->audit($orgId, $actor, 'role.update', $id, ['name' => $cur['name'], 'permissions' => $cur['codes']], ['name' => $name, 'permissions' => $final], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** RL-03/RL-05: unknown codes are an error; codes the actor cannot grant stay as they were; org_admin keeps its lock-out guard. */
    private function finalCodes(array $requested, array $current, ?array $grantable, bool $isOrgAdmin): array
    {
        $known = array_column($this->permissions(), 'code');
        $requested = array_values(array_unique(array_map('strval', $requested)));
        if (array_diff($requested, $known) !== []) { throw new UserInputException(['roles.error_permission']); }
        if ($grantable === null) { $final = $requested; }
        else {
            $mine = array_values(array_intersect($requested, $grantable));
            $kept = array_values(array_diff($current, $grantable)); // not the actor's to change
            $final = array_values(array_unique(array_merge($mine, $kept)));
        }
        if ($isOrgAdmin) { $final = array_values(array_unique(array_merge($final, self::ADMIN_KEEP))); }
        sort($final);
        return $final;
    }

    private function cleanName(string $name, string $orgId, ?string $exceptId): string
    {
        $name = trim((string)preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 100) { throw new UserInputException(['roles.error_name']); }
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM roles WHERE organization_id = ? AND LOWER(name) = LOWER(?) AND id <> ?');
        $st->execute([$orgId, $name, $exceptId ?? '']);
        if ((int)$st->fetchColumn() > 0) { throw new UserInputException(['roles.error_name_taken']); }
        return $name;
    }

    /** Lower-case ASCII code from the name; suffix _2, _3 ... if taken. */
    private function uniqueCode(string $orgId, string $name): string
    {
        $base = strtr(mb_strtolower($name, 'UTF-8'), ['č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj']);
        $base = trim((string)preg_replace('/[^a-z0-9]+/', '_', $base), '_');
        $base = substr($base === '' ? 'role' : $base, 0, 50);
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM roles WHERE organization_id = ? AND code = ?');
        for ($i = 1; $i < 1000; $i++) {
            $code = $i === 1 ? $base : $base . '_' . $i;
            $st->execute([$orgId, $code]);
            if ((int)$st->fetchColumn() === 0) { return $code; }
        }
        throw new \RuntimeException('Cannot derive a unique role code');
    }

    private function codes(string $orgId, string $roleId): array
    {
        $st = $this->pdo->prepare('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.organization_id = ? AND rp.role_id = ? ORDER BY p.code');
        $st->execute([$orgId, $roleId]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    private function writeCodes(string $orgId, string $roleId, array $codes): void
    {
        $this->pdo->prepare('DELETE FROM role_permissions WHERE organization_id = ? AND role_id = ?')->execute([$orgId, $roleId]);
        $ins = $this->pdo->prepare('INSERT INTO role_permissions (organization_id, role_id, permission_id) SELECT ?, ?, id FROM permissions WHERE code = ?');
        foreach ($codes as $c) { $ins->execute([$orgId, $roleId, $c]); }
    }

    private function audit(string $orgId, ?string $actor, string $action, string $roleId, ?array $before, ?array $after, string $ip, string $ua): void
    {
        $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([UserAdmin::uuid(), $orgId, $actor, $action, 'role', $roleId,
                $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE), $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
                $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
    }
}
