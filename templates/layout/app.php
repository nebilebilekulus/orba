<?php
$u = \Orba\Core\Auth::user(); $active = $active ?? '';
$can = static fn(string $p): bool => \Orba\Core\Auth::can($p);
$sa = \Orba\Core\Auth::isSuperAdmin();
$pdo = \Orba\Core\Db::pdo(); $org = $u['organization_id'] ?? ''; $mid = $u['membership_id'] ?? '';
// badge counters are best effort: a menu must never break a page
$ordersN = 0; $apprN = 0; $apprOn = false; $expN = 0; $expOn = false;
try {
    if ($can('purchase_order.manage')) { $ordersN = (new \Orba\Infra\Ordering($pdo))->count($org, $sa ? null : \Orba\Infra\LocationAccess::ids($pdo, $org, $mid)); }
    $ap = new \Orba\Infra\Approvals($pdo);
    $apprOn = ($ap->rule($org)['is_enabled'] ?? false) && $ap->canApprove($org, $mid, $sa);
    if ($apprOn) { $apprN = $ap->pendingCount($org); }
    $scopeIds = $sa ? null : \Orba\Infra\LocationAccess::ids($pdo, $org, $mid);
    $expOn = $u !== null && ($sa || $scopeIds !== []);
    if ($expOn) { $expN = (new \Orba\Infra\Expiry($pdo))->attentionCount($org, $scopeIds); }
} catch (\Throwable $e) { /* no badges */ }
$link = static function (string $href, string $key, string $id, int $badge = 0) use ($active): string {
    return '<li><a href="' . $href . '"' . ($active === $id ? ' aria-current="page"' : '') . '>' . e(t($key)) . ($badge > 0 ? ' <span class="badge">' . $badge . '</span>' : '') . '</a></li>';
};
$groups = [];
$work = '';
if ($can('requisition.create') || $can('requisition.view_own')) { $work .= $link('/needs', 'nav.needs', 'needs'); }
if ($apprOn) { $work .= $link('/approvals', 'nav.approvals', 'approvals', $apprN); }
if ($can('purchase_order.manage')) { $work .= $link('/orders', 'nav.orders', 'orders', $ordersN) . $link('/shopping', 'nav.shopping', 'shopping'); }
if ($can('delivery.receive')) { $work .= $link('/receiving', 'nav.receiving', 'receiving'); }
if ($expOn) { $work .= $link('/expiry', 'nav.expiry', 'expiry', $expN); }
if ($can('purchase_order.manage')) { $work .= $link('/reports', 'nav.reports', 'reports'); }
$groups['nav.group_work'] = $work;
$cat = '';
if ($can('catalog.manage')) { $cat .= $link('/products', 'nav.products', 'products'); }
if ($can('supplier.manage')) { $cat .= $link('/suppliers', 'nav.suppliers', 'suppliers'); }
$cat .= $link('/catalog/quick', 'nav.quick', 'quick');
$groups['nav.group_catalog'] = $cat;
$adm = '';
if ($can('organization.manage')) { $adm .= $link('/settings/needs', 'nav.settings', 'settings'); }
if ($can('users.manage')) { $adm .= $link('/users', 'nav.users', 'users'); }
if ($can('roles.manage')) { $adm .= $link('/roles', 'nav.roles', 'roles'); }
$groups['nav.group_admin'] = $adm;
if ($sa) { $groups['nav.group_system'] = $link('/system/migrations', 'nav.system', 'system') . $link('/system/mail', 'nav.mail', 'mail'); }
$here = $active !== '' && ($l = t('nav.' . $active)) !== 'nav.' . $active ? $l : '';
$alert = $ordersN + $apprN + $expN;
?>
<!doctype html>
<html lang="<?= e(\Orba\Core\I18n::locale()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#1d2433">
<title><?= e(($here !== '' ? $here . ' · ' : '') . 'ORBA') ?></title><link rel="stylesheet" href="<?= e(asset('app.css')) ?>"><script>document.documentElement.classList.add('js')</script></head>
<body><a class="skip" href="#main"><?= e(t('app.skip')) ?></a>
<header class="topbar"><button class="burger" type="button" aria-controls="menu" aria-expanded="false" aria-label="<?= e(t('nav.menu')) ?>"><span></span><span></span><span></span><?= $alert > 0 ? '<i class="dot" aria-hidden="true"></i>' : '' ?></button>
<strong class="topbar-brand">ORBA</strong><span class="topbar-title"><?= e($here) ?></span></header>
<div class="shell">
<aside class="side" id="menu"><div class="brand"><strong>ORBA</strong><span><?= e(t('app.tagline')) ?></span></div>
<nav class="menu" aria-label="<?= e(t('nav.menu')) ?>">
<ul><li><a href="/" <?= $active === 'dashboard' ? 'aria-current="page"' : '' ?>><?= e(t('nav.dashboard')) ?></a></li></ul>
<?php foreach ($groups as $gk => $items): if ($items === '') { continue; } ?><h3 class="menu-group"><?= e(t($gk)) ?></h3><ul><?= $items ?></ul><?php endforeach; ?>
</nav>
<div class="side-foot"><a href="/account"><?= e($u['name'] ?? '') ?></a>
<?= lang_switcher() ?>
<form method="post" action="/logout"><?= csrf_field() ?><button class="link" type="submit"><?= e(t('nav.logout')) ?></button></form>
<span><?= e(t('app.footer')) ?></span></div></aside>
<div class="scrim" hidden></div>
<main class="content" id="main"><?= draft_notice() ?><?= $content ?></main></div>
<script src="<?= e(asset('nav.js')) ?>" defer></script></body></html>
