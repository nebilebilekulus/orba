<?php
declare(strict_types=1);
// php tests/CatalogScopeTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/RoleAdmin', 'Infra/CatalogScope', 'Infra/ProductSearch', 'Infra/Needs'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{CatalogScope, Migrator, Needs, ProductSearch, RoleAdmin, UserInputException};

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
$one = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchColumn(); })();

check('migration 0008 added roles.restricts_catalog (default 0)', (int)$one("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'roles' AND column_name = 'restricts_catalog' AND column_default = '0'") === 1);
check('migration 0008 created product_roles', (int)$one("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'product_roles'") === 1);

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW())");
$pdo->exec("INSERT INTO product_categories (id,organization_id,name,is_active,created_at) VALUES ('c1','o1','Higijena',1,NOW()),('c2','o1','Piće',1,NOW())");
foreach ([['p1', 'Hlor tablete', 'c1'], ['p2', 'Sapun', 'c1'], ['p3', 'Kafa', 'c2'], ['p4', 'Sok', 'c2']] as [$id, $n, $c]) { $pdo->exec("INSERT INTO products (id,organization_id,category_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('$id','o1','$c','u1','$n',1,NOW(),NOW())"); }
$pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('px','o2','u1','Tuđ',1,NOW(),NOW())");
$pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('rH','o1','hygienist','Higijeničar',0,NOW()),('rK','o1','kitchen','Kuhinja',0,NOW()),('rD','o1','desk','Desk',0,NOW()),('rO','o2','other','Tuđa',0,NOW())");
foreach ([['u1', 'a@x.rs'], ['u2', 'b@x.rs'], ['u3', 'c@x.rs'], ['u4', 'd@x.rs'], ['u5', 'e@x.rs']] as [$id, $mail]) { $pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('$id','$mail','x','$id','sr-Latn',1,0,NOW(),NOW())"); }
foreach (['mNone' => 'u1', 'mH' => 'u2', 'mHK' => 'u3', 'mHD' => 'u4', 'mEmpty' => 'u5'] as $m => $u) { $pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('$m','o1','$u','active','all',NOW(),NOW())"); }
$pdo->exec("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','mH','rH'),('o1','mHK','rH'),('o1','mHK','rK'),('o1','mHD','rH'),('o1','mHD','rD'),('o1','mEmpty','rK')");

$a = new RoleAdmin($pdo); $s = new CatalogScope($pdo);
check('new roles are unrestricted by default', $a->catalog('o1', 'rH') === ['restricts' => false, 'product_ids' => []]);
check('role list marks restricted roles', array_column($a->all('o1'), 'restricted', 'code')['hygienist'] === 0);

// ---- setCatalog
$a->setCatalog('o1', null, 'rH', true, ['p1', 'p2', 'p1'], '1.2.3.4', 'UA');
$c = $a->catalog('o1', 'rH'); sort($c['product_ids']);
check('restricted flag and links stored once each', $c['restricts'] === true && $c['product_ids'] === ['p1', 'p2']);
check('audit row role.catalog with counts', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='role.catalog' AND entity_id='rH' AND after_data LIKE '%\"products\":2%'") === 1);
$a->setCatalog('o1', null, 'rK', true, ['p3'], '', '');
check('unknown product rejected, nothing changed', err(fn() => $a->setCatalog('o1', null, 'rH', true, ['p1', 'nope'], '', '')) === ['roles.error_product'] && count($a->catalog('o1', 'rH')['product_ids']) === 2);
check('product of another organisation rejected', err(fn() => $a->setCatalog('o1', null, 'rH', true, ['px'], '', '')) === ['roles.error_product']);
check('role of another organisation: not found', err(fn() => $a->setCatalog('o1', null, 'rO', true, [], '', '')) === ['roles.error_not_found'] && err(fn() => $a->catalog('o1', 'rO')) === ['roles.error_not_found']);
check('catalogue itself untouched (4 products, all active)', (int)$one("SELECT COUNT(*) FROM products WHERE organization_id='o1' AND is_active=1") === 4);
check('picker lists active products with category', count($a->pickableProducts('o1')) === 4 && $a->pickableProducts('o1')[0]['category'] === 'Higijena');

// ---- scope rule
check('no roles: whole catalogue', $s->productIds('o1', 'mNone') === null);
$h = $s->productIds('o1', 'mH'); sort($h);
check('one restricted role: its products', $h === ['p1', 'p2']);
$hk = $s->productIds('o1', 'mHK'); sort($hk);
check('two restricted roles: the union', $hk === ['p1', 'p2', 'p3']);
check('restricted + unrestricted role: whole catalogue', $s->productIds('o1', 'mHD') === null);
$a->setCatalog('o1', null, 'rK', true, [], '', '');
check('restricted role without products: sees nothing (empty list, not null)', $s->productIds('o1', 'mEmpty') === []);
$a->setCatalog('o1', null, 'rK', false, [], '', '');
check('switching the mark off restores the whole catalogue', $s->productIds('o1', 'mEmpty') === null);

// ---- search
$ps = new ProductSearch($pdo);
$ids = fn(array $rows) => array_column($rows, 'id');
check('search without scope finds everything', $ids($ps->search('o1', 'ka', 'sr-Latn')) === ['p3']);
check('search with scope hides other products', $ps->search('o1', 'ka', 'sr-Latn', 8, null, ['p1', 'p2']) === []);
check('search with scope still finds allowed products', $ids($ps->search('o1', 'sap', 'sr-Latn', 8, null, ['p1', 'p2'])) === ['p2']);
check('empty scope finds nothing', $ps->search('o1', 'sap', 'sr-Latn', 8, null, []) === []);

// ---- creating and listing needs
$n = new Needs($pdo);
check('restricted member cannot request a product outside the catalogue', err(fn() => $n->create('o1', 'mH', 'l1', [['product_id' => 'p3']], false, ['l1'], '', '', ['p1', 'p2'])) === ['needs.error_product']);
check('...nor a mix with an allowed one (nothing saved)', err(fn() => $n->create('o1', 'mH', 'l1', [['product_id' => 'p1'], ['product_id' => 'p3']], false, ['l1'], '', '', ['p1', 'p2'])) === ['needs.error_product'] && (int)$one('SELECT COUNT(*) FROM requisition_items') === 0);
$r = $n->create('o1', 'mH', 'l1', [['product_id' => 'p1']], false, ['l1'], '', '', ['p1', 'p2']);
check('allowed product is accepted', count($r['created']) === 1);
$n->create('o1', 'mNone', 'l1', [['product_id' => 'p3']], false, ['l1']);
check('unrestricted member may request anything', (int)$one('SELECT COUNT(*) FROM requisition_items') === 2);
check('list without scope shows both needs', count($n->list('o1', null, null)) === 2);
check('list with scope shows only the visible product', array_column($n->list('o1', null, null, 60, ['p1', 'p2']), 'product_id') === ['p1']);
check('list with empty scope is empty', $n->list('o1', null, null, 60, []) === []);

echo $fail === 0 ? "\nALL OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
