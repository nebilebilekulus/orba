<?php
declare(strict_types=1);
// php tests/NeedsFlowTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/LocationAccess', 'Infra/Needs', 'Infra/Ordering', 'Infra/Receiving', 'Infra/ImageEncoder', 'Infra/DeliveryPhotos'] as $f) { require __DIR__ . "/../src/$f.php"; }

use Orba\Infra\{LocationAccess, Migrator, Needs, Ordering, Receiving, UserInputException};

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
$q = fn(string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s; })();
$one = fn(string $sql, array $a = []) => $q($sql, $a)->fetchColumn();

// ---- fixtures: 2 organisations, 3 locations (one inactive), 3 members, products, suppliers
$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom'),('u2','kg','Kilogram','kg')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW()),('l2','o1','V','Voždovac',1,NOW(),NOW()),('l3','o1','X','Stari',0,NOW(),NOW()),('l9','o2','Q','Tuđa',1,NOW(),NOW())");
foreach ([['u1', 'a@x.rs', 'Ana'], ['u2', 'b@x.rs', 'Bora'], ['u3', 'c@x.rs', 'Cica']] as [$id, $mail, $name]) { $pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('$id','$mail','x','$name','sr-Latn',1,0,NOW(),NOW())"); }
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','assigned',NOW(),NOW()),('mB','o1','u2','active','all',NOW(),NOW()),('mC','o1','u3','active','assigned',NOW(),NOW())");
$pdo->exec("INSERT INTO membership_location_access (organization_id,membership_id,location_id) VALUES ('o1','mA','l1'),('o1','mA','l3'),('o1','mC','l2')");
$pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('rH','o1','hygienist','Higijeničar',0,NOW()),('rW','o1','waiter','Konobar',0,NOW())");
foreach ([['p1', 'Ariel prašak', 'u1', 1], ['p2', 'Hlor', 'u1', 1], ['p3', 'Kafa', 'u2', 1], ['p4', 'Ugašen', 'u1', 0], ['p5', 'Sapun', 'u1', 1]] as [$id, $n, $u, $act]) { $pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('$id','o1','$u','$n',$act,NOW(),NOW())"); }
$pdo->exec("INSERT INTO suppliers (id,organization_id,name,fulfilment_mode,is_active,created_at,updated_at) VALUES ('s1','o1','Alfa','delivery',1,NOW(),NOW()),('s2','o1','Beta','pickup',1,NOW(),NOW()),('s3','o1','Gasi','delivery',0,NOW(),NOW())");
$pdo->exec("INSERT INTO product_suppliers (id,organization_id,product_id,supplier_id,order_unit_id,is_preferred,is_active,created_at,updated_at) VALUES ('ps1','o1','p1','s1','u1',1,1,NOW(),NOW()),('ps2','o1','p1','s2','u1',0,1,NOW(),NOW()),('ps3','o1','p3','s2','u2',0,1,NOW(),NOW())");

$n = new Needs($pdo); $o = new Ordering($pdo); $r = new Receiving($pdo);

// ---- location access
check('assigned scope: only active assigned locations', LocationAccess::ids($pdo, 'o1', 'mA') === ['l1']);
check('all scope: every active location of the organisation', LocationAccess::ids($pdo, 'o1', 'mB') === ['l2', 'l1']);
check('named() gives id and name', LocationAccess::named($pdo, 'o1', 'mA') === [['id' => 'l1', 'name' => 'Zvezdara']]);

// ---- entry mode (R-02)
check('default mode is "quantity" (PROCURA behaviour)', $n->modeFor('o1', 'mA', 'l1') === 'quantity');
$pdo->exec("INSERT INTO requisition_modes (organization_id,scope_type,scope_id,mode,updated_at) VALUES ('o1','org','','simple',NOW())");
check('organisation setting applies', $n->modeFor('o1', 'mA', 'l1') === 'simple');
$pdo->exec("INSERT INTO requisition_modes (organization_id,scope_type,scope_id,mode,updated_at) VALUES ('o1','location','l1','quantity',NOW())");
check('location setting beats organisation', $n->modeFor('o1', 'mA', 'l1') === 'quantity' && $n->modeFor('o1', 'mA', 'l2') === 'simple');
$pdo->exec("INSERT INTO requisition_modes (organization_id,scope_type,scope_id,mode,updated_at) VALUES ('o1','role','rH','simple',NOW())");
$pdo->exec("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','mA','rH')");
check('role setting beats location', $n->modeFor('o1', 'mA', 'l1') === 'simple');
$pdo->exec("INSERT INTO requisition_modes (organization_id,scope_type,scope_id,mode,updated_at) VALUES ('o1','role','rW','quantity',NOW())");
$pdo->exec("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','mA','rW')");
check('several roles: "quantity" wins', $n->modeFor('o1', 'mA', 'l1') === 'quantity');
$pdo->exec("DELETE FROM membership_roles WHERE membership_id='mA'");

// ---- create (R-01..R-04)
check('quantity parser: comma, dot, limits', Needs::quantity('1,5', true) === '1.5' && Needs::quantity('', false) === null && err(fn() => Needs::quantity('0', true)) === ['needs.error_quantity'] && err(fn() => Needs::quantity('abc', false)) === ['needs.error_quantity'] && err(fn() => Needs::quantity('1.12345', true)) === ['needs.error_quantity']);
check('location outside the member\'s access is refused', err(fn() => $n->create('o1', 'mA', 'l2', [['product_id' => 'p1']], false, ['l1'])) === ['needs.error_location']);
check('empty submission refused', err(fn() => $n->create('o1', 'mA', 'l1', [], false, ['l1'])) === ['needs.error_empty']);
check('inactive product refused', err(fn() => $n->create('o1', 'mA', 'l1', [['product_id' => 'p4']], false, ['l1'])) === ['needs.error_product']);
check('unknown product refused', err(fn() => $n->create('o1', 'mA', 'l1', [['product_id' => 'zz']], false, ['l1'])) === ['needs.error_product']);
check('quantity mode: missing quantity refused', err(fn() => $n->create('o1', 'mA', 'l1', [['product_id' => 'p1']], true, ['l1'])) === ['needs.error_quantity']);
check('nothing was written by the refusals', (int)$one('SELECT COUNT(*) FROM requisitions') === 0);

$c = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '2'], ['product_id' => 'p2'], ['product_id' => 'p1', 'quantity' => '9']], false, ['l1']);
check('created 2 items (duplicate line in one submission counted once)', count($c['created']) === 2 && $c['conflicts'] === []);
check('request number REQ-YYYYMMDD-XXXXXX', (bool)preg_match('/^REQ-\d{8}-[0-9A-F]{6}$/', (string)$c['request_number']));
check('item without quantity is stored with NULL (simple mode)', $one("SELECT requested_quantity IS NULL FROM requisition_items WHERE product_id='p2'") == 1 && (string)(float)$one("SELECT requested_quantity FROM requisition_items WHERE product_id='p1'") === '2');
check('status history starts with null -> requested', (int)$one("SELECT COUNT(*) FROM requisition_status_history WHERE from_status IS NULL AND to_status='requested' AND changed_by_membership_id='mA'") === 2);
check('demand locks written', (int)$one('SELECT COUNT(*) FROM requisition_demand_locks') === 2);
$p1item = $one("SELECT id FROM requisition_items WHERE product_id='p1'");
$p2item = $one("SELECT id FROM requisition_items WHERE product_id='p2'");

