<?php
declare(strict_types=1);
// php tests/ProcuraCompareTest.php  (scratch MariaDB, see NeedsFlowTest)
foreach (['Infra/Migrator', 'Infra/ProcuraImporter', 'Infra/UserAdmin', 'Infra/SupplierAdmin', 'Infra/ProcuraCompare'] as $f) { require __DIR__ . "/../src/$f.php"; }
use Orba\Infra\{Migrator, ProcuraCompare, SupplierAdmin};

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
$x("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','Ana; \"Ž\" \\\\ O''B','sr-Latn',1,0,NOW(),NOW())");
$x("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW())");
$x("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('lo','o1','Z','Z',1,NOW(),NOW())");
$x("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('p1','o1','u1','Ariel',1,NOW(),NOW()),('p2','o1','u1','Hlor',1,NOW(),NOW())");
$x("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('sa','o1','Alfa DOO','delivery',1,NOW(),NOW()),('sb','o1','Alfa','delivery',1,NOW(),NOW())");
$x("INSERT INTO product_suppliers (id,organization_id,product_id,supplier_id,order_unit_id,is_preferred,is_active,created_at,updated_at) VALUES ('l1','o1','p1','sb','u1',1,1,NOW(),NOW())");
$x("INSERT INTO requisitions (id,organization_id,location_id,request_number,requested_by_membership_id,requested_at,created_at,updated_at) VALUES ('r1','o1','lo','REQ-1','mA',NOW(),NOW(),NOW())");
$x("INSERT INTO requisition_items (id,organization_id,requisition_id,product_id,requested_quantity,unit_id,selected_supplier_id,status,created_at,updated_at) VALUES ('i1','o1','r1','p1',2,'u1','sb','requested',NOW(),NOW()),('i2','o1','r1','p2',1,'u1',NULL,'requested',NOW(),NOW())");
$x("INSERT INTO purchase_orders (id,organization_id,supplier_id,order_number,status,ordered_at,currency,created_by_membership_id,created_at,updated_at) VALUES ('po1','o1','sb','PO-1','ordered',NOW(),'RSD','mA',NOW(),NOW())");

$x("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('rP','o1','employee','Zaposleni',1,NOW())");
$x("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','mA','rP')");
// a "PROCURA dump" produced from the current content, in phpMyAdmin style (column list, quoted strings)
function dumpTable(PDO $pdo, string $t): string {
    $rows = $pdo->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) { return ''; }
    $cols = '`' . implode('`, `', array_keys($rows[0])) . '`';
    $vals = array_map(fn($r) => '(' . implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')', $rows);
    return "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $vals) . ";\n";
}
$tables = ['organizations', 'users', 'memberships', 'roles', 'membership_roles', 'locations', 'products', 'suppliers', 'product_suppliers', 'requisitions', 'requisition_items', 'purchase_orders', 'schema_migrations'];
$dump = ''; foreach ($tables as $t) { $dump .= dumpTable($pdo, $t); }
$path = sys_get_temp_dir() . '/orba_cmp_dump.sql'; file_put_contents($path, $dump);
$counts = fn() => array_map(fn($t) => (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), array_combine($tables, $tables));
$before = $counts();

$c = new ProcuraCompare($pdo);
$r = $c->compare($path);
check('identical data: everything is "same", nothing new, changed or only in ORBA', array_sum(array_column($r['tables'], 'changed')) === 0 && array_sum(array_column($r['tables'], 'new')) === 0 && array_sum(array_column($r['tables'], 'only_orba')) === 0 && $r['tables']['requisition_items']['same'] === 2);
check('quotes, semicolons and UTF-8 in the dump do not break the comparison', $r['tables']['users']['same'] === 1);
check('schema_migrations is not compared', !isset($r['tables']['schema_migrations']));
check('comparison wrote nothing to the real tables', $counts() === $before);
check('temporary copies are gone', (int)$one("SELECT COUNT(*) FROM information_schema.tables WHERE table_name LIKE '\\_src\\_%'") === 0);
$note = fn(array $r, string $k) => array_column($r['notes'], 'count', 'key')[$k] ?? null;
check('notes: nothing new, nothing changed', $note($r, 'new_needs') === 0 && $note($r, 'needs_status_changed') === 0 && $note($r, 'new_orders') === 0);

