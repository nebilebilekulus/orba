<div class="page-head"><div><div class="kicker"><?= e(t('nav.system')) ?></div><h1><?= e(t('chain.reset_title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<div class="card"><p><?= e(t('chain.reset_intro')) ?></p>
<table><tbody><?php foreach ($preview as $name => $n): ?><tr><td><code><?= e($name) ?></code></td><td><strong><?= (int)$n ?></strong></td></tr><?php endforeach; ?></tbody></table>
<?php if ($blocked): ?><p class="alert bad"><?= e(t('chain.reset_blocked')) ?></p>
<?php elseif (array_sum($preview) === 0): ?><p class="muted"><?= e(t('chain.reset_nothing')) ?></p>
<?php else: ?><form method="post" action="/system/reset-needs"><?= csrf_field() ?>
<label class="check"><input type="checkbox" name="confirm_backup" value="1"> <?= e(t('chain.backup_confirm')) ?></label>
<label for="confirm_word"><?= e(t('chain.reset_word')) ?></label><input id="confirm_word" name="confirm_word" type="text" autocomplete="off">
<button class="btn" type="submit"><?= e(t('chain.reset_run')) ?></button></form><?php endif; ?></div>
<p><a href="/system/import"><?= e(t('import.title')) ?></a></p>
