<?php
declare(strict_types=1);

use Orba\Core\Csrf;
use Orba\Core\I18n;

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $key, array $params = []): string { return I18n::t($key, $params); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">'; }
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
