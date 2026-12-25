<div class="page-head"><div><div class="kicker"><?= e(t('nav.catalog')) ?></div><h1><?= e(t('quick.title')) ?></h1></div></div>
<div class="card quick" data-min="2" data-endpoint="/catalog/search" data-empty="<?= e(t('quick.none')) ?>">
<label for="quick-q"><?= e(t('quick.label')) ?></label>
<input id="quick-q" type="text" inputmode="search" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="<?= e(t('quick.placeholder')) ?>" aria-controls="quick-results">
<ul id="quick-results" class="quick-results" role="listbox" aria-live="polite"></ul>
</div>
<script src="<?= e(asset('quick.js')) ?>" defer></script>
