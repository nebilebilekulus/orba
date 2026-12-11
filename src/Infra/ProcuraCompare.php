<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;
use RuntimeException;

/**
 * Rehearsal for the final move from PROCURA: compares a fresh PROCURA dump with what ORBA already holds, row by row (by primary key).
 * Writes nothing to ORBA tables: the dump is loaded into TEMPORARY copies of the tables, which vanish with the connection.
 */
final class ProcuraCompare
{
    /** Tables whose ORBA-only rows would be replaced at the cut-over (everything the kids enter day to day). */
    private const TRANSACTIONAL = ['requisitions', 'requisition_items', 'requisition_status_history', 'purchase_orders', 'purchase_order_items', 'purchase_order_allocations', 'deliveries', 'delivery_items', 'delivery_allocations'];

    public function __construct(private PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** @return array<string,mixed> */
    public function compare(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) { throw new RuntimeException('Dump file not readable'); }
        $sql = (string)file_get_contents($path);
        $parsed = ProcuraImporter::parse($sql);
        if ($parsed === []) { throw new RuntimeException('No INSERT statements found in the dump'); }
        @set_time_limit(300);
        $report = ['file_sha256' => hash('sha256', $sql), 'tables' => [], 'notes' => [], 'problems' => []];
        $loaded = [];
        try {
            foreach ($parsed as $table => $p) {
                if ($table === 'schema_migrations') { continue; }
                $exists = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
                $exists->execute([$table]);
                if (!(int)$exists->fetchColumn()) { $report['problems'][] = "Table `$table` does not exist in ORBA."; continue; }
                $tmp = '_src_' . $table;
                $this->pdo->exec("DROP TEMPORARY TABLE IF EXISTS `$tmp`");
                $this->pdo->exec("CREATE TEMPORARY TABLE `$tmp` LIKE `$table`");
                $loaded[$table] = $tmp;
                $cols = null;
                foreach ($p['statements'] as $stmt) {
                    if ($cols === null && preg_match('/^INSERT INTO `[^`]+` \(([^)]*)\) VALUES/', $stmt, $m)) { $cols = array_map(static fn($c) => trim($c, " `"), explode(',', $m[1])); }
                    $this->pdo->exec('INSERT INTO `' . $tmp . '`' . substr($stmt, strlen('INSERT INTO `' . $table . '`')));
                }
                $report['tables'][$table] = $this->tableStats($table, $tmp, $cols);
            }
            ksort($report['tables']);
            $report['notes'] = $this->notes($loaded);
            $report['role_differences'] = isset($loaded['membership_roles'], $loaded['memberships'], $loaded['users']) ? $this->roleDifferences($loaded['membership_roles']) : [];
        } finally {
            foreach ($loaded as $tmp) { $this->pdo->exec("DROP TEMPORARY TABLE IF EXISTS `$tmp`"); }
        }
        $report['ok'] = $report['problems'] === [];
        return $report;
    }

