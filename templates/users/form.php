<?php $isNew = $mode === 'new'; $scope = $row['location_access_scope']; $roleIds = $row['role_ids'] ?? []; $locIds = $row['location_ids'] ?? []; ?>
<div class="page-head"><div><div class="kicker"><a href="/users"><?= e(t('users.title')) ?></a></div><h1><?= e($isNew ? t('users.new') : $row['full_name']) ?></h1></div></div>
<?php if (!empty($done)): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if (!empty($error)): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (!empty($temp)): ?><div class="card temp"><strong><?= e(t('users.temp_title')) ?></strong>
<p class="pw"><code><?= e($temp) ?></code></p><p class="muted"><?= e(t('users.temp_hint')) ?></p></div><?php endif; ?>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<form class="card" method="post" action="<?= $isNew ? '/users' : '/users/' . e($row['id']) ?>"><?= csrf_field() ?>
<div class="grid2">
<div><label for="name"><?= e(t('users.f_name')) ?></label><input id="name" name="name" type="text" required maxlength="190" value="<?= e($row['full_name']) ?>"></div>
<div><label for="email"><?= e(t('users.f_email')) ?></label><input id="email" name="email" type="email" required maxlength="190" value="<?= e($row['email']) ?>"></div>
<div><label for="phone"><?= e(t('users.f_phone')) ?></label><input id="phone" name="phone" type="tel" maxlength="40" value="<?= e((string)($row['phone'] ?? '')) ?>"></div>
<div><label for="language"><?= e(t('users.f_language')) ?></label><select id="language" name="language">
<?php foreach (\Orba\Core\I18n::LOCALES as $l): ?><option value="<?= e($l) ?>"<?= ($row['language_preference'] ?? 'sr-Latn') === $l ? ' selected' : '' ?>><?= e(t('users.lang_' . $l)) ?></option><?php endforeach; ?></select></div>
</div>
<fieldset<?= $self ? ' disabled' : '' ?>><legend><?= e(t('users.roles')) ?></legend>
<?php foreach ($roles as $r): ?><label class="check"><input type="checkbox" name="roles[]" value="<?= e($r['id']) ?>"<?= in_array($r['id'], $roleIds, true) ? ' checked' : '' ?>> <?= e($r['name']) ?></label><?php endforeach; ?></fieldset>
<fieldset<?= $self ? ' disabled' : '' ?>><legend><?= e(t('users.locations')) ?></legend>
<label class="check"><input type="radio" name="scope" value="assigned"<?= $scope === 'assigned' ? ' checked' : '' ?>> <?= e(t('users.scope_assigned')) ?></label>
<div class="indent"><?php foreach ($locations as $l): ?><label class="check"><input type="checkbox" name="locations[]" value="<?= e($l['id']) ?>"<?= in_array($l['id'], $locIds, true) ? ' checked' : '' ?>> <?= e($l['name']) ?><?= (int)$l['is_active'] ? '' : ' (' . e(t('users.inactive')) . ')' ?></label><?php endforeach; ?></div>
<label class="check"><input type="radio" name="scope" value="all"<?= $scope === 'all' ? ' checked' : '' ?>> <?= e(t('users.scope_all')) ?></label></fieldset>
<?php if ($self): ?><p class="muted"><?= e(t('users.self_note')) ?></p><?php endif; ?>
<?php if ($isNew): ?><label class="check"><input type="checkbox" name="send_email" value="1" checked> <?= e(t('users.send_email')) ?></label><p class="muted"><?= e(t('users.send_email_hint')) ?></p><?php endif; ?>
<button class="btn" type="submit"><?= e(t($isNew ? 'users.create' : 'users.save')) ?></button>
</form>
<?php if (!$isNew): ?>
<div class="card"><h2><?= e(t('users.access')) ?></h2>
<p class="muted"><?= e(t('users.last_login')) ?>: <?= $row['last_login_at'] ? e($row['last_login_at']) : e(t('users.never')) ?> · <?= $row['email_verified_at'] ? e(t('users.verified')) : e(t('users.unverified')) ?><?= (int)$row['must_change_password'] ? ' · ' . e(t('users.temp_password')) : '' ?></p>
<form method="post" action="/users/<?= e($row['id']) ?>/reset" onsubmit="return confirm('<?= e(t('users.reset_confirm')) ?>')"><?= csrf_field() ?>
<label class="check"><input type="checkbox" name="send_email" value="1"> <?= e(t('users.send_email')) ?></label>
<button class="btn secondary" type="submit"><?= e(t('users.reset')) ?></button></form>
<?php if (!$self): ?>
<form method="post" action="/users/<?= e($row['id']) ?>/<?= (int)$row['is_active'] ? 'deactivate' : 'activate' ?>"<?= (int)$row['is_active'] ? ' onsubmit="return confirm(\'' . e(t('users.deactivate_confirm')) . '\')"' : '' ?>><?= csrf_field() ?>
<button class="btn <?= (int)$row['is_active'] ? 'danger' : 'secondary' ?>" type="submit"><?= e(t((int)$row['is_active'] ? 'users.deactivate' : 'users.activate')) ?></button></form>
<?php endif; ?></div>
<?php endif; ?>
