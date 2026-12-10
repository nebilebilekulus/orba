<?php
declare(strict_types=1);
// php tools/import-procura.php DUMP.sql [--run]   (default: dry run, writes nothing)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root . '/src/Core/Config.php';
require $root . '/src/Core/Db.php';
require $root . '/src/Infra/ProcuraImporter.php';
use Orba\Core\{Config, Db};
use Orba\Infra\ProcuraImporter;

$file = $argv[1] ?? '';
$run = in_array('--run', $argv, true);
Config::load($root);
$imp = new ProcuraImporter(Db::pdo());
try {
    $r = $run ? $imp->run($file) : $imp->dryRun($file);
} catch (Throwable $e) { fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n"); exit(1); }
echo ($run ? 'IMPORT' : 'DRY RUN') . " sha256={$r['file_sha256']}\n";
printf("%-36s %8s %8s\n", 'table', 'source', $run ? 'imported' : 'target');
foreach ($r['tables'] as $t => $x) { printf("%-36s %8d %8s\n", $t, $x['source_rows'], $run ? $x['imported_rows'] : ($x['target_rows'] ?? 'MISSING')); }
foreach ($r['problems'] as $p) { echo "PROBLEM: $p\n"; }
exit($r['ok'] ? 0 : 1);
