<div class="page-head"><div><div class="kicker"><?= e(t('nav.dashboard')) ?></div><h1><?= e(t('dashboard.title')) ?></h1></div></div>
<div class="stats">
<div class="stat"><span><?= e(t('dashboard.active_users')) ?></span><strong><?= (int)$stats['users'] ?></strong></div>
<div class="stat <?= $stats['never'] ? 'warn' : '' ?>"><span><?= e(t('dashboard.never_signed_in')) ?></span><strong><?= (int)$stats['never'] ?></strong></div>
<div class="stat <?= $stats['unverified'] ? 'warn' : '' ?>"><span><?= e(t('dashboard.unverified_email')) ?></span><strong><?= (int)$stats['unverified'] ?></strong></div>
</div>
