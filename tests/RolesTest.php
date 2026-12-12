<?php
declare(strict_types=1);
// php tests/RolesTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
require __DIR__ . '/../src/Infra/Migrator.php';
require __DIR__ . '/../src/Infra/MailTransport.php';
require __DIR__ . '/../src/Infra/MailQueue.php';
require __DIR__ . '/../src/Core/I18n.php';
require __DIR__ . '/../src/Core/PasswordPolicy.php';
require __DIR__ . '/../src/Infra/UserAdmin.php';
require __DIR__ . '/../src/Infra/RoleAdmin.php';

use Orba\Infra\{Migrator, RoleAdmin, UserInputException};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET NAMES utf8mb4');
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
function throws(callable $f): ?array { try { $f(); } catch (UserInputException $e) { return $e->keys; } return null; }

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
foreach (['roles.manage', 'users.manage', 'catalog.view', 'delivery.receive', 'requisition.create'] as $c) { $pdo->exec("INSERT INTO permissions (id,code,description) VALUES ('p_$c','$c','desc $c')"); }
$pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('r_adm','o1','org_admin','Administrator',1,NOW()),('r_emp','o1','employee','Zaposleni',1,NOW()),('r_o2','o2','employee','Tuđa',1,NOW())");
$pdo->exec("INSERT INTO role_permissions (organization_id,role_id,permission_id) VALUES ('o1','r_adm','p_roles.manage'),('o1','r_adm','p_users.manage'),('o1','r_emp','p_catalog.view'),('o1','r_emp','p_delivery.receive'),('o2','r_o2','p_catalog.view')");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','A','sr-Latn',1,0,NOW(),NOW()),('u2','b@x.rs','x','B','sr-Latn',0,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('m1','o1','u1','active','all',NOW(),NOW()),('m2','o1','u2','inactive','all',NOW(),NOW())");
$pdo->exec("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','m1','r_emp'),('o1','m2','r_emp'),('o1','m1','r_adm')");

$a = new RoleAdmin($pdo);
$codes = fn(string $id) => $a->find('o1', $id)['codes'];

$all = $a->all('o1');
check('list shows only own organisation (2 roles)', count($all) === 2);
$emp = array_values(array_filter($all, fn($r) => $r['code'] === 'employee'))[0];
check('list counts only ACTIVE members and permissions', $emp['members'] === 1 && $emp['perms'] === 2);
check('system roles come first', $all[0]['is_system'] === 1);

check('empty name rejected', throws(fn() => $a->create('o1', 'm1', '   ', [], null)) === ['roles.error_name']);
check('name over 100 chars rejected', throws(fn() => $a->create('o1', 'm1', str_repeat('x', 101), [], null)) === ['roles.error_name']);
check('duplicate name rejected, case-insensitive', throws(fn() => $a->create('o1', 'm1', 'zaposleni', [], null)) === ['roles.error_name_taken']);
check('same name in another organisation is fine', is_string($a->create('o2', null, 'Zaposleni', [], null)));
check('unknown permission rejected', throws(fn() => $a->create('o1', 'm1', 'X', ['nope.nope'], null)) === ['roles.error_permission']);
check('nothing was created by the failed attempts', (int)$pdo->query("SELECT COUNT(*) FROM roles WHERE organization_id='o1'")->fetchColumn() === 2);

$id = $a->create('o1', 'm1', 'Menadžment', ['catalog.view', 'requisition.create', 'catalog.view'], null, '1.2.3.4', 'UA');
$r = $a->find('o1', $id);
check('created: name kept with diacritics', $r['name'] === 'Menadžment');
check('created: code derived as ASCII', $r['code'] === 'menadzment');
check('created: not a system role', $r['is_system'] === 0);
check('created: permissions stored once, sorted', $r['codes'] === ['catalog.view', 'requisition.create']);
$id2 = $a->create('o1', 'm1', 'Menadzment!', [], null);
check('code collision gets a suffix', $a->find('o1', $id2)['code'] === 'menadzment_2');
$id3 = $a->create('o1', 'm1', 'Šef smene', [], null);
check('"Šef smene" becomes sef_smene', $a->find('o1', $id3)['code'] === 'sef_smene');
$audit = $pdo->query("SELECT entity_type, after_data, ip_address, user_agent FROM audit_logs WHERE action='role.create' AND entity_id='$id'")->fetch(PDO::FETCH_ASSOC);
check('create is audited with permissions, IP and agent', $audit && $audit['entity_type'] === 'role' && str_contains($audit['after_data'], 'requisition.create') && $audit['ip_address'] === '1.2.3.4' && $audit['user_agent'] === 'UA');

