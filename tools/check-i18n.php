<?php
declare(strict_types=1);
// lang/sr-Latn and lang/en must define exactly the same keys in every file.
$base = dirname(__DIR__) . '/lang';
$bad = 0; $files = 0;
foreach (glob("$base/en/*.php") ?: [] as $f) {
    $name = basename($f);
    $other = "$base/sr-Latn/$name";
    if (!is_file($other)) { fwrite(STDERR, "missing sr-Latn/$name\n"); $bad++; continue; }
    $a = array_keys(require $f); $b = array_keys(require $other);
    foreach (array_diff($a, $b) as $k) { fwrite(STDERR, "sr-Latn/$name lacks $k\n"); $bad++; }
    foreach (array_diff($b, $a) as $k) { fwrite(STDERR, "en/$name lacks $k\n"); $bad++; }
    $files++;
}
foreach (glob("$base/sr-Latn/*.php") ?: [] as $f) { if (!is_file("$base/en/" . basename($f))) { fwrite(STDERR, "missing en/" . basename($f) . "\n"); $bad++; } }
echo $bad ? '' : "i18n ok ($files files)\n";
exit($bad ? 1 : 0);
