<?php
declare(strict_types=1);
// php tests/ImporterTest.php  (scratch MariaDB, see MigratorTest for env vars)
require __DIR__ . '/../src/Infra/Migrator.php';
require __DIR__ . '/../src/Infra/ProcuraImporter.php';

use Orba\Infra\{Migrator, ProcuraImporter};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$reset = function () use ($pdo): void {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    (new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();
};
$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
$reset();
$imp = new ProcuraImporter($pdo);
$dump = __DIR__ . '/fixtures/mini_dump.sql';

$p = ProcuraImporter::parse((string)file_get_contents($dump));
check('parser counts rows per table (string contents do not confuse it)', $p['users']['rows'] === 2 && $p['memberships']['rows'] === 2 && $p['organizations']['rows'] === 1);

$d = $imp->dryRun($dump);
check('dry run is ok on an empty database and skips schema_migrations', $d['ok'] && !isset($d['tables']['schema_migrations']));
check('dry run wrote nothing', (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0);

$r = $imp->run($dump);
check('import reports equal counts', $r['tables']['users']['imported_rows'] === 2 && $r['tables']['organizations']['imported_rows'] === 1);
$name = $pdo->query("SELECT full_name FROM users WHERE id='u1'")->fetchColumn();
check('quotes, backslash, UTF-8 and semicolons survive', $name === "O'Brien \\ Žarko; (test)");
$name2 = $pdo->query("SELECT full_name FROM users WHERE id='u2'")->fetchColumn();
check('newline and SQL-looking text survive', $name2 === "Line\nBreak INSERT INTO `users` VALUES (1);");
check('hash kept byte for byte', str_starts_with((string)$pdo->query("SELECT password_hash FROM users WHERE id='u1'")->fetchColumn(), '$2y$10$abcdefghij'));
check('schema_migrations rows from the dump were not imported', (int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE migration = '0001_old'")->fetchColumn() === 0);
check('foreign key checks are back on', (int)$pdo->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn() === 1);

$again = $imp->dryRun($dump);
check('second run is refused (target not empty)', !$again['ok']);
$threw = false; try { $imp->run($dump); } catch (RuntimeException) { $threw = true; }
check('run() throws instead of overwriting', $threw);
check('existing data untouched after refused run', (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 2);

$reset();
$threw = false; try { $imp->run(__DIR__ . '/fixtures/orphan_dump.sql'); } catch (RuntimeException $e) { $threw = str_contains($e->getMessage(), 'Integrity'); }
check('orphan rows abort the import', $threw);
check('and everything is rolled back', (int)$pdo->query('SELECT COUNT(*) FROM memberships')->fetchColumn() === 0);
exit($fail === 0 ? 0 : 1);
