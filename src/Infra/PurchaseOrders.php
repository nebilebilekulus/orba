<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Reading a purchase order as a document (to read out over the phone, print, copy) and sending it to the supplier by e-mail (docs/en/PURCHASE-ORDERS.md PO-01..PO-06).
 * E-mail goes through the existing queue (MailQueue), which tools/cron.php sends; nothing is sent from the web request itself.
 */
final class PurchaseOrders
{
    public function __construct(private PDO $pdo) { class_exists(MailQueue::class) || require_once __DIR__ . '/MailQueue.php'; }

    /**
     * @param ?array<string>|null $locationIds members limited to some locations see only orders of those (orders without a location are visible to everyone who may order)
     * @return array<string,mixed>|null
     */
    public function find(string $orgId, string $id, ?array $locationIds = null): ?array
    {
        $st = $this->pdo->prepare("SELECT po.*, s.name AS supplier, s.email AS supplier_email, s.phone AS supplier_phone, s.contact_name AS supplier_contact, s.order_channel AS supplier_channel,
                    l.name AS location, l.address AS location_address, dl.name AS delivery_location, dl.address AS delivery_address, us.full_name AS creator
                FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id AND s.organization_id = po.organization_id
                LEFT JOIN locations l ON l.id = po.location_id LEFT JOIN locations dl ON dl.id = po.delivery_location_id
                LEFT JOIN memberships m ON m.id = po.created_by_membership_id LEFT JOIN users us ON us.id = m.user_id
                WHERE po.id = ? AND po.organization_id = ?");
        $st->execute([$id, $orgId]);
        $po = $st->fetch(PDO::FETCH_ASSOC);
        if ($po === false) { return null; }
        if ($locationIds !== null && $po['location_id'] !== null && !in_array($po['location_id'], $locationIds, true)) { return null; }
        $it = $this->pdo->prepare('SELECT p.name AS product, poi.quantity, u.symbol AS unit FROM purchase_order_items poi JOIN products p ON p.id = poi.product_id JOIN units_of_measure u ON u.id = poi.unit_id
                                    WHERE poi.purchase_order_id = ? AND poi.organization_id = ? ORDER BY p.name');
        $it->execute([$id, $orgId]);
        $po['items'] = $it->fetchAll(PDO::FETCH_ASSOC);
        $org = $this->pdo->prepare('SELECT name FROM organizations WHERE id = ?'); $org->execute([$orgId]);
        $po['organization'] = (string)$org->fetchColumn();
        // When the goods go to a location other than the ordering one, list the requesting locations so the supplier / the receiver can follow the split.
        $lo = $this->pdo->prepare('SELECT l.name, p.name AS product, a.allocated_quantity AS qty, u.symbol AS unit
            FROM purchase_order_items poi JOIN purchase_order_allocations a ON a.purchase_order_item_id = poi.id JOIN requisition_items ri ON ri.id = a.requisition_item_id
            JOIN requisitions r ON r.id = ri.requisition_id JOIN locations l ON l.id = r.location_id JOIN products p ON p.id = poi.product_id JOIN units_of_measure u ON u.id = poi.unit_id
            WHERE poi.purchase_order_id = ? AND poi.organization_id = ? ORDER BY l.name, p.name');
        $lo->execute([$id, $orgId]);
        $po['split'] = $lo->fetchAll(PDO::FETCH_ASSOC);
        return $po;
    }

    private static function num(string $q): string { return rtrim(rtrim(number_format((float)$q, 3, ',', ''), '0'), ','); }

    /** Plain text of the order: the same text is shown on screen, copied, printed and e-mailed. */
    public static function text(array $po): string
    {
        $where = $po['delivery_location'] ?? $po['location'] ?? null;
        $addr = $po['delivery_location'] ? ($po['delivery_address'] ?? '') : ($po['location_address'] ?? '');
        $out = [t('po.doc_title', ['number' => $po['order_number']]), t('po.doc_date', ['d' => date('d.m.Y', strtotime((string)$po['ordered_at']))]), '',
            t('po.doc_for', ['org' => $po['organization'], 'loc' => $po['location'] ?? '–'])];
        if ($where !== null) { $out[] = t('po.doc_delivery', ['loc' => $where . ($addr !== '' && $addr !== null ? ', ' . $addr : '')]); }
        $out[] = '';
        foreach ($po['items'] as $i) { $out[] = '- ' . $i['product'] . ': ' . self::num((string)$i['quantity']) . ' ' . $i['unit']; }
        if ($po['delivery_location'] && $po['split'] !== []) {
            $out[] = ''; $out[] = t('po.doc_split');
            foreach ($po['split'] as $s) { $out[] = '  ' . $s['name'] . ' · ' . $s['product'] . ': ' . self::num((string)$s['qty']) . ' ' . $s['unit']; }
        }
        if (!empty($po['note'])) { $out[] = ''; $out[] = (string)$po['note']; }
        $out[] = ''; $out[] = t('po.doc_contact', ['who' => (string)($po['creator'] ?? '')]);
        return implode("\n", $out);
    }

    /**
     * Queue the order for the supplier's e-mail address and remember when and where. Only possible while the supplier has an address.
     * @throws UserInputException po.error_no_email | po.error_not_found
     */
    public function email(string $orgId, string $id, ?array $locationIds): void
    {
        $po = $this->find($orgId, $id, $locationIds);
        if ($po === null) { throw new UserInputException(['po.error_not_found']); }
        $to = trim((string)$po['supplier_email']);
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) { throw new UserInputException(['po.error_no_email']); }
        (new MailQueue($this->pdo))->enqueue($to, $po['supplier_contact'] ?: $po['supplier'], t('po.mail_subject', ['number' => $po['order_number'], 'org' => $po['organization'], 'loc' => $po['location'] ?? '']), self::text($po), 'po:' . $id . ':' . bin2hex(random_bytes(4)));
        $this->pdo->prepare('UPDATE purchase_orders SET emailed_at = NOW(), emailed_to = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?')->execute([$to, $id, $orgId]);
    }
}
