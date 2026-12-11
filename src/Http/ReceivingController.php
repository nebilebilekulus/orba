<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{LocationAccess, Receiving, UserInputException};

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

    public static function index(): void
    {
        $u = self::guard();
        $pdo = Db::pdo();
        $scope = Auth::isSuperAdmin() ? null : LocationAccess::ids($pdo, $u['organization_id'], $u['membership_id']);
        View::render('receiving/index', ['orders' => (new Receiving($pdo))->openOrders($u['organization_id'], $scope), 'locations' => LocationAccess::named($pdo, $u['organization_id'], $u['membership_id']),
            'idem' => bin2hex(random_bytes(12)), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'receiving']);
    }

    public static function receive(array $p): void
    {
        $u = self::guard(true);
        $pdo = Db::pdo();
        $allowed = LocationAccess::ids($pdo, $u['organization_id'], $u['membership_id']);
        $asIs = isset($_POST['asis']);
        $rec = []; $notes = [];
        if (!$asIs) {
            foreach ((array)($_POST['qty'] ?? []) as $id => $v) { if (is_scalar($v) && trim((string)$v) !== '') { $rec[(string)$id] = (string)$v; } }
            foreach ((array)($_POST['note'] ?? []) as $id => $v) { if (is_scalar($v)) { $notes[(string)$id] = (string)$v; } }
        }
        try {
            $r = (new Receiving($pdo))->receive($u['organization_id'], $u['membership_id'], (string)($p['id'] ?? ''), (string)($_POST['location_id'] ?? ''), trim((string)($_POST['delivery_number'] ?? '')) ?: null,
                $rec, $notes, !$asIs && !empty($_POST['close_remainder']), $allowed, (string)($_POST['idem'] ?? ''));
            Session::flash('done', t($r['closed'] ? 'receiving.done_closed' : 'receiving.done_partial'));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/receiving');
    }
}
