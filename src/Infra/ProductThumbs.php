<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Small product pictures for quick entry (R-04).
 * Originals live outside the web root in storage/product-images/ (copied from PROCURA, file name = products.image_path).
 * A resized JPEG is cached in storage/cache/product-thumbs/. Without the GD extension the original is served as is.
 */
final class ProductThumbs
{
    public const SIZE = 96;

    public function __construct(private PDO $pdo, private string $storageDir) {}

    /** @return ?array{path:string,mime:string} */
    public function resolve(string $orgId, string $productId): ?array
    {
        $st = $this->pdo->prepare('SELECT image_path FROM products WHERE id = ? AND organization_id = ?');
        $st->execute([$productId, $orgId]);
        $stored = (string)$st->fetchColumn();
        if ($stored === '') { return null; }
        $src = $this->storageDir . '/product-images/' . basename($stored); // basename: no path traversal
        if (!is_file($src) || !is_readable($src)) { return null; }
        if (!function_exists('imagecreatetruecolor')) { return ['path' => $src, 'mime' => self::mime($src)]; }

        $dir = $this->storageDir . '/cache/product-thumbs';
        $dst = $dir . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $productId) . '-' . filemtime($src) . '.jpg';
        if (is_file($dst)) { return ['path' => $dst, 'mime' => 'image/jpeg']; }
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { return ['path' => $src, 'mime' => self::mime($src)]; }

        $info = @getimagesize($src);
        $img = match ($info[2] ?? 0) { IMAGETYPE_JPEG => @imagecreatefromjpeg($src), IMAGETYPE_PNG => @imagecreatefrompng($src), IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false, default => false };
        if (!$img) { return ['path' => $src, 'mime' => self::mime($src)]; }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(self::SIZE / $w, self::SIZE / $h, 1.0);
        $tw = max(1, (int)round($w * $scale)); $th = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($tw, $th);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // flatten transparency onto white
        imagecopyresampled($out, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        $ok = imagejpeg($out, $dst, 80);
        return $ok ? ['path' => $dst, 'mime' => 'image/jpeg'] : ['path' => $src, 'mime' => self::mime($src)];
    }

    private static function mime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) { 'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg' };
    }
}
