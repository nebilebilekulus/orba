<div class="page-head"><div><div class="kicker"><?= e(t('nav.orders')) ?></div><h1><?= e(t('ordering.title')) ?></h1></div></div>
<?= page_intro('orders') ?>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php
$nItems = 0; $nNoSup = 0;
foreach ($w['groups'] as $g) { foreach ($g['products'] as $p) { $nItems += count($p['lines']); if (!$g['supplier']) { $nNoSup += count($p['lines']); } } }
?>
<?php if ($w['groups'] === [] && $w['held'] === []): ?><p class="muted"><?= e(t('ordering.empty')) ?></p><?php endif; ?>
<?php if ($w['groups'] !== [] || $w['held'] !== []): ?>
<div class="ostrip"><span><strong><?= $nItems ?></strong> <?= e(t('ordering.strip_items')) ?></span><span><strong><?= count($w['groups']) - ($nNoSup > 0 ? 1 : 0) ?></strong> <?= e(t('ordering.strip_suppliers')) ?></span>
<?php if ($nNoSup > 0): ?><span class="pill pill-soon"><?= e(t('ordering.strip_nosup', ['n' => $nNoSup])) ?></span><?php endif; ?>
<?php if ($w['held'] !== []): ?><span class="pill pill-missing"><?= e(t('ordering.strip_held', ['n' => count($w['held'])])) ?></span><?php endif; ?></div>
<?php if (count($locations) > 1): ?><nav class="chips" aria-label="<?= e(t('needs.location')) ?>"><a href="/orders"<?= $filter === '' ? ' aria-current="page"' : '' ?>><?= e(t('ordering.all_locations')) ?></a>
<?php foreach ($locations as $lo): ?><a href="/orders?location=<?= e($lo['id']) ?>"<?= $filter === $lo['id'] ? ' aria-current="page"' : '' ?>><?= e($lo['name']) ?></a><?php endforeach; ?></nav><?php endif; ?>
<?php endif; ?>
<?php foreach ($w['groups'] as $gi => $g): $sid = $g['supplier']['id'] ?? ''; $fid = 'f-' . $gi; $sp = $g['supplier']; ?>
<section class="card order-group">
<header class="sup-head"><h2><?= $sp ? e($sp['name']) : e(t('ordering.no_supplier')) ?><?= $sp ? ' <small class="muted">' . e(t('ordering.mode_' . $sp['mode'])) . '</small>' : '' ?></h2>
<?php if ($sp): $meta = [];
  if ($sp['order_days']) { $meta[] = t('ordering.meta_days', ['d' => implode(' ', array_map(static fn($d) => t('suppliers.day_' . $d), array_filter(explode(',', (string)$sp['order_days']))))]) . ($sp['order_cutoff'] ? ' ' . t('suppliers.until', ['t' => substr((string)$sp['order_cutoff'], 0, 5)]) : ''); }
  if ($sp['lead_min'] !== null || $sp['lead_max'] !== null) { $meta[] = t('ordering.meta_lead', ['n' => $sp['lead_min'] === $sp['lead_max'] || $sp['lead_max'] === null ? (string)$sp['lead_min'] : $sp['lead_min'] . '–' . $sp['lead_max']]); }
  if ($sp['min_order_value'] !== null) { $meta[] = t('ordering.meta_min', ['v' => number_format((float)$sp['min_order_value'], 0, ',', '.')]); }
  if ($sp['phone']) { $meta[] = $sp['phone']; }
  if ($sp['email']) { $meta[] = $sp['email']; } ?>
