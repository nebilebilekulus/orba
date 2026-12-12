<?php
declare(strict_types=1);
// php tests/ProcurementDataTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/ProductSearch', 'Infra/ImageEncoder', 'Infra/PriceAge', 'Infra/ProductAdmin', 'Infra/Needs', 'Infra/Ordering', 'Infra/Notifier', 'Infra/Approvals'] as $f) { require __DIR__ . "/../src/$f.php"; }
\Orba\Core\I18n::init(__DIR__ . '/../lang', 'sr-Latn');

use Orba\Infra\{Approvals, Migrator, Needs, Ordering, PriceAge, ProductAdmin, UserInputException};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET NAMES utf8mb4');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
// state before migration 0011: a role that manages orders, one that manages the organisation, one that does neither; a priced product
$m = new Migrator($pdo, __DIR__ . '/../database/migrations');
$m->run();
$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
function err(callable $f): ?array { try { $f(); } catch (UserInputException $e) { return $e->keys; } return null; }
$one = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchColumn(); })();

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW())");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','Ana','sr-Latn',1,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW())");
foreach ([['p1', 'Coca Cola'], ['p2', 'Sapun'], ['p3', 'Hlor']] as [$id, $n]) { $pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('$id','o1','u1','$n',1,NOW(),NOW())"); }
$pa = new ProductAdmin($pdo, ''); $ag = new PriceAge($pdo); $needs = new Needs($pdo);

// ---- the migration's permission step on a database that already has roles
check('migration seeded the pricing.manage permission once', (int)$one("SELECT COUNT(*) FROM permissions WHERE code='pricing.manage'") === 1);

// ---- price entries
check('price: empty, zero or garbage refused', err(fn() => $pa->setPrice('o1', 'mA', 'p1', '')) === ['products.error_price'] && err(fn() => $pa->setPrice('o1', 'mA', 'p1', '0')) === ['products.error_price'] && err(fn() => $pa->setPrice('o1', 'mA', 'p1', 'x')) === ['products.error_price']);
check('price with thousands separators is refused and nothing is recorded', err(fn() => $pa->setPrice('o1', 'mA', 'p1', '1.250,5')) === ['products.error_price'] && $one("SELECT COUNT(*) FROM product_price_history") == 0);
$pa->setPrice('o1', 'mA', 'p1', '100,5', '1.1.1.1', 'UA');
$f = $pa->find('o1', 'p1');
check('price stored, dated now, status ok, one history row, audited', $f['indicative_price'] === '100.50' && $f['price_age'] === 'ok' && $f['price_entered_at'] !== null && (int)$one("SELECT COUNT(*) FROM product_price_history WHERE product_id='p1'") === 1 && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.price'") === 1);
$pdo->exec("UPDATE product_attributes SET price_entered_at = DATE_SUB(NOW(), INTERVAL 70 DAY) WHERE product_id='p1'");
check('70 days old: orange', $pa->find('o1', 'p1')['price_age'] === 'warn');
$pa->setPrice('o1', 'mA', 'p1', '100.50');
check('the same price again is a confirmation: date renewed, new history row, audit says confirmed', $pa->find('o1', 'p1')['price_age'] === 'ok' && (int)$one("SELECT COUNT(*) FROM product_price_history WHERE product_id='p1'") === 2 && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.price' AND after_data LIKE '%\"confirmed\":true%'") === 1);
$pdo->exec("UPDATE product_attributes SET price_entered_at = DATE_SUB(NOW(), INTERVAL 100 DAY) WHERE product_id='p1'");
check('100 days old: red', $pa->find('o1', 'p1')['price_age'] === 'alert');
check('a product without a price is "none"', $pa->find('o1', 'p2')['price_age'] === 'none');
check('history lists newest first with who', count($pa->priceHistory('o1', 'p1')) === 2 && $pa->priceHistory('o1', 'p1')[0]['who'] === 'Ana');
check('legacy setAttributes also records the entry', (function () use ($pa, $pdo) { $pa->setAttributes('o1', 'mA', 'p2', '40', false); return (int)$pdo->query("SELECT COUNT(*) FROM product_price_history WHERE product_id='p2'")->fetchColumn() === 1 && $pa->find('o1', 'p2')['price_age'] === 'ok'; })());
check('another organisation: product not found', err(fn() => $pa->setPrice('o2', null, 'p1', '5')) === ['products.error_not_found']);

// ---- resale flag does not touch the price
$d = $pa->find('o1', 'p1')['price_entered_at'];
$pa->setResale('o1', 'mA', 'p1', true);
$g = $pa->find('o1', 'p1');
check('setResale keeps price and its date', $g['for_resale'] === 1 && $g['indicative_price'] === '100.50' && $g['price_entered_at'] === $d);

// ---- age settings
check('default thresholds: 2 and 3 months', $ag->get('o1') === PriceAge::DEFAULTS);
$ag->save('o1', 'mA', ['warn_enabled' => '1', 'warn_value' => '30', 'warn_unit' => 'days', 'alert_enabled' => '1', 'alert_value' => '60', 'alert_unit' => 'days'], '1.1.1.1', 'UA');
$pdo->exec("UPDATE product_attributes SET price_entered_at = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE product_id='p1'");
check('thresholds in days apply (40 days = orange, 70 = red)', $pa->find('o1', 'p1')['price_age'] === 'warn' && ($pdo->exec("UPDATE product_attributes SET price_entered_at = DATE_SUB(NOW(), INTERVAL 70 DAY) WHERE product_id='p1'") >= 0) && $pa->find('o1', 'p1')['price_age'] === 'alert');
$ag->save('o1', 'mA', ['warn_enabled' => '1', 'warn_value' => '30', 'warn_unit' => 'days', 'alert_unit' => 'months', 'alert_value' => '3']);
check('the red threshold can be switched off', $pa->find('o1', 'p1')['price_age'] === 'warn' && $ag->get('o1')['alert_enabled'] === 0);
$ag->save('o1', 'mA', ['warn_unit' => 'months', 'warn_value' => '2', 'alert_unit' => 'months', 'alert_value' => '3']);
check('both off: never coloured', $pa->find('o1', 'p1')['price_age'] === 'ok');
check('bad unit, zero or too long, and red shorter than orange are refused', err(fn() => $ag->save('o1', null, ['warn_enabled' => '1', 'warn_value' => '1', 'warn_unit' => 'years'])) === ['settings.age_error'] && err(fn() => $ag->save('o1', null, ['warn_enabled' => '1', 'warn_value' => '0', 'warn_unit' => 'days'])) === ['settings.age_error'] && err(fn() => $ag->save('o1', null, ['warn_enabled' => '1', 'warn_value' => '3', 'warn_unit' => 'months', 'alert_enabled' => '1', 'alert_value' => '2', 'alert_unit' => 'months'])) === ['settings.age_order']);
check('settings audited, unchanged save writes nothing more', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='settings.price_age'") === 3);
$ag->save('o1', 'mA', ['warn_enabled' => '1', 'warn_value' => '2', 'warn_unit' => 'months', 'alert_enabled' => '1', 'alert_value' => '3', 'alert_unit' => 'months']);
$c1 = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='settings.price_age'");
$ag->save('o1', 'mA', ['warn_enabled' => '1', 'warn_value' => '2', 'warn_unit' => 'months', 'alert_enabled' => '1', 'alert_value' => '3', 'alert_unit' => 'months']);
check('saving the same values again adds no audit row', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='settings.price_age'") === $c1);

// ---- minimum stock and standard quantity
$pa->setStockRules('o1', 'mA', 'p1', '1', '1');
$g = $pa->find('o1', 'p1');
check('stock rules stored; price untouched', $g['minimum_stock'] === '1.00' && $g['standard_quantity'] === '1.00' && $g['indicative_price'] === '100.50');
check('stock rules: negative, zero, text refused', err(fn() => $pa->setStockRules('o1', 'mA', 'p1', '-1', '')) === ['products.error_stock_rule'] && err(fn() => $pa->setStockRules('o1', 'mA', 'p1', '0', '')) === ['products.error_stock_rule'] && err(fn() => $pa->setStockRules('o1', 'mA', 'p1', 'x', '')) === ['products.error_stock_rule']);
$pa->setStockRules('o1', 'mA', 'p3', '', '6');
check('either rule alone is fine; empty clears', $pa->find('o1', 'p3')['minimum_stock'] === null && $pa->find('o1', 'p3')['standard_quantity'] === '6.00');
$c2 = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.stock_rules'");
$pa->setStockRules('o1', 'mA', 'p3', '', '6');
check('same rules again: no audit row', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.stock_rules'") === $c2);

// ---- expected quantity (the Coca-Cola example: minimum 1 crate, standard 1 crate)
check('expected: running low = standard, out = minimum + standard, no level = the larger case', Needs::expected('1', '1', 'low') === 1.0 && Needs::expected('1', '1', 'out') === 2.0 && Needs::expected('1', '1', null) === 2.0);
check('expected: one rule alone, none at all', Needs::expected('4', null, 'low') === 4.0 && Needs::expected(null, '6', 'out') === 6.0 && Needs::expected(null, null, 'low') === null && Needs::expected('', '', null) === null);

// ---- levels on needs
$r = $needs->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'level' => 'out']], false, ['l1']);
check('a need keeps its level', $one("SELECT stock_level FROM requisition_items WHERE id=?", [$r['created'][0]['item_id']]) === 'out');
check('an unknown level is refused', err(fn() => $needs->create('o1', 'mA', 'l1', [['product_id' => 'p2', 'level' => 'lots']], false, ['l1'])) === ['needs.error_level']);
$r2 = $needs->create('o1', 'mA', 'l1', [['product_id' => 'p3', 'level' => 'low'], ['product_id' => 'p2']], false, ['l1']);
check('no level stays empty; list shows the level', count($r2['created']) === 2 && in_array('out', array_column($needs->list('o1', null, 'mA'), 'stock_level'), true));

// ---- procurement worklist: level, minimum/standard and the suggested quantity
$w = (new Ordering($pdo))->worklist('o1', null);
$lines = [];
foreach ($w['groups'] as $g) { foreach ($g['products'] as $p) { foreach ($p['lines'] as $l) { $lines[$p['product_id']] = [$l, $p]; } } }
check('worklist: out on Coca-Cola suggests 2 (minimum + standard)', $lines['p1'][0]['level'] === 'out' && $lines['p1'][0]['expected'] === 2.0 && $lines['p1'][1]['minimum'] === '1.00');
check('worklist: running low on Hlor suggests the standard 6; no rule, no suggestion', $lines['p3'][0]['expected'] === 6.0 && $lines['p2'][0]['expected'] === null);

// ---- approvals: a red price in the basket is flagged
$pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('rM','o1','management','Management',0,NOW())");
$ap = new Approvals($pdo);
$ap->setRule('o1', 'mA', true, '', 'membership', 'mA');
$pdo->exec("UPDATE product_attributes SET price_entered_at = DATE_SUB(NOW(), INTERVAL 200 DAY) WHERE product_id='p1'");
$pdo->exec("UPDATE requisition_items SET status = 'cancelled'"); $pdo->exec('DELETE FROM requisition_demand_locks');
$r3 = $needs->create('o1', 'mA', 'l1', [['product_id' => 'p2']], false, ['l1'], '', '', null, static fn() => 'awaiting_approval');
$r4 = $needs->create('o1', 'mA', 'l1', [['product_id' => 'p1']], false, ['l1'], '', '', null, static fn() => 'awaiting_approval');
$stale = array_column($ap->pending('o1'), 'stale');
check('pending baskets carry the count of out-of-date prices', in_array(1, $stale, true) && in_array(0, $stale, true));

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
