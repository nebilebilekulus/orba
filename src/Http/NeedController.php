<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{Approvals, CatalogScope, LocationAccess, Needs, UserInputException};

/** /needs: create (basket with quick search), my needs, cancel, add quantity (docs/en/REQUISITIONS.md R-01..R-04, R-14). */
final class NeedController
{
    private static function guard(string $perm, bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if (!Auth::can($perm)) { http_response_code(403); exit(t('app.forbidden')); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    private static function pickLocation(array $locations, ?string $asked): ?string
    {
        $ids = array_column($locations, 'id');
        return in_array($asked, $ids, true) ? $asked : ($ids[0] ?? null);
    }

    /** R-05: products this member may see; null = whole catalogue (Super Admin and unrestricted roles). */
    private static function scope(\PDO $pdo, array $u): ?array
    {
        return Auth::isSuperAdmin() ? null : (new CatalogScope($pdo))->productIds($u['organization_id'], $u['membership_id']);
    }

    public static function create(): void
    {
        $u = self::guard('requisition.create');
        $pdo = Db::pdo(); $n = new Needs($pdo);
        $locs = LocationAccess::named($pdo, $u['organization_id'], $u['membership_id']);
        $loc = self::pickLocation($locs, $_GET['location'] ?? null);
        View::render('needs/new', ['locations' => $locs, 'location' => $loc, 'mode' => $n->modeFor($u['organization_id'], $u['membership_id'], $loc), 'errors' => [], 'active' => 'needs']);
    }

    public static function store(): void
    {
        $u = self::guard('requisition.create', true);
        $pdo = Db::pdo(); $n = new Needs($pdo); $org = $u['organization_id'];
        $locs = LocationAccess::named($pdo, $org, $u['membership_id']);
        $loc = (string)($_POST['location_id'] ?? '');
        $mode = $n->modeFor($org, $u['membership_id'], $loc);
        $lines = [];
        foreach ((array)($_POST['lines'] ?? []) as $l) { if (is_array($l)) { $lines[] = ['product_id' => (string)($l['product_id'] ?? ''), 'quantity' => $l['quantity'] ?? null, 'note' => $l['note'] ?? null, 'level' => $mode === 'quantity' ? null : (string)($l['level'] ?? '')]; } }
        if ($mode !== 'quantity') { foreach ($lines as $ln) { if ($ln['level'] === '' && $ln['product_id'] !== '') { $levelMissing = true; } } }
        $ap = new Approvals($pdo); $held = null;
        // R-09: baskets worth at least the threshold wait for the approver
        $decide = static function (array $q) use ($ap, $org, &$held): string { $held = $ap->check($org, $q); return $held['required'] ? 'awaiting_approval' : 'requested'; };
        try { if (!empty($levelMissing)) { throw new UserInputException(['needs.error_level']); }
            $r = $n->create($org, $u['membership_id'], $loc, $lines, $mode === 'quantity', array_column($locs, 'id'), $_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), self::scope($pdo, $u), $decide); }
        catch (UserInputException $e) {
            http_response_code(422);
            View::render('needs/new', ['locations' => $locs, 'location' => self::pickLocation($locs, $loc), 'mode' => $mode, 'errors' => $e->keys, 'active' => 'needs']);
            return;
        }
        if ($r['status'] === 'awaiting_approval') { $ap->notifyWaiting($org, (string)$r['requisition_id'], (string)($u['name'] ?? ''), (float)($held['total'] ?? 0)); }
        Session::flash('done', $r['status'] === 'awaiting_approval' ? t('needs.created_waiting', ['n' => count($r['created']), 'total' => number_format((float)($held['total'] ?? 0), 2, ',', '.')]) : t('needs.created', ['n' => count($r['created'])]));
        if ($r['conflicts'] !== []) {
            $names = $pdo->prepare('SELECT id, name FROM products WHERE organization_id = ?'); $names->execute([$org]);
            $nm = $names->fetchAll(\PDO::FETCH_KEY_PAIR);
            $out = [];
            foreach ($r['conflicts'] as $pid => $c) { $out[] = t('needs.conflict_line', ['name' => $nm[$pid] ?? '?', 'who' => $c['requester'], 'when' => date('d.m. H:i', strtotime($c['requested_at'])), 'status' => t('status.' . $c['status'])]); }
            Session::flash('warn', implode("\n", $out));
        }
        View::redirect('/needs');
    }

    public static function index(): void
    {
        $u = self::guard('requisition.view_own');
        $pdo = Db::pdo(); $n = new Needs($pdo); $org = $u['organization_id'];
        $canLoc = Auth::can('requisition.view_location');
        // Whoever may see the whole location sees it first (the overview by location); "mine" stays one click away.
        $scopeLoc = $canLoc && ($_GET['scope'] ?? 'location') !== 'mine';
        $vis = self::scope($pdo, $u);
        $locIds = $scopeLoc ? LocationAccess::ids($pdo, $org, $u['membership_id']) : null;
        $mine = $scopeLoc ? null : $u['membership_id'];
        $phase = (string)($_GET['phase'] ?? '');
        $phases = ['open' => ['requested', 'awaiting_approval'], 'ordered' => ['ordered_pending_delivery', 'partially_delivered']];
        $activeSt = $phases[$phase] ?? array_merge($phases['open'], $phases['ordered']);
        $active = $n->list($org, $locIds, $mine, 200, $vis, $activeSt);
        $closed = in_array($phase, ['', 'closed'], true) ? $n->list($org, $locIds, $mine, 60, $vis, ['delivered', 'cancelled']) : [];
        if ($phase === 'closed') { $active = []; }
        // counts for the phase strip (always for the whole scope, whatever filter is on)
        $all = $n->list($org, $locIds, $mine, 200, $vis, ['requested', 'awaiting_approval', 'ordered_pending_delivery', 'partially_delivered']);
        $cnt = ['open' => 0, 'ordered' => 0];
        foreach ($all as $r) { $cnt[in_array($r['status'], $phases['open'], true) ? 'open' : 'ordered']++; }
        View::render('needs/index', ['active_rows' => $active, 'closed_rows' => $closed, 'counts' => $cnt, 'phase' => isset($phases[$phase]) || $phase === 'closed' ? $phase : '', 'scopeLoc' => $scopeLoc, 'canLoc' => $canLoc, 'me' => $u['membership_id'], 'canManage' => Auth::can('requisition.manage_location'), 'canOrder' => Auth::can('purchase_order.manage'),
            'done' => Session::flash('done'), 'warn' => Session::flash('warn'), 'error' => Session::flash('error'), 'active' => 'needs']);
    }

    public static function cancel(array $p): void
    {
        $u = self::guard('requisition.view_own', true);
        try { (new Needs(Db::pdo()))->cancel($u['organization_id'], $u['membership_id'], (string)($p['id'] ?? ''), (string)($_POST['reason'] ?? ''), Auth::can('requisition.manage_location'), Auth::can('purchase_order.manage')); Session::flash('done', t('needs.cancelled')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/needs' . (($_POST['scope'] ?? '') === 'mine' ? '?scope=mine' : ''));
    }

    public static function add(array $p): void
    {
        $u = self::guard('requisition.view_own', true);
        try { (new Needs(Db::pdo()))->addQuantity($u['organization_id'], $u['membership_id'], (string)($p['id'] ?? ''), (string)($_POST['quantity'] ?? ''), Auth::can('requisition.manage_location')); Session::flash('done', t('needs.qty_added')); }
        catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/needs' . (($_POST['scope'] ?? '') === 'mine' ? '?scope=mine' : ''));
    }
}
