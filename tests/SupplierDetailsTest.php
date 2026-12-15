<?php
declare(strict_types=1);
// php tests/SupplierDetailsTest.php  (scratch MariaDB, see NeedsFlowTest)
foreach (['Infra/Migrator', 'Infra/UserAdmin', 'Infra/SupplierAdmin'] as $f) { require __DIR__ . "/../src/$f.php"; }
require __DIR__ . '/../src/Core/I18n.php';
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
$row = fn(string $id) => (function () use ($pdo, $id) { $q = $pdo->prepare('SELECT * FROM suppliers WHERE id = ?'); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC); })();

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW())");
$a = new SupplierAdmin($pdo);

// cleaning
[$c, $e] = SupplierAdmin::cleanExtra(SupplierAdmin::extraFromPost(['order_days' => ['5', '1', '1', '9', 'x'], 'order_cutoff' => '10:30', 'lead_days_min' => '1', 'lead_days_max' => '2', 'min_order_value' => '3500,50', 'order_channel' => 'viber', 'registration_number' => '12345678', 'contact_name' => ' Pera ']));
check('clean: valid input, no errors', $e === []);
check('clean: days sorted, unique, only 1..7', $c['order_days'] === '1,5');
check('clean: cut-off becomes a time, value with comma becomes a decimal', $c['order_cutoff'] === '10:30:00' && $c['min_order_value'] === '3500.50');
check('clean: empty strings become NULL, text trimmed', $c['address'] === null && $c['contact_name'] === 'Pera' && $c['lead_days_min'] === 1);
check('clean: a missing key is not touched', array_keys(SupplierAdmin::cleanExtra(['notes' => 'x'])[0]) === ['notes']);
check('clean: bad cut-off', SupplierAdmin::cleanExtra(['order_cutoff' => '25:00'])[1] === ['suppliers.error_cutoff']);
check('clean: bad registration number', SupplierAdmin::cleanExtra(['registration_number' => '123'])[1] === ['suppliers.error_reg']);
check('clean: minimum lead time above maximum', SupplierAdmin::cleanExtra(['lead_days_min' => '5', 'lead_days_max' => '2'])[1] === ['suppliers.error_lead']);
check('clean: lead time not a number or over 60', SupplierAdmin::cleanExtra(['lead_days_min' => 'a'])[1] === ['suppliers.error_lead'] && SupplierAdmin::cleanExtra(['lead_days_max' => '61'])[1] === ['suppliers.error_lead']);
check('clean: bad minimum value and channel', SupplierAdmin::cleanExtra(['min_order_value' => '12,345'])[1] === ['suppliers.error_min'] && SupplierAdmin::cleanExtra(['order_channel' => 'fax'])[1] === ['suppliers.error_channel']);
check('clean: too long note', SupplierAdmin::cleanExtra(['notes' => str_repeat('a', 2001)])[1] === ['suppliers.error_long']);

// create with details
$id = $a->create('o1', null, 'Pekara Zora', null, 'delivery', '011 1', 'z@x.rs', '', '', SupplierAdmin::extraFromPost(['contact_name' => 'Zora', 'order_days' => ['2', '4'], 'order_cutoff' => '18:00', 'lead_days_min' => '1', 'order_channel' => 'phone', 'payment_terms' => 'gotovina', 'notes' => 'zvati pre 18h']));
$r = $row($id);
check('create: details stored', $r['contact_name'] === 'Zora' && $r['order_days'] === '2,4' && $r['order_cutoff'] === '18:00:00' && (int)$r['lead_days_min'] === 1 && $r['lead_days_max'] === null && $r['order_channel'] === 'phone' && $r['payment_terms'] === 'gotovina' && $r['notes'] === 'zvati pre 18h');
check('create: bad detail refused and nothing stored', err(fn() => $a->create('o1', null, 'Druga', null, 'delivery', null, null, '', '', ['order_channel' => 'fax'])) === ['suppliers.error_channel'] && (int)$pdo->query("SELECT COUNT(*) FROM suppliers WHERE name='Druga'")->fetchColumn() === 0);
check('create without details still works (old call)', $a->create('o1', null, 'Treća', null, 'pickup', null, null) !== '');

// update
$a->update('o1', $id, 'Pekara Zora', null, 'delivery', true, SupplierAdmin::extraFromPost(['contact_name' => 'Zora M.', 'order_days' => ['1']]), '011 2', '');
$r = $row($id);
check('update: details replaced, emptied fields cleared', $r['contact_name'] === 'Zora M.' && $r['order_days'] === '1' && $r['order_cutoff'] === null && $r['order_channel'] === null && $r['notes'] === null);
check('update: phone changed, e-mail cleared', $r['phone'] === '011 2' && $r['email'] === null);
$a->update('o1', $id, 'Pekara Zora 2', null, 'delivery', true);
$r = $row($id);
check('update without details or contact leaves them alone', $r['name'] === 'Pekara Zora 2' && $r['contact_name'] === 'Zora M.' && $r['phone'] === '011 2');
check('update: bad e-mail refused', err(fn() => $a->update('o1', $id, 'Pekara Zora 2', null, 'delivery', true, [], null, 'nije')) === ['suppliers.error_email']);
check('find returns the details', ($a->find('o1', $id)['order_days'] ?? null) === '1');
check('list returns contact and ordering columns', (function () use ($a, $id) { $l = array_column($a->list('o1'), null, 'id'); return $l[$id]['contact_name'] === 'Zora M.' && $l[$id]['order_days'] === '1'; })());

// helper used in product views
require __DIR__ . '/../src/helpers.php';
check('ext_link: https becomes a link with the host, opened safely', str_contains(ext_link('https://www.metro.rs/p?x=1&y=2'), 'metro.rs ↗') && str_contains(ext_link('https://www.metro.rs/p?x=1&y=2'), 'rel="noopener noreferrer"') && str_contains(ext_link('https://www.metro.rs/p?x=1&y=2'), 'x=1&amp;y=2'));
check('ext_link: javascript:, empty and host-less values give nothing', ext_link('javascript:alert(1)') === '' && ext_link('') === '' && ext_link(null) === '' && ext_link('http://') === '');
check('ext_link: custom label', str_contains(ext_link('http://a.rs', 'Spoljni link'), 'Spoljni link ↗'));

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1);
