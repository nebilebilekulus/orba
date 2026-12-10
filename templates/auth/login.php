<div class="card"><h1><?= e(t('auth.title')) ?></h1>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="/login"><?= csrf_field() ?>
<label for="email"><?= e(t('auth.email')) ?></label><input id="email" name="email" type="email" required autocomplete="username">
<label for="password"><?= e(t('auth.password')) ?></label><input id="password" name="password" type="password" required autocomplete="current-password">
<button class="btn" type="submit"><?= e(t('auth.submit')) ?></button></form></div>
