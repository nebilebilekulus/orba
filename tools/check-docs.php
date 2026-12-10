<?php
declare(strict_types=1);
// Every file in docs/en must exist in docs/sr and the other way round (same relative path).
$root = dirname(__DIR__) . '/docs';
$list = static function (string $base): array {
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if ($f->isFile()) { $out[] = substr($f->getPathname(), strlen($base) + 1); } }
    sort($out);
    return $out;
};
$en = $list("$root/en"); $sr = $list("$root/sr");
$bad = array_merge(array_map(fn($f) => "missing in sr: $f", array_diff($en, $sr)), array_map(fn($f) => "missing in en: $f", array_diff($sr, $en)));
foreach ($bad as $b) { fwrite(STDERR, $b . "\n"); }
echo $bad ? '' : "docs parity ok (" . count($en) . " files)\n";
exit($bad ? 1 : 0);
