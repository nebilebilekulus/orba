<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;
use RuntimeException;

/**
 * Imports the data of a PROCURA phpMyAdmin dump (INSERT statements only) into an empty ORBA database.
 * Ids and password hashes stay as they are. The dump is read-only input; nothing is deleted anywhere.
 * See docs/en/MIGRATION-PLAN.md.
 */
final class ProcuraImporter
{
    /** Tables that ORBA owns itself and never takes from the dump. */
    private const SKIP = ['schema_migrations'];

    public function __construct(private PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Split the dump into INSERT statements and count rows per table.
     * @return array<string,array{statements:list<string>,rows:int}>
     */
    public static function parse(string $sql): array
    {
        $out = [];
        $len = strlen($sql);
        $pos = 0;
        while (($at = strpos($sql, 'INSERT INTO `', $pos)) !== false) {
            // Only at the start of a line (a string value could contain the same words).
            if ($at > 0 && $sql[$at - 1] !== "\n") { $pos = $at + 1; continue; }
            $tableEnd = strpos($sql, '`', $at + 13);
            $table = substr($sql, $at + 13, $tableEnd - $at - 13);
            $i = strpos($sql, ' VALUES', $tableEnd);
            if ($i === false) { throw new RuntimeException("Malformed INSERT for $table"); }
            $i += 7;
            $rows = 0; $depth = 0; $inStr = false;
            for (; $i < $len; $i++) {
                $c = $sql[$i];
                if ($inStr) {
                    if ($c === '\\') { $i++; } elseif ($c === "'") { $inStr = false; }
                    continue;
                }
                if ($c === "'") { $inStr = true; }
                elseif ($c === '(') { if ($depth === 0) { $rows++; } $depth++; }
                elseif ($c === ')') { $depth--; }
                elseif ($c === ';' && $depth === 0) { break; }
            }
            $out[$table]['statements'][] = substr($sql, $at, $i - $at + 1);
            $out[$table]['rows'] = ($out[$table]['rows'] ?? 0) + $rows;
            $pos = $i + 1;
        }
        return $out;
    }

    /** @return array<string,mixed> report; writes nothing */
    public function dryRun(string $path): array
    {
        [$parsed, $sha] = $this->load($path);
        $report = ['file_sha256' => $sha, 'tables' => [], 'problems' => []];
        $target = $this->targetTables();
        foreach ($parsed as $table => $p) {
            if (in_array($table, self::SKIP, true)) { continue; }
            $row = ['source_rows' => $p['rows'], 'target_rows' => null];
            if (!isset($target[$table])) {
                $report['problems'][] = "Table `$table` does not exist in ORBA (run migrations first).";
            } else {
                $row['target_rows'] = (int)$this->pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
                if ($row['target_rows'] > 0) { $report['problems'][] = "Table `$table` is not empty ({$row['target_rows']} rows): import needs an empty ORBA database."; }
            }
            $report['tables'][$table] = $row;
        }
        ksort($report['tables']);
        $report['ok'] = $report['problems'] === [];
        return $report;
    }

    /** @return array<string,mixed> report with counts after import; throws and rolls back on any mismatch */
    public function run(string $path): array
    {
        $report = $this->dryRun($path);
        if (!$report['ok']) { throw new RuntimeException('Dry run found problems: ' . implode(' | ', $report['problems'])); }
        [$parsed] = $this->load($path);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->pdo->beginTransaction();
        try {
            foreach ($parsed as $table => $p) {
                if (in_array($table, self::SKIP, true)) { continue; }
                foreach ($p['statements'] as $stmt) { $this->pdo->exec($stmt); }
            }
            foreach ($report['tables'] as $table => &$row) {
                $row['imported_rows'] = (int)$this->pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
                if ($row['imported_rows'] !== $row['source_rows']) {
                    throw new RuntimeException("Count mismatch in `$table`: source {$row['source_rows']}, target {$row['imported_rows']}");
                }
            }
            unset($row);
            $this->assertIntegrity();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        $report['imported'] = true;
        return $report;
    }

    /** Every foreign key must point at an existing row (checks were off during the import). */
    private function assertIntegrity(): void
    {
        $sql = "SELECT k.TABLE_NAME t, k.CONSTRAINT_NAME c, GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION) cols,
                       k.REFERENCED_TABLE_NAME rt, GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION) rcols
                  FROM information_schema.KEY_COLUMN_USAGE k
                 WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL
                 GROUP BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.REFERENCED_TABLE_NAME";
        foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $fk) {
            $cols = explode(',', $fk['cols']); $rcols = explode(',', $fk['rcols']);
            $on = []; $notNull = [];
            foreach ($cols as $i => $c) { $on[] = "c.`$c` = p.`{$rcols[$i]}`"; $notNull[] = "c.`$c` IS NOT NULL"; }
            $q = "SELECT COUNT(*) FROM `{$fk['t']}` c LEFT JOIN `{$fk['rt']}` p ON " . implode(' AND ', $on)
               . ' WHERE ' . implode(' AND ', $notNull) . " AND p.`{$rcols[0]}` IS NULL";
            $orphans = (int)$this->pdo->query($q)->fetchColumn();
            if ($orphans > 0) { throw new RuntimeException("Integrity: $orphans orphan rows in `{$fk['t']}` ({$fk['c']})"); }
        }
    }

    /** @return array{0:array<string,array{statements:list<string>,rows:int}>,1:string} */
    private function load(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) { throw new RuntimeException('Dump file not readable'); }
        $sql = (string)file_get_contents($path);
        $parsed = self::parse($sql);
        if ($parsed === []) { throw new RuntimeException('No INSERT statements found in the dump'); }
        return [$parsed, hash('sha256', $sql)];
    }

    /** @return array<string,true> */
    private function targetTables(): array
    {
        $out = [];
        foreach ($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $out[$t] = true; }
        return $out;
    }
}
