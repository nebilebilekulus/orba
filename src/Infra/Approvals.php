<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * R-09 approvals. One optional rule per organisation: switched on with an optional threshold and a mandatory approver
 * (a person = membership, or a role). The value of a basket is known at request time from the indicative price kept per product
 * (product_attributes). A basket at or over the threshold (or any basket when there is no threshold) is held as
 * "awaiting_approval"; the approver approves (-> requested) or rejects with a reason (-> cancelled). Everything goes to the status history.
 */
final class Approvals
{
    private Needs $needs;

    public function __construct(private PDO $pdo)
    {
        class_exists(UserAdmin::class);
        class_exists(PriceAge::class);
        $this->needs = new Needs($pdo);
    }

    /** @return ?array{is_enabled:bool,threshold:?string,approver_type:string,approver_id:string,approver_name:string} */
    public function rule(string $orgId): ?array
    {
        $st = $this->pdo->prepare('SELECT is_enabled, threshold, approver_type, approver_id FROM approval_rules WHERE organization_id = ?');
        $st->execute([$orgId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) { return null; }
        $q = $r['approver_type'] === 'role'
            ? $this->pdo->prepare('SELECT name FROM roles WHERE id = ? AND organization_id = ?')
            : $this->pdo->prepare('SELECT u.full_name FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.id = ? AND m.organization_id = ?');
        $q->execute([$r['approver_id'], $orgId]);
        return ['is_enabled' => (int)$r['is_enabled'] === 1, 'threshold' => $r['threshold'] === null ? null : (string)$r['threshold'], 'approver_type' => $r['approver_type'], 'approver_id' => $r['approver_id'], 'approver_name' => (string)$q->fetchColumn()];
    }

    /**
     * Switch the rule on/off and set threshold and approver. Switching on needs an existing approver; the approver and threshold are kept when switched off.
     * @param ?string $threshold null or empty = every basket needs approval
     */
    public function setRule(string $orgId, ?string $actor, bool $enabled, ?string $threshold, string $approverType, string $approverId, string $ip = '', string $ua = ''): void
    {
        $threshold = $threshold === null ? '' : trim(str_replace(',', '.', $threshold));
        if ($threshold !== '' && (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $threshold) || (float)$threshold <= 0)) { throw new UserInputException(['approvals.error_threshold']); }
        if (!in_array($approverType, ['membership', 'role'], true)) { throw new UserInputException(['approvals.error_approver']); }
        $ok = $approverType === 'role'
            ? $this->pdo->prepare("SELECT COUNT(*) FROM roles WHERE id = ? AND organization_id = ?")
            : $this->pdo->prepare("SELECT COUNT(*) FROM memberships WHERE id = ? AND organization_id = ? AND status = 'active'");
        $ok->execute([$approverId, $orgId]);
        $valid = (int)$ok->fetchColumn() === 1;
        if ($enabled && !$valid) { throw new UserInputException(['approvals.error_approver']); }
        if (!$valid) { // switching off without a (valid) approver: keep whatever was stored, change only the switch
            $this->pdo->prepare('UPDATE approval_rules SET is_enabled = 0, updated_by_membership_id = ?, updated_at = NOW() WHERE organization_id = ?')->execute([$actor, $orgId]);
            return;
        }
        $before = $this->rule($orgId);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO approval_rules (organization_id, is_enabled, threshold, approver_type, approver_id, updated_by_membership_id, updated_at) VALUES (?,?,?,?,?,?,NOW())
                                 ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled), threshold = VALUES(threshold), approver_type = VALUES(approver_type), approver_id = VALUES(approver_id), updated_by_membership_id = VALUES(updated_by_membership_id), updated_at = NOW()')
                ->execute([$orgId, $enabled ? 1 : 0, $threshold === '' ? null : $threshold, $approverType, $approverId, $actor]);
            $this->audit($orgId, $actor, 'approval.rule', $orgId, $before === null ? null : ['enabled' => $before['is_enabled'], 'threshold' => $before['threshold'], 'approver' => $before['approver_type'] . ':' . $before['approver_id']],
                ['enabled' => $enabled, 'threshold' => $threshold === '' ? null : $threshold, 'approver' => $approverType . ':' . $approverId], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /**
     * Does this basket need approval? Value = sum of quantity (missing = 1) x indicative price; products without a price count as 0.
     * @param array<string,?string> $lines product id => quantity or null
     * @return array{required:bool,total:float,unpriced:int}
     */
    public function check(string $orgId, array $lines): array
    {
        $rule = $this->rule($orgId);
        if ($rule === null || !$rule['is_enabled'] || $lines === []) { return ['required' => false, 'total' => 0.0, 'unpriced' => 0]; }
        $in = implode(',', array_fill(0, count($lines), '?'));
        $st = $this->pdo->prepare("SELECT product_id, indicative_price FROM product_attributes WHERE organization_id = ? AND indicative_price IS NOT NULL AND product_id IN ($in)");
        $st->execute(array_merge([$orgId], array_keys($lines)));
        $price = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $total = 0.0; $unpriced = 0;
        foreach ($lines as $pid => $qty) {
            if (!isset($price[$pid])) { $unpriced++; continue; }
            $total += ($qty === null || $qty === '' ? 1.0 : (float)$qty) * (float)$price[$pid];
        }
        $total = round($total, 2);
        return ['required' => $rule['threshold'] === null || $total >= (float)$rule['threshold'], 'total' => $total, 'unpriced' => $unpriced];
    }

    /** May this member decide? The designated person, anyone holding the designated role, or a Super Admin. Nobody if the rule does not exist. */
    public function canApprove(string $orgId, string $membershipId, bool $superAdmin): bool
    {
        if ($superAdmin) { return true; }
        $r = $this->rule($orgId);
        if ($r === null) { return false; }
        if ($r['approver_type'] === 'membership') { return $r['approver_id'] === $membershipId; }
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM membership_roles WHERE organization_id = ? AND membership_id = ? AND role_id = ?');
        $st->execute([$orgId, $membershipId, $r['approver_id']]);
        return (int)$st->fetchColumn() > 0;
    }

    public function pendingCount(string $orgId): int
    {
        $st = $this->pdo->prepare("SELECT COUNT(DISTINCT requisition_id) FROM requisition_items WHERE organization_id = ? AND status = 'awaiting_approval'");
        $st->execute([$orgId]);
        return (int)$st->fetchColumn();
    }

    /** @return list<array<string,mixed>> baskets waiting, oldest first, each with its lines and estimated value */
    public function pending(string $orgId): array
    {
        $st = $this->pdo->prepare("SELECT r.id, r.request_number, r.requested_at, l.name AS location, u.full_name AS requester
                FROM requisitions r JOIN locations l ON l.id = r.location_id JOIN memberships m ON m.id = r.requested_by_membership_id JOIN users u ON u.id = m.user_id
               WHERE r.organization_id = ? AND EXISTS (SELECT 1 FROM requisition_items x WHERE x.requisition_id = r.id AND x.status = 'awaiting_approval') ORDER BY r.requested_at, r.id");
        $st->execute([$orgId]);
        $out = [];
        $age = (new PriceAge($this->pdo))->caseSql($orgId, 'pa.price_entered_at');
        $li = $this->pdo->prepare("SELECT ri.id, p.name AS product, ri.requested_quantity AS quantity, un.symbol AS unit, ri.note, pa.indicative_price AS price, $age AS price_age
                FROM requisition_items ri JOIN products p ON p.id = ri.product_id JOIN units_of_measure un ON un.id = ri.unit_id
                LEFT JOIN product_attributes pa ON pa.product_id = ri.product_id AND pa.organization_id = ri.organization_id
               WHERE ri.requisition_id = ? AND ri.organization_id = ? AND ri.status = 'awaiting_approval' ORDER BY p.name");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $li->execute([$b['id'], $orgId]);
            $b['lines'] = $li->fetchAll(PDO::FETCH_ASSOC);
            $b['stale'] = count(array_filter($b['lines'], static fn($l) => $l['price'] !== null && $l['price_age'] === 'alert'));
            $b['total'] = round(array_sum(array_map(static fn($l) => $l['price'] === null ? 0.0 : ($l['quantity'] === null ? 1.0 : (float)$l['quantity']) * (float)$l['price'], $b['lines'])), 2);
            $out[] = $b;
        }
        return $out;
    }

    /**
     * Approve or reject all items of one basket that are still awaiting approval. Rejecting needs a reason.
     * @return int number of needs decided
     */
    public function decide(string $orgId, string $actor, bool $superAdmin, string $requisitionId, bool $approve, string $reason): int
    {
        if (!$this->canApprove($orgId, $actor, $superAdmin)) { throw new UserInputException(['approvals.error_forbidden']); }
        $reason = trim($reason);
        if (!$approve && $reason === '') { throw new UserInputException(['approvals.error_reason']); }
        $this->pdo->beginTransaction();
        try {
            $st = $this->pdo->prepare("SELECT ri.id, ri.product_id, r.location_id FROM requisition_items ri JOIN requisitions r ON r.id = ri.requisition_id AND r.organization_id = ri.organization_id
                                        WHERE ri.requisition_id = ? AND ri.organization_id = ? AND ri.status = 'awaiting_approval' FOR UPDATE");
            $st->execute([$requisitionId, $orgId]);
            $items = $st->fetchAll(PDO::FETCH_ASSOC);
            if ($items === []) { throw new UserInputException(['approvals.error_done']); }
            $to = $approve ? 'requested' : 'cancelled';
            $set = $this->pdo->prepare('UPDATE requisition_items SET status = ?, updated_at = NOW() WHERE id = ?');
            foreach ($items as $it) {
                $set->execute([$to, $it['id']]);
                $this->needs->history($orgId, $it['id'], 'awaiting_approval', $to, $approve ? 'approved' : 'rejected', $approve ? null : $reason, $actor);
                if (!$approve) { $this->needs->releaseLock($orgId, $it['location_id'], $it['product_id']); }
            }
            $this->audit($orgId, $actor, $approve ? 'approval.approve' : 'approval.reject', $requisitionId, null, ['needs' => count($items), 'reason' => $approve ? null : $reason], '', '');
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return count($items);
    }

    /** @return list<array{id:string,locale:string}> users who may decide: the designated person or every active holder of the designated role */
    public function approvers(string $orgId): array
    {
        $r = $this->rule($orgId);
        if ($r === null) { return []; }
        $sql = $r['approver_type'] === 'role'
            ? "SELECT DISTINCT u.id, u.language_preference AS locale FROM membership_roles mr JOIN memberships m ON m.id = mr.membership_id JOIN users u ON u.id = m.user_id WHERE mr.organization_id = ? AND mr.role_id = ? AND m.status = 'active'"
            : "SELECT u.id, u.language_preference AS locale FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.organization_id = ? AND m.id = ? AND m.status = 'active'";
        $st = $this->pdo->prepare($sql);
        $st->execute([$orgId, $r['approver_id']]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** E-mail to the approver(s) when a basket starts waiting. Never throws: a mail problem must not block the request. */
    public function notifyWaiting(string $orgId, string $requisitionId, string $requester, float $total): int
    {
        $sent = 0;
        try {
            $n = new Notifier($this->pdo, new MailQueue($this->pdo));
            foreach ($this->approvers($orgId) as $a) {
                $loc = (string)$a['locale'];
                $sent += count($n->notify($a['id'], 'approval_requested', \Orba\Core\I18n::tIn($loc, 'approvals.mail_waiting_subject'),
                    \Orba\Core\I18n::tIn($loc, 'approvals.mail_waiting_body', ['who' => $requester, 'total' => number_format($total, 2, ',', '.')]), 'apr-wait-' . $requisitionId . '-' . $a['id']));
            }
        } catch (\Throwable $e) { /* best effort */ }
        return $sent;
    }

    /** E-mail to whoever sent the basket, once it is decided. Never throws. */
    public function notifyDecided(string $orgId, string $requisitionId, bool $approve, string $reason): int
    {
        try {
            $st = $this->pdo->prepare('SELECT u.id, u.language_preference AS locale FROM requisitions r JOIN memberships m ON m.id = r.requested_by_membership_id JOIN users u ON u.id = m.user_id WHERE r.id = ? AND r.organization_id = ?');
            $st->execute([$requisitionId, $orgId]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if (!$u) { return 0; }
            $loc = (string)$u['locale'];
            $n = new Notifier($this->pdo, new MailQueue($this->pdo));
            return count($n->notify($u['id'], 'approval_decided', \Orba\Core\I18n::tIn($loc, $approve ? 'approvals.mail_approved_subject' : 'approvals.mail_rejected_subject'),
                $approve ? \Orba\Core\I18n::tIn($loc, 'approvals.mail_approved_body') : \Orba\Core\I18n::tIn($loc, 'approvals.mail_rejected_body', ['reason' => $reason]), 'apr-dec-' . $requisitionId . '-' . ($approve ? 'a' : 'r')));
        } catch (\Throwable $e) { return 0; }
    }

    private function audit(string $orgId, ?string $actor, string $action, string $entityId, ?array $before, ?array $after, string $ip, string $ua): void
    {
        $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())')
            ->execute([UserAdmin::uuid(), $orgId, $actor, $action, 'approval', $entityId, $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE), $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
                $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
    }
}
