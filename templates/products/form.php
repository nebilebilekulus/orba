<?php
$isNew = ($p['id'] ?? '') === '';
$back = safe_back($_GET['back'] ?? null); $bq = $back === '' ? '' : '?back=' . rawurlencode($back);
$units = $opt['units']; $cats = $opt['categories'];
?>
<div class="page-head"><div><div class="kicker"><a href="<?= e($back !== '' ? $back : '/products') ?>"><?= e(t('products.title')) ?></a></div><h1><?= e($isNew ? t('products.new') : $p['name']) ?></h1></div></div>
<p class="no-print"><a href="<?= e($back !== '' ? $back : '/products') ?>">← <?= e(t('products.back_list')) ?></a></p>
<?php if (!empty($done)): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if (!empty($error)): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<form class="card" method="post" action="<?= $isNew ? '/products' : '/products/' . e($p['id']) . e($bq) ?>"><?= csrf_field() ?>
<h2><?= e(t('products.basic')) ?></h2>
<label for="name"><?= e(t('products.name')) ?></label><input id="name" name="name" type="text" required maxlength="190" value="<?= e($p['name']) ?>">
<label for="cat"><?= e(t('products.category')) ?></label><select id="cat" name="category_id"><option value=""><?= e(t('products.no_category')) ?></option>
<?php foreach ($cats as $c): if (!$c['is_active'] && $c['id'] !== ($p['category_id'] ?? '')) { continue; } ?><option value="<?= e($c['id']) ?>"<?= $c['id'] === ($p['category_id'] ?? '') ? ' selected' : '' ?>><?= e($c['name']) ?><?= $c['is_active'] ? '' : ' (' . e(t('products.inactive')) . ')' ?></option><?php endforeach; ?></select>
<label for="unit"><?= e(t('products.unit')) ?></label><select id="unit" name="base_unit_id" required><option value=""></option>
<?php foreach ($units as $u): ?><option value="<?= e($u['id']) ?>"<?= $u['id'] === ($p['base_unit_id'] ?? '') ? ' selected' : '' ?>><?= e($u['name'] . ' (' . $u['symbol'] . ')') ?></option><?php endforeach; ?></select>
<label for="sku"><?= e(t('products.sku')) ?></label><input id="sku" name="sku" type="text" maxlength="80" value="<?= e((string)$p['sku']) ?>">
<label for="barcode"><?= e(t('products.barcode')) ?></label><input id="barcode" name="barcode" type="text" maxlength="80" value="<?= e((string)$p['barcode']) ?>">
<label for="url"><?= e(t('products.url')) ?></label><?php $ext = ext_link($p['external_url']); if ($ext !== ''): ?>
<div class="extrow"><?= $ext ?> <details class="inline"><summary class="btn secondary"><?= e(t('products.edit')) ?></summary><input id="url" name="external_url" type="url" maxlength="2048" value="<?= e((string)$p['external_url']) ?>"></details></div>
<?php else: ?><input id="url" name="external_url" type="url" maxlength="2048" value="<?= e((string)$p['external_url']) ?>"><?php endif; ?>
<label for="desc"><?= e(t('products.description')) ?></label><textarea id="desc" name="description" rows="3" maxlength="2000"><?= e((string)$p['description']) ?></textarea>
<label class="check"><input type="checkbox" name="is_active" value="1"<?= (int)$p['is_active'] === 1 ? ' checked' : '' ?>> <?= e(t('products.active')) ?></label>
<p class="muted"><?= e(t('products.active_hint')) ?></p>
<button class="btn" type="submit"><?= e(t($isNew ? 'products.create' : 'products.save')) ?></button></form>
<?php if (!$isNew): ?>
<form class="card" method="post" action="/products/<?= e($p['id']) ?>/attributes<?= e($bq) ?>"><?= csrf_field() ?>
<h2><?= e(t('products.attributes')) ?></h2><p class="muted"><?= e(t('products.attributes_hint')) ?></p>
<label class="check"><input type="checkbox" name="for_resale" value="1"<?= (int)$p['for_resale'] === 1 ? ' checked' : '' ?>> <?= e(t('products.for_resale')) ?></label>
<button class="btn" type="submit"><?= e(t('products.save')) ?></button></form>

