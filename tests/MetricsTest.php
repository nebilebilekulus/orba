<?php
declare(strict_types=1);
// php tests/MetricsTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/LocationAccess', 'Infra/Needs', 'Infra/Ordering', 'Infra/Receiving', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos', 'Infra/Metrics'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{Metrics, LocationAccess, Migrator, Needs, Ordering, Receiving, UserInputException};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET NAMES utf8mb4');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
function err(callable $f): ?array { try { $f(); } catch (UserInputException $e) { return $e->keys; } return null; }
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s; })();
$one = fn(string $sql, array $a = []) => $q($sql, $a)->fetchColumn();

$n = new Needs($pdo); $o = new Ordering($pdo); $r = new Receiving($pdo);
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW())");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','Ana','sr-Latn',1,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW())");
foreach (['p1', 'p2', 'p3', 'p4'] as $i => $p) { $pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('$p','o1','u1','P$i',1,NOW(),NOW())"); }
$pdo->exec("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('s1','o1','Alfa','delivery',1,NOW(),NOW()),('s2','o1','Beta','delivery',1,NOW(),NOW()),('s3','o1','Nema','delivery',1,NOW(),NOW())");
$n = new Needs($pdo); $o = new Ordering($pdo); $r = new Receiving($pdo);
$k = fn() => bin2hex(random_bytes(8));

check('no orders: empty report', (new Metrics($pdo))->suppliers('o1') === []);
// order 1 (Alfa): need 10 h before the order, received 2 days after the order
$a = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '1']], true, ['l1'])['created'][0]['item_id'];
$o->assignSupplier('o1', 'mA', [$a], 's1', true);
$po1 = $o->placeOrder('o1', 'mA', 's1', [$a => '1']);
$pdo->exec("UPDATE requisitions SET requested_at = DATE_SUB(NOW(), INTERVAL 58 HOUR)");
$pdo->exec("UPDATE purchase_orders SET ordered_at = DATE_SUB(NOW(), INTERVAL 48 HOUR) WHERE id = '{$po1['id']}'");
$r->receive('o1', 'mA', $po1['id'], 'l1', null, [], [], false, ['l1'], $k());
$pdo->exec("UPDATE deliveries SET received_at = DATE_SUB(NOW(), INTERVAL 0 HOUR) WHERE purchase_order_id = '{$po1['id']}'");
// order 2 (Alfa): need 20 h before the order, received 4 days after
$b = $n->create('o1', 'mA', 'l1', [['product_id' => 'p2', 'quantity' => '1']], true, ['l1'])['created'][0]['item_id'];
$o->assignSupplier('o1', 'mA', [$b], 's1', true);
$po2 = $o->placeOrder('o1', 'mA', 's1', [$b => '1']);
$pdo->exec("UPDATE requisitions SET requested_at = DATE_SUB(NOW(), INTERVAL 140 HOUR) WHERE id = (SELECT requisition_id FROM requisition_items WHERE id = '$b')");
$pdo->exec("UPDATE purchase_orders SET ordered_at = DATE_SUB(NOW(), INTERVAL 120 HOUR) WHERE id = '{$po2['id']}'");
$r->receive('o1', 'mA', $po2['id'], 'l1', null, [], [], false, ['l1'], $k());
$pdo->exec("UPDATE deliveries SET received_at = DATE_SUB(NOW(), INTERVAL 24 HOUR) WHERE purchase_order_id = '{$po2['id']}'");
// order 3 (Beta): still open for 5 days, expected 2 days ago -> late
$c = $n->create('o1', 'mA', 'l1', [['product_id' => 'p3', 'quantity' => '1']], true, ['l1'])['created'][0]['item_id'];
$o->assignSupplier('o1', 'mA', [$c], 's2', true);
$po3 = $o->placeOrder('o1', 'mA', 's2', [$c => '1']);
$pdo->exec("UPDATE purchase_orders SET ordered_at = DATE_SUB(NOW(), INTERVAL 5 DAY), expected_delivery_at = DATE_SUB(NOW(), INTERVAL 2 DAY) WHERE id = '{$po3['id']}'");
// order 4 (Beta): ordered 200 days ago and received long ago: outside a 90-day window
$d = $n->create('o1', 'mA', 'l1', [['product_id' => 'p4', 'quantity' => '1']], true, ['l1'])['created'][0]['item_id'];
$o->assignSupplier('o1', 'mA', [$d], 's2', true);
$po4 = $o->placeOrder('o1', 'mA', 's2', [$d => '1']);
$r->receive('o1', 'mA', $po4['id'], 'l1', null, [], [], false, ['l1'], $k());
$pdo->exec("UPDATE purchase_orders SET ordered_at = DATE_SUB(NOW(), INTERVAL 200 DAY) WHERE id = '{$po4['id']}'");

$m = new Metrics($pdo); $rows = $m->suppliers('o1', 90);
$by = array_column($rows, null, 'supplier');
check('suppliers without orders are not listed', !isset($by['Nema']) && count($rows) === 2);
check('Alfa: 2 orders, both received', $by['Alfa']['orders'] === 2 && $by['Alfa']['received'] === 2 && $by['Alfa']['open'] === 0);
check('Alfa: median need->order of 10 h and 20 h = 15 h', $by['Alfa']['need_to_order_h'] === 15.0);
check('Alfa: median order->receipt of 2 d and 4 d = 3 d', $by['Alfa']['order_to_receipt_d'] === 3.0);
check('Beta: one open order 5 days old, late; the 200-day-old one is outside 90 days', $by['Beta']['orders'] === 1 && $by['Beta']['open'] === 1 && $by['Beta']['oldest_open_d'] === 5 && $by['Beta']['late'] === 1 && $by['Beta']['received'] === 0 && $by['Beta']['order_to_receipt_d'] === null);
check('a 365-day window includes the old Beta order', array_column($m->suppliers('o1', 365), null, 'supplier')['Beta']['received'] === 1);
check('another organisation sees nothing', $m->suppliers('o2') === []);
check('median helper', Metrics::median([]) === null && Metrics::median([3, 1, 2]) === 2.0 && Metrics::median([1, 2, 3, 4]) === 2.5);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
