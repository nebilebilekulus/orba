<?php
declare(strict_types=1);
// php tests/ShoppingTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/LocationAccess', 'Infra/Needs', 'Infra/Ordering', 'Infra/Receiving', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos', 'Infra/Shopping'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{Migrator, Needs, Ordering, Receiving, Shopping, UserInputException};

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


$n = new Needs($pdo); $o = new Ordering($pdo); $r = new Receiving($pdo);
$s = new Shopping($pdo);
$c = $n->create('o1', 'mB', 'l1', [['product_id' => 'p3', 'quantity' => '2'], ['product_id' => 'p2', 'quantity' => '5']], true, ['l1', 'l2']);
$kafa = $c['created'][0]['item_id']; $hlor = $c['created'][1]['item_id'];
$l = $s->lists('o1', null);
check('before ordering: Kafa waits under pickup supplier Beta, nothing to tick yet', $l['ordered'] === [] && count($l['waiting']) === 1 && $l['waiting'][0]['supplier']['id'] === 's2' && $l['waiting'][0]['products'][0]['product_id'] === 'p3');
$po = $o->placeOrder('o1', 'mB', 's2', [$kafa => '2']);
$l = $s->lists('o1', null);
check('after ordering: the pickup order is on the list with what is owed', $l['waiting'] === [] && count($l['ordered']) === 1 && $l['ordered'][0]['supplier'] === 'Beta' && $l['ordered'][0]['lines'][0]['product'] === 'Kafa' && $l['ordered'][0]['lines'][0]['remaining'] === '2');
$po2 = $o->placeOrder('o1', 'mB', 's1', [$hlor => '5']);
check('a delivery supplier order never appears on the shopping list', count($s->lists('o1', null)['ordered']) === 1);
check('limited by location: a member of another location sees nothing', $s->lists('o1', ['l2'])['ordered'] === []);
$r->receive('o1', 'mB', $po['id'], 'l1', null, [], [], false, ['l1', 'l2'], 'k1');
check('once received it leaves the list', $s->lists('o1', null)['ordered'] === []);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
