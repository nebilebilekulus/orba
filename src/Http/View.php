<?php
declare(strict_types=1);
namespace Orba\Http;

final class View
{
    public static string $dir = '';

    /** @param array<string,mixed> $data */
    public static function render(string $template, array $data = [], string $layout = 'layout/app'): void
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require self::$dir . "/$template.php";
        $content = ob_get_clean();
        require self::$dir . "/$layout.php";
    }

    public static function redirect(string $to): never
    {
        header('Location: ' . $to);
        exit;
    }
}
