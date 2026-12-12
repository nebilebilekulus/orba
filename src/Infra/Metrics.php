<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * R-16: lead times from history, per supplier. Need -> order (hours, from the need to the purchase order that covers it) and order -> receipt (days, until the
 * last delivery of an order that was fully received). Orders still open are counted, with the age of the oldest and how many passed expected_delivery_at.
 * Read-only; only the last $days days count.
 */
final class Metrics
{
    public function __construct(private PDO $pdo) {}

    /** @return list<array{supplier_id:string,supplier:string,orders:int,received:int,need_to_order_h:?float,order_to_receipt_d:?float,open:int,oldest_open_d:?int,late:int}> */
    public function suppliers(string $orgId, int $days = 90): array
    {
        $st = $this->pdo->prepare('SELECT id, name FROM suppliers WHERE organization_id = ?');
        $st->execute([$orgId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) { $out[$s['id']] = ['supplier_id' => $s['id'], 'supplier' => $s['name'], 'orders' => 0, 'received' => 0, 'n2o' => [], 'o2r' => [], 'open' => 0, 'oldest' => null, 'late' => 0]; }

        $st = $this->pdo->prepare("SELECT po.id, po.supplier_id, po.status, po.ordered_at, po.expected_delivery_at,
                    (SELECT TIMESTAMPDIFF(MINUTE, po.ordered_at, MAX(d.received_at)) FROM deliveries d WHERE d.purchase_order_id = po.id) AS receipt_min,
                    TIMESTAMPDIFF(DAY, po.ordered_at, NOW()) AS age_d, (po.expected_delivery_at IS NOT NULL AND po.expected_delivery_at < NOW()) AS is_late, (po.ordered_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) AS in_window
               FROM purchase_orders po WHERE po.organization_id = ? AND po.ordered_at IS NOT NULL AND po.status IN ('ordered', 'received') AND (po.status = 'ordered' OR po.ordered_at >= DATE_SUB(NOW(), INTERVAL ? DAY))");
        // time is always measured by the database clock (NOW()), so the PHP and database time zones cannot disagree
        $st->execute([$days, $orgId, $days]);
        $orders = $st->fetchAll(PDO::FETCH_ASSOC);
        $n2o = $this->pdo->prepare('SELECT TIMESTAMPDIFF(MINUTE, r.requested_at, po.ordered_at) FROM purchase_orders po JOIN purchase_order_items poi ON poi.purchase_order_id = po.id JOIN purchase_order_allocations a ON a.purchase_order_item_id = poi.id JOIN requisition_items ri ON ri.id = a.requisition_item_id JOIN requisitions r ON r.id = ri.requisition_id WHERE po.id = ? AND a.organization_id = ?');
        foreach ($orders as $o) {
            if (!isset($out[$o['supplier_id']])) { continue; }
            $row = &$out[$o['supplier_id']];
            if ($o['status'] === 'ordered') {
                $row['open']++;
                $row['oldest'] = max($row['oldest'] ?? 0, (int)$o['age_d']);
                if ((int)$o['is_late'] === 1) { $row['late']++; }
            }
            if ((int)$o['in_window'] === 1) {
                $row['orders']++;
                $n2o->execute([$o['id'], $orgId]);
                foreach ($n2o->fetchAll(PDO::FETCH_COLUMN) as $mins) { if ($mins !== null && (int)$mins >= 0) { $row['n2o'][] = (int)$mins / 60; } }
                if ($o['status'] === 'received' && $o['receipt_min'] !== null) { $row['received']++; $row['o2r'][] = max(0, (int)$o['receipt_min'] / 1440); }
            }
            unset($row);
        }
        $res = [];
        foreach ($out as $r) {
            if ($r['orders'] === 0 && $r['open'] === 0) { continue; }
            $res[] = ['supplier_id' => $r['supplier_id'], 'supplier' => $r['supplier'], 'orders' => $r['orders'], 'received' => $r['received'],
                'need_to_order_h' => self::median($r['n2o']), 'order_to_receipt_d' => self::median($r['o2r']), 'open' => $r['open'], 'oldest_open_d' => $r['oldest'], 'late' => $r['late']];
        }
        usort($res, static fn($a, $b) => $b['orders'] <=> $a['orders'] ?: strcmp($a['supplier'], $b['supplier']));
        return $res;
    }

    /** @param list<float|int> $v */
    public static function median(array $v): ?float
    {
        if ($v === []) { return null; }
        sort($v);
        $n = count($v); $m = intdiv($n, 2);
        return round($n % 2 ? (float)$v[$m] : ((float)$v[$m - 1] + (float)$v[$m]) / 2, 1);
    }
}
