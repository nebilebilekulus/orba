<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{SupplierAdmin, UserInputException};

/** /suppliers: list, edit identity and fulfilment mode, merge duplicates (permission supplier.manage). */
final class SupplierController
{
    private static function guard(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('supplier.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    public static function index(): void
    {
        $u = self::guard();
        $rows = (new SupplierAdmin(Db::pdo()))->list($u['organization_id']);
        View::render('suppliers/index', ['rows' => $rows, 'confirmed' => count(SupplierAdmin::CONFIRMED), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'suppliers']);
    }

    public static function create(): void
    {
        self::guard();
        View::render('suppliers/new', ['s' => ['name' => '', 'pib' => '', 'fulfilment_mode' => 'delivery', 'phone' => '', 'email' => ''] + SupplierAdmin::extraFromPost([]), 'errors' => [], 'active' => 'suppliers']);
    }

    public static function store(): void
    {
        $u = self::guard(true);
        $in = ['name' => (string)($_POST['name'] ?? ''), 'pib' => (string)($_POST['pib'] ?? ''), 'fulfilment_mode' => (string)($_POST['mode'] ?? ''), 'phone' => (string)($_POST['phone'] ?? ''), 'email' => (string)($_POST['email'] ?? '')] + SupplierAdmin::extraFromPost($_POST);
        try { (new SupplierAdmin(Db::pdo()))->create($u['organization_id'], $u['membership_id'], $in['name'], $in['pib'], $in['fulfilment_mode'], $in['phone'], $in['email'], $_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), SupplierAdmin::extraFromPost($_POST)); }
        catch (UserInputException $e) { http_response_code(422); View::render('suppliers/new', ['s' => $in, 'errors' => $e->keys, 'active' => 'suppliers']); return; }
        Session::flash('done', t('suppliers.created'));
        View::redirect('/suppliers');
    }

    public static function edit(array $p): void
    {
        $u = self::guard();
        $s = (new SupplierAdmin(Db::pdo()))->find($u['organization_id'], (string)($p['id'] ?? ''));
        if (!$s) { http_response_code(404); exit('Not found'); }
        View::render('suppliers/form', ['s' => $s, 'errors' => [], 'active' => 'suppliers']);
    }

    public static function update(array $p): void
    {
        $u = self::guard(true);
        $a = new SupplierAdmin(Db::pdo()); $id = (string)($p['id'] ?? '');
        $s = $a->find($u['organization_id'], $id);
        if (!$s) { http_response_code(404); exit('Not found'); }
        try { $a->update($u['organization_id'], $id, (string)($_POST['name'] ?? ''), (string)($_POST['pib'] ?? ''), (string)($_POST['mode'] ?? ''), !empty($_POST['active']),
            SupplierAdmin::extraFromPost($_POST), (string)($_POST['phone'] ?? ''), (string)($_POST['email'] ?? '')); }
        catch (UserInputException $e) { http_response_code(422); View::render('suppliers/form', ['s' => array_merge($s, ['name' => $_POST['name'] ?? '', 'pib' => $_POST['pib'] ?? '', 'fulfilment_mode' => $_POST['mode'] ?? '', 'is_active' => !empty($_POST['active']),
            'phone' => (string)($_POST['phone'] ?? ''), 'email' => (string)($_POST['email'] ?? '')], SupplierAdmin::extraFromPost($_POST)), 'errors' => $e->keys, 'active' => 'suppliers']); return; }
        Session::flash('done', t('suppliers.saved'));
        View::redirect('/suppliers');
    }

    public static function merge(): void
    {
        $u = self::guard(true);
        try { $m = (new SupplierAdmin(Db::pdo()))->merge($u['organization_id'], $u['membership_id'], (string)($_POST['keep'] ?? ''), (string)($_POST['drop'] ?? '')); Session::flash('done', t('suppliers.merged', ['links' => $m['links'] + $m['links_dup'], 'orders' => $m['orders'], 'needs' => $m['needs']])); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/suppliers');
    }

    public static function applyConfirmed(): void
    {
        $u = self::guard(true);
        $r = (new SupplierAdmin(Db::pdo()))->applyConfirmed($u['organization_id'], $u['membership_id']);
        Session::flash('done', t('suppliers.confirmed_done', ['merged' => $r['merged'], 'skipped' => $r['skipped']]));
        View::redirect('/suppliers');
    }
}