$d = $n->create('o1', 'mB', 'l1', [['product_id' => 'p1', 'quantity' => '1'], ['product_id' => 'p3', 'quantity' => '4']], false, ['l1', 'l2']);
check('already-open product is a conflict, not an error; the rest is created', count($d['created']) === 1 && isset($d['conflicts']['p1']));
check('conflict shows who, when and in which status', $d['conflicts']['p1']['requester'] === 'Ana' && $d['conflicts']['p1']['status'] === 'requested' && $d['conflicts']['p1']['item_id'] === $p1item);
$e = $n->create('o1', 'mB', 'l1', [['product_id' => 'p1']], false, ['l1']);
check('all lines in conflict: no header is created', $e['requisition_id'] === null && (int)$one('SELECT COUNT(*) FROM requisitions') === 2);
$same = $n->create('o1', 'mB', 'l2', [['product_id' => 'p1', 'quantity' => '3']], false, ['l2']);
check('same product at ANOTHER location is a separate need', count($same['created']) === 1);
$stale = $pdo->exec("INSERT INTO requisition_demand_locks (organization_id,location_id,product_id,created_at) VALUES ('o1','l2','p5',NOW())");
$f = $n->create('o1', 'mB', 'l2', [['product_id' => 'p5', 'quantity' => '1']], false, ['l2']);
check('a stale lock row (no open item) does not block a new need', count($f['created']) === 1);

