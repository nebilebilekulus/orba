<?php
declare(strict_types=1);
// lang/sr-Latn and lang/en must define exactly the same keys in every file.
// lang/ne (Nepali, machine draft) may be incomplete (missing keys fall back to English) but must not contain keys that do not exist.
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
$total = 0; $have = 0;
foreach (glob("$base/en/*.php") ?: [] as $f) {
    $en = array_keys(require $f); $total += count($en);
    $ne = is_file("$base/ne/" . basename($f)) ? array_keys(require "$base/ne/" . basename($f)) : [];
    $have += count(array_intersect($ne, $en));
    foreach (array_diff($ne, $en) as $k) { fwrite(STDERR, "ne/" . basename($f) . " has unknown key $k\n"); $bad++; }
}
foreach (glob("$base/ne/*.php") ?: [] as $f) { if (!is_file("$base/en/" . basename($f))) { fwrite(STDERR, "ne/" . basename($f) . " has no en counterpart\n"); $bad++; } }
echo $bad ? '' : "i18n ok ($files files); ne coverage $have/$total keys\n";
exit($bad ? 1 : 0);
