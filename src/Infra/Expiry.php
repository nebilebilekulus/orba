<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Shelf life: batches of flagged products with an expiry date, created at receiving.
 * A batch is never deleted; it is closed (consumed / discarded) and every change leaves an event with who, when, before and after.
 * Event kinds: received, date_set, date_changed, consumed, discarded.
 */
final class Expiry
{
    public const DEFAULT_WARN_DAYS = 3;
    private const EPS = 0.00005;

    public function __construct(private PDO $pdo) { class_exists(UserAdmin::class); }

    /** Parse a posted date (YYYY-MM-DD); null for empty. Rejects impossible dates and years outside 2000..today+15y. */
    public static function parseDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') { return null; }
        $d = \DateTime::createFromFormat('!Y-m-d', $raw);
        $err = \DateTime::getLastErrors();
        if (!$d || ($err && ($err['warning_count'] > 0 || $err['error_count'] > 0)) || $d->format('Y-m-d') !== $raw) { throw new UserInputException(['expiry.error_date']); }
        $y = (int)$d->format('Y');
        if ($y < 2000 || $y > (int)date('Y') + 15) { throw new UserInputException(['expiry.error_date']); }
        return $raw;
    }

    private static function qty(string $raw): float
    {
        $raw = str_replace(',', '.', trim($raw));
        if (!preg_match('/^\d{1,9}(\.\d{1,4})?$/', $raw) || (float)$raw <= self::EPS) { throw new UserInputException(['expiry.error_qty']); }
        return (float)$raw;
    }

    /**
     * Turn the rows posted for one received line into batches. One row with only a date takes the whole quantity;
     * several rows each need a quantity; what is not covered becomes one batch without a date ("rok nije upisan").
     * @param list<string> $dates
     * @param list<string> $qtys
     * @return list<array{date:?string,qty:float}>
     * @throws UserInputException
     */
    public static function parseRows(array $dates, array $qtys, float $received): array
    {
        $rows = [];
        foreach ($dates as $i => $d) {
            $d = trim((string)$d); $q = trim((string)($qtys[$i] ?? ''));
            if ($d === '' && $q === '') { continue; }
            $rows[] = ['date' => self::parseDate($d), 'q' => $q];
        }
        if ($rows === []) { return [['date' => null, 'qty' => round($received, 4)]]; }
        if (count($rows) === 1 && $rows[0]['q'] === '') { return [['date' => $rows[0]['date'], 'qty' => round($received, 4)]]; }
        $out = []; $sum = 0.0;
        foreach ($rows as $r) {
            if ($r['q'] === '') { throw new UserInputException(['expiry.error_qty']); }
            $q = self::qty($r['q']); $sum += $q;
            $out[] = ['date' => $r['date'], 'qty' => $q];
        }
        if ($sum > $received + self::EPS) { throw new UserInputException(['expiry.error_qty_sum']); }
        if ($received - $sum > self::EPS) { $out[] = ['date' => null, 'qty' => round($received - $sum, 4)]; }
        return $out;
    }

    /** Products among the given ids that carry the flag. @param list<string> $productIds @return array<string,bool> product id => true */
    public function flagged(string $orgId, array $productIds): array
    {
        if ($productIds === []) { return []; }
        $in = implode(',', array_fill(0, count($productIds), '?'));
        $st = $this->pdo->prepare("SELECT product_id FROM product_attributes WHERE organization_id = ? AND has_expiry = 1 AND product_id IN ($in)");
        $st->execute(array_merge([$orgId], $productIds));
        return array_fill_keys($st->fetchAll(PDO::FETCH_COLUMN), true);
    }

    /**
     * Called by Receiving inside its transaction. @param list<array{date:?string,qty:float}> $batches
     * @return int number of batches created
     */
    public function createBatches(string $orgId, ?string $actor, string $deliveryItemId, string $productId, string $locationId, string $unitId, array $batches): int
    {
        $ins = $this->pdo->prepare('INSERT INTO stock_batches (id, organization_id, product_id, location_id, delivery_item_id, unit_id, quantity, expires_on, received_at, received_by_membership_id) VALUES (?,?,?,?,?,?,?,?,NOW(),?)');
        foreach ($batches as $b) {
            $id = UserAdmin::uuid();
            $ins->execute([$id, $orgId, $productId, $locationId, $deliveryItemId, $unitId, number_format($b['qty'], 4, '.', ''), $b['date'], $actor]);
            $this->event($orgId, $id, 'received', $b['qty'], null, $b['date'], null, $actor);
        }
        return count($batches);
    }

    private function event(string $orgId, string $batchId, string $kind, ?float $qty, ?string $before, ?string $after, ?string $note, ?string $actor): void
    {
        $this->pdo->prepare('INSERT INTO stock_batch_events (id, organization_id, batch_id, kind, quantity, date_before, date_after, note, actor_membership_id, created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW(6))')
            ->execute([UserAdmin::uuid(), $orgId, $batchId, $kind, $qty === null ? null : number_format($qty, 4, '.', ''), $before, $after, $note, $actor]);
    }

    /** missing | expired | soon | ok, by the date and the product's warning days. */
    public static function status(?string $expiresOn, int $warnDays, ?string $today = null): string
    {
        if ($expiresOn === null) { return 'missing'; }
        $left = self::daysLeft($expiresOn, $today);
        return $left < 0 ? 'expired' : ($left <= $warnDays ? 'soon' : 'ok');
    }

    public static function daysLeft(string $expiresOn, ?string $today = null): int
    {
        $a = new \DateTimeImmutable($today ?? date('Y-m-d')); $b = new \DateTimeImmutable($expiresOn);
        return (int)$a->diff($b)->format('%r%a');
    }

    /**
     * Open batches (something is still left), most urgent first: no date, then by date.
     * @param ?list<string> $locationIds null = all locations
     * @param array{location?:string,category?:string,status?:string} $f
     * @return list<array<string,mixed>>
     */
    public function open(string $orgId, ?array $locationIds, array $f = [], ?string $today = null): array
    {
        $where = 'b.organization_id = ? AND b.closed_at IS NULL'; $par = [$orgId];
        if ($locationIds !== null) {
            if ($locationIds === []) { return []; }
            $where .= ' AND b.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')'; $par = array_merge($par, $locationIds);
        }
        if (($f['location'] ?? '') !== '') { $where .= ' AND b.location_id = ?'; $par[] = $f['location']; }
        if (($f['category'] ?? '') !== '') { $where .= ' AND p.category_id = ?'; $par[] = $f['category']; }
        $st = $this->pdo->prepare("SELECT b.id, b.product_id, p.name AS product, COALESCE(pc.name, '') AS category, b.location_id, l.name AS location, u.symbol AS unit, b.quantity, b.expires_on, b.received_at,
                    b.quantity - COALESCE((SELECT SUM(e.quantity) FROM stock_batch_events e WHERE e.batch_id = b.id AND e.kind IN ('consumed','discarded')), 0) AS remaining,
                    COALESCE(pa.expiry_warn_days, " . self::DEFAULT_WARN_DAYS . ") AS warn_days
               FROM stock_batches b JOIN products p ON p.id = b.product_id AND p.organization_id = b.organization_id
               JOIN locations l ON l.id = b.location_id AND l.organization_id = b.organization_id
               JOIN units_of_measure u ON u.id = b.unit_id
               LEFT JOIN product_categories pc ON pc.id = p.category_id
               LEFT JOIN product_attributes pa ON pa.product_id = b.product_id AND pa.organization_id = b.organization_id
              WHERE $where ORDER BY (b.expires_on IS NULL) DESC, b.expires_on, p.name, l.name");
        $st->execute($par);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $r['status'] = self::status($r['expires_on'], (int)$r['warn_days'], $today);
            $r['days_left'] = $r['expires_on'] === null ? null : self::daysLeft($r['expires_on'], $today);
            if (($f['status'] ?? '') !== '' && $r['status'] !== $f['status']) { continue; }
            $out[] = $r;
        }
        return $out;
    }

    /** Batches that need attention (no date, expired or inside the warning window); used for the menu badge. @param ?list<string> $locationIds */
    public function attentionCount(string $orgId, ?array $locationIds, ?string $today = null): int
    {
        $where = 'b.organization_id = ? AND b.closed_at IS NULL'; $par = [$today ?? date('Y-m-d'), $orgId];
        if ($locationIds !== null) {
            if ($locationIds === []) { return 0; }
            $where .= ' AND b.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')'; $par = array_merge($par, $locationIds);
        }
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM stock_batches b LEFT JOIN product_attributes pa ON pa.product_id = b.product_id AND pa.organization_id = b.organization_id
              WHERE $where AND (b.expires_on IS NULL OR b.expires_on <= DATE_ADD(?, INTERVAL COALESCE(pa.expiry_warn_days, " . self::DEFAULT_WARN_DAYS . ') DAY))');
        $st->execute(array_merge(array_slice($par, 1), [$par[0]]));
        return (int)$st->fetchColumn();
    }

    /** @return list<array<string,mixed>> events of a batch, oldest first */
    public function history(string $orgId, string $batchId): array
    {
        $st = $this->pdo->prepare('SELECT e.kind, e.quantity, e.date_before, e.date_after, e.note, e.created_at, u.full_name AS who FROM stock_batch_events e
              LEFT JOIN memberships m ON m.id = e.actor_membership_id LEFT JOIN users u ON u.id = m.user_id WHERE e.organization_id = ? AND e.batch_id = ? ORDER BY e.created_at, e.id');
        $st->execute([$orgId, $batchId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Recently closed batches (read-only trail), newest first. @param ?list<string> $locationIds @return list<array<string,mixed>> */
    public function recentlyClosed(string $orgId, ?array $locationIds, int $days = 90, int $limit = 40): array
    {
        $where = 'b.organization_id = ? AND b.closed_at IS NOT NULL AND b.closed_at >= DATE_SUB(NOW(), INTERVAL ' . max(1, $days) . ' DAY)'; $par = [$orgId];
        if ($locationIds !== null) {
            if ($locationIds === []) { return []; }
            $where .= ' AND b.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')'; $par = array_merge($par, $locationIds);
        }
        $st = $this->pdo->prepare("SELECT b.id, p.name AS product, l.name AS location, u.symbol AS unit, b.quantity, b.expires_on, b.closed_at,
                COALESCE((SELECT SUM(e.quantity) FROM stock_batch_events e WHERE e.batch_id = b.id AND e.kind = 'consumed'), 0) AS consumed,
                COALESCE((SELECT SUM(e.quantity) FROM stock_batch_events e WHERE e.batch_id = b.id AND e.kind = 'discarded'), 0) AS discarded
              FROM stock_batches b JOIN products p ON p.id = b.product_id AND p.organization_id = b.organization_id JOIN locations l ON l.id = b.location_id AND l.organization_id = b.organization_id JOIN units_of_measure u ON u.id = b.unit_id
             WHERE $where ORDER BY b.closed_at DESC LIMIT " . max(1, min(200, $limit)));
        $st->execute($par);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string,mixed> the batch locked for update; throws when missing or outside the allowed locations. @param ?list<string> $allowed */
    private function lock(string $orgId, string $batchId, ?array $allowed): array
    {
        $st = $this->pdo->prepare('SELECT b.*, b.quantity - COALESCE((SELECT SUM(e.quantity) FROM stock_batch_events e WHERE e.batch_id = b.id AND e.kind IN (\'consumed\',\'discarded\')), 0) AS remaining FROM stock_batches b WHERE b.id = ? AND b.organization_id = ? FOR UPDATE');
        $st->execute([$batchId, $orgId]);
        $b = $st->fetch(PDO::FETCH_ASSOC);
        if (!$b || ($allowed !== null && !in_array($b['location_id'], $allowed, true))) { throw new UserInputException(['expiry.error_not_found']); }
        if ($b['closed_at'] !== null) { throw new UserInputException(['expiry.error_closed']); }
        return $b;
    }

    /** Enter or change the expiry date of an open batch. Same date again changes nothing. @param ?list<string> $allowed @throws UserInputException */
    public function setDate(string $orgId, ?string $actor, string $batchId, string $dateRaw, string $note, ?array $allowed): void
    {
        $date = self::parseDate($dateRaw);
        if ($date === null) { throw new UserInputException(['expiry.error_date']); }
        $note = mb_substr(trim($note), 0, 500, 'UTF-8');
        $this->pdo->beginTransaction();
        try {
            $b = $this->lock($orgId, $batchId, $allowed);
            if ($b['expires_on'] !== $date) {
                $this->pdo->prepare('UPDATE stock_batches SET expires_on = ? WHERE id = ?')->execute([$date, $batchId]);
                $this->event($orgId, $batchId, $b['expires_on'] === null ? 'date_set' : 'date_changed', null, $b['expires_on'], $date, $note === '' ? null : $note, $actor);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /**
     * Close (all or part of) an open batch as consumed or discarded. Empty quantity = everything that is left.
     * When nothing is left the batch is closed; the rows stay. @param ?list<string> $allowed @throws UserInputException
     */
    public function close(string $orgId, ?string $actor, string $batchId, string $kind, string $qtyRaw, string $note, ?array $allowed): void
    {
        if (!in_array($kind, ['consumed', 'discarded'], true)) { throw new UserInputException(['expiry.error_qty']); }
        $note = mb_substr(trim($note), 0, 500, 'UTF-8');
        $this->pdo->beginTransaction();
        try {
            $b = $this->lock($orgId, $batchId, $allowed);
            $rem = round((float)$b['remaining'], 4);
            $q = trim($qtyRaw) === '' ? $rem : self::qty($qtyRaw);
            if ($q > $rem + self::EPS) { throw new UserInputException(['expiry.error_qty_over']); }
            $q = min($q, $rem);
            $this->event($orgId, $batchId, $kind, $q, null, null, $note === '' ? null : $note, $actor);
            if ($rem - $q <= self::EPS) { $this->pdo->prepare('UPDATE stock_batches SET closed_at = NOW() WHERE id = ?')->execute([$batchId]); }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }
}
