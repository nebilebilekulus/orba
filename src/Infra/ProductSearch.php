<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * R-04: quick product search for requisition entry.
 * Matches from 2 characters, case- and diacritic-insensitive, by name, alias and any translation;
 * ranks prefix matches first. Read-only on the catalogue (R-18).
 * Filtering is done in PHP on the active catalogue of one organisation (hundreds of rows), so no
 * schema change or search index is needed; revisit if a catalogue passes ~10 000 products.
 */
final class ProductSearch
{
    public const MIN_CHARS = 2;
    private const MAP = ['č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'é' => 'e', 'è' => 'e'];

    public function __construct(private PDO $pdo) {}

    /** Lower-case, strip Serbian diacritics (đ becomes dj), collapse whitespace. Devanagari passes through unchanged. */
    public static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = strtr($s, self::MAP);
        return (string)preg_replace('/\s+/u', ' ', $s);
    }

    /** @return list<string> words; letters, combining marks (needed for Devanagari) and digits only. */
    public static function words(string $normalized): array
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', $normalized, $m);
        return $m[0];
    }

    /**
     * @param ?list<string> $categoryIds restrict to these categories; null = whole catalogue
     * @param ?list<string> $productIds restrict to these products (R-05, role catalogue); null = no restriction
     * @return list<array{id:string,name:string,source:string,translated:bool,category_id:?string,unit:string,has_image:bool}>
     */
    public function search(string $orgId, string $query, string $locale, int $limit = 8, ?array $categoryIds = null, ?array $productIds = null): array
    {
        $q = self::normalize($query);
        $qWords = self::words($q);
        if ($qWords === [] || mb_strlen(str_replace(' ', '', $q), 'UTF-8') < self::MIN_CHARS) { return []; }

        $st = $this->pdo->prepare('SELECT p.id, p.name, p.category_id, p.image_path, u.symbol AS unit
                                     FROM products p JOIN units_of_measure u ON u.id = p.base_unit_id
                                    WHERE p.organization_id = ? AND p.is_active = 1');
        $st->execute([$orgId]);
        $products = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            if ($categoryIds !== null && !in_array($p['category_id'], $categoryIds, true)) { continue; }
            if ($productIds !== null && !in_array($p['id'], $productIds, true)) { continue; }
            $products[$p['id']] = $p;
        }
        if ($products === []) { return []; }

        $alias = $this->grouped('SELECT product_id AS k, alias AS v FROM product_search_aliases WHERE organization_id = ?', [$orgId]);
        $trans = $this->grouped("SELECT entity_id AS k, name AS v FROM translations WHERE organization_id = ? AND entity_type = 'product' AND name <> ''", [$orgId]);
        $own = [];
        $st = $this->pdo->prepare("SELECT entity_id, name FROM translations WHERE organization_id = ? AND entity_type = 'product' AND locale = ? AND name <> ''");
        $st->execute([$orgId, $locale]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$id, $name]) { $own[$id] = $name; }

        $hits = [];
        foreach ($products as $id => $p) {
            $best = $this->score($q, $qWords, $p['name'], 0);
            foreach ($alias[$id] ?? [] as $a) { $best = min($best, $this->score($q, $qWords, $a, 100)); }
            foreach ($trans[$id] ?? [] as $t) { $best = min($best, $this->score($q, $qWords, $t, 200)); }
            if ($best >= PHP_INT_MAX) { continue; }
            $translated = $locale !== 'sr-Latn' && isset($own[$id]);
            $hits[] = [$best, mb_strlen($p['name'], 'UTF-8'), [
                'id' => $id, 'name' => $translated ? $own[$id] : $p['name'], 'source' => $p['name'], 'translated' => $translated,
                'category_id' => $p['category_id'], 'unit' => $p['unit'], 'has_image' => (string)$p['image_path'] !== '',
            ]];
        }
        usort($hits, static fn($a, $b) => [$a[0], $a[1], $a[2]['source']] <=> [$b[0], $b[1], $b[2]['source']]);
        return array_map(static fn($h) => $h[2], array_slice($hits, 0, max(1, $limit)));
    }

    /** Lower is better; PHP_INT_MAX = no match. Every query word must be the prefix of some word of the text. */
    private function score(string $q, array $qWords, string $text, int $base): int
    {
        $n = self::normalize($text);
        $words = self::words($n);
        foreach ($qWords as $qw) {
            $ok = false;
            foreach ($words as $w) { if (str_starts_with($w, $qw)) { $ok = true; break; } }
            if (!$ok) { return PHP_INT_MAX; }
        }
        return $base + (str_starts_with($n, $q) ? 0 : 10);
    }

    /** @return array<string,list<string>> */
    private function grouped(string $sql, array $args): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$k, $v]) { $out[$k][] = (string)$v; }
        return $out;
    }
}
