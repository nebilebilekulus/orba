<div class="page-head"><div><div class="kicker"><a href="/products"><?= e(t('products.title')) ?></a></div><h1><?= e(t('products.group_page')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<p class="muted"><?= e(t('products.group_hint')) ?> <strong><?= e(t('products.ungrouped_count', ['n' => $ungrouped])) ?></strong></p>
<form class="card filters" method="get" action="/products/group">
<input name="q" type="search" value="<?= e($q) ?>" maxlength="100" placeholder="<?= e(t('products.search')) ?>" aria-label="<?= e(t('products.search')) ?>">
<select name="cat" aria-label="<?= e(t('products.category')) ?>"><option value=""><?= e(t('products.all')) ?></option><option value="-"<?= $cat === '-' ? ' selected' : '' ?>><?= e(t('products.no_category')) ?></option>
<?php foreach ($categories as $c): ?><option value="<?= e($c['id']) ?>"<?= $cat === $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
<select name="supplier" aria-label="<?= e(t('products.supplier')) ?>"><option value=""><?= e(t('products.all')) ?></option><option value="none"<?= $sup === 'none' ? ' selected' : '' ?>><?= e(t('products.no_supplier')) ?></option>
<?php foreach ($suppliers as $s): ?><option value="<?= e($s['id']) ?>"<?= $sup === $s['id'] ? ' selected' : '' ?>><?= e(t('products.linked_to', ['name' => $s['name']])) ?></option><?php endforeach; ?></select>
<button class="btn" type="submit"><?= e(t('products.filter')) ?></button> <span class="muted"><?= e(t('products.count', ['n' => $total])) ?></span></form>
<?php if ($total > $limit): ?><p class="alert warn"><?= e(t('products.link_limit', ['n' => $limit])) ?></p><?php endif; ?>
<form method="post" action="/products/group" class="bulk-link"><?= csrf_field() ?>
<input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>"><input type="hidden" name="filter_supplier" value="<?= e($sup) ?>">
<div class="card bulk-bar"><label><?= e(t('products.group_to')) ?> <select name="category_id"><option value=""><?= e(t('products.no_category')) ?> (<?= e(t('products.group_remove')) ?>)</option><?php foreach ($categories as $c): if (!$c['is_active']) { continue; } ?><option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
<button class="btn" type="submit"><?= e(t('products.group_save')) ?> <span data-count>(0)</span></button></div>
<div class="card"><div class="scroll"><table class="products"><thead><tr><th><input type="checkbox" data-all aria-label="<?= e(t('products.select_all')) ?>"></th><th></th><th><?= e(t('products.name')) ?></th><th><?= e(t('products.unit')) ?></th><th><?= e(t('products.primary_supplier')) ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><input type="checkbox" name="products[]" value="<?= e($r['id']) ?>" aria-label="<?= e($r['name']) ?>"></td>
<td class="thumb"><?php if ((string)$r['image_path'] !== ''): ?><img src="/media/product/<?= e($r['id']) ?>" alt="" width="40" height="40" loading="lazy" style="object-fit:cover;border-radius:6px"><?php endif; ?></td>
<td><strong><?= e($r['name']) ?></strong><br><small class="muted"><?= $r['category'] ? e($r['category']) : e(t('products.no_category')) ?></small></td><td><?= e($r['unit']) ?></td>
<td><?= $r['supplier'] ? e($r['supplier']) . ((int)$r['suppliers'] > 1 ? ' <small class="muted">+' . ((int)$r['suppliers'] - 1) . '</small>' : '') : '<span class="muted">–</span>' ?></td></tr><?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="5" class="muted"><?= e(t('products.none')) ?></td></tr><?php endif; ?></tbody></table></div></div></form>
<script src="<?= e(asset('bulk-link.js')) ?>" defer></script>
