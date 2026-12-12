<?php $u = \Orba\Core\Auth::user(); $active = $active ?? ''; ?>
<!doctype html>
<html lang="<?= e(\Orba\Core\I18n::locale()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ORBA</title><link rel="stylesheet" href="/assets/app.css"></head>
<body><div class="shell">
<aside class="side"><div class="brand"><strong>ORBA</strong><span><?= e(t('app.tagline')) ?></span></div>
<nav class="menu"><ul>
<li><a href="/" <?= $active === 'dashboard' ? 'aria-current="page"' : '' ?>><?= e(t('nav.dashboard')) ?></a></li>
<?php if (\Orba\Core\Auth::can('requisition.create') || \Orba\Core\Auth::can('requisition.view_own')): ?><li><a href="/needs" <?= $active === 'needs' ? 'aria-current="page"' : '' ?>><?= e(t('nav.needs')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::can('purchase_order.manage')): $__c = (new \Orba\Infra\Ordering(\Orba\Core\Db::pdo()))->count($u['organization_id'], \Orba\Core\Auth::isSuperAdmin() ? null : \Orba\Infra\LocationAccess::ids(\Orba\Core\Db::pdo(), $u['organization_id'], $u['membership_id'])); ?><li><a href="/orders" <?= $active === 'orders' ? 'aria-current="page"' : '' ?>><?= e(t('nav.orders')) ?><?= $__c > 0 ? ' <span class="badge">' . (int)$__c . '</span>' : '' ?></a></li><?php endif; ?>
<?php $__ap = new \Orba\Infra\Approvals(\Orba\Core\Db::pdo()); if ($__ap->canApprove($u['organization_id'], $u['membership_id'], \Orba\Core\Auth::isSuperAdmin()) && ($__ap->rule($u['organization_id'])['is_enabled'] ?? false)): $__n = $__ap->pendingCount($u['organization_id']); ?><li><a href="/approvals" <?= $active === 'approvals' ? 'aria-current="page"' : '' ?>><?= e(t('nav.approvals')) ?><?= $__n > 0 ? ' <span class="badge">' . (int)$__n . '</span>' : '' ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::can('purchase_order.manage')): ?><li><a href="/reports" <?= $active === 'reports' ? 'aria-current="page"' : '' ?>><?= e(t('nav.reports')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::can('delivery.receive')): ?><li><a href="/receiving" <?= $active === 'receiving' ? 'aria-current="page"' : '' ?>><?= e(t('nav.receiving')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::can('organization.manage')): ?><li><a href="/settings/needs" <?= $active === 'settings' ? 'aria-current="page"' : '' ?>><?= e(t('nav.settings')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::can('catalog.manage')): ?><li><a href="/products" <?= $active === 'products' ? 'aria-current="page"' : '' ?>><?= e(t('nav.products')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::can('supplier.manage')): ?><li><a href="/suppliers" <?= $active === 'suppliers' ? 'aria-current="page"' : '' ?>><?= e(t('nav.suppliers')) ?></a></li><?php endif; ?>
<li><a href="/catalog/quick" <?= $active === 'quick' ? 'aria-current="page"' : '' ?>><?= e(t('nav.quick')) ?></a></li>
<?php if (\Orba\Core\Auth::can('users.manage')): ?><li><a href="/users" <?= $active === 'users' ? 'aria-current="page"' : '' ?>><?= e(t('nav.users')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::can('roles.manage')): ?><li><a href="/roles" <?= $active === 'roles' ? 'aria-current="page"' : '' ?>><?= e(t('nav.roles')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::isSuperAdmin()): ?><li><a href="/system/migrations" <?= $active === 'system' ? 'aria-current="page"' : '' ?>><?= e(t('nav.system')) ?></a></li><li><a href="/system/import"><?= e(t('nav.import')) ?></a></li><li><a href="/system/compare"><?= e(t('nav.compare')) ?></a></li><li><a href="/system/mail"><?= e(t('nav.mail')) ?></a></li><?php endif; ?>
</ul></nav>
<div class="side-foot"><a href="/account"><?= e($u['name'] ?? '') ?></a>
<?= lang_switcher() ?>
<form method="post" action="/logout"><?= csrf_field() ?><button class="link" type="submit"><?= e(t('nav.logout')) ?></button></form>
<span><?= e(t('app.footer')) ?></span></div></aside>
<main class="content"><?= draft_notice() ?><?= $content ?></main></div></body></html>
