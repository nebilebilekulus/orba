<?php
declare(strict_types=1);
// php tests/NeedsResetTest.php  (scratch MariaDB, see NeedsFlowTest)
foreach (['Infra/Migrator', 'Infra/UserAdmin', 'Infra/NeedsReset'] as $f) { require __DIR__ . "/../src/$f.php"; }
use Orba\Infra\{Migrator, NeedsReset};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pdo->exec('SET NAMES utf8mb4');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();
$fail = 0;
function check(string $w, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$ok) { $fail++; } }
$x = fn(string $s) => $pdo->exec($s);
$one = fn(string $s) => $pdo->query($s)->fetchColumn();

$x("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW())");
$x("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$x("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('us1','a@x.rs','x','Ana','sr-Latn',1,0,NOW(),NOW())");
$x("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','us1','active','all',NOW(),NOW())");
$x("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('lo','o1','Z','Zvezdara',1,NOW(),NOW())");
$x("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('p1','o1','u1','Ariel',1,NOW(),NOW())");
$x("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('sa','o1','Alfa','delivery',1,NOW(),NOW())");
$x("INSERT INTO requisitions (id,organization_id,location_id,request_number,requested_by_membership_id,requested_at,created_at,updated_at) VALUES ('r1','o1','lo','REQ-1','mA',NOW(),NOW(),NOW())");
$x("INSERT INTO requisition_items (id,organization_id,requisition_id,product_id,requested_quantity,unit_id,status,created_at,updated_at) VALUES ('i1','o1','r1','p1',2,'u1','delivered',NOW(),NOW())");
$x("INSERT INTO requisition_status_history (id,organization_id,requisition_item_id,to_status,changed_by_membership_id,changed_at) VALUES ('h1','o1','i1','delivered','mA',NOW())");
$x("INSERT INTO requisition_demand_locks (organization_id,location_id,product_id,created_at) VALUES ('o1','lo','p1',NOW())");
$x("INSERT INTO purchase_orders (id,organization_id,supplier_id,order_number,status,ordered_at,currency,created_by_membership_id,created_at,updated_at) VALUES ('po1','o1','sa','PO-1','ordered',NOW(),'RSD','mA',NOW(),NOW())");
$x("INSERT INTO purchase_order_items (id,organization_id,purchase_order_id,product_id,quantity,unit_id,created_at) VALUES ('poi1','o1','po1','p1',2,'u1',NOW())");
$x("INSERT INTO purchase_order_allocations (id,organization_id,purchase_order_item_id,requisition_item_id,allocated_quantity,created_at) VALUES ('a1','o1','poi1','i1',2,NOW())");
$x("INSERT INTO deliveries (id,organization_id,purchase_order_id,received_at,received_at_location_id,received_by_membership_id,created_at) VALUES ('d1','o1','po1',NOW(),'lo','mA',NOW())");
$x("INSERT INTO delivery_items (id,organization_id,delivery_id,purchase_order_item_id,received_quantity,unit_id,created_at) VALUES ('di1','o1','d1','poi1',2,'u1',NOW())");
$x("INSERT INTO delivery_allocations (id,organization_id,delivery_item_id,requisition_item_id,allocated_received_quantity,destination_location_id,created_at) VALUES ('da1','o1','di1','i1',2,'lo',NOW())");
$dir = sys_get_temp_dir() . '/orba_reset_' . getmypid(); @mkdir($dir . '/delivery-photos/o1', 0777, true); file_put_contents($dir . '/delivery-photos/o1/p1.jpg', 'x');
$x("INSERT INTO delivery_photos (id,organization_id,delivery_id,file_name,bytes,width,height,created_at) VALUES ('ph1','o1','d1','p1.jpg',1,1,1,NOW())");

$reset = new NeedsReset($pdo, $dir);
$pre = $reset->preview();
check('preview counts everything and writes nothing', $pre['requisitions'] === 1 && $pre['delivery_photos'] === 1 && $pre['requisition_demand_locks'] === 1 && (int)$one('SELECT COUNT(*) FROM requisitions') === 1);
check('not blocked before the import', !$reset->blocked());
$del = $reset->run('mA', '127.0.0.1', 'test');
check('everything in the chain is gone', array_sum(array_map(fn($t) => (int)$one("SELECT COUNT(*) FROM `$t`"), NeedsReset::TABLES)) === 0 && $del['deliveries'] === 1);
check('receipt photo file removed from disk', !is_file($dir . '/delivery-photos/o1/p1.jpg'));
check('products, suppliers, people, locations untouched', (int)$one('SELECT COUNT(*) FROM products') === 1 && (int)$one('SELECT COUNT(*) FROM suppliers') === 1 && (int)$one('SELECT COUNT(*) FROM memberships') === 1 && (int)$one('SELECT COUNT(*) FROM locations') === 1);
check('one audit row with the counts', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='needs.reset' AND actor_membership_id='mA' AND before_data LIKE '%\"deliveries\":1%'") === 1);
// after the PROCURA import the tool refuses
$x("INSERT INTO audit_logs (id,organization_id,action,entity_type,created_at) VALUES ('au1','o1','import.procura_active','procura_import',NOW())");
$x("INSERT INTO requisitions (id,organization_id,location_id,request_number,requested_by_membership_id,requested_at,created_at,updated_at) VALUES ('r9','o1','lo','REQ-9','mA',NOW(),NOW(),NOW())");
$threw = false; try { $reset->run('mA'); } catch (RuntimeException $e) { $threw = true; }
check('refused once the import has run, data intact', $reset->blocked() && $threw && (int)$one('SELECT COUNT(*) FROM requisitions') === 1);
echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
