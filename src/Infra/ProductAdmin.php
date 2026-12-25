<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * Product administration: products, product groups (categories), search aliases, supplier links and the picture.
 * Rules (docs/en/PRODUCTS.md): nothing is ever deleted, only deactivated; every change runs in one transaction with its audit row;
 * everything is scoped to one organisation; a product name is unique in the organisation (case-insensitive).
 */
final class ProductAdmin
{
    public const MAX_ALIASES = 20;
    private const IMAGE_SIDE = 800;

    public function __construct(private PDO $pdo, private string $storageDir = '')
    {
        class_exists(UserAdmin::class);
        class_exists(ImageEncoder::class);
    }

    // ---------------------------------------------------------------- reading

    /** @return array{rows:list<array<string,mixed>>,total:int} */
    public function list(string $orgId, string $q, ?string $categoryId, string $status, int $limit = 50, int $offset = 0, ?string $supplier = null): array
    {
        $where = 'p.organization_id = ?'; $args = [$orgId];
        $q = trim($q);
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? OR EXISTS (SELECT 1 FROM product_search_aliases a WHERE a.product_id = p.id AND a.alias LIKE ?))';
            array_push($args, $like, $like, $like, $like);
        }
        if ($categoryId === '-') { $where .= ' AND p.category_id IS NULL'; }
        elseif ($categoryId !== null && $categoryId !== '') { $where .= ' AND p.category_id = ?'; $args[] = $categoryId; }
        if ($supplier === 'none') { $where .= ' AND NOT EXISTS (SELECT 1 FROM product_suppliers x WHERE x.product_id = p.id AND x.is_active = 1)'; }
        elseif ($supplier !== null && $supplier !== '') { $where .= ' AND EXISTS (SELECT 1 FROM product_suppliers x WHERE x.product_id = p.id AND x.is_active = 1 AND x.supplier_id = ?)'; $args[] = $supplier; }
        if ($status === 'active') { $where .= ' AND p.is_active = 1'; } elseif ($status === 'inactive') { $where .= ' AND p.is_active = 0'; }
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM products p WHERE $where");
        $st->execute($args);
        $total = (int)$st->fetchColumn();
        $age = (new PriceAge($this->pdo))->caseSql($orgId, 'pa.price_entered_at');
        $st = $this->pdo->prepare("SELECT p.id, p.name, p.sku, p.is_active, p.image_path, p.external_url, c.name AS category, u.symbol AS unit, pa.indicative_price AS price, pa.price_entered_at, $age AS price_age,
                (SELECT s.name FROM product_suppliers ps JOIN suppliers s ON s.id = ps.supplier_id WHERE ps.product_id = p.id AND ps.is_active = 1 ORDER BY ps.is_preferred DESC, s.name LIMIT 1) AS supplier,
                (SELECT COUNT(*) FROM product_suppliers ps WHERE ps.product_id = p.id AND ps.is_active = 1) AS suppliers
              FROM products p JOIN units_of_measure u ON u.id = p.base_unit_id LEFT JOIN product_categories c ON c.id = p.category_id AND c.organization_id = p.organization_id
              LEFT JOIN product_attributes pa ON pa.product_id = p.id AND pa.organization_id = p.organization_id
             WHERE $where ORDER BY p.is_active DESC, p.name LIMIT " . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset));
        $st->execute($args);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** @return ?array<string,mixed> product with 'aliases' and 'links' */
    public function find(string $orgId, string $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM products WHERE id = ? AND organization_id = ?');
        $st->execute([$id, $orgId]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) { return null; }
        $a = $this->pdo->prepare('SELECT alias FROM product_search_aliases WHERE product_id = ? AND organization_id = ? ORDER BY alias');
        $a->execute([$id, $orgId]);
        $p['aliases'] = $a->fetchAll(PDO::FETCH_COLUMN);
        $at = $this->pdo->prepare("SELECT indicative_price, for_resale, minimum_stock, standard_quantity, has_expiry, expiry_warn_days, price_entered_at, " . (new PriceAge($this->pdo))->caseSql($orgId, 'price_entered_at') . " AS price_age FROM product_attributes WHERE organization_id = ? AND product_id = ?");
        $at->execute([$orgId, $id]);
        $a2 = $at->fetch(PDO::FETCH_ASSOC) ?: ['indicative_price' => null, 'for_resale' => 0, 'minimum_stock' => null, 'standard_quantity' => null, 'has_expiry' => 0, 'expiry_warn_days' => null, 'price_entered_at' => null, 'price_age' => 'none'];
        $p['indicative_price'] = $a2['indicative_price']; $p['for_resale'] = (int)$a2['for_resale'];
        $p['has_expiry'] = (int)$a2['has_expiry']; $p['expiry_warn_days'] = $a2['expiry_warn_days'];
        $p['minimum_stock'] = $a2['minimum_stock']; $p['standard_quantity'] = $a2['standard_quantity']; $p['price_entered_at'] = $a2['price_entered_at']; $p['price_age'] = $a2['price_age'];
        $l = $this->pdo->prepare('SELECT ps.id, ps.supplier_id, s.name AS supplier, ps.order_unit_id, ps.units_per_order_unit, ps.supplier_sku, ps.supplier_product_name, ps.is_preferred, ps.is_active
                                    FROM product_suppliers ps JOIN suppliers s ON s.id = ps.supplier_id WHERE ps.product_id = ? AND ps.organization_id = ? ORDER BY ps.is_active DESC, ps.is_preferred DESC, s.name');
        $l->execute([$id, $orgId]);
        $p['links'] = $l->fetchAll(PDO::FETCH_ASSOC);
        return $p;
    }

    /** @return array{categories:list<array>,units:list<array>,suppliers:list<array>} */
    public function options(string $orgId): array
    {
        $c = $this->pdo->prepare('SELECT id, name, is_active FROM product_categories WHERE organization_id = ? ORDER BY is_active DESC, name'); $c->execute([$orgId]);
        $s = $this->pdo->prepare('SELECT id, name FROM suppliers WHERE organization_id = ? AND is_active = 1 ORDER BY name'); $s->execute([$orgId]);
        return ['categories' => $c->fetchAll(PDO::FETCH_ASSOC), 'units' => $this->pdo->query('SELECT id, name, symbol FROM units_of_measure ORDER BY name')->fetchAll(PDO::FETCH_ASSOC), 'suppliers' => $s->fetchAll(PDO::FETCH_ASSOC)];
    }

    // ---------------------------------------------------------------- product

    /**
     * Create (id = null) or update a product's own fields. Returns the product id.
     * @param array<string,mixed> $d name, category_id, base_unit_id, sku, barcode, description, external_url, is_active
     */
    public function save(string $orgId, ?string $actor, ?string $id, array $d, string $ip = '', string $ua = ''): string
    {
        $name = trim((string)preg_replace('/\s+/u', ' ', (string)($d['name'] ?? '')));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 190) { throw new UserInputException(['products.error_name']); }
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM products WHERE organization_id = ? AND LOWER(name) = LOWER(?) AND id <> ?');
        $st->execute([$orgId, $name, $id ?? '']);
        if ((int)$st->fetchColumn() > 0) { throw new UserInputException(['products.error_name_taken']); }
        $unit = (string)($d['base_unit_id'] ?? '');
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM units_of_measure WHERE id = ?'); $st->execute([$unit]);
        if ((int)$st->fetchColumn() !== 1) { throw new UserInputException(['products.error_unit']); }
        $cat = (string)($d['category_id'] ?? '');
        if ($cat !== '') {
            $st = $this->pdo->prepare('SELECT COUNT(*) FROM product_categories WHERE id = ? AND organization_id = ?'); $st->execute([$cat, $orgId]);
            if ((int)$st->fetchColumn() !== 1) { throw new UserInputException(['products.error_category']); }
        }
        $clip = static fn(string $k, int $max): ?string => ($v = trim((string)($d[$k] ?? ''))) === '' ? null : (mb_strlen($v, 'UTF-8') > $max ? throw new UserInputException(['products.error_long']) : $v);
        $sku = $clip('sku', 80); $barcode = $clip('barcode', 80); $desc = $clip('description', 2000); $url = $clip('external_url', 2048);
        if ($url !== null && !preg_match('#^https?://#i', $url)) { throw new UserInputException(['products.error_url']); }
        $active = !empty($d['is_active']) ? 1 : 0;
        $new = ['name' => $name, 'category_id' => $cat === '' ? null : $cat, 'base_unit_id' => $unit, 'sku' => $sku, 'barcode' => $barcode, 'description' => $desc, 'external_url' => $url, 'is_active' => $active];

        $this->pdo->beginTransaction();
        try {
            if ($id === null) {
                $id = UserAdmin::uuid();
                $this->pdo->prepare('INSERT INTO products (id, organization_id, category_id, base_unit_id, sku, name, description, barcode, external_url, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())')
                    ->execute([$id, $orgId, $new['category_id'], $unit, $sku, $name, $desc, $barcode, $url, $active]);
                $this->audit($orgId, $actor, 'product.create', $id, null, $new, $ip, $ua);
            } else {
                $st = $this->pdo->prepare('SELECT category_id, base_unit_id, sku, name, description, barcode, external_url, is_active FROM products WHERE id = ? AND organization_id = ? FOR UPDATE');
                $st->execute([$id, $orgId]);
                $cur = $st->fetch(PDO::FETCH_ASSOC);
                if (!$cur) { throw new UserInputException(['products.error_not_found']); }
                $cur['is_active'] = (int)$cur['is_active'];
                $changed = array_keys(array_filter($new, static fn($v, $k) => $cur[$k] !== $v, ARRAY_FILTER_USE_BOTH));
                if ($changed !== []) {
                    $this->pdo->prepare('UPDATE products SET category_id = ?, base_unit_id = ?, sku = ?, name = ?, description = ?, barcode = ?, external_url = ?, is_active = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?')
                        ->execute([$new['category_id'], $unit, $sku, $name, $desc, $barcode, $url, $active, $id, $orgId]);
                    $this->audit($orgId, $actor, 'product.update', $id, array_intersect_key($cur, array_flip($changed)), array_intersect_key($new, array_flip($changed)), $ip, $ua);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return $id;
    }

    // ---------------------------------------------------------------- attributes

    /**
     * Indicative price (optional, used for the approval threshold, R-09) and the "for resale" mark (extra confirmation at receipt, R-10).
     * Kept in product_attributes so the `products` table stays as it is.
     */
    public function setAttributes(string $orgId, ?string $actor, string $productId, ?string $price, bool $forResale, string $ip = '', string $ua = ''): void
    {
        $price = $price === null ? '' : trim(str_replace(',', '.', $price));
        if ($price !== '' && (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $price) || (float)$price <= 0)) { throw new UserInputException(['products.error_price']); }
        $this->pdo->beginTransaction();
        try {
            $this->lockProduct($orgId, $productId);
            $st = $this->pdo->prepare('SELECT indicative_price, for_resale FROM product_attributes WHERE organization_id = ? AND product_id = ? FOR UPDATE');
            $st->execute([$orgId, $productId]);
            $cur = $st->fetch(PDO::FETCH_ASSOC) ?: ['indicative_price' => null, 'for_resale' => 0];
            $new = ['indicative_price' => $price === '' ? null : number_format((float)$price, 2, '.', ''), 'for_resale' => $forResale ? 1 : 0];
            $cur = ['indicative_price' => $cur['indicative_price'] === null ? null : number_format((float)$cur['indicative_price'], 2, '.', ''), 'for_resale' => (int)$cur['for_resale']];
            if ($cur !== $new) {
                $this->pdo->prepare('INSERT INTO product_attributes (organization_id, product_id, indicative_price, for_resale, updated_by_membership_id, updated_at) VALUES (?,?,?,?,?,NOW())
                                     ON DUPLICATE KEY UPDATE indicative_price = VALUES(indicative_price), for_resale = VALUES(for_resale), updated_by_membership_id = VALUES(updated_by_membership_id), updated_at = NOW()')
                    ->execute([$orgId, $productId, $new['indicative_price'], $new['for_resale'], $actor]);
                if ($new['indicative_price'] !== $cur['indicative_price']) { $this->recordPrice($orgId, $actor, $productId, $new['indicative_price']); }
                $this->audit($orgId, $actor, 'product.attributes', $productId, $cur, $new, $ip, $ua);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /** Stamp the price entry (date) and append it to the history; a cleared price clears the date. Caller holds the transaction. */
    private function recordPrice(string $orgId, ?string $actor, string $productId, ?string $price): void
    {
        if ($price === null) {
            $this->pdo->prepare('UPDATE product_attributes SET price_entered_at = NULL WHERE organization_id = ? AND product_id = ?')->execute([$orgId, $productId]);
            return;
        }
        $this->pdo->prepare('UPDATE product_attributes SET price_entered_at = NOW() WHERE organization_id = ? AND product_id = ?')->execute([$orgId, $productId]);
        $this->pdo->prepare('INSERT INTO product_price_history (id, organization_id, product_id, price, entered_by_membership_id, entered_at) VALUES (?,?,?,?,?,NOW())')
            ->execute([UserAdmin::uuid(), $orgId, $productId, $price, $actor]);
    }

    private function ensureAttributes(string $orgId, ?string $actor, string $productId): void
    {
        $this->pdo->prepare('INSERT IGNORE INTO product_attributes (organization_id, product_id, for_resale, updated_by_membership_id, updated_at) VALUES (?,?,0,?,NOW())')->execute([$orgId, $productId, $actor]);
    }

    /** Only the "for resale" flag (the price has its own entry point, setPrice). */
    public function setResale(string $orgId, ?string $actor, string $productId, bool $forResale, string $ip = '', string $ua = ''): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->lockProduct($orgId, $productId);
            $this->ensureAttributes($orgId, $actor, $productId);
            $st = $this->pdo->prepare('SELECT for_resale FROM product_attributes WHERE organization_id = ? AND product_id = ? FOR UPDATE');
            $st->execute([$orgId, $productId]);
            $cur = (int)$st->fetchColumn();
            if ($cur !== ($forResale ? 1 : 0)) {
                $this->pdo->prepare('UPDATE product_attributes SET for_resale = ?, updated_by_membership_id = ?, updated_at = NOW() WHERE organization_id = ? AND product_id = ?')->execute([$forResale ? 1 : 0, $actor, $orgId, $productId]);
                $this->audit($orgId, $actor, 'product.attributes', $productId, ['for_resale' => $cur], ['for_resale' => $forResale ? 1 : 0], $ip, $ua);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /**
     * A price entry. Entering the same price again is a confirmation: the date is renewed and the entry goes into the history.
     * @throws UserInputException
     */
    public function setPrice(string $orgId, ?string $actor, string $productId, string $price, string $ip = '', string $ua = ''): void
    {
        $price = trim(str_replace(',', '.', $price));
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $price) || (float)$price <= 0) { throw new UserInputException(['products.error_price']); }
        $price = number_format((float)$price, 2, '.', '');
        $this->pdo->beginTransaction();
        try {
            $this->lockProduct($orgId, $productId);
            $this->ensureAttributes($orgId, $actor, $productId);
            $st = $this->pdo->prepare('SELECT indicative_price FROM product_attributes WHERE organization_id = ? AND product_id = ? FOR UPDATE');
            $st->execute([$orgId, $productId]);
            $old = $st->fetchColumn();
            $old = $old === false || $old === null ? null : number_format((float)$old, 2, '.', '');
            $this->pdo->prepare('UPDATE product_attributes SET indicative_price = ?, updated_by_membership_id = ?, updated_at = NOW() WHERE organization_id = ? AND product_id = ?')->execute([$price, $actor, $orgId, $productId]);
            $this->recordPrice($orgId, $actor, $productId, $price);
            $this->audit($orgId, $actor, 'product.price', $productId, ['indicative_price' => $old], ['indicative_price' => $price, 'confirmed' => $old === $price], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /**
     * Minimum stock (what should always be at hand) and standard quantity (what is ordered in one go). Both optional; empty clears.
     * @throws UserInputException
     */
    public function setStockRules(string $orgId, ?string $actor, string $productId, ?string $minimum, ?string $standard, string $ip = '', string $ua = ''): void
    {
        $norm = static function (?string $v): ?string {
            $v = trim(str_replace(',', '.', (string)$v));
            if ($v === '') { return null; }
            if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v) || (float)$v <= 0) { throw new UserInputException(['products.error_stock_rule']); }
            return number_format((float)$v, 2, '.', '');
        };
        $min = $norm($minimum); $std = $norm($standard);
        $this->pdo->beginTransaction();
        try {
            $this->lockProduct($orgId, $productId);
            $this->ensureAttributes($orgId, $actor, $productId);
            $st = $this->pdo->prepare('SELECT minimum_stock, standard_quantity FROM product_attributes WHERE organization_id = ? AND product_id = ? FOR UPDATE');
            $st->execute([$orgId, $productId]);
            $c = $st->fetch(PDO::FETCH_ASSOC);
            $cur = ['minimum_stock' => $c['minimum_stock'] === null ? null : number_format((float)$c['minimum_stock'], 2, '.', ''), 'standard_quantity' => $c['standard_quantity'] === null ? null : number_format((float)$c['standard_quantity'], 2, '.', '')];
            $new = ['minimum_stock' => $min, 'standard_quantity' => $std];
            if ($cur !== $new) {
                $this->pdo->prepare('UPDATE product_attributes SET minimum_stock = ?, standard_quantity = ?, updated_by_membership_id = ?, updated_at = NOW() WHERE organization_id = ? AND product_id = ?')->execute([$min, $std, $actor, $orgId, $productId]);
                $this->audit($orgId, $actor, 'product.stock_rules', $productId, $cur, $new, $ip, $ua);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /**
     * Shelf-life flag and the warning window (days before expiry; empty = default). When the flag is on, receiving asks for an expiry date.
     * @throws UserInputException
     */
    public function setExpiry(string $orgId, ?string $actor, string $productId, bool $hasExpiry, ?string $warnDays, string $ip = '', string $ua = ''): void
    {
        $w = trim((string)$warnDays);
        if ($w !== '' && (!preg_match('/^\d{1,3}$/', $w) || (int)$w < 1 || (int)$w > 365)) { throw new UserInputException(['products.error_expiry_days']); }
        $new = ['has_expiry' => $hasExpiry ? 1 : 0, 'expiry_warn_days' => $w === '' ? null : (int)$w];
        $this->pdo->beginTransaction();
        try {
            $this->lockProduct($orgId, $productId);
            $this->ensureAttributes($orgId, $actor, $productId);
            $st = $this->pdo->prepare('SELECT has_expiry, expiry_warn_days FROM product_attributes WHERE organization_id = ? AND product_id = ? FOR UPDATE');
            $st->execute([$orgId, $productId]);
            $c = $st->fetch(PDO::FETCH_ASSOC);
            $cur = ['has_expiry' => (int)$c['has_expiry'], 'expiry_warn_days' => $c['expiry_warn_days'] === null ? null : (int)$c['expiry_warn_days']];
            if ($cur !== $new) {
                $this->pdo->prepare('UPDATE product_attributes SET has_expiry = ?, expiry_warn_days = ?, updated_by_membership_id = ?, updated_at = NOW() WHERE organization_id = ? AND product_id = ?')->execute([$new['has_expiry'], $new['expiry_warn_days'], $actor, $orgId, $productId]);
                $this->audit($orgId, $actor, 'product.expiry', $productId, $cur, $new, $ip, $ua);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /** @return list<array{price:string,entered_at:string,who:?string}> newest first */
    public function priceHistory(string $orgId, string $productId, int $limit = 12): array
    {
        $st = $this->pdo->prepare('SELECT h.price, h.entered_at, u.full_name AS who FROM product_price_history h LEFT JOIN memberships m ON m.id = h.entered_by_membership_id LEFT JOIN users u ON u.id = m.user_id
                                    WHERE h.organization_id = ? AND h.product_id = ? ORDER BY h.entered_at DESC, h.id LIMIT ' . max(1, min(100, $limit)));
        $st->execute([$orgId, $productId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ---------------------------------------------------------------- aliases

    /** Replace the product's search aliases (what people type that is not the name). @param list<string> $aliases */
    public function setAliases(string $orgId, ?string $actor, string $productId, array $aliases, string $ip = '', string $ua = ''): void
    {
        $clean = [];
        foreach ($aliases as $a) {
            $a = trim((string)preg_replace('/\s+/u', ' ', (string)$a));
            if ($a === '') { continue; }
            if (mb_strlen($a, 'UTF-8') > 190) { throw new UserInputException(['products.error_long']); }
            $clean[ProductSearch::normalize($a)] ??= $a;
        }
        if (count($clean) > self::MAX_ALIASES) { throw new UserInputException(['products.error_aliases']); }
        $this->pdo->beginTransaction();
        try {
            $before = $this->lockProduct($orgId, $productId, 'aliases');
            $this->pdo->prepare('DELETE FROM product_search_aliases WHERE organization_id = ? AND product_id = ?')->execute([$orgId, $productId]);
            $ins = $this->pdo->prepare('INSERT INTO product_search_aliases (id, organization_id, product_id, alias, normalized_alias, created_by_membership_id, created_at) VALUES (?,?,?,?,?,?,NOW())');
            foreach ($clean as $norm => $a) { $ins->execute([UserAdmin::uuid(), $orgId, $productId, $a, $norm, $actor]); }
            $this->audit($orgId, $actor, 'product.aliases', $productId, ['count' => $before], ['aliases' => array_values($clean)], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    // ---------------------------------------------------------------- supplier links

    /**
     * Add or update links to suppliers; links are never deleted (untick "active" instead) and links not mentioned stay as they are.
     * At most one active link per product may be preferred (the primary supplier).
     * @param list<array{id?:string,supplier_id:string,order_unit_id:string,units_per_order_unit?:string,supplier_sku?:string,supplier_product_name?:string,is_preferred?:mixed,is_active?:mixed}> $rows
     */
    public function saveLinks(string $orgId, ?string $actor, string $productId, array $rows, string $ip = '', string $ua = ''): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->lockProduct($orgId, $productId);
            $cur = $this->pdo->prepare('SELECT id, supplier_id FROM product_suppliers WHERE product_id = ? AND organization_id = ?');
            $cur->execute([$productId, $orgId]);
            $bySupplier = array_column($cur->fetchAll(PDO::FETCH_ASSOC), 'id', 'supplier_id');
            $byId = array_flip($bySupplier);
            $sup = $this->pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE id = ? AND organization_id = ?');
            $uni = $this->pdo->prepare('SELECT COUNT(*) FROM units_of_measure WHERE id = ?');
            $seen = []; $prefer = null; $log = [];
            foreach ($rows as $r) {
                $sid = (string)($r['supplier_id'] ?? '');
                if ($sid === '' && ($r['id'] ?? '') === '') { continue; } // empty "add" row
                $id = (string)($r['id'] ?? '');
                if ($id !== '') { if (!isset($byId[$id])) { throw new UserInputException(['products.error_link']); } $sid = $byId[$id]; }
                $sup->execute([$sid, $orgId]); if ((int)$sup->fetchColumn() !== 1) { throw new UserInputException(['products.error_supplier']); }
                $unit = (string)($r['order_unit_id'] ?? ''); $uni->execute([$unit]); if ((int)$uni->fetchColumn() !== 1) { throw new UserInputException(['products.error_unit']); }
                $upo = str_replace(',', '.', trim((string)($r['units_per_order_unit'] ?? '1'))); if ($upo === '') { $upo = '1'; }
                if (!preg_match('/^\d{1,9}(\.\d{1,6})?$/', $upo) || (float)$upo <= 0) { throw new UserInputException(['products.error_units_per']); }
                if (isset($seen[$sid])) { throw new UserInputException(['products.error_link_dup']); }
                $seen[$sid] = true;
                $sku = mb_substr(trim((string)($r['supplier_sku'] ?? '')), 0, 100, 'UTF-8'); $nm = mb_substr(trim((string)($r['supplier_product_name'] ?? '')), 0, 190, 'UTF-8');
                $active = !empty($r['is_active']) ? 1 : 0; $pref = (!empty($r['is_preferred']) && $active) ? 1 : 0;
                if ($pref) { if ($prefer !== null) { throw new UserInputException(['products.error_preferred']); } $prefer = $sid; }
                $row = [$unit, $upo, $sku === '' ? null : $sku, $nm === '' ? null : $nm, $pref, $active];
                if (isset($bySupplier[$sid])) {
                    $this->pdo->prepare('UPDATE product_suppliers SET order_unit_id = ?, units_per_order_unit = ?, supplier_sku = ?, supplier_product_name = ?, is_preferred = ?, is_active = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?')
                        ->execute(array_merge($row, [$bySupplier[$sid], $orgId]));
                    $log[] = ['supplier_id' => $sid, 'preferred' => $pref, 'active' => $active];
                } else {
                    $this->pdo->prepare('INSERT INTO product_suppliers (id, organization_id, product_id, supplier_id, order_unit_id, units_per_order_unit, supplier_sku, supplier_product_name, is_preferred, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())')
                        ->execute([UserAdmin::uuid(), $orgId, $productId, $sid, $unit, $upo, $row[2], $row[3], $pref, $active]);
                    $log[] = ['supplier_id' => $sid, 'preferred' => $pref, 'active' => $active, 'added' => true];
                }
            }
            if ($prefer !== null) { // the primary supplier is exclusive; links not mentioned in the form lose the mark
                $this->pdo->prepare('UPDATE product_suppliers SET is_preferred = 0, updated_at = NOW() WHERE organization_id = ? AND product_id = ? AND supplier_id <> ? AND is_preferred = 1')->execute([$orgId, $productId, $prefer]);
            }
            if ($log !== []) { $this->audit($orgId, $actor, 'product.links', $productId, null, ['links' => $log], $ip, $ua); }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }

    /**
     * Link many products to one supplier at once (the "connect products" page). A new link uses the product's base unit, 1 unit per order unit.
     * An existing link is switched back on. $makePrimary makes this supplier the primary one for every chosen product; otherwise it only becomes
     * primary where the product has no active primary supplier yet.
     * @param list<string> $productIds up to 500
     * @return array{added:int,reactivated:int,unchanged:int,primary:int}
     */
    public function bulkLink(string $orgId, ?string $actor, array $productIds, string $supplierId, bool $makePrimary, string $ip = '', string $ua = ''): array
    {
        $productIds = array_values(array_unique(array_map('strval', $productIds)));
        if ($productIds === []) { throw new UserInputException(['products.error_bulk_none']); }
        if (count($productIds) > 500) { throw new UserInputException(['products.error_bulk_many']); }
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM suppliers WHERE id = ? AND organization_id = ? AND is_active = 1');
        $st->execute([$supplierId, $orgId]);
        if ((int)$st->fetchColumn() !== 1) { throw new UserInputException(['products.error_supplier']); }
        $res = ['added' => 0, 'reactivated' => 0, 'unchanged' => 0, 'primary' => 0];
        $this->pdo->beginTransaction();
        try {
            $in = implode(',', array_fill(0, count($productIds), '?'));
            $st = $this->pdo->prepare("SELECT id, base_unit_id FROM products WHERE organization_id = ? AND id IN ($in) FOR UPDATE");
            $st->execute(array_merge([$orgId], $productIds));
            $units = $st->fetchAll(PDO::FETCH_KEY_PAIR);
            if (count($units) !== count($productIds)) { throw new UserInputException(['products.error_not_found']); }
            $ex = $this->pdo->prepare('SELECT id, is_active, is_preferred FROM product_suppliers WHERE product_id = ? AND supplier_id = ? AND organization_id = ?');
            $hasPrimary = $this->pdo->prepare('SELECT COUNT(*) FROM product_suppliers WHERE product_id = ? AND organization_id = ? AND is_active = 1 AND is_preferred = 1 AND supplier_id <> ?');
            $clear = $this->pdo->prepare('UPDATE product_suppliers SET is_preferred = 0, updated_at = NOW() WHERE organization_id = ? AND product_id = ? AND supplier_id <> ? AND is_preferred = 1');
            $log = [];
            foreach ($units as $pid => $unit) {
                $ex->execute([$pid, $supplierId, $orgId]);
                $row = $ex->fetch(PDO::FETCH_ASSOC);
                $hasPrimary->execute([$pid, $orgId, $supplierId]);
                $pref = ($makePrimary || (int)$hasPrimary->fetchColumn() === 0) ? 1 : 0;
                if (!$row) {
                    $this->pdo->prepare('INSERT INTO product_suppliers (id, organization_id, product_id, supplier_id, order_unit_id, units_per_order_unit, is_preferred, is_active, created_at, updated_at) VALUES (?,?,?,?,?,1,?,1,NOW(),NOW())')
                        ->execute([UserAdmin::uuid(), $orgId, $pid, $supplierId, $unit, $pref]);
                    $res['added']++;
                } elseif ((int)$row['is_active'] === 0) {
                    $this->pdo->prepare('UPDATE product_suppliers SET is_active = 1, is_preferred = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?')->execute([$pref, $row['id'], $orgId]);
                    $res['reactivated']++;
                } elseif ($pref && (int)$row['is_preferred'] === 0) {
                    $this->pdo->prepare('UPDATE product_suppliers SET is_preferred = 1, updated_at = NOW() WHERE id = ? AND organization_id = ?')->execute([$row['id'], $orgId]);
                    $res['primary']++;
                } else { $res['unchanged']++; continue; }
                if ($pref) { $clear->execute([$orgId, $pid, $supplierId]); }
                $log[] = $pid;
            }
            $this->audit($orgId, $actor, 'product.links', $log[0] ?? $productIds[0], null, ['bulk_supplier_id' => $supplierId, 'primary' => $makePrimary, 'products' => count($log), 'result' => $res], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return $res;
    }

    /**
     * Put many products into one group at once (the "connect groups" page). $categoryId '' removes the group.
     * Products already in that group are left alone; the change is audited per product (old and new group).
     * @param list<string> $productIds up to 500
     * @return array{changed:int,unchanged:int}
     */
    public function bulkCategory(string $orgId, ?string $actor, array $productIds, string $categoryId, string $ip = '', string $ua = ''): array
    {
        $productIds = array_values(array_unique(array_map('strval', $productIds)));
        if ($productIds === []) { throw new UserInputException(['products.error_bulk_none']); }
        if (count($productIds) > 500) { throw new UserInputException(['products.error_bulk_many']); }
        if ($categoryId !== '') {
            $st = $this->pdo->prepare('SELECT COUNT(*) FROM product_categories WHERE id = ? AND organization_id = ? AND is_active = 1');
            $st->execute([$categoryId, $orgId]);
            if ((int)$st->fetchColumn() !== 1) { throw new UserInputException(['products.error_category']); }
        }
        $new = $categoryId === '' ? null : $categoryId; $res = ['changed' => 0, 'unchanged' => 0];
        $this->pdo->beginTransaction();
        try {
            $in = implode(',', array_fill(0, count($productIds), '?'));
            $st = $this->pdo->prepare("SELECT id, category_id FROM products WHERE organization_id = ? AND id IN ($in) FOR UPDATE");
            $st->execute(array_merge([$orgId], $productIds));
            $cur = $st->fetchAll(PDO::FETCH_KEY_PAIR);
            if (count($cur) !== count($productIds)) { throw new UserInputException(['products.error_not_found']); }
            $up = $this->pdo->prepare('UPDATE products SET category_id = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?');
            foreach ($cur as $pid => $old) {
                if (($old === '' ? null : $old) === $new) { $res['unchanged']++; continue; }
                $up->execute([$new, $pid, $orgId]);
                $this->audit($orgId, $actor, 'product.update', (string)$pid, ['category_id' => $old], ['category_id' => $new, 'bulk' => true], $ip, $ua);
                $res['changed']++;
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return $res;
    }

    /** How many active products have no group (the work left on the "connect groups" page). */
    public function ungroupedCount(string $orgId): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM products WHERE organization_id = ? AND is_active = 1 AND category_id IS NULL');
        $st->execute([$orgId]);
        return (int)$st->fetchColumn();
    }

    /** How many active products have no active supplier link (the work left on the "connect products" page). */
    public function unlinkedCount(string $orgId): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM products p WHERE p.organization_id = ? AND p.is_active = 1 AND NOT EXISTS (SELECT 1 FROM product_suppliers x WHERE x.product_id = p.id AND x.is_active = 1)');
        $st->execute([$orgId]);
        return (int)$st->fetchColumn();
    }

    // ---------------------------------------------------------------- picture

    /**
     * Replace the product picture with an uploaded one (the old file is kept on disk: it may be the original).
     * @param array $field the $_FILES entry
     */
    public function setImage(string $orgId, ?string $actor, string $productId, array $field, bool $requireUploaded = true, string $ip = '', string $ua = ''): void
    {
        if ($this->find($orgId, $productId) === null) { throw new UserInputException(['products.error_not_found']); }
        $err = (int)($field['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) { throw new UserInputException(['products.error_image_none']); }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) { throw new UserInputException(['products.error_image_size']); }
        if ($err !== UPLOAD_ERR_OK || ($requireUploaded && !is_uploaded_file((string)$field['tmp_name']))) { throw new UserInputException(['products.error_image_upload']); }
        $r = ImageEncoder::encode((string)$field['tmp_name'], $this->storageDir . '/product-images', self::IMAGE_SIDE, 85, 20 * 1024 * 1024, 'products.error_image_type', 'products.error_image_size', 'products.error_image_upload');
        try {
            $this->pdo->beginTransaction();
            $this->lockProduct($orgId, $productId);
            $st = $this->pdo->prepare('SELECT image_path FROM products WHERE id = ?'); $st->execute([$productId]);
            $old = (string)$st->fetchColumn();
            $this->pdo->prepare('UPDATE products SET image_path = ?, updated_at = NOW() WHERE id = ? AND organization_id = ?')->execute([$r['file'], $productId, $orgId]);
            $this->audit($orgId, $actor, 'product.image', $productId, ['image' => $old === '' ? null : $old], ['image' => $r['file']], $ip, $ua);
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } @unlink($this->storageDir . '/product-images/' . $r['file']); throw $e; }
    }

    // ---------------------------------------------------------------- categories

    /** @return list<array{id:string,name:string,parent_id:?string,is_active:int,products:int}> */
    public function categories(string $orgId): array
    {
        $st = $this->pdo->prepare('SELECT c.id, c.name, c.parent_id, c.is_active, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.organization_id = c.organization_id) AS products
                                     FROM product_categories c WHERE c.organization_id = ? ORDER BY c.is_active DESC, c.name');
        $st->execute([$orgId]);
        return array_map(static fn($r) => ['id' => $r['id'], 'name' => $r['name'], 'parent_id' => $r['parent_id'], 'is_active' => (int)$r['is_active'], 'products' => (int)$r['products']], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Create (id = null) or update a product group: name, parent (no cycles), active. Groups are never deleted.
     * The name must be unique among ACTIVE groups only (case-insensitive): an inactive group never blocks a name.
     * The check runs only when the name changes, when a group is created, or when an inactive group is switched on,
     * so an old duplicate that nobody touches cannot block saving other rows.
     */
    public function saveCategory(string $orgId, ?string $actor, ?string $id, string $name, ?string $parentId, bool $active, string $ip = '', string $ua = ''): string
    {
        $name = trim((string)preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) { throw new UserInputException(['products.error_cat_name']); }
        $parentId = ($parentId === null || $parentId === '') ? null : $parentId;
        $all = array_column($this->categories($orgId), 'parent_id', 'id');
        if ($parentId !== null) {
            if (!array_key_exists($parentId, $all)) { throw new UserInputException(['products.error_category']); }
            for ($p = $parentId, $n = 0; $p !== null && $n < 100; $p = $all[$p] ?? null, $n++) { if ($id !== null && $p === $id) { throw new UserInputException(['products.error_cat_cycle']); } }
        }
        $this->pdo->beginTransaction();
        try {
            if ($id === null) {
                if ($active) { $this->assertCategoryNameFree($orgId, $name, ''); }
                $id = UserAdmin::uuid();
                $this->pdo->prepare('INSERT INTO product_categories (id, organization_id, name, parent_id, is_active, created_at) VALUES (?,?,?,?,?,NOW())')->execute([$id, $orgId, $name, $parentId, $active ? 1 : 0]);
                $this->audit($orgId, $actor, 'category.create', $id, null, ['name' => $name, 'parent_id' => $parentId, 'is_active' => $active], $ip, $ua);
            } else {
                $st = $this->pdo->prepare('SELECT name, parent_id, is_active FROM product_categories WHERE id = ? AND organization_id = ? FOR UPDATE'); $st->execute([$id, $orgId]);
                $cur = $st->fetch(PDO::FETCH_ASSOC);
                if (!$cur) { throw new UserInputException(['products.error_category']); }
                $new = ['name' => $name, 'parent_id' => $parentId, 'is_active' => $active ? 1 : 0]; $cur['is_active'] = (int)$cur['is_active'];
                if ($active && ($cur['name'] !== $name || $cur['is_active'] === 0)) { $this->assertCategoryNameFree($orgId, $name, $id); }
                if ($cur !== $new) {
                    $this->pdo->prepare('UPDATE product_categories SET name = ?, parent_id = ?, is_active = ? WHERE id = ? AND organization_id = ?')->execute([$name, $parentId, $active ? 1 : 0, $id, $orgId]);
                    $this->audit($orgId, $actor, 'category.update', $id, $cur, $new, $ip, $ua);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
        return $id;
    }

    // ---------------------------------------------------------------- internals

    /** Refuses a group name already used by another active group of the organisation (case-insensitive). */
    private function assertCategoryNameFree(string $orgId, string $name, string $exceptId): void
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM product_categories WHERE organization_id = ? AND is_active = 1 AND LOWER(name) = LOWER(?) AND id <> ?');
        $st->execute([$orgId, $name, $exceptId]);
        if ((int)$st->fetchColumn() > 0) { throw new UserInputException(['products.error_cat_taken']); }
    }

    /** Locks the product row; returns the alias count when $what = 'aliases'. */
    private function lockProduct(string $orgId, string $productId, string $what = ''): int
    {
        $st = $this->pdo->prepare('SELECT id FROM products WHERE id = ? AND organization_id = ? FOR UPDATE'); $st->execute([$productId, $orgId]);
        if ($st->fetchColumn() === false) { throw new UserInputException(['products.error_not_found']); }
        if ($what !== 'aliases') { return 0; }
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM product_search_aliases WHERE organization_id = ? AND product_id = ?'); $st->execute([$orgId, $productId]);
        return (int)$st->fetchColumn();
    }

    private function audit(string $orgId, ?string $actor, string $action, string $entityId, ?array $before, ?array $after, string $ip, string $ua): void
    {
        $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())')
            ->execute([UserAdmin::uuid(), $orgId, $actor, $action, str_starts_with($action, 'category') ? 'product_category' : 'product', $entityId,
                $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE), $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
                $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
    }
}