// ---- add quantity, cancel, hold
$n->addQuantity('o1', 'mA', $p2item, '3', false);
check('add quantity to a need that had none: adjustment row, history', (string)(float)$one('SELECT requested_quantity FROM requisition_items WHERE id=?', [$p2item]) === '3' && (int)$one('SELECT COUNT(*) FROM requisition_quantity_adjustments WHERE requisition_item_id=?', [$p2item]) === 1);
$n->addQuantity('o1', 'mA', $p1item, '1,5', false);
check('add quantity to an existing one sums (2 + 1.5)', (string)(float)$one('SELECT requested_quantity FROM requisition_items WHERE id=?', [$p1item]) === '3.5' && (string)(float)$one('SELECT previous_quantity FROM requisition_quantity_adjustments WHERE requisition_item_id=?', [$p1item]) === '2');
check('someone else cannot add quantity unless they manage', err(fn() => $n->addQuantity('o1', 'mC', $p1item, '1', false)) === ['needs.error_not_yours']);
$n->addQuantity('o1', 'mB', $p1item, '1', true);
check('a manager can', (string)(float)$one('SELECT requested_quantity FROM requisition_items WHERE id=?', [$p1item]) === '4.5');
check('another organisation cannot touch the need', err(fn() => $n->addQuantity('o2', 'mB', $p1item, '1', true)) === ['needs.error_not_found']);

check('someone else cannot cancel', err(fn() => $n->cancel('o1', 'mC', $p2item, null, false)) === ['needs.error_not_yours']);
$n->cancel('o1', 'mA', $p2item, 'greška', false);
check('requester cancels own need; status, history and reason', $one('SELECT status FROM requisition_items WHERE id=?', [$p2item]) === 'cancelled' && $one("SELECT note FROM requisition_status_history WHERE requisition_item_id=? AND to_status='cancelled'", [$p2item]) === 'greška');
check('lock released when no open need remains for the pair', (int)$one("SELECT COUNT(*) FROM requisition_demand_locks WHERE location_id='l1' AND product_id='p2'") === 0);
check('lock kept while another need for the pair is open', (int)$one("SELECT COUNT(*) FROM requisition_demand_locks WHERE location_id='l1' AND product_id='p1'") === 1);
check('a cancelled need cannot be cancelled again', err(fn() => $n->cancel('o1', 'mA', $p2item, null, true)) === ['needs.error_state']);
$again = $n->create('o1', 'mA', 'l1', [['product_id' => 'p2', 'quantity' => '1']], false, ['l1']);
check('after cancelling, the product can be requested again', count($again['created']) === 1);

$p2b = $again['created'][0]['item_id'];
check('unknown hold reason refused', err(fn() => $n->hold('o1', 'mB', $p2b, 'whatever', null)) === ['needs.error_hold_reason']);
$n->hold('o1', 'mB', $p2b, 'price_check', 'pitati cenu');
check('hold is a flag, status stays "requested"', $one('SELECT status FROM requisition_items WHERE id=?', [$p2b]) === 'requested' && $one('SELECT hold_reason_code FROM requisition_items WHERE id=?', [$p2b]) === 'price_check');

