<div class="page-head"><div><div class="kicker"><?= e(t('nav.admin')) ?></div><h1><?= e(t('products.title')) ?></h1></div>
<div class="actions"><a class="btn secondary" href="/products/link"><?= e(t('products.link_page')) ?><?= $unlinked > 0 ? ' <span class="badge">' . (int)$unlinked . '</span>' : '' ?></a> <a class="btn secondary" href="/products/group"><?= e(t('products.group_page')) ?></a> <a class="btn secondary" href="/categories"><?= e(t('products.categories')) ?></a> <a class="btn" href="/products/new"><?= e(t('products.new')) ?></a></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($unlinked > 0 && $sup !== 'none'): ?><p class="alert warn"><?= e(t('products.unlinked_hint', ['n' => $unlinked])) ?> <a href="/products?supplier=none"><?= e(t('products.show_unlinked')) ?></a></p><?php endif; ?>
<form class="card filters" method="get" action="/products">
<input name="q" type="search" value="<?= e($q) ?>" maxlength="100" placeholder="<?= e(t('products.search')) ?>" aria-label="<?= e(t('products.search')) ?>">
<select name="cat" aria-label="<?= e(t('products.category')) ?>"><option value=""><?= e(t('products.all')) ?></option><option value="-"<?= $cat === '-' ? ' selected' : '' ?>><?= e(t('products.no_category')) ?></option>
<?php foreach ($categories as $c): ?><option value="<?= e($c['id']) ?>"<?= $cat === $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
<select name="supplier" aria-label="<?= e(t('products.supplier')) ?>"><option value=""><?= e(t('products.any_supplier')) ?></option><option value="none"<?= $sup === 'none' ? ' selected' : '' ?>><?= e(t('products.no_supplier')) ?></option>
<?php foreach ($suppliers as $s): ?><option value="<?= e($s['id']) ?>"<?= $sup === $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
<select name="status" aria-label="<?= e(t('products.status')) ?>"><?php foreach (['active', 'inactive', 'all'] as $s): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(t('products.status_' . $s)) ?></option><?php endforeach; ?></select>
<button class="btn" type="submit"><?= e(t('products.filter')) ?></button> <span class="muted"><?= e(t('products.count', ['n' => $total])) ?></span></form>
<div class="card"><div class="scroll"><table class="products"><thead><tr><th></th><th><?= e(t('products.name')) ?></th><th><?= e(t('products.unit')) ?></th><th><?= e(t('products.primary_supplier')) ?></th><?php if ($canPricing): ?><th><?= e(t('products.price')) ?></th><?php endif; ?><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr class="<?= $r['is_active'] ? '' : 'inactive' ?>">
<td class="thumb"><?php if ((string)$r['image_path'] !== ''): ?><img src="/media/product/<?= e($r['id']) ?>" alt="" width="48" height="48" loading="lazy" style="object-fit:cover;border-radius:6px"><?php else: ?><span class="muted" aria-hidden="true">▫</span><?php endif; ?></td>
<td><a class="name" href="/products/<?= e($r['id']) ?>?back=<?= e(rawurlencode((string)($_SERVER['REQUEST_URI'] ?? '/products'))) ?>"><strong><?= e($r['name']) ?></strong></a><br><small class="muted"><?= $r['category'] ? e($r['category']) : e(t('products.no_category')) ?><?= $r['sku'] ? ' · ' . e($r['sku']) : '' ?><?= $r['is_active'] ? '' : ' · ' . e(t('products.inactive')) ?></small><?php $ext = ext_link($r['external_url'], t('products.ext_link')); echo $ext === '' ? '' : ' <small>' . $ext . '</small>'; ?></td>
<td><?= e($r['unit']) ?></td>
<td><?= $r['supplier'] ? e($r['supplier']) . ((int)$r['suppliers'] > 1 ? ' <small class="muted">+' . ((int)$r['suppliers'] - 1) . '</small>' : '') : '<span class="badge warn">' . e(t('products.no_supplier')) . '</span>' ?></td>
<?php if ($canPricing): ?><td class="price-age price-<?= e((string)$r['price_age']) ?>"><?= $r['price'] === null ? '<span class="muted">' . e(t('products.price_none')) . '</span>' : e(number_format((float)$r['price'], 2, ',', '.')) . '<br><small>' . e(date('d.m.Y', strtotime((string)$r['price_entered_at']))) . '</small>' ?></td><?php endif; ?>
<td><a class="btn secondary" href="/products/<?= e($r['id']) ?>?back=<?= e(rawurlencode((string)($_SERVER['REQUEST_URI'] ?? '/products'))) ?>"><?= e(t('products.edit')) ?></a></td></tr><?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="6" class="muted"><?= e(t('products.none')) ?></td></tr><?php endif; ?></tbody></table></div></div>
<?php if ($pages > 1): $qs = fn(int $n) => '?' . http_build_query(['q' => $q, 'cat' => $cat, 'status' => $status, 'supplier' => $sup, 'page' => $n]); ?>
<p><?php if ($page > 1): ?><a href="/products<?= e($qs($page - 1)) ?>">←</a> <?php endif; ?><?= (int)$page ?> / <?= (int)$pages ?><?php if ($page < $pages): ?> <a href="/products<?= e($qs($page + 1)) ?>">→</a><?php endif; ?></p>
<?php endif; ?>
