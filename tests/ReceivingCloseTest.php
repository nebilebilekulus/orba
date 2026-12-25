<?php
declare(strict_types=1);
// php tests/ReceivingCloseTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
require __DIR__ . '/../src/helpers.php';
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/LocationAccess', 'Infra/Needs', 'Infra/Ordering', 'Infra/Receiving', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos', 'Infra/ItemNotes', 'Infra/PurchaseOrders', 'Infra/Expiry'] as $f) { require __DIR__ . "/../src/$f.php"; }
use Orba\Core\I18n;
use Orba\Infra\{Migrator, Needs, Ordering, PurchaseOrders, MailQueue, Receiving, UserInputException};
I18n::init(__DIR__ . '/../lang', 'sr-Latn');
$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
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

// ---- fixtures: 2 organisations, 3 locations (one inactive), 3 members, products, suppliers
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom'),('u2','kg','Kilogram','kg')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW()),('l2','o1','V','Voždovac',1,NOW(),NOW()),('l3','o1','X','Stari',0,NOW(),NOW()),('l9','o2','Q','Tuđa',1,NOW(),NOW())");
foreach ([['u1', 'a@x.rs', 'Ana'], ['u2', 'b@x.rs', 'Bora'], ['u3', 'c@x.rs', 'Cica']] as [$id, $mail, $name]) { $pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('$id','$mail','x','$name','sr-Latn',1,0,NOW(),NOW())"); }
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','assigned',NOW(),NOW()),('mB','o1','u2','active','all',NOW(),NOW()),('mC','o1','u3','active','assigned',NOW(),NOW())");
$pdo->exec("INSERT INTO membership_location_access (organization_id,membership_id,location_id) VALUES ('o1','mA','l1'),('o1','mA','l3'),('o1','mC','l2')");
$pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('rH','o1','hygienist','Higijeničar',0,NOW()),('rW','o1','waiter','Konobar',0,NOW())");
foreach ([['p1', 'Ariel prašak', 'u1', 1], ['p2', 'Hlor', 'u1', 1], ['p3', 'Kafa', 'u2', 1], ['p4', 'Ugašen', 'u1', 0], ['p5', 'Sapun', 'u1', 1]] as [$id, $n, $u, $act]) { $pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('$id','o1','$u','$n',$act,NOW(),NOW())"); }
$pdo->exec("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('s1','o1','Alfa','delivery',1,NOW(),NOW()),('s2','o1','Beta','pickup',1,NOW(),NOW()),('s3','o1','Gasi','delivery',0,NOW(),NOW())");
$pdo->exec("INSERT INTO product_suppliers (id,organization_id,product_id,supplier_id,order_unit_id,is_preferred,is_active,created_at,updated_at) VALUES ('ps1','o1','p1','s1','u1',1,1,NOW(),NOW()),('ps2','o1','p1','s2','u1',0,1,NOW(),NOW()),('ps3','o1','p3','s2','u2',0,1,NOW(),NOW())");

$n = new Needs($pdo); $o = new Ordering($pdo); $rc = new Receiving($pdo);
$pdo->exec("UPDATE suppliers SET lead_days_max = 2 WHERE id = 's1'");
$mk = function (string $loc, string $prod, string $qty) use ($n) { $r = $n->create('o1', 'mB', $loc, [['product_id' => $prod, 'quantity' => $qty]], true, ['l1', 'l2']); return $r['created'][0]['item_id'] ?? ''; };
$a1 = $mk('l1', 'p1', '6'); $a2 = $mk('l1', 'p2', '2'); $b1 = $mk('l2', 'p1', '4'); $b2 = $mk('l2', 'p5', '1');
$pdo->exec("UPDATE requisition_items SET selected_supplier_id = 's1' WHERE id IN ('$a1','$a2','$b1','$b2')");
$oA = $o->placeOrder('o1', 'mB', 's1', [$a1 => '6', $a2 => '2'])['id'];
$oB = $o->placeOrder('o1', 'mB', 's1', [$b1 => '4', $b2 => '1'])['id'];

$open = $rc->openOrders('o1', null);
$byId = []; foreach ($open as $x) { $byId[$x['id']] = $x; }
check('open orders know where the goods arrive and how old they are', $byId[$oA]['receive_at'] === 'l1' && $byId[$oB]['receive_at'] === 'l2' && $byId[$oA]['home_location'] === 'Zvezdara' && $byId[$oA]['age_days'] === 0 && $byId[$oA]['late'] === false);
$pdo->exec("UPDATE purchase_orders SET ordered_at = DATE_SUB(NOW(), INTERVAL 5 DAY) WHERE id = '$oB'");
$byId = []; foreach ($rc->openOrders('o1', null) as $x) { $byId[$x['id']] = $x; }
check('past the supplier lead time (2 days) the order is late', $byId[$oB]['age_days'] === 5 && $byId[$oB]['late'] === true && $byId[$oA]['late'] === false);
check('a member of one location sees only its orders', array_column($rc->openOrders('o1', ['l1']), 'id') === [$oA]);

// ---- close one order that never arrived
check('a reason is required', err(fn() => $rc->closeUnreceived('o1', 'mB', $oB, 'l2', '  ', ['l1', 'l2'])) === ['receiving.error_note']);
check('a location outside the member\'s own is refused', err(fn() => $rc->closeUnreceived('o1', 'mB', $oB, 'l2', 'nije stiglo', ['l1'])) === ['receiving.error_location']);
$rc->closeUnreceived('o1', 'mB', $oB, 'l2', 'Dobavljač nije isporučio', ['l1', 'l2']);
check('the order is closed', $one('SELECT status FROM purchase_orders WHERE id = ?', [$oB]) === 'received' && array_column($rc->openOrders('o1', null), 'id') === [$oA]);
check('items that got nothing are cancelled', $one('SELECT status FROM requisition_items WHERE id = ?', [$b1]) === 'cancelled' && $one('SELECT status FROM requisition_items WHERE id = ?', [$b2]) === 'cancelled');
check('the reason is in the history', (int)$one("SELECT COUNT(*) FROM requisition_status_history WHERE requisition_item_id = ? AND to_status = 'cancelled' AND reason_code = 'short_delivery'", [$b1]) === 1);
check('nothing was deleted: the delivery exists with zero quantities', (float)$one('SELECT SUM(di.received_quantity) FROM delivery_items di JOIN deliveries d ON d.id = di.delivery_id WHERE d.purchase_order_id = ?', [$oB]) === 0.0);
check('closing a closed order is refused', err(fn() => $rc->closeUnreceived('o1', 'mB', $oB, 'l2', 'x', ['l1', 'l2'])) !== null);

// ---- part arrived, the rest closed: what arrived stays received
$rcv = $one('SELECT id FROM purchase_order_items WHERE purchase_order_id = ? AND product_id = ?', [$oA, 'p1']);
$rcvH = $one('SELECT id FROM purchase_order_items WHERE purchase_order_id = ? AND product_id = ?', [$oA, 'p2']);
$rc->receive('o1', 'mB', $oA, 'l1', 'OT-1', [$rcv => '6', $rcvH => '0'], [$rcvH => 'nije stiglo'], false, ['l1', 'l2'], 'idem-1');
check('one line received, the order stays open', $one('SELECT status FROM requisition_items WHERE id = ?', [$a1]) === 'delivered' && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oA]) === 'ordered');
$rc->closeUnreceived('o1', 'mB', $oA, 'l1', 'Hlor nije stigao', ['l1', 'l2']);
check('received stays received, the missing one is cancelled', $one('SELECT status FROM requisition_items WHERE id = ?', [$a1]) === 'delivered' && $one('SELECT status FROM requisition_items WHERE id = ?', [$a2]) === 'cancelled');

