<div class="page-head"><div><div class="kicker"><?= e(t('nav.admin')) ?></div><h1><?= e(t('users.title')) ?></h1></div>
<a class="btn" href="/users/new"><?= e(t('users.new')) ?></a></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="card filters" method="get" action="/users">
<div><label for="q"><?= e(t('users.search')) ?></label><input id="q" name="q" type="text" value="<?= e($filter['q']) ?>"></div>
<div><label for="status"><?= e(t('users.status')) ?></label><select id="status" name="status">
<?php foreach (['' => 'users.f_all', 'active' => 'users.active', 'inactive' => 'users.inactive', 'never' => 'users.f_never'] as $v => $k): ?><option value="<?= e((string)$v) ?>"<?= $filter['status'] === (string)$v ? ' selected' : '' ?>><?= e(t($k)) ?></option><?php endforeach; ?></select></div>
<div><label for="role"><?= e(t('users.roles')) ?></label><select id="role" name="role"><option value=""><?= e(t('users.f_all')) ?></option>
<?php foreach ($roles as $r): ?><option value="<?= e($r['code']) ?>"<?= $filter['role'] === $r['code'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
<div><label for="location"><?= e(t('users.locations')) ?></label><select id="location" name="location"><option value=""><?= e(t('users.f_all')) ?></option>
<?php foreach ($locations as $l): ?><option value="<?= e($l['id']) ?>"<?= $filter['location'] === $l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></div>
<div><button class="btn" type="submit"><?= e(t('users.filter')) ?></button></div>
</form>
<p class="muted"><?= e(t('users.count', ['n' => count($users)])) ?></p>
<div class="card"><div class="scroll"><table>
<thead><tr><th><?= e(t('users.name')) ?></th><th><?= e(t('users.roles')) ?></th><th><?= e(t('users.locations')) ?></th><th><?= e(t('users.last_login')) ?></th><th><?= e(t('users.status')) ?></th></tr></thead><tbody>
<?php foreach ($users as $u): ?>
<tr class="<?= (int)$u['is_active'] ? '' : 'inactive' ?>">
<td><a href="/users/<?= e($u['id']) ?>"><strong><?= e($u['full_name']) ?></strong></a><br><span class="muted"><?= e($u['email']) ?><?= $u['email_verified_at'] ? '' : ' · ' . e(t('users.unverified')) ?></span></td>
<td><?= e($u['roles'] ?? '') ?></td>
<td><?= $u['location_access_scope'] === 'all' ? '<span class="text-warn">' . e(t('users.all_locations')) . '</span>' : (int)$u['locations'] ?></td>
<td><?= $u['last_login_at'] ? e($u['last_login_at']) : '<span class="text-warn">' . e(t('users.never')) . '</span>' ?></td>
<td><?= (int)$u['is_active'] ? e(t('users.active')) : e(t('users.inactive')) ?><?= (int)$u['must_change_password'] ? '<br><span class="muted">' . e(t('users.temp_password')) . '</span>' : '' ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
