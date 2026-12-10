<div class="page-head"><div><div class="kicker"><?= e(t('nav.system')) ?></div><h1><?= e(t('mail.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<div class="card">
<p><?= e(t('mail.intro', ['to' => $to])) ?></p>
<p><?= e(t($configured ? 'mail.configured' : 'mail.not_configured')) ?></p>
<form method="post" action="/system/mail"><?= csrf_field() ?>
<button class="btn" type="submit"><?= e(t('mail.send')) ?></button></form>
</div>
