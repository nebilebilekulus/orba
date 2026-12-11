<div class="page-head"><div><div class="kicker"><?= e(t('nav.admin')) ?></div><h1><?= e(t('roles.title')) ?></h1></div>
<a class="btn" href="/roles/new"><?= e(t('roles.new')) ?></a></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<p class="muted"><?= e(t('roles.hint_effect')) ?> <?= e(t('roles.hint_assign')) ?></p>
<div class="card"><div class="scroll"><table>
<thead><tr><th><?= e(t('roles.name')) ?></th><th><?= e(t('roles.code')) ?></th><th><?= e(t('roles.type')) ?></th><th><?= e(t('roles.members')) ?></th><th><?= e(t('roles.perms')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($roles as $r): ?>
<tr><td><a href="/roles/<?= e($r['id']) ?>"><strong><?= e($r['name']) ?></strong></a></td><td><code><?= e($r['code']) ?></code></td>
<td><?= e(t($r['is_system'] ? 'roles.type_system' : 'roles.type_own')) ?></td><td><?= (int)$r['members'] ?></td><td><?= (int)$r['perms'] ?></td>
<td><a href="/roles/<?= e($r['id']) ?>/catalog"><?= e(t($r['restricted'] ? 'roles.catalog_restricted' : 'roles.catalog_link')) ?></a> · <a href="/roles/new?copy=<?= e($r['id']) ?>"><?= e(t('roles.copy')) ?></a></td></tr>
<?php endforeach; ?></tbody></table></div></div>
