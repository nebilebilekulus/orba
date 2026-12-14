<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;
use RuntimeException;

/**
 * One-time clean-up before the PROCURA cut-over: removes ALL needs and the whole chain hanging off them (orders, receipts, photos of
 * receipts, duplicate-need locks) from ORBA, because everything entered there so far is test data (owner's decision, 14. 12. 2026).
 * Products, suppliers, links, people, locations, settings and the audit log are not touched; the audit log gets one row with the counts.
 * Irreversible, so it is refused once the active-chain import has been run (it would erase the real data).
 */
final class NeedsReset
{
    /** Child tables first. */
    public const TABLES = ['delivery_allocations', 'delivery_items', 'delivery_photos', 'deliveries', 'purchase_order_allocations', 'purchase_order_items',
        'purchase_orders', 'requisition_quantity_adjustments', 'requisition_status_history', 'requisition_items', 'requisitions', 'requisition_demand_locks'];

    /** @param string $storageDir the `storage` folder (receipt photos live in storage/delivery-photos/<org>/) */
    public function __construct(private PDO $pdo, private string $storageDir = '')
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** True once the PROCURA import has written real data: from then on this tool refuses to run. */
    public function blocked(): bool
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'import.procura_active'")->fetchColumn() > 0;
    }

    /** @return array<string,int> rows per table that would be removed */
    public function preview(): array
    {
        $out = [];
        foreach (self::TABLES as $t) { $out[$t] = (int)$this->pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(); }
        return $out;
    }

    /** @return array<string,int> rows removed per table */
    public function run(?string $actorMembershipId, ?string $ip = null, ?string $userAgent = null): array
    {
        if ($this->blocked()) { throw new RuntimeException('The PROCURA import has already been run; this clean-up is no longer allowed.'); }
        $org = (string)$this->pdo->query('SELECT organization_id FROM requisitions UNION SELECT organization_id FROM requisition_items LIMIT 1')->fetchColumn();
        $files = $this->pdo->query('SELECT organization_id, file_name FROM delivery_photos')->fetchAll(PDO::FETCH_NUM);
        $out = [];
        $this->pdo->beginTransaction();
        try {
            foreach (self::TABLES as $t) { $out[$t] = (int)$this->pdo->exec("DELETE FROM `$t`"); }
            if ($org !== '') {
                $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, NULL, ?, NULL, ?, ?, NOW())')
                    ->execute([UserAdmin::uuid(), $org, $actorMembershipId, 'needs.reset', 'requisitions', json_encode(['deleted' => $out], JSON_UNESCAPED_UNICODE), $ip, $userAgent === null ? null : substr($userAgent, 0, 500)]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        // receipt photo files of the removed test deliveries (after the commit; a missing file is not an error)
        if ($this->storageDir !== '') {
            foreach ($files as [$o, $name]) {
                $f = rtrim($this->storageDir, '/') . '/delivery-photos/' . basename((string)$o) . '/' . basename((string)$name);
                if (is_file($f)) { @unlink($f); }
            }
        }
        return $out;
    }
}
