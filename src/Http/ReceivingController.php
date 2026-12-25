<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{DeliveryPhotos, LocationAccess, Receiving, UserInputException};

/** /receiving: open orders and goods receipt; default action is "arrived as written" (docs/en/REQUISITIONS.md R-10). */
final class ReceivingController
{
    private static function guard(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('delivery.receive')) { http_response_code(403); exit(t('app.forbidden')); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    private static function photos(): DeliveryPhotos { return new DeliveryPhotos(Db::pdo(), dirname(__DIR__, 2) . '/storage'); }

    /** A photo bigger than post_max_size arrives as an empty request; tell the user instead of showing a CSRF error. */
    private static function tooBig(): bool { return empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0; }

    /** Values of a rejected submit, kept in the session for one page view so the user does not retype them (a file input cannot be refilled). */
    private static function takeOld(): ?array
    {
        $j = Session::flash('receiving_old');
        $a = $j === null ? null : json_decode($j, true);
        return is_array($a) ? $a : null;
    }

    private static function keepOld(string $orderId): void
    {
        $flat = static fn($v): array => array_map(static fn($x) => is_scalar($x) ? mb_substr((string)$x, 0, 500) : '', is_array($v) ? array_filter($v, 'is_scalar') : []);
        Session::flash('receiving_old', json_encode([
            'order' => $orderId, 'location_id' => (string)($_POST['location_id'] ?? ''), 'delivery_number' => mb_substr((string)($_POST['delivery_number'] ?? ''), 0, 60),
            'qty' => $flat($_POST['qty'] ?? []), 'note' => $flat($_POST['note'] ?? []),
            'exp_date' => array_map($flat, array_filter((array)($_POST['exp_date'] ?? []), 'is_array')), 'exp_qty' => array_map($flat, array_filter((array)($_POST['exp_qty'] ?? []), 'is_array')),
            'close_remainder' => !empty($_POST['close_remainder']), 'resale_ok' => !empty($_POST['resale_ok']),
        ], JSON_UNESCAPED_UNICODE));
    }

    public static function index(): void
    {
        $u = self::guard();
        $pdo = Db::pdo();
        $scope = Auth::isSuperAdmin() ? null : LocationAccess::ids($pdo, $u['organization_id'], $u['membership_id']);
        $ph = self::photos();
        $locs = LocationAccess::named($pdo, $u['organization_id'], $u['membership_id']);
        $policies = [];
        foreach ($locs as $l) { $policies[$l['id']] = $ph->policy($u['organization_id'], $l['id']); }
        $orders = (new Receiving($pdo))->openOrders($u['organization_id'], $scope);
        $filter = (string)($_GET['location'] ?? '');
        $chips = [];
        foreach ($orders as $o) { if ($o['receive_at'] !== null) { $chips[$o['receive_at']] = $o['home_location']; } }
        asort($chips);
        if ($filter !== '') { $orders = array_values(array_filter($orders, static fn($o) => $o['receive_at'] === $filter)); }
        View::render('receiving/index', ['orders' => $orders, 'chips' => $chips, 'filter' => $filter, 'locations' => $locs, 'policies' => $policies, 'canClose' => Auth::can('purchase_order.manage'),
            'recent' => $ph->recent($u['organization_id'], $scope), 'canPhoto' => Auth::can('delivery.receive'),
            'idem' => bin2hex(random_bytes(12)), 'oldInput' => self::takeOld(), 'done' => Session::flash('done'), 'warn' => Session::flash('warn'), 'error' => Session::flash('error'), 'active' => 'receiving']);
    }

    /** POST /receiving/{id}/close: goods never arrived; procurement closes the order with a reason. */
    public static function closeOne(array $p): void
    {
        $u = self::guard(true);
        if (!Auth::can('purchase_order.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        $pdo = Db::pdo(); $org = $u['organization_id'];
        $allowed = LocationAccess::ids($pdo, $org, $u['membership_id']);
        try {
            $loc = (string)($_POST['location_id'] ?? '');
            (new Receiving($pdo))->closeUnreceived($org, $u['membership_id'], (string)($p['id'] ?? ''), $loc, (string)($_POST['note'] ?? ''), $allowed);
            Session::flash('done', t('receiving.closed_one'));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/receiving');
    }

    /** POST /receiving/line/{id}/close: one line did not arrive. Anyone who may receive at the location can close it (shifts change); the history names who and why. */
    public static function closeLine(array $p): void
    {
        $u = self::guard(true);
        $pdo = Db::pdo(); $org = $u['organization_id'];
        try {
            (new Receiving($pdo))->closeLine($org, $u['membership_id'], (string)($p['id'] ?? ''), (string)($_POST['note'] ?? ''), LocationAccess::ids($pdo, $org, $u['membership_id']));
            Session::flash('done', t('receiving.closed_line'));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/receiving' . (($_POST['location'] ?? '') !== '' ? '?location=' . rawurlencode((string)$_POST['location']) : ''));
    }

    /** POST /receiving/close-old: close every open order older than N days (procurement, with one reason for all). */
    public static function closeOld(): void
    {
        $u = self::guard(true);
        if (!Auth::can('purchase_order.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        $pdo = Db::pdo(); $org = $u['organization_id'];
        $scope = Auth::isSuperAdmin() ? null : LocationAccess::ids($pdo, $org, $u['membership_id']);
        try {
            $n = (new Receiving($pdo))->closeOlderThan($org, $u['membership_id'], (int)($_POST['days'] ?? 0), (string)($_POST['note'] ?? ''), $scope, LocationAccess::ids($pdo, $org, $u['membership_id']));
            Session::flash('done', t('receiving.closed_many', ['n' => $n]));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/receiving');
    }

    public static function receive(array $p): void
    {
        if (self::tooBig()) { Session::flash('error', t('receiving.error_photo_size')); View::redirect('/receiving'); }
        $u = self::guard(true);
        $pdo = Db::pdo(); $org = $u['organization_id']; $ph = self::photos(); $stored = [];
        $allowed = LocationAccess::ids($pdo, $u['organization_id'], $u['membership_id']);
        $asIs = isset($_POST['asis']);
        $rec = []; $notes = [];
        if (!$asIs) {
            foreach ((array)($_POST['qty'] ?? []) as $id => $v) { if (is_scalar($v) && trim((string)$v) !== '') { $rec[(string)$id] = (string)$v; } }
            foreach ((array)($_POST['note'] ?? []) as $id => $v) { if (is_scalar($v)) { $notes[(string)$id] = (string)$v; } }
        }
        $exp = [];
        foreach ((array)($_POST['exp_date'] ?? []) as $id => $dates) {
            $exp[(string)$id] = ['dates' => array_values(array_filter((array)$dates, 'is_scalar')), 'qtys' => array_values(array_filter((array)(($_POST['exp_qty'] ?? [])[$id] ?? []), 'is_scalar'))];
        }
        $loc = (string)($_POST['location_id'] ?? '');
        try {
            $stored = $ph->store($org, (array)($_FILES['photo'] ?? []));
            $policy = $ph->policy($org, $loc);
            $r = (new Receiving($pdo))->receive($org, $u['membership_id'], (string)($p['id'] ?? ''), $loc, trim((string)($_POST['delivery_number'] ?? '')) ?: null,
                $rec, $notes, !$asIs && !empty($_POST['close_remainder']), $allowed, (string)($_POST['idem'] ?? ''), $stored, $policy, !empty($_POST['resale_ok']), $exp);
            if ($r['duplicate']) { $ph->discard($stored, $org); }
            Session::flash('done', t($r['closed'] ? 'receiving.done_closed' : 'receiving.done_partial'));
            if ($policy === 'recommended' && $stored === [] && !$r['duplicate']) { Session::flash('warn', t('receiving.warn_no_photo')); }
        } catch (UserInputException $e) {
            $ph->discard($stored, $org); Session::flash('error', t_err($e->keys[0]));
            self::keepOld((string)($p['id'] ?? ''));
            View::redirect('/receiving#o-' . rawurlencode((string)($p['id'] ?? ''))); // back to the same shipment, entries kept
        }
        catch (\Throwable $e) { $ph->discard($stored, $org); throw $e; }
        View::redirect('/receiving');
    }

    /** POST /receiving/delivery/{id}/photo: add photos to a receipt recorded without them. */
    public static function addPhoto(array $p): void
    {
        if (self::tooBig()) { Session::flash('error', t('receiving.error_photo_size')); View::redirect('/receiving'); }
        $u = self::guard(true); $org = $u['organization_id']; $ph = self::photos(); $stored = [];
        try {
            $stored = $ph->store($org, (array)($_FILES['photo'] ?? []));
            $ph->addLater($org, $u['membership_id'], (string)($p['id'] ?? ''), $stored);
            Session::flash('done', t('receiving.photo_added'));
        } catch (UserInputException $e) { $ph->discard($stored, $org); Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/receiving');
    }

    /** GET /media/delivery/{id}: the photo, only for signed-in users with receiving rights of the same organisation. */
    public static function photo(array $p): void
    {
        $u = Auth::user();
        if (!$u) { http_response_code(401); return; }
        if (!Auth::can('delivery.receive') && !Auth::can('purchase_order.view')) { http_response_code(403); return; }
        $file = self::photos()->resolve($u['organization_id'], (string)($p['id'] ?? ''));
        if ($file === null) { http_response_code(404); return; }
        header('Content-Type: image/jpeg');
        header('Cache-Control: private, max-age=86400');
        header('Content-Length: ' . filesize($file));
        readfile($file);
    }
}
