<?php
declare(strict_types=1);

namespace Orba\Infra;

use PDO;
use RuntimeException;

/**
 * Applies numbered SQL files from database/migrations (ADR-0003).
 * Used by the Super Admin page and by tools; never edits released files:
 * a changed checksum of an applied file stops everything.
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** @return list<array{name:string,checksum:string,status:string}> status: applied|pending|changed */
    public function status(): array
    {
        $applied = $this->applied();
        $out = [];
        foreach ($this->files() as $name => $path) {
            $sum = hash_file('sha256', $path);
            $state = !isset($applied[$name]) ? 'pending' : ($applied[$name] === $sum ? 'applied' : 'changed');
            $out[] = ['name' => $name, 'checksum' => $sum, 'status' => $state];
        }
        return $out;
    }

    /** @return list<string> names applied in this run */
    public function run(): array
    {
        $status = $this->status();
        foreach ($status as $s) {
            if ($s['status'] === 'changed') {
                throw new RuntimeException("Migration {$s['name']} was changed after it was applied; refusing to continue.");
            }
        }
        $lock = $this->pdo->query("SELECT GET_LOCK('orba_migrations', 5)")->fetchColumn();
        if ((int)$lock !== 1) {
            throw new RuntimeException('Another migration run is in progress.');
        }
        $done = [];
        try {
            $this->ensureTable();
            foreach ($status as $s) {
                if ($s['status'] !== 'pending') {
                    continue;
                }
                $sql = (string)file_get_contents($this->dir . '/' . $s['name']);
                $this->pdo->exec($sql); // DDL commits implicitly; one file = one step, logged only after success
                $st = $this->pdo->prepare('INSERT INTO schema_migrations (migration, checksum, applied_at) VALUES (?, ?, NOW())');
                $st->execute([$s['name'], $s['checksum']]);
                $done[] = $s['name'];
            }
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('orba_migrations')");
        }
        return $done;
    }

    /** @return array<string,string> name => checksum */
    private function applied(): array
    {
        $exists = $this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'schema_migrations'")->fetchColumn();
        if ((int)$exists === 0) {
            return [];
        }
        return $this->pdo->query('SELECT migration, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            migration varchar(190) NOT NULL PRIMARY KEY,
            checksum char(64) NOT NULL,
            applied_at datetime NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return array<string,string> */
    private function files(): array
    {
        $files = glob($this->dir . '/[0-9][0-9][0-9][0-9]_*.sql') ?: [];
        sort($files);
        $out = [];
        foreach ($files as $f) {
            $out[basename($f)] = $f;
        }
        return $out;
    }
}