<form class="card" method="post" action="/products/<?= e($p['id']) ?>/expiry<?= e($bq) ?>"><?= csrf_field() ?>
<h2><?= e(t('products.expiry_title')) ?></h2><p class="muted"><?= e(t('products.expiry_hint')) ?></p>
<label class="check"><input type="checkbox" name="has_expiry" value="1"<?= (int)$p['has_expiry'] === 1 ? ' checked' : '' ?>> <?= e(t('products.has_expiry')) ?></label>
<label for="expdays"><?= e(t('products.expiry_days')) ?></label><input id="expdays" name="expiry_warn_days" type="text" inputmode="numeric" maxlength="3" size="4" placeholder="<?= e((string)\Orba\Infra\Expiry::DEFAULT_WARN_DAYS) ?>" value="<?= e($p['expiry_warn_days'] === null ? '' : (string)(int)$p['expiry_warn_days']) ?>">
<button class="btn" type="submit"><?= e(t('products.save')) ?></button></form>

<?php if ($canPricing): $age = (string)($p['price_age'] ?? 'none'); ?>
<section class="card pricing"><h2><?= e(t('products.pricing_title')) ?></h2><p class="muted"><?= e(t('products.pricing_hint')) ?></p>
<form method="post" action="/products/<?= e($p['id']) ?>/price<?= e($bq) ?>"><?= csrf_field() ?>
<label for="price"><?= e(t('products.price')) ?></label><input id="price" name="price" type="text" inputmode="decimal" maxlength="14" required value="<?= e($p['indicative_price'] === null ? '' : number_format((float)$p['indicative_price'], 2, '.', '')) ?>">
<p class="price-age price-<?= e($age) ?>"><?= $age === 'none' ? e(t('products.price_none')) : e(t('products.price_last', ['date' => date('d.m.Y', strtotime((string)$p['price_entered_at']))])) . ($age === 'warn' ? ' · ' . e(t('products.price_old_warn')) : ($age === 'alert' ? ' · ' . e(t('products.price_old_alert')) : '')) ?></p>
<button class="btn" type="submit"><?= e(t('products.price_save')) ?></button></form>
<?php if ($history !== []): ?><details><summary><?= e(t('products.price_history')) ?></summary><div class="scroll"><table><tbody>
<?php foreach ($history as $h): ?><tr><td><?= e(date('d.m.Y', strtotime($h['entered_at']))) ?></td><td><?= e(number_format((float)$h['price'], 2, ',', '.')) ?></td><td class="muted"><?= e((string)$h['who']) ?></td></tr><?php endforeach; ?></tbody></table></div></details><?php endif; ?>
<form method="post" action="/products/<?= e($p['id']) ?>/stock-rules<?= e($bq) ?>"><?= csrf_field() ?>
<label for="minst"><?= e(t('products.stock_min')) ?></label><input id="minst" name="minimum_stock" type="text" inputmode="decimal" maxlength="14" value="<?= e($p['minimum_stock'] === null ? '' : (string)(float)$p['minimum_stock']) ?>">
<label for="stdq"><?= e(t('products.stock_std')) ?></label><input id="stdq" name="standard_quantity" type="text" inputmode="decimal" maxlength="14" value="<?= e($p['standard_quantity'] === null ? '' : (string)(float)$p['standard_quantity']) ?>">
<p class="muted"><?= e(t('products.stock_hint')) ?></p>
<button class="btn" type="submit"><?= e(t('products.save')) ?></button></form></section>
<?php endif; ?>

<form class="card" method="post" action="/products/<?= e($p['id']) ?>/aliases<?= e($bq) ?>"><?= csrf_field() ?>
<h2><?= e(t('products.aliases')) ?></h2><p class="muted"><?= e(t('products.aliases_hint')) ?></p>
<textarea name="aliases" rows="4" aria-label="<?= e(t('products.aliases')) ?>"><?= e(implode("\n", $p['aliases'])) ?></textarea>
<button class="btn" type="submit"><?= e(t('products.save')) ?></button></form>