// ---- bulk: only orders older than N days, only the member's locations
$c1 = $mk('l1', 'p3', '1'); $c2 = $mk('l2', 'p3', '1'); $c3 = $mk('l1', 'p2', '1');
$pdo->exec("UPDATE requisition_items SET selected_supplier_id = 's1' WHERE id IN ('$c1','$c2','$c3')");
$oC = $o->placeOrder('o1', 'mB', 's1', [$c1 => '1'])['id']; $oD = $o->placeOrder('o1', 'mB', 's1', [$c2 => '1'])['id']; $oE = $o->placeOrder('o1', 'mB', 's1', [$c3 => '1'])['id'];
$pdo->exec("UPDATE purchase_orders SET ordered_at = DATE_SUB(NOW(), INTERVAL 20 DAY) WHERE id IN ('$oC','$oD')");
check('days must be positive', err(fn() => $rc->closeOlderThan('o1', 'mB', 0, 'x', null, ['l1', 'l2'])) === ['receiving.error_days']);
check('a reason is required for the bulk close too', err(fn() => $rc->closeOlderThan('o1', 'mB', 14, '', null, ['l1', 'l2'])) === ['receiving.error_note']);
$n1 = $rc->closeOlderThan('o1', 'mB', 14, 'Stari prijem nije evidentiran', ['l1'], ['l1']);
check('bulk close touches only the allowed location and only old orders', $n1 === 1 && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oC]) === 'received' && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oD]) === 'ordered' && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oE]) === 'ordered');
$n2 = $rc->closeOlderThan('o1', 'mB', 14, 'Stari prijem nije evidentiran', null, ['l1', 'l2']);
check('then the other location', $n2 === 1 && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oD]) === 'received' && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oE]) === 'ordered');


