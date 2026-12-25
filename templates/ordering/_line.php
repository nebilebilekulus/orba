<?php
/** One need of the worklist: product, who/when, ordered quantity (or a tick when still without supplier) and a "⋯" panel with the rarely used actions. Expects $l, $g, $sid, $fid, $units, $suppliers, $reasons. */
$open = 0; foreach ($l['notes'] as $nt) { if ($nt['for_discussion'] && $nt['resolved_at'] === null) { $open++; } }
$lid = 'ln-' . preg_replace('/[^a-z0-9-]/i', '', $l['item_id']);
?>
<li class="oline" id="<?= e($lid) ?>">
<div class="oline-main">
<div class="oline-name"><?php if (!$g['supplier']): ?><input type="checkbox" form="<?= e($fid) ?>" name="items[]" value="<?= e($l['item_id']) ?>" aria-label="<?= e($l['product']) ?>"> <?php endif; ?><strong><?= e($l['product']) ?></strong>
<small class="muted"><?= e($l['requester']) ?> · <?= e(date('d.m. H:i', strtotime($l['at']))) ?></small>
<?= $l['note'] ? '<small>' . e($l['note']) . '</small>' : '' ?>
<?php if ($canPricing && ($l['minimum'] !== null || $l['standard'] !== null)): ?><small class="muted"><?= e(t('ordering.min_std', ['min' => $l['minimum'] === null ? '–' : (float)$l['minimum'], 'std' => $l['standard'] === null ? '–' : (float)$l['standard']])) ?></small><?php endif; ?></div>
<div class="oline-qty"><span class="oline-req" title="<?= e(t('ordering.requested')) ?>"><?= $l['qty'] === null ? '–' : e((string)(float)$l['qty']) . ' ' . e($l['unit']) ?><?= $l['level'] ? ' <span class="stock-level ' . e($l['level']) . '">' . e(t('needs.level_' . $l['level'])) . '</span>' : '' ?></span>
<?php if ($g['supplier']): ?><span class="oline-ord">→ <input form="<?= e($fid) ?>" name="qty[<?= e($l['item_id']) ?>]" type="text" inputmode="decimal" size="5" value="<?= $l['qty'] !== null ? e((string)(float)$l['qty']) : ($l['expected'] !== null ? e((string)$l['expected']) : '') ?>" data-expected="<?= $l['expected'] === null ? '' : e((string)$l['expected']) ?>" placeholder="<?= e($l['unit']) ?>" aria-label="<?= e(t('ordering.ordered_qty')) ?>: <?= e($l['product']) ?>"> <?= e($l['unit']) ?></span><?php endif; ?>
<?php if ($l['notes'] !== []): ?><span class="pill <?= $open ? 'pill-soon' : 'pill-missing' ?>"><?= e($open ? t('ordering.pill_discuss') : t('ordering.notes_n', ['n' => count($l['notes'])])) ?></span><?php endif; ?>
<button type="button" class="more-btn" data-more="<?= e($lid) ?>-p" aria-expanded="false" aria-label="<?= e(t('ordering.more')) ?>">⋯</button></div>
<small class="order-warn" hidden><?= e(t('ordering.qty_warn')) ?></small>
</div>
<div class="oline-panel" id="<?= e($lid) ?>-p">
<?php if ($l['notes'] !== []): ?><ul class="notes"><?php foreach ($l['notes'] as $nt): ?><li><?= e($nt['body']) ?> <small class="muted">· <?= e((string)$nt['who']) ?> · <?= e(date('d.m. H:i', strtotime($nt['created_at']))) ?></small>
<?php if ($nt['for_discussion'] && $nt['resolved_at'] === null): ?><span class="pill pill-soon"><?= e(t('ordering.pill_discuss')) ?></span>
<form method="post" action="/orders/note/resolve" class="inline"><?= csrf_field() ?><input type="hidden" name="note_id" value="<?= e($nt['id']) ?>"><button class="btn secondary" type="submit"><?= e(t('ordering.note_resolve')) ?></button></form><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?>
<form method="post" action="/orders/note" class="pf"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= e($l['item_id']) ?>">
<input name="body" type="text" maxlength="500" required placeholder="<?= e(t('ordering.note_placeholder')) ?>" aria-label="<?= e(t('ordering.note_placeholder')) ?>">
<label class="check"><input type="checkbox" name="for_discussion" value="1"> <?= e(t('ordering.note_discuss')) ?></label><button class="btn secondary" type="submit"><?= e(t('ordering.note_save')) ?></button></form>
<form method="post" action="/orders/correct" class="pf"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= e($l['item_id']) ?>">
<label><?= e(t('ordering.correct')) ?> <input name="qty" type="text" inputmode="decimal" size="5" required value="<?= $l['qty'] === null ? '' : e((string)(float)$l['qty']) ?>"></label>
<select name="unit_id" aria-label="<?= e(t('ordering.correct_unit')) ?>"><?php foreach ($units as $un): ?><option value="<?= e($un['id']) ?>"<?= $un['symbol'] === $l['unit'] ? ' selected' : '' ?>><?= e($un['symbol']) ?></option><?php endforeach; ?></select>
<button class="btn secondary" type="submit"><?= e(t('ordering.correct_btn')) ?></button></form>
<form method="post" action="/orders/supplier" class="pf"><?= csrf_field() ?><input type="hidden" name="items[]" value="<?= e($l['item_id']) ?>">
<label><?= e(t('ordering.move_to')) ?> <select name="supplier_id"><?php foreach ($suppliers as $s): ?><option value="<?= e($s['id']) ?>"<?= $s['id'] === $sid ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
<button class="btn secondary" type="submit"><?= e(t('ordering.move')) ?></button></form>
<form method="post" action="/orders/hold" class="pf"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= e($l['item_id']) ?>">
<label><?= e(t('ordering.hold_item')) ?> <select name="reason"><?php foreach ($reasons as $rc): ?><option value="<?= e($rc) ?>"><?= e(t('hold.' . $rc)) ?></option><?php endforeach; ?></select></label>
<input name="note" type="text" maxlength="500" placeholder="<?= e(t('ordering.note')) ?>" aria-label="<?= e(t('ordering.note')) ?>"><button class="btn secondary" type="submit"><?= e(t('ordering.hold_btn')) ?></button></form>
</div>
</li>