<?php if ($meta !== []): ?><p class="muted sup-meta"><?= e(implode(' · ', $meta)) ?></p><?php endif; endif; ?></header>
<?php if ($sp): ?>
<form id="<?= e($fid) ?>" method="post" action="/orders/place"><?= csrf_field() ?><input type="hidden" name="supplier_id" value="<?= e($sid) ?>"><button type="submit" disabled hidden aria-hidden="true" tabindex="-1"></button></form>
<?php $callMulti = false; foreach ($g['call'] as $c) { if (count($c['parts']) > 1) { $callMulti = true; } } ?>
<div class="callsum"><strong><?= e(t('ordering.call_title')) ?></strong>
<ul><?php foreach ($g['call'] as $c): ?><li><?= e($c['name']) ?> <?= e((string)(float)$c['total']) ?> <?= e($c['unit']) ?><?php if (count($c['parts']) > 1): ?> <span class="muted">= <?= e(implode(' + ', array_map(static fn($n, $q) => (float)$q . ' ' . $n, array_keys($c['parts']), $c['parts']))) ?></span><?php endif; ?></li><?php endforeach; ?></ul></div>
<p class="chan"><label for="ch-<?= e($fid) ?>"><?= e(t('ordering.channel')) ?></label>
<select id="ch-<?= e($fid) ?>" form="<?= e($fid) ?>" name="channel"><?php foreach ($channels as $ch): ?><option value="<?= e($ch) ?>"<?= ($sp['channel'] ?? 'phone') === $ch || ($ch === 'phone' && !in_array($sp['channel'], $channels, true)) ? ' selected' : '' ?>><?= e(t('po.channel_' . $ch)) ?></option><?php endforeach; ?></select></p>
<?php endif; ?>
<?php foreach ($g['locations'] as $loc): ?>
<div class="oloc"><div class="oloc-head"><h3><?= e($loc['name']) ?> <small class="muted"><?= e(t('ordering.n_items', ['n' => count($loc['lines'])])) ?></small></h3>
<?php if ($sp): ?><button class="btn" type="submit" form="<?= e($fid) ?>" name="only" value="<?= e($loc['id']) ?>"><?= e(t('ordering.order_loc', ['loc' => $loc['name']])) ?></button><?php endif; ?></div>
<ul class="olist"><?php foreach ($loc['lines'] as $l) { include __DIR__ . '/_line.php'; } ?></ul></div>
<?php endforeach; ?>
<?php if ($sp && count($g['locations']) > 1): ?>
<details class="card-sub"><summary><?= e(t('ordering.one_place')) ?></summary>
<p class="muted"><?= e(t('ordering.one_place_hint')) ?></p>
<label><?= e(t('ordering.deliver_to')) ?> <select form="<?= e($fid) ?>" name="delivery_location_id"><option value=""></option><?php foreach ($g['locations'] as $loc): ?><option value="<?= e($loc['id']) ?>"><?= e($loc['name']) ?></option><?php endforeach; ?></select></label>
<button class="btn secondary" type="submit" form="<?= e($fid) ?>" name="all" value="1"><?= e(t('ordering.order_all')) ?></button></details>
<?php endif; ?>
<?php if (!$sp): ?>
<form id="<?= e($fid) ?>" method="post" action="/orders/supplier" class="assign"><?= csrf_field() ?>
<label for="sup-<?= e($fid) ?>"><?= e(t('ordering.choose')) ?></label>
<select id="sup-<?= e($fid) ?>" name="supplier_id" required><option value=""></option><?php foreach ($suppliers as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select>
<label class="check"><input type="checkbox" name="create_link" value="1"> <?= e(t('ordering.create_link')) ?></label>
<button class="btn" type="submit"><?= e(t('ordering.assign')) ?></button></form><?php endif; ?>
</section>
<?php endforeach; ?>
<?php if ($w['held'] !== []): ?><section class="card"><h2><?= e(t('ordering.held')) ?></h2><ul class="olist"><?php foreach ($w['held'] as $h): ?>
<li class="oline"><div class="oline-main"><div class="oline-name"><strong><?= e($h['product']) ?></strong> <small class="muted"><?= e($h['location']) ?> · <?= e(t('hold.' . $h['hold_reason_code'])) ?></small><?= $h['hold_note'] ? '<small>' . e($h['hold_note']) . '</small>' : '' ?></div>
<div class="oline-qty"><form method="post" action="/orders/hold" class="inline"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= e($h['item_id']) ?>"><input type="hidden" name="reason" value=""><button class="btn secondary" type="submit"><?= e(t('ordering.release')) ?></button></form></div></div></li>
<?php endforeach; ?></ul></section><?php endif; ?>
<script src="<?= e(asset('more.js')) ?>" defer></script><script src="<?= e(asset('ordering.js')) ?>" defer></script>
