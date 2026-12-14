<?php
declare(strict_types=1);
// php tests/ProcuraActiveChainTest.php  (scratch MariaDB, see NeedsFlowTest)
foreach (['Infra/Migrator', 'Infra/ProcuraImporter', 'Infra/UserAdmin', 'Infra/ProcuraActiveChain'] as $f) { require __DIR__ . "/../src/$f.php"; }
use Orba\Infra\{Migrator, ProcuraActiveChain};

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
$x("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('us1','a@x.rs','x','Ana Anić','sr-Latn',1,0,NOW(),NOW())");
$x("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','us1','active','all',NOW(),NOW())");
$x("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('lo','o1','Z','Zvezdara',1,NOW(),NOW())");
$x("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('p1','o1','u1','Ariel',1,NOW(),NOW()),('p2','o1','u1','Hlor',1,NOW(),NOW()),('p3','o1','u1','Soda',1,NOW(),NOW())");
$x("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('sa','o1','Alfa DOO','delivery',1,NOW(),NOW()),('sb','o1','Alfa','delivery',1,NOW(),NOW())");
$x("INSERT INTO product_suppliers (id,organization_id,product_id,supplier_id,order_unit_id,is_preferred,is_active,created_at,updated_at) VALUES ('l1','o1','p2','sb','u1',1,1,NOW(),NOW())");

// the PROCURA state: R1 (active + a delivered sibling), R2 (cancelled, finished), R3 (ordered) with PO1 that also serves R4 (delivered), R5 (all finished, own order and receipt)
$req = fn(string $id, string $no) => $x("INSERT INTO requisitions (id,organization_id,location_id,request_number,requested_by_membership_id,requested_at,created_at,updated_at) VALUES ('$id','o1','lo','$no','mA',NOW(),NOW(),NOW())");
$item = fn(string $id, string $r, string $p, string $st, ?string $sup = null) => $x("INSERT INTO requisition_items (id,organization_id,requisition_id,product_id,requested_quantity,unit_id,selected_supplier_id,status,created_at,updated_at) VALUES ('$id','o1','$r','$p',2,'u1'," . ($sup ? "'$sup'" : 'NULL') . ",'$st',NOW(),NOW())");
$hist = fn(string $id, string $i, string $st) => $x("INSERT INTO requisition_status_history (id,organization_id,requisition_item_id,to_status,changed_by_membership_id,changed_at) VALUES ('$id','o1','$i','$st','mA',NOW())");
$req('r1', 'REQ-1'); $req('r2', 'REQ-2'); $req('r3', 'REQ-3'); $req('r4', 'REQ-4'); $req('r5', 'REQ-5');
$item('i1', 'r1', 'p1', 'requested', 'sb'); $item('i2', 'r1', 'p2', 'delivered'); $item('i3', 'r2', 'p3', 'cancelled');
$item('i4', 'r3', 'p2', 'ordered_pending_delivery'); $item('i5', 'r4', 'p3', 'delivered'); $item('i6', 'r5', 'p1', 'delivered');
foreach (['i1' => 'requested', 'i2' => 'delivered', 'i3' => 'cancelled', 'i4' => 'ordered_pending_delivery', 'i5' => 'delivered', 'i6' => 'delivered'] as $i => $st) { $hist("h$i", $i, $st); }
$po = fn(string $id, string $no) => $x("INSERT INTO purchase_orders (id,organization_id,supplier_id,order_number,status,ordered_at,currency,created_by_membership_id,created_at,updated_at) VALUES ('$id','o1','sb','$no','ordered',NOW(),'RSD','mA',NOW(),NOW())");
$po('po1', 'PO-1'); $po('po2', 'PO-2');
$x("INSERT INTO purchase_order_items (id,organization_id,purchase_order_id,product_id,product_supplier_id,quantity,unit_id,created_at) VALUES ('poi1','o1','po1','p2','l1',4,'u1',NOW()),('poi2','o1','po2','p1',NULL,2,'u1',NOW())");
$x("INSERT INTO purchase_order_allocations (id,organization_id,purchase_order_item_id,requisition_item_id,allocated_quantity,created_at) VALUES ('a1','o1','poi1','i4',2,NOW()),('a2','o1','poi1','i5',2,NOW()),('a3','o1','poi2','i6',2,NOW())");
$del = fn(string $id, string $po) => $x("INSERT INTO deliveries (id,organization_id,purchase_order_id,received_at,received_at_location_id,received_by_membership_id,created_at) VALUES ('$id','o1','$po',NOW(),'lo','mA',NOW())");
$del('d1', 'po1'); $del('d2', 'po2');
$x("INSERT INTO delivery_items (id,organization_id,delivery_id,purchase_order_item_id,received_quantity,unit_id,created_at) VALUES ('di1','o1','d1','poi1',2,'u1',NOW()),('di2','o1','d2','poi2',2,'u1',NOW())");
$x("INSERT INTO delivery_allocations (id,organization_id,delivery_item_id,requisition_item_id,allocated_received_quantity,destination_location_id,created_at) VALUES ('da1','o1','di1','i5',2,'lo',NOW()),('da2','o1','di2','i6',2,'lo',NOW())");

