<?php
declare(strict_types=1);
namespace Orba\Core;

final class Config
{
    /** @var array<string,mixed> */
    private static array $data = [];

    public static function load(string $root): void
    {
        $file = is_file("$root/config/config.php") ? "$root/config/config.php" : "$root/config/config.example.php";
        self::$data = require $file;
    }

    public static function set(array $data): void { self::$data = $data; }

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = self::$data;
        foreach (explode('.', $key) as $part) {
            if (!is_array($v) || !array_key_exists($part, $v)) { return $default; }
            $v = $v[$part];
        }
        return $v;
    }
}
