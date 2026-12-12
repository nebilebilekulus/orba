<div class="page-head"><div><div class="kicker"><a href="/settings/needs"><?= e(t('nav.settings')) ?></a></div><h1><?= e(t('settings.pw_title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<p class="muted"><?= e(t('settings.pw_hint')) ?></p>
<?php if ($p['minimum_length'] < 8): ?><p class="alert warn"><?= e(t('settings.pw_weak')) ?></p><?php endif; ?>
<form class="card" method="post" action="/settings/password"><?= csrf_field() ?>
<label for="ml"><?= e(t('settings.pw_min_label', ['min' => \Orba\Core\PasswordPolicy::FLOOR, 'max' => \Orba\Core\PasswordPolicy::MAX])) ?></label>
<input id="ml" name="minimum_length" type="number" inputmode="numeric" min="<?= \Orba\Core\PasswordPolicy::FLOOR ?>" max="<?= \Orba\Core\PasswordPolicy::MAX ?>" required value="<?= (int)$p['minimum_length'] ?>">
<label class="check"><input type="checkbox" name="require_uppercase" value="1"<?= $p['require_uppercase'] ? ' checked' : '' ?>> <?= e(t('settings.pw_upper')) ?></label>
<label class="check"><input type="checkbox" name="require_lowercase" value="1"<?= $p['require_lowercase'] ? ' checked' : '' ?>> <?= e(t('settings.pw_lower')) ?></label>
<label class="check"><input type="checkbox" name="require_number" value="1"<?= $p['require_number'] ? ' checked' : '' ?>> <?= e(t('settings.pw_number')) ?></label>
<label class="check"><input type="checkbox" name="require_symbol" value="1"<?= $p['require_symbol'] ? ' checked' : '' ?>> <?= e(t('settings.pw_symbol')) ?></label>
<button class="btn" type="submit"><?= e(t('settings.save')) ?></button></form>
