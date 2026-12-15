<div class="page-head"><div><div class="kicker"><a href="/suppliers"><?= e(t('suppliers.title')) ?></a></div><h1><?= e($s['name']) ?></h1></div></div>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<form class="card" method="post" action="/suppliers/<?= e($s['id']) ?>"><?= csrf_field() ?>
<label><?= e(t('suppliers.name')) ?> <input name="name" type="text" maxlength="190" required value="<?= e($s['name']) ?>"></label>
<label>PIB <input name="pib" type="text" inputmode="numeric" maxlength="9" value="<?= e((string)$s['pib']) ?>"></label>
<label><?= e(t('suppliers.mode')) ?> <select name="mode"><option value="delivery"<?= $s['fulfilment_mode'] === 'delivery' ? ' selected' : '' ?>><?= e(t('ordering.mode_delivery')) ?></option><option value="pickup"<?= $s['fulfilment_mode'] === 'pickup' ? ' selected' : '' ?>><?= e(t('ordering.mode_pickup')) ?></option></select></label>
<?php require __DIR__ . '/_details.php'; ?>
<label class="check"><input type="checkbox" name="active" value="1"<?= $s['is_active'] ? ' checked' : '' ?>> <?= e(t('suppliers.active')) ?></label>
<button class="btn" type="submit"><?= e(t('suppliers.save')) ?></button></form>
