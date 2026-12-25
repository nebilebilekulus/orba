<div class="page-head"><div><div class="kicker"><?= e(t('nav.reports')) ?></div><h1><?= e(t('reports.title')) ?></h1></div></div>
<?= page_intro('reports') ?>
<p><?php foreach ([30, 90, 365] as $d): ?><a href="/reports?days=<?= $d ?>"<?= $d === $days ? ' aria-current="page"' : '' ?>><?= e(t('reports.days', ['n' => $d])) ?></a> <?php endforeach; ?></p>
<p class="muted"><?= e(t('reports.hint')) ?></p>
<?php if ($rows === []): ?><p class="muted"><?= e(t('reports.empty')) ?></p><?php else: ?>
<div class="card"><div class="scroll"><table class="stack"><thead><tr><th><?= e(t('reports.supplier')) ?></th><th><?= e(t('reports.orders')) ?></th><th><?= e(t('reports.received')) ?></th><th><?= e(t('reports.need_to_order')) ?></th><th><?= e(t('reports.order_to_receipt')) ?></th><th><?= e(t('reports.open')) ?></th><th><?= e(t('reports.oldest_open')) ?></th><th><?= e(t('reports.late')) ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['supplier']) ?></strong></td><td class="num" data-label="<?= e(t('reports.orders')) ?>"><?= (int)$r['orders'] ?></td><td class="num" data-label="<?= e(t('reports.received')) ?>"><?= (int)$r['received'] ?></td>
<td class="num" data-label="<?= e(t('reports.need_to_order')) ?>"><?= $r['need_to_order_h'] === null ? '–' : e(number_format($r['need_to_order_h'], 1, ',', '.')) . ' h' ?></td><td class="num" data-label="<?= e(t('reports.order_to_receipt')) ?>"><?= $r['order_to_receipt_d'] === null ? '–' : e(number_format($r['order_to_receipt_d'], 1, ',', '.')) . ' ' . e(t('reports.d')) ?></td>
<td class="num" data-label="<?= e(t('reports.open')) ?>"><?= (int)$r['open'] ?></td><td class="num" data-label="<?= e(t('reports.oldest_open')) ?>"><?= $r['oldest_open_d'] === null ? '–' : (int)$r['oldest_open_d'] . ' ' . e(t('reports.d')) ?></td><td class="num" data-label="<?= e(t('reports.late')) ?>"><?= (int)$r['late'] ?></td></tr><?php endforeach; ?>
</tbody></table></div></div><?php endif; ?>
