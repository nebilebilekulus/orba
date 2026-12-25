<div class="page-head"><div><div class="kicker"><?= e(t('nav.receiving')) ?></div><h1><?= e(t('receiving.title')) ?></h1></div></div>
<?= page_intro('receiving') ?>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if (!empty($warn)): ?><p class="alert warn" role="status"><?= e($warn) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($orders === [] && $filter === ''): ?><p class="muted"><?= e(t('receiving.empty')) ?></p><?php endif; ?>
<?php
$late = 0; foreach ($orders as $o) { if ($o['late']) { $late++; } }
$groups = []; foreach ($orders as $o) { $groups[$o['home_location'] ?? ''][] = $o; } ksort($groups);
$only = count($orders) === 1;
?>
<?php if ($orders !== [] || $filter !== ''): ?>
<div class="ostrip"><span><strong><?= count($orders) ?></strong> <?= e(t('receiving.strip_orders')) ?></span><?php if ($late > 0): ?><span class="pill pill-soon"><?= e(t('receiving.strip_late', ['n' => $late])) ?></span><?php endif; ?></div>
<?php if (count($chips) > 1 || $filter !== ''): ?><nav class="chips" aria-label="<?= e(t('needs.location')) ?>"><a href="/receiving"<?= $filter === '' ? ' aria-current="page"' : '' ?>><?= e(t('ordering.all_locations')) ?></a>
<?php foreach ($chips as $cid => $cname): ?><a href="/receiving?location=<?= e($cid) ?>"<?= $filter === $cid ? ' aria-current="page"' : '' ?>><?= e($cname) ?></a><?php endforeach; ?></nav><?php endif; ?>
<?php endif; ?>
<?php if ($canClose && array_filter($orders, fn($o) => $o['age_days'] >= 7)): ?>
<details class="card card-sub"><summary><?= e(t('receiving.bulk_title')) ?></summary>
<p class="muted"><?= e(t('receiving.bulk_hint')) ?></p>
<form method="post" action="/receiving/close-old" class="pf" data-confirm="<?= e(t('receiving.bulk_confirm')) ?>"><?= csrf_field() ?>
<label><?= e(t('receiving.bulk_older')) ?> <select name="days"><?php foreach ([7, 14, 30, 60] as $d): ?><option value="<?= $d ?>"><?= e(t('receiving.bulk_days', ['n' => $d])) ?></option><?php endforeach; ?></select></label>
<input name="note" type="text" maxlength="500" required placeholder="<?= e(t('receiving.bulk_reason')) ?>" aria-label="<?= e(t('receiving.bulk_reason')) ?>">
<button class="btn danger" type="submit"><?= e(t('receiving.bulk_btn')) ?></button></form></details>
<?php endif; ?>
<?php foreach ($groups as $gname => $list): ?>
<h2 class="loc-title"><?= e($gname !== '' ? $gname : t('receiving.mixed_locations')) ?> <small class="muted"><?= count($list) ?></small></h2>
<?php foreach ($list as $o):
    $old = (is_array($oldInput ?? null) && ($oldInput['order'] ?? '') === $o['id']) ? $oldInput : null; // values kept after a rejected submit
    $fixed = $o['receive_at'] !== null && in_array($o['receive_at'], array_column($locations, 'id'), true) ? $o['receive_at'] : null;
    $first = $fixed ?? ($o['locations'][0]['id'] ?? ($locations[0]['id'] ?? '')); if ($old && ($old['location_id'] ?? '') !== '') { $first = (string)$old['location_id']; }
    $nOpen = count(array_filter($o['lines'], fn($l) => (float)$l['remaining'] > 0)); ?>
