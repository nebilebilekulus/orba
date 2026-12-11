<?php $u = \Orba\Core\Auth::user(); $active = $active ?? ''; ?>
<!doctype html>
<html lang="<?= e(\Orba\Core\I18n::locale()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ORBA</title><link rel="stylesheet" href="/assets/app.css"></head>
<body><div class="shell">
<aside class="side"><div class="brand"><strong>ORBA</strong><span><?= e(t('app.tagline')) ?></span></div>
<nav class="menu"><ul>
<li><a href="/" <?= $active === 'dashboard' ? 'aria-current="page"' : '' ?>><?= e(t('nav.dashboard')) ?></a></li>
<?php if (\Orba\Core\Auth::can('users.manage')): ?><li><a href="/users" <?= $active === 'users' ? 'aria-current="page"' : '' ?>><?= e(t('nav.users')) ?></a></li><?php endif; ?>
<?php if (\Orba\Core\Auth::isSuperAdmin()): ?><li><a href="/system/migrations" <?= $active === 'system' ? 'aria-current="page"' : '' ?>><?= e(t('nav.system')) ?></a></li><li><a href="/system/import"><?= e(t('nav.import')) ?></a></li><li><a href="/system/mail"><?= e(t('nav.mail')) ?></a></li><?php endif; ?>
</ul></nav>
<div class="side-foot"><a href="/account"><?= e($u['name'] ?? '') ?></a>
<span class="langs"><a href="?lang=sr-Latn">SR</a><a href="?lang=en">EN</a></span>
<form method="post" action="/logout"><?= csrf_field() ?><button class="link" type="submit"><?= e(t('nav.logout')) ?></button></form>
<span><?= e(t('app.footer')) ?></span></div></aside>
<main class="content"><?= $content ?></main></div></body></html>
