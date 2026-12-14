<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;
use RuntimeException;

/**
 * Cut-over import from PROCURA (docs/en/MIGRATION-PLAN.md): only the whole chain of ACTIVE needs is taken from a fresh dump
 * (needs, their status history and quantity adjustments, the orders that serve them, goods receipts). Products, suppliers, product-supplier
 * links, people, locations, audit log and everything else stay exactly as they are in ORBA.
 *
 * - analyze() is the rehearsal: the dump is loaded into TEMPORARY tables, nothing in ORBA is written.
 * - run() repeats the analysis and, only when it found no problem, inserts the chain in one transaction. Rows whose id already exists in ORBA are
 *   left untouched (so a second run does not duplicate anything). Nothing is ever updated or deleted.
 * - Every product, unit, location, person and supplier the chain points at must already exist in ORBA; what is missing is listed, never imported silently.
 *   A supplier merged in ORBA is redirected to the kept one. A product-supplier link that ORBA does not have becomes NULL on the order line.
 */
final class ProcuraActiveChain
{
    /** Same list as Needs::OPEN (kept here so the class has no dependencies). */
    public const OPEN = ['requested', 'awaiting_approval', 'ordered_pending_delivery', 'partially_delivered'];

    /** Chain tables, parents first (also the insert order). */
    private const CHAIN = ['requisitions', 'requisition_items', 'requisition_status_history', 'requisition_quantity_adjustments',
        'purchase_orders', 'purchase_order_items', 'purchase_order_allocations', 'deliveries', 'delivery_items', 'delivery_allocations'];
    /** Loaded from the dump only to put names next to ids in the report. */
    private const LOOKUP = ['products', 'suppliers', 'locations', 'memberships', 'users'];

    /** [table, column, referenced table, nullable] checked against ORBA. */
    private const REFS = [
        ['requisitions', 'organization_id', 'organizations', false],
        ['requisitions', 'location_id', 'locations', false],
        ['requisitions', 'requested_by_membership_id', 'memberships', false],
        ['requisition_items', 'product_id', 'products', false],
        ['requisition_items', 'unit_id', 'units_of_measure', false],
        ['requisition_items', 'selected_supplier_id', 'suppliers', true],
        ['requisition_status_history', 'changed_by_membership_id', 'memberships', false],
        ['requisition_quantity_adjustments', 'requested_by_membership_id', 'memberships', false],
        ['requisition_quantity_adjustments', 'approved_by_membership_id', 'memberships', true],
        ['purchase_orders', 'supplier_id', 'suppliers', false],
        ['purchase_orders', 'created_by_membership_id', 'memberships', false],
        ['purchase_order_items', 'product_id', 'products', false],
        ['purchase_order_items', 'unit_id', 'units_of_measure', false],
        ['deliveries', 'received_at_location_id', 'locations', false],
        ['deliveries', 'received_by_membership_id', 'memberships', false],
        ['deliveries', 'stock_entered_by_membership_id', 'memberships', true],
        ['deliveries', 'stock_delegated_to_membership_id', 'memberships', true],
        ['deliveries', 'confirmed_by_membership_id', 'memberships', true],
        ['delivery_items', 'unit_id', 'units_of_measure', false],
        ['delivery_allocations', 'destination_location_id', 'locations', false],
    ];

    /** @var list<string> temporary tables created by this instance */
    private array $temps = [];

