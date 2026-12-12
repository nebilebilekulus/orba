<div class="page-head"><div><div class="kicker"><a href="/settings/needs"><?= e(t('nav.settings')) ?></a></div><h1><?= e(t('settings.age_title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<p class="muted"><?= e(t('settings.age_hint')) ?></p>
<form class="card" method="post" action="/settings/price-age"><?= csrf_field() ?>
<?php foreach (['warn', 'alert'] as $k): ?>
<fieldset><legend><?= e(t('settings.age_' . $k)) ?></legend>
<label class="check"><input type="checkbox" name="<?= $k ?>_enabled" value="1"<?= $s[$k . '_enabled'] ? ' checked' : '' ?>> <?= e(t('settings.age_enabled')) ?></label>
<input name="<?= $k ?>_value" type="number" inputmode="numeric" min="1" max="3650" value="<?= (int)$s[$k . '_value'] ?>" aria-label="<?= e(t('settings.age_' . $k)) ?>">
<select name="<?= $k ?>_unit" aria-label="<?= e(t('settings.age_' . $k)) ?>"><?php foreach (['days', 'months'] as $u): ?><option value="<?= $u ?>"<?= $s[$k . '_unit'] === $u ? ' selected' : '' ?>><?= e(t('settings.age_' . $u)) ?></option><?php endforeach; ?></select></fieldset>
<?php endforeach; ?>
<button class="btn" type="submit"><?= e(t('settings.save')) ?></button></form>