    /** @return list<string> */
    private function pk(string $table): array
    {
        $st = $this->pdo->prepare("SELECT column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = 'PRIMARY' ORDER BY seq_in_index");
        $st->execute([$table]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return array{source:int,orba:int,same:int,changed:int,new:int,only_orba:int,columns:array<string,int>,newer:array{procura:int,orba:int}} */
    private function tableStats(string $table, string $tmp, ?array $cols): array
    {
        $pk = $this->pk($table);
        $real = $this->pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . $this->pdo->quote($table))->fetchAll(PDO::FETCH_COLUMN);
        $cmp = array_values(array_intersect($cols ?? $real, $real));
        $source = (int)$this->pdo->query("SELECT COUNT(*) FROM `$tmp`")->fetchColumn();
        $orba = (int)$this->pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        $none = ['columns' => [], 'newer' => ['procura' => 0, 'orba' => 0]];
        if ($pk === []) { return ['source' => $source, 'orba' => $orba, 'same' => 0, 'changed' => 0, 'new' => 0, 'only_orba' => 0] + $none; }
        $on = implode(' AND ', array_map(static fn($c) => "s.`$c` = o.`$c`", $pk));
        $eq = implode(' AND ', array_map(static fn($c) => "s.`$c` <=> o.`$c`", $cmp));
        $both = (int)$this->pdo->query("SELECT COUNT(*) FROM `$tmp` s JOIN `$table` o ON $on")->fetchColumn();
        $same = (int)$this->pdo->query("SELECT COUNT(*) FROM `$tmp` s JOIN `$table` o ON $on WHERE $eq")->fetchColumn();
        $out = ['source' => $source, 'orba' => $orba, 'same' => $same, 'changed' => $both - $same, 'new' => $source - $both, 'only_orba' => $orba - $both] + $none;
        if ($out['changed'] > 0) {
            // which columns differ (names and counts only, never values) and which side was changed last
            foreach (array_diff($cmp, $pk) as $c) {
                $n = (int)$this->pdo->query("SELECT COUNT(*) FROM `$tmp` s JOIN `$table` o ON $on WHERE NOT (s.`$c` <=> o.`$c`)")->fetchColumn();
                if ($n > 0) { $out['columns'][$c] = $n; }
            }
            if (in_array('updated_at', $cmp, true)) {
                $out['newer']['procura'] = (int)$this->pdo->query("SELECT COUNT(*) FROM `$tmp` s JOIN `$table` o ON $on WHERE NOT ($eq) AND s.updated_at > o.updated_at")->fetchColumn();
                $out['newer']['orba'] = (int)$this->pdo->query("SELECT COUNT(*) FROM `$tmp` s JOIN `$table` o ON $on WHERE NOT ($eq) AND o.updated_at > s.updated_at")->fetchColumn();
            }
        }
        return $out;
    }

    /** @param array<string,string> $t table => temporary copy @return list<array{key:string,count:int}> */
    private function notes(array $t): array
    {
        $n = [];
        $add = function (string $key, string $sql) use (&$n): void { $n[] = ['key' => $key, 'count' => (int)$this->pdo->query($sql)->fetchColumn()]; };
        $has = static fn(string ...$names) => count(array_intersect_key(array_flip($names), $t)) === count($names);
        if ($has('requisition_items')) {
            $s = $t['requisition_items'];
            $add('new_needs', "SELECT COUNT(*) FROM `$s` s LEFT JOIN requisition_items o ON o.id = s.id WHERE o.id IS NULL");
            $add('needs_status_changed', "SELECT COUNT(*) FROM `$s` s JOIN requisition_items o ON o.id = s.id WHERE s.status <> o.status");
            $add('needs_only_orba', "SELECT COUNT(*) FROM requisition_items o LEFT JOIN `$s` s ON s.id = o.id WHERE s.id IS NULL");
        }
        if ($has('purchase_orders')) {
            $s = $t['purchase_orders'];
            $add('new_orders', "SELECT COUNT(*) FROM `$s` s LEFT JOIN purchase_orders o ON o.id = s.id WHERE o.id IS NULL");
            $add('orders_status_changed', "SELECT COUNT(*) FROM `$s` s JOIN purchase_orders o ON o.id = s.id WHERE s.status <> o.status");
        }
        if ($has('deliveries')) { $s = $t['deliveries']; $add('new_deliveries', "SELECT COUNT(*) FROM `$s` s LEFT JOIN deliveries o ON o.id = s.id WHERE o.id IS NULL"); }
        if ($has('users')) {
            $s = $t['users'];
            $add('new_users', "SELECT COUNT(*) FROM `$s` s LEFT JOIN users o ON o.id = s.id WHERE o.id IS NULL");
            $add('users_only_orba', "SELECT COUNT(*) FROM users o LEFT JOIN `$s` s ON s.id = o.id WHERE s.id IS NULL");
        }
        if ($has('suppliers')) {
            $s = $t['suppliers'];
            $add('new_suppliers', "SELECT COUNT(*) FROM `$s` s LEFT JOIN suppliers o ON o.id = s.id WHERE o.id IS NULL");
            $add('suppliers_merged_in_orba', "SELECT COUNT(*) FROM `$s` s JOIN supplier_merges m ON m.merged_supplier_id = s.id");
        }
        if ($has('products')) { $s = $t['products']; $add('new_products', "SELECT COUNT(*) FROM `$s` s LEFT JOIN products o ON o.id = s.id WHERE o.id IS NULL"); }
        // dump rows that still point at a supplier merged in ORBA: they would be redirected to the kept supplier at the cut-over
        foreach ([['requisition_items', 'selected_supplier_id'], ['purchase_orders', 'supplier_id'], ['product_suppliers', 'supplier_id']] as [$tab, $col]) {
            if ($has($tab)) { $add("refs_merged_$tab", "SELECT COUNT(*) FROM `{$t[$tab]}` s JOIN supplier_merges m ON m.merged_supplier_id = s.`$col`"); }
        }
        // rows created only in ORBA in the day-to-day tables (test entries): replaced at the cut-over
        foreach (self::TRANSACTIONAL as $tab) {
            if (isset($t[$tab])) {
                $pk = $this->pk($tab);
                if ($pk === []) { continue; }
                $on = implode(' AND ', array_map(static fn($c) => "s.`$c` = o.`$c`", $pk));
                $add("only_orba_$tab", "SELECT COUNT(*) FROM `$tab` o LEFT JOIN `{$t[$tab]}` s ON $on WHERE s.`{$pk[0]}` IS NULL");
            }
        }
        return $n;
    }

    /**
     * Role assignments that differ between the dump and ORBA: "who has which role only in PROCURA / only in ORBA" (names, no e-mails).
     * @return list<array{side:string,person:string,role:string}>
     */
    private function roleDifferences(string $tmp): array
    {
        $out = [];
        $q = "SELECT 'procura' AS side, u.full_name AS person, COALESCE(r.name, s.role_id) AS role FROM `$tmp` s
                LEFT JOIN membership_roles o ON o.membership_id = s.membership_id AND o.role_id = s.role_id AND o.organization_id = s.organization_id
                LEFT JOIN memberships m ON m.id = s.membership_id LEFT JOIN users u ON u.id = m.user_id LEFT JOIN roles r ON r.id = s.role_id
               WHERE o.role_id IS NULL
              UNION ALL
              SELECT 'orba', u.full_name, COALESCE(r.name, o.role_id) FROM membership_roles o
                LEFT JOIN `$tmp` s ON o.membership_id = s.membership_id AND o.role_id = s.role_id AND o.organization_id = s.organization_id
                LEFT JOIN memberships m ON m.id = o.membership_id LEFT JOIN users u ON u.id = m.user_id LEFT JOIN roles r ON r.id = o.role_id
               WHERE s.role_id IS NULL
               ORDER BY 2, 1";
        foreach ($this->pdo->query($q)->fetchAll(PDO::FETCH_ASSOC) as $r) { $out[] = ['side' => $r['side'], 'person' => (string)$r['person'], 'role' => (string)$r['role']]; }
        return $out;
    }
}
