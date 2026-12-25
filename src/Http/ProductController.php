<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{ProductAdmin, UserInputException};

/** /products and /categories: product administration (permission catalog.manage). Nothing is deleted, only deactivated. */
final class ProductController
{
    private const PER_PAGE = 50;
    private const LINK_LIMIT = 200;

    private static function admin(): ProductAdmin { return new ProductAdmin(Db::pdo(), dirname(__DIR__, 2) . '/storage'); }

    private static function guard(bool $post = false): array
    {
        $tooBig = $post && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0; // upload over post_max_size
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('catalog.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        if ($tooBig) { Session::flash('error', t('products.error_image_size')); View::redirect('/products'); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    private static function ctx(): array { return [$_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]; }

    private static function form(?array $p, array $errors, array $u, array $keep = []): void
    {
        $a = self::admin();
        $canPricing = Auth::can('pricing.manage');
        View::render('products/form', ['p' => $p, 'opt' => $a->options($u['organization_id']), 'errors' => $errors, 'keep' => $keep, 'canPricing' => $canPricing,
            'history' => $canPricing && $p && ($p['id'] ?? '') !== '' ? $a->priceHistory($u['organization_id'], (string)$p['id']) : [],
            'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'products']);
    }

    private static function fields(): array
    {
        return ['name' => (string)($_POST['name'] ?? ''), 'category_id' => (string)($_POST['category_id'] ?? ''), 'base_unit_id' => (string)($_POST['base_unit_id'] ?? ''), 'sku' => (string)($_POST['sku'] ?? ''),
            'barcode' => (string)($_POST['barcode'] ?? ''), 'description' => (string)($_POST['description'] ?? ''), 'external_url' => (string)($_POST['external_url'] ?? ''), 'is_active' => !empty($_POST['is_active'])];
    }

    public static function index(): void
    {
        $u = self::guard(); $a = self::admin();
        $q = mb_substr((string)($_GET['q'] ?? ''), 0, 100, 'UTF-8'); $cat = (string)($_GET['cat'] ?? ''); $st = (string)($_GET['status'] ?? 'active');
        $st = in_array($st, ['active', 'inactive', 'all'], true) ? $st : 'active';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $sup = (string)($_GET['supplier'] ?? '');
        $r = $a->list($u['organization_id'], $q, $cat, $st, self::PER_PAGE, ($page - 1) * self::PER_PAGE, $sup);
        View::render('products/index', ['rows' => $r['rows'], 'total' => $r['total'], 'page' => $page, 'pages' => max(1, (int)ceil($r['total'] / self::PER_PAGE)), 'q' => $q, 'cat' => $cat, 'status' => $st, 'sup' => $sup, 'unlinked' => $a->unlinkedCount($u['organization_id']), 'canPricing' => Auth::can('pricing.manage'),
            'suppliers' => $a->options($u['organization_id'])['suppliers'], 'categories' => $a->categories($u['organization_id']), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'products']);
    }

    /** GET /products/link: connect many products to one supplier (tick, choose the supplier, save). */
    public static function linkPage(): void
    {
        $u = self::guard(); $a = self::admin(); $org = $u['organization_id'];
        $q = mb_substr((string)($_GET['q'] ?? ''), 0, 100, 'UTF-8'); $cat = (string)($_GET['cat'] ?? ''); $sup = (string)($_GET['supplier'] ?? 'none');
        $r = $a->list($org, $q, $cat, 'active', self::LINK_LIMIT, 0, $sup === '' ? 'none' : $sup);
        View::render('products/link', ['rows' => $r['rows'], 'total' => $r['total'], 'limit' => self::LINK_LIMIT, 'q' => $q, 'cat' => $cat, 'sup' => $sup === '' ? 'none' : $sup,
            'suppliers' => $a->options($org)['suppliers'], 'categories' => $a->categories($org), 'unlinked' => $a->unlinkedCount($org),
            'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'products']);
    }

    public static function linkSave(): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx();
        $back = '/products/link?' . http_build_query(['q' => (string)($_POST['q'] ?? ''), 'cat' => (string)($_POST['cat'] ?? ''), 'supplier' => (string)($_POST['filter_supplier'] ?? 'none')]);
        try {
            $r = self::admin()->bulkLink($u['organization_id'], $u['membership_id'], array_map('strval', (array)($_POST['products'] ?? [])), (string)($_POST['supplier_id'] ?? ''), !empty($_POST['primary']), $ip, $ua);
            Session::flash('done', t('products.bulk_done', ['added' => $r['added'], 'reactivated' => $r['reactivated'], 'primary' => $r['primary'], 'unchanged' => $r['unchanged']]));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect($back);
    }

    /** GET /products/group: put many products into one group (tick, choose the group, save). */
    public static function groupPage(): void
    {
        $u = self::guard(); $a = self::admin(); $org = $u['organization_id'];
        $q = mb_substr((string)($_GET['q'] ?? ''), 0, 100, 'UTF-8'); $cat = (string)($_GET['cat'] ?? '-'); $sup = (string)($_GET['supplier'] ?? '');
        $r = $a->list($org, $q, $cat === '' ? '-' : $cat, 'active', self::LINK_LIMIT, 0, $sup === '' ? null : $sup);
        View::render('products/group', ['rows' => $r['rows'], 'total' => $r['total'], 'limit' => self::LINK_LIMIT, 'q' => $q, 'cat' => $cat === '' ? '-' : $cat, 'sup' => $sup,
            'suppliers' => $a->options($org)['suppliers'], 'categories' => $a->categories($org), 'ungrouped' => $a->ungroupedCount($org),
            'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'products']);
    }

    public static function groupSave(): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx();
        $back = '/products/group?' . http_build_query(['q' => (string)($_POST['q'] ?? ''), 'cat' => (string)($_POST['cat'] ?? '-'), 'supplier' => (string)($_POST['filter_supplier'] ?? '')]);
        try {
            $r = self::admin()->bulkCategory($u['organization_id'], $u['membership_id'], array_map('strval', (array)($_POST['products'] ?? [])), (string)($_POST['category_id'] ?? ''), $ip, $ua);
            Session::flash('done', t('products.group_done', ['changed' => $r['changed'], 'unchanged' => $r['unchanged']]));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect($back);
    }

    /** "?back=..." for a redirect or link, so that leaving an edit screen returns to the filtered list it was opened from. Empty when nothing valid was given. */
    private static function backQs(): string { $b = safe_back($_GET['back'] ?? null); return $b === '' ? '' : '?back=' . rawurlencode($b); }

    public static function create(): void
    {
        $u = self::guard();
        self::form(['id' => '', 'name' => '', 'category_id' => '', 'base_unit_id' => '', 'sku' => '', 'barcode' => '', 'description' => '', 'external_url' => '', 'is_active' => 1, 'image_path' => '', 'aliases' => [], 'links' => []], [], $u);
    }

    public static function store(): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $d = self::fields();
        try { $id = self::admin()->save($u['organization_id'], $u['membership_id'], null, $d, $ip, $ua); }
        catch (UserInputException $e) { http_response_code(422); self::form(array_merge($d, ['id' => '', 'image_path' => '', 'aliases' => [], 'links' => [], 'is_active' => (int)$d['is_active']]), $e->keys, $u); return; }
        Session::flash('done', t('products.created'));
        View::redirect('/products/' . $id . self::backQs());
    }

    public static function edit(array $p): void
    {
        $u = self::guard();
        $row = self::admin()->find($u['organization_id'], (string)($p['id'] ?? ''));
        if (!$row) { http_response_code(404); exit('Not found'); }
        self::form($row, [], $u);
    }

    public static function update(array $p): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $a = self::admin(); $id = (string)($p['id'] ?? '');
        $row = $a->find($u['organization_id'], $id);
        if (!$row) { http_response_code(404); exit('Not found'); }
        $d = self::fields();
        try { $a->save($u['organization_id'], $u['membership_id'], $id, $d, $ip, $ua); }
        catch (UserInputException $e) { http_response_code(422); self::form(array_merge($row, $d, ['is_active' => (int)$d['is_active']]), $e->keys, $u); return; }
        Session::flash('done', t('products.saved'));
        View::redirect('/products/' . $id . self::backQs());
    }

    public static function attributes(array $p): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $id = (string)($p['id'] ?? '');
        try { self::admin()->setResale($u['organization_id'], $u['membership_id'], $id, ($_POST['for_resale'] ?? '') === '1', $ip, $ua); Session::flash('done', t('products.saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/products/' . $id . self::backQs());
    }

    private static function pricingGuard(): array
    {
        $u = self::guard(true);
        if (!Auth::can('pricing.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        return $u;
    }

    /** POST /products/{id}/price: a price entry (the same price again is a confirmation). */
    public static function price(array $p): void
    {
        $u = self::pricingGuard(); [$ip, $ua] = self::ctx(); $id = (string)($p['id'] ?? '');
        try { self::admin()->setPrice($u['organization_id'], $u['membership_id'], $id, (string)($_POST['price'] ?? ''), $ip, $ua); Session::flash('done', t('products.price_saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/products/' . $id . self::backQs());
    }

    /** POST /products/{id}/expiry: shelf-life flag and warning days (catalogue managers). */
    public static function expiry(array $p): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $id = (string)($p['id'] ?? '');
        try { self::admin()->setExpiry($u['organization_id'], $u['membership_id'], $id, ($_POST['has_expiry'] ?? '') === '1', (string)($_POST['expiry_warn_days'] ?? ''), $ip, $ua); Session::flash('done', t('products.saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/products/' . $id . self::backQs());
    }

    /** POST /products/{id}/stock-rules: minimum stock and standard quantity. */
    public static function stockRules(array $p): void
    {
        $u = self::pricingGuard(); [$ip, $ua] = self::ctx(); $id = (string)($p['id'] ?? '');
        try { self::admin()->setStockRules($u['organization_id'], $u['membership_id'], $id, (string)($_POST['minimum_stock'] ?? ''), (string)($_POST['standard_quantity'] ?? ''), $ip, $ua); Session::flash('done', t('products.saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/products/' . $id . self::backQs());
    }

    public static function aliases(array $p): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $id = (string)($p['id'] ?? '');
        try { self::admin()->setAliases($u['organization_id'], $u['membership_id'], $id, preg_split('/\R/u', (string)($_POST['aliases'] ?? '')) ?: [], $ip, $ua); Session::flash('done', t('products.saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/products/' . $id . self::backQs());
    }

    public static function links(array $p): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $id = (string)($p['id'] ?? '');
        $rows = [];
        foreach ((array)($_POST['links'] ?? []) as $r) {
            if (!is_array($r)) { continue; }
            $rows[] = ['id' => (string)($r['id'] ?? ''), 'supplier_id' => (string)($r['supplier_id'] ?? ''), 'order_unit_id' => (string)($r['order_unit_id'] ?? ''), 'units_per_order_unit' => (string)($r['units'] ?? '1'),
                'supplier_sku' => (string)($r['sku'] ?? ''), 'supplier_product_name' => (string)($r['name'] ?? ''), 'is_active' => $r['active'] ?? '', 'is_preferred' => (($_POST['preferred'] ?? '') !== '' && ($_POST['preferred'] ?? '') === (string)($r['key'] ?? '#')) ? '1' : ''];
        }
        try { self::admin()->saveLinks($u['organization_id'], $u['membership_id'], $id, $rows, $ip, $ua); Session::flash('done', t('products.saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/products/' . $id . self::backQs());
    }

    public static function image(array $p): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $id = (string)($p['id'] ?? '');
        try { self::admin()->setImage($u['organization_id'], $u['membership_id'], $id, (array)($_FILES['image'] ?? []), true, $ip, $ua); Session::flash('done', t('products.image_saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/products/' . $id . self::backQs());
    }

    public static function categories(): void
    {
        $u = self::guard();
        View::render('products/categories', ['rows' => self::admin()->categories($u['organization_id']), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'products']);
    }

    /** POST /categories: saves the edited rows and the optional new one; the first error stops the rest (what was saved before it stays). */
    public static function saveCategories(): void
    {
        $u = self::guard(true); [$ip, $ua] = self::ctx(); $a = self::admin(); $org = $u['organization_id'];
        try {
            foreach ((array)($_POST['cat'] ?? []) as $id => $r) {
                if (!is_array($r)) { continue; }
                $a->saveCategory($org, $u['membership_id'], (string)$id, (string)($r['name'] ?? ''), (string)($r['parent'] ?? ''), !empty($r['active']), $ip, $ua);
            }
            if (trim((string)($_POST['new_name'] ?? '')) !== '') { $a->saveCategory($org, $u['membership_id'], null, (string)$_POST['new_name'], (string)($_POST['new_parent'] ?? ''), true, $ip, $ua); }
            Session::flash('done', t('products.saved'));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/categories');
    }
}
