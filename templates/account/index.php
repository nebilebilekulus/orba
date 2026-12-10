<div class="page-head"><div><div class="kicker"><?= e($row['email']) ?></div><h1><?= e(t('account.title')) ?></h1></div><a class="btn secondary" href="/account/password"><?= e(t('account.change_password')) ?></a></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<form class="card" method="post" action="/account"><?= csrf_field() ?>
<p><strong><?= e($row['full_name']) ?></strong></p>
<div class="grid2">
<div><label for="phone"><?= e(t('users.f_phone')) ?></label><input id="phone" name="phone" type="tel" maxlength="40" value="<?= e((string)($row['phone'] ?? '')) ?>"></div>
<div><label for="language"><?= e(t('users.f_language')) ?></label><select id="language" name="language">
<?php foreach ($locales as $l): ?><option value="<?= e($l) ?>"<?= ($row['language_preference'] ?? 'sr-Latn') === $l ? ' selected' : '' ?>><?= e(t('users.lang_' . $l)) ?></option><?php endforeach; ?></select></div></div>
<h2><?= e(t('account.notifications')) ?></h2>
<div class="scroll"><table><thead><tr><th><?= e(t('account.event')) ?></th><th><?= e(t('account.ch_email')) ?></th><th><?= e(t('account.ch_telegram')) ?></th><th><?= e(t('account.ch_push')) ?></th></tr></thead><tbody>
<?php foreach ($events as $ev): ?><tr><td><?= e(t('notify.event_' . $ev)) ?></td>
<td><input type="checkbox" name="prefs[<?= e($ev) ?>][email]" value="1" aria-label="<?= e(t('account.ch_email')) ?>"<?= in_array('email', $prefs[$ev], true) ? ' checked' : '' ?>></td>
<td><input type="checkbox" disabled aria-label="<?= e(t('account.ch_telegram')) ?>"> <span class="muted"><?= e(t('account.soon')) ?></span></td>
<td><input type="checkbox" disabled aria-label="<?= e(t('account.ch_push')) ?>"> <span class="muted"><?= e(t('account.soon')) ?></span></td></tr><?php endforeach; ?></tbody></table></div>
<button class="btn" type="submit"><?= e(t('users.save')) ?></button></form>
