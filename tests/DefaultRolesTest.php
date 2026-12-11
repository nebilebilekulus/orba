<?php
declare(strict_types=1);
// php tests/DefaultRolesTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
require __DIR__ . '/../src/Infra/Migrator.php';

use Orba\Infra\Migrator;

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$m = new Migrator($pdo, __DIR__ . '/../database/migrations');
$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }

$m->run(); // empty database: 0005 must succeed and add nothing
check('0005 applied on an empty database', in_array('0005_default_roles.sql', array_column($m->status(), 'name'), true) && (int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE migration='0005_default_roles.sql'")->fetchColumn() === 1);
check('empty database: no role was invented', (int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn() === 0);

// Existing production-like data: two organisations; o1 has employee with 2 permissions and a hand-made "desk" role with its own permission
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
foreach (['catalog.view', 'delivery.receive', 'users.manage'] as $c) { $pdo->exec("INSERT INTO permissions (id,code,description) VALUES ('p_$c','$c','d')"); }
$pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('e1','o1','employee','Zaposleni',1,NOW()),('e2','o2','employee','Zaposleni',1,NOW()),('d1','o1','desk','Moj desk',0,NOW())");
$pdo->exec("INSERT INTO role_permissions (organization_id,role_id,permission_id) VALUES ('o1','e1','p_catalog.view'),('o1','e1','p_delivery.receive'),('o2','e2','p_catalog.view'),('o1','d1','p_users.manage')");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','A','sr-Latn',1,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('m1','o1','u1','active','all',NOW(),NOW())");
$pdo->exec("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','m1','e1')");

$sql = (string)file_get_contents(__DIR__ . '/../database/migrations/0005_default_roles.sql');
$pdo->exec($sql);
$codes = fn(string $org) => $pdo->query("SELECT code FROM roles WHERE organization_id='$org' ORDER BY code")->fetchAll(PDO::FETCH_COLUMN);
$perms = fn(string $org, string $code) => $pdo->query("SELECT GROUP_CONCAT(p.code ORDER BY p.code) FROM roles r JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE r.organization_id='$org' AND r.code='$code'")->fetchColumn();
check('o1 has waiter, hygienist and its own desk, plus employee', $codes('o1') === ['desk', 'employee', 'hygienist', 'waiter']);
check('o2 got all three too', $codes('o2') === ['desk', 'employee', 'hygienist', 'waiter']);
check('names are Serbian with diacritics (stored once, not double-encoded)', (string)$pdo->query("SELECT name FROM roles WHERE organization_id='o2' AND code='hygienist'")->fetchColumn() === 'Higijeničar');
check('new roles start with the permissions of employee', $perms('o1', 'waiter') === 'catalog.view,delivery.receive' && $perms('o2', 'hygienist') === 'catalog.view');
check('hand-made desk role is untouched (name and its own permission)', (string)$pdo->query("SELECT name FROM roles WHERE id='d1'")->fetchColumn() === 'Moj desk' && $perms('o1', 'desk') === 'users.manage');
check('system flag is 0 for the new roles', (int)$pdo->query("SELECT COUNT(*) FROM roles WHERE code IN ('waiter','hygienist') AND is_system=1")->fetchColumn() === 0);
check('existing employee role and its assignment are unchanged', $perms('o1', 'employee') === 'catalog.view,delivery.receive' && (int)$pdo->query("SELECT COUNT(*) FROM membership_roles WHERE membership_id='m1' AND role_id='e1'")->fetchColumn() === 1);
check('nobody was assigned the new roles', (int)$pdo->query("SELECT COUNT(*) FROM membership_roles WHERE role_id IN (SELECT id FROM roles WHERE code IN ('waiter','desk','hygienist') AND id <> 'd1')")->fetchColumn() === 0);
$before = [(int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM role_permissions')->fetchColumn()];
$pdo->exec($sql);
check('running it again changes nothing (idempotent)', [(int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM role_permissions')->fetchColumn()] === $before);
$pdo->exec("DELETE FROM role_permissions WHERE role_id IN (SELECT id FROM roles WHERE code='waiter' AND organization_id='o1')");
$pdo->exec($sql);
check('a role an admin emptied on purpose is refilled only because it has no permissions at all (documented behaviour)', $perms('o1', 'waiter') === 'catalog.view,delivery.receive');

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