$chain = ['requisitions', 'requisition_items', 'requisition_status_history', 'requisition_quantity_adjustments', 'purchase_orders', 'purchase_order_items', 'purchase_order_allocations', 'deliveries', 'delivery_items', 'delivery_allocations'];
function dumpTable(PDO $pdo, string $t): string {
    $rows = $pdo->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) { return ''; }
    $cols = '`' . implode('`, `', array_keys($rows[0])) . '`';
    $vals = array_map(fn($r) => '(' . implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')', $rows);
    return "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $vals) . ";\n";
}
$dump = ''; foreach (array_merge(['organizations', 'users', 'memberships', 'locations', 'products', 'suppliers'], $chain) as $t) { $dump .= dumpTable($pdo, $t); }
$path = sys_get_temp_dir() . '/orba_active_dump.sql'; file_put_contents($path, $dump);
$wipe = function () use ($pdo, $chain) { foreach (array_reverse($chain) as $t) { $pdo->exec("DELETE FROM `$t`"); } $pdo->exec('DELETE FROM requisition_demand_locks'); };
$counts = fn() => array_sum(array_map(fn($t) => (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), $chain));

// ORBA after the freeze: catalog, people, suppliers as they are, plus a merge sb -> sa; no needs yet; the link l1 is gone from ORBA
$wipe();
$x("INSERT INTO supplier_merges (id,organization_id,kept_supplier_id,merged_supplier_id,merged_name,merged_at) VALUES ('mm1','o1','sa','sb','Alfa',NOW())");
$x("DELETE FROM product_suppliers WHERE id='l1'");
$imp = new ProcuraActiveChain($pdo);

