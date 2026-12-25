<?php $qty = $mode === 'quantity'; ?>
<div class="page-head"><div><div class="kicker"><a href="/needs"><?= e(t('needs.title')) ?></a></div><h1><?= e(t('needs.new')) ?></h1></div></div>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<?php if ($locations === []): ?><p class="alert bad"><?= e(t('needs.error_location')) ?></p><?php else: ?>
<form class="card need-form" method="post" action="/needs" data-mode="<?= e($mode) ?>"><?= csrf_field() ?>
<?php if (count($locations) > 1): ?>
<label for="loc"><?= e(t('needs.location')) ?></label><select id="loc" name="location_id" onchange="location.search='?location='+encodeURIComponent(this.value)">
<?php foreach ($locations as $l): ?><option value="<?= e($l['id']) ?>"<?= $l['id'] === $location ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select>
<?php else: ?><input type="hidden" name="location_id" value="<?= e($location) ?>"><p class="muted"><?= e($locations[0]['name']) ?></p><?php endif; ?>
<p class="muted"><?= e(t($qty ? 'needs.mode_quantity_hint' : 'needs.mode_simple_hint')) ?></p>
<div class="quick" data-min="2" data-endpoint="/catalog/search" data-empty="<?= e(t('quick.none')) ?>">
<label for="quick-q"><?= e(t('needs.search_label')) ?></label>
<input id="quick-q" type="text" inputmode="search" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="<?= e(t('quick.placeholder')) ?>" aria-controls="quick-results">
<ul id="quick-results" class="quick-results" role="listbox" aria-live="polite"></ul></div>
<h2 class="basket-title"><?= e(t('needs.basket')) ?></h2>
<p class="muted basket-empty"><?= e(t('needs.basket_empty')) ?></p>
<ul class="basket" id="basket" data-qty-label="<?= e(t($qty ? 'needs.qty' : 'needs.qty_optional')) ?>" data-qty-warn="<?= e(t('needs.qty_warn')) ?>" data-level-low="<?= e(t('needs.level_low')) ?>" data-level-out="<?= e(t('needs.level_out')) ?>" data-qty-ph="<?= e(t('needs.qty_placeholder')) ?>" data-remove="<?= e(t('needs.remove')) ?>" data-required="<?= $qty ? '1' : '0' ?>"></ul>
<button class="btn" type="submit"><?= e(t('needs.send')) ?></button>
</form>
<script src="<?= e(asset('quick.js')) ?>" defer></script><script src="<?= e(asset('needs.js')) ?>" defer></script>
<?php endif; ?>