<details class="card rec-card" id="o-<?= e($o['id']) ?>"<?= ($old || $only) ? ' open' : '' ?>>
<summary><strong><?= e($o['supplier']) ?></strong> <small class="muted"><?= e($o['order_number']) ?> · <?= e(date('d.m.', strtotime($o['ordered_at']))) ?> · <?= e(t('ordering.n_items', ['n' => $nOpen])) ?></small>
<span class="pill <?= $o['late'] ? 'pill-soon' : 'pill-missing' ?>"><?= e($o['age_days'] === 0 ? t('receiving.today') : t('receiving.age', ['n' => $o['age_days']])) ?><?= $o['late'] ? ' · ' . e(t('receiving.late')) : '' ?></span></summary>
<p class="muted"><?= e(t('ordering.mode_' . $o['mode'])) ?><?= $o['home_location'] ? ' · ' . e($o['home_location']) : '' ?><?= $o['delivery_location_id'] && $o['delivery_location_id'] !== $o['location_id'] ? ' · ' . e(t('receiving.delivery_here')) : '' ?></p>
<form method="post" action="/receiving/<?= e($o['id']) ?>" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="idem" value="<?= e(bin2hex(random_bytes(12))) ?>">
<?php if ($fixed !== null): ?><input type="hidden" name="location_id" value="<?= e($fixed) ?>">
<?php else: ?><label><?= e(t('receiving.location')) ?> <select name="location_id"><?php foreach ($locations as $l): ?><option value="<?= e($l['id']) ?>"<?= $l['id'] === $first ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<label><?= e(t('receiving.number')) ?> <input name="delivery_number" type="text" maxlength="60" value="<?= e((string)($old['delivery_number'] ?? '')) ?>"></label>
<?php $pp = $policies[$first] ?? 'recommended'; if ($pp !== 'off'): ?><label><?= e(t('receiving.photo')) ?><?= $pp === 'required' ? ' *' : '' ?> <input name="photo[]" type="file" accept="image/*" capture="environment" multiple<?= $pp === 'required' ? ' required' : '' ?>></label><p class="muted"><?= e(t('receiving.photo_hint_' . $pp)) ?><?= $old ? ' ' . e(t('receiving.photo_again')) : '' ?></p><?php endif; ?>
<ul class="olist">
<?php foreach ($o['lines'] as $l): $rem = (float)$l['remaining'] > 0; $lid = 'rl-' . preg_replace('/[^a-z0-9-]/i', '', $l['id']);
    $oq = (string)($old['qty'][$l['id']] ?? ''); $on = (string)($old['note'][$l['id']] ?? ''); $ed = (array)($old['exp_date'][$l['id']] ?? []); $eq = (array)($old['exp_qty'][$l['id']] ?? []);
    $panelOpen = $rem && ($oq !== '' || $on !== '' || ($l['has_expiry'] ?? false)); ?>