// ---- list scoping
$all = $n->list('o1', null, null);
check('list: organisation-wide', count($all) === 6);
check('list: restricted to location l2', count($n->list('o1', ['l2'], null)) === 2);
check('list: only own needs', count($n->list('o1', null, 'mA')) === 3 && count($n->list('o1', [], null)) === 0);
check('list: other organisation sees nothing', $n->list('o2', null, null) === []);

// ---- worklist (R-07)
$w = $o->worklist('o1', null);
$grp = fn($supplier) => array_values(array_filter($w['groups'], fn($g) => ($g['supplier']['id'] ?? null) === $supplier))[0] ?? null;
check('"No supplier" group is listed first', $w['groups'][0]['supplier'] === null);
check('preferred supplier (Alfa) is the effective one for Ariel', $grp('s1') !== null && $grp('s1')['products'][0]['product_id'] === 'p1');
check('Ariel from two locations is one product line with summed quantity 4.5+3', $grp('s1')['products'][0]['total'] === 7.5 && count($grp('s1')['products'][0]['lines']) === 2);
check('only active link of Kafa makes Beta effective (single link)', $grp('s2') !== null && $grp('s2')['products'][0]['product_id'] === 'p3' && $grp('s2')['supplier']['mode'] === 'pickup');
check('products without a link land in "No supplier" (Sapun)', array_column($w['groups'][0]['products'], 'product_id') === ['p5']);
check('held needs are listed apart and not in groups', count($w['held']) === 1 && $w['held'][0]['hold_reason_code'] === 'price_check');
check('Ariel offers both active suppliers as choices, preferred first', array_column($grp('s1')['products'][0]['choices'], 'id') === ['s1', 's2']);
check('count (badge) = 4 not on hold', $o->count('o1', null) === 4 && $o->count('o1', ['l2']) === 2 && $o->count('o1', []) === 0);
check('worklist scoped to a location', count($o->worklist('o1', ['l2'])['groups']) >= 1 && $o->worklist('o1', [])['groups'] === []);

// ---- choose supplier
check('inactive supplier refused', err(fn() => $o->assignSupplier('o1', 'mB', [$p1item], 's3', false)) === ['ordering.error_supplier']);
$o->assignSupplier('o1', 'mB', [$p1item], 's2', false);
check('Ariel at Zvezdara moved to Beta, the other Ariel stays with Alfa', $one('SELECT selected_supplier_id FROM requisition_items WHERE id=?', [$p1item]) === 's2');
$sapun = $one("SELECT id FROM requisition_items WHERE product_id='p5'");
$o->assignSupplier('o1', 'mB', [$sapun], 's1', true);
check('createLink adds the missing product-supplier link (inactive=0, not preferred)', (int)$one("SELECT COUNT(*) FROM product_suppliers WHERE product_id='p5' AND supplier_id='s1' AND is_preferred=0 AND is_active=1") === 1);
$o->assignSupplier('o1', 'mB', [$sapun], 's1', true);
check('createLink twice does not duplicate', (int)$one("SELECT COUNT(*) FROM product_suppliers WHERE product_id='p5' AND supplier_id='s1'") === 1);

