<?php
declare(strict_types=1);
// php tests/ExpiryTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/Needs', 'Infra/Receiving', 'Infra/Expiry', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos', 'Infra/PriceAge', 'Infra/ProductAdmin'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{Expiry, Migrator, ProductAdmin, Receiving, UserInputException};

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

// ---- pure parsing
check('empty date is null', Expiry::parseDate('') === null && Expiry::parseDate('  ') === null);
check('a real date passes', Expiry::parseDate('2026-12-31') === '2026-12-31');
foreach (['2026-02-30', '2026-13-01', '31.12.2026', 'abc', '1999-12-31', '2999-01-01', '2026-1-5'] as $bad) {
    check("bad date refused: $bad", err(fn() => Expiry::parseDate($bad)) === ['expiry.error_date']);
}
check('no rows: one batch without a date for everything', Expiry::parseRows([], [], 10.0) === [['date' => null, 'qty' => 10.0]]);
check('empty rows are ignored', Expiry::parseRows(['', ''], ['', ''], 10.0) === [['date' => null, 'qty' => 10.0]]);
check('one date without quantity takes everything', Expiry::parseRows(['2026-12-30'], [''], 10.0) === [['date' => '2026-12-30', 'qty' => 10.0]]);
check('two dates with quantities; the rest has no date', Expiry::parseRows(['2026-12-30', '2027-01-10'], ['4', '3,5'], 10.0) === [['date' => '2026-12-30', 'qty' => 4.0], ['date' => '2027-01-10', 'qty' => 3.5], ['date' => null, 'qty' => 2.5]]);
check('quantities that fill the line leave no extra batch', count(Expiry::parseRows(['2026-12-30', '2027-01-10'], ['4', '6'], 10.0)) === 2);
check('several dates need a quantity each', err(fn() => Expiry::parseRows(['2026-12-30', '2027-01-10'], ['4', ''], 10.0)) === ['expiry.error_qty']);
check('sum above what was received is refused', err(fn() => Expiry::parseRows(['2026-12-30', '2027-01-10'], ['7', '6'], 10.0)) === ['expiry.error_qty_sum']);
check('zero or non-numeric quantity is refused', err(fn() => Expiry::parseRows(['2026-12-30', '2027-01-10'], ['0', '5'], 10.0)) === ['expiry.error_qty'] && err(fn() => Expiry::parseRows(['2026-12-30', '2027-01-10'], ['x', '5'], 10.0)) === ['expiry.error_qty']);
check('status: no date / expired / today / inside window / outside window',
    Expiry::status(null, 3, '2026-12-22') === 'missing' && Expiry::status('2026-12-21', 3, '2026-12-22') === 'expired' && Expiry::status('2026-12-22', 3, '2026-12-22') === 'soon'
    && Expiry::status('2026-12-25', 3, '2026-12-22') === 'soon' && Expiry::status('2026-12-26', 3, '2026-12-22') === 'ok');
check('days left counts across a year end', Expiry::daysLeft('2027-01-02', '2026-12-30') === 3 && Expiry::daysLeft('2026-12-29', '2026-12-30') === -1);

// ---- fixtures
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW()),('l2','o1','V','Voždovac',1,NOW(),NOW())");
$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('u1','a@x.rs','x','Ana','sr-Latn',1,0,NOW(),NOW())");
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW())");
$pdo->exec("INSERT INTO product_categories (id,organization_id,name,is_active,created_at) VALUES ('c1','o1','Mlečno',1,NOW()),('c2','o1','Pekara',1,NOW())");
$pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,category_id,name,is_active,created_at,updated_at) VALUES ('p1','o1','u1','c1','Mleko',1,NOW(),NOW()),('p2','o1','u1','c1','Ariel',1,NOW(),NOW()),('p3','o1','u1','c2','Mafin',1,NOW(),NOW())");
$pdo->exec("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('s1','o1','Alfa','delivery',1,NOW(),NOW())");

