<?php $lab = fn(string $k) => t('compare.note_' . $k); ?>
<div class="page-head"><div><div class="kicker"><?= e(t('nav.system')) ?></div><h1><?= e(t('compare.title')) ?></h1></div></div>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<div class="card"><p><?= e(t('compare.intro')) ?></p>
<?php if (!$files): ?><p class="alert warn"><?= e(t('import.no_files')) ?></p><?php else: ?>
<form method="get" action="/system/compare"><label for="file"><?= e(t('import.file')) ?></label>
<select id="file" name="file"><?php foreach ($files as $f): ?><option value="<?= e($f) ?>" <?= $f === $selected ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?></select>
<button class="btn" type="submit"><?= e(t('compare.run')) ?></button></form><?php endif; ?></div>
<?php if ($report): ?>
<?php foreach ($report['problems'] as $p): ?><p class="alert bad"><?= e($p) ?></p><?php endforeach; ?>
<div class="card"><h2><?= e(t('compare.summary')) ?></h2><p class="muted">SHA-256: <code><?= e($report['file_sha256']) ?></code></p>
<table><tbody><?php foreach ($report['notes'] as $n): ?><tr><td><?= e($lab($n['key'])) ?></td><td><strong><?= (int)$n['count'] ?></strong></td></tr><?php endforeach; ?></tbody></table></div>
<div class="card"><h2><?= e(t('compare.tables')) ?></h2><div class="scroll"><table><thead><tr><th><?= e(t('import.table')) ?></th><th><?= e(t('compare.source')) ?></th><th><?= e(t('compare.orba')) ?></th><th><?= e(t('compare.same')) ?></th><th><?= e(t('compare.changed')) ?></th><th><?= e(t('compare.new')) ?></th><th><?= e(t('compare.only_orba')) ?></th><th><?= e(t('compare.differs')) ?></th></tr></thead><tbody>
<?php foreach ($report['tables'] as $name => $r): ?><tr><td><code><?= e($name) ?></code></td><td><?= (int)$r['source'] ?></td><td><?= (int)$r['orba'] ?></td><td><?= (int)$r['same'] ?></td><td><?= (int)$r['changed'] ?></td><td><?= (int)$r['new'] ?></td><td><?= (int)$r['only_orba'] ?></td><td><?php if ($r['columns']): ?><?php foreach ($r['columns'] as $c => $n): ?><code><?= e($c) ?></code>×<?= (int)$n ?> <?php endforeach; ?><br><small class="muted"><?= e(t('compare.newer', ['p' => $r['newer']['procura'], 'o' => $r['newer']['orba']])) ?></small><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php if (!empty($report['role_differences'])): ?><div class="card"><h2><?= e(t('compare.roles_title')) ?></h2><table><tbody>
<?php foreach ($report['role_differences'] as $d): ?><tr><td><?= e($d['person']) ?></td><td><?= e($d['role']) ?></td><td><?= e(t('compare.side_' . $d['side'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php endif; ?>