// ---- place order (R-08)
$ariel2 = $one("SELECT ri.id FROM requisition_items ri JOIN requisitions r ON r.id=ri.requisition_id WHERE ri.product_id='p1' AND r.location_id='l2'");
check('missing quantity refused', err(fn() => $o->placeOrder('o1', 'mB', 's1', [$sapun => ''])) === ['needs.error_quantity']);
check('inactive supplier refused', err(fn() => $o->placeOrder('o1', 'mB', 's3', [$sapun => '1'])) === ['ordering.error_supplier']);
check('held need cannot be ordered', err(fn() => $o->placeOrder('o1', 'mB', 's1', [$p2b => '1'])) === ['ordering.error_changed']);
check('empty order refused', err(fn() => $o->placeOrder('o1', 'mB', 's1', [])) === ['ordering.error_empty']);
check('another organisation cannot order our needs', err(fn() => $o->placeOrder('o2', 'mB', 's1', [$sapun => '1'])) === ['ordering.error_not_found'] || err(fn() => $o->placeOrder('o2', 'mB', 's1', [$sapun => '1'])) === ['ordering.error_supplier']);
check('nothing was ordered by the refusals', (int)$one('SELECT COUNT(*) FROM purchase_orders') === 0);
$po = $o->placeOrder('o1', 'mB', 's1', [$ariel2 => '3', $sapun => '10']);
check('order made, PO-YYYYMMDD-XXXXXX', $po['items'] === 2 && (bool)preg_match('/^PO-\d{8}-[0-9A-F]{6}$/', $po['number']));
check('PO is "ordered" with supplier and no prices (price source is open)', $one('SELECT status FROM purchase_orders WHERE id=?', [$po['id']]) === 'ordered' && $one('SELECT COUNT(*) FROM purchase_order_items WHERE purchase_order_id=? AND unit_price IS NOT NULL', [$po['id']]) == 0);
check('one PO item per product, allocation per need', (int)$one('SELECT COUNT(*) FROM purchase_order_items WHERE purchase_order_id=?', [$po['id']]) === 2 && (int)$one('SELECT COUNT(*) FROM purchase_order_allocations') === 2);
check('link id recorded on the PO item where a link exists', $one("SELECT product_supplier_id FROM purchase_order_items WHERE product_id='p1'") === 'ps1');
check('needs are now ordered_pending_delivery with history', $one('SELECT status FROM requisition_items WHERE id=?', [$ariel2]) === 'ordered_pending_delivery' && (int)$one("SELECT COUNT(*) FROM requisition_status_history WHERE to_status='ordered_pending_delivery'") === 2);
check('ordering the same needs again fails (no double order on double click)', err(fn() => $o->placeOrder('o1', 'mB', 's1', [$ariel2 => '3', $sapun => '10'])) === ['ordering.error_changed'] && (int)$one('SELECT COUNT(*) FROM purchase_orders') === 1);
check('requested quantity of the need was NOT overwritten by the ordered quantity (R-11)', (string)(float)$one('SELECT requested_quantity FROM requisition_items WHERE id=?', [$ariel2]) === '3' && (string)(float)$one('SELECT requested_quantity FROM requisition_items WHERE id=?', [$sapun]) === '1');
check('ordered quantity lives in the allocation (10 for Sapun)', (string)(float)$one('SELECT allocated_quantity FROM purchase_order_allocations WHERE requisition_item_id=?', [$sapun]) === '10');
check('cancelling an ordered need is not allowed here', err(fn() => $n->cancel('o1', 'mB', $sapun, 'x', true)) === ['needs.error_state']);

// two needs of one product in one PO -> one PO item with the sum
$o->assignSupplier('o1', 'mB', [$p1item], 's1', false);
$po2 = $o->placeOrder('o1', 'mB', 's1', [$p1item => '4.5']);
check('second order for the remaining Ariel', $po2['items'] === 1);

// ---- receiving (R-10)
$open = $r->openOrders('o1', null);
check('two open orders listed with lines and locations', count($open) === 2 && count($open[0]['lines']) >= 1 && $open[0]['locations'] !== []);
check('orders are filtered by the receiver\'s locations', count($r->openOrders('o1', ['l1'])) === 1 && $r->openOrders('o1', ['l9']) === []);
$k = fn() => bin2hex(random_bytes(8));
check('location outside access refused', err(fn() => $r->receive('o1', 'mC', $po['id'], 'l1', 'OT-1', [], [], false, ['l2'], $k())) === ['receiving.error_location']);
check('unknown order refused', err(fn() => $r->receive('o1', 'mB', 'nope', 'l1', null, [], [], false, ['l1'], $k())) === ['receiving.error_not_found']);
$lines = $r->lines('o1', $po['id']);
$sapunLine = array_values(array_filter($lines, fn($l) => $l['product'] === 'Sapun'))[0];
check('deviation without a note is refused', err(fn() => $r->receive('o1', 'mB', $po['id'], 'l1', 'OT-1', [$sapunLine['id'] => '6'], [], false, ['l1', 'l2'], $k())) === ['receiving.error_note']);
check('bad quantity refused', err(fn() => $r->receive('o1', 'mB', $po['id'], 'l1', 'OT-1', [$sapunLine['id'] => 'x'], [], false, ['l1', 'l2'], $k())) === ['receiving.error_quantity']);
check('nothing was received by the refusals', (int)$one('SELECT COUNT(*) FROM deliveries') === 0);

