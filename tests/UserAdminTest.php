<?php
declare(strict_types=1);
// php tests/UserAdminTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
require __DIR__ . '/../src/Core/I18n.php';
require __DIR__ . '/../src/Core/PasswordPolicy.php';
require_once __DIR__ . '/../src/Infra/PasswordPolicyAdmin.php';
require __DIR__ . '/../src/Infra/MailTransport.php';
require __DIR__ . '/../src/Infra/MailQueue.php';
require __DIR__ . '/../src/Infra/UserAdmin.php';
require __DIR__ . '/../src/Infra/Migrator.php';

use Orba\Core\{I18n, PasswordPolicy};
use Orba\Infra\{MailQueue, Migrator, UserAdmin, UserInputException};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();
I18n::init(__DIR__ . '/../lang', 'sr-Latn');

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
function throws(callable $f): ?array { try { $f(); } catch (UserInputException $e) { return $e->keys; } return null; }

$org = 'o1';
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','Org','org',NOW(),NOW())");
foreach ([['r_emp', 'employee', 'Zaposleni'], ['r_adm', 'org_admin', 'Administrator']] as [$i, $c, $n]) {
    $pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('$i','o1','$c','$n',1,NOW())");
}
foreach ([['l1', 'ZV', 'Zvezdara', 1], ['l2', 'VO', 'Vozdovac', 1], ['l3', 'OLD', 'Stara', 0]] as [$i, $c, $n, $a]) {
    $pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('$i','o1','$c','$n',$a,NOW(),NOW())");
}
$q = new MailQueue($pdo);
$a = new UserAdmin($pdo, $q);

// actor: an administrator created through the same code path
$adm = $a->create($org, null, ['name' => 'Admin', 'email' => 'admin@example.test', 'language' => 'en', 'roles' => ['r_adm'], 'scope' => 'all']);
$admM = $pdo->query("SELECT id FROM memberships WHERE user_id = '{$adm['id']}'")->fetchColumn();

$r = $a->create($org, $admM, ['name' => 'Ana Čupić', 'email' => 'Ana@Example.test', 'phone' => '+381 60 1', 'language' => 'sr-Latn', 'roles' => ['r_emp'], 'scope' => 'assigned', 'locations' => ['l1']], '10.0.0.1', 'UA');
$row = $pdo->query("SELECT * FROM users WHERE id = '{$r['id']}'")->fetch(PDO::FETCH_ASSOC);
check('U-04 temporary password is 12 chars without look-alikes', strlen($r['password']) === 12 && !preg_match('/[0OIl1]/', $r['password']));
check('U-04 only a bcrypt hash is stored and it verifies', str_starts_with($row['password_hash'], '$2y$') && password_verify($r['password'], $row['password_hash']) && $row['password_hash'] !== $r['password']);
check('U-04 must_change_password is set', (int)$row['must_change_password'] === 1);
check('create stores phone and Unicode name', $row['phone'] === '+381 60 1' && $row['full_name'] === 'Ana Čupić');
$f = $a->find($org, $r['id']);
check('membership, role and location were written', $f['location_access_scope'] === 'assigned' && $f['role_ids'] === ['r_emp'] && $f['location_ids'] === ['l1']);
check('U-02 duplicate e-mail differing in case is rejected', throws(fn() => $a->create($org, $admM, ['name' => 'X', 'email' => 'ana@example.TEST', 'language' => 'en', 'roles' => ['r_emp'], 'scope' => 'all'])) === ['users.error_email_taken']);
check('U-03 missing role and empty assigned scope are rejected', throws(fn() => $a->create($org, $admM, ['name' => 'X', 'email' => 'x@example.test', 'language' => 'en', 'roles' => [], 'scope' => 'assigned', 'locations' => []])) === ['users.error_roles', 'users.error_locations_required']);
check('U-03 unknown role and location are rejected', throws(fn() => $a->create($org, $admM, ['name' => 'X', 'email' => 'x@example.test', 'language' => 'en', 'roles' => ['nope'], 'scope' => 'assigned', 'locations' => ['zzz']])) === ['users.error_roles', 'users.error_locations']);
check('invalid e-mail and language are rejected', throws(fn() => $a->create($org, $admM, ['name' => 'X', 'email' => 'bad', 'language' => 'xx', 'roles' => ['r_emp'], 'scope' => 'all'])) === ['users.error_email', 'users.error_language']);

