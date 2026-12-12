<div class="page-head"><div><div class="kicker"><?= e(t('nav.approvals')) ?></div><h1><?= e(t('approvals.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($baskets === []): ?><p class="muted"><?= e(t('approvals.empty')) ?></p><?php endif; ?>
<?php foreach ($baskets as $b): ?>
<div class="card"><h2><?= e($b['request_number']) ?> · <?= e($b['location']) ?></h2>
<p class="muted"><?= e(t('approvals.by', ['who' => $b['requester'], 'when' => date('d.m. H:i', strtotime($b['requested_at']))])) ?> · <strong><?= e(t('approvals.estimated', ['total' => number_format((float)$b['total'], 2, ',', '.')])) ?></strong></p>
<?php if (!empty($b['stale'])): ?><p class="alert warn"><?= e(t('approvals.stale_prices', ['n' => (int)$b['stale']])) ?></p><?php endif; ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= e(t('needs.product')) ?></th><th><?= e(t('needs.qty')) ?></th><th><?= e(t('approvals.price')) ?></th></tr></thead><tbody>
<?php foreach ($b['lines'] as $l): ?><tr><td><?= e($l['product']) ?><?= $l['note'] ? '<br><small class="muted">' . e($l['note']) . '</small>' : '' ?></td><td data-label="<?= e(t('needs.qty')) ?>"><?= $l['quantity'] === null ? '–' : e((string)(float)$l['quantity']) . ' ' . e($l['unit']) ?></td><td data-label="<?= e(t('approvals.price')) ?>"><?= $l['price'] === null ? '–' : e(number_format((float)$l['price'], 2, ',', '.')) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<form method="post" action="/approvals/<?= e($b['id']) ?>" class="inline"><?= csrf_field() ?>
<input type="text" name="reason" maxlength="500" placeholder="<?= e(t('approvals.reason')) ?>" aria-label="<?= e(t('approvals.reason')) ?>" size="30">
<button class="btn" type="submit" name="decision" value="approve"><?= e(t('approvals.approve')) ?></button>
<button class="btn danger" type="submit" name="decision" value="reject"><?= e(t('approvals.reject')) ?></button></form></div>
<?php endforeach; ?>
