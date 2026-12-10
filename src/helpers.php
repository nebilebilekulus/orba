<?php
declare(strict_types=1);

use Orba\Core\Csrf;
use Orba\Core\I18n;

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $key, array $params = []): string { return I18n::t($key, $params); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">'; }
