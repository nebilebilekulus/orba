<?php
/** Optional supplier details, shared by the new and edit forms. Expects $s (row or re-posted values). */
$days = is_array($s['order_days'] ?? null) ? array_map('intval', $s['order_days']) : array_map('intval', array_filter(explode(',', (string)($s['order_days'] ?? ''))));
$cut = substr((string)($s['order_cutoff'] ?? ''), 0, 5);
$ch = (string)($s['order_channel'] ?? '');
?>
<h2><?= e(t('suppliers.sec_contact')) ?></h2>
<label><?= e(t('suppliers.contact')) ?> <input name="contact_name" type="text" maxlength="190" value="<?= e((string)($s['contact_name'] ?? '')) ?>"></label>
<label><?= e(t('suppliers.phone')) ?> <input name="phone" type="tel" maxlength="80" value="<?= e((string)($s['phone'] ?? '')) ?>"></label>
<label>E-mail <input name="email" type="email" maxlength="190" value="<?= e((string)($s['email'] ?? '')) ?>"></label>
<label><?= e(t('suppliers.address')) ?> <input name="address" type="text" maxlength="255" value="<?= e((string)($s['address'] ?? '')) ?>"></label>
<label><?= e(t('suppliers.reg')) ?> <input name="registration_number" type="text" inputmode="numeric" maxlength="8" value="<?= e((string)($s['registration_number'] ?? '')) ?>"></label>
<h2><?= e(t('suppliers.sec_ordering')) ?></h2>
<fieldset class="days"><legend><?= e(t('suppliers.order_days')) ?></legend>
<?php for ($d = 1; $d <= 7; $d++): ?><label class="check"><input type="checkbox" name="order_days[]" value="<?= $d ?>"<?= in_array($d, $days, true) ? ' checked' : '' ?>> <?= e(t('suppliers.day_' . $d)) ?></label> <?php endfor; ?>
</fieldset>
<label><?= e(t('suppliers.cutoff')) ?> <input name="order_cutoff" type="time" value="<?= e($cut) ?>"></label>
<label><?= e(t('suppliers.lead_min')) ?> <input name="lead_days_min" type="text" inputmode="numeric" size="3" maxlength="2" value="<?= e((string)($s['lead_days_min'] ?? '')) ?>"></label>
<label><?= e(t('suppliers.lead_max')) ?> <input name="lead_days_max" type="text" inputmode="numeric" size="3" maxlength="2" value="<?= e((string)($s['lead_days_max'] ?? '')) ?>"></label>
<label><?= e(t('suppliers.min_value')) ?> <input name="min_order_value" type="text" inputmode="decimal" maxlength="14" value="<?= e((string)($s['min_order_value'] ?? '')) ?>"></label>
<label><?= e(t('suppliers.channel')) ?> <select name="order_channel"><option value=""></option><?php foreach (\Orba\Infra\SupplierAdmin::CHANNELS as $c): ?><option value="<?= e($c) ?>"<?= $ch === $c ? ' selected' : '' ?>><?= e(t('suppliers.channel_' . $c)) ?></option><?php endforeach; ?></select></label>
<label><?= e(t('suppliers.payment_terms')) ?> <input name="payment_terms" type="text" maxlength="255" value="<?= e((string)($s['payment_terms'] ?? '')) ?>"></label>
<label><?= e(t('suppliers.notes')) ?> <textarea name="notes" rows="3" maxlength="2000"><?= e((string)($s['notes'] ?? '')) ?></textarea></label>
<p class="muted"><?= e(t('suppliers.details_hint')) ?></p>
