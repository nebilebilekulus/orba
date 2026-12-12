<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Suppliers: edit identity and fulfilment mode, merge duplicates. Nothing is deleted: a merged supplier is deactivated and
 * recorded in supplier_merges; its links, orders and needs move to the kept supplier. Import history rows are left untouched.
 */
final class SupplierAdmin
{
    /** Confirmed by the owner (11 Dec 2026): [name of the duplicate, PIB of the supplier to keep, or null + name of the one to keep]. */
    public const CONFIRMED = [
        ['Arcadia Team', '105044155', null], ['Arkadija', '105044155', null], ['Comp Commerce', '102259206', null],
        ['NELT', '100037645', null], ['METRO', '102864104', null], ['Jonini', '112115667', null],
        ['Vinarija Plavinac', null, 'PLAVINAC VINARIJA'],
    ];

    public function __construct(private PDO $pdo) { class_exists(UserAdmin::class); /* loads UserInputException */ }

    /** @return list<array<string,mixed>> */
    public function list(string $orgId): array
    {
        $st = $this->pdo->prepare('SELECT s.id, s.name, s.pib, s.fulfilment_mode, s.is_active, s.phone, s.email,
                (SELECT COUNT(*) FROM product_suppliers ps WHERE ps.supplier_id = s.id AND ps.organization_id = s.organization_id AND ps.is_active = 1) AS products,
                (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.id AND po.organization_id = s.organization_id) AS orders,
                (SELECT kept_supplier_id FROM supplier_merges m WHERE m.merged_supplier_id = s.id AND m.organization_id = s.organization_id) AS merged_into
             FROM suppliers s WHERE s.organization_id = ? AND s.is_supplier = 1 ORDER BY s.is_active DESC, s.name');
        $st->execute([$orgId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $orgId, string $id): ?array
    {
        $st = $this->pdo->prepare('SELECT id, name, pib, fulfilment_mode, is_active, phone, email FROM suppliers WHERE id = ? AND organization_id = ?');
        $st->execute([$id, $orgId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * New supplier (never a duplicate by name or PIB). Phone and e-mail are optional contact data.
     * @return string the new id
     * @throws UserInputException
     */
    public function create(string $orgId, ?string $actor, string $name, ?string $pib, string $mode, ?string $phone, ?string $email, string $ip = '', string $ua = ''): string
    {
        $name = trim($name); $pib = $pib === null ? null : trim($pib); $phone = trim((string)$phone); $email = trim((string)$email);
        if ($pib === '') { $pib = null; }
        $err = [];
        if ($name === '' || mb_strlen($name) > 190) { $err[] = 'suppliers.error_name'; }
        if ($pib !== null && !preg_match('/^\d{9}$/', $pib)) { $err[] = 'suppliers.error_pib'; }
        if (!in_array($mode, ['delivery', 'pickup'], true)) { $err[] = 'suppliers.error_mode'; }
        if (mb_strlen($phone) > 80) { $err[] = 'suppliers.error_phone'; }
        if ($email !== '' && (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) { $err[] = 'suppliers.error_email'; }
        if ($err) { throw new UserInputException($err); }
        $d = $this->pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE organization_id = ? AND LOWER(name) = LOWER(?)'); $d->execute([$orgId, $name]);
        if ((int)$d->fetchColumn() > 0) { throw new UserInputException(['suppliers.error_name_taken']); }
        if ($pib !== null) {
            $d = $this->pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE organization_id = ? AND pib = ?'); $d->execute([$orgId, $pib]);
            if ((int)$d->fetchColumn() > 0) { throw new UserInputException(['suppliers.error_pib_taken']); }
        }
        $id = UserAdmin::uuid();
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO suppliers (id, organization_id, name, pib, fulfilment_mode, phone, email, is_supplier, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,1,1,NOW(),NOW())")
                ->execute([$id, $orgId, $name, $pib, $mode, $phone === '' ? null : $phone, $email === '' ? null : $email]);
            $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?,?,?,?,?,?,NULL,?,?,?,NOW())')
                ->execute([UserAdmin::uuid(), $orgId, $actor, 'supplier.create', 'supplier', $id, json_encode(['name' => $name, 'pib' => $pib, 'mode' => $mode], JSON_UNESCAPED_UNICODE), $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return $id;
    }

    /** @throws UserInputException */
    public function update(string $orgId, string $id, string $name, ?string $pib, string $mode, bool $active): void
    {
        $name = trim($name); $pib = $pib === null ? null : trim($pib);
        if ($pib === '') { $pib = null; }
        $err = [];
        if ($name === '' || mb_strlen($name) > 190) { $err[] = 'suppliers.error_name'; }
        if ($pib !== null && !preg_match('/^\d{9}$/', $pib)) { $err[] = 'suppliers.error_pib'; }
        if (!in_array($mode, ['delivery', 'pickup'], true)) { $err[] = 'suppliers.error_mode'; }
        if ($err) { throw new UserInputException($err); }
        if ($this->find($orgId, $id) === null) { throw new UserInputException(['suppliers.error_not_found']); }
        if ($pib !== null) {
            $d = $this->pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE organization_id = ? AND pib = ? AND id <> ?'); $d->execute([$orgId, $pib, $id]);
            if ((int)$d->fetchColumn() > 0) { throw new UserInputException(['suppliers.error_pib_taken']); }
        }
        $this->pdo->prepare('UPDATE suppliers SET name = ?, pib = ?, fulfilment_mode = ?, is_active = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?')
            ->execute([$name, $pib, $mode, $active ? 1 : 0, $id, $orgId]);
    }

    /**
     * Move everything from $dropId to $keepId and deactivate $dropId.
     * @return array{links:int,links_dup:int,orders:int,needs:int}
     * @throws UserInputException
     */
    public function merge(string $orgId, ?string $actor, string $keepId, string $dropId): array
    {
        if ($keepId === $dropId) { throw new UserInputException(['suppliers.error_same']); }
        $keep = $this->find($orgId, $keepId); $drop = $this->find($orgId, $dropId);
        if ($keep === null || $drop === null) { throw new UserInputException(['suppliers.error_not_found']); }
        $done = $this->pdo->prepare('SELECT COUNT(*) FROM supplier_merges WHERE organization_id = ? AND merged_supplier_id = ?'); $done->execute([$orgId, $dropId]);
        if ((int)$done->fetchColumn() > 0 || !(int)$keep['is_active']) { throw new UserInputException(['suppliers.error_merged']); }
        $this->pdo->beginTransaction();
        try {
            $moved = ['links' => 0, 'links_dup' => 0, 'orders' => 0, 'needs' => 0];
            $links = $this->pdo->prepare('SELECT id, product_id FROM product_suppliers WHERE organization_id = ? AND supplier_id = ?'); $links->execute([$orgId, $dropId]);
            foreach ($links->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $ex = $this->pdo->prepare('SELECT id FROM product_suppliers WHERE organization_id = ? AND supplier_id = ? AND product_id = ?'); $ex->execute([$orgId, $keepId, $l['product_id']]);
                $target = $ex->fetchColumn();
                if ($target) { // keep already supplies this product: order lines follow the kept link, the duplicate link is switched off
                    $this->pdo->prepare('UPDATE purchase_order_items SET product_supplier_id = ? WHERE organization_id = ? AND product_supplier_id = ?')->execute([$target, $orgId, $l['id']]);
                    $this->pdo->prepare('UPDATE product_suppliers SET is_active = 0, is_preferred = 0, updated_at = NOW() WHERE id = ? AND organization_id = ?')->execute([$l['id'], $orgId]);
                    $moved['links_dup']++;
                } else {
                    $this->pdo->prepare('UPDATE product_suppliers SET supplier_id = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?')->execute([$keepId, $l['id'], $orgId]);
                    $moved['links']++;
                }
            }
            $u = $this->pdo->prepare('UPDATE purchase_orders SET supplier_id = ? WHERE organization_id = ? AND supplier_id = ?'); $u->execute([$keepId, $orgId, $dropId]); $moved['orders'] = $u->rowCount();
            $u = $this->pdo->prepare('UPDATE requisition_items SET selected_supplier_id = ? WHERE organization_id = ? AND selected_supplier_id = ?'); $u->execute([$keepId, $orgId, $dropId]); $moved['needs'] = $u->rowCount();
            // fill only what the kept supplier lacks
            $this->pdo->prepare("UPDATE suppliers k JOIN suppliers d ON d.id = ? AND d.organization_id = k.organization_id SET
                    k.phone = COALESCE(NULLIF(k.phone, ''), d.phone), k.email = COALESCE(NULLIF(k.email, ''), d.email),
                    k.contact_name = COALESCE(NULLIF(k.contact_name, ''), d.contact_name), k.updated_at = NOW()
                  WHERE k.id = ? AND k.organization_id = ?")->execute([$dropId, $keepId, $orgId]);
            $this->pdo->prepare('UPDATE suppliers SET is_active = 0, updated_at = NOW() WHERE id = ? AND organization_id = ?')->execute([$dropId, $orgId]);
            $this->pdo->prepare('INSERT INTO supplier_merges (id, organization_id, kept_supplier_id, merged_supplier_id, merged_name, moved, merged_by_membership_id, merged_at) VALUES (?,?,?,?,?,?,?,NOW())')
                ->execute([UserAdmin::uuid(), $orgId, $keepId, $dropId, $drop['name'], json_encode($moved), $actor]);
            $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, created_at) VALUES (?,?,?,?,?,?,?,?,NOW())')
                ->execute([UserAdmin::uuid(), $orgId, $actor, 'supplier.merge', 'supplier', $keepId, json_encode(['merged' => $drop['name'], 'merged_id' => $dropId], JSON_UNESCAPED_UNICODE), json_encode($moved)]);
            $this->pdo->commit();
            return $moved;
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /**
     * Apply the pairs confirmed by the owner (self::CONFIRMED). Idempotent: pairs already merged or not found are counted, not failed.
     * @return array{merged:int,skipped:int}
     */
    public function applyConfirmed(string $orgId, ?string $actor): array
    {
        $r = ['merged' => 0, 'skipped' => 0];
        foreach (self::CONFIRMED as [$dropName, $pib, $keepName]) {
            $d = $this->pdo->prepare('SELECT id FROM suppliers WHERE organization_id = ? AND is_active = 1 AND LOWER(name) = LOWER(?) AND pib IS NULL'); $d->execute([$orgId, $dropName]);
            $dropId = $d->fetchColumn();
            if ($pib !== null) { $k = $this->pdo->prepare('SELECT id FROM suppliers WHERE organization_id = ? AND is_active = 1 AND pib = ?'); $k->execute([$orgId, $pib]); }
            else { $k = $this->pdo->prepare('SELECT id FROM suppliers WHERE organization_id = ? AND is_active = 1 AND LOWER(name) = LOWER(?)'); $k->execute([$orgId, $keepName]); }
            $keepId = $k->fetchColumn();
            if (!$dropId || !$keepId) { $r['skipped']++; continue; }
            $this->merge($orgId, $actor, (string)$keepId, (string)$dropId); $r['merged']++;
        }
        return $r;
    }
}