$key = $k();
$got = $r->receive('o1', 'mB', $po['id'], 'l1', 'OT-1', [$sapunLine['id'] => '6'], [$sapunLine['id'] => 'stiglo 6 od 10'], false, ['l1', 'l2'], $key);
check('partial receipt: not closed', $got['closed'] === false && $got['duplicate'] === false);
check('the received item is partially_delivered, the other (Ariel 3, as written) is delivered', $one('SELECT status FROM requisition_items WHERE id=?', [$sapun]) === 'partially_delivered' && $one('SELECT status FROM requisition_items WHERE id=?', [$ariel2]) === 'delivered');
check('PO stays "ordered" while goods are owed', $one('SELECT status FROM purchase_orders WHERE id=?', [$po['id']]) === 'ordered');
check('delivery has the note number and the location', $one('SELECT delivery_number FROM deliveries WHERE id=?', [$got['delivery_id']]) === 'OT-1' && $one('SELECT received_at_location_id FROM deliveries WHERE id=?', [$got['delivery_id']]) === 'l1');
check('discrepancy note stored on the line', $one("SELECT discrepancy_note FROM delivery_items WHERE purchase_order_item_id=?", [$sapunLine['id']]) === 'stiglo 6 od 10');
$dup = $r->receive('o1', 'mB', $po['id'], 'l1', 'OT-1', [$sapunLine['id'] => '6'], [$sapunLine['id'] => 'stiglo 6 od 10'], false, ['l1', 'l2'], $key);
check('same form submitted twice = same delivery, nothing doubled', $dup['duplicate'] === true && $dup['delivery_id'] === $got['delivery_id'] && (int)$one('SELECT COUNT(*) FROM deliveries') === 1 && (string)(float)$one('SELECT SUM(allocated_received_quantity) FROM delivery_allocations WHERE requisition_item_id=?', [$sapun]) === '6');
check('ordered quantities never changed by receiving (R-11)', (string)(float)$one('SELECT allocated_quantity FROM purchase_order_allocations WHERE requisition_item_id=?', [$sapun]) === '10' && (string)(float)$one('SELECT quantity FROM purchase_order_items WHERE id=?', [$sapunLine['id']]) === '10');
$l2 = array_values(array_filter($r->lines('o1', $po['id']), fn($l) => $l['product'] === 'Sapun'))[0];
check('remaining is now 4', $l2['remaining'] === '4' && $l2['got'] === '6');
$got2 = $r->receive('o1', 'mB', $po['id'], 'l1', 'OT-2', [], [], false, ['l1'], $k());
check('the rest "as written" closes the order and the need', $got2['closed'] === true && $one('SELECT status FROM purchase_orders WHERE id=?', [$po['id']]) === 'received' && $one('SELECT status FROM requisition_items WHERE id=?', [$sapun]) === 'delivered');
check('delivered needs release the demand lock', (int)$one("SELECT COUNT(*) FROM requisition_demand_locks WHERE location_id='l2' AND product_id='p5'") === 0);
check('received order cannot be received again', err(fn() => $r->receive('o1', 'mB', $po['id'], 'l1', null, [], [], false, ['l1'], $k())) === ['receiving.error_state']);
check('history has the full life of the Sapun need', (int)$one('SELECT COUNT(*) FROM requisition_status_history WHERE requisition_item_id=?', [$sapun]) >= 4);

