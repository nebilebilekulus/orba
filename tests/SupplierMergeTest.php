<?php
declare(strict_types=1);
// php tests/SupplierMergeTest.php  (scratch MariaDB, see NeedsFlowTest)
foreach (['Infra/Migrator', 'Infra/UserAdmin', 'Infra/SupplierAdmin'] as $f) { require __DIR__ . "/../src/$f.php"; }
use Orba\Infra\{Migrator, SupplierAdmin, UserInputException};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pdo->exec('SET NAMES utf8mb4');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();
$fail = 0;
function check(string $w, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$ok) { $fail++; } }
function err(callable $f): ?array { try { $f(); } catch (UserInputException $e) { return $e->keys; } return null; }
$one = fn(string $s, array $a = []) => (function () use ($pdo, $s, $a) { $q = $pdo->prepare($s); $q->execute($a); return $q->fetchColumn(); })();

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('p1','o1','u1','Ariel',1,NOW(),NOW()),('p2','o1','u1','Hlor',1,NOW(),NOW())");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','Ana','sr-Latn',1,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW())");
$s = fn(string $id, string $org, string $name, ?string $pib, ?string $phone = null) => $pdo->prepare("INSERT INTO suppliers (id,organization_id,name,pib,phone,fulfilment_mode,is_active,created_at,updated_at) VALUES (?,?,?,?,?,'delivery',1,NOW(),NOW())")->execute([$id, $org, $name, $pib, $phone]);
$s('sa', 'o1', 'ARCADIA TEAM DOO', '105044155'); $s('sb', 'o1', 'Arcadia Team', null, '011111'); $s('sc', 'o1', 'Arkadija', null);
$s('sm', 'o1', 'METRO CASH & CARRY DOO BEOGRAD', '102864104'); $s('sn', 'o1', 'METRO', null);
$s('pl1', 'o1', 'PLAVINAC VINARIJA', null); $s('pl2', 'o1', 'Vinarija Plavinac', null); $s('x', 'o2', 'Tuđi', '123456789');
$pdo->exec("INSERT INTO product_suppliers (id,organization_id,product_id,supplier_id,order_unit_id,is_preferred,is_active,created_at,updated_at) VALUES
 ('l1','o1','p1','sa','u1',0,1,NOW(),NOW()), ('l2','o1','p1','sb','u1',1,1,NOW(),NOW()), ('l3','o1','p2','sb','u1',1,1,NOW(),NOW())");
$pdo->exec("INSERT INTO purchase_orders (id,organization_id,supplier_id,order_number,status,ordered_at,currency,created_by_membership_id,created_at,updated_at) VALUES ('po1','o1','sb','PO-1','ordered',NOW(),'RSD','mA',NOW(),NOW())");
$pdo->exec("INSERT INTO purchase_order_items (id,organization_id,purchase_order_id,product_id,product_supplier_id,quantity,unit_id,created_at) VALUES ('i1','o1','po1','p1','l2',2,'u1',NOW())");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('lo','o1','Z','Z',1,NOW(),NOW())");
$pdo->exec("INSERT INTO requisitions (id,organization_id,location_id,request_number,requested_by_membership_id,requested_at,created_at,updated_at) VALUES ('r1','o1','lo','REQ-1','mA',NOW(),NOW(),NOW())");
$pdo->exec("INSERT INTO requisition_items (id,organization_id,requisition_id,product_id,requested_quantity,unit_id,selected_supplier_id,status,created_at,updated_at) VALUES ('ri','o1','r1','p2',1,'u1','sb','requested',NOW(),NOW())");

$a = new SupplierAdmin($pdo);
check('same supplier refused', err(fn() => $a->merge('o1', null, 'sa', 'sa')) === ['suppliers.error_same']);
check('another organisation\'s supplier refused', err(fn() => $a->merge('o1', null, 'sa', 'x')) === ['suppliers.error_not_found']);
check('nothing changed by refusals', (int)$one("SELECT COUNT(*) FROM supplier_merges") === 0 && (int)$one("SELECT is_active FROM suppliers WHERE id='sb'") === 1);
$m = $a->merge('o1', null, 'sa', 'sb');
check('merge counts: p2 link moved, p1 link was a duplicate', $m === ['links' => 1, 'links_dup' => 1, 'orders' => 1, 'needs' => 1]);
check('duplicate link switched off (not deleted), order line points to the kept link', (int)$one("SELECT is_active FROM product_suppliers WHERE id='l2'") === 0 && $one("SELECT product_supplier_id FROM purchase_order_items WHERE id='i1'") === 'l1');
check('non-conflicting link moved to the kept supplier', $one("SELECT supplier_id FROM product_suppliers WHERE id='l3'") === 'sa');
check('order and need re-pointed', $one("SELECT supplier_id FROM purchase_orders WHERE id='po1'") === 'sa' && $one("SELECT selected_supplier_id FROM requisition_items WHERE id='ri'") === 'sa');
check('merged supplier deactivated, still in the table, recorded', (int)$one("SELECT is_active FROM suppliers WHERE id='sb'") === 0 && $one("SELECT merged_name FROM supplier_merges WHERE merged_supplier_id='sb'") === 'Arcadia Team');
check('kept supplier got the missing phone, kept its PIB', $one("SELECT phone FROM suppliers WHERE id='sa'") === '011111' && $one("SELECT pib FROM suppliers WHERE id='sa'") === '105044155');
check('audit row written', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='supplier.merge' AND entity_id='sa'") === 1);
check('the same duplicate cannot be merged twice', err(fn() => $a->merge('o1', null, 'sa', 'sb')) === ['suppliers.error_merged']);
check('cannot merge into an inactive supplier', err(fn() => $a->merge('o1', null, 'sb', 'sc')) === ['suppliers.error_merged']);

$r = $a->applyConfirmed('o1', null);
check('confirmed list: Arkadija, METRO, Vinarija Plavinac merged; the rest not present', $r === ['merged' => 3, 'skipped' => 4]);
check('Vinarija Plavinac went into PLAVINAC VINARIJA', (int)$one("SELECT COUNT(*) FROM supplier_merges WHERE kept_supplier_id='pl1' AND merged_supplier_id='pl2'") === 1);
check('running it again changes nothing', $a->applyConfirmed('o1', null) === ['merged' => 0, 'skipped' => 7] && (int)$one('SELECT COUNT(*) FROM supplier_merges') === 4);
check('other organisation untouched', (int)$one("SELECT is_active FROM suppliers WHERE id='x'") === 1);

check('update: bad PIB refused', err(fn() => $a->update('o1', 'sa', 'N', '12345', 'delivery', true)) === ['suppliers.error_pib']);
check('update: PIB of another supplier refused', err(fn() => $a->update('o1', 'sm', 'N', '105044155', 'delivery', true)) === ['suppliers.error_pib_taken']);
check('update: bad mode refused', err(fn() => $a->update('o1', 'sa', 'N', null, 'x', true)) === ['suppliers.error_mode']);
check('update: empty name refused', err(fn() => $a->update('o1', 'sa', ' ', null, 'delivery', true)) === ['suppliers.error_name']);
$a->update('o1', 'sa', 'ARCADIA TEAM DOO', '105044155', 'pickup', true);
check('update: pickup saved, own PIB allowed', $one("SELECT fulfilment_mode FROM suppliers WHERE id='sa'") === 'pickup');
check('list shows merged_into for merged ones and counts', (function () use ($a) { $l = array_column($a->list('o1'), null, 'id'); return $l['sb']['merged_into'] === 'sa' && (int)$l['sa']['products'] === 2 && (int)$l['sa']['orders'] === 1; })());
// create
$nid = $a->create('o1', 'mA', '  Nova Firma DOO ', '123456780', 'delivery', '011 222', 'n@x.rs', '1.2.3.4', 'UA');
check('create: stored trimmed, active, with contact data', $one('SELECT name FROM suppliers WHERE id=?', [$nid]) === 'Nova Firma DOO' && (int)$one('SELECT is_active FROM suppliers WHERE id=?', [$nid]) === 1 && $one('SELECT email FROM suppliers WHERE id=?', [$nid]) === 'n@x.rs');
check('create: audited', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='supplier.create' AND entity_id=?", [$nid]) === 1);
check('create: same name (any case) refused', err(fn() => $a->create('o1', 'mA', 'nova firma doo', null, 'delivery', null, null)) === ['suppliers.error_name_taken']);
check('create: same PIB refused', err(fn() => $a->create('o1', 'mA', 'Druga', '123456780', 'delivery', null, null)) === ['suppliers.error_pib_taken']);
check('create: validation (name, PIB, mode, e-mail)', err(fn() => $a->create('o1', 'mA', '', '12', 'x', null, 'nije-mejl')) === ['suppliers.error_name', 'suppliers.error_pib', 'suppliers.error_mode', 'suppliers.error_email']);
check('create: the same name in another organisation is fine; no PIB is fine', $a->create('o2', null, 'Nova Firma DOO', null, 'pickup', null, null) !== '' );
check('created supplier appears in the list', in_array($nid, array_column($a->list('o1'), 'id'), true));

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
