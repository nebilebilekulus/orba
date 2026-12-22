<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Receiving goods against a purchase order (docs/en/REQUISITIONS.md R-10, R-11, R-13, R-19).
 * Default action is "arrived as written"; only deviations are typed, with a mandatory note.
 * Ordered, received and requested quantities stay in their own tables and are never overwritten.
 */
final class Receiving
{
    private const EPS = 0.00005;
    private Needs $needs;

    public function __construct(private PDO $pdo)
    {
        class_exists(UserAdmin::class);
        class_exists(Expiry::class) || require_once __DIR__ . '/Expiry.php'; // also when a script loads classes by hand
        $this->needs = new Needs($pdo);
    }

    /**
     * Orders still waiting for goods that include needs of the given locations (null = all).
     * @return list<array<string,mixed>>
     */
    public function openOrders(string $orgId, ?array $locationIds): array
    {
        $st = $this->pdo->prepare("SELECT po.id, po.order_number, po.ordered_at, s.name AS supplier, s.fulfilment_mode AS mode FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id AND s.organization_id = po.organization_id
                                    WHERE po.organization_id = ? AND po.status = 'ordered' ORDER BY po.ordered_at, po.order_number");
        $st->execute([$orgId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $po) {
            $po['lines'] = $this->lines($orgId, $po['id']);
            $locs = $this->pdo->prepare('SELECT DISTINCT l.id, l.name FROM purchase_order_items poi JOIN purchase_order_allocations a ON a.purchase_order_item_id = poi.id
                                          JOIN requisition_items ri ON ri.id = a.requisition_item_id JOIN requisitions r ON r.id = ri.requisition_id JOIN locations l ON l.id = r.location_id
                                         WHERE poi.purchase_order_id = ? AND poi.organization_id = ? ORDER BY l.name');
            $locs->execute([$po['id'], $orgId]);
            $po['locations'] = $locs->fetchAll(PDO::FETCH_ASSOC);
            if ($locationIds !== null && array_intersect(array_column($po['locations'], 'id'), $locationIds) === []) { continue; }
            $out[] = $po;
        }
        return $out;
    }

    /** @return list<array{id:string,product:string,unit:string,ordered:string,got:string,remaining:string}> */
    public function lines(string $orgId, string $poId): array
    {
        $st = $this->pdo->prepare('SELECT poi.id, poi.product_id, p.name AS product, u.symbol AS unit, poi.quantity AS ordered,
                    COALESCE((SELECT SUM(di.received_quantity) FROM delivery_items di WHERE di.purchase_order_item_id = poi.id), 0) AS got,
                    COALESCE((SELECT pa.for_resale FROM product_attributes pa WHERE pa.product_id = poi.product_id AND pa.organization_id = poi.organization_id), 0) AS resale,
                    COALESCE((SELECT pa.has_expiry FROM product_attributes pa WHERE pa.product_id = poi.product_id AND pa.organization_id = poi.organization_id), 0) AS has_expiry
               FROM purchase_order_items poi JOIN products p ON p.id = poi.product_id JOIN units_of_measure u ON u.id = poi.unit_id
              WHERE poi.purchase_order_id = ? AND poi.organization_id = ? ORDER BY p.name');
        $st->execute([$poId, $orgId]);
        return array_map(static fn($r) => ['id' => $r['id'], 'product_id' => $r['product_id'], 'product' => $r['product'], 'unit' => $r['unit'], 'ordered' => (string)(float)$r['ordered'], 'got' => (string)(float)$r['got'],
            'remaining' => (string)max(0.0, round((float)$r['ordered'] - (float)$r['got'], 4)), 'resale' => (int)$r['resale'] === 1, 'has_expiry' => (int)$r['has_expiry'] === 1], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @param array<string,?string> $received purchase order item id => received quantity; empty or missing = as written (what is still owed)
     * @param array<string,?string> $notes    purchase order item id => note (mandatory when the quantity differs from what is owed)
     * @param list<string> $allowedLocations
     * @param array<string,array{dates?:list<string>,qtys?:list<string>}> $expiry purchase order item id => expiry rows, read for products flagged with a shelf life (batches are created; a missing date never blocks receiving)
     * @param list<array{file:string,bytes:int,width:int,height:int}> $photos already stored files (DeliveryPhotos::store); the caller discards them when the receipt is a duplicate or fails
     * @return array{delivery_id:string,closed:bool,duplicate:bool,photos:int}
     */
    public function receive(string $orgId, string $actor, string $poId, string $locationId, ?string $deliveryNumber, array $received, array $notes, bool $closeRemainder, array $allowedLocations, string $idemKey, array $photos = [], string $photoPolicy = 'off', bool $resaleConfirmed = false, array $expiry = []): array
    {
        if (!in_array($locationId, $allowedLocations, true)) { throw new UserInputException(['receiving.error_location']); }
        $fp = hash('sha256', $poId . '|' . $actor . '|' . $idemKey);
        $number = $deliveryNumber === null ? null : mb_substr(trim($deliveryNumber), 0, 100, 'UTF-8');
        $this->pdo->beginTransaction();
        try {
            $st = $this->pdo->prepare('SELECT status FROM purchase_orders WHERE id = ? AND organization_id = ? FOR UPDATE');
            $st->execute([$poId, $orgId]);
            $status = $st->fetchColumn();
            if ($status === false) { throw new UserInputException(['receiving.error_not_found']); }
            $dup = $this->pdo->prepare('SELECT id FROM deliveries WHERE organization_id = ? AND purchase_order_id = ? AND received_by_membership_id = ? AND idempotency_key = ?');
            $dup->execute([$orgId, $poId, $actor, $fp]);
            if (($d = $dup->fetchColumn()) !== false) { $this->pdo->rollBack(); return ['delivery_id' => $d, 'closed' => $status === 'received', 'duplicate' => true, 'photos' => 0]; }
            if ($status !== 'ordered') { throw new UserInputException(['receiving.error_state']); }
            if ($photoPolicy === 'required' && $photos === []) { throw new UserInputException(['receiving.error_photo_required']); }

            $plan = [];
            $any = false;
            foreach ($this->lines($orgId, $poId) as $l) {
                $owed = (float)$l['remaining'];
                if ($owed <= self::EPS) { continue; }
                $raw = trim((string)($received[$l['id']] ?? ''));
                $q = $owed;
                if ($raw !== '') {
                    $raw = str_replace(',', '.', $raw);
                    if (!preg_match('/^\d{1,9}(\.\d{1,4})?$/', $raw)) { throw new UserInputException(['receiving.error_quantity']); }
                    $q = (float)$raw;
                }
                $note = trim((string)($notes[$l['id']] ?? ''));
                if (abs($q - $owed) > self::EPS && $note === '') { throw new UserInputException(['receiving.error_note']); }
                $batches = ($l['has_expiry'] && $q > self::EPS) ? Expiry::parseRows((array)($expiry[$l['id']]['dates'] ?? []), (array)($expiry[$l['id']]['qtys'] ?? []), $q) : [];
                $plan[$l['id']] = ['q' => $q, 'note' => $note === '' ? null : mb_substr($note, 0, 500, 'UTF-8'), 'unit' => null, 'product_id' => $l['product_id'], 'batches' => $batches];
                $any = $any || $q > self::EPS;
            }
            if ($plan === []) { throw new UserInputException(['receiving.error_state']); }
            // R-10: goods for resale need an explicit extra confirmation when any of them arrives
            $resale = [];
            foreach ($this->lines($orgId, $poId) as $l) { if ($l['resale'] && isset($plan[$l['id']]) && $plan[$l['id']]['q'] > self::EPS) { $resale[] = $l['product']; } }
            if ($resale !== [] && !$resaleConfirmed) { throw new UserInputException(['receiving.error_resale']); }
            if (!$any && !$closeRemainder) { throw new UserInputException(['receiving.error_empty']); }

            $delId = UserAdmin::uuid();
            $this->pdo->prepare('INSERT INTO deliveries (id, organization_id, purchase_order_id, delivery_number, idempotency_key, request_fingerprint, received_at, received_at_location_id, received_by_membership_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, NOW())')
                ->execute([$delId, $orgId, $poId, $number === '' ? null : $number, $fp, $fp, $locationId, $actor]);
            (new DeliveryPhotos($this->pdo, ''))->attach($orgId, $delId, $actor, $photos);
            if ($resale !== []) {
                $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, created_at) VALUES (?,?,?,?,?,?,NULL,?,NOW())')
                    ->execute([UserAdmin::uuid(), $orgId, $actor, 'delivery.resale_confirmed', 'delivery', $delId, json_encode(['products' => $resale], JSON_UNESCAPED_UNICODE)]);
            }
            $unitOf = $this->pdo->prepare('SELECT unit_id FROM purchase_order_items WHERE id = ?');
            $expiryService = new Expiry($this->pdo);
            $insDi = $this->pdo->prepare('INSERT INTO delivery_items (id, organization_id, delivery_id, purchase_order_item_id, received_quantity, unit_id, discrepancy_note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
            $allocs = $this->pdo->prepare('SELECT a.id, a.requisition_item_id, a.allocated_quantity, ri.status, ri.product_id, r.location_id,
                        COALESCE((SELECT SUM(da.allocated_received_quantity) FROM delivery_allocations da WHERE da.requisition_item_id = a.requisition_item_id), 0) AS got
                   FROM purchase_order_allocations a JOIN requisition_items ri ON ri.id = a.requisition_item_id JOIN requisitions r ON r.id = ri.requisition_id
                  WHERE a.purchase_order_item_id = ? AND a.organization_id = ? ORDER BY a.created_at, a.id FOR UPDATE');
            $insDa = $this->pdo->prepare('INSERT INTO delivery_allocations (id, organization_id, delivery_item_id, requisition_item_id, allocated_received_quantity, destination_location_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
            $setStatus = $this->pdo->prepare('UPDATE requisition_items SET status = ?, updated_at = NOW() WHERE id = ?');
            $allClosed = true;
            foreach ($plan as $poiId => $p) {
                $unitOf->execute([$poiId]);
                $diId = UserAdmin::uuid();
                $unitId = $unitOf->fetchColumn();
                $insDi->execute([$diId, $orgId, $delId, $poiId, number_format($p['q'], 4, '.', ''), $unitId, $p['note']]);
                if ($p['batches'] !== []) { $expiryService->createBatches($orgId, $actor, $diId, $p['product_id'], $locationId, (string)$unitId, $p['batches']); }
                $left = $p['q'];
                $allocs->execute([$poiId, $orgId]);
                foreach ($allocs->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    if (!in_array($a['status'], ['ordered_pending_delivery', 'partially_delivered'], true)) { continue; } // cancelled or already closed: leave alone
                    $room = round((float)$a['allocated_quantity'] - (float)$a['got'], 4);
                    $take = max(0.0, min($left, $room));
                    if ($take > self::EPS) {
                        $insDa->execute([UserAdmin::uuid(), $orgId, $diId, $a['requisition_item_id'], number_format($take, 4, '.', ''), $a['location_id']]);
                        $left = round($left - $take, 4);
                    }
                    $now = round((float)$a['got'] + $take, 4);
                    $full = $now + self::EPS >= (float)$a['allocated_quantity'];
                    if ($full) {
                        $setStatus->execute(['delivered', $a['requisition_item_id']]);
                        $this->needs->history($orgId, $a['requisition_item_id'], $a['status'], 'delivered', 'received', $number, $actor);
                        $this->needs->releaseLock($orgId, $a['location_id'], $a['product_id']);
                    } elseif ($closeRemainder) {
                        $to = $now > self::EPS ? 'delivered' : 'cancelled'; // what arrived is kept; the rest is closed with a reason (R-10)
                        $setStatus->execute([$to, $a['requisition_item_id']]);
                        $this->needs->history($orgId, $a['requisition_item_id'], $a['status'], $to, 'short_delivery', $p['note'], $actor);
                        $this->needs->releaseLock($orgId, $a['location_id'], $a['product_id']);
                    } else {
                        $allClosed = false;
                        if ($take > self::EPS && $a['status'] !== 'partially_delivered') {
                            $setStatus->execute(['partially_delivered', $a['requisition_item_id']]);
                            $this->needs->history($orgId, $a['requisition_item_id'], $a['status'], 'partially_delivered', 'received', $number, $actor);
                        }
                    }
                }
            }
            $closed = $allClosed || $closeRemainder;
            if ($closed) { $this->pdo->prepare("UPDATE purchase_orders SET status = 'received', updated_at = NOW() WHERE id = ?")->execute([$poId]); }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return ['delivery_id' => $delId, 'closed' => $closed, 'duplicate' => false, 'photos' => count($photos)];
    }
}
