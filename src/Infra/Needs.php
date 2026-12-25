<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Needs (requisition items) from the worker's side: create, add quantity, cancel, hold (docs/en/REQUISITIONS.md R-01..R-04, R-11..R-14).
 * Every transition writes requisition_status_history in the same transaction. Product catalogue is only read (R-18).
 */
final class Needs
{
    public const OPEN = ['requested', 'awaiting_approval', 'ordered_pending_delivery', 'partially_delivered'];
    public const HOLD_REASONS = ['no_supplier', 'price_check', 'supplier_out_of_stock', 'awaiting_info', 'other'];
    public const MAX_LINES = 50;

    public function __construct(private PDO $pdo)
    {
        class_exists(UserAdmin::class); // loads UserAdmin.php (UserInputException, uuid())
    }

    /** R-02: role over location over organisation; with several roles "quantity" wins; default "quantity". */
    public function modeFor(string $orgId, string $membershipId, ?string $locationId): string
    {
        $st = $this->pdo->prepare('SELECT scope_type, scope_id, mode FROM requisition_modes WHERE organization_id = ?');
        $st->execute([$orgId]);
        $set = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $set[$r['scope_type']][$r['scope_id']] = $r['mode']; }
        $roles = $this->pdo->prepare('SELECT role_id FROM membership_roles WHERE membership_id = ? AND organization_id = ?');
        $roles->execute([$membershipId, $orgId]);
        $byRole = [];
        foreach ($roles->fetchAll(PDO::FETCH_COLUMN) as $rid) { if (isset($set['role'][$rid])) { $byRole[] = $set['role'][$rid]; } }
        if ($byRole !== []) { return in_array('quantity', $byRole, true) ? 'quantity' : 'simple'; }
        if ($locationId !== null && isset($set['location'][$locationId])) { return $set['location'][$locationId]; }
        return $set['org'][''] ?? 'quantity';
    }

    /** @return array<string,array<string,mixed>> product_id => the open need that already exists at that location */
    public function existing(string $orgId, string $locationId, array $productIds): array
    {
        if ($productIds === []) { return []; }
        $in = implode(',', array_fill(0, count($productIds), '?'));
        $open = "'" . implode("','", self::OPEN) . "'";
        $st = $this->pdo->prepare("SELECT ri.product_id, ri.id AS item_id, ri.status, ri.requested_quantity, r.requested_at, u.full_name AS requester, r.requested_by_membership_id
                FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                JOIN memberships m ON m.id = r.requested_by_membership_id JOIN users u ON u.id = m.user_id
               WHERE ri.organization_id = ? AND r.location_id = ? AND ri.status IN ($open) AND ri.product_id IN ($in) ORDER BY r.requested_at");
        $st->execute(array_merge([$orgId, $locationId], $productIds));
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $out[$r['product_id']] ??= $r; }
        return $out;
    }

    /**
     * @param list<array{product_id:string,quantity?:?string,note?:?string,level?:?string}> $lines
     * @param list<string> $allowedLocations
     * @return array{requisition_id:?string,request_number:?string,created:list<array{item_id:string,product_id:string}>,conflicts:array<string,array<string,mixed>>}
     */
    public function create(string $orgId, string $actor, string $locationId, array $lines, bool $quantityRequired, array $allowedLocations, string $ip = '', string $ua = '', ?array $visibleProducts = null, ?callable $decideStatus = null): array
    {
        if (!in_array($locationId, $allowedLocations, true)) { throw new UserInputException(['needs.error_location']); }
        $clean = [];
        foreach ($lines as $l) {
            $pid = (string)($l['product_id'] ?? '');
            if ($pid === '' || isset($clean[$pid])) { continue; } // the same product twice in one submission counts once
            $lvl = (string)($l['level'] ?? '');
            if ($lvl !== '' && !in_array($lvl, ['low', 'out'], true)) { throw new UserInputException(['needs.error_level']); }
            $clean[$pid] = ['quantity' => self::quantity($l['quantity'] ?? null, $quantityRequired), 'note' => self::note($l['note'] ?? null), 'level' => $lvl === '' ? null : $lvl];
        }
        if ($clean === []) { throw new UserInputException(['needs.error_empty']); }
        if (count($clean) > self::MAX_LINES) { throw new UserInputException(['needs.error_too_many']); }
        // R-05: a restricted member cannot request products outside their roles' catalogue, whatever the browser sends
        if ($visibleProducts !== null && array_diff(array_keys($clean), $visibleProducts) !== []) { throw new UserInputException(['needs.error_product']); }

        $in = implode(',', array_fill(0, count($clean), '?'));
        $st = $this->pdo->prepare("SELECT id, base_unit_id FROM products WHERE organization_id = ? AND is_active = 1 AND id IN ($in)");
        $st->execute(array_merge([$orgId], array_keys($clean)));
        $units = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($units) !== count($clean)) { throw new UserInputException(['needs.error_product']); }

        $conflicts = $this->existing($orgId, $locationId, array_keys($clean));
        $todo = array_diff_key($clean, $conflicts);
        if ($todo === []) { return ['requisition_id' => null, 'request_number' => null, 'created' => [], 'conflicts' => $conflicts]; }

        // R-09: the caller decides from the lines that are really created (duplicates of open needs are not); 'requested' or 'awaiting_approval'
        $initialStatus = $decideStatus === null ? 'requested' : $decideStatus(array_map(static fn($l) => $l['quantity'], $todo));
        if (!in_array($initialStatus, ['requested', 'awaiting_approval'], true)) { throw new \InvalidArgumentException('initial status'); }
        $reqId = UserAdmin::uuid();
        $number = 'REQ-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $created = [];
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO requisitions (id, organization_id, location_id, requested_by_membership_id, request_number, requested_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW(), NOW())')
                ->execute([$reqId, $orgId, $locationId, $actor, $number]);
            $ins = $this->pdo->prepare("INSERT INTO requisition_items (id, organization_id, requisition_id, product_id, requested_quantity, unit_id, status, note, stock_level, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $lock = $this->pdo->prepare('INSERT IGNORE INTO requisition_demand_locks (organization_id, location_id, product_id, created_at) VALUES (?, ?, ?, NOW())');
            foreach ($todo as $pid => $l) {
                $iid = UserAdmin::uuid();
                $ins->execute([$iid, $orgId, $reqId, $pid, $l['quantity'], $units[$pid], $initialStatus, $l['note'], $l['level']]);
                $lock->execute([$orgId, $locationId, $pid]);
                $this->history($orgId, $iid, null, $initialStatus, 'created', null, $actor);
                $created[] = ['item_id' => $iid, 'product_id' => $pid];
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
        return ['requisition_id' => $reqId, 'request_number' => $number, 'created' => $created, 'conflicts' => $conflicts, 'status' => $initialStatus];
    }

    /** R-01 "add quantity": only while the need is still "requested"; the requester or someone who manages needs. R-11: an adjustment row, nothing is overwritten silently. */
    public function addQuantity(string $orgId, string $actor, string $itemId, string $increment, bool $canManage): void
    {
        $inc = self::quantity($increment, true);
        $this->pdo->beginTransaction();
        try {
            $it = $this->lock($orgId, $itemId);
            if ($it['status'] !== 'requested') { throw new UserInputException(['needs.error_state']); }
            if (!$canManage && $it['requested_by_membership_id'] !== $actor) { throw new UserInputException(['needs.error_not_yours']); }
            $prev = $it['requested_quantity'] === null ? '0' : (string)$it['requested_quantity'];
            $res = number_format(round((float)$prev + (float)$inc, 4), 4, '.', ''); // no bcmath dependency; 9 digits + 4 decimals fit a double exactly enough
            $this->pdo->prepare('UPDATE requisition_items SET requested_quantity = ?, updated_at = NOW() WHERE id = ?')->execute([$res, $itemId]);
            $this->pdo->prepare("INSERT INTO requisition_quantity_adjustments (id, organization_id, requisition_item_id, requested_by_membership_id, approved_by_membership_id, previous_quantity, increment_quantity, resulting_quantity, status, reason, created_at, approved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved', 'added while still requested', NOW(), NOW())")
                ->execute([UserAdmin::uuid(), $orgId, $itemId, $actor, $actor, $prev, $inc, $res]);
            $this->history($orgId, $itemId, 'requested', 'requested', 'quantity_added', $inc, $actor);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** R-14: the requester cancels their own need while it has not been ordered; someone who manages needs can cancel any such need. */
    /**
     * R-14: the requester cancels their own need while it is requested / awaiting approval; location managers may cancel those too.
     * After ordering (status ordered_pending_delivery, nothing received yet) only procurement ($procurement) may cancel, and only with a reason.
     * The purchase order stays as it was sent; goods that still arrive for a cancelled need are received without an allocation.
     */
    public function cancel(string $orgId, string $actor, string $itemId, ?string $reason, bool $canManage, bool $procurement = false): void
    {
        $this->pdo->beginTransaction();
        try {
            $it = $this->lock($orgId, $itemId);
            $after = $it['status'] === 'ordered_pending_delivery';
            if ($after) {
                if (!$procurement) { throw new UserInputException(['needs.error_state']); }
                if (self::note($reason) === null) { throw new UserInputException(['needs.error_reason']); }
                $got = $this->pdo->prepare('SELECT COUNT(*) FROM delivery_allocations WHERE requisition_item_id = ?');
                $got->execute([$itemId]);
                if ((int)$got->fetchColumn() > 0) { throw new UserInputException(['needs.error_state']); }
            } elseif (!in_array($it['status'], ['requested', 'awaiting_approval'], true)) { throw new UserInputException(['needs.error_state']); }
            elseif (!$canManage && $it['requested_by_membership_id'] !== $actor) { throw new UserInputException(['needs.error_not_yours']); }
            $this->pdo->prepare("UPDATE requisition_items SET status = 'cancelled', hold_reason_code = NULL, hold_note = NULL, updated_at = NOW() WHERE id = ?")->execute([$itemId]);
            $this->history($orgId, $itemId, $it['status'], 'cancelled', $after ? 'cancelled_after_order' : 'cancelled', self::note($reason), $actor);
            $this->releaseLock($orgId, $it['location_id'], $it['product_id']);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** R-17: put a need on hold (a flag, not a status) or release it (reason null). */
    public function hold(string $orgId, string $actor, string $itemId, ?string $reasonCode, ?string $note): void
    {
        if ($reasonCode !== null && !in_array($reasonCode, self::HOLD_REASONS, true)) { throw new UserInputException(['needs.error_hold_reason']); }
        $this->pdo->beginTransaction();
        try {
            $it = $this->lock($orgId, $itemId);
            if ($it['status'] !== 'requested') { throw new UserInputException(['needs.error_state']); }
            $this->pdo->prepare('UPDATE requisition_items SET hold_reason_code = ?, hold_note = ?, updated_at = NOW() WHERE id = ?')->execute([$reasonCode, $reasonCode === null ? null : self::note($note), $itemId]);
            $this->history($orgId, $itemId, 'requested', 'requested', $reasonCode === null ? 'hold_released' : 'hold:' . $reasonCode, self::note($note), $actor);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /**
     * @param ?list<string> $locationIds restrict to these locations (null = all); $onlyMembership restricts to one requester
     * @return list<array<string,mixed>>
     */
    public function list(string $orgId, ?array $locationIds, ?string $onlyMembership, int $limit = 60, ?array $visibleProducts = null, ?array $statuses = null): array
    {
        $sql = 'SELECT ri.id, ri.status, ri.requested_quantity AS quantity, ri.hold_reason_code, ri.note, ri.stock_level, r.request_number, r.requested_at, r.requested_by_membership_id,
                       p.id AS product_id, p.name AS product, u.symbol AS unit, l.id AS location_id, l.name AS location, us.full_name AS requester
                  FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                  JOIN products p ON p.id = ri.product_id JOIN units_of_measure u ON u.id = ri.unit_id JOIN locations l ON l.id = r.location_id
                  JOIN memberships m ON m.id = r.requested_by_membership_id JOIN users us ON us.id = m.user_id WHERE ri.organization_id = ?';
        $args = [$orgId];
        if ($onlyMembership !== null) { $sql .= ' AND r.requested_by_membership_id = ?'; $args[] = $onlyMembership; }
        if ($locationIds !== null) {
            if ($locationIds === []) { return []; }
            $sql .= ' AND r.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')'; $args = array_merge($args, $locationIds);
        }
        if ($visibleProducts !== null) {
            if ($visibleProducts === []) { return []; }
            $sql .= ' AND ri.product_id IN (' . implode(',', array_fill(0, count($visibleProducts), '?')) . ')'; $args = array_merge($args, $visibleProducts);
        }
        if ($statuses !== null) {
            if ($statuses === []) { return []; }
            $sql .= ' AND ri.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')'; $args = array_merge($args, $statuses);
        }
        $sql .= ' ORDER BY r.requested_at DESC, ri.id LIMIT ' . max(1, min(200, $limit));
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Parse a quantity: comma or dot, at most 4 decimals, greater than 0. Empty means "no quantity" unless required. */
    /**
     * The usual order quantity for a product, from its minimum stock and standard quantity: "running out" (low) = the standard quantity,
     * "out" = minimum + standard (the minimum is restored and a standard portion added), no level = the larger of the two (the most that is normal).
     * With only one of the two set, that one is used; with none there is no rule (null).
     */
    public static function expected(?string $minimum, ?string $standard, ?string $level): ?float
    {
        $min = $minimum === null || $minimum === '' ? null : (float)$minimum; $std = $standard === null || $standard === '' ? null : (float)$standard;
        if ($min === null && $std === null) { return null; }
        if ($level === 'low') { return $std ?? $min; }
        $sum = ($min ?? 0.0) + ($std ?? 0.0);
        return $sum;
    }

    public static function quantity(mixed $v, bool $required): ?string
    {
        $s = trim((string)($v ?? ''));
        if ($s === '') {
            if ($required) { throw new UserInputException(['needs.error_quantity']); }
            return null;
        }
        $s = str_replace(',', '.', $s);
        if (!preg_match('/^\d{1,9}(\.\d{1,4})?$/', $s) || (float)$s <= 0) { throw new UserInputException(['needs.error_quantity']); }
        return $s;
    }

    private static function note(mixed $n): ?string
    {
        $n = trim((string)($n ?? ''));
        return $n === '' ? null : mb_substr($n, 0, 500, 'UTF-8');
    }

    /** @return array<string,mixed> the item with its location, locked FOR UPDATE; throws "not found" for other organisations */
    private function lock(string $orgId, string $itemId): array
    {
        $st = $this->pdo->prepare('SELECT ri.id, ri.status, ri.product_id, ri.requested_quantity, r.location_id, r.requested_by_membership_id
                                     FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                                    WHERE ri.id = ? AND ri.organization_id = ? FOR UPDATE');
        $st->execute([$itemId, $orgId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: throw new UserInputException(['needs.error_not_found']);
    }

    /** The lock row is only an index of "something is open here"; duplicates are decided from the items, so stale lock rows do no harm. */
    public function releaseLock(string $orgId, string $locationId, string $productId): void
    {
        $open = "'" . implode("','", self::OPEN) . "'";
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                                    WHERE ri.organization_id = ? AND r.location_id = ? AND ri.product_id = ? AND ri.status IN ($open)");
        $st->execute([$orgId, $locationId, $productId]);
        if ((int)$st->fetchColumn() === 0) {
            $this->pdo->prepare('DELETE FROM requisition_demand_locks WHERE organization_id = ? AND location_id = ? AND product_id = ?')->execute([$orgId, $locationId, $productId]);
        }
    }

    public function history(string $orgId, string $itemId, ?string $from, string $to, ?string $reason, ?string $note, string $actor): void
    {
        $this->pdo->prepare('INSERT INTO requisition_status_history (id, organization_id, requisition_item_id, from_status, to_status, reason_code, note, changed_by_membership_id, changed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([UserAdmin::uuid(), $orgId, $itemId, $from, $to, $reason === null ? null : substr($reason, 0, 60), $note === null ? null : mb_substr($note, 0, 500, 'UTF-8'), $actor]);
    }

    /**
     * Save entry modes. $modes: list of [scope_type, scope_id, mode]; mode '' removes the setting. Unknown scope ids are ignored.
     * @param list<array{0:string,1:string,2:string}> $modes
     */
    public function setModes(string $orgId, array $modes): void
    {
        $valid = ['location' => 'SELECT id FROM locations WHERE organization_id = ?', 'role' => 'SELECT id FROM roles WHERE organization_id = ?'];
        $ids = [];
        foreach ($valid as $k => $sql) { $st = $this->pdo->prepare($sql); $st->execute([$orgId]); $ids[$k] = $st->fetchAll(PDO::FETCH_COLUMN); }
        $this->pdo->beginTransaction();
        try {
            foreach ($modes as [$type, $scope, $mode]) {
                if ($type === 'org') { $scope = ''; } elseif (!isset($ids[$type]) || !in_array($scope, $ids[$type], true)) { continue; }
                if ($mode === '') { $this->pdo->prepare('DELETE FROM requisition_modes WHERE organization_id = ? AND scope_type = ? AND scope_id = ?')->execute([$orgId, $type, $scope]); continue; }
                if (!in_array($mode, ['simple', 'quantity'], true)) { continue; }
                $this->pdo->prepare('INSERT INTO requisition_modes (organization_id, scope_type, scope_id, mode, updated_at) VALUES (?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE mode = VALUES(mode), updated_at = NOW()')->execute([$orgId, $type, $scope, $mode]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** @return array<string,string> "type|scope" => mode */
    public function modes(string $orgId): array
    {
        $st = $this->pdo->prepare('SELECT scope_type, scope_id, mode FROM requisition_modes WHERE organization_id = ?'); $st->execute([$orgId]);
        $o = []; foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) { $o[$r['scope_type'] . '|' . $r['scope_id']] = $r['mode']; }
        return $o;
    }
}