// ---- the product flag (ProductAdmin::setExpiry) with audit
$pa = new ProductAdmin($pdo);
check('days other than 1..365 are refused', err(fn() => $pa->setExpiry('o1', 'mA', 'p1', true, '0')) === ['products.error_expiry_days'] && err(fn() => $pa->setExpiry('o1', 'mA', 'p1', true, '400')) === ['products.error_expiry_days'] && err(fn() => $pa->setExpiry('o1', 'mA', 'p1', true, 'x')) === ['products.error_expiry_days']);
$pa->setExpiry('o1', 'mA', 'p1', true, '5'); $pa->setExpiry('o1', 'mA', 'p3', true, '');
$pa->setExpiry('o1', 'mA', 'p3', true, '');
check('flag and days stored; empty days = default (null)', (int)$one("SELECT has_expiry FROM product_attributes WHERE product_id = 'p1'") === 1 && (int)$one("SELECT expiry_warn_days FROM product_attributes WHERE product_id = 'p1'") === 5 && $one("SELECT expiry_warn_days FROM product_attributes WHERE product_id = 'p3'") === null);
check('the change is audited once, the same value again is not', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'product.expiry' AND entity_id = 'p3'") === 1 && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'product.expiry' AND entity_id = 'p1'") === 1);
check('find() exposes the flag', ($pa->find('o1', 'p1')['has_expiry'] ?? 0) === 1 && ($pa->find('o1', 'p2')['has_expiry'] ?? 1) === 0);

// ---- receiving creates batches for flagged products only
$po = function (string $id, array $lines) use ($pdo) {
    $pdo->exec("INSERT INTO purchase_orders (id,organization_id,supplier_id,order_number,status,created_by_membership_id,ordered_at,currency,created_at,updated_at) VALUES ('$id','o1','s1','PO-$id','ordered','mA',NOW(),'RSD',NOW(),NOW())");
    foreach ($lines as $i => [$prod, $q]) { $pdo->exec("INSERT INTO purchase_order_items (id,organization_id,purchase_order_id,product_id,quantity,unit_id,created_at) VALUES ('i$id$i','o1','$id','$prod',$q,'u1',NOW())"); }
};
$r = new Receiving($pdo); $x = new Expiry($pdo);
$po('A', [['p1', 10], ['p2', 4], ['p3', 6]]);
$res = $r->receive('o1', 'mA', 'A', 'l1', 'OT-1', [], [], false, ['l1', 'l2'], 'k1', [], 'off', false, ['iA0' => ['dates' => ['2026-12-24', '2027-01-05'], 'qtys' => ['4', '3']]]);
check('receipt succeeded', $res['duplicate'] === false && $res['closed'] === true);
check('flagged product with two dates: two batches plus one without a date', (int)$one("SELECT COUNT(*) FROM stock_batches WHERE product_id = 'p1'") === 3 && (float)$one("SELECT SUM(quantity) FROM stock_batches WHERE product_id = 'p1'") === 10.0 && (int)$one("SELECT COUNT(*) FROM stock_batches WHERE product_id = 'p1' AND expires_on IS NULL") === 1);
check('flagged product without a date: one batch with no date (receiving was not blocked)', (int)$one("SELECT COUNT(*) FROM stock_batches WHERE product_id = 'p3' AND expires_on IS NULL AND quantity = 6") === 1);
check('unflagged product creates no batch', (int)$one("SELECT COUNT(*) FROM stock_batches WHERE product_id = 'p2'") === 0);
check('batches carry location, unit and the delivery line', (int)$one("SELECT COUNT(*) FROM stock_batches WHERE location_id = 'l1' AND unit_id = 'u1' AND delivery_item_id IS NOT NULL AND received_by_membership_id = 'mA' AND organization_id = 'o1'") === 4);
check('every batch has a "received" event', (int)$one("SELECT COUNT(*) FROM stock_batch_events WHERE kind = 'received'") === 4);

