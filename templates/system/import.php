<?php $nf = static fn(string $k, array $p = []) => e(t($k, $p)); ?>
<div class="page-head"><div><div class="kicker"><?= e(t('nav.system')) ?></div><h1><?= e(t('import.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<div class="card"><p><?= e(t('import.intro')) ?></p>
<?php if (!$files): ?><p class="alert warn"><?= e(t('import.no_files')) ?></p><?php else: ?>
<form method="get" action="/system/import"><label for="file"><?= e(t('import.file')) ?></label>
<select id="file" name="file"><?php foreach ($files as $f): ?><option value="<?= e($f) ?>" <?= $f === $selected ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?></select>
<button class="btn" type="submit"><?= e(t('import.dry_run')) ?></button></form><?php endif; ?>
<p><a href="/system/reset-needs"><?= e(t('chain.reset_link')) ?></a></p></div>
<?php if ($report): ?>
<?php foreach ($report['problems'] as $p): ?><p class="alert bad"><?= e($p) ?></p><?php endforeach; ?>
<?php if (isset($report['seed_items'])): ?>
<div class="card"><p class="muted">SHA-256: <code><?= e($report['file_sha256']) ?></code></p>
<?php if (in_array('no_active_needs', $report['warnings'], true)): ?><p class="alert warn"><?= e(t('chain.no_active')) ?></p><?php endif; ?>
<table><tbody>
<tr><td><?= e(t('chain.seed')) ?></td><td><strong><?= (int)$report['seed_items'] ?></strong></td></tr>
<tr><td colspan="2"><?= $nf('chain.pulled', ['i' => (int)$report['pulled']['items'], 'r' => (int)$report['pulled']['requisitions']]) ?></td></tr>
<?php if ($report['status_counts']): ?><tr><td><?= e(t('chain.status')) ?></td><td><?php foreach ($report['status_counts'] as $st => $n): ?><code><?= e($st) ?></code>×<?= (int)$n ?> <?php endforeach; ?></td></tr><?php endif; ?>
<tr><td colspan="2"><?= $nf('chain.info_redirect', ['n' => (int)$report['redirected_suppliers']]) ?></td></tr>
<tr><td colspan="2"><?= $nf('chain.info_unlinked', ['n' => (int)$report['unlinked_order_lines']]) ?></td></tr>
<tr><td colspan="2"><?= $nf('chain.info_differs', ['n' => (int)$report['already_differs']]) ?></td></tr>
<tr><td colspan="2"><?= $nf('chain.info_orba_open', ['n' => (int)$report['orba_open_not_in_chain']]) ?></td></tr>
</tbody></table></div>
<div class="card"><div class="scroll"><table><thead><tr><th><?= e(t('import.table')) ?></th><th><?= e(t('chain.col_dump')) ?></th><th><?= e(t('chain.col_chain')) ?></th><th><?= e(t('chain.col_already')) ?></th><th><?= e(t('chain.col_import')) ?></th></tr></thead><tbody>
<?php foreach ($report['tables'] as $name => $row): ?><tr><td><code><?= e($name) ?></code></td><td><?= (int)$row['in_dump'] ?></td><td><?= (int)$row['selected'] ?></td><td><?= (int)$row['already'] ?></td><td><strong><?= (int)$row['to_import'] ?></strong></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php if (!empty($report['missing'])): ?><div class="card"><h2><?= e(t('chain.missing_title')) ?></h2><table><thead><tr><th><?= e(t('chain.missing_what')) ?></th><th><?= e(t('chain.missing_name')) ?></th><th>ID</th><th><?= e(t('chain.missing_uses')) ?></th></tr></thead><tbody>
<?php foreach ($report['missing'] as $m): ?><tr><td><?= e(t('chain.kind_' . $m['kind'])) ?></td><td><?= e((string)($m['name'] ?? '')) ?></td><td><code><?= e($m['id']) ?></code></td><td><?= (int)$m['uses'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php if (!empty($report['open_duplicates'])): ?><div class="card"><h2><?= e(t('chain.dup_title')) ?></h2><table><tbody>
<?php foreach ($report['open_duplicates'] as $d): ?><tr><td><?= e($d['product']) ?></td><td><?= e($d['location']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php if ($report['ok'] && array_sum(array_column($report['tables'], 'to_import')) > 0): ?>
<div class="card"><p class="alert ok"><?= e(t('chain.ready')) ?></p>
<form method="post" action="/system/import"><?= csrf_field() ?><input type="hidden" name="file" value="<?= e($selected) ?>">
<p class="alert warn"><?= e(t('chain.warning')) ?></p>
<label class="check"><input type="checkbox" name="confirm_backup" value="1"> <?= e(t('chain.backup_confirm')) ?></label>
<label for="confirm_word"><?= e(t('import.type_word')) ?></label><input id="confirm_word" name="confirm_word" type="text" autocomplete="off">
<button class="btn" type="submit"><?= e(t('chain.run')) ?></button></form></div><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
