<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Delivery-note photos (R-10). Files live outside the web root in storage/delivery-photos/<org>/ and are served only to signed-in
 * users of the same organisation. Every upload is re-encoded as JPEG (max 1600 px on the long side, EXIF orientation applied,
 * metadata dropped), so phone photos of 3-8 MB end up at a few hundred KB and nothing but a real image is ever stored.
 * Policy per location (beats organisation, default "recommended"): off, recommended (warn when missing), required.
 */
final class DeliveryPhotos
{
    public const POLICIES = ['off', 'recommended', 'required'];
    public const MAX_FILES = 3;
    public const MAX_SIDE = 1600;
    public const MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(private PDO $pdo, private string $storageDir)
    {
        class_exists(UserAdmin::class);
    }

    /** "off" | "recommended" | "required" for a receiving location. */
    public function policy(string $orgId, string $locationId): string
    {
        $st = $this->pdo->prepare("SELECT scope_type, photo_policy FROM receiving_settings WHERE organization_id = ? AND ((scope_type = 'location' AND scope_id = ?) OR scope_type = 'org')");
        $st->execute([$orgId, $locationId]);
        $by = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'photo_policy', 'scope_type');
        return $by['location'] ?? $by['org'] ?? 'recommended';
    }

    /** @return array<string,string> "type|scope" => policy */
    public function policies(string $orgId): array
    {
        $st = $this->pdo->prepare('SELECT scope_type, scope_id, photo_policy FROM receiving_settings WHERE organization_id = ?');
        $st->execute([$orgId]);
        $o = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $o[$r['scope_type'] . '|' . $r['scope_id']] = $r['photo_policy']; }
        return $o;
    }

    /** @param list<array{0:string,1:string,2:string}> $rows [type (org|location), scope id, policy or "" to inherit] */
    public function setPolicies(string $orgId, array $rows): void
    {
        $st = $this->pdo->prepare('SELECT id FROM locations WHERE organization_id = ?');
        $st->execute([$orgId]);
        $locs = $st->fetchAll(PDO::FETCH_COLUMN);
        $this->pdo->beginTransaction();
        try {
            foreach ($rows as [$type, $scope, $policy]) {
                if ($type === 'org') { $scope = ''; } elseif ($type !== 'location' || !in_array($scope, $locs, true)) { continue; }
                if ($policy === '') { $this->pdo->prepare('DELETE FROM receiving_settings WHERE organization_id = ? AND scope_type = ? AND scope_id = ?')->execute([$orgId, $type, $scope]); continue; }
                if (!in_array($policy, self::POLICIES, true)) { continue; }
                $this->pdo->prepare('INSERT INTO receiving_settings (organization_id, scope_type, scope_id, photo_policy, updated_at) VALUES (?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE photo_policy = VALUES(photo_policy), updated_at = NOW()')->execute([$orgId, $type, $scope, $policy]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /**
     * Validate and store the uploaded files of one form field (the $_FILES entry, as PHP gives it). Nothing is written to the database.
     * @return list<array{file:string,bytes:int,width:int,height:int}> descriptors; pass to Receiving::receive() or attach(), or to discard()
     * @throws UserInputException receiving.error_photo_size | _upload | _type | _many
     */
    public function store(string $orgId, array $field, bool $requireUploaded = true): array
    {
        $files = [];
        $names = $field['name'] ?? [];
        foreach ((array)$names as $i => $_) {
            $err = is_array($field['error']) ? ($field['error'][$i] ?? UPLOAD_ERR_NO_FILE) : $field['error'];
            if ($err === UPLOAD_ERR_NO_FILE) { continue; }
            $files[] = ['tmp' => is_array($field['tmp_name']) ? $field['tmp_name'][$i] : $field['tmp_name'], 'err' => $err];
        }
        if (count($files) > self::MAX_FILES) { throw new UserInputException(['receiving.error_photo_many']); }
        $done = [];
        try {
            foreach ($files as $f) {
                if ($f['err'] === UPLOAD_ERR_INI_SIZE || $f['err'] === UPLOAD_ERR_FORM_SIZE) { throw new UserInputException(['receiving.error_photo_size']); }
                if ($f['err'] !== UPLOAD_ERR_OK) { throw new UserInputException(['receiving.error_photo_upload']); }
                if ($requireUploaded && !is_uploaded_file($f['tmp'])) { throw new UserInputException(['receiving.error_photo_upload']); }
                $done[] = $this->encode($orgId, (string)$f['tmp']);
            }
        } catch (\Throwable $e) { $this->discard($done); throw $e; }
        return $done;
    }

    /** @return array{file:string,bytes:int,width:int,height:int} */
    private function encode(string $orgId, string $tmp): array
    {
        if (!function_exists('imagecreatetruecolor')) { throw new UserInputException(['receiving.error_photo_upload']); }
        if (!is_file($tmp) || filesize($tmp) > self::MAX_BYTES) { throw new UserInputException(['receiving.error_photo_size']); }
        $info = @getimagesize($tmp);
        $type = $info[2] ?? 0;
        $img = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG => @imagecreatefrompng($tmp),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            default => false,
        };
        if (!$img) { throw new UserInputException(['receiving.error_photo_type']); }
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int)(@exif_read_data($tmp)['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($angle !== 0 && ($rot = imagerotate($img, $angle, 0))) { $img = $rot; }
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1.0, self::MAX_SIDE / max($w, $h));
        $tw = max(1, (int)round($w * $scale)); $th = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($tw, $th);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // flatten transparency onto white
        imagecopyresampled($out, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        $dir = $this->dir($orgId);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { throw new UserInputException(['receiving.error_photo_upload']); }
        $file = bin2hex(random_bytes(16)) . '.jpg';
        if (!@imagejpeg($out, $dir . '/' . $file, 82)) { throw new UserInputException(['receiving.error_photo_upload']); }
        return ['file' => $file, 'bytes' => (int)filesize($dir . '/' . $file), 'width' => $tw, 'height' => $th];
    }

    /** Insert the rows for stored files (call inside the caller's transaction when there is one). @param list<array{file:string,bytes:int,width:int,height:int}> $photos */
    public function attach(string $orgId, string $deliveryId, ?string $actor, array $photos): void
    {
        $ins = $this->pdo->prepare('INSERT INTO delivery_photos (id, organization_id, delivery_id, file_name, bytes, width, height, uploaded_by_membership_id, created_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
        foreach ($photos as $p) { $ins->execute([UserAdmin::uuid(), $orgId, $deliveryId, $p['file'], $p['bytes'], $p['width'], $p['height'], $actor]); }
    }

    /** Add photos to a delivery recorded earlier (the "recommended" policy lets goods in without one). Returns how many were added. */
    public function addLater(string $orgId, ?string $actor, string $deliveryId, array $photos): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM deliveries WHERE id = ? AND organization_id = ?');
        $st->execute([$deliveryId, $orgId]);
        if ((int)$st->fetchColumn() !== 1) { $this->discard($photos); throw new UserInputException(['receiving.error_not_found']); }
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM delivery_photos WHERE delivery_id = ? AND organization_id = ?');
        $st->execute([$deliveryId, $orgId]);
        if ($photos === []) { throw new UserInputException(['receiving.error_photo_none']); }
        if ((int)$st->fetchColumn() + count($photos) > self::MAX_FILES) { $this->discard($photos); throw new UserInputException(['receiving.error_photo_many']); }
        $this->attach($orgId, $deliveryId, $actor, $photos);
        return count($photos);
    }

    /** Remove stored files that did not make it into the database. */
    public function discard(array $photos, ?string $orgId = null): void
    {
        foreach ($photos as $p) {
            foreach ($orgId !== null ? [$this->dir($orgId)] : glob($this->storageDir . '/delivery-photos/*', GLOB_ONLYDIR) as $d) { @unlink($d . '/' . basename($p['file'])); }
        }
    }

    /** @return ?string absolute path, only for a photo of this organisation */
    public function resolve(string $orgId, string $photoId): ?string
    {
        $st = $this->pdo->prepare('SELECT file_name FROM delivery_photos WHERE id = ? AND organization_id = ?');
        $st->execute([$photoId, $orgId]);
        $f = (string)$st->fetchColumn();
        $path = $this->dir($orgId) . '/' . basename($f);
        return $f !== '' && is_file($path) ? $path : null;
    }

    /**
     * Recent receipts with their photos, newest first.
     * @param ?list<string> $locationIds null = all locations
     * @return list<array<string,mixed>>
     */
    public function recent(string $orgId, ?array $locationIds, int $limit = 15): array
    {
        $sql = 'SELECT d.id, d.delivery_number, d.received_at, l.name AS location, s.name AS supplier, po.order_number, u.full_name AS receiver
                  FROM deliveries d JOIN purchase_orders po ON po.id = d.purchase_order_id JOIN suppliers s ON s.id = po.supplier_id
                  JOIN locations l ON l.id = d.received_at_location_id JOIN memberships m ON m.id = d.received_by_membership_id JOIN users u ON u.id = m.user_id
                 WHERE d.organization_id = ?';
        $args = [$orgId];
        if ($locationIds !== null) {
            if ($locationIds === []) { return []; }
            $sql .= ' AND d.received_at_location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')'; $args = array_merge($args, $locationIds);
        }
        $st = $this->pdo->prepare($sql . ' ORDER BY d.received_at DESC, d.id LIMIT ' . max(1, min(50, $limit)));
        $st->execute($args);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $ph = $this->pdo->prepare('SELECT id FROM delivery_photos WHERE delivery_id = ? AND organization_id = ? ORDER BY created_at, id');
        foreach ($rows as &$r) { $ph->execute([$r['id'], $orgId]); $r['photos'] = $ph->fetchAll(PDO::FETCH_COLUMN); }
        return $rows;
    }

    private function dir(string $orgId): string { return $this->storageDir . '/delivery-photos/' . preg_replace('/[^A-Za-z0-9_-]/', '', $orgId); }
}
