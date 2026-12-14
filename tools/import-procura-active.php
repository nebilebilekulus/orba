<?php
declare(strict_types=1);
// php tools/import-procura-active.php DUMP.sql [--run]   (default: rehearsal, writes nothing)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root . '/src/Core/Config.php';
require $root . '/src/Core/Db.php';
require $root . '/src/Infra/UserAdmin.php';
require $root . '/src/Infra/ProcuraImporter.php';
require $root . '/src/Infra/ProcuraActiveChain.php';
use Orba\Core\{Config, Db};
use Orba\Infra\ProcuraActiveChain;

$file = $argv[1] ?? '';
$run = in_array('--run', $argv, true);
Config::load($root);
$imp = new ProcuraActiveChain(Db::pdo());
try { $r = $run ? $imp->run($file) : $imp->analyze($file); } catch (Throwable $e) { fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n"); exit(1); }
echo ($run ? 'IMPORT' : 'REHEARSAL') . " sha256={$r['file_sha256']}\n";
printf("%-36s %8s %8s %8s %8s\n", 'table', 'in dump', 'chain', 'already', 'to import');
foreach ($r['tables'] as $t => $x) { printf("%-36s %8d %8d %8d %8d\n", $t, $x['in_dump'], $x['selected'], $x['already'], $x['to_import']); }
foreach ($r['problems'] as $p) { echo "PROBLEM: $p\n"; }
exit($r['ok'] ? 0 : 1);
