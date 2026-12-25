<?php
declare(strict_types=1);
// php tests/OrderPerLocationTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
require __DIR__ . '/../src/helpers.php';
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/LocationAccess', 'Infra/Needs', 'Infra/Ordering', 'Infra/Receiving', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos', 'Infra/ItemNotes', 'Infra/PurchaseOrders'] as $f) { require __DIR__ . "/../src/$f.php"; }
use Orba\Core\I18n;
use Orba\Infra\{Migrator, Needs, Ordering, PurchaseOrders, MailQueue, UserInputException};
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

$n = new Needs($pdo); $o = new Ordering($pdo); $po = new PurchaseOrders($pdo);
$pdo->exec("UPDATE suppliers SET email = 'alfa@dobavljac.rs', contact_name = 'Pera' WHERE id = 's1'");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,address,is_active,created_at,updated_at) VALUES ('l4','o1','E','Zemun','Glavna 1',1,NOW(),NOW())");
$mk = function (string $loc, string $prod, string $qty) use ($n) { $r = $n->create('o1', 'mB', $loc, [['product_id' => $prod, 'quantity' => $qty]], true, ['l1', 'l2', 'l4']); if ($r['created'] === []) { fwrite(STDERR, "mk failed $loc $prod: " . json_encode($r['conflicts']) . "\n"); } return $r['created'][0]['item_id'] ?? ''; };
$a1 = $mk('l1', 'p1', '6'); $a2 = $mk('l2', 'p1', '4'); $a3 = $mk('l1', 'p2', '2');
$pdo->exec("UPDATE requisition_items SET selected_supplier_id = 's1' WHERE id IN ('$a1','$a2','$a3')");

$w = $o->worklist('o1', null);
$g = null; foreach ($w['groups'] as $x) { if (($x['supplier']['id'] ?? '') === 's1') { $g = $x; } }
check('worklist: supplier details travel with the group', $g !== null && $g['supplier']['email'] === 'alfa@dobavljac.rs' && array_key_exists('lead_min', $g['supplier']));
check('worklist: one block per location', $g !== null && count($g['locations']) === 2 && $g['locations'][0]['name'] === 'Voždovac' && $g['locations'][1]['name'] === 'Zvezdara');
$call = null; foreach ($g['call'] as $c) { if ($c['name'] === 'Ariel prašak') { $call = $c; } }
check('call summary: 10 = 6 + 4', $call !== null && (float)$call['total'] === 10.0 && $call['parts'] == ['Zvezdara' => 6.0, 'Voždovac' => 4.0]);

// ---- only one location is ordered; its order gets the location and the channel
$q = [$a1 => '6', $a2 => '4', $a3 => '2'];
$only = $o->onlyLocation('o1', $q, 'l1');
check('onlyLocation keeps just that location', array_keys($only) === [$a1, $a3] || array_keys($only) === [$a3, $a1]);
check('onlyLocation with nothing allowed gives nothing', $o->onlyLocation('o1', $q, []) === [] && $o->onlyLocation('o1', $q, 'l9') === []);
$r = $o->placeOrder('o1', 'mB', 's1', $only, 'phone');
check('one order for one location', count($r['orders']) === 1 && $r['items'] === 2 && $r['orders'][0]['location_id'] === 'l1');
$row = $pdo->query("SELECT location_id, delivery_location_id, channel FROM purchase_orders WHERE id = '{$r['id']}'")->fetch(PDO::FETCH_ASSOC);
check('order stores location, no delivery place, channel', $row['location_id'] === 'l1' && $row['delivery_location_id'] === null && $row['channel'] === 'phone');
check('the other location still waits', $one('SELECT status FROM requisition_items WHERE id = ?', [$a2]) === 'requested' && $one('SELECT status FROM requisition_items WHERE id = ?', [$a1]) === 'ordered_pending_delivery');

// ---- a mixed call still gives one order per location
$b1 = $mk('l1', 'p5', '1'); $b2 = $mk('l2', 'p5', '1'); $pdo->exec("UPDATE requisition_items SET selected_supplier_id = 's1' WHERE id IN ('$b1','$b2')");
$r2 = $o->placeOrder('o1', 'mB', 's1', [$b1 => '1', $b2 => '1']);
check('a mixed call splits into one order per location', count($r2['orders']) === 2 && $r2['orders'][0]['number'] !== $r2['orders'][1]['number'] && (int)$one('SELECT COUNT(DISTINCT location_id) FROM purchase_orders WHERE id IN (?, ?)', [$r2['orders'][0]['id'], $r2['orders'][1]['id']]) === 2);

