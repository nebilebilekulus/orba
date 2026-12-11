<?php
$isNew = $mode === 'new'; $codes = $row['codes'] ?? [];
$groups = [];
foreach ($perms as $p) { $groups[explode('.', $p['code'], 2)[0]][] = $p; }
$label = static function (array $p): string { $k = 'perm.' . $p['code']; $t = t($k); return $t === $k ? $p['description'] : $t; };
$limited = false;
?>
<div class="page-head"><div><div class="kicker"><a href="/roles"><?= e(t('roles.title')) ?></a></div><h1><?= e($isNew ? t('roles.new') : $row['name']) ?></h1></div></div>
<?php if (!empty($done)): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<?php if (!empty($copyName)): ?><p class="alert warn" role="status"><?= e(t('roles.copy_hint', ['name' => $copyName])) ?></p><?php endif; ?>
<form class="card" method="post" action="<?= $isNew ? '/roles' : '/roles/' . e($row['id']) ?>"><?= csrf_field() ?>
<label for="name"><?= e(t('roles.name')) ?></label><input id="name" name="name" type="text" required maxlength="100" value="<?= e($row['name']) ?>">
<?php if (!$isNew): ?><p class="muted"><?= e(t('roles.code')) ?>: <code><?= e($row['code']) ?></code><?= $row['is_system'] ? ' · ' . e(t('roles.type_system')) : '' ?></p><?php endif; ?>
<?php foreach ($groups as $g => $list): ?>
<fieldset><legend><?= e(t('perm.group.' . $g) === 'perm.group.' . $g ? $g : t('perm.group.' . $g)) ?></legend>
<?php foreach ($list as $p): $locked = $grantable !== null && !in_array($p['code'], $grantable, true); $limited = $limited || $locked; ?>
<label class="check"><input type="checkbox" name="perms[]" value="<?= e($p['code']) ?>"<?= in_array($p['code'], $codes, true) ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>> <?= e($label($p)) ?> <code><?= e($p['code']) ?></code></label>
<?php endforeach; ?></fieldset>
<?php endforeach; ?>
<?php if ($limited): ?><p class="muted"><?= e(t('roles.note_limited')) ?></p><?php endif; ?>
<?php if (!$isNew): ?><p><a href="/roles/<?= e($row['id']) ?>/catalog"><?= e(t('roles.catalog_link')) ?></a></p><?php endif; ?>
<?php if (!$isNew && $row['is_system']): ?><p class="muted"><?= e(t('roles.note_system')) ?></p><?php endif; ?>
<button class="btn" type="submit"><?= e(t($isNew ? 'roles.create' : 'roles.save')) ?></button>
</form>