<form class="card" method="post" action="/products/<?= e($p['id']) ?>/links<?= e($bq) ?>"><?= csrf_field() ?>
<h2><?= e(t('products.suppliers')) ?></h2><p class="muted"><?= e(t('products.suppliers_hint')) ?></p>
<div class="scroll"><table><thead><tr><th><?= e(t('products.primary')) ?></th><th><?= e(t('products.supplier')) ?></th><th><?= e(t('products.order_unit')) ?></th><th><?= e(t('products.units_per')) ?></th><th><?= e(t('products.supplier_sku')) ?></th><th><?= e(t('products.active')) ?></th></tr></thead><tbody>
<?php $unitOpts = function (string $cur) use ($units): string { $o = ''; foreach ($units as $u) { $o .= '<option value="' . e($u['id']) . '"' . ($u['id'] === $cur ? ' selected' : '') . '>' . e($u['symbol']) . '</option>'; } return $o; };
foreach ($p['links'] as $i => $l): ?>
<tr class="<?= $l['is_active'] ? '' : 'inactive' ?>"><td><input type="radio" name="preferred" value="k<?= $i ?>" aria-label="<?= e(t('products.primary')) ?>"<?= $l['is_preferred'] ? ' checked' : '' ?>><input type="hidden" name="links[<?= $i ?>][key]" value="k<?= $i ?>"><input type="hidden" name="links[<?= $i ?>][id]" value="<?= e($l['id']) ?>"></td>
<td><strong><?= e($l['supplier']) ?></strong></td><td><select name="links[<?= $i ?>][order_unit_id]"><?= $unitOpts($l['order_unit_id']) ?></select></td>
<td><input name="links[<?= $i ?>][units]" type="text" inputmode="decimal" size="6" value="<?= e((string)(float)$l['units_per_order_unit']) ?>"></td>
<td><input name="links[<?= $i ?>][sku]" type="text" maxlength="100" size="12" value="<?= e((string)$l['supplier_sku']) ?>"><input type="hidden" name="links[<?= $i ?>][name]" value="<?= e((string)$l['supplier_product_name']) ?>"></td>
<td><input type="checkbox" name="links[<?= $i ?>][active]" value="1"<?= $l['is_active'] ? ' checked' : '' ?> aria-label="<?= e(t('products.active')) ?>"></td></tr>
<?php endforeach; $n = count($p['links']); ?>
<tr><td><input type="radio" name="preferred" value="k<?= $n ?>" aria-label="<?= e(t('products.primary')) ?>"><input type="hidden" name="links[<?= $n ?>][key]" value="k<?= $n ?>"><input type="hidden" name="links[<?= $n ?>][id]" value=""></td>
<td><select name="links[<?= $n ?>][supplier_id]"><option value=""><?= e(t('products.add_supplier')) ?></option><?php foreach ($opt['suppliers'] as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></td>
<td><select name="links[<?= $n ?>][order_unit_id]"><?= $unitOpts((string)$p['base_unit_id']) ?></select></td><td><input name="links[<?= $n ?>][units]" type="text" inputmode="decimal" size="6" value="1"></td>
<td><input name="links[<?= $n ?>][sku]" type="text" maxlength="100" size="12"></td><td><input type="checkbox" name="links[<?= $n ?>][active]" value="1" checked aria-label="<?= e(t('products.active')) ?>"></td></tr>
</tbody></table></div>
<button class="btn" type="submit"><?= e(t('products.save')) ?></button></form>

<form class="card" method="post" action="/products/<?= e($p['id']) ?>/image<?= e($bq) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
<h2><?= e(t('products.image')) ?></h2>
<?php if ((string)$p['image_path'] !== ''): ?><p><img src="/media/product/<?= e($p['id']) ?>" alt="" width="96"></p><?php endif; ?>
<p class="muted"><?= e(t('products.image_hint')) ?></p>
<input name="image" type="file" accept="image/*" required> <button class="btn" type="submit"><?= e(t('products.image_save')) ?></button></form>
<?php endif; ?>
