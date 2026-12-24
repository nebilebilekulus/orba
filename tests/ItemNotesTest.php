<?php
declare(strict_types=1);
// php tests/ItemNotesTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/LocationAccess', 'Infra/Needs', 'Infra/Ordering', 'Infra/Receiving', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos', 'Infra/ItemNotes'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{Migrator, Needs, Ordering, Receiving, ItemNotes, UserInputException};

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


$n = new Needs($pdo); $o = new Ordering($pdo); $in = new ItemNotes($pdo);
$c = $n->create('o1', 'mB', 'l1', [['product_id' => 'p3', 'quantity' => '1'], ['product_id' => 'p2', 'quantity' => '5']], true, ['l1', 'l2']);
$kafa = $c['created'][0]['item_id']; $hlor = $c['created'][1]['item_id'];

check('location of an item is found, an unknown id and another organisation give null', $in->locationOf('o1', $kafa) === 'l1' && $in->locationOf('o1', 'nope') === null && $in->locationOf('o2', $kafa) === null);
check('empty note rejected', err(fn() => $in->add('o1', 'mB', $kafa, '   ', false)) === ['ordering.error_note']);
check('501 characters rejected', err(fn() => $in->add('o1', 'mB', $kafa, str_repeat('š', 501), false)) === ['ordering.error_note']);
check('note on an unknown item rejected', err(fn() => $in->add('o1', 'mB', 'nope', 'x', false)) === ['ordering.error_changed']);
check('note on an item of another organisation rejected', err(fn() => $in->add('o2', 'mB', $kafa, 'x', false)) === ['ordering.error_changed']);
$n1 = $in->add('o1', 'mB', $kafa, 'Promenjen dobavljač', true);
$n2 = $in->add('o1', 'mA', $kafa, 'Prolazimo sutra', false);
$f = $in->forItems('o1', [$kafa, $hlor]);
check('notes come oldest first with author and flags', count($f[$kafa]) === 2 && $f[$kafa][0]['body'] === 'Promenjen dobavljač' && $f[$kafa][0]['who'] === 'Bora' && (int)$f[$kafa][0]['for_discussion'] === 1 && $f[$kafa][1]['who'] === 'Ana' && !isset($f[$hlor]));
check('another organisation reads none of them', $in->forItems('o2', [$kafa]) === []);
$in->resolve('o1', 'mA', $n1);
check('resolving keeps the note and stamps it', ($in->forItems('o1', [$kafa])[$kafa][0]['resolved_at'] ?? null) !== null && count($in->forItems('o1', [$kafa])[$kafa]) === 2);
check('resolving twice, or a plain note, is refused', err(fn() => $in->resolve('o1', 'mA', $n1)) === ['ordering.error_changed'] && err(fn() => $in->resolve('o1', 'mA', $n2)) === ['ordering.error_changed']);

$w = $o->worklist('o1', null);
$found = null; foreach ($w['groups'] as $g) foreach ($g['products'] as $p) foreach ($p['lines'] as $l) { if ($l['item_id'] === $kafa) { $found = $l; } }
check('the worklist carries the notes of each line', $found !== null && count($found['notes']) === 2);

// ---- correction: 1 kg -> 1 kom
check('Kafa waits as 1 kg', $one('SELECT unit_id FROM requisition_items WHERE id = ?', [$kafa]) === 'u2');
$o->correct('o1', 'mB', $kafa, '1', 'u1');
check('correction changes the unit', $one('SELECT unit_id FROM requisition_items WHERE id = ?', [$kafa]) === 'u1' && (float)$one('SELECT requested_quantity FROM requisition_items WHERE id = ?', [$kafa]) === 1.0);
check('correction is written to the status history', (int)$one("SELECT COUNT(*) FROM requisition_status_history WHERE requisition_item_id = ? AND reason_code = 'corrected' AND note LIKE '1 kg%1 kom'", [$kafa]) === 1);
$f = $in->forItems('o1', [$kafa])[$kafa];
check('correction is also a note of kind correction', count($f) === 3 && $f[2]['kind'] === 'correction' && str_contains($f[2]['body'], '→'));
$o->correct('o1', 'mB', $kafa, '1,0', 'u1');
check('correcting to the same values writes nothing new', count($in->forItems('o1', [$kafa])[$kafa]) === 3);
check('zero quantity rejected', err(fn() => $o->correct('o1', 'mB', $kafa, '0', 'u1')) === ['needs.error_quantity']);
check('unknown unit rejected', err(fn() => $o->correct('o1', 'mB', $kafa, '1', 'zzz')) === ['ordering.error_unit']);
check('an item of another organisation cannot be corrected', err(fn() => $o->correct('o2', 'mB', $kafa, '2', 'u1')) === ['ordering.error_changed']);
$o->correct('o1', 'mB', $kafa, '2', 'u1'); // Kafa is now 2 kom while a new need for Kafa is 3 kg
$c2 = $n->create('o1', 'mB', 'l2', [['product_id' => 'p3', 'quantity' => '3']], true, ['l1', 'l2']);
$w = $o->worklist('o1', null); $rows = 0; foreach ($w['groups'] as $g) foreach ($g['products'] as $p) { if ($p['product_id'] === 'p3') { $rows++; } }
check('the same product in two units is two rows, never one summed row', $rows === 2);
$po = $o->placeOrder('o1', 'mB', 's2', [$kafa => '2', $c2['created'][0]['item_id'] => '3']);
check('an ordered item can no longer be corrected', err(fn() => $o->correct('o1', 'mB', $kafa, '5', 'u1')) === ['ordering.error_changed']);

// ---- database without the table yet: the worklist still loads
$pdo->exec('DROP TABLE requisition_item_notes');
$c3 = $n->create('o1', 'mB', 'l1', [['product_id' => 'p1', 'quantity' => '1']], true, ['l1', 'l2']);
$w = $o->worklist('o1', null); $ok = false; foreach ($w['groups'] as $g) foreach ($g['products'] as $p) foreach ($p['lines'] as $l) { if ($l['item_id'] === $c3['created'][0]['item_id'] && $l['notes'] === []) { $ok = true; } }
check('without the notes table the worklist loads with no notes', $ok);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
