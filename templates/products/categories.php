<div class="page-head"><div><div class="kicker"><a href="/products"><?= e(t('products.title')) ?></a></div><h1><?= e(t('products.categories')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<p class="muted"><?= e(t('products.categories_hint')) ?></p>
<form class="card" method="post" action="/categories"><?= csrf_field() ?>
<div class="scroll"><table><thead><tr><th><?= e(t('products.name')) ?></th><th><?= e(t('products.parent')) ?></th><th><?= e(t('products.products')) ?></th><th><?= e(t('products.active')) ?></th></tr></thead><tbody>
<?php $parents = function (string $self, string $cur) use ($rows): string { $o = '<option value=""></option>'; foreach ($rows as $c) { if ($c['id'] === $self) { continue; } $o .= '<option value="' . e($c['id']) . '"' . ($c['id'] === $cur ? ' selected' : '') . '>' . e($c['name']) . '</option>'; } return $o; };
foreach ($rows as $c): ?><tr class="<?= $c['is_active'] ? '' : 'inactive' ?>"><td><input name="cat[<?= e($c['id']) ?>][name]" type="text" maxlength="120" required value="<?= e($c['name']) ?>"></td>
<td><select name="cat[<?= e($c['id']) ?>][parent]"><?= $parents($c['id'], (string)$c['parent_id']) ?></select></td><td><a href="/products?cat=<?= e($c['id']) ?>&amp;status=all"><?= (int)$c['products'] ?></a></td>
<td><input type="checkbox" name="cat[<?= e($c['id']) ?>][active]" value="1"<?= $c['is_active'] ? ' checked' : '' ?> aria-label="<?= e(t('products.active')) ?>"></td></tr><?php endforeach; ?>
<tr><td><input name="new_name" type="text" maxlength="120" placeholder="<?= e(t('products.new_category')) ?>"></td><td><select name="new_parent"><?= $parents('', '') ?></select></td><td></td><td></td></tr>
</tbody></table></div>
<button class="btn" type="submit"><?= e(t('products.save')) ?></button></form>