// U-11 audit: written, and never contains the password or hash
$audit = $pdo->query("SELECT action, before_data, after_data, ip_address FROM audit_logs WHERE entity_id = '{$r['id']}'")->fetchAll(PDO::FETCH_ASSOC);
check('U-11 create is audited with actor ip', count($audit) === 1 && $audit[0]['action'] === 'user.create' && $audit[0]['ip_address'] === '10.0.0.1');
check('U-11 audit has no password or hash', !str_contains($audit[0]['after_data'], $r['password']) && !str_contains($audit[0]['after_data'], 'password_hash') && !str_contains($audit[0]['after_data'], '$2y$'));

// update, e-mail change clears verification, roles and locations are replaced
$pdo->exec("UPDATE users SET email_verified_at = NOW() WHERE id = '{$r['id']}'");
$a->update($org, $admM, $r['id'], ['name' => 'Ana C', 'email' => 'ana.new@example.test', 'phone' => '', 'language' => 'en', 'roles' => ['r_emp', 'r_adm'], 'scope' => 'assigned', 'locations' => ['l2', 'l3']]);
$f = $a->find($org, $r['id']);
check('update replaces roles and locations', $f['role_ids'] === ['r_emp', 'r_adm'] || $f['role_ids'] === ['r_adm', 'r_emp']);
check('update keeps locations incl. an inactive one', count($f['location_ids']) === 2);
check('U-02 changing e-mail clears verification', $f['email_verified_at'] === null && $f['email'] === 'ana.new@example.test' && $f['phone'] === null);
$same = $a->update($org, $admM, $r['id'], ['name' => 'Ana C', 'email' => 'ana.new@example.test', 'language' => 'en', 'roles' => ['r_emp'], 'scope' => 'all']);
check('switching to scope all removes location rows', $a->find($org, $r['id'])['location_ids'] === []);

// U-09: self protection
$before = $a->find($org, $adm['id']);
$a->update($org, $admM, $adm['id'], ['name' => 'Admin 2', 'email' => 'admin@example.test', 'language' => 'en', 'roles' => ['r_emp'], 'scope' => 'assigned', 'locations' => ['l1']]);
$after = $a->find($org, $adm['id']);
check('U-09 own roles and scope cannot be changed, name can', $after['role_ids'] === $before['role_ids'] && $after['location_access_scope'] === 'all' && $after['full_name'] === 'Admin 2');
check('U-09 cannot deactivate yourself', throws(fn() => $a->setActive($org, $admM, $adm['id'], false)) === ['users.error_self']);

// U-08 deactivate / activate
$a->setActive($org, $admM, $r['id'], false);
$f = $a->find($org, $r['id']);
check('U-08 deactivate sets user and membership', (int)$f['is_active'] === 0 && $f['membership_status'] === 'inactive');
check('U-08 the row is kept (no delete)', (int)$pdo->query("SELECT COUNT(*) FROM users WHERE id = '{$r['id']}'")->fetchColumn() === 1);
$a->setActive($org, $admM, $r['id'], true);
check('U-08 activate restores', (int)$a->find($org, $r['id'])['is_active'] === 1);

// U-10 reset
$old = $r['password']; $new = $a->resetPassword($org, $admM, $r['id']);
$h = $pdo->query("SELECT password_hash, must_change_password FROM users WHERE id = '{$r['id']}'")->fetch(PDO::FETCH_ASSOC);
check('U-10 reset replaces the password and forces a change', $new !== $old && password_verify($new, $h['password_hash']) && !password_verify($old, $h['password_hash']) && (int)$h['must_change_password'] === 1);

