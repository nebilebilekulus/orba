<?php
declare(strict_types=1);
// php tests/TranslationsTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
require __DIR__ . '/../src/Infra/Migrator.php';
require __DIR__ . '/../src/Infra/MailTransport.php';
require __DIR__ . '/../src/Infra/MailQueue.php';
require __DIR__ . '/../src/Core/I18n.php';
require __DIR__ . '/../src/Core/PasswordPolicy.php';
require __DIR__ . '/../src/Infra/UserAdmin.php';
require __DIR__ . '/../src/Infra/Translations.php';

use Orba\Infra\{Migrator, Translations, UserInputException};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }
function throws(callable $f): ?array { try { $f(); } catch (UserInputException $e) { return $e->keys; } return null; }

$ui = ['sr-Latn', 'en', 'ne'];
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO product_categories (id,organization_id,name,created_at) VALUES ('c1','o1','Higijena',NOW())");
$mk = fn($id, $org, $name) => $pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,created_at,updated_at) VALUES ('$id','$org','u1','$name',NOW(),NOW())");
$mk('p1', 'o1', 'Ariel prašak'); $mk('p2', 'o1', 'Hlor 100% čist'); $mk('p3', 'o2', 'Tuđ proizvod');
$pdo->exec("INSERT INTO product_search_aliases (id,organization_id,product_id,alias,normalized_alias,created_at) VALUES ('a1','o1','p2','belilo','belilo',NOW())");
$t = new Translations($pdo);

check('T-03 without a translation the Serbian name is returned', $t->names('o1', 'product', ['p1'], 'ne')['p1'] === ['name' => 'Ariel prašak', 'source' => 'Ariel prašak', 'translated' => false, 'status' => null]);
$t->set('o1', null, 'product', 'p1', 'ne', "  एरियल   धुलाई पाउडर ", 'draft', $ui, '1.2.3.4', 'UA');
$n = $t->names('o1', 'product', ['p1', 'p2'], 'ne');
check('T-03 draft translation is returned, whitespace normalised, Devanagari survives', $n['p1']['name'] === 'एरियल धुलाई पाउडर' && $n['p1']['translated'] === true && $n['p1']['status'] === 'draft');
check('T-03 another product still falls back to Serbian', $n['p2']['name'] === 'Hlor 100% čist' && $n['p2']['translated'] === false);
check('T-03 other locale and base locale are unaffected', $t->names('o1', 'product', ['p1'], 'en')['p1']['translated'] === false && $t->names('o1', 'product', ['p1'], 'sr-Latn')['p1']['name'] === 'Ariel prašak');
check('T-01 the source row is never changed', $pdo->query("SELECT name FROM products WHERE id='p1'")->fetchColumn() === 'Ariel prašak');
$t->set('o1', null, 'product', 'p1', 'ne', 'एरियल पाउडर', 'approved', $ui);
check('T-06 update keeps one row and moves status to approved', (int)$pdo->query("SELECT COUNT(*) FROM translations WHERE entity_id='p1'")->fetchColumn() === 1 && $t->names('o1', 'product', ['p1'], 'ne')['p1']['status'] === 'approved');
$audit = $pdo->query("SELECT action, ip_address FROM audit_logs WHERE entity_id='p1' ORDER BY created_at, action")->fetchAll(PDO::FETCH_ASSOC);
check('T-06 create and update are audited', count($audit) === 2 && in_array('translation.create', array_column($audit, 'action'), true) && in_array('translation.update', array_column($audit, 'action'), true));

$t->set('o1', null, 'category', 'c1', 'ne', 'सरसफाइ', 'draft', $ui);
$t->set('o1', null, 'unit', 'u1', 'ne', 'थान', 'draft', $ui);
check('T-08 categories and units are translatable', $t->names('o1', 'category', ['c1'], 'ne')['c1']['name'] === 'सरसफाइ' && $t->names('o1', 'unit', ['u1'], 'ne')['u1']['name'] === 'थान');

check('base locale cannot hold translations', throws(fn() => $t->set('o1', null, 'product', 'p1', 'sr-Latn', 'x', 'draft', $ui)) === ['translations.error_locale']);
check('unknown locale rejected', throws(fn() => $t->set('o1', null, 'product', 'p1', 'xx', 'x', 'draft', $ui)) === ['translations.error_locale']);
check('empty and over-long names rejected', throws(fn() => $t->set('o1', null, 'product', 'p1', 'ne', '   ', 'draft', $ui)) === ['translations.error_name'] && throws(fn() => $t->set('o1', null, 'product', 'p1', 'ne', str_repeat('अ', 191), 'draft', $ui)) === ['translations.error_name']);
check('unknown status and type rejected', throws(fn() => $t->set('o1', null, 'product', 'p1', 'ne', 'x', 'final', $ui)) === ['translations.error_status'] && throws(fn() => $t->set('o1', null, 'supplier', 'p1', 'ne', 'x', 'draft', $ui)) === ['translations.error_type']);
check('tenant scope: another organization product cannot be translated', throws(fn() => $t->set('o1', null, 'product', 'p3', 'ne', 'x', 'draft', $ui)) === ['translations.error_not_found']);
check('tenant scope: names() does not leak another organization', $t->names('o1', 'product', ['p3'], 'ne') === []);

// T-07 search
check('T-07 search finds by Serbian name', $t->searchProductIds('o1', 'ariel') === ['p1']);
check('T-07 search finds by Nepali name', $t->searchProductIds('o1', 'पाउडर') === ['p1']);
check('T-07 search finds by alias', $t->searchProductIds('o1', 'belilo') === ['p2']);
check('T-07 % and _ are literal (matches only the real % in a name), empty text finds nothing', $t->searchProductIds('o1', '%') === ['p2'] && $t->searchProductIds('o1', 'A_iel') === [] && $t->searchProductIds('o1', 'Ar%l') === [] && $t->searchProductIds('o1', '') === []);
check('T-07 search is limited to the organization', $t->searchProductIds('o1', 'Tuđ') === []);

$t->clear('o1', null, 'product', 'p1', 'ne');
check('clear falls back to Serbian and is audited', $t->names('o1', 'product', ['p1'], 'ne')['p1']['translated'] === false && (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='translation.clear'")->fetchColumn() === 1);
$t->clear('o1', null, 'product', 'p1', 'ne');
check('clearing twice is harmless', (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='translation.clear'")->fetchColumn() === 1);
exit($fail ? 1 : 0);
