<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Config, Csrf, Db, Session};
use Orba\Infra\{MailQueue, UserAdmin, UserInputException};

/** /users: list, create, edit, reset password, activate/deactivate (docs/en/USERS.md). */
final class UserController
{
    private static function admin(): UserAdmin { return new UserAdmin(Db::pdo(), new MailQueue(Db::pdo())); }

    private static function guard(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('users.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    private static function loginUrl(): string
    {
        $base = (string)Config::get('base_url', '');
        if ($base === '') { $base = (!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'); }
        return rtrim($base, '/') . '/login';
    }

    private static function ctx(): array { return [$_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]; }

    public static function index(): void
    {
        $u = self::guard();
        $a = self::admin(); $org = $u['organization_id'];
        $f = ['q' => (string)($_GET['q'] ?? ''), 'status' => (string)($_GET['status'] ?? ''), 'role' => (string)($_GET['role'] ?? ''), 'location' => (string)($_GET['location'] ?? '')];
        View::render('users/index', ['users' => $a->search($org, $f), 'filter' => $f, 'roles' => $a->roles($org), 'locations' => $a->locations($org),
            'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'users']);
    }

    public static function create(): void
    {
        $u = self::guard();
        $a = self::admin(); $org = $u['organization_id'];
        View::render('users/form', ['mode' => 'new', 'row' => ['full_name' => '', 'email' => '', 'phone' => '', 'language_preference' => 'sr-Latn', 'location_access_scope' => 'assigned', 'role_ids' => [], 'location_ids' => []],
            'roles' => $a->roles($org), 'locations' => $a->locations($org), 'errors' => [], 'self' => false, 'temp' => null, 'done' => null, 'active' => 'users']);
    }

    public static function store(): void
    {
        $u = self::guard(true);
        $a = self::admin(); $org = $u['organization_id'];
        [$ip, $ua] = self::ctx();
        try {
            $r = $a->create($org, $u['membership_id'], self::input(), $ip, $ua);
        } catch (UserInputException $e) {
            http_response_code(422);
            View::render('users/form', ['mode' => 'new', 'row' => self::rowFromInput(), 'roles' => $a->roles($org), 'locations' => $a->locations($org), 'errors' => $e->keys, 'self' => false, 'temp' => null, 'done' => null, 'active' => 'users']);
            return;
        }
        $queued = !empty($_POST['send_email']) && $a->sendAccessMail($r['id'], $r['password'], self::loginUrl(), false);
        Session::flash('temp', $r['password']);
        Session::flash('done', t($queued ? 'users.created_mailed' : 'users.created'));
        View::redirect('/users/' . $r['id']);
    }

    public static function edit(array $p): void
    {
        $u = self::guard();
        $a = self::admin(); $org = $u['organization_id'];
        $row = $a->find($org, (string)($p['id'] ?? ''));
        if (!$row) { http_response_code(404); exit('Not found'); }
        View::render('users/form', ['mode' => 'edit', 'row' => $row, 'roles' => $a->roles($org), 'locations' => $a->locations($org, false), 'errors' => [],
            'self' => $row['membership_id'] === $u['membership_id'], 'temp' => Session::flash('temp'), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'users']);
    }

    public static function update(array $p): void
    {
        $u = self::guard(true);
        $a = self::admin(); $org = $u['organization_id'];
        [$ip, $ua] = self::ctx();
        $id = (string)($p['id'] ?? '');
        try { $a->update($org, $u['membership_id'], $id, self::input(), $ip, $ua); Session::flash('done', t('users.saved')); }
        catch (UserInputException $e) {
            $row = $a->find($org, $id);
            if (!$row) { http_response_code(404); exit('Not found'); }
            http_response_code(422);
            View::render('users/form', ['mode' => 'edit', 'row' => array_merge($row, self::rowFromInput()), 'roles' => $a->roles($org), 'locations' => $a->locations($org, false), 'errors' => $e->keys,
                'self' => $row['membership_id'] === $u['membership_id'], 'temp' => null, 'done' => null, 'error' => null, 'active' => 'users']);
            return;
        }
        View::redirect('/users/' . $id);
    }

    public static function reset(array $p): void
    {
        $u = self::guard(true);
        $a = self::admin(); $org = $u['organization_id']; $id = (string)($p['id'] ?? '');
        [$ip, $ua] = self::ctx();
        try {
            $pw = $a->resetPassword($org, $u['membership_id'], $id, $ip, $ua);
            $queued = !empty($_POST['send_email']) && $a->sendAccessMail($id, $pw, self::loginUrl(), true);
            Session::flash('temp', $pw);
            Session::flash('done', t($queued ? 'users.reset_mailed' : 'users.reset_done'));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/users/' . $id);
    }

    public static function setActive(array $p, bool $active): void
    {
        $u = self::guard(true);
        $id = (string)($p['id'] ?? '');
        [$ip, $ua] = self::ctx();
        try { self::admin()->setActive($u['organization_id'], $u['membership_id'], $id, $active, $ip, $ua); Session::flash('done', t($active ? 'users.activated' : 'users.deactivated')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/users/' . $id);
    }

    private static function input(): array
    {
        return ['name' => $_POST['name'] ?? '', 'email' => $_POST['email'] ?? '', 'phone' => $_POST['phone'] ?? '', 'language' => $_POST['language'] ?? 'sr-Latn',
            'roles' => (array)($_POST['roles'] ?? []), 'scope' => $_POST['scope'] ?? 'assigned', 'locations' => (array)($_POST['locations'] ?? [])];
    }

    private static function rowFromInput(): array
    {
        $i = self::input();
        return ['full_name' => (string)$i['name'], 'email' => (string)$i['email'], 'phone' => (string)$i['phone'], 'language_preference' => (string)$i['language'],
            'location_access_scope' => (string)$i['scope'], 'role_ids' => array_map('strval', $i['roles']), 'location_ids' => array_map('strval', $i['locations'])];
    }
}
