<?php
/** One need in the Trebovanja overview. Expects $r, $me, $canManage, $canOrder, $scopeLoc, $closedRow. */
$mine = $r['requested_by_membership_id'] === $me; $open = in_array($r['status'], ['requested', 'awaiting_approval'], true);
$canAdd = $r['status'] === 'requested' && ($mine || $canManage);
$canCancelAfter = $r['status'] === 'ordered_pending_delivery' && $canOrder;
$canCancel = $open && ($mine || $canManage);
$rid = 'nr-' . preg_replace('/[^a-z0-9-]/i', '', $r['id']);
?>
<li class="oline"><div class="oline-main">
<div class="oline-name"><strong><?= e($r['product']) ?></strong><small class="muted"><?= $scopeLoc ? e($r['requester']) . ' · ' : '' ?><?= e(date('d.m. H:i', strtotime($r['requested_at']))) ?></small><?= $r['note'] ? '<small>' . e($r['note']) . '</small>' : '' ?><?= $r['hold_reason_code'] ? '<small class="muted">' . e(t('hold.' . $r['hold_reason_code'])) . '</small>' : '' ?></div>
<div class="oline-qty"><span><?= $r['quantity'] === null ? '–' : e((string)(float)$r['quantity']) . ' ' . e($r['unit']) ?><?= $r['stock_level'] ? ' <span class="stock-level ' . e($r['stock_level']) . '">' . e(t('needs.level_' . $r['stock_level'])) . '</span>' : '' ?></span>
<span class="pill phase-<?= e($r['status']) ?>"><?= e(t('status.' . $r['status'])) ?></span>
<?php if ($canAdd || $canCancel || $canCancelAfter): ?><button type="button" class="more-btn" data-more="<?= e($rid) ?>" aria-expanded="false" aria-label="<?= e(t('ordering.more')) ?>">⋯</button><?php endif; ?></div></div>
<?php if ($canAdd || $canCancel || $canCancelAfter): ?><div class="oline-panel" id="<?= e($rid) ?>">
<?php if ($canAdd): ?><form method="post" action="/needs/<?= e($r['id']) ?>/add" class="pf"><?= csrf_field() ?><input type="hidden" name="scope" value="<?= $scopeLoc ? '' : 'mine' ?>"><label><?= e(t('needs.add_qty')) ?> <input name="quantity" type="text" inputmode="decimal" size="5" required placeholder="+"></label><button class="btn secondary" type="submit"><?= e(t('needs.add')) ?></button></form><?php endif; ?>
<?php if ($canCancelAfter): ?><form method="post" action="/needs/<?= e($r['id']) ?>/cancel" class="pf" data-confirm="<?= e(t('needs.cancel_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="scope" value="<?= $scopeLoc ? '' : 'mine' ?>"><input name="reason" type="text" maxlength="500" required placeholder="<?= e(t('needs.cancel_reason')) ?>" aria-label="<?= e(t('needs.cancel_reason')) ?>"><button class="btn danger" type="submit"><?= e(t('needs.cancel')) ?></button></form><?php endif; ?>
<?php if ($canCancel): ?><form method="post" action="/needs/<?= e($r['id']) ?>/cancel" class="pf" data-confirm="<?= e(t('needs.cancel_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="scope" value="<?= $scopeLoc ? '' : 'mine' ?>"><button class="btn danger" type="submit"><?= e(t('needs.cancel')) ?></button></form><?php endif; ?>
</div><?php endif; ?></li>
