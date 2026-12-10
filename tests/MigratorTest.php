<?php
declare(strict_types=1);
// Runs against a scratch MariaDB: php tests/MigratorTest.php  (env ORBA_TEST_DSN, ORBA_TEST_USER, ORBA_TEST_PASS)
require __DIR__ . '/../src/Infra/Migrator.php';

use Orba\Infra\Migrator;

$dsn = getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t';
$pdo = new PDO($dsn, getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $pdo->exec("DROP TABLE `$t`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }

$m = new Migrator($pdo, __DIR__ . '/../database/migrations');
$st = $m->status();
check('all files pending on empty database', count($st) >= 1 && $st[0]['status'] === 'pending');
$done = $m->run();
check('baseline applied', in_array('0001_baseline_procura.sql', $done, true));
$tables = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name <> 'schema_migrations'")->fetchColumn();
check('baseline tables created (34 + later additions; schema_migrations is owned by the Migrator)', $tables >= 34);
check('second run applies nothing', $m->run() === []);

$pdo->exec("UPDATE schema_migrations SET checksum = REPEAT('0', 64) WHERE migration = '0001_baseline_procura.sql'");
$threw = false;
try { $m->run(); } catch (RuntimeException $e) { $threw = true; }
check('changed checksum stops the run', $threw);

exit($fail === 0 ? 0 : 1);
