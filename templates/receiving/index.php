<div class="page-head"><div><div class="kicker"><?= e(t('nav.receiving')) ?></div><h1><?= e(t('receiving.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if (!empty($warn)): ?><p class="alert warn" role="status"><?= e($warn) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($orders === []): ?><p class="muted"><?= e(t('receiving.empty')) ?></p><?php endif; ?>
<?php foreach ($orders as $o): $open = array_filter($o['lines'], fn($l) => (float)$l['remaining'] > 0);
    $old = (is_array($oldInput ?? null) && ($oldInput['order'] ?? '') === $o['id']) ? $oldInput : null; // values kept after a rejected submit ?>
<section class="card" id="o-<?= e($o['id']) ?>"><h2><?= e($o['supplier']) ?> <small class="muted"><?= e($o['order_number']) ?> · <?= e(t('ordering.mode_' . $o['mode'])) ?> · <?= e(date('d.m. H:i', strtotime($o['ordered_at']))) ?></small></h2>
<p class="muted"><?= e(implode(', ', array_column($o['locations'], 'name'))) ?></p>
<form method="post" action="/receiving/<?= e($o['id']) ?>" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="idem" value="<?= e(bin2hex(random_bytes(12))) ?>">
<?php $first = $o['locations'][0]['id'] ?? ($locations[0]['id'] ?? ''); if ($old && ($old['location_id'] ?? '') !== '') { $first = (string)$old['location_id']; } ?>
<label><?= e(t('receiving.location')) ?> <select name="location_id"><?php foreach ($locations as $l): ?><option value="<?= e($l['id']) ?>"<?= $l['id'] === $first ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
<label><?= e(t('receiving.number')) ?> <input name="delivery_number" type="text" maxlength="60" value="<?= e((string)($old['delivery_number'] ?? '')) ?>"></label>
<?php $pp = $policies[$first] ?? 'recommended'; if ($pp !== 'off'): ?><label><?= e(t('receiving.photo')) ?><?= $pp === 'required' ? ' *' : '' ?> <input name="photo[]" type="file" accept="image/*" capture="environment" multiple<?= $pp === 'required' ? ' required' : '' ?>></label><p class="muted"><?= e(t('receiving.photo_hint_' . $pp)) ?><?= $old ? ' ' . e(t('receiving.photo_again')) : '' ?></p><?php endif; ?>
<div class="scroll"><table class="stack"><thead><tr><th><?= e(t('needs.product')) ?></th><th><?= e(t('receiving.ordered')) ?></th><th><?= e(t('receiving.got')) ?></th><th><?= e(t('receiving.arrived')) ?></th><th><?= e(t('receiving.note')) ?></th></tr></thead><tbody>
<?php /* one block per product on phones (table.stack), so the note field is always on screen */ ?>
<?php foreach ($o['lines'] as $l): $rem = (float)$l['remaining'] > 0; ?><tr><td><strong><?= e($l['product']) ?></strong><?= $l['resale'] ? ' <span class="badge">' . e(t('receiving.resale_tag')) . '</span>' : '' ?></td><td data-label="<?= e(t('receiving.ordered')) ?>"><?= e($l['ordered']) ?> <?= e($l['unit']) ?></td><td data-label="<?= e(t('receiving.got')) ?>"><?= e($l['got']) ?></td>
<td data-label="<?= e(t('receiving.arrived')) ?>"><?php if ($rem): ?><input name="qty[<?= e($l['id']) ?>]" type="text" inputmode="decimal" size="6" placeholder="<?= e($l['remaining']) ?>" value="<?= e((string)($old['qty'][$l['id']] ?? '')) ?>" aria-label="<?= e($l['product']) ?>"><?php else: ?>✓<?php endif; ?></td>
<td data-label="<?= e(t('receiving.note')) ?>"><?php if ($rem): ?><input name="note[<?= e($l['id']) ?>]" type="text" maxlength="500" placeholder="<?= e(t('receiving.note_placeholder')) ?>" value="<?= e((string)($old['note'][$l['id']] ?? '')) ?>" aria-label="<?= e(t('receiving.note') . ': ' . $l['product']) ?>"><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<p class="muted"><?= e(t('receiving.hint')) ?></p>
<?php if (array_filter($o['lines'], fn($l) => $l['resale'] && (float)$l['remaining'] > 0)): ?><label class="check"><input type="checkbox" name="resale_ok" value="1"<?= !empty($old['resale_ok']) ? ' checked' : '' ?>> <?= e(t('receiving.resale_confirm')) ?></label><?php endif; ?>
<label class="check"><input type="checkbox" name="close_remainder" value="1"<?= !empty($old['close_remainder']) ? ' checked' : '' ?>> <?= e(t('receiving.close_remainder')) ?></label>
<p><button class="btn" type="submit" name="asis" value="1"><?= e(t('receiving.as_written')) ?></button> <button class="btn secondary" type="submit"><?= e(t('receiving.save_changes')) ?></button></p>
</form></section>
<?php endforeach; ?>
<?php if ($recent !== []): ?>
<h2><?= e(t('receiving.recent')) ?></h2>
<?php foreach ($recent as $d): ?>
<section class="card"><strong><?= e($d['supplier']) ?></strong> <small class="muted"><?= e($d['order_number']) ?> · <?= e($d['location']) ?> · <?= e(date('d.m. H:i', strtotime($d['received_at']))) ?> · <?= e($d['receiver']) ?><?= $d['delivery_number'] ? ' · ' . e($d['delivery_number']) : '' ?></small>
<?php if ($d['photos'] === []): ?><p class="muted">⚠ <?= e(t('receiving.no_photo')) ?></p><?php endif; ?>
<?php foreach ($d['photos'] as $pid): ?><a href="/media/delivery/<?= e($pid) ?>" target="_blank" rel="noopener"><img src="/media/delivery/<?= e($pid) ?>" alt="<?= e(t('receiving.photo')) ?>" width="96" loading="lazy"></a> <?php endforeach; ?>
<?php if ($canPhoto && count($d['photos']) < 3): ?><form method="post" action="/receiving/delivery/<?= e($d['id']) ?>/photo" enctype="multipart/form-data"><?= csrf_field() ?><input name="photo[]" type="file" accept="image/*" capture="environment" multiple required> <button class="btn secondary" type="submit"><?= e(t('receiving.add_photo')) ?></button></form><?php endif; ?></section>
<?php endforeach; endif; ?>
