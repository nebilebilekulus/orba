<?php
declare(strict_types=1);
namespace Orba\Core;

use PDO;

final class Db
{
    private static ?PDO $pdo = null;

    public static function set(PDO $pdo): void { self::$pdo = $pdo; }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = Config::get('db');
            $dsn = isset($c['socket'])
                ? "mysql:unix_socket={$c['socket']};dbname={$c['name']};charset=utf8mb4"
                : "mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4";
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }
        return self::$pdo;
    }
}
