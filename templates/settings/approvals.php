<?php $cur = $rule ? $rule['approver_type'] . ':' . $rule['approver_id'] : ''; ?>
<div class="page-head"><div><div class="kicker"><?= e(t('nav.settings')) ?></div><h1><?= e(t('approvals.settings_title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<p class="muted"><?= e(t('approvals.settings_hint')) ?></p>
<form class="card" method="post" action="/settings/approvals"><?= csrf_field() ?>
<label class="check"><input type="checkbox" name="enabled" value="1"<?= $rule && $rule['is_enabled'] ? ' checked' : '' ?>> <?= e(t('approvals.enabled')) ?></label>
<label for="thr"><?= e(t('approvals.threshold')) ?></label><input id="thr" name="threshold" type="text" inputmode="decimal" maxlength="14" value="<?= e($rule && $rule['threshold'] !== null ? $rule['threshold'] : '') ?>">
<p class="muted"><?= e(t('approvals.threshold_hint')) ?></p>
<label for="appr"><?= e(t('approvals.approver')) ?></label><select id="appr" name="approver"><option value=""></option>
<optgroup label="<?= e(t('approvals.person')) ?>"><?php foreach ($people as $p): ?><option value="membership:<?= e($p['id']) ?>"<?= $cur === 'membership:' . $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></optgroup>
<optgroup label="<?= e(t('approvals.role')) ?>"><?php foreach ($roles as $r): ?><option value="role:<?= e($r['id']) ?>"<?= $cur === 'role:' . $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></optgroup></select>
<p class="muted"><?= e(t('approvals.unpriced', ['n' => $unpriced])) ?> <a href="/products"><?= e(t('nav.products')) ?></a></p>
<button class="btn" type="submit"><?= e(t('settings.save')) ?></button></form>
