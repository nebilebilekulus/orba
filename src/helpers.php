<?php
declare(strict_types=1);

use Orba\Core\Csrf;
use Orba\Core\I18n;

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $key, array $params = []): string { return I18n::t($key, $params); }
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
