<?php
declare(strict_types=1);
namespace Orba\Core;

final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t)) { $t = bin2hex(random_bytes(32)); Session::put('_csrf', $t); }
        return $t;
    }

    public static function valid(?string $sent): bool
    {
        $t = Session::get('_csrf');
        return is_string($t) && is_string($sent) && hash_equals($t, $sent);
    }
}