$r = $imp->analyze($path);
check('rehearsal: no problems', $r['ok'] && $r['problems'] === []);
check('rehearsal writes nothing to ORBA', $counts() === 0 && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='import.procura_active'") === 0);
check('only active needs seed the chain (i1, i4)', $r['seed_items'] === 2);
check('chain: 3 headers (R1, R3, R4), 4 items; R2 and R5 stay out', $r['tables']['requisitions']['to_import'] === 3 && $r['tables']['requisition_items']['to_import'] === 4);
check('finished items pulled in through a header or a shared order are counted as pulled', $r['pulled']['items'] === 2 && $r['pulled']['requisitions'] === 1);
check('history only for chain items; order, line, allocations, receipt come along', $r['tables']['requisition_status_history']['to_import'] === 4 && $r['tables']['purchase_orders']['to_import'] === 1 && $r['tables']['purchase_order_allocations']['to_import'] === 2 && $r['tables']['deliveries']['to_import'] === 1 && $r['tables']['delivery_allocations']['to_import'] === 1);
check('merged supplier is counted for redirect (need line + order)', $r['redirected_suppliers'] === 2);
check('order line pointing at a link ORBA does not have is counted', $r['unlinked_order_lines'] === 1);
check('status counts of what would be imported', ($r['status_counts']['requested'] ?? 0) === 1 && ($r['status_counts']['delivered'] ?? 0) === 2);

$res = $imp->run($path, 'mA', '127.0.0.1', 'test');
check('import: counts match the rehearsal', $res['imported']['requisition_items'] === 4 && $res['imported']['purchase_orders'] === 1 && $res['imported']['delivery_items'] === 1);
check('supplier redirected to the kept one on the need line and the order', $one("SELECT selected_supplier_id FROM requisition_items WHERE id='i1'") === 'sa' && $one("SELECT supplier_id FROM purchase_orders WHERE id='po1'") === 'sa');
check('missing product-supplier link becomes NULL, the line itself is kept', (int)$one("SELECT COUNT(*) FROM purchase_order_items WHERE id='poi1' AND product_supplier_id IS NULL") === 1);
check('finished chains were not imported', (int)$one("SELECT COUNT(*) FROM requisitions WHERE id IN ('r2','r5')") === 0 && (int)$one("SELECT COUNT(*) FROM purchase_orders WHERE id='po2'") === 0);
check('duplicate-need locks exist for the open items only', (int)$one('SELECT COUNT(*) FROM requisition_demand_locks') === 2);
check('one audit row with the file hash', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='import.procura_active' AND actor_membership_id='mA' AND after_data LIKE '%" . $r['file_sha256'] . "%'") === 1);
check('products, suppliers and links untouched (3 products, 2 suppliers, 0 links)', (int)$one('SELECT COUNT(*) FROM products') === 3 && (int)$one('SELECT COUNT(*) FROM suppliers') === 2 && (int)$one('SELECT COUNT(*) FROM product_suppliers') === 0);

$again = $imp->analyze($path);
check('second rehearsal: everything is already there, nothing to import', array_sum(array_column($again['tables'], 'to_import')) === 0 && array_sum(array_column($again['tables'], 'already')) === 18 && $again['ok']);
$before = $counts(); $imp->run($path);
check('second run inserts nothing', $counts() === $before);

// a product that ORBA does not have: listed with its name, nothing written
$wipe(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0'); $x("DELETE FROM products WHERE id='p3'"); $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$r = $imp->analyze($path);
check('missing product is a problem and is named', !$r['ok'] && count($r['missing']) === 1 && $r['missing'][0]['kind'] === 'products' && $r['missing'][0]['name'] === 'Soda' && $r['missing'][0]['uses'] === 1);
$threw = false; try { $imp->run($path); } catch (RuntimeException $e) { $threw = true; }
check('run refuses and writes nothing', $threw && $counts() === 0);
$x("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('p3','o1','u1','Soda',1,NOW(),NOW())");

// a missing person
$pdo->exec('SET FOREIGN_KEY_CHECKS=0'); $x("DELETE FROM memberships WHERE id='mA'"); $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$r = $imp->analyze($path);
$m = array_values(array_filter($r['missing'], fn($q) => $q['kind'] === 'memberships'));
check('missing person is named from the dump (name only)', !$r['ok'] && $m && $m[0]['name'] === 'Ana Anić');
$x("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','us1','active','all',NOW(),NOW())");

// ORBA already uses the request number / has an open need for the same product at the same location
$x("INSERT INTO requisitions (id,organization_id,location_id,request_number,requested_by_membership_id,requested_at,created_at,updated_at) VALUES ('rx','o1','lo','REQ-1','mA',NOW(),NOW(),NOW())");
$x("INSERT INTO requisition_items (id,organization_id,requisition_id,product_id,requested_quantity,unit_id,status,created_at,updated_at) VALUES ('ix','o1','rx','p1',1,'u1','requested',NOW(),NOW())");
$r = $imp->analyze($path);
check('number collision is blocking', !$r['ok'] && $r['collisions']['requisitions'] === 1);
check('an open need for the same product and location in ORBA is blocking and named', $r['open_duplicates'] !== [] && $r['open_duplicates'][0]['product'] === 'Ariel' && $r['open_duplicates'][0]['location'] === 'Zvezdara');
$x("UPDATE requisition_items SET status='cancelled' WHERE id='ix'"); $x("UPDATE requisitions SET request_number='REQ-X' WHERE id='rx'");
$r = $imp->analyze($path);
check('after cancelling the ORBA test need and renumbering, the rehearsal is clean', $r['ok']);
check('ORBA needs outside the chain are reported, not touched', $r['orba_open_not_in_chain'] === 0 && (int)$one("SELECT COUNT(*) FROM requisition_items WHERE id='ix'") === 1);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