// life goes on in PROCURA: a new need, a changed status, a new user, a new product, a new order status
$extra = "INSERT INTO `requisition_items` (`id`, `organization_id`, `requisition_id`, `product_id`, `requested_quantity`, `unit_id`, `selected_supplier_id`, `status`, `created_at`, `updated_at`) VALUES ('i3', 'o1', 'r1', 'p1', 5.0000, 'u1', NULL, 'requested', NOW(), NOW());\n"
       . "INSERT INTO `users` (`id`, `email`, `password_hash`, `full_name`, `language_preference`, `is_active`, `must_change_password`, `created_at`, `updated_at`) VALUES ('u9', 'n@x.rs', 'h', 'Nova', 'sr-Latn', 1, 0, NOW(), NOW());\n";
$dump2 = str_replace("'requested', '", "'requested', '", $dump) . $extra;
$dump2 = preg_replace("/(\('i2'.*?)'requested'/s", "$1'delivered'", $dump2, 1);
file_put_contents($path, $dump2);
// life goes on in ORBA: an own test need, a merge of sb into sa
$x("INSERT INTO requisition_items (id,organization_id,requisition_id,product_id,requested_quantity,unit_id,status,created_at,updated_at) VALUES ('t1','o1','r1','p2',1,'u1','requested',NOW(),NOW())");
(new SupplierAdmin($pdo))->merge('o1', null, 'sa', 'sb');
$x("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('rX','o1','waiter','Konobar',0,NOW())");
$x("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','mA','rX')");
$before = $counts();
$r = $c->compare($path);
$t = $r['tables'];
check('requisition_items: 1 new, 1 only in ORBA, 1 changed (status) — i1 is changed too by the merge', $t['requisition_items']['new'] === 1 && $t['requisition_items']['only_orba'] === 1 && $t['requisition_items']['changed'] === 2);
check('notes: new need, status change counted', $note($r, 'new_needs') === 1 && $note($r, 'needs_status_changed') === 1 && $note($r, 'needs_only_orba') === 1);
check('notes: new user, none missing', $note($r, 'new_users') === 1 && $note($r, 'users_only_orba') === 0);
check('notes: merged supplier still referenced by the dump (need, order, link)', $note($r, 'suppliers_merged_in_orba') === 1 && $note($r, 'refs_merged_requisition_items') === 1 && $note($r, 'refs_merged_purchase_orders') === 1 && $note($r, 'refs_merged_product_suppliers') === 1);
check('notes: ORBA-only rows in day-to-day tables are reported', $note($r, 'only_orba_requisition_items') === 1 && $note($r, 'only_orba_purchase_orders') === 0);
check('suppliers: the merged one differs (deactivated) in ORBA', $t['suppliers']['changed'] >= 1);
check('changed columns are named with counts, and the newer side is counted', ($t['requisition_items']['columns']['status'] ?? 0) === 1 && isset($t['suppliers']['columns']['is_active']) && ($t['suppliers']['newer']['orba'] + $t['suppliers']['newer']['procura']) <= $t['suppliers']['changed']);
check('no values leak into the report (only column names)', !str_contains(json_encode($r), 'a@x.rs') && !str_contains(json_encode($r), 'password'));
check('role differences name the person and the side (no e-mail)', count($r['role_differences']) === 1 && $r['role_differences'][0]['side'] === 'orba' && $r['role_differences'][0]['role'] === 'Konobar' && str_starts_with($r['role_differences'][0]['person'], 'Ana'));
check('second run changed nothing either', $counts() === $before);

file_put_contents($path, "INSERT INTO `no_such_table` (`id`) VALUES ('x');\n");
$r = $c->compare($path);
check('a table unknown to ORBA is a problem, not a crash', !$r['ok'] && count($r['problems']) === 1);
try { $c->compare('/nonexistent.sql'); check('missing file raises', false); } catch (RuntimeException) { check('missing file raises', true); }
@unlink($path);
echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
