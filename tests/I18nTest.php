<?php
declare(strict_types=1);
// php tests/I18nTest.php  (no database needed)
require __DIR__ . '/../src/Core/I18n.php';
require __DIR__ . '/../src/helpers.php';
use Orba\Core\I18n;

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
$dir = __DIR__ . '/../lang';

check('ne is a supported locale with a label', in_array('ne', I18n::LOCALES, true) && I18n::LABELS['ne'] === 'नेपाली');
I18n::init($dir, 'ne');
check('Nepali text is returned', t('auth.submit') === 'लगइन गर्नुहोस्' && I18n::locale() === 'ne');
check('parameters work in Nepali', str_contains(t('account.pw_min', ['n' => 8]), '8'));
check('a key missing in ne falls back to English, not to the key', t('system.title') === 'Database migrations');
check('an unknown key returns the key', t('nope.nothing') === 'nope.nothing');
I18n::init($dir, 'xx');
check('an unknown locale falls back to Serbian', I18n::locale() === 'sr-Latn' && t('auth.submit') === 'Prijavi se');
check('tIn translates into another locale without changing the current one', I18n::tIn('ne', 'auth.title') === 'लगइन' && I18n::locale() === 'sr-Latn');
I18n::init($dir, 'ne');
check('switcher lists all locales and marks the current one', substr_count(lang_switcher(), '<a ') === count(I18n::LOCALES) && str_contains(lang_switcher(), 'aria-current="true"'));
check('draft notice only in ne', draft_notice() !== '' && (function () use ($dir) { I18n::init($dir, 'en'); return draft_notice() === ''; })());

// Every ne string keeps the same {placeholders} as the English one
$bad = [];
foreach (glob("$dir/ne/*.php") as $f) {
    $ne = require $f; $en = require "$dir/en/" . basename($f);
    foreach ($ne as $k => $v) {
        preg_match_all('/\{[a-z_]+\}/', $v, $a); preg_match_all('/\{[a-z_]+\}/', $en[$k], $b);
        sort($a[0]); sort($b[0]);
        if ($a[0] !== $b[0]) { $bad[] = $k; }
    }
}
check('ne placeholders match English (' . implode(',', $bad) . ')', $bad === []);
exit($fail ? 1 : 0);
