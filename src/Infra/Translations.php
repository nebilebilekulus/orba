<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Translated names (docs/en/I18N.md, T-01..T-10). Source tables keep the Serbian name; this class adds and reads
 * other languages and always falls back to the source name.
 */
final class Translations
{
    public const BASE_LOCALE = 'sr-Latn';
    /** entity type => [source table, name column] (names are read from these, never copied into translations) */
    public const TYPES = ['product' => ['products', 'name'], 'category' => ['product_categories', 'name'], 'unit' => ['units_of_measure', 'name']];
    public const STATUSES = ['draft', 'approved'];

    public function __construct(private PDO $pdo) {}

    /** Locales that can hold translations: everything the UI supports except the base language. */
    public static function targetLocales(array $uiLocales): array { return array_values(array_diff($uiLocales, [self::BASE_LOCALE])); }

    /**
     * T-03: name per id for one locale: translation (draft or approved) else source name.
     * @param list<string> $ids
     * @return array<string,array{name:string,source:string,translated:bool,status:?string}> keyed by id
     */
    public function names(string $orgId, string $type, array $ids, string $locale): array
    {
        [$table, $col] = self::TYPES[$type] ?? throw new \InvalidArgumentException('Unknown entity type');
        $ids = array_values(array_unique($ids));
        if ($ids === []) { return []; }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $scope = $type === 'unit' ? '' : 'AND s.organization_id = ?';
        $sql = "SELECT s.id, s.$col AS source, t.name AS translated, t.status
                  FROM $table s LEFT JOIN translations t ON t.entity_type = ? AND t.entity_id = s.id AND t.locale = ? AND t.organization_id = ?
                 WHERE s.id IN ($in) $scope";
        $args = array_merge([$type, $locale, $orgId], $ids, $type === 'unit' ? [] : [$orgId]);
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $has = $locale !== self::BASE_LOCALE && $r['translated'] !== null && $r['translated'] !== '';
            $out[$r['id']] = ['name' => $has ? $r['translated'] : $r['source'], 'source' => $r['source'], 'translated' => $has, 'status' => $has ? $r['status'] : null];
        }
        return $out;
    }

    /** T-06: create or change a translation; audited; the source row is never touched. */
    public function set(string $orgId, ?string $actorMembershipId, string $type, string $entityId, string $locale, string $name, string $status, array $uiLocales, string $ip = '', string $ua = ''): void
    {
        [$table] = self::TYPES[$type] ?? throw new UserInputException(['translations.error_type']);
        if (!in_array($locale, self::targetLocales($uiLocales), true)) { throw new UserInputException(['translations.error_locale']); }
        if (!in_array($status, self::STATUSES, true)) { throw new UserInputException(['translations.error_status']); }
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 190) { throw new UserInputException(['translations.error_name']); }
        $scope = $type === 'unit' ? '' : ' AND organization_id = ?';
        $chk = $this->pdo->prepare("SELECT COUNT(*) FROM $table WHERE id = ?$scope");
        $chk->execute($type === 'unit' ? [$entityId] : [$entityId, $orgId]);
        if ((int)$chk->fetchColumn() !== 1) { throw new UserInputException(['translations.error_not_found']); }
        $cur = $this->pdo->prepare('SELECT name, status FROM translations WHERE entity_type = ? AND entity_id = ? AND locale = ?');
        $cur->execute([$type, $entityId, $locale]);
        $before = $cur->fetch(PDO::FETCH_ASSOC) ?: null;
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO translations (organization_id, entity_type, entity_id, locale, name, status, updated_by_membership_id, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE name = VALUES(name), status = VALUES(status), updated_by_membership_id = VALUES(updated_by_membership_id), updated_at = NOW()')
                ->execute([$orgId, $type, $entityId, $locale, $name, $status, $actorMembershipId]);
            $this->audit($orgId, $actorMembershipId, $before ? 'translation.update' : 'translation.create', $type, $entityId, $before === null ? null : ['locale' => $locale] + $before, ['locale' => $locale, 'name' => $name, 'status' => $status], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** Remove a translation (the viewer falls back to the Serbian name). Audited. */
    public function clear(string $orgId, ?string $actorMembershipId, string $type, string $entityId, string $locale, string $ip = '', string $ua = ''): void
    {
        $cur = $this->pdo->prepare('SELECT name, status FROM translations WHERE organization_id = ? AND entity_type = ? AND entity_id = ? AND locale = ?');
        $cur->execute([$orgId, $type, $entityId, $locale]);
        $before = $cur->fetch(PDO::FETCH_ASSOC);
        if (!$before) { return; }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM translations WHERE organization_id = ? AND entity_type = ? AND entity_id = ? AND locale = ?')->execute([$orgId, $type, $entityId, $locale]);
            $this->audit($orgId, $actorMembershipId, 'translation.clear', $type, $entityId, ['locale' => $locale] + $before, null, $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /**
     * T-07: product ids whose source name, alias or translation (any locale) contains the text.
     * @return list<string>
     */
    public function searchProductIds(string $orgId, string $text, int $limit = 50): array
    {
        $text = trim($text);
        if ($text === '') { return []; }
        $like = '%' . addcslashes($text, '%_\\') . '%';
        $sql = "SELECT id FROM (
                  SELECT p.id FROM products p WHERE p.organization_id = ? AND p.name LIKE ?
                  UNION SELECT a.product_id FROM product_search_aliases a WHERE a.organization_id = ? AND (a.alias LIKE ? OR a.normalized_alias LIKE ?)
                  UNION SELECT t.entity_id FROM translations t WHERE t.organization_id = ? AND t.entity_type = 'product' AND t.name LIKE ?
                ) x LIMIT " . (int)$limit;
        $st = $this->pdo->prepare($sql);
        $st->execute([$orgId, $like, $orgId, $like, $like, $orgId, $like]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    private function audit(string $orgId, ?string $actor, string $action, string $type, string $entityId, ?array $before, ?array $after, string $ip, string $ua): void
    {
        $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([UserAdmin::uuid(), $orgId, $actor, $action, 'translation:' . $type, $entityId,
                $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE), $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
                $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
    }
}
