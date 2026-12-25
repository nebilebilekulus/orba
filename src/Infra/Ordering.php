<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Procurement worklist and "Order" (docs/en/REQUISITIONS.md R-06..R-08, R-11, R-12).
 * Everything that waits to be ordered is shown at once, grouped by supplier; "Order" turns one supplier group into one purchase order.
 */
final class Ordering
{
    public const MAX_ITEMS = 200;
    private Needs $needs;

    public function __construct(private PDO $pdo)
    {
        class_exists(UserAdmin::class);
        class_exists(ItemNotes::class) || require_once __DIR__ . '/ItemNotes.php';
        $this->needs = new Needs($pdo);
    }

    /** Number of needs waiting to be ordered (not on hold) in the given locations (null = all): the menu badge. */
    public function count(string $orgId, ?array $locationIds): int
    {
        $sql = "SELECT COUNT(*) FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                 WHERE ri.organization_id = ? AND ri.status = 'requested' AND ri.hold_reason_code IS NULL";
        $args = [$orgId];
        if ($locationIds !== null) {
            if ($locationIds === []) { return 0; }
            $sql .= ' AND r.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')'; $args = array_merge($args, $locationIds);
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return (int)$st->fetchColumn();
    }

    /**
     * R-07: groups by effective supplier. Effective supplier = chosen on the need, else the preferred active link, else the only active link, else none.
     * @return array{groups:list<array<string,mixed>>,held:list<array<string,mixed>>}
     */
    public function worklist(string $orgId, ?array $locationIds): array
    {
        $sql = "SELECT ri.id AS item_id, ri.product_id, ri.unit_id, ri.requested_quantity AS qty, ri.selected_supplier_id, ri.hold_reason_code, ri.hold_note, ri.note, ri.stock_level, r.location_id, pa.minimum_stock, pa.standard_quantity, r.requested_at,
                       p.name AS product, p.base_unit_id, u.symbol AS unit, l.name AS location, us.full_name AS requester
                  FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                  JOIN products p ON p.id = ri.product_id JOIN units_of_measure u ON u.id = ri.unit_id JOIN locations l ON l.id = r.location_id
                  JOIN memberships m ON m.id = r.requested_by_membership_id JOIN users us ON us.id = m.user_id
                  LEFT JOIN product_attributes pa ON pa.product_id = ri.product_id AND pa.organization_id = ri.organization_id
                 WHERE ri.organization_id = ? AND ri.status = 'requested'";
        $args = [$orgId];
        if ($locationIds !== null) {
            if ($locationIds === []) { return ['groups' => [], 'held' => []]; }
            $sql .= ' AND r.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')'; $args = array_merge($args, $locationIds);
        }
        $sql .= ' ORDER BY p.name, r.requested_at';
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) { return ['groups' => [], 'held' => []]; }

        $pids = array_values(array_unique(array_column($rows, 'product_id')));
        $in = implode(',', array_fill(0, count($pids), '?'));
        $st = $this->pdo->prepare("SELECT ps.product_id, s.id AS supplier_id, s.name, s.fulfilment_mode, ps.is_preferred FROM product_suppliers ps JOIN suppliers s ON s.id = ps.supplier_id AND s.organization_id = ps.organization_id
                                    WHERE ps.organization_id = ? AND ps.is_active = 1 AND s.is_active = 1 AND ps.product_id IN ($in) ORDER BY ps.is_preferred DESC, s.name");
        $st->execute(array_merge([$orgId], $pids));
        $links = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) { $links[$l['product_id']][] = ['id' => $l['supplier_id'], 'name' => $l['name'], 'mode' => $l['fulfilment_mode'], 'preferred' => (int)$l['is_preferred']]; }
        $sup = $this->pdo->prepare('SELECT id, name, fulfilment_mode, email, phone, order_days, order_cutoff, lead_days_min, lead_days_max, min_order_value, order_channel FROM suppliers WHERE organization_id = ? AND is_active = 1');
        $sup->execute([$orgId]);
        $suppliers = [];
        foreach ($sup->fetchAll(PDO::FETCH_ASSOC) as $s) { $suppliers[$s['id']] = $s; }

        $notes = (new ItemNotes($this->pdo))->forItems($orgId, array_column($rows, 'item_id'));
        $groups = []; $held = [];
        foreach ($rows as $r) {
            if ($r['hold_reason_code'] !== null) { $held[] = $r; continue; }
            $ch = $links[$r['product_id']] ?? [];
            $sid = null;
            if ($r['selected_supplier_id'] !== null && isset($suppliers[$r['selected_supplier_id']])) { $sid = $r['selected_supplier_id']; }
            elseif ($ch !== [] && $ch[0]['preferred'] === 1) { $sid = $ch[0]['id']; }
            elseif (count($ch) === 1) { $sid = $ch[0]['id']; }
            $key = $sid ?? '';
            $groups[$key] ??= ['supplier' => $sid === null ? null : ['id' => $sid, 'name' => $suppliers[$sid]['name'], 'mode' => $suppliers[$sid]['fulfilment_mode'], 'email' => $suppliers[$sid]['email'], 'phone' => $suppliers[$sid]['phone'], 'order_days' => $suppliers[$sid]['order_days'], 'order_cutoff' => $suppliers[$sid]['order_cutoff'],
                'lead_min' => $suppliers[$sid]['lead_days_min'], 'lead_max' => $suppliers[$sid]['lead_days_max'], 'min_order_value' => $suppliers[$sid]['min_order_value'], 'channel' => $suppliers[$sid]['order_channel']], 'products' => []];
            $p =& $groups[$key]['products'][$r['product_id'] . '|' . $r['unit_id']]; // one row per product and unit: a corrected unit must not be summed with another
            $p ??= ['product_id' => $r['product_id'], 'name' => $r['product'], 'unit' => $r['unit'], 'lines' => [], 'total' => 0.0, 'missing' => 0, 'choices' => $ch];
            $p['lines'][] = ['item_id' => $r['item_id'], 'location_id' => $r['location_id'], 'location' => $r['location'], 'requester' => $r['requester'], 'at' => $r['requested_at'], 'qty' => $r['qty'], 'note' => $r['note'], 'notes' => $notes[$r['item_id']] ?? [], 'unit' => $r['unit'], 'level' => $r['stock_level'], 'expected' => Needs::expected($r['minimum_stock'], $r['standard_quantity'], $r['stock_level'])];
            $p['minimum'] = $r['minimum_stock']; $p['standard'] = $r['standard_quantity'];
            if ($r['qty'] === null) { $p['missing']++; } else { $p['total'] += (float)$r['qty']; }
            unset($p);
        }
        uksort($groups, static fn($a, $b) => $a === '' ? -1 : ($b === '' ? 1 : strcasecmp($groups[$a]['supplier']['name'], $groups[$b]['supplier']['name']))); // "No supplier" always first
        foreach ($groups as &$g) { $g['products'] = array_values($g['products']); $g += self::byLocation($g['products']); } unset($g);
        return ['groups' => array_values($groups), 'held' => $held];
    }

    /**
     * v25: the same lines seen per location (one block per location, each becomes its own order) and as a read-aloud summary for a phone call
     * ("Milk 10 = 6 Zvezdara + 4 Voždovac"). Pure regrouping of $products; nothing is read from the database here.
     * @return array{locations:list<array<string,mixed>>,call:list<array<string,mixed>>}
     */
    public static function byLocation(array $products): array
    {
        $locs = []; $call = [];
        foreach ($products as $p) {
            $row = ['name' => $p['name'], 'unit' => $p['unit'], 'total' => $p['total'], 'parts' => []];
            foreach ($p['lines'] as $l) {
                $id = (string)$l['location_id'];
                $locs[$id] ??= ['id' => $id, 'name' => $l['location'], 'lines' => []];
                $locs[$id]['lines'][] = $l + ['product_id' => $p['product_id'], 'product' => $p['name'], 'choices' => $p['choices'], 'minimum' => $p['minimum'] ?? null, 'standard' => $p['standard'] ?? null];
                $row['parts'][$l['location']] = ($row['parts'][$l['location']] ?? 0.0) + (float)($l['qty'] ?? 0);
            }
            $call[] = $row;
        }
        uasort($locs, static fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return ['locations' => array_values($locs), 'call' => $call];
    }

    /** Keeps only the needs (id => quantity) requested by one of the given locations. */
    public function onlyLocation(string $orgId, array $quantities, string|array $locationIds): array
    {
        $locationIds = (array)$locationIds;
        if ($quantities === [] || $locationIds === []) { return []; }
        $ids = array_map('strval', array_keys($quantities));
        $st = $this->pdo->prepare('SELECT ri.id FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                                    WHERE ri.organization_id = ? AND r.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ') AND ri.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute(array_merge([$orgId], array_values($locationIds), $ids));
        return array_intersect_key($quantities, array_flip($st->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** R-06: choose the supplier of some needs. A supplier outside the product's links is allowed; $createLink adds the link (the one explicit write to the catalogue, R-18). */
    public function assignSupplier(string $orgId, string $actor, array $itemIds, string $supplierId, bool $createLink): int
    {
        $itemIds = array_values(array_unique(array_map('strval', $itemIds)));
        if ($itemIds === [] || count($itemIds) > self::MAX_ITEMS) { throw new UserInputException(['ordering.error_empty']); }
        $this->pdo->beginTransaction();
        try {
            $sup = $this->pdo->prepare('SELECT name FROM suppliers WHERE id = ? AND organization_id = ? AND is_active = 1');
            $sup->execute([$supplierId, $orgId]);
            $name = $sup->fetchColumn();
            if ($name === false) { throw new UserInputException(['ordering.error_supplier']); }
            $in = implode(',', array_fill(0, count($itemIds), '?'));
            $st = $this->pdo->prepare("SELECT id, status, product_id, unit_id, hold_reason_code FROM requisition_items WHERE organization_id = ? AND id IN ($in) FOR UPDATE");
            $st->execute(array_merge([$orgId], $itemIds));
            $items = $st->fetchAll(PDO::FETCH_ASSOC);
            if (count($items) !== count($itemIds)) { throw new UserInputException(['ordering.error_changed']); }
            $upd = $this->pdo->prepare('UPDATE requisition_items SET selected_supplier_id = ?, updated_at = NOW() WHERE id = ?');
            foreach ($items as $it) {
                if ($it['status'] !== 'requested') { throw new UserInputException(['ordering.error_changed']); }
                $upd->execute([$supplierId, $it['id']]);
                $this->needs->history($orgId, $it['id'], 'requested', 'requested', 'supplier_selected', (string)$name, $actor);
                if ($createLink) { $this->link($orgId, $it['product_id'], $supplierId); }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
        return count($items);
    }

    public const CHANNELS = ['phone', 'email', 'in_person', 'viber', 'whatsapp', 'portal', 'other'];

    /**
     * R-08 / v25: purchase orders for one supplier from the chosen needs, in one transaction.
     * Normally one order per requesting location (each location has its own account and delivery). With $deliveryLocationId
     * everything goes into a single order delivered to that location (the supplier delivers all to one place; sharing out is done by internal delivery notes).
     * Needs that changed meanwhile (ordered by someone else, cancelled, put on hold) make the whole call fail, so a double click cannot order twice.
     * @param array<string,string> $quantities need id => ordered quantity (every need must have one)
     * @return array{id:string,number:string,items:int,orders:list<array{id:string,number:string,location_id:?string,items:int}>} id / number = the first order
     */
    public function placeOrder(string $orgId, string $actor, string $supplierId, array $quantities, ?string $channel = null, ?string $deliveryLocationId = null): array
    {
        if ($quantities === [] || count($quantities) > self::MAX_ITEMS) { throw new UserInputException(['ordering.error_empty']); }
        if ($channel !== null && $channel !== '' && !in_array($channel, self::CHANNELS, true)) { throw new UserInputException(['ordering.error_channel']); }
        $channel = $channel === '' ? null : $channel;
        $qty = [];
        foreach ($quantities as $id => $q) { $qty[(string)$id] = Needs::quantity($q, true); }
        $made = [];
        $this->pdo->beginTransaction();
        try {
            $sup = $this->pdo->prepare('SELECT currency FROM suppliers WHERE id = ? AND organization_id = ? AND is_active = 1');
            $sup->execute([$supplierId, $orgId]);
            $currency = $sup->fetchColumn();
            if ($currency === false) { throw new UserInputException(['ordering.error_supplier']); }
            if ($deliveryLocationId !== null && $deliveryLocationId !== '') {
                $ck = $this->pdo->prepare('SELECT COUNT(*) FROM locations WHERE id = ? AND organization_id = ?');
                $ck->execute([$deliveryLocationId, $orgId]);
                if ((int)$ck->fetchColumn() !== 1) { throw new UserInputException(['ordering.error_location']); }
            } else { $deliveryLocationId = null; }
            $ids = array_keys($qty);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $this->pdo->prepare("SELECT ri.id, ri.status, ri.product_id, ri.unit_id, ri.hold_reason_code, r.location_id FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                                        WHERE ri.organization_id = ? AND ri.id IN ($in) FOR UPDATE");
            $st->execute(array_merge([$orgId], $ids));
            $items = $st->fetchAll(PDO::FETCH_ASSOC);
            if (count($items) !== count($ids)) { throw new UserInputException(['ordering.error_changed']); }
            foreach ($items as $it) { if ($it['status'] !== 'requested' || $it['hold_reason_code'] !== null) { throw new UserInputException(['ordering.error_changed']); } }

            $byLoc = [];
            foreach ($items as $it) { $byLoc[$deliveryLocationId ?? (string)$it['location_id']][] = $it; }
            ksort($byLoc);
            $link = $this->pdo->prepare('SELECT id FROM product_suppliers WHERE organization_id = ? AND product_id = ? AND supplier_id = ? AND is_active = 1 LIMIT 1');
            $insPoi = $this->pdo->prepare('INSERT INTO purchase_order_items (id, organization_id, purchase_order_id, product_id, product_supplier_id, quantity, unit_id, unit_price, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NOW())');
            $alloc = $this->pdo->prepare('INSERT INTO purchase_order_allocations (id, organization_id, purchase_order_item_id, requisition_item_id, allocated_quantity, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $upd = $this->pdo->prepare("UPDATE requisition_items SET status = 'ordered_pending_delivery', selected_supplier_id = ?, updated_at = NOW() WHERE id = ?");
            foreach ($byLoc as $loc => $group) {
                $poId = UserAdmin::uuid();
                $number = 'PO-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $this->pdo->prepare("INSERT INTO purchase_orders (id, organization_id, supplier_id, order_number, status, created_by_membership_id, ordered_at, currency, location_id, delivery_location_id, channel, created_at, updated_at) VALUES (?, ?, ?, ?, 'ordered', ?, NOW(), ?, ?, ?, ?, NOW(), NOW())")
                    ->execute([$poId, $orgId, $supplierId, $number, $actor, $currency, $loc === '' ? null : $loc, $deliveryLocationId, $channel]);
                $poi = []; $totals = []; // "product|unit" => purchase_order_item id / quantity
                foreach ($group as $it) { $k = $it['product_id'] . '|' . $it['unit_id']; $totals[$k] = ($totals[$k] ?? 0.0) + (float)$qty[$it['id']]; }
                foreach ($totals as $k => $sum) {
                    [$pid, $uid] = explode('|', $k);
                    $link->execute([$orgId, $pid, $supplierId]);
                    $linkId = $link->fetchColumn();
                    $poi[$k] = UserAdmin::uuid();
                    $insPoi->execute([$poi[$k], $orgId, $poId, $pid, $linkId === false ? null : $linkId, number_format($sum, 4, '.', ''), $uid]);
                }
                foreach ($group as $it) {
                    $alloc->execute([UserAdmin::uuid(), $orgId, $poi[$it['product_id'] . '|' . $it['unit_id']], $it['id'], $qty[$it['id']]]);
                    $upd->execute([$supplierId, $it['id']]);
                    $this->needs->history($orgId, $it['id'], 'requested', 'ordered_pending_delivery', 'ordered', $number, $actor);
                }
                $made[] = ['id' => $poId, 'number' => $number, 'location_id' => $loc === '' ? null : $loc, 'items' => count($group)];
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
        return ['id' => $made[0]['id'], 'number' => $made[0]['number'], 'items' => count($items), 'orders' => $made];
    }

    /**
     * IN-04: the procurement side corrects the quantity and/or unit of a need that still waits to be ordered (e.g. "1 g" of a 500 g pack becomes "1 kom").
     * The change is written to the status history and as an automatic note, so the trail shows who changed what.
     */
    public function correct(string $orgId, string $actor, string $itemId, string $quantity, string $unitId): void
    {
        $qty = Needs::quantity($quantity, true);
        $this->pdo->beginTransaction();
        try {
            $st = $this->pdo->prepare("SELECT ri.status, ri.requested_quantity, ri.unit_id, u.symbol FROM requisition_items ri JOIN units_of_measure u ON u.id = ri.unit_id WHERE ri.id = ? AND ri.organization_id = ? FOR UPDATE");
            $st->execute([$itemId, $orgId]);
            $it = $st->fetch(PDO::FETCH_ASSOC);
            if ($it === false || $it['status'] !== 'requested') { throw new UserInputException(['ordering.error_changed']); }
            $un = $this->pdo->prepare('SELECT symbol FROM units_of_measure WHERE id = ?');
            $un->execute([$unitId]);
            $newSym = $un->fetchColumn();
            if ($newSym === false) { throw new UserInputException(['ordering.error_unit']); }
            $old = ($it['requested_quantity'] === null ? '–' : (string)(float)$it['requested_quantity']) . ' ' . $it['symbol'];
            $new = (string)(float)$qty . ' ' . $newSym;
            if ($old !== $new) {
                $this->pdo->prepare('UPDATE requisition_items SET requested_quantity = ?, unit_id = ?, updated_at = NOW() WHERE id = ?')->execute([$qty, $unitId, $itemId]);
                $text = $old . ' → ' . $new;
                $this->needs->history($orgId, $itemId, 'requested', 'requested', 'corrected', $text, $actor);
                (new ItemNotes($this->pdo))->add($orgId, $actor, $itemId, $text, false, 'correction');
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    private function link(string $orgId, string $productId, string $supplierId): void
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM product_suppliers WHERE organization_id = ? AND product_id = ? AND supplier_id = ?');
        $st->execute([$orgId, $productId, $supplierId]);
        if ((int)$st->fetchColumn() > 0) { return; }
        $unit = $this->pdo->prepare('SELECT base_unit_id FROM products WHERE id = ? AND organization_id = ?');
        $unit->execute([$productId, $orgId]);
        $uid = $unit->fetchColumn();
        if ($uid === false) { return; }
        $this->pdo->prepare('INSERT INTO product_suppliers (id, organization_id, product_id, supplier_id, order_unit_id, units_per_order_unit, is_preferred, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, 0, 1, NOW(), NOW())')
            ->execute([UserAdmin::uuid(), $orgId, $productId, $supplierId, $uid]);
    }
}