// U-07 password change and policy
check('U-07 wrong current password', throws(fn() => $a->changePassword($org, null, $r['id'], 'wrong', 'NovaLozinka9', 'NovaLozinka9')) === ['account.pw_wrong_current']);
check('U-07 mismatch', throws(fn() => $a->changePassword($org, null, $r['id'], $new, 'NovaLozinka9', 'Drugacija9')) === ['account.pw_mismatch']);
check('U-07 default is 4 characters without a policy row', throws(fn() => $a->changePassword($org, null, $r['id'], $new, 'abc', 'abc')) === ['account.pw_min:4']);
check('U-07 new must differ from current', throws(fn() => $a->changePassword($org, null, $r['id'], $new, $new, $new)) === ['account.pw_same']);
$pdo->exec("INSERT INTO organization_password_policies (organization_id, minimum_length, require_uppercase, require_lowercase, require_number, require_symbol, updated_at) VALUES ('o1', 10, 1, 1, 1, 1, NOW())");
check('U-07 organization policy is applied', throws(fn() => $a->changePassword($org, null, $r['id'], $new, 'alllowercase', 'alllowercase')) === ['account.pw_upper', 'account.pw_number', 'account.pw_symbol']);
$a->changePassword($org, $admM, $r['id'], $new, 'Dobra-Lozinka-9', 'Dobra-Lozinka-9');
$h = $pdo->query("SELECT password_hash, must_change_password FROM users WHERE id = '{$r['id']}'")->fetch(PDO::FETCH_ASSOC);
check('U-06 successful change clears the flag and stores a new hash', (int)$h['must_change_password'] === 0 && password_verify('Dobra-Lozinka-9', $h['password_hash']));
$pa = new \Orba\Infra\PasswordPolicyAdmin($pdo);
check('policy admin: below 4 or above 64 refused', throws(fn() => $pa->save($org, $admM, 3, [])) === ['settings.pw_error_min'] && throws(fn() => $pa->save($org, $admM, 65, [])) === ['settings.pw_error_min']);
$pa->save($org, $admM, 4, [], '1.1.1.1', 'UA');
check('policy admin: saved as 4, no other rules, audited', \Orba\Core\PasswordPolicy::get($pdo, $org) === ['minimum_length' => 4, 'require_uppercase' => 0, 'require_lowercase' => 0, 'require_number' => 0, 'require_symbol' => 0] && (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='settings.password_policy'")->fetchColumn() === 1);
$pa->save($org, $admM, 4, []);
check('policy admin: saving the same values writes no new audit row', (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='settings.password_policy'")->fetchColumn() === 1);
$cur = $pdo->query("SELECT password_hash FROM users WHERE id = '{$r['id']}'")->fetchColumn();
check('policy admin: a 4-character password is now accepted', \Orba\Core\PasswordPolicy::check($pdo, $org, 'abcd', $cur) === [] && \Orba\Core\PasswordPolicy::check($pdo, $org, 'abc', $cur) === ['account.pw_min:4']);
$pa->save($org, $admM, 6, ['require_number' => true]);
check('policy admin: length and a required digit are enforced', \Orba\Core\PasswordPolicy::check($pdo, $org, 'abcdef', $cur) === ['account.pw_number'] && \Orba\Core\PasswordPolicy::check($pdo, $org, 'abcde1', $cur) === []);

// U-05 e-mail in the recipient's language
$pdo->exec("UPDATE users SET language_preference = 'sr-Latn' WHERE id = '{$r['id']}'");
$a->sendAccessMail($r['id'], 'Tmp-Pass-1234', 'https://orba.example/login', false);
$a->sendAccessMail($adm['id'], 'Tmp-Pass-5678', 'https://orba.example/login', true);
$m = $pdo->query('SELECT to_email, subject, body_text FROM mail_queue ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
check('U-05 invitation queued in Serbian with the temporary password', count($m) === 2 && str_contains($m[0]['body_text'], 'Tmp-Pass-1234') && str_contains($m[0]['subject'], 'pristupni'));
check('U-05 reset mail uses the recipient language (en)', str_contains($m[1]['subject'], 'new temporary password') && str_contains($m[1]['body_text'], 'Hello Admin 2'));

// search and filters
$a->create($org, $admM, ['name' => 'Branko', 'email' => 'b@example.test', 'language' => 'sr-Latn', 'roles' => ['r_emp'], 'scope' => 'assigned', 'locations' => ['l1']]);
check('search by name part', count($a->search($org, ['q' => 'bran'])) === 1);
check('search treats % and _ literally', count($a->search($org, ['q' => '%'])) === 0);
check('filter by role', count($a->search($org, ['role' => 'org_admin'])) === 1);
check('filter by location includes scope all', count($a->search($org, ['location' => 'l1'])) === 3);
check('filter never signed in', count($a->search($org, ['status' => 'never'])) === 3);
$a->setActive($org, $admM, $r['id'], false);
check('filter inactive', count($a->search($org, ['status' => 'inactive'])) === 1);

// profile
$a->updateProfile($org, $admM, $adm['id'], ' 064 123 ', 'sr-Latn');
$p = $pdo->query("SELECT phone, language_preference FROM users WHERE id = '{$adm['id']}'")->fetch(PDO::FETCH_ASSOC);
check('profile update trims phone and sets language', $p['phone'] === '064 123' && $p['language_preference'] === 'sr-Latn');
check('profile rejects unknown language', throws(fn() => $a->updateProfile($org, $admM, $adm['id'], '', 'xx')) === ['users.error_language']);
check('PasswordPolicy::temporary always has upper, lower and digit', (function () { for ($i = 0; $i < 300; $i++) { $s = PasswordPolicy::temporary(); if (!preg_match('/[a-z]/', $s) || !preg_match('/[A-Z]/', $s) || !preg_match('/\d/', $s)) { return false; } } return true; })());
exit($fail ? 1 : 0);
