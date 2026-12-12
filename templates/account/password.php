<div class="page-head"><div><h1><?= e(t('account.change_password')) ?></h1></div></div>
<?php if ($forced): ?><p class="alert warn" role="status"><?= e(t('account.forced')) ?></p><?php endif; ?>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<form class="card" method="post" action="/account/password"><?= csrf_field() ?>
<label for="current"><?= e(t('account.pw_current')) ?></label><input id="current" name="current" type="password" required autocomplete="current-password">
<label for="new"><?= e(t('account.pw_new')) ?></label><input id="new" name="new" type="password" required autocomplete="new-password">
<label for="confirm"><?= e(t('account.pw_confirm')) ?></label><input id="confirm" name="confirm" type="password" required autocomplete="new-password">
<?php $pol = \Orba\Core\PasswordPolicy::get(\Orba\Core\Db::pdo(), (string)(\Orba\Core\Auth::user()['organization_id'] ?? '')); ?>
<p class="muted"><?= e(t('account.pw_rules', ['n' => $pol['minimum_length']])) ?><?php foreach (['upper' => 'require_uppercase', 'lower' => 'require_lowercase', 'number' => 'require_number', 'symbol' => 'require_symbol'] as $k => $f) { if ($pol[$f]) { echo ' ' . e(t('account.pw_' . $k)); } } ?></p>
<button class="btn" type="submit"><?= e(t('account.pw_submit')) ?></button></form>