// ---- v27: who asked, and closing one line (anyone with access to the location)
$e1 = $mk('l1', 'p1', '3'); $e2 = $mk('l1', 'p5', '1'); $e3 = $mk('l2', 'p1', '2');
$pdo->exec("UPDATE requisition_items SET selected_supplier_id = 's1' WHERE id IN ('$e1','$e2','$e3')");
$oF = $o->placeOrder('o1', 'mB', 's1', [$e1 => '3', $e2 => '1'])['id'];
$oG = $o->placeOrder('o1', 'mB', 's1', [$e3 => '2'])['id'];
$ln = []; foreach ($rc->lines('o1', $oF) as $l) { $ln[$l['product_id']] = $l; }
check('each line says who asked and when', count($ln['p1']['requesters']) === 1 && $ln['p1']['requesters'][0]['name'] !== '' && $ln['p1']['requesters'][0]['at'] !== '' && $ln['p1']['closed'] === false);
check('a reason is required for a line', err(fn() => $rc->closeLine('o1', 'mA', $ln['p1']['id'], ' ', ['l1'])) === ['receiving.error_note']);
check('another location cannot close the line', err(fn() => $rc->closeLine('o1', 'mA', $ln['p1']['id'], 'nije stiglo', ['l2'])) === ['receiving.error_location']);
check('unknown line', err(fn() => $rc->closeLine('o1', 'mA', 'nope', 'x', ['l1'])) === ['receiving.error_not_found']);
$rc->closeLine('o1', 'mA', $ln['p1']['id'], 'Nije stigao prašak', ['l1']);
check('the need of that line is cancelled, the other line is untouched', $one('SELECT status FROM requisition_items WHERE id = ?', [$e1]) === 'cancelled' && $one('SELECT status FROM requisition_items WHERE id = ?', [$e2]) === 'ordered_pending_delivery');
check('the history names who closed it and why', (int)$one("SELECT COUNT(*) FROM requisition_status_history WHERE requisition_item_id = ? AND to_status = 'cancelled' AND reason_code = 'short_delivery' AND note = 'Nije stigao prašak' AND changed_by_membership_id = 'mA'", [$e1]) === 1);
$ln = []; foreach ($rc->lines('o1', $oF) as $l) { $ln[$l['product_id']] = $l; }
check('the closed line owes nothing and the order stays open for the other line', $ln['p1']['closed'] === true && $ln['p1']['remaining'] === '0' && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oF]) === 'ordered');
check('closing it again is refused', err(fn() => $rc->closeLine('o1', 'mA', $ln['p1']['id'], 'x', ['l1'])) === ['receiving.error_state']);
$rc->closeLine('o1', 'mA', $ln['p5']['id'], 'Ni ovo nije stiglo', ['l1']);
check('closing the last line closes the order', $one('SELECT status FROM purchase_orders WHERE id = ?', [$oF]) === 'received');
// a line that already received something keeps what arrived
$lg = $rc->lines('o1', $oG)[0];
$rc->receive('o1', 'mB', $oG, 'l2', null, [$lg['id'] => '1'], [$lg['id'] => 'stiglo manje'], false, ['l1', 'l2'], 'idem-g');
$rc->closeLine('o1', 'mA', $lg['id'], 'ostatak neće stići', ['l2']);
check('what arrived stays received', $one('SELECT status FROM requisition_items WHERE id = ?', [$e3]) === 'delivered' && $one('SELECT status FROM purchase_orders WHERE id = ?', [$oG]) === 'received');

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
