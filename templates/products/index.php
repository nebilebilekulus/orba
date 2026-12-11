<div class="page-head"><div><div class="kicker"><?= e(t('nav.admin')) ?></div><h1><?= e(t('products.title')) ?></h1></div>
<div><a class="btn secondary" href="/categories"><?= e(t('products.categories')) ?></a> <a class="btn" href="/products/new"><?= e(t('products.new')) ?></a></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="card" method="get" action="/products">
<label><?= e(t('products.search')) ?> <input name="q" type="search" value="<?= e($q) ?>" maxlength="100"></label>
<label><?= e(t('products.category')) ?> <select name="cat"><option value=""><?= e(t('products.all')) ?></option><option value="-"<?= $cat === '-' ? ' selected' : '' ?>><?= e(t('products.no_category')) ?></option>
<?php foreach ($categories as $c): ?><option value="<?= e($c['id']) ?>"<?= $cat === $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
<label><?= e(t('products.status')) ?> <select name="status"><?php foreach (['active', 'inactive', 'all'] as $s): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(t('products.status_' . $s)) ?></option><?php endforeach; ?></select></label>
<button class="btn" type="submit"><?= e(t('products.filter')) ?></button> <span class="muted"><?= e(t('products.count', ['n' => $total])) ?></span></form>
<div class="card"><div class="scroll"><table><thead><tr><th><?= e(t('products.name')) ?></th><th><?= e(t('products.category')) ?></th><th><?= e(t('products.unit')) ?></th><th><?= e(t('products.primary_supplier')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr class="<?= $r['is_active'] ? '' : 'inactive' ?>"><td><a href="/products/<?= e($r['id']) ?>"><strong><?= e($r['name']) ?></strong></a><?= $r['sku'] ? ' <small class="muted">' . e($r['sku']) . '</small>' : '' ?><?= $r['is_active'] ? '' : '<br><small class="muted">' . e(t('products.inactive')) . '</small>' ?></td>
<td><?= $r['category'] ? e($r['category']) : '<span class="muted">–</span>' ?></td><td><?= e($r['unit']) ?></td>
<td><?= $r['supplier'] ? e($r['supplier']) . ((int)$r['suppliers'] > 1 ? ' <small class="muted">+' . ((int)$r['suppliers'] - 1) . '</small>' : '') : '<span class="muted">–</span>' ?></td>
<td><a class="btn secondary" href="/products/<?= e($r['id']) ?>"><?= e(t('products.edit')) ?></a></td></tr><?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="5" class="muted"><?= e(t('products.none')) ?></td></tr><?php endif; ?></tbody></table></div></div>
<?php if ($pages > 1): $qs = fn(int $n) => '?' . http_build_query(['q' => $q, 'cat' => $cat, 'status' => $status, 'page' => $n]); ?>
<p><?php if ($page > 1): ?><a href="/products<?= e($qs($page - 1)) ?>">←</a> <?php endif; ?><?= (int)$page ?> / <?= (int)$pages ?><?php if ($page < $pages): ?> <a href="/products<?= e($qs($page + 1)) ?>">→</a><?php endif; ?></p>
<?php endif; ?>
