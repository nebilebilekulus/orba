<div class="page-head"><div><h1><?= e(t('account.change_password')) ?></h1></div></div>
<?php if ($forced): ?><p class="alert warn" role="status"><?= e(t('account.forced')) ?></p><?php endif; ?>
<?php foreach ($errors as $k): ?><p class="alert bad" role="alert"><?= e(t_err($k)) ?></p><?php endforeach; ?>
<form class="card" method="post" action="/account/password"><?= csrf_field() ?>
<label for="current"><?= e(t('account.pw_current')) ?></label><input id="current" name="current" type="password" required autocomplete="current-password">
<label for="new"><?= e(t('account.pw_new')) ?></label><input id="new" name="new" type="password" required autocomplete="new-password">
<label for="confirm"><?= e(t('account.pw_confirm')) ?></label><input id="confirm" name="confirm" type="password" required autocomplete="new-password">
<p class="muted"><?= e(t('account.pw_rules', ['n' => \Orba\Core\PasswordPolicy::FLOOR])) ?></p>
<button class="btn" type="submit"><?= e(t('account.pw_submit')) ?></button></form>