    public function __construct(private PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** Rehearsal: writes nothing to ORBA tables. @return array<string,mixed> */
    public function analyze(string $path): array
    {
        try { return $this->prepare($path); } finally { $this->cleanup(); }
    }

    /**
     * Real import. Throws (and writes nothing) when the rehearsal found any problem or any insert fails.
     * @return array<string,mixed> the report with `imported` counts
     */
    public function run(string $path, ?string $actorMembershipId = null, ?string $ip = null, ?string $userAgent = null): array
    {
        try {
            $report = $this->prepare($path);
            if (!$report['ok']) { throw new RuntimeException('Rehearsal found problems: ' . implode(' | ', array_slice($report['problems'], 0, 5))); }
            $this->pdo->beginTransaction();
            try {
                $report['imported'] = $this->apply($report, $actorMembershipId, $ip, $userAgent);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
                throw $e;
            }
            return $report;
        } finally { $this->cleanup(); }
    }

    /** @return array<string,mixed> */
    private function prepare(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) { throw new RuntimeException('Dump file not readable'); }
        @set_time_limit(300);
        $sql = (string)file_get_contents($path);
        $parsed = ProcuraImporter::parse($sql);
        if ($parsed === []) { throw new RuntimeException('No INSERT statements found in the dump'); }
        $report = ['file_sha256' => hash('sha256', $sql), 'tables' => [], 'problems' => [], 'warnings' => [], 'missing' => [], 'status_counts' => []];
        unset($sql);

        $present = $this->loadDump($parsed, $report);
        foreach (['requisitions', 'requisition_items'] as $need) {
            if (!isset($present[$need])) { $report['problems'][] = "The dump has no `$need` rows."; }
        }
        // chain tables the dump simply has no rows for (phpMyAdmin omits empty tables) are treated as empty
        foreach (self::CHAIN as $t) {
            if (!isset($present[$t]) && $this->realTableExists($t)) { $this->makeTemp($t); $present[$t] = true; }
        }
        if ($report['problems'] !== []) { $report['ok'] = false; return $report; }

        $this->select($report);
        $this->check($report);
        $report['ok'] = $report['problems'] === [];
        return $report;
    }

    /** @param array<string,array{statements:list<string>,rows:int}> $parsed @return array<string,true> */
    private function loadDump(array $parsed, array &$report): array
    {
        $present = [];
        foreach ($parsed as $table => $p) {
            $chain = in_array($table, self::CHAIN, true);
            if (!$chain && !in_array($table, self::LOOKUP, true)) { continue; }
            if (!$this->realTableExists($table)) {
                if ($chain) { $report['problems'][] = "Table `$table` does not exist in ORBA (run migrations first)."; }
                continue;
            }
            $tmp = $this->makeTemp($table);
            foreach ($p['statements'] as $stmt) { $this->pdo->exec('INSERT INTO `' . $tmp . '`' . substr($stmt, strlen('INSERT INTO `' . $table . '`'))); }
            $present[$table] = true;
        }
        return $present;
    }

