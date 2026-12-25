<div class="page-head no-print"><div><div class="kicker"><?= e(t('nav.orders')) ?></div><h1><?= e(t('shopping.title')) ?></h1></div>
<div class="actions"><button type="button" class="btn secondary" data-print><?= e(t('shopping.print')) ?></button> <button type="button" class="btn secondary" data-share hidden><?= e(t('shopping.share')) ?></button> <button type="button" class="btn secondary" data-copy><?= e(t('shopping.copy')) ?></button></div></div>
<?= page_intro('shopping') ?>
<h1 class="print-only"><?= e(t('shopping.title')) ?> · <?= e(date('d.m.Y')) ?></h1>
<p class="muted no-print"><?= e(t('shopping.hint')) ?></p>
<p class="alert ok no-print" data-copied hidden><?= e(t('shopping.copied')) ?></p>
<?php if ($l['ordered'] === [] && $l['waiting'] === []): ?><p class="muted"><?= e(t('shopping.empty')) ?></p><?php endif; ?>
<div data-lists data-heading="<?= e(t('shopping.title')) ?>">
<?php foreach ($l['ordered'] as $po): ?>
<section class="card shop-group" data-supplier="<?= e($po['supplier']) ?>"><h2><?= e($po['supplier']) ?> <small class="muted"><?= e($po['order_number']) ?><?= $po['locations'] ? ' · ' . e(implode(', ', array_column($po['locations'], 'name'))) : '' ?></small></h2>
<ul class="shop-list"><?php foreach ($po['lines'] as $ln): ?>
<li><label><input type="checkbox" data-key="<?= e($ln['id']) ?>" data-text="<?= e($ln['product'] . ' — ' . $ln['remaining'] . ' ' . $ln['unit']) ?>"> <span><strong><?= e($ln['product']) ?></strong> <span class="shop-qty"><?= e($ln['remaining']) ?> <?= e($ln['unit']) ?></span><?= $ln['resale'] ? ' <small class="muted">' . e(t('shopping.resale')) . '</small>' : '' ?></span></label></li>
<?php endforeach; ?></ul>
<p class="no-print"><a class="btn" href="/receiving"><?= e(t('shopping.go_receive')) ?></a></p></section>
<?php endforeach; ?>
</div>
<?php if ($l['waiting'] !== []): ?><section class="card no-print"><h2><?= e(t('shopping.waiting')) ?></h2><p class="muted"><?= e(t('shopping.waiting_hint')) ?> <a href="/orders"><?= e(t('nav.orders')) ?></a></p>
<?php foreach ($l['waiting'] as $g): ?><h3><?= e($g['supplier']['name']) ?></h3><ul><?php foreach ($g['products'] as $p): ?><li><?= e($p['name']) ?><?= $p['total'] > 0 ? ' <span class="muted">' . e((string)$p['total']) . ' ' . e($p['unit']) . '</span>' : '' ?></li><?php endforeach; ?></ul><?php endforeach; ?></section><?php endif; ?>
<script src="<?= e(asset('shopping.js')) ?>" defer></script>
