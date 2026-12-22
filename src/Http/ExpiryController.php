<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{Expiry, LocationAccess, UserInputException};

/** /expiry: shelf-life overview for every signed-in employee of the locations they work in; dates and closing leave a trail. */
final class ExpiryController
{
    private static function guard(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    /** @return ?list<string> null = every location (super admin) */
    private static function scope(array $u): ?array
    {
        return Auth::isSuperAdmin() ? null : LocationAccess::ids(Db::pdo(), $u['organization_id'], $u['membership_id']);
    }

    public static function index(): void
    {
        $u = self::guard(); $pdo = Db::pdo(); $org = $u['organization_id'];
        $scope = self::scope($u);
        $f = ['location' => (string)($_GET['location'] ?? ''), 'category' => (string)($_GET['category'] ?? ''), 'status' => (string)($_GET['status'] ?? '')];
        if (!in_array($f['status'], ['', 'missing', 'expired', 'soon', 'ok'], true)) { $f['status'] = ''; }
        $svc = new Expiry($pdo);
        $locs = $scope === null ? $pdo->query("SELECT id, name FROM locations WHERE is_active = 1 AND organization_id = " . $pdo->quote($org) . " ORDER BY name")->fetchAll(\PDO::FETCH_ASSOC) : LocationAccess::named($pdo, $org, $u['membership_id']);
        $cat = $pdo->prepare('SELECT id, name FROM product_categories WHERE organization_id = ? AND is_active = 1 ORDER BY name'); $cat->execute([$org]);
        $batches = $svc->open($org, $scope, $f);
        $hist = [];
        foreach ($batches as $b) { $hist[$b['id']] = $svc->history($org, $b['id']); }
        View::render('expiry/index', ['batches' => $batches, 'history' => $hist, 'closed' => $svc->recentlyClosed($org, $scope), 'locations' => $locs, 'categories' => $cat->fetchAll(\PDO::FETCH_ASSOC), 'f' => $f,
            'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'expiry']);
    }

    private static function back(): never
    {
        $q = http_build_query(array_filter(['location' => $_POST['back_location'] ?? '', 'category' => $_POST['back_category'] ?? '', 'status' => $_POST['back_status'] ?? ''], static fn($v) => is_string($v) && $v !== ''));
        View::redirect('/expiry' . ($q !== '' ? '?' . $q : ''));
    }

    /** POST /expiry/{id}/date */
    public static function date(array $p): void
    {
        $u = self::guard(true);
        try { (new Expiry(Db::pdo()))->setDate($u['organization_id'], $u['membership_id'], (string)($p['id'] ?? ''), (string)($_POST['expires_on'] ?? ''), (string)($_POST['note'] ?? ''), self::scope($u)); Session::flash('done', t('expiry.saved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        self::back();
    }

    /** POST /expiry/{id}/close: consumed or discarded, all or a quantity. */
    public static function close(array $p): void
    {
        $u = self::guard(true);
        $kind = ($_POST['kind'] ?? '') === 'discarded' ? 'discarded' : 'consumed';
        try { (new Expiry(Db::pdo()))->close($u['organization_id'], $u['membership_id'], (string)($p['id'] ?? ''), $kind, (string)($_POST['quantity'] ?? ''), (string)($_POST['note'] ?? ''), self::scope($u)); Session::flash('done', t('expiry.closed_' . $kind)); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        self::back();
    }
}