    private function realTableExists(string $t): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $st->execute([$t]);
        return (int)$st->fetchColumn() > 0;
    }

    private function makeTemp(string $table): string
    {
        $tmp = '_ac_' . $table;
        $this->pdo->exec("DROP TEMPORARY TABLE IF EXISTS `$tmp`");
        $this->pdo->exec("CREATE TEMPORARY TABLE `$tmp` LIKE `$table`");
        $this->temps[] = $tmp;
        return $tmp;
    }

    private function makeSel(string $table): string
    {
        $tmp = '_ac_sel_' . $table;
        $this->pdo->exec("DROP TEMPORARY TABLE IF EXISTS `$tmp`");
        $this->pdo->exec("CREATE TEMPORARY TABLE `$tmp` (id CHAR(36) NOT NULL PRIMARY KEY) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->temps[] = $tmp;
        return $tmp;
    }

    private function cleanup(): void
    {
        foreach ($this->temps as $t) { $this->pdo->exec("DROP TEMPORARY TABLE IF EXISTS `$t`"); }
        $this->temps = [];
    }

    /** @param list<string> $ids */
    private function fillSel(string $sel, array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            $this->pdo->prepare("INSERT IGNORE INTO `$sel` (id) VALUES " . implode(',', array_fill(0, count($chunk), '(?)')))->execute($chunk);
        }
    }

    /** Decide which rows belong to the chain: active items, then everything connected to them until nothing new is added. */
    private function select(array &$report): void
    {
        $open = $this->openList();
        $itemReq = []; $reqItems = []; $seed = [];
        foreach ($this->pdo->query('SELECT id, requisition_id, status FROM `_ac_requisition_items`')->fetchAll(PDO::FETCH_NUM) as [$id, $rid, $status]) {
            $itemReq[$id] = $rid; $reqItems[$rid][] = $id;
            if (in_array($status, self::OPEN, true)) { $seed[$id] = true; }
        }
        $poiPo = []; $poPoi = [];
        foreach ($this->pdo->query('SELECT id, purchase_order_id FROM `_ac_purchase_order_items`')->fetchAll(PDO::FETCH_NUM) as [$id, $po]) { $poiPo[$id] = $po; $poPoi[$po][] = $id; }
        $itemPoi = []; $poiItems = [];
        foreach ($this->pdo->query('SELECT purchase_order_item_id, requisition_item_id FROM `_ac_purchase_order_allocations`')->fetchAll(PDO::FETCH_NUM) as [$poi, $item]) { $itemPoi[$item][] = $poi; $poiItems[$poi][] = $item; }
        $delPo = []; $poDel = [];
        foreach ($this->pdo->query('SELECT id, purchase_order_id FROM `_ac_deliveries`')->fetchAll(PDO::FETCH_NUM) as [$id, $po]) { $delPo[$id] = $po; $poDel[$po][] = $id; }
        $diDel = []; $delDi = []; $diPoi = [];
        foreach ($this->pdo->query('SELECT id, delivery_id, purchase_order_item_id FROM `_ac_delivery_items`')->fetchAll(PDO::FETCH_NUM) as [$id, $d, $poi]) { $diDel[$id] = $d; $delDi[$d][] = $id; $diPoi[$id] = $poi; }
        $itemDi = []; $diItems = [];
        foreach ($this->pdo->query('SELECT delivery_item_id, requisition_item_id FROM `_ac_delivery_allocations`')->fetchAll(PDO::FETCH_NUM) as [$di, $item]) { $itemDi[$item][] = $di; $diItems[$di][] = $item; }

        $report['seed_items'] = count($seed);
        $reqs = []; $items = []; $pos = []; $dels = [];
        $queue = array_keys($seed);
        foreach ($queue as $q) { $items[$q] = true; }
        $addItem = static function (string $id) use (&$items, &$queue): void { if (!isset($items[$id])) { $items[$id] = true; $queue[] = $id; } };
        $addPo = function (string $po) use (&$pos, &$poPoi, &$poDel, &$dels, &$delDi, &$diItems, &$poiItems, $addItem): void {
            if (isset($pos[$po])) { return; }
            $pos[$po] = true;
            foreach ($poPoi[$po] ?? [] as $poi) { foreach ($poiItems[$poi] ?? [] as $it) { $addItem($it); } }
            foreach ($poDel[$po] ?? [] as $d) {
                $dels[$d] = true;
                foreach ($delDi[$d] ?? [] as $di) { foreach ($diItems[$di] ?? [] as $it) { $addItem($it); } }
            }
        };
        for ($i = 0; $i < count($queue); $i++) {
            $item = $queue[$i];
            $rid = $itemReq[$item] ?? null;
            if ($rid !== null && !isset($reqs[$rid])) { $reqs[$rid] = true; foreach ($reqItems[$rid] as $sib) { $addItem($sib); } }
            foreach ($itemPoi[$item] ?? [] as $poi) { if (isset($poiPo[$poi])) { $addPo($poiPo[$poi]); } else { $report['problems'][] = "Order line $poi (allocated to a need in the chain) is missing in the dump."; } }
            foreach ($itemDi[$item] ?? [] as $di) {
                $d = $diDel[$di] ?? null;
                if ($d === null) { $report['problems'][] = "Receipt line $di (allocated to a need in the chain) is missing in the dump."; continue; }
                if (isset($delPo[$d])) { $addPo($delPo[$d]); }
            }
        }
        foreach (array_keys($items) as $id) { if (!isset($itemReq[$id])) { $report['problems'][] = "Need line $id is referenced by the chain but missing in the dump."; } }

        $s = [];
        foreach (['requisitions', 'requisition_items', 'purchase_orders', 'deliveries'] as $t) { $s[$t] = $this->makeSel($t); }
        $this->fillSel($s['requisitions'], array_map('strval', array_keys($reqs)));
        $this->fillSel($s['requisition_items'], array_map('strval', array_keys($items)));
        $this->fillSel($s['purchase_orders'], array_map('strval', array_keys($pos)));
        $this->fillSel($s['deliveries'], array_map('strval', array_keys($dels)));
        // rows hanging off the selected parents
        $derived = [
            ['requisition_status_history', 'h', 'requisition_item_id', 'requisition_items'],
            ['requisition_quantity_adjustments', 'h', 'requisition_item_id', 'requisition_items'],
            ['purchase_order_items', 'h', 'purchase_order_id', 'purchase_orders'],
            ['delivery_items', 'h', 'delivery_id', 'deliveries'],
        ];
        foreach ($derived as [$t, $a, $col, $parent]) {
            $s[$t] = $this->makeSel($t);
            $this->pdo->exec("INSERT INTO `{$s[$t]}` (id) SELECT $a.id FROM `_ac_$t` $a JOIN `{$s[$parent]}` p ON p.id = $a.`$col`");
        }
        foreach ([['purchase_order_allocations', 'purchase_order_item_id', 'purchase_order_items'], ['delivery_allocations', 'delivery_item_id', 'delivery_items']] as [$t, $col, $parent]) {
            $s[$t] = $this->makeSel($t);
            $this->pdo->exec("INSERT INTO `{$s[$t]}` (id) SELECT h.id FROM `_ac_$t` h JOIN `{$s[$parent]}` p ON p.id = h.`$col`");
        }

        $report['pulled'] = ['requisitions' => count($reqs) - (int)$this->scalar("SELECT COUNT(DISTINCT i.requisition_id) FROM `_ac_requisition_items` i WHERE i.status IN ($open)"),
            'items' => count($items) - count($seed)];
        foreach (self::CHAIN as $t) {
            $in = $this->scalar("SELECT COUNT(*) FROM `_ac_$t`");
            $sel = $this->scalar("SELECT COUNT(*) FROM `{$s[$t]}`");
            $already = $this->scalar("SELECT COUNT(*) FROM `{$s[$t]}` k JOIN `$t` r ON r.id = k.id");
            $report['tables'][$t] = ['in_dump' => $in, 'selected' => $sel, 'already' => $already, 'to_import' => $sel - $already];
        }
        foreach ($this->pdo->query("SELECT i.status, COUNT(*) FROM `_ac_requisition_items` i JOIN `{$s['requisition_items']}` k ON k.id = i.id LEFT JOIN requisition_items o ON o.id = i.id WHERE o.id IS NULL GROUP BY i.status ORDER BY i.status")->fetchAll(PDO::FETCH_NUM) as [$st, $n]) {
            $report['status_counts'][(string)$st] = (int)$n;
        }
        if ($report['seed_items'] === 0) { $report['warnings'][] = 'no_active_needs'; }
    }

    /** Everything the chain points at must exist in ORBA; collisions with what ORBA already holds are blocking. */
    private function check(array &$report): void
    {
        $sel = static fn(string $t) => "`_ac_sel_$t`";
        foreach (self::REFS as [$t, $col, $ref, $nullable]) {
            if ($t === 'requisitions' && $col === 'organization_id') {
                $orgs = $this->pdo->query("SELECT DISTINCT s.organization_id FROM `_ac_requisitions` s JOIN {$sel('requisitions')} k ON k.id = s.id")->fetchAll(PDO::FETCH_COLUMN);
                if (count($orgs) > 1) { $report['problems'][] = 'The chain belongs to more than one organization.'; }
            }
            $extra = $ref === 'suppliers' ? " AND NOT EXISTS (SELECT 1 FROM supplier_merges m WHERE m.organization_id = s.organization_id AND m.merged_supplier_id = s.`$col`)" : '';
            $q = "SELECT s.`$col`, COUNT(*) FROM `_ac_$t` s JOIN {$sel($t)} k ON k.id = s.id LEFT JOIN `$t` x ON x.id = s.id LEFT JOIN `$ref` r ON r.id = s.`$col`
                   WHERE x.id IS NULL AND s.`$col` IS NOT NULL AND r.id IS NULL$extra GROUP BY s.`$col` ORDER BY COUNT(*) DESC";
            foreach ($this->pdo->query($q)->fetchAll(PDO::FETCH_NUM) as [$id, $n]) {
                $key = $ref . '|' . $id;
                if (!isset($report['missing'][$key])) { $report['missing'][$key] = ['kind' => $ref, 'id' => (string)$id, 'name' => $this->nameOf($ref, (string)$id), 'uses' => 0, 'where' => []]; }
                $report['missing'][$key]['uses'] += (int)$n;
                $report['missing'][$key]['where'][$t . '.' . $col] = (int)$n;
            }
        }
        $report['missing'] = array_values($report['missing']);
        foreach ($report['missing'] as $m) { $report['problems'][] = "Missing in ORBA: {$m['kind']} {$m['id']}" . ($m['name'] ? " ({$m['name']})" : '') . " is used by {$m['uses']} rows."; }

        // links and merged suppliers (information, not blocking)
        $report['redirected_suppliers'] = $this->scalar("SELECT COUNT(*) FROM `_ac_requisition_items` s JOIN {$sel('requisition_items')} k ON k.id = s.id LEFT JOIN requisition_items x ON x.id = s.id JOIN supplier_merges m ON m.organization_id = s.organization_id AND m.merged_supplier_id = s.selected_supplier_id WHERE x.id IS NULL")
            + $this->scalar("SELECT COUNT(*) FROM `_ac_purchase_orders` s JOIN {$sel('purchase_orders')} k ON k.id = s.id LEFT JOIN purchase_orders x ON x.id = s.id JOIN supplier_merges m ON m.organization_id = s.organization_id AND m.merged_supplier_id = s.supplier_id WHERE x.id IS NULL");
        $report['unlinked_order_lines'] = $this->scalar("SELECT COUNT(*) FROM `_ac_purchase_order_items` s JOIN {$sel('purchase_order_items')} k ON k.id = s.id LEFT JOIN purchase_order_items x ON x.id = s.id LEFT JOIN product_suppliers ps ON ps.id = s.product_supplier_id WHERE x.id IS NULL AND s.product_supplier_id IS NOT NULL AND ps.id IS NULL");

        // numbers that ORBA already uses for another row
        foreach ([['requisitions', 'request_number'], ['purchase_orders', 'order_number']] as [$t, $col]) {
            $n = $this->scalar("SELECT COUNT(*) FROM `_ac_$t` s JOIN {$sel($t)} k ON k.id = s.id JOIN `$t` o ON o.organization_id = s.organization_id AND o.`$col` = s.`$col` AND o.id <> s.id");
            $report['collisions'][$t] = $n;
            if ($n > 0) { $report['problems'][] = "$n rows in `$t` have a number (`$col`) that ORBA already uses for another row."; }
        }
        // rows that exist in ORBA with a different status (never changed, only reported)
        $report['already_differs'] = $this->scalar("SELECT COUNT(*) FROM `_ac_requisition_items` s JOIN {$sel('requisition_items')} k ON k.id = s.id JOIN requisition_items o ON o.id = s.id WHERE o.status <> s.status");

        // two open needs for one product at one location would defeat the duplicate rule
        $open = $this->openList();
        $dup = $this->pdo->query("SELECT s.product_id, h.location_id, COUNT(*) FROM `_ac_requisition_items` s JOIN {$sel('requisition_items')} k ON k.id = s.id LEFT JOIN requisition_items x ON x.id = s.id
                JOIN `_ac_requisitions` h ON h.id = s.requisition_id
                JOIN requisition_items o ON o.organization_id = s.organization_id AND o.product_id = s.product_id AND o.id <> s.id AND o.status IN ($open)
                JOIN requisitions oh ON oh.id = o.requisition_id AND oh.location_id = h.location_id
               WHERE x.id IS NULL AND s.status IN ($open) GROUP BY s.product_id, h.location_id LIMIT 30")->fetchAll(PDO::FETCH_NUM);
        $report['open_duplicates'] = [];
        foreach ($dup as [$pid, $lid, $n]) { $report['open_duplicates'][] = ['product' => $this->nameOf('products', (string)$pid) ?? (string)$pid, 'location' => $this->nameOf('locations', (string)$lid) ?? (string)$lid, 'count' => (int)$n]; }
        if ($report['open_duplicates'] !== []) { $report['problems'][] = count($report['open_duplicates']) . ' product/location pairs already have an open need in ORBA (cancel or finish it in ORBA first).'; }
        $report['orba_open_not_in_chain'] = $this->scalar("SELECT COUNT(*) FROM requisition_items o LEFT JOIN {$sel('requisition_items')} k ON k.id = o.id WHERE k.id IS NULL AND o.status IN ($open)");
    }

    /** @return array<string,int> imported rows per table */
    private function apply(array $report, ?string $actor, ?string $ip, ?string $ua): array
    {
        $out = [];
        $supplierMerge = static fn(string $c) => "COALESCE((SELECT m.kept_supplier_id FROM supplier_merges m WHERE m.organization_id = s.organization_id AND m.merged_supplier_id = s.`$c`), s.`$c`)";
        $custom = [
            'requisition_items' => ['selected_supplier_id' => $supplierMerge('selected_supplier_id')],
            'purchase_orders' => ['supplier_id' => $supplierMerge('supplier_id')],
            'purchase_order_items' => ['product_supplier_id' => '(SELECT ps.id FROM product_suppliers ps WHERE ps.id = s.product_supplier_id)'],
        ];
        foreach (self::CHAIN as $t) {
            $cols = $this->pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . $this->pdo->quote($t) . ' ORDER BY ordinal_position')->fetchAll(PDO::FETCH_COLUMN);
            $list = '`' . implode('`, `', $cols) . '`';
            $sel = implode(', ', array_map(static fn($c) => $custom[$t][$c] ?? "s.`$c`", $cols));
            $n = $this->pdo->exec("INSERT INTO `$t` ($list) SELECT $sel FROM `_ac_$t` s JOIN `_ac_sel_$t` k ON k.id = s.id LEFT JOIN `$t` x ON x.id = s.id WHERE x.id IS NULL");
            $out[$t] = (int)$n;
            if ($out[$t] !== $report['tables'][$t]['to_import']) { throw new RuntimeException("Count mismatch in `$t`: expected {$report['tables'][$t]['to_import']}, inserted $out[$t]"); }
            $present = $this->scalar("SELECT COUNT(*) FROM `_ac_sel_$t` k JOIN `$t` r ON r.id = k.id");
            if ($present !== $report['tables'][$t]['selected']) { throw new RuntimeException("Verification failed in `$t`: $present of {$report['tables'][$t]['selected']} rows present"); }
        }
        $open = $this->openList();
        $out['requisition_demand_locks'] = (int)$this->pdo->exec("INSERT IGNORE INTO requisition_demand_locks (organization_id, location_id, product_id, created_at)
            SELECT DISTINCT s.organization_id, h.location_id, s.product_id, NOW() FROM `_ac_requisition_items` s JOIN `_ac_sel_requisition_items` k ON k.id = s.id JOIN `_ac_requisitions` h ON h.id = s.requisition_id WHERE s.status IN ($open)");
        $org = (string)$this->pdo->query('SELECT s.organization_id FROM `_ac_requisitions` s JOIN `_ac_sel_requisitions` k ON k.id = s.id LIMIT 1')->fetchColumn();
        if ($org !== '') {
            $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, NOW())')
                ->execute([UserAdmin::uuid(), $org, $actor, 'import.procura_active', 'procura_import',
                    json_encode(['sha256' => $report['file_sha256'], 'imported' => $out, 'seed_items' => $report['seed_items'], 'redirected_suppliers' => $report['redirected_suppliers'], 'unlinked_order_lines' => $report['unlinked_order_lines']], JSON_UNESCAPED_UNICODE),
                    $ip, $ua === null ? null : substr($ua, 0, 500)]);
        }
        return $out;
    }

    private function openList(): string { return "'" . implode("','", self::OPEN) . "'"; }

    private function scalar(string $sql): int { return (int)$this->pdo->query($sql)->fetchColumn(); }

    /** Name of a referenced row from the dump's own lookup tables (names only; e-mails never leave the temporary table). */
    private function nameOf(string $kind, string $id): ?string
    {
        $q = match ($kind) {
            'products', 'suppliers', 'locations' => ["SELECT name FROM `_ac_$kind` WHERE id = ?"],
            'memberships' => ['SELECT u.full_name FROM `_ac_memberships` m JOIN `_ac_users` u ON u.id = m.user_id WHERE m.id = ?'],
            default => [],
        };
        if ($q === []) { return null; }
        $needs = $kind === 'memberships' ? ['_ac_memberships', '_ac_users'] : ['_ac_' . $kind];
        foreach ($needs as $n) { if (!in_array($n, $this->temps, true)) { return null; } }
        $st = $this->pdo->prepare($q[0]);
        $st->execute([$id]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string)$v;
    }
}