<li class="oline"><div class="oline-main">
<div class="oline-name"><strong><?= e($l['product']) ?></strong><?= $l['resale'] ? ' <span class="badge">' . e(t('receiving.resale_tag')) . '</span>' : '' ?>
<small class="muted"><?= e(t('receiving.ordered')) ?>: <?= e($l['ordered']) ?> <?= e($l['unit']) ?><?= (float)$l['got'] > 0 ? ' · ' . e(t('receiving.got')) . ': ' . e($l['got']) : '' ?></small>
<?php if ($l['requesters'] !== []): ?><small class="muted"><?= e(t('receiving.requested_by', ['who' => implode(', ', array_map(static fn($x) => $x['name'] . ' (' . date('d.m.', strtotime($x['at'])) . ')', $l['requesters']))])) ?></small><?php endif; ?></div>
<div class="oline-qty"><?php if ($rem): ?><span class="oline-ord"><input name="qty[<?= e($l['id']) ?>]" type="text" inputmode="decimal" size="5" data-remaining="<?= e($l['remaining']) ?>" data-panel="<?= e($lid) ?>" placeholder="<?= e($l['remaining']) ?>" value="<?= e($oq) ?>" aria-label="<?= e(t('receiving.arrived')) ?>: <?= e($l['product']) ?>"> <?= e($l['unit']) ?></span>
<button type="button" class="more-btn" data-more="<?= e($lid) ?>"<?= $panelOpen ? ' data-open="1"' : '' ?> aria-expanded="false" aria-label="<?= e(t('receiving.note')) ?>">⋯</button><?php else: ?><span class="pill phase-delivered">✓</span><?php endif; ?></div></div>
<?php if ($rem): ?><div class="oline-panel" id="<?= e($lid) ?>">
<label><?= e(t('receiving.note')) ?> <input name="note[<?= e($l['id']) ?>]" type="text" maxlength="500" placeholder="<?= e(t('receiving.note_placeholder')) ?>" value="<?= e($on) ?>"></label>
<label><?= e(t('receiving.line_reason')) ?> <span class="pf"><input form="cl-<?= e($lid) ?>" name="note" type="text" maxlength="500" required placeholder="<?= e(t('receiving.bulk_reason')) ?>" aria-label="<?= e(t('receiving.bulk_reason')) ?>"><button class="btn danger" type="submit" form="cl-<?= e($lid) ?>"><?= e(t('receiving.close_line')) ?></button></span></label>
<?php if ($l['has_expiry']): ?><p class="expiry-row"><strong><?= e(t('receiving.expiry_label')) ?></strong></p>
<?php foreach ([0, 1, 2] as $i): ?><span class="exprow"><input type="date" name="exp_date[<?= e($l['id']) ?>][]" value="<?= e((string)($ed[$i] ?? '')) ?>" aria-label="<?= e(t('receiving.expiry_label') . ': ' . $l['product']) ?>"> <input type="text" name="exp_qty[<?= e($l['id']) ?>][]" inputmode="decimal" size="6" placeholder="<?= e(t('receiving.expiry_qty')) ?>" value="<?= e((string)($eq[$i] ?? '')) ?>" aria-label="<?= e(t('receiving.expiry_qty') . ': ' . $l['product']) ?>"></span>
<?php endforeach; endif; ?></div><?php endif; ?></li>
<?php endforeach; ?></ul>
<p class="muted"><?= e(t('receiving.hint')) ?></p>
<?php if (array_filter($o['lines'], fn($l) => $l['has_expiry'] && (float)$l['remaining'] > 0)): ?><p class="muted"><?= e(t('receiving.expiry_hint')) ?></p><?php endif; ?>
<?php if (array_filter($o['lines'], fn($l) => $l['resale'] && (float)$l['remaining'] > 0)): ?><label class="check"><input type="checkbox" name="resale_ok" value="1"<?= !empty($old['resale_ok']) ? ' checked' : '' ?>> <?= e(t('receiving.resale_confirm')) ?></label><?php endif; ?>
<label class="check"><input type="checkbox" name="close_remainder" value="1" data-confirm-check="<?= e(t('receiving.close_confirm')) ?>"<?= !empty($old['close_remainder']) ? ' checked' : '' ?>> <?= e(t('receiving.close_remainder')) ?></label>
<p><button class="btn" type="submit" name="asis" value="1"><?= e(t('receiving.as_written')) ?></button> <button class="btn secondary" type="submit"><?= e(t('receiving.save_changes')) ?></button></p>
</form>
<?php foreach ($o['lines'] as $l): if ((float)$l['remaining'] > 0): $lid = 'rl-' . preg_replace('/[^a-z0-9-]/i', '', $l['id']); ?><form id="cl-<?= e($lid) ?>" method="post" action="/receiving/line/<?= e($l['id']) ?>/close" data-confirm="<?= e(t('receiving.close_line_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="location" value="<?= e($filter) ?>"></form><?php endif; endforeach; ?>
<?php if ($canClose): ?><form method="post" action="/receiving/<?= e($o['id']) ?>/close" class="pf" data-confirm="<?= e(t('receiving.close_one_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="location_id" value="<?= e($first) ?>">
<input name="note" type="text" maxlength="500" required placeholder="<?= e(t('receiving.bulk_reason')) ?>" aria-label="<?= e(t('receiving.bulk_reason')) ?>"><button class="btn danger" type="submit"><?= e(t('receiving.close_one')) ?></button></form><?php endif; ?>
</details>
<?php endforeach; endforeach; ?>
<?php if ($recent !== []): ?>
<details class="card card-sub"><summary><?= e(t('receiving.recent')) ?> (<?= count($recent) ?>)</summary>
<?php foreach ($recent as $d): ?>
<section class="rec-recent"><strong><?= e($d['supplier']) ?></strong> <small class="muted"><?= e($d['order_number']) ?> · <?= e($d['location']) ?> · <?= e(date('d.m. H:i', strtotime($d['received_at']))) ?> · <?= e($d['receiver']) ?><?= $d['delivery_number'] ? ' · ' . e($d['delivery_number']) : '' ?></small>
<?php if ($d['photos'] === []): ?><p class="muted">⚠ <?= e(t('receiving.no_photo')) ?></p><?php endif; ?>
<?php foreach ($d['photos'] as $pid): ?><a href="/media/delivery/<?= e($pid) ?>" target="_blank" rel="noopener"><img src="/media/delivery/<?= e($pid) ?>" alt="<?= e(t('receiving.photo')) ?>" width="96" loading="lazy"></a> <?php endforeach; ?>
<?php if ($canPhoto && count($d['photos']) < 3): ?><form method="post" action="/receiving/delivery/<?= e($d['id']) ?>/photo" enctype="multipart/form-data"><?= csrf_field() ?><input name="photo[]" type="file" accept="image/*" capture="environment" multiple required> <button class="btn secondary" type="submit"><?= e(t('receiving.add_photo')) ?></button></form><?php endif; ?></section>
<?php endforeach; ?></details><?php endif; ?>
<script src="<?= e(asset('more.js')) ?>" defer></script><script src="<?= e(asset('receiving.js')) ?>" defer></script>