$po('B', [['p1', 5]]);
check('an invalid date rejects the whole receipt, nothing is recorded', err(fn() => $r->receive('o1', 'mA', 'B', 'l1', null, [], [], false, ['l1'], 'k2', [], 'off', false, ['iB0' => ['dates' => ['2026-02-31'], 'qtys' => ['']]])) === ['expiry.error_date']
    && (int)$one("SELECT COUNT(*) FROM deliveries WHERE purchase_order_id = 'B'") === 0 && (int)$one("SELECT COUNT(*) FROM stock_batches") === 4 && $one("SELECT status FROM purchase_orders WHERE id = 'B'") === 'ordered');
check('a quantity sum above the received quantity rejects the receipt', err(fn() => $r->receive('o1', 'mA', 'B', 'l1', null, [], [], false, ['l1'], 'k3', [], 'off', false, ['iB0' => ['dates' => ['2026-12-30', '2027-01-02'], 'qtys' => ['4', '4']]])) === ['expiry.error_qty_sum']);
$r->receive('o1', 'mA', 'B', 'l2', null, ['iB0' => '3'], ['iB0' => 'stiglo manje'], false, ['l1', 'l2'], 'k4', [], 'off', false, ['iB0' => ['dates' => ['2026-12-20'], 'qtys' => ['']]]);
check('a partial receipt makes a batch of the arrived quantity only, at the chosen location', (float)$one("SELECT quantity FROM stock_batches WHERE location_id = 'l2' AND product_id = 'p1'") === 3.0);
$again = $r->receive('o1', 'mA', 'B', 'l2', null, ['iB0' => '3'], ['iB0' => 'stiglo manje'], false, ['l1', 'l2'], 'k4', [], 'off', false, ['iB0' => ['dates' => ['2026-12-20'], 'qtys' => ['']]]);
check('the same submit again (double click) is a duplicate and adds no batch', $again['duplicate'] === true && (int)$one("SELECT COUNT(*) FROM stock_batches WHERE location_id = 'l2'") === 1);

// ---- the overview
$today = '2026-12-22';
$all = $x->open('o1', null, [], $today);
check('open batches: no-date first, then by date', count($all) === 5 && $all[0]['expires_on'] === null && $all[1]['expires_on'] === null && $all[2]['expires_on'] === '2026-12-20' && $all[3]['expires_on'] === '2026-12-24' && $all[4]['expires_on'] === '2027-01-05');
$by = []; foreach ($all as $b) { $by[$b['status']] = ($by[$b['status']] ?? 0) + 1; }
check('statuses: 2 missing, 1 expired, 1 soon (5-day window), 1 ok', ($by['missing'] ?? 0) === 2 && ($by['expired'] ?? 0) === 1 && ($by['soon'] ?? 0) === 1 && ($by['ok'] ?? 0) === 1);
check('default warning window is 3 days for a product without its own', Expiry::DEFAULT_WARN_DAYS === 3 && (int)$all[0]['warn_days'] >= 3);
check('filters: location, group, status', count($x->open('o1', null, ['location' => 'l2'], $today)) === 1 && count($x->open('o1', null, ['category' => 'c2'], $today)) === 1 && count($x->open('o1', null, ['status' => 'missing'], $today)) === 2);
check('scope: only the allowed locations; none allowed = nothing', count($x->open('o1', ['l2'], [], $today)) === 1 && $x->open('o1', [], [], $today) === []);
check('another organisation sees nothing', $x->open('o2', null, [], $today) === []);
check('badge counts missing + expired + inside the window (4 of 5)', $x->attentionCount('o1', null, $today) === 4 && $x->attentionCount('o1', ['l2'], $today) === 1 && $x->attentionCount('o1', [], $today) === 0);

