<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Db, I18n};
use Orba\Infra\{CatalogScope, ProductSearch, ProductThumbs};

/** Quick product search (R-04) and product thumbnails. Read-only on the catalogue (R-18). */
final class CatalogController
{
    private static function storage(): string { return dirname(__DIR__, 2) . '/storage'; }

    /** GET /catalog/quick: the page with the search box. */
    public static function quick(): void
    {
        if (!Auth::user()) { View::redirect('/login'); }
        View::render('catalog/quick', ['active' => 'quick']);
    }

    /** GET /catalog/search?q=: JSON, at most 8 results. */
    public static function search(): void
    {
        $u = Auth::user();
        if (!$u) { http_response_code(401); header('Content-Type: application/json'); echo '{"error":"auth"}'; return; }
        $q = mb_substr((string)($_GET['q'] ?? ''), 0, 100, 'UTF-8');
        $pdo = Db::pdo();
        $scope = Auth::isSuperAdmin() ? null : (new CatalogScope($pdo))->productIds($u['organization_id'], $u['membership_id']); // R-05
        $rows = (new ProductSearch($pdo))->search($u['organization_id'], $q, I18n::locale(), 8, null, $scope);
        $rules = [];
        if ($rows !== []) {
            $in = implode(',', array_fill(0, count($rows), '?'));
            $st = $pdo->prepare("SELECT product_id, minimum_stock, standard_quantity FROM product_attributes WHERE organization_id = ? AND product_id IN ($in)");
            $st->execute(array_merge([$u['organization_id']], array_column($rows, 'id')));
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $a) { $rules[$a['product_id']] = $a; }
        }
        $exp = static fn(string $id, ?string $lv): ?float => isset($rules[$id]) ? \Orba\Infra\Needs::expected($rules[$id]['minimum_stock'], $rules[$id]['standard_quantity'], $lv) : null;
        $out = array_map(static fn(array $r): array => [
            'id' => $r['id'], 'name' => $r['name'], 'source' => $r['translated'] ? $r['source'] : '', 'unit' => $r['unit'],
            'thumb' => $r['has_image'] ? '/media/product/' . rawurlencode($r['id']) : null,
            'exp_low' => $exp($r['id'], 'low'), 'exp_out' => $exp($r['id'], 'out'), 'exp_any' => $exp($r['id'], null),
        ], $rows);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['q' => $q, 'results' => $out], JSON_UNESCAPED_UNICODE);
    }

    /** GET /media/product/{id}: small picture; sign-in required, tenant-scoped. */
    public static function thumb(array $params): void
    {
        $u = Auth::user();
        if (!$u) { http_response_code(401); return; }
        $file = (new ProductThumbs(Db::pdo(), self::storage()))->resolve($u['organization_id'], (string)($params['id'] ?? ''));
        if ($file === null) { http_response_code(404); return; }
        header('Content-Type: ' . $file['mime']);
        header('Cache-Control: private, max-age=86400');
        header('Content-Length: ' . filesize($file['path']));
        readfile($file['path']);
    }
}
