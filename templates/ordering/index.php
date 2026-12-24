<div class="page-head"><div><div class="kicker"><?= e(t('nav.orders')) ?></div><h1><?= e(t('ordering.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($w['groups'] === [] && $w['held'] === []): ?><p class="muted"><?= e(t('ordering.empty')) ?></p><?php endif; ?>
<?php foreach ($w['groups'] as $g): $sid = $g['supplier']['id'] ?? ''; ?>
<section class="card order-group">
<h2><?= $g['supplier'] ? e($g['supplier']['name']) . ' <small class="muted">' . e(t('ordering.mode_' . $g['supplier']['mode'])) . '</small>' : e(t('ordering.no_supplier')) ?></h2>
<form method="post" action="<?= $g['supplier'] ? '/orders/place' : '/orders/supplier' ?>"><?= csrf_field() ?>
<?php if ($g['supplier']): ?><input type="hidden" name="supplier_id" value="<?= e($sid) ?>"><?php endif; ?>
<div class="scroll"><table><thead><tr><?php if (!$g['supplier']): ?><th></th><?php endif; ?><th><?= e(t('needs.product')) ?></th><th><?= e(t('ordering.where')) ?></th><th><?= e(t('ordering.requested')) ?></th><?php if ($g['supplier']): ?><th><?= e(t('ordering.ordered_qty')) ?></th><?php endif; ?></tr></thead><tbody>
<?php foreach ($g['products'] as $p): foreach ($p['lines'] as $i => $l): ?>
<tr><?php if (!$g['supplier']): ?><td><input type="checkbox" name="items[]" value="<?= e($l['item_id']) ?>" aria-label="<?= e($p['name']) ?>"></td><?php endif; ?>
<td><?= $i === 0 ? '<strong>' . e($p['name']) . '</strong>' . ($canPricing && ($p['minimum'] !== null || $p['standard'] !== null) ? '<br><small class="muted">' . e(t('ordering.min_std', ['min' => $p['minimum'] === null ? '–' : (float)$p['minimum'], 'std' => $p['standard'] === null ? '–' : (float)$p['standard']])) . '</small>' : '') : '' ?></td>
<td><?= e($l['location']) ?><br><small class="muted"><?= e($l['requester']) ?> · <?= e(date('d.m. H:i', strtotime($l['at']))) ?></small><?= $l['note'] ? '<br><small>' . e($l['note']) . '</small>' : '' ?><?php $open = 0; foreach ($l['notes'] as $nt) { if ($nt['for_discussion'] && $nt['resolved_at'] === null) { $open++; } } if ($l['notes'] !== []): ?><br><span class="pill <?= $open ? 'pill-soon' : 'pill-missing' ?>"><?= e($open ? t('ordering.pill_discuss') : t('ordering.notes_n', ['n' => count($l['notes'])])) ?></span><?php endif; ?></td>
<td><?= $l['qty'] === null ? '–' : e((string)(float)$l['qty']) . ' ' . e($l['unit']) ?><?= $l['level'] ? ' <span class="stock-level ' . e($l['level']) . '">' . e(t('needs.level_' . $l['level'])) . '</span>' : '' ?></td>
<?php if ($g['supplier']): ?><td><input name="qty[<?= e($l['item_id']) ?>]" type="text" inputmode="decimal" size="6" required value="<?= $l['qty'] !== null ? e((string)(float)$l['qty']) : ($l['expected'] !== null ? e((string)$l['expected']) : '') ?>" data-expected="<?= $l['expected'] === null ? '' : e((string)$l['expected']) ?>" placeholder="<?= e($l['unit']) ?>" aria-label="<?= e($p['name']) ?>">
<small class="order-warn" hidden><?= e(t('ordering.qty_warn')) ?></small></td><?php endif; ?></tr>
<?php endforeach; endforeach; ?></tbody></table></div>
<?php if ($g['supplier']): ?><button class="btn" type="submit"><?= e(t('ordering.order')) ?></button><?php endif; ?>
<?php if (!$g['supplier']): ?><label for="sup-<?= e($sid ?: 'none') ?>"><?= e(t('ordering.choose')) ?></label>
<select id="sup-none" name="supplier_id" required><option value=""></option><?php foreach ($suppliers as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select>
<label class="check"><input type="checkbox" name="create_link" value="1"> <?= e(t('ordering.create_link')) ?></label>
<button class="btn" type="submit"><?= e(t('ordering.assign')) ?></button><?php endif; ?>
</form>
<?php $anyOpen = false; foreach ($g['products'] as $p) foreach ($p['lines'] as $l) foreach ($l['notes'] as $nt) { if ($nt['for_discussion'] && $nt['resolved_at'] === null) { $anyOpen = true; } } ?>
<details class="card-sub"<?= $anyOpen ? ' open' : '' ?>><summary><?= e(t('ordering.notes_title')) ?></summary>
<?php foreach ($g['products'] as $p): foreach ($p['lines'] as $l): ?>
<div class="note-line"><strong><?= e($p['name']) ?></strong> · <?= e($l['location']) ?> · <?= e($l['requester']) ?> · <?= $l['qty'] === null ? '–' : e((string)(float)$l['qty']) . ' ' . e($l['unit']) ?>
<?php if ($l['notes'] !== []): ?><ul class="notes"><?php foreach ($l['notes'] as $nt): ?><li><?= e($nt['body']) ?> <small class="muted">· <?= e((string)$nt['who']) ?> · <?= e(date('d.m. H:i', strtotime($nt['created_at']))) ?></small>
<?php if ($nt['for_discussion'] && $nt['resolved_at'] === null): ?><span class="pill pill-soon"><?= e(t('ordering.pill_discuss')) ?></span>
<form method="post" action="/orders/note/resolve" class="inline"><?= csrf_field() ?><input type="hidden" name="note_id" value="<?= e($nt['id']) ?>"><button class="btn secondary" type="submit"><?= e(t('ordering.note_resolve')) ?></button></form><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?>
<form method="post" action="/orders/note" class="inline"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= e($l['item_id']) ?>">
<input name="body" type="text" maxlength="500" required placeholder="<?= e(t('ordering.note_placeholder')) ?>" aria-label="<?= e(t('ordering.note_placeholder')) ?>">
<label class="check"><input type="checkbox" name="for_discussion" value="1"> <?= e(t('ordering.note_discuss')) ?></label><button class="btn secondary" type="submit"><?= e(t('ordering.note_save')) ?></button></form>
<form method="post" action="/orders/correct" class="inline"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= e($l['item_id']) ?>">
<label><?= e(t('ordering.correct')) ?> <input name="qty" type="text" inputmode="decimal" size="5" required value="<?= $l['qty'] === null ? '' : e((string)(float)$l['qty']) ?>"></label>
<select name="unit_id" aria-label="<?= e(t('ordering.correct_unit')) ?>"><?php foreach ($units as $un): ?><option value="<?= e($un['id']) ?>"<?= $un['symbol'] === $l['unit'] ? ' selected' : '' ?>><?= e($un['symbol']) ?></option><?php endforeach; ?></select>
<button class="btn secondary" type="submit"><?= e(t('ordering.correct_btn')) ?></button></form></div>
<?php endforeach; endforeach; ?></details>
<?php if ($g['supplier']): foreach ($g['products'] as $p): if (count($p['choices']) > 1 || $p['choices'] === []): ?>
<form method="post" action="/orders/supplier" class="inline"><?= csrf_field() ?>
<?php foreach ($p['lines'] as $l): ?><input type="hidden" name="items[]" value="<?= e($l['item_id']) ?>"><?php endforeach; ?>
<label><?= e($p['name']) ?>: <select name="supplier_id"><?php foreach ($suppliers as $s): ?><option value="<?= e($s['id']) ?>"<?= $s['id'] === $sid ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
<button class="btn secondary" type="submit"><?= e(t('ordering.move')) ?></button></form><?php endif; endforeach; endif; ?>
</section>
<?php endforeach; ?>
<?php if ($w['groups'] !== []): ?><p class="muted"><?= e(t('ordering.hold_hint')) ?></p>
<form method="post" action="/orders/hold" class="card inline"><?= csrf_field() ?><label><?= e(t('ordering.hold_item')) ?> <select name="item_id" required><option value=""></option>
<?php foreach ($w['groups'] as $g) foreach ($g['products'] as $p) foreach ($p['lines'] as $l): ?><option value="<?= e($l['item_id']) ?>"><?= e($p['name'] . ' · ' . $l['location']) ?></option><?php endforeach; ?></select></label>
<select name="reason" required><?php foreach ($reasons as $rc): ?><option value="<?= e($rc) ?>"><?= e(t('hold.' . $rc)) ?></option><?php endforeach; ?></select>
<input name="note" type="text" maxlength="500" placeholder="<?= e(t('ordering.note')) ?>"><button class="btn secondary" type="submit"><?= e(t('ordering.hold_btn')) ?></button></form><?php endif; ?>
<?php if ($w['held'] !== []): ?><section class="card"><h2><?= e(t('ordering.held')) ?></h2><div class="scroll"><table><tbody>
<?php foreach ($w['held'] as $h): ?><tr><td><strong><?= e($h['product']) ?></strong><br><small class="muted"><?= e($h['location']) ?></small></td><td><?= e(t('hold.' . $h['hold_reason_code'])) ?><?= $h['hold_note'] ? '<br><small>' . e($h['hold_note']) . '</small>' : '' ?></td>
<td><form method="post" action="/orders/hold" class="inline"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= e($h['item_id']) ?>"><input type="hidden" name="reason" value=""><button class="btn secondary" type="submit"><?= e(t('ordering.release')) ?></button></form></td></tr>
<?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<script src="/assets/ordering.js" defer></script>
