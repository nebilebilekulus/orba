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
