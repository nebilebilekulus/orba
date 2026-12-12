<div class="page-head"><div><div class="kicker"><?= e(t('nav.needs')) ?></div><h1><?= e(t($scopeLoc ? 'needs.scope_location' : 'needs.mine')) ?></h1></div><a class="btn" href="/needs/new"><?= e(t('needs.new')) ?></a></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($warn): ?><div class="alert warn" role="status"><?php foreach (explode("\n", $warn) as $line): ?><div><?= e($line) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($canLoc): ?><p><a href="/needs"<?= $scopeLoc ? '' : ' aria-current="page"' ?>><?= e(t('needs.mine')) ?></a> · <a href="/needs?scope=location"<?= $scopeLoc ? ' aria-current="page"' : '' ?>><?= e(t('needs.scope_location')) ?></a></p><?php endif; ?>
<?php if ($rows === []): ?><p class="muted"><?= e(t('needs.empty')) ?></p><?php else: ?>
<div class="card"><div class="scroll"><table><thead><tr><th><?= e(t('needs.product')) ?></th><th><?= e(t('needs.qty')) ?></th><th><?= e(t('needs.location')) ?></th><th><?= e(t('needs.status')) ?></th><th><?= e(t('needs.when')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $mine = $r['requested_by_membership_id'] === $me; $open = in_array($r['status'], ['requested', 'awaiting_approval'], true); ?>
<tr><td><strong><?= e($r['product']) ?></strong><?= $scopeLoc ? '<br><small class="muted">' . e($r['requester']) . '</small>' : '' ?></td>
<td><?= $r['quantity'] === null ? '–' : e((string)(float)$r['quantity']) . ' ' . e($r['unit']) ?></td><td><?= e($r['location']) ?></td>
<td><?= e(t('status.' . $r['status'])) ?><?= $r['hold_reason_code'] ? '<br><small class="muted">' . e(t('hold.' . $r['hold_reason_code'])) . '</small>' : '' ?></td>
<td><?= e(date('d.m. H:i', strtotime($r['requested_at']))) ?></td>
<td class="actions"><?php if ($r['status'] === 'requested' && ($mine || $canManage)): ?>
<form method="post" action="/needs/<?= e($r['id']) ?>/add" class="inline"><?= csrf_field() ?><input type="hidden" name="scope" value="<?= $scopeLoc ? 'location' : '' ?>"><input name="quantity" type="text" inputmode="decimal" size="4" aria-label="<?= e(t('needs.add_qty')) ?>" placeholder="+"><button class="btn secondary" type="submit"><?= e(t('needs.add')) ?></button></form><?php endif; ?>
<?php if ($r['status'] === 'ordered_pending_delivery' && $canOrder): ?><form method="post" action="/needs/<?= e($r['id']) ?>/cancel" class="inline"><?= csrf_field() ?><input type="hidden" name="scope" value="<?= $scopeLoc ? 'location' : '' ?>"><input name="reason" type="text" maxlength="500" required size="16" placeholder="<?= e(t('needs.cancel_reason')) ?>" aria-label="<?= e(t('needs.cancel_reason')) ?>"><button class="btn danger" type="submit"><?= e(t('needs.cancel')) ?></button></form><?php endif; ?>
<?php if ($open && ($mine || $canManage)): ?><form method="post" action="/needs/<?= e($r['id']) ?>/cancel" class="inline"><?= csrf_field() ?><input type="hidden" name="scope" value="<?= $scopeLoc ? 'location' : '' ?>"><button class="btn danger" type="submit"><?= e(t('needs.cancel')) ?></button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></div><?php endif; ?>