$a->update('o1', 'm1', $id, 'Menadžment lokala', ['delivery.receive'], null, '', '');
check('update changes name and replaces permissions', $a->find('o1', $id)['name'] === 'Menadžment lokala' && $codes($id) === ['delivery.receive']);
check('update does not change the code', $a->find('o1', $id)['code'] === 'menadzment');
check('update to a taken name rejected', throws(fn() => $a->update('o1', 'm1', $id, 'Zaposleni', [], null)) === ['roles.error_name_taken']);
check('saving under its own name is not a duplicate', throws(fn() => $a->update('o1', 'm1', $id, 'MENADŽMENT LOKALA', ['delivery.receive'], null)) === null);
$u = $pdo->query("SELECT before_data, after_data FROM audit_logs WHERE action='role.update' AND entity_id='$id' AND before_data LIKE '%requisition.create%'")->fetch(PDO::FETCH_ASSOC);
check('update audit holds before (requisition.create) and after (delivery.receive)', $u && str_contains($u['after_data'], 'delivery.receive') && !str_contains($u['after_data'], 'requisition.create'));
check('update of another organisation\'s role is not found', throws(fn() => $a->update('o1', 'm1', 'r_o2', 'Hack', [], null)) === ['roles.error_not_found']);
check('find of another organisation\'s role is null', $a->find('o1', 'r_o2') === null);

// RL-05 lock-out guard
$a->update('o1', 'm1', 'r_adm', 'Administrator', ['catalog.view'], null);
check('org_admin keeps roles.manage and users.manage even if unticked', $codes('r_adm') === ['catalog.view', 'roles.manage', 'users.manage']);
$a->update('o1', 'm1', 'r_emp', 'Zaposleni', [], null);
check('other roles may drop everything', $codes('r_emp') === []);
$a->update('o1', 'm1', 'r_emp', 'Zaposleni', ['catalog.view', 'delivery.receive'], null);

// RL-03 escalation guard: actor holds only catalog.view and requisition.create
$grant = ['catalog.view', 'requisition.create'];
$a->update('o1', 'm1', 'r_emp', 'Zaposleni', ['catalog.view', 'requisition.create', 'users.manage'], $grant);
check('cannot grant a permission you do not hold (users.manage ignored)', !in_array('users.manage', $codes('r_emp'), true));
check('can grant what you hold (requisition.create added)', in_array('requisition.create', $codes('r_emp'), true));
check('cannot remove a permission you do not hold (delivery.receive kept)', in_array('delivery.receive', $codes('r_emp'), true));
$a->update('o1', 'm1', 'r_emp', 'Zaposleni', [], $grant);
check('can remove what you hold; locked permissions stay', $codes('r_emp') === ['delivery.receive']);
$idg = $a->create('o1', 'm1', 'Gost', ['catalog.view', 'users.manage'], $grant);
check('create with a limited actor drops what is not grantable', $codes($idg) === ['catalog.view']);

check('heldCodes = role union direct grants', (function () use ($a, $pdo) {
    $pdo->exec("INSERT INTO membership_permissions (organization_id,membership_id,permission_id,granted_by_membership_id,granted_at) VALUES ('o1','m1','p_requisition.create','m1',NOW())");
    $h = $a->heldCodes('m1'); sort($h);
    return in_array('requisition.create', $h, true) && in_array('roles.manage', $h, true) && in_array('delivery.receive', $h, true);
})());
check('no role was deleted by any operation', (int)$pdo->query("SELECT COUNT(*) FROM roles WHERE organization_id='o1'")->fetchColumn() === 6);
check('permissions table untouched (5 test rows plus the migration pricing.manage)', (int)$pdo->query('SELECT COUNT(*) FROM permissions')->fetchColumn() === 6);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
