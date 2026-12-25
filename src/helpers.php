<?php
declare(strict_types=1);

use Orba\Core\Csrf;
use Orba\Core\I18n;

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $key, array $params = []): string { return I18n::t($key, $params); }
/** URL of a file in public/assets with its modification time, so browsers load a changed file at once instead of a stale cached copy. */
function asset(string $file): string
{
    $path = dirname(__DIR__) . '/public/assets/' . $file;
    $v = is_file($path) ? (string)filemtime($path) : '0';
    return '/assets/' . $file . '?v=' . $v;
}
/** One short sentence under the page title that says what the page is for (language key "intro.<name>"). */
function page_intro(string $name): string { return '<p class="page-intro">' . e(t('intro.' . $name)) . '</p>'; }
/** Return target after leaving an edit screen: only a path inside this application (starts with one slash), never an outside address. */
function safe_back(?string $url): string
{
    $url = trim((string)$url);
    return ($url !== '' && $url[0] === '/' && !str_starts_with($url, '//') && !str_contains($url, '\\') && !preg_match('/[\x00-\x1f]/', $url)) ? $url : '';
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">'; }
/**
 * Link to an external page, shown as its host name ("metro.rs ↗"). Only http(s) addresses become links; anything else returns ''.
 * rel noopener+noreferrer: the opened page gets no handle on this window and does not learn where the visitor came from.
 */
function ext_link(?string $url, string $label = ''): string
{
    $url = trim((string)$url);
    if ($url === '' || !preg_match('#^https?://#i', $url)) { return ''; }
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '') { return ''; }
    $host = preg_replace('/^www\./i', '', $host);
    return '<a class="ext" href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e($label !== '' ? $label : $host) . ' ↗</a>';
}

/** Translate an error key that may carry one parameter, e.g. "account.pw_min:8". */
function t_err(string $key): string
{
    [$k, $n] = explode(':', $key, 2) + [1 => null];
    return t($k, $n === null ? [] : ['n' => $n]);
}

/** Language switcher links (current page, ?lang=...). */
function lang_switcher(): string
{
    $out = '';
    foreach (I18n::LOCALES as $l) {
        $cur = $l === I18n::locale() ? ' aria-current="true"' : '';
        $out .= '<a href="?lang=' . e($l) . '" hreflang="' . e($l) . '" lang="' . e($l) . '"' . $cur . '>' . e(I18n::LABELS[$l] ?? $l) . '</a>';
    }
    return '<span class="langs">' . $out . '</span>';
}

/** Short notice shown only in a machine-drafted language (T-09). */
function draft_notice(): string
{
    return I18n::locale() === 'ne' ? '<p class="draft-note">' . e(t('app.translation_draft')) . '</p>' : '';
}
