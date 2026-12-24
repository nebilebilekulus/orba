<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Notes on requisition items for the procurement side (docs/en/ITEM-NOTES.md IN-01..IN-06).
 * Only screens guarded by purchase_order.manage read or write them; the requesting employee never sees them.
 */
final class ItemNotes
{
    public const MAX_LEN = 500;

    public function __construct(private PDO $pdo) { class_exists(UserAdmin::class); }

    /** Location of an item of this organisation, or null if there is no such item. */
    public function locationOf(string $orgId, string $itemId): ?string
    {
        $st = $this->pdo->prepare('SELECT r.location_id FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id WHERE ri.id = ? AND ri.organization_id = ?');
        $st->execute([$itemId, $orgId]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string)$v;
    }

    /** IN-01: add a note (optionally "for discussion"). Text 1..500 characters. */
    public function add(string $orgId, string $actor, string $itemId, string $body, bool $forDiscussion, string $kind = 'note'): string
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body, 'UTF-8') > self::MAX_LEN) { throw new UserInputException(['ordering.error_note']); }
        if ($this->locationOf($orgId, $itemId) === null) { throw new UserInputException(['ordering.error_changed']); }
        $id = UserAdmin::uuid();
        $this->pdo->prepare('INSERT INTO requisition_item_notes (id, organization_id, requisition_item_id, author_membership_id, kind, body, for_discussion, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(6))')
            ->execute([$id, $orgId, $itemId, $actor, $kind, $body, $forDiscussion ? 1 : 0]);
        return $id;
    }

    /** IN-03: mark a "for discussion" note as discussed. The note stays. */
    public function resolve(string $orgId, string $actor, string $noteId): void
    {
        $st = $this->pdo->prepare('UPDATE requisition_item_notes SET resolved_at = NOW(), resolved_by_membership_id = ? WHERE id = ? AND organization_id = ? AND for_discussion = 1 AND resolved_at IS NULL');
        $st->execute([$actor, $noteId, $orgId]);
        if ($st->rowCount() !== 1) { throw new UserInputException(['ordering.error_changed']); }
    }

    /**
     * Notes of the given items, oldest first. A database without this table yet gives no notes instead of failing the whole worklist.
     * @param list<string> $itemIds
     * @return array<string,list<array<string,mixed>>> item id => notes
     */
    public function forItems(string $orgId, array $itemIds): array
    {
        if ($itemIds === []) { return []; }
        $in = implode(',', array_fill(0, count($itemIds), '?'));
        try {
            $st = $this->pdo->prepare("SELECT n.id, n.requisition_item_id AS item_id, n.kind, n.body, n.for_discussion, n.resolved_at, n.created_at, u.full_name AS who
                  FROM requisition_item_notes n LEFT JOIN memberships m ON m.id = n.author_membership_id LEFT JOIN users u ON u.id = m.user_id
                 WHERE n.organization_id = ? AND n.requisition_item_id IN ($in) ORDER BY n.created_at, n.id");
            $st->execute(array_merge([$orgId], $itemIds));
        } catch (\PDOException $e) {
            if (in_array((string)$e->getCode(), ['42S02', '42S22'], true)) { return []; }
            throw $e;
        }
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $out[$r['item_id']][] = $r; }
        return $out;
    }
}
