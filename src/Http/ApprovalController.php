<?php
declare(strict_types=1);
namespace Orba\Http;

use Orba\Core\{Auth, Csrf, Db, Session};
use Orba\Infra\{Approvals, UserInputException};

/** /approvals (the approver decides on waiting baskets, R-09) and /settings/approvals (organisation.manage: rule, threshold, approver). */
final class ApprovalController
{
    private static function user(bool $post = false): array
    {
        $u = Auth::user();
        if (!$u) { View::redirect('/login'); }
        if ($post && !Csrf::valid($_POST['_csrf'] ?? null)) { http_response_code(419); exit(t('app.csrf_failed')); }
        return $u;
    }

    public static function index(): void
    {
        $u = self::user(); $ap = new Approvals(Db::pdo()); $org = $u['organization_id'];
        if (!$ap->canApprove($org, $u['membership_id'], Auth::isSuperAdmin())) { http_response_code(403); exit(t('app.forbidden')); }
        View::render('approvals/index', ['baskets' => $ap->pending($org), 'rule' => $ap->rule($org), 'done' => Session::flash('done'), 'error' => Session::flash('error'), 'active' => 'approvals']);
    }

    public static function decide(array $p): void
    {
        $u = self::user(true); $ap = new Approvals(Db::pdo());
        $approve = ($_POST['decision'] ?? '') === 'approve';
        try {
            $n = $ap->decide($u['organization_id'], $u['membership_id'], Auth::isSuperAdmin(), (string)($p['id'] ?? ''), $approve, (string)($_POST['reason'] ?? ''));
            $ap->notifyDecided($u['organization_id'], (string)($p['id'] ?? ''), $approve, trim((string)($_POST['reason'] ?? '')));
            Session::flash('done', t($approve ? 'approvals.approved' : 'approvals.rejected', ['n' => $n]));
        } catch (UserInputException $e) { Session::flash('error', t_err($e->keys[0])); }
        View::redirect('/approvals');
    }

    private static function guardAdmin(bool $post = false): array
    {
        $u = self::user($post);
        if (!Auth::can('organization.manage')) { http_response_code(403); exit(t('app.forbidden')); }
        return $u;
    }

    public static function settings(): void
    {
        $u = self::guardAdmin(); $pdo = Db::pdo(); $org = $u['organization_id'];
        $st = $pdo->prepare("SELECT m.id, us.full_name AS name FROM memberships m JOIN users us ON us.id = m.user_id WHERE m.organization_id = ? AND m.status = 'active' ORDER BY us.full_name"); $st->execute([$org]);
        $people = $st->fetchAll(\PDO::FETCH_ASSOC);
        $st = $pdo->prepare('SELECT id, name FROM roles WHERE organization_id = ? ORDER BY name'); $st->execute([$org]);
        $st2 = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE p.organization_id = ? AND p.is_active = 1 AND NOT EXISTS (SELECT 1 FROM product_attributes a WHERE a.product_id = p.id AND a.organization_id = p.organization_id AND a.indicative_price IS NOT NULL)"); $st2->execute([$org]);
        View::render('settings/approvals', ['rule' => (new Approvals($pdo))->rule($org), 'people' => $people, 'roles' => $st->fetchAll(\PDO::FETCH_ASSOC), 'unpriced' => (int)$st2->fetchColumn(), 'error' => Session::flash('error'), 'done' => Session::flash('done'), 'active' => 'settings']);
    }

    public static function saveSettings(): void
    {
        $u = self::guardAdmin(true);
        $pick = (string)($_POST['approver'] ?? ''); // "membership:<id>" or "role:<id>"
        [$type, $id] = array_pad(explode(':', $pick, 2), 2, '');
        try {
            (new Approvals(Db::pdo()))->setRule($u['organization_id'], $u['membership_id'], ($_POST['enabled'] ?? '') === '1', (string)($_POST['threshold'] ?? ''), $type, $id, $_SERVER['REMOTE_ADDR'] ?? '', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        } catch (UserInputException $e) {
            Session::flash('error', t_err($e->keys[0]));
            View::redirect('/settings/approvals');
        }
        Session::flash('done', t('settings.saved'));
        View::redirect('/settings/approvals');
    }
}
