<div class="page-head no-print"><div><div class="kicker"><?= e(t('nav.orders')) ?></div><h1><?= e(t('po.title', ['number' => $po['order_number']])) ?></h1></div>
<div class="actions"><button type="button" class="btn secondary" data-print><?= e(t('shopping.print')) ?></button> <button type="button" class="btn secondary" data-share hidden><?= e(t('shopping.share')) ?></button> <button type="button" class="btn secondary" data-copy><?= e(t('shopping.copy')) ?></button></div></div>
<?= page_intro('order') ?>
<?php if ($done): ?><p class="alert ok no-print" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad no-print" role="alert"><?= e($error) ?></p><?php endif; ?>
<p class="alert ok no-print" data-copied hidden><?= e(t('shopping.copied')) ?></p>
<section class="card" data-order data-heading="<?= e($po['order_number']) ?>">
<p class="muted no-print"><?= e($po['supplier']) ?> · <?= e($po['location'] ?? t('po.no_location')) ?><?= $po['delivery_location'] ? ' → ' . e(t('po.delivered_to', ['loc' => $po['delivery_location']])) : '' ?> · <?= e($po['channel'] ? t('po.channel_' . $po['channel']) : '–') ?></p>
<pre class="po-text" data-text><?= e($text) ?></pre>
</section>
<section class="card no-print"><h2><?= e(t('po.send_title')) ?></h2>
<?php if (trim((string)$po['supplier_email']) !== ''): ?>
<p><?= e(t('po.send_hint', ['mail' => $po['supplier_email']])) ?></p>
<?php if ($po['emailed_at']): ?><p class="muted"><?= e(t('po.emailed', ['when' => date('d.m. H:i', strtotime((string)$po['emailed_at'])), 'to' => (string)$po['emailed_to']])) ?></p><?php endif; ?>
<form method="post" action="/orders/<?= e($po['id']) ?>/email"><?= csrf_field() ?><button class="btn" type="submit"><?= e(t($po['emailed_at'] ? 'po.send_again' : 'po.send')) ?></button></form>
<?php else: ?><p class="muted"><?= e(t('po.no_email')) ?></p><?php endif; ?></section>
<p class="no-print"><a class="btn secondary" href="/orders"><?= e(t('po.back')) ?></a> <a class="btn secondary" href="/receiving"><?= e(t('nav.receiving')) ?></a></p>
<script src="<?= e(asset('order-doc.js')) ?>" defer></script>