// ---- everything to one delivery location: one order, with the split listed
$c1 = $mk('l1', 'p3', '3'); $c2 = $mk('l2', 'p3', '2'); $pdo->exec("UPDATE requisition_items SET selected_supplier_id = 's1' WHERE id IN ('$c1','$c2')");
$r3 = $o->placeOrder('o1', 'mB', 's1', [$c1 => '3', $c2 => '2'], 'email', 'l4');
$row3 = $pdo->query("SELECT location_id, delivery_location_id, channel FROM purchase_orders WHERE id = '{$r3['id']}'")->fetch(PDO::FETCH_ASSOC);
check('delivery to one place: a single order for that location', count($r3['orders']) === 1 && $row3['location_id'] === 'l4' && $row3['delivery_location_id'] === 'l4' && $row3['channel'] === 'email');
check('both requests are allocated to that one order', (int)$one('SELECT COUNT(*) FROM purchase_order_allocations a JOIN purchase_order_items i ON i.id = a.purchase_order_item_id WHERE i.purchase_order_id = ?', [$r3['id']]) === 2);

// ---- validation
$d1 = $mk('l4', 'p1', '1'); $pdo->exec("UPDATE requisition_items SET selected_supplier_id = 's1' WHERE id = '$d1'");
check('unknown channel rejected', err(fn() => $o->placeOrder('o1', 'mB', 's1', [$d1 => '1'], 'pigeon')) === ['ordering.error_channel']);
check('delivery location of another organisation rejected', err(fn() => $o->placeOrder('o1', 'mB', 's1', [$d1 => '1'], 'phone', 'l9')) === ['ordering.error_location']);
check('nothing was ordered by the failed calls', $one('SELECT status FROM requisition_items WHERE id = ?', [$d1]) === 'requested');

// ---- the order document
$doc = $po->find('o1', $r3['id']);
check('document: supplier, locations, items', $doc !== null && $doc['supplier'] === 'Alfa' && $doc['location'] === 'Zemun' && $doc['delivery_location'] === 'Zemun' && count($doc['items']) === 1 && count($doc['split']) === 2);
$txt = PurchaseOrders::text($doc);
check('text carries number, delivery address, quantity and the split', str_contains($txt, $doc['order_number']) && str_contains($txt, 'Glavna 1') && str_contains($txt, 'Kafa: 5 kg') && str_contains($txt, 'Zvezdara · Kafa: 3 kg') && str_contains($txt, 'Voždovac · Kafa: 2 kg'));
$doc1 = $po->find('o1', $r['id']);
check('text of a single-location order has no split block', !str_contains(PurchaseOrders::text($doc1), t('po.doc_split')));
check('another organisation cannot read the order', $po->find('o2', $r3['id']) === null);
check('a member limited to other locations cannot read it', $po->find('o1', $r['id'], ['l2']) === null && $po->find('o1', $r['id'], ['l1']) !== null);

// ---- e-mail
$po->email('o1', $r['id'], null);
$m = $pdo->query("SELECT to_email, to_name, subject, body_text, status FROM mail_queue")->fetchAll(PDO::FETCH_ASSOC);
check('mail is queued for the supplier address', count($m) === 1 && $m[0]['to_email'] === 'alfa@dobavljac.rs' && $m[0]['to_name'] === 'Pera' && $m[0]['status'] === 'pending' && str_contains($m[0]['subject'], $doc1['order_number']) && str_contains($m[0]['body_text'], 'Ariel prašak'));
check('the order remembers when and where it was e-mailed', $one('SELECT emailed_to FROM purchase_orders WHERE id = ?', [$r['id']]) === 'alfa@dobavljac.rs' && $one('SELECT emailed_at FROM purchase_orders WHERE id = ?', [$r['id']]) !== null);
$po->email('o1', $r['id'], null);
check('sending again queues another message', (int)$one('SELECT COUNT(*) FROM mail_queue') === 2);
$pdo->exec("UPDATE suppliers SET email = NULL WHERE id = 's1'");
check('no supplier e-mail: refused', err(fn() => $po->email('o1', $r['id'], null)) === ['po.error_no_email']);
$pdo->exec("UPDATE suppliers SET email = 'not-an-address' WHERE id = 's1'");
check('invalid e-mail: refused', err(fn() => $po->email('o1', $r['id'], null)) === ['po.error_no_email']);
check('unknown order: refused', err(fn() => $po->email('o1', 'nope', null)) === ['po.error_not_found']);
check('another location: refused', err(fn() => $po->email('o1', $r['id'], ['l2'])) === ['po.error_not_found']);

// ---- helpers
check('safe_back accepts only paths inside the app', safe_back('/products?q=x') === '/products?q=x' && safe_back('//evil.com') === '' && safe_back('https://evil.com') === '' && safe_back('/\\evil.com') === '' && safe_back("/a\r\nb") === '' && safe_back(null) === '');
check('asset() adds a version taken from the file', preg_match('#^/assets/app\.css\?v=\d+$#', asset('app.css')) === 1 && asset('nope.css') === '/assets/nope.css?v=0');

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
