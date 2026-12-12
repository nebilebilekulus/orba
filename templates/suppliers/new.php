<div class="page-head"><div><div class="kicker"><a href="/suppliers"><?= e(t('suppliers.title')) ?></a></div><h1><?= e(t('suppliers.new')) ?></h1></div></div>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<form class="card" method="post" action="/suppliers/new"><?= csrf_field() ?>
<label><?= e(t('suppliers.name')) ?> <input name="name" type="text" maxlength="190" required value="<?= e($s['name']) ?>"></label>
<label>PIB <input name="pib" type="text" inputmode="numeric" maxlength="9" value="<?= e((string)$s['pib']) ?>"></label>
<label><?= e(t('suppliers.mode')) ?> <select name="mode"><option value="delivery"<?= $s['fulfilment_mode'] === 'delivery' ? ' selected' : '' ?>><?= e(t('ordering.mode_delivery')) ?></option><option value="pickup"<?= $s['fulfilment_mode'] === 'pickup' ? ' selected' : '' ?>><?= e(t('ordering.mode_pickup')) ?></option></select></label>
<label><?= e(t('suppliers.phone')) ?> <input name="phone" type="tel" maxlength="80" value="<?= e((string)$s['phone']) ?>"></label>
<label>E-mail <input name="email" type="email" maxlength="190" value="<?= e((string)$s['email']) ?>"></label>
<p class="muted"><?= e(t('suppliers.new_hint')) ?></p>
<button class="btn" type="submit"><?= e(t('suppliers.create')) ?></button></form>
