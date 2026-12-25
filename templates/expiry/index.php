<?php
$q = static fn(array $f): string => implode('', array_map(static fn($k) => '<input type="hidden" name="back_' . $k . '" value="' . e((string)$f[$k]) . '">', ['location', 'category', 'status']));
$statuses = ['missing', 'expired', 'soon', 'ok'];
?>
<div class="page-head"><div><div class="kicker"><?= e(t('nav.group_work')) ?></div><h1><?= e(t('expiry.title')) ?></h1></div></div>
<?= page_intro('expiry') ?>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="filters" method="get" action="/expiry">
<?php if (count($locations) > 1): ?><label><?= e(t('expiry.location')) ?> <select name="location"><option value=""><?= e(t('expiry.all')) ?></option><?php foreach ($locations as $l): ?><option value="<?= e($l['id']) ?>"<?= $f['location'] === $l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<label><?= e(t('expiry.group')) ?> <select name="category"><option value=""><?= e(t('expiry.all')) ?></option><?php foreach ($categories as $c): ?><option value="<?= e($c['id']) ?>"<?= $f['category'] === $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
<label><?= e(t('expiry.status')) ?> <select name="status"><option value=""><?= e(t('expiry.all')) ?></option><?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>"<?= $f['status'] === $s ? ' selected' : '' ?>><?= e(t('expiry.st_' . $s)) ?></option><?php endforeach; ?></select></label>
<button class="btn secondary" type="submit"><?= e(t('expiry.filter')) ?></button></form>
<?php if ($batches === []): ?><p class="muted"><?= e(t('expiry.empty')) ?></p><?php else: ?>
<div class="card"><div class="scroll"><table class="stack expiry"><thead><tr><th><?= e(t('expiry.product')) ?></th><th><?= e(t('expiry.location')) ?></th><th><?= e(t('expiry.left')) ?></th><th><?= e(t('expiry.date')) ?></th><th><?= e(t('expiry.status')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($batches as $b): $rem = (string)round((float)$b['remaining'], 4); ?>
<tr class="exp-<?= e($b['status']) ?>"><td><strong><?= e($b['product']) ?></strong><?= $b['category'] !== '' ? ' <small class="muted">' . e($b['category']) . '</small>' : '' ?></td>
<td data-label="<?= e(t('expiry.location')) ?>"><?= e($b['location']) ?></td>
<td data-label="<?= e(t('expiry.left')) ?>"><?= e($rem) ?> <?= e($b['unit']) ?></td>
<td data-label="<?= e(t('expiry.date')) ?>"><?= $b['expires_on'] === null ? '<span class="muted">' . e(t('expiry.no_date')) . '</span>' : e(date('d.m.Y', strtotime($b['expires_on']))) ?></td>
<td data-label="<?= e(t('expiry.status')) ?>"><span class="pill pill-<?= e($b['status']) ?>"><?php
    if ($b['status'] === 'missing') { echo e(t('expiry.st_missing')); }
    elseif ($b['status'] === 'expired') { echo e(t('expiry.expired_days', ['n' => abs((int)$b['days_left'])])); }
    elseif ((int)$b['days_left'] === 0) { echo e(t('expiry.today')); }
    else { echo e(t('expiry.in_days', ['n' => (int)$b['days_left']])); } ?></span></td>
<td class="actions"><details class="inline"><summary class="btn secondary"><?= e(t('expiry.actions')) ?></summary>
<form method="post" action="/expiry/<?= e($b['id']) ?>/date"><?= csrf_field() ?><?= $q($f) ?>
<label><?= e(t('expiry.set_date')) ?> <input type="date" name="expires_on" required value="<?= e((string)$b['expires_on']) ?>"></label>
<label><?= e(t('expiry.note')) ?> <input type="text" name="note" maxlength="500"></label>
<button class="btn secondary" type="submit"><?= e(t('expiry.save_date')) ?></button></form>
<form method="post" action="/expiry/<?= e($b['id']) ?>/close"><?= csrf_field() ?><?= $q($f) ?>
<label><?= e(t('expiry.qty')) ?> <input type="text" name="quantity" inputmode="decimal" size="6" placeholder="<?= e($rem) ?>"></label>
<label><?= e(t('expiry.note')) ?> <input type="text" name="note" maxlength="500"></label>
<button class="btn" type="submit" name="kind" value="consumed"><?= e(t('expiry.consumed')) ?></button> <button class="btn secondary" type="submit" name="kind" value="discarded"><?= e(t('expiry.discarded')) ?></button></form>
<?php if (!empty($history[$b['id']])): ?><details><summary><?= e(t('expiry.history')) ?></summary><ul class="trail">
<?php foreach ($history[$b['id']] as $h): ?><li><?= e(date('d.m.Y H:i', strtotime($h['created_at']))) ?> · <?= e((string)$h['who']) ?> · <?= e(t('expiry.ev_' . $h['kind'])) ?><?php
    if ($h['quantity'] !== null) { echo ' ' . e((string)(float)$h['quantity']); }
    if ($h['date_before'] !== null || $h['date_after'] !== null) { echo ' ' . e($h['date_before'] !== null ? date('d.m.Y', strtotime($h['date_before'])) : '—') . ' → ' . e($h['date_after'] !== null ? date('d.m.Y', strtotime($h['date_after'])) : '—'); }
    if ($h['note'] !== null && $h['note'] !== '') { echo ' · ' . e($h['note']); } ?></li><?php endforeach; ?></ul></details><?php endif; ?>
</details></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
<?php if ($closed !== []): ?><h2><?= e(t('expiry.closed_title')) ?></h2><div class="card"><div class="scroll"><table class="stack"><thead><tr><th><?= e(t('expiry.product')) ?></th><th><?= e(t('expiry.location')) ?></th><th><?= e(t('expiry.consumed')) ?></th><th><?= e(t('expiry.discarded')) ?></th><th><?= e(t('expiry.closed_at')) ?></th></tr></thead><tbody>
<?php foreach ($closed as $c): ?><tr><td><strong><?= e($c['product']) ?></strong></td><td data-label="<?= e(t('expiry.location')) ?>"><?= e($c['location']) ?></td>
<td data-label="<?= e(t('expiry.consumed')) ?>"><?= e((string)(float)$c['consumed']) ?> <?= e($c['unit']) ?></td><td data-label="<?= e(t('expiry.discarded')) ?>"><?= e((string)(float)$c['discarded']) ?> <?= e($c['unit']) ?></td>
<td data-label="<?= e(t('expiry.closed_at')) ?>"><?= e(date('d.m.Y', strtotime($c['closed_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
