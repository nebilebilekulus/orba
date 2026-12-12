<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{DeliveryPhotos, Needs};

/** /settings/needs: entry mode (simple / with quantity) per organisation, location and role (R-02). */
final class NeedSettingsController
{
    private static function guard(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('organization.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    private static function rows(string $sql, string $org): array { $st = Db::pdo()->prepare($sql); $st->execute([$org]); return $st->fetchAll(\PDO::FETCH_ASSOC); }

    public static function show(): void
    {
        $u = self::guard(); $org = $u['organization_id'];
        View::render('settings/needs', ['modes' => (new Needs(Db::pdo()))->modes($org),
            'locations' => self::rows('SELECT id, name FROM locations WHERE organization_id = ? AND is_active = 1 ORDER BY name', $org),
            'roles' => self::rows('SELECT id, name FROM roles WHERE organization_id = ? ORDER BY name', $org),
            'photoPolicies' => (new DeliveryPhotos(Db::pdo(), ''))->policies($org), 'done' => Session::flash('done'), 'active' => 'settings']);
    }

    public static function password(): void
    {
        $u = self::guard();
        View::render('settings/password', ['p' => \Orba\Core\PasswordPolicy::get(Db::pdo(), $u['organization_id']), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'settings']);
    }

    public static function savePassword(): void
    {
        $u = self::guard(true);
        try {
            (new \Orba\Infra\PasswordPolicyAdmin(Db::pdo()))->save($u['organization_id'], $u['membership_id'], (int)($_POST['minimum_length'] ?? 0),
                ['require_uppercase' => !empty($_POST['require_uppercase']), 'require_lowercase' => !empty($_POST['require_lowercase']), 'require_number' => !empty($_POST['require_number']), 'require_symbol' => !empty($_POST['require_symbol'])],
                $_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
            Session::flash('done', t('settings.saved'));
        } catch (\Orba\Infra\UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/settings/password');
    }

    public static function priceAge(): void
    {
        $u = self::guard();
        View::render('settings/price_age', ['s' => (new \Orba\Infra\PriceAge(Db::pdo()))->get($u['organization_id']), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'settings']);
    }

    public static function savePriceAge(): void
    {
        $u = self::guard(true);
        try {
            (new \Orba\Infra\PriceAge(Db::pdo()))->save($u['organization_id'], $u['membership_id'], $_POST, $_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
            Session::flash('done', t('settings.saved'));
        } catch (\Orba\Infra\UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/settings/price-age');
    }

    public static function save(): void
    {
        $u = self::guard(true);
        $m = [['org', '', (string)($_POST['org'] ?? '')]];
        foreach (['location', 'role'] as $t) { foreach ((array)($_POST[$t] ?? []) as $id => $v) { if (is_scalar($v)) { $m[] = [$t, (string)$id, (string)$v]; } } }
        (new Needs(Db::pdo()))->setModes($u['organization_id'], $m);
        Session::flash('done', t('settings.saved'));
        View::redirect('/settings/needs');
    }

    /** POST /settings/receiving: delivery-note photo policy (off / recommended / required) per organisation and location. */
    public static function saveReceiving(): void
    {
        $u = self::guard(true);
        $m = [['org', '', (string)($_POST['org'] ?? '')]];
        foreach ((array)($_POST['location'] ?? []) as $id => $v) { if (is_scalar($v)) { $m[] = ['location', (string)$id, (string)$v]; } }
        (new DeliveryPhotos(Db::pdo(), ''))->setPolicies($u['organization_id'], $m);
        Session::flash('done', t('settings.saved'));
        View::redirect('/settings/needs');
    }
}