// ---- dates: set, change, same value, scope, trail
$missing = $x->open('o1', null, ['category' => 'c1', 'status' => 'missing'], $today)[0]['id'];
$x->setDate('o1', 'mA', $missing, '2027-02-01', '', null);
$x->setDate('o1', 'mA', $missing, '2027-02-01', '', null);
$x->setDate('o1', 'mA', $missing, '2027-02-10', 'ispravka, pogrešno pročitano', null);
$h = $x->history('o1', $missing);
check('first entry = date_set, a change = date_changed with before/after and note; the same date adds nothing', array_column($h, 'kind') === ['received', 'date_set', 'date_changed'] && $h[2]['date_before'] === '2027-02-01' && $h[2]['date_after'] === '2027-02-10' && $h[2]['note'] === 'ispravka, pogrešno pročitano' && $h[1]['who'] === 'Ana');
check('a bad date is refused and nothing changes', err(fn() => $x->setDate('o1', 'mA', $missing, 'nope', '', null)) === ['expiry.error_date'] && err(fn() => $x->setDate('o1', 'mA', $missing, '', '', null)) === ['expiry.error_date']);
check('a batch at a location outside the scope is "not found"; so is one of another organisation', err(fn() => $x->setDate('o1', 'mA', $missing, '2027-03-01', '', ['l2'])) === ['expiry.error_not_found'] && err(fn() => $x->setDate('o2', 'mA', $missing, '2027-03-01', '', null)) === ['expiry.error_not_found']);

// ---- closing: partial, rest, over-quantity, double close; rows stay
$b4 = $x->open('o1', null, ['location' => 'l2'], $today)[0]['id'];   // 3 pieces at l2
check('more than what is left is refused', err(fn() => $x->close('o1', 'mA', $b4, 'consumed', '3,5', '', null)) === ['expiry.error_qty_over']);
check('zero, text and an unknown kind are refused', err(fn() => $x->close('o1', 'mA', $b4, 'consumed', '0', '', null)) === ['expiry.error_qty'] && err(fn() => $x->close('o1', 'mA', $b4, 'consumed', 'x', '', null)) === ['expiry.error_qty'] && err(fn() => $x->close('o1', 'mA', $b4, 'sold', '1', '', null)) === ['expiry.error_qty']);
$x->close('o1', 'mA', $b4, 'consumed', '1', '', null);
$left = $x->open('o1', null, ['location' => 'l2'], $today);
check('partial closing keeps the batch open with the rest', count($left) === 1 && (float)$left[0]['remaining'] === 2.0 && (float)$left[0]['quantity'] === 3.0);
$x->close('o1', 'mA', $b4, 'discarded', '', 'prošao rok', null);
check('closing the rest (empty quantity) closes the batch', $x->open('o1', null, ['location' => 'l2'], $today) === [] && $one('SELECT closed_at FROM stock_batches WHERE id = ?', [$b4]) !== null);
check('a closed batch cannot be closed or dated again; the double click is harmless', err(fn() => $x->close('o1', 'mA', $b4, 'consumed', '', '', null)) === ['expiry.error_closed'] && err(fn() => $x->setDate('o1', 'mA', $b4, '2027-01-01', '', null)) === ['expiry.error_closed']);
check('nothing was deleted: batch and all events are still there', (int)$one('SELECT COUNT(*) FROM stock_batches WHERE id = ?', [$b4]) === 1 && (int)$one("SELECT COUNT(*) FROM stock_batch_events WHERE batch_id = ?", [$b4]) === 3);
$c = $x->recentlyClosed('o1', null);
check('recently closed shows consumed and discarded sums', count($c) === 1 && (float)$c[0]['consumed'] === 1.0 && (float)$c[0]['discarded'] === 2.0 && $c[0]['product'] === 'Mleko');
check('closed list respects the scope', $x->recentlyClosed('o1', ['l1']) === [] && $x->recentlyClosed('o2', null) === []);

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
