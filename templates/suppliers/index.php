<div class="page-head"><div><div class="kicker"><?= e(t('nav.suppliers')) ?></div><h1><?= e(t('suppliers.title')) ?></h1></div></div>
<?php if ($done): ?><p class="alert ok" role="status"><?= e($done) ?></p><?php endif; ?>
<?php if ($error): ?><p class="alert bad" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="card" method="post" action="/suppliers/apply-confirmed"><?= csrf_field() ?><p><?= e(t('suppliers.confirmed_hint', ['n' => $confirmed])) ?></p><button class="btn" type="submit"><?= e(t('suppliers.confirmed_btn')) ?></button></form>
<div class="card"><div class="scroll"><table><thead><tr><th><?= e(t('suppliers.name')) ?></th><th>PIB</th><th><?= e(t('suppliers.mode')) ?></th><th><?= e(t('suppliers.products')) ?></th><th><?= e(t('suppliers.orders')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr class="<?= $r['is_active'] ? '' : 'inactive' ?>"><td><strong><?= e($r['name']) ?></strong><?= $r['merged_into'] ? '<br><small class="muted">' . e(t('suppliers.was_merged')) . '</small>' : (!$r['is_active'] ? '<br><small class="muted">' . e(t('suppliers.inactive')) . '</small>' : '') ?></td>
<td><?= $r['pib'] ? e($r['pib']) : '<span class="muted">–</span>' ?></td><td><?= e(t('ordering.mode_' . $r['fulfilment_mode'])) ?></td><td><?= (int)$r['products'] ?></td><td><?= (int)$r['orders'] ?></td>
<td><a class="btn secondary" href="/suppliers/<?= e($r['id']) ?>"><?= e(t('suppliers.edit')) ?></a></td></tr><?php endforeach; ?></tbody></table></div></div>
<form class="card" method="post" action="/suppliers/merge"><?= csrf_field() ?><h2><?= e(t('suppliers.merge_title')) ?></h2><p class="muted"><?= e(t('suppliers.merge_hint')) ?></p>
<label><?= e(t('suppliers.merge_drop')) ?> <select name="drop" required><option value=""></option><?php foreach ($rows as $r) if ($r['is_active']): ?><option value="<?= e($r['id']) ?>"><?= e($r['name']) ?></option><?php endif; ?></select></label>
<label><?= e(t('suppliers.merge_keep')) ?> <select name="keep" required><option value=""></option><?php foreach ($rows as $r) if ($r['is_active']): ?><option value="<?= e($r['id']) ?>"><?= e($r['name'] . ($r['pib'] ? ' · ' . $r['pib'] : '')) ?></option><?php endif; ?></select></label>
<button class="btn danger" type="submit"><?= e(t('suppliers.merge_btn')) ?></button></form>
