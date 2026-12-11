<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{RoleAdmin, UserInputException};

/** /roles: list, create (optionally from a copy), edit name and permissions (docs/en/ROLES.md). */
final class RoleController
{
    private static function admin(): RoleAdmin { return new RoleAdmin(Db::pdo()); }

    private static function guard(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('roles.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    /** RL-03: Super Admin may grant everything (null); everyone else only what they hold. */
    private static function grantable(RoleAdmin $a, array $u): ?array { return Auth::isSuperAdmin() ? null : $a->heldCodes($u['membership_id']); }

    private static function ctx(): array { return [$_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]; }

    private static function form(string $mode, array $row, array $errors, array $u, ?string $copyName = null): void
    {
        $a = self::admin();
        View::render('roles/form', ['mode' => $mode, 'row' => $row, 'perms' => $a->permissions(), 'grantable' => self::grantable($a, $u), 'errors' => $errors,
            'copyName' => $copyName, 'done' => Session::flash('done'), 'active' => 'roles']);
    }

    public static function index(): void
    {
        $u = self::guard();
        View::render('roles/index', ['roles' => self::admin()->all($u['organization_id']), 'done' => Session::flash('done'), 'active' => 'roles']);
    }

    public static function create(): void
    {
        $u = self::guard(); $a = self::admin();
        $row = ['id' => '', 'code' => '', 'name' => '', 'is_system' => 0, 'codes' => []];
        $copy = null;
        if (($_GET['copy'] ?? '') !== '' && ($src = $a->find($u['organization_id'], (string)$_GET['copy']))) { $row['codes'] = $src['codes']; $copy = $src['name']; }
        self::form('new', $row, [], $u, $copy);
    }

    public static function store(): void
    {
        $u = self::guard(true); $a = self::admin(); [$ip, $ua] = self::ctx();
        $codes = array_map('strval', (array)($_POST['perms'] ?? []));
        try { $id = $a->create($u['organization_id'], $u['membership_id'], (string)($_POST['name'] ?? ''), $codes, self::grantable($a, $u), $ip, $ua); }
        catch (UserInputException $e) {
            http_response_code(422);
            self::form('new', ['id' => '', 'code' => '', 'name' => (string)($_POST['name'] ?? ''), 'is_system' => 0, 'codes' => $codes], $e->keys, $u);
            return;
        }
        Session::flash('done', t('roles.created'));
        View::redirect('/roles/' . $id);
    }

    public static function edit(array $p): void
    {
        $u = self::guard();
        $row = self::admin()->find($u['organization_id'], (string)($p['id'] ?? ''));
        if (!$row) { http_response_code(404); exit('Not found'); }
        self::form('edit', $row, [], $u);
    }

    public static function update(array $p): void
    {
        $u = self::guard(true); $a = self::admin(); [$ip, $ua] = self::ctx();
        $id = (string)($p['id'] ?? '');
        $codes = array_map('strval', (array)($_POST['perms'] ?? []));
        try { $a->update($u['organization_id'], $u['membership_id'], $id, (string)($_POST['name'] ?? ''), $codes, self::grantable($a, $u), $ip, $ua); }
        catch (UserInputException $e) {
            $row = $a->find($u['organization_id'], $id);
            if (!$row) { http_response_code(404); exit('Not found'); }
            http_response_code(422);
            self::form('edit', array_merge($row, ['name' => (string)($_POST['name'] ?? $row['name']), 'codes' => $codes]), $e->keys, $u);
            return;
        }
        Session::flash('done', t('roles.saved'));
        View::redirect('/roles/' . $id);
    }

    /** GET /roles/{id}/catalog: R-05, restrict the role to chosen products. */
    public static function catalog(array $p): void
    {
        $u = self::guard(); $a = self::admin();
        $role = $a->find($u['organization_id'], (string)($p['id'] ?? ''));
        if (!$role) { http_response_code(404); exit('Not found'); }
        self::catalogForm($role, $a->catalog($u['organization_id'], $role['id']), [], $u);
    }

    public static function saveCatalog(array $p): void
    {
        $u = self::guard(true); $a = self::admin(); [$ip, $ua] = self::ctx();
        $role = $a->find($u['organization_id'], (string)($p['id'] ?? ''));
        if (!$role) { http_response_code(404); exit('Not found'); }
        $restricts = ($_POST['restricts'] ?? '') === '1';
        $ids = array_map('strval', (array)($_POST['products'] ?? []));
        try { $a->setCatalog($u['organization_id'], $u['membership_id'], $role['id'], $restricts, $ids, $ip, $ua); }
        catch (UserInputException $e) {
            http_response_code(422);
            self::catalogForm($role, ['restricts' => $restricts, 'product_ids' => $ids], $e->keys, $u);
            return;
        }
        Session::flash('done', t('roles.catalog_saved'));
        View::redirect('/roles/' . $role['id'] . '/catalog');
    }

    private static function catalogForm(array $role, array $state, array $errors, array $u): void
    {
        View::render('roles/catalog', ['role' => $role, 'state' => $state, 'products' => self::admin()->pickableProducts($u['organization_id']),
            'errors' => $errors, 'done' => Session::flash('done'), 'active' => 'roles']);
    }
}
