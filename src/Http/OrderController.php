<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{ItemNotes, LocationAccess, Needs, Ordering, PurchaseOrders, UserInputException};

/** /orders: the procurement worklist, supplier choice, hold, "Order" (docs/en/REQUISITIONS.md R-06..R-08, R-17). */
final class OrderController
{
    private static function guard(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can('purchase_order.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    private static function scope(array $u): ?array { return Auth::isSuperAdmin() ? null : LocationAccess::ids(Db::pdo(), $u['organization_id'], $u['membership_id']); }

    public static function index(): void
    {
        $u = self::guard();
        $pdo = Db::pdo(); $org = $u['organization_id'];
        $sup = $pdo->prepare('SELECT id, name, fulfilment_mode FROM suppliers WHERE organization_id = ? AND is_active = 1 ORDER BY name'); $sup->execute([$org]);
        $scope = self::scope($u);
        $filter = (string)($_GET['location'] ?? '');
        if ($filter !== '' && ($scope === null || in_array($filter, $scope, true))) { $scope = [$filter]; } else { $filter = ''; }
        $units = $pdo->query('SELECT id, symbol FROM units_of_measure ORDER BY symbol')->fetchAll(\PDO::FETCH_ASSOC);
        $locs = $pdo->prepare('SELECT id, name FROM locations WHERE organization_id = ? ORDER BY name'); $locs->execute([$org]);
        View::render('ordering/index', ['locations' => $locs->fetchAll(\PDO::FETCH_ASSOC), 'channels' => ['phone', 'email', 'in_person'], 'units' => $units, 'filter' => $filter, 'w' => (new Ordering($pdo))->worklist($org, $scope), 'suppliers' => $sup->fetchAll(\PDO::FETCH_ASSOC), 'reasons' => Needs::HOLD_REASONS, 'canPricing' => Auth::can('pricing.manage'),
            'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'orders']);
    }

    /** GET /shopping: what to buy in person (pickup suppliers), printable and shareable. */
    public static function shopping(): void
    {
        $u = self::guard();
        View::render('ordering/shopping', ['l' => (new \Orba\Infra\Shopping(Db::pdo()))->lists($u['organization_id'], self::scope($u)), 'active' => 'shopping']);
    }

    public static function supplier(): void
    {
        $u = self::guard(true);
        try {
            $n = (new Ordering(Db::pdo()))->assignSupplier($u['organization_id'], $u['membership_id'], array_map('strval', (array)($_POST['items'] ?? [])), (string)($_POST['supplier_id'] ?? ''), !empty($_POST['create_link']));
            Session::flash('done', t('ordering.assigned', ['n' => $n]));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/orders');
    }

    public static function hold(): void
    {
        $u = self::guard(true);
        $reason = (string)($_POST['reason'] ?? '');
        try { (new Needs(Db::pdo()))->hold($u['organization_id'], $u['membership_id'], (string)($_POST['item_id'] ?? ''), $reason === '' ? null : $reason, (string)($_POST['note'] ?? '')); Session::flash('done', t($reason === '' ? 'ordering.released' : 'ordering.held_done')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/orders');
    }

    public static function place(): void
    {
        $u = self::guard(true);
        $q = [];
        foreach ((array)($_POST['qty'] ?? []) as $id => $v) { if (is_scalar($v)) { $q[(string)$id] = (string)$v; } }
        $only = (string)($_POST['only'] ?? ''); $all = !empty($_POST['all']); $deliver = (string)($_POST['delivery_location_id'] ?? '');
        try {
            $o = new Ordering(Db::pdo());
            // One form holds every quantity of a supplier; the button pressed says which location is ordered now (own order, own account) or, with "all", everything for one delivery place.
            if ($all) { if ($deliver === '') { throw new UserInputException(['ordering.error_deliver']); } }
            elseif ($only !== '') { $deliver = ''; $q = $o->onlyLocation($u['organization_id'], $q, $only); }
            else { throw new UserInputException(['ordering.error_empty']); }
            $scope = self::scope($u);
            if ($scope !== null) { $q = $o->onlyLocation($u['organization_id'], $q, $scope); if ($q === []) { throw new UserInputException(['ordering.error_empty']); } }
            $r = $o->placeOrder($u['organization_id'], $u['membership_id'], (string)($_POST['supplier_id'] ?? ''), $q, (string)($_POST['channel'] ?? ''), $deliver ?: null);
            if (count($r['orders']) === 1) { View::redirect('/orders/' . $r['id']); }
            Session::flash('done', t('ordering.placed_many', ['n' => count($r['orders']), 'items' => $r['items']]));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/orders');
    }

    /** GET /orders/{id}: the purchase order as a document (read out, copy, print, send by e-mail). */
    public static function show(array $p): void
    {
        $u = self::guard();
        $po = (new PurchaseOrders(Db::pdo()))->find($u['organization_id'], (string)($p['id'] ?? ''), self::scope($u));
        if ($po === null) { http_response_code(404); exit('Not found'); }
        View::render('ordering/show', ['po' => $po, 'text' => PurchaseOrders::text($po), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'orders']);
    }

    public static function email(array $p): void
    {
        $u = self::guard(true);
        $id = (string)($p['id'] ?? '');
        try { (new PurchaseOrders(Db::pdo()))->email($u['organization_id'], $id, self::scope($u)); Session::flash('done', t('po.mail_queued')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/orders/' . rawurlencode($id));
    }

    /** The item must belong to this organisation and, for members limited to some locations, to one of theirs. */
    private static function inScope(array $u, string $itemId): bool
    {
        $loc = (new ItemNotes(Db::pdo()))->locationOf($u['organization_id'], $itemId);
        if ($loc === null) { return false; }
        $scope = self::scope($u);
        return $scope === null || in_array($loc, $scope, true);
    }

    public static function note(): void
    {
        $u = self::guard(true);
        $item = (string)($_POST['item_id'] ?? '');
        try {
            if (!self::inScope($u, $item)) { throw new UserInputException(['ordering.error_changed']); }
            (new ItemNotes(Db::pdo()))->add($u['organization_id'], $u['membership_id'], $item, (string)($_POST['body'] ?? ''), !empty($_POST['for_discussion']));
            Session::flash('done', t('ordering.note_added'));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/orders');
    }

    public static function noteResolve(): void
    {
        $u = self::guard(true);
        try { (new ItemNotes(Db::pdo()))->resolve($u['organization_id'], $u['membership_id'], (string)($_POST['note_id'] ?? '')); Session::flash('done', t('ordering.note_resolved')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/orders');
    }

    public static function correct(): void
    {
        $u = self::guard(true);
        $item = (string)($_POST['item_id'] ?? '');
        try {
            if (!self::inScope($u, $item)) { throw new UserInputException(['ordering.error_changed']); }
            (new Ordering(Db::pdo()))->correct($u['organization_id'], $u['membership_id'], $item, (string)($_POST['qty'] ?? ''), (string)($_POST['unit_id'] ?? ''));
            Session::flash('done', t('ordering.corrected'));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/orders');
    }
}
