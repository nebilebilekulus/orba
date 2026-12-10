<div class="page-head"><div><div class="kicker"><?= e(t('nav.system')) ?></div><h1><?= e(t('import.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<div class="card"><p><?= e(t('import.intro')) ?></p>
<?php if (!$files): ?><p class="alert warn"><?= e(t('import.no_files')) ?></p><?php else: ?>
<form method="get" action="/system/import"><label for="file"><?= e(t('import.file')) ?></label>
<select id="file" name="file"><?php foreach ($files as $f): ?><option value="<?= e($f) ?>" <?= $f === $selected ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?></select>
<button class="btn" type="submit"><?= e(t('import.dry_run')) ?></button></form><?php endif; ?></div>
<?php if ($report): ?><div class="card"><p class="muted">SHA-256: <code><?= e($report['file_sha256']) ?></code></p>
<div class="scroll"><table><thead><tr><th><?= e(t('import.table')) ?></th><th><?= e(t('import.source')) ?></th><th><?= e(t('import.target')) ?></th></tr></thead><tbody>
<?php foreach ($report['tables'] as $name => $row): ?><tr><td><code><?= e($name) ?></code></td><td><?= (int)$row['source_rows'] ?></td><td><?= $row['target_rows'] === null ? e(t('import.missing')) : (int)$row['target_rows'] ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php foreach ($report['problems'] as $p): ?><p class="alert bad"><?= e($p) ?></p><?php endforeach; ?>
<?php if ($report['ok']): ?><form method="post" action="/system/import"><?= csrf_field() ?><input type="hidden" name="file" value="<?= e($selected) ?>">
<p class="alert warn"><?= e(t('import.warning')) ?></p>
<label class="check"><input type="checkbox" name="confirm_backup" value="1"> <?= e(t('import.backup_confirm')) ?></label>
<label for="confirm_word"><?= e(t('import.type_word')) ?></label><input id="confirm_word" name="confirm_word" type="text" autocomplete="off">
<button class="btn" type="submit"><?= e(t('import.run')) ?></button></form><?php endif; ?></div><?php endif; ?>
