<?php
declare(strict_types=1);
namespace Orba\Core;

/** All UI text comes from lang/<locale>/<file>.php; key format "file.key". */
final class I18n
{
    public const LOCALES = ['sr-Latn', 'en', 'ne'];
    /** Name of each language written in that language (for the language switcher). */
    public const LABELS = ['sr-Latn' => 'SR', 'en' => 'EN', 'ne' => 'नेपाली'];
    private static string $locale = 'sr-Latn';
    private static string $dir = '';
    /** @var array<string,array<string,string>> */
    private static array $cache = [];

    public static function init(string $dir, string $locale): void
    {
        self::$dir = $dir;
        self::$locale = in_array($locale, self::LOCALES, true) ? $locale : 'sr-Latn';
        self::$cache = [];
    }

    public static function locale(): string { return self::$locale; }

    public static function t(string $key, array $params = []): string
    {
        return self::tIn(self::$locale, $key, $params);
    }

    /** Translate into a given locale (e.g. an e-mail to a user whose language differs from the admin's). */
    public static function tIn(string $locale, string $key, array $params = []): string
    {
        if (!in_array($locale, self::LOCALES, true)) { $locale = 'sr-Latn'; }
        [$file, $k] = explode('.', $key, 2) + [1 => ''];
        $text = self::load($locale, $file)["$file.$k"]
            ?? self::load('en', $file)["$file.$k"]
            ?? $key;
        foreach ($params as $name => $value) {
            $text = str_replace('{' . $name . '}', (string)$value, $text);
        }
        return $text;
    }

    /** @return array<string,string> */
    private static function load(string $locale, string $file): array
    {
        $id = "$locale/$file";
        if (!isset(self::$cache[$id])) {
            $path = self::$dir . "/$locale/$file.php";
            self::$cache[$id] = is_file($path) ? require $path : [];
        }
        return self::$cache[$id];
    }
}
