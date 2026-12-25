<?php
$groups = [];
foreach ($products as $pr) { $groups[$pr['category'] !== '' ? $pr['category'] : t('roles.no_category')][] = $pr; }
$chosen = array_flip($state['product_ids']);
?>
<div class="page-head"><div><div class="kicker"><a href="/roles"><?= e(t('roles.title')) ?></a> / <a href="/roles/<?= e($role['id']) ?>"><?= e($role['name']) ?></a></div><h1><?= e(t('roles.catalog_title')) ?></h1></div></div>
<?php if (!empty($done)): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<form class="card role-catalog" method="post" action="/roles/<?= e($role['id']) ?>/catalog"><?= csrf_field() ?>
<label class="check"><input type="checkbox" name="restricts" value="1"<?= $state['restricts'] ? ' checked' : '' ?>> <strong><?= e(t('roles.restricts')) ?></strong></label>
<p class="muted"><?= e(t('roles.restricts_hint')) ?></p>
<?php if ($state['restricts'] && $state['product_ids'] === []): ?><p class="alert warn" role="status"><?= e(t('roles.restricts_empty')) ?></p><?php endif; ?>
<?php foreach ($groups as $cat => $list): ?>
<fieldset class="rc-group"><legend><?= e($cat) ?> <span class="muted">(<?= count($list) ?>)</span></legend>
<label class="check rc-all"><input type="checkbox" data-all> <em><?= e(t('roles.select_group')) ?></em></label>
<?php foreach ($list as $pr): ?>
<label class="check"><input type="checkbox" name="products[]" value="<?= e($pr['id']) ?>"<?= isset($chosen[$pr['id']]) ? ' checked' : '' ?>> <?= e($pr['name']) ?></label>
<?php endforeach; ?></fieldset>
<?php endforeach; ?>
<button class="btn" type="submit"><?= e(t('roles.save')) ?></button>
</form>
<script src="<?= e(asset('role-catalog.js')) ?>" defer></script>
