<?php $sel = fn(string $k) => $modes[$k] ?? ''; $opts = fn(string $cur) => '<option value=""' . ($cur === '' ? ' selected' : '') . '>' . e(t('settings.inherit')) . '</option><option value="simple"' . ($cur === 'simple' ? ' selected' : '') . '>' . e(t('settings.simple')) . '</option><option value="quantity"' . ($cur === 'quantity' ? ' selected' : '') . '>' . e(t('settings.quantity')) . '</option>'; ?>
<div class="page-head"><div><div class="kicker"><?= e(t('nav.settings')) ?></div><h1><?= e(t('settings.needs_title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<p class="muted"><?= e(t('settings.needs_hint')) ?> <a href="/settings/approvals"><?= e(t('nav.approval_settings')) ?></a> · <a href="/settings/password"><?= e(t('settings.pw_title')) ?></a> · <a href="/settings/price-age"><?= e(t('settings.age_title')) ?></a></p>
<form class="card" method="post" action="/settings/needs"><?= csrf_field() ?>
<h2><?= e(t('settings.org')) ?></h2><select name="org" aria-label="<?= e(t('settings.org')) ?>"><?= $opts($sel('org|')) ?></select>
<h2><?= e(t('settings.locations')) ?></h2><?php foreach ($locations as $l): ?><label><?= e($l['name']) ?> <select name="location[<?= e($l['id']) ?>]"><?= $opts($sel('location|' . $l['id'])) ?></select></label><?php endforeach; ?>
<h2><?= e(t('settings.roles')) ?></h2><?php foreach ($roles as $r): ?><label><?= e($r['name']) ?> <select name="role[<?= e($r['id']) ?>]"><?= $opts($sel('role|' . $r['id'])) ?></select></label><?php endforeach; ?>
<p><button class="btn" type="submit"><?= e(t('settings.save')) ?></button></p></form>

<?php $pol = fn(string $cur) => implode('', array_map(fn($v) => '<option value="' . $v . '"' . ($cur === $v ? ' selected' : '') . '>' . e(t('settings.photo_' . ($v === '' ? 'inherit' : $v))) . '</option>', ['', 'off', 'recommended', 'required'])); ?>
<form class="card" method="post" action="/settings/receiving"><?= csrf_field() ?>
<h2><?= e(t('settings.photo_title')) ?></h2><p class="muted"><?= e(t('settings.photo_hint')) ?></p>
<label><?= e(t('settings.org')) ?> <select name="org"><?= $pol($photoPolicies['org|'] ?? '') ?></select></label>
<?php foreach ($locations as $l): ?><label><?= e($l['name']) ?> <select name="location[<?= e($l['id']) ?>]"><?= $pol($photoPolicies['location|' . $l['id']] ?? '') ?></select></label><?php endforeach; ?>
<p><button class="btn" type="submit"><?= e(t('settings.save')) ?></button></p></form>
