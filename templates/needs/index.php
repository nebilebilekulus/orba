<div class="page-head"><div><div class="kicker"><?= e(t('nav.needs')) ?></div><h1><?= e(t($scopeLoc ? 'needs.scope_location' : 'needs.mine')) ?></h1></div><a class="btn" href="/needs/new"><?= e(t('needs.new')) ?></a></div>
<?= page_intro('needs') ?>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($warn): ?><div class="alert warn" role="status"><?php foreach (explode("\n", $warn) as $line): ?><div><?= e($line) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php $sq = $scopeLoc ? '' : 'scope=mine&'; ?>
<nav class="chips" aria-label="<?= e(t('needs.status')) ?>">
<a href="/needs?<?= e(rtrim($sq, '&')) ?>"<?= $phase === '' ? ' aria-current="page"' : '' ?>><?= e(t('needs.phase_all')) ?></a>
<a href="/needs?<?= e($sq) ?>phase=open"<?= $phase === 'open' ? ' aria-current="page"' : '' ?>><?= e(t('status.requested')) ?> <span class="badge"><?= (int)$counts['open'] ?></span></a>
<a href="/needs?<?= e($sq) ?>phase=ordered"<?= $phase === 'ordered' ? ' aria-current="page"' : '' ?>><?= e(t('status.ordered_pending_delivery')) ?> <span class="badge"><?= (int)$counts['ordered'] ?></span></a>
<a href="/needs?<?= e($sq) ?>phase=closed"<?= $phase === 'closed' ? ' aria-current="page"' : '' ?>><?= e(t('needs.phase_closed')) ?></a></nav>
<?php if ($canLoc): ?><p class="muted"><a href="/needs"<?= $scopeLoc ? ' aria-current="page"' : '' ?>><?= e(t('needs.scope_location')) ?></a> · <a href="/needs?scope=mine"<?= $scopeLoc ? '' : ' aria-current="page"' ?>><?= e(t('needs.mine')) ?></a></p><?php endif; ?>
<?php
$group = static function (array $rows): array { $o = []; foreach ($rows as $r) { $o[$r['location']][] = $r; } ksort($o); return $o; };
$byLoc = $group($active_rows);
if ($byLoc === [] && $closed_rows === []): ?><p class="muted"><?= e(t('needs.empty')) ?></p><?php endif; ?>
<?php foreach ($byLoc as $locName => $rows): ?>
<section class="card"><h2><?= e($locName) ?> <small class="muted"><?= e(t('ordering.n_items', ['n' => count($rows)])) ?></small></h2>
<ul class="olist"><?php foreach ($rows as $r) { $closedRow = false; include __DIR__ . '/_row.php'; } ?></ul></section>
<?php endforeach; ?>
<?php if ($closed_rows !== []): ?><details class="card card-sub"><summary><?= e(t('needs.closed_title', ['n' => count($closed_rows)])) ?></summary>
<?php foreach ($group($closed_rows) as $locName => $rows): ?><h3><?= e($locName) ?></h3><ul class="olist"><?php foreach ($rows as $r) { $closedRow = true; include __DIR__ . '/_row.php'; } ?></ul><?php endforeach; ?></details><?php endif; ?>
<script src="<?= e(asset('more.js')) ?>" defer></script>
