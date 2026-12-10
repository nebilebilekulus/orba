<div class="page-head"><div><div class="kicker"><?= e(t('nav.system')) ?></div><h1><?= e(t('system.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<div class="card"><table><thead><tr><th><?= e(t('system.file')) ?></th><th><?= e(t('system.state')) ?></th></tr></thead><tbody>
<?php $pending = 0; foreach ($status as $s): if ($s['status'] !== 'applied') { $pending++; } ?>
<tr><td><code><?= e($s['name']) ?></code></td><td><?= e(t('system.state_' . $s['status'])) ?></td></tr>
<?php endforeach; ?></tbody></table>
<?php if ($pending): ?><form method="post" action="/system/migrations"><?= csrf_field() ?>
<p class="alert warn"><?= e(t('system.backup_warning')) ?></p>
<label class="check"><input type="checkbox" name="confirm_backup" value="1"> <?= e(t('system.backup_confirm')) ?></label>
<button class="btn" type="submit"><?= e(t('system.run')) ?></button></form><?php endif; ?></div>
