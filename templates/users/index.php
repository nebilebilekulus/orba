<div class="page-head"><div><div class="kicker"><?= e(t('nav.admin')) ?></div><h1><?= e(t('users.title')) ?></h1></div></div>
<div class="card"><div class="scroll"><table>
<thead><tr><th><?= e(t('users.name')) ?></th><th><?= e(t('users.roles')) ?></th><th><?= e(t('users.locations')) ?></th><th><?= e(t('users.last_login')) ?></th><th><?= e(t('users.status')) ?></th></tr></thead><tbody>
<?php foreach ($users as $u): ?>
<tr class="<?= (int)$u['is_active'] ? '' : 'inactive' ?>">
<td><strong><?= e($u['full_name']) ?></strong><br><span class="muted"><?= e($u['email']) ?><?= $u['email_verified_at'] ? '' : ' · ' . e(t('users.unverified')) ?></span></td>
<td><?= e($u['roles'] ?? '') ?></td>
<td><?= $u['location_access_scope'] === 'all' ? '<span class="text-warn">' . e(t('users.all_locations')) . '</span>' : (int)$u['locations'] ?></td>
<td><?= $u['last_login_at'] ? e($u['last_login_at']) : '<span class="text-warn">' . e(t('users.never')) . '</span>' ?></td>
<td><?= (int)$u['is_active'] ? e(t('users.active')) : e(t('users.inactive')) ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