// remainder closed with a reason
$ln = $r->lines('o1', $po2['id'])[0];
$short = $r->receive('o1', 'mB', $po2['id'], 'l1', 'OT-3', [$ln['id'] => '2'], [$ln['id'] => 'dobavljač nema više'], true, ['l1'], $k());
check('short delivery with "close the rest": order closed, need keeps what arrived (delivered)', $short['closed'] === true && $one('SELECT status FROM requisition_items WHERE id=?', [$p1item]) === 'delivered' && $one("SELECT reason_code FROM requisition_status_history WHERE requisition_item_id=? ORDER BY changed_at DESC, id DESC LIMIT 1", [$p1item]) !== null);
check('nothing arrived and the rest closed: need is cancelled', (function () use ($n, $o, $r, $pdo, $k, $one) {
    $c = $n->create('o1', 'mB', 'l2', [['product_id' => 'p2', 'quantity' => '2']], false, ['l2']);
    $id = $c['created'][0]['item_id'];
    $po = $o->placeOrder('o1', 'mB', 's1', [$id => '2']);
    $ln = $r->lines('o1', $po['id'])[0];
    $r->receive('o1', 'mB', $po['id'], 'l1', null, [$ln['id'] => '0'], [$ln['id'] => 'nije stiglo'], true, ['l1'], $k());
    return $one('SELECT status FROM requisition_items WHERE id=?', [$id]) === 'cancelled';
})());
check('all-zero receipt without closing the rest is refused', (function () use ($n, $o, $r, $k) {
    $c = $n->create('o1', 'mB', 'l2', [['product_id' => 'p3', 'quantity' => '2']], false, ['l2']);
    $po = $o->placeOrder('o1', 'mB', 's2', [$c['created'][0]['item_id'] => '2']);
    $ln = $r->lines('o1', $po['id'])[0];
    return err(fn() => $r->receive('o1', 'mB', $po['id'], 'l1', null, [$ln['id'] => '0'], [$ln['id'] => 'x'], false, ['l1'], $k())) === ['receiving.error_empty'];
})());

// R-14: cancelling after ordering, procurement only, with a reason, before anything is received
$cx = $n->create('o1', 'mB', 'l2', [['product_id' => 'p2', 'quantity' => '2']], false, ['l2']);
$cid = $cx['created'][0]['item_id'];
$o->placeOrder('o1', 'mB', 's1', [$cid => '2']);
check('after ordering: the requester / location manager cannot cancel', err(fn() => $n->cancel('o1', 'mB', $cid, 'x', true)) === ['needs.error_state']);
check('after ordering: procurement needs a reason', err(fn() => $n->cancel('o1', 'mB', $cid, '  ', true, true)) === ['needs.error_reason'] && $one('SELECT status FROM requisition_items WHERE id=?', [$cid]) === 'ordered_pending_delivery');
$n->cancel('o1', 'mB', $cid, 'dobavljač nema', false, true);
check('procurement cancels with a reason: cancelled, history, demand lock released', $one('SELECT status FROM requisition_items WHERE id=?', [$cid]) === 'cancelled'
    && $one("SELECT note FROM requisition_status_history WHERE requisition_item_id=? AND reason_code='cancelled_after_order'", [$cid]) === 'dobavljač nema'
    && (int)$one("SELECT COUNT(*) FROM requisition_demand_locks WHERE location_id='l2' AND product_id='p2'") === 0);
check('cancelled need cannot be cancelled again', err(fn() => $n->cancel('o1', 'mB', $cid, 'opet', false, true)) === ['needs.error_state']);
$cy = $n->create('o1', 'mB', 'l2', [['product_id' => 'p2', 'quantity' => '2']], false, ['l2']);
$cyid = $cy['created'][0]['item_id'];
$poY = $o->placeOrder('o1', 'mB', 's1', [$cyid => '2']);
$r->receive('o1', 'mB', $poY['id'], 'l1', null, [$r->lines('o1', $poY['id'])[0]['id'] => '1'], [$r->lines('o1', $poY['id'])[0]['id'] => 'pola'], false, ['l1'], $k());
check('once something was received it can no longer be cancelled', err(fn() => $n->cancel('o1', 'mB', $cyid, 'kasno', false, true)) === ['needs.error_state']);
check('catalogue untouched except the one explicit link (products unchanged: 5 rows)', (int)$one('SELECT COUNT(*) FROM products') === 5 && $one("SELECT name FROM products WHERE id='p1'") === 'Ariel prašak');

echo $fail === 0 ? "ALL OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
