<?php
declare(strict_types=1);
namespace Orba\Infra;

/**
 * Re-encodes an uploaded image as JPEG: only a real JPEG/PNG/WebP gets through, EXIF orientation is applied,
 * transparency is flattened onto white, the long side is capped and all metadata is dropped.
 * Used for delivery-note photos and product pictures.
 */
final class ImageEncoder
{
    /**
     * @param string $errType   error key when the file is not an image
     * @param string $errSize   error key when the file is too large
     * @param string $errWrite  error key when it cannot be stored
     * @return array{file:string,bytes:int,width:int,height:int} file = random name, written to $dir
     */
    public static function encode(string $tmp, string $dir, int $maxSide, int $quality, int $maxBytes, string $errType, string $errSize, string $errWrite): array
    {
        if (!function_exists('imagecreatetruecolor')) { throw new UserInputException([$errWrite]); }
        if (!is_file($tmp) || filesize($tmp) > $maxBytes) { throw new UserInputException([$errSize]); }
        $info = @getimagesize($tmp);
        $type = $info[2] ?? 0;
        $img = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG => @imagecreatefrompng($tmp),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            default => false,
        };
        if (!$img) { throw new UserInputException([$errType]); }
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int)(@exif_read_data($tmp)['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($angle !== 0 && ($rot = imagerotate($img, $angle, 0))) { $img = $rot; }
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1.0, $maxSide / max($w, $h));
        $tw = max(1, (int)round($w * $scale)); $th = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($tw, $th);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { throw new UserInputException([$errWrite]); }
        $file = bin2hex(random_bytes(16)) . '.jpg';
        if (!@imagejpeg($out, $dir . '/' . $file, $quality)) { throw new UserInputException([$errWrite]); }
        return ['file' => $file, 'bytes' => (int)filesize($dir . '/' . $file), 'width' => $tw, 'height' => $th];
    }
}
