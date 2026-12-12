<?php
declare(strict_types=1);
// php tests/ApprovalsTest.php  (needs scratch MariaDB; see MigratorTest for env vars)
foreach (['Infra/Migrator', 'Infra/MailTransport', 'Infra/MailQueue', 'Core/I18n', 'Core/PasswordPolicy', 'Infra/UserAdmin', 'Infra/ProductSearch', 'Infra/ImageEncoder', 'Infra/PriceAge', 'Infra/ProductAdmin', 'Infra/Needs', 'Infra/Ordering', 'Infra/Notifier', 'Infra/Approvals'] as $f) { require __DIR__ . "/../src/$f.php"; }
\Orba\Core\I18n::init(__DIR__ . '/../lang', 'sr-Latn');

use Orba\Infra\{Approvals, Migrator, Needs, Ordering, ProductAdmin, UserInputException};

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

$pdo->exec("INSERT INTO organizations (id,name,slug,created_at,updated_at) VALUES ('o1','A','a',NOW(),NOW()),('o2','B','b',NOW(),NOW())");
$pdo->exec("INSERT INTO units_of_measure (id,code,name,symbol) VALUES ('u1','kom','Komad','kom')");
$pdo->exec("INSERT INTO locations (id,organization_id,code,name,is_active,created_at,updated_at) VALUES ('l1','o1','Z','Zvezdara',1,NOW(),NOW())");
foreach ([['u1', 'a@x.rs', 'Ana'], ['u2', 'b@x.rs', 'Boris'], ['u3', 'c@x.rs', 'Cica']] as [$id, $m, $n]) { $pdo->exec("INSERT INTO users (id,email,password_hash,full_name,language_preference,is_active,must_change_password,created_at,updated_at) VALUES ('$id','$m','x','$n','sr-Latn',1,0,NOW(),NOW())"); }
$pdo->exec("INSERT INTO memberships (id,organization_id,user_id,status,location_access_scope,created_at,updated_at) VALUES ('mA','o1','u1','active','all',NOW(),NOW()),('mB','o1','u2','active','all',NOW(),NOW()),('mC','o1','u3','active','all',NOW(),NOW())");
$pdo->exec("INSERT INTO roles (id,organization_id,code,name,is_system,created_at) VALUES ('rM','o1','management','Management',0,NOW()),('rX','o2','x','Tuđa',0,NOW())");
$pdo->exec("INSERT INTO membership_roles (organization_id,membership_id,role_id) VALUES ('o1','mC','rM')");
foreach ([['p1', 'Kafa'], ['p2', 'Sapun'], ['p3', 'Hlor']] as [$id, $n]) { $pdo->exec("INSERT INTO products (id,organization_id,base_unit_id,name,is_active,created_at,updated_at) VALUES ('$id','o1','u1','$n',1,NOW(),NOW())"); }

$ap = new Approvals($pdo); $pa = new ProductAdmin($pdo, ''); $n = new Needs($pdo);

// ---- attributes (price, resale)
check('bad price refused', err(fn() => $pa->setAttributes('o1', 'mA', 'p1', '1.250,5', false)) === ['products.error_price'] && err(fn() => $pa->setAttributes('o1', 'mA', 'p1', '0', false)) === ['products.error_price']);
$pa->setAttributes('o1', 'mA', 'p1', '100,50', true);
check('price with comma stored with 2 decimals, resale mark stored', $one("SELECT indicative_price FROM product_attributes WHERE product_id='p1'") === '100.50' && (int)$one("SELECT for_resale FROM product_attributes WHERE product_id='p1'") === 1 && (float)$pa->find('o1', 'p1')['indicative_price'] === 100.5 && $pa->find('o1', 'p1')['for_resale'] === 1);
$c = (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.attributes'");
$pa->setAttributes('o1', 'mA', 'p1', '100.5', true);
check('same values again: no audit row', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='product.attributes'") === $c && $c === 1);
$pa->setAttributes('o1', 'mA', 'p2', '40', false);
$pa->setAttributes('o1', 'mA', 'p1', '', true);
check('empty price clears it', $one("SELECT indicative_price FROM product_attributes WHERE product_id='p1'") === null);
$pa->setAttributes('o1', 'mA', 'p1', '100', false);
check('another organisation: product not found', err(fn() => $pa->setAttributes('o2', null, 'p1', '5', false)) === ['products.error_not_found']);

// ---- rule
check('no rule: nothing needs approval, nobody may approve', $ap->check('o1', ['p1' => '5'])['required'] === false && !$ap->canApprove('o1', 'mB', false));
check('rule cannot be switched on without a valid approver', err(fn() => $ap->setRule('o1', 'mA', true, '', 'membership', 'zz')) === ['approvals.error_approver'] && err(fn() => $ap->setRule('o1', 'mA', true, '', 'role', 'rX')) === ['approvals.error_approver'] && $ap->rule('o1') === null);
check('bad threshold refused', err(fn() => $ap->setRule('o1', 'mA', true, 'abc', 'membership', 'mB')) === ['approvals.error_threshold'] && err(fn() => $ap->setRule('o1', 'mA', true, '0', 'membership', 'mB')) === ['approvals.error_threshold']);
$ap->setRule('o1', 'mA', true, '1000', 'membership', 'mB', '1.1.1.1', 'UA');
$r = $ap->rule('o1');
check('rule stored with approver name', $r['is_enabled'] === true && $r['threshold'] === '1000.00' && $r['approver_name'] === 'Boris' && (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action='approval.rule'") === 1);

// ---- check()
check('below the threshold: no approval', $ap->check('o1', ['p1' => '5']) === ['required' => false, 'total' => 500.0, 'unpriced' => 0]);
check('at the threshold: approval (>=)', $ap->check('o1', ['p1' => '10'])['required'] === true);
check('sum over lines; missing quantity counts as 1', $ap->check('o1', ['p1' => '9', 'p2' => null]) === ['required' => true, 'total' => 940.0, 'unpriced' => 0] || $ap->check('o1', ['p1' => '9', 'p2' => null])['total'] === 940.0);
check('unpriced products count as 0 and are reported', $ap->check('o1', ['p3' => '999', 'p1' => '1']) === ['required' => false, 'total' => 100.0, 'unpriced' => 1]);
$ap->setRule('o1', 'mA', true, '', 'membership', 'mB');
check('no threshold: every basket needs approval, even unpriced', $ap->check('o1', ['p3' => '1'])['required'] === true && $ap->rule('o1')['threshold'] === null);
$ap->setRule('o1', 'mA', false, '', 'membership', 'mB');
check('switched off: nothing needs approval, approver kept', $ap->check('o1', ['p1' => '99'])['required'] === false && $ap->rule('o1')['approver_id'] === 'mB' && $ap->rule('o1')['is_enabled'] === false);
$ap->setRule('o1', 'mA', true, '1000', 'membership', 'mB');

// ---- who may approve
check('designated person may approve; others may not; Super Admin always', $ap->canApprove('o1', 'mB', false) && !$ap->canApprove('o1', 'mA', false) && !$ap->canApprove('o1', 'mC', false) && $ap->canApprove('o1', 'mA', true));
$ap->setRule('o1', 'mA', true, '1000', 'role', 'rM');
check('role approver: holders of the role may approve', $ap->canApprove('o1', 'mC', false) && !$ap->canApprove('o1', 'mB', false) && $ap->rule('o1')['approver_name'] === 'Management');
$ap->setRule('o1', 'mA', true, '1000', 'membership', 'mB');

// ---- the flow
$decide = fn(array $q) => $ap->check('o1', $q)['required'] ? 'awaiting_approval' : 'requested';
$small = $n->create('o1', 'mA', 'l1', [['product_id' => 'p2', 'quantity' => '2']], true, ['l1'], '', '', null, $decide);
check('small basket goes straight to "requested"', $small['status'] === 'requested' && $one("SELECT status FROM requisition_items WHERE requisition_id=?", [$small['requisition_id']]) === 'requested');
$big = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '20'], ['product_id' => 'p3', 'quantity' => '1']], true, ['l1'], '', '', null, $decide);
check('big basket: all its needs await approval, history says so', $big['status'] === 'awaiting_approval' && (int)$one("SELECT COUNT(*) FROM requisition_items WHERE requisition_id=? AND status='awaiting_approval'", [$big['requisition_id']]) === 2
    && (int)$one("SELECT COUNT(*) FROM requisition_status_history WHERE to_status='awaiting_approval'") === 2);
check('waiting needs are not in the ordering worklist', (new Ordering($pdo))->count('o1', null) === 1);
check('waiting needs block duplicates (they are open)', count($n->existing('o1', 'l1', ['p1', 'p3'])) === 2);
check('pendingCount counts baskets', $ap->pendingCount('o1') === 1 && count($ap->pending('o1')) === 1 && $ap->pending('o1')[0]['total'] === 2000.0 && count($ap->pending('o1')[0]['lines']) === 2);
check('someone else may not decide', err(fn() => $ap->decide('o1', 'mA', false, $big['requisition_id'], true, '')) === ['approvals.error_forbidden']);
check('rejecting needs a reason', err(fn() => $ap->decide('o1', 'mB', false, $big['requisition_id'], false, '  ')) === ['approvals.error_reason']);
check('unknown basket: nothing waiting', err(fn() => $ap->decide('o1', 'mB', false, 'nope', true, '')) === ['approvals.error_done']);
$bigOpen = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '20']], true, ['l1'], '', '', null, $decide);
check('a duplicate of a waiting need creates nothing', $bigOpen['requisition_id'] === null && isset($bigOpen['conflicts']['p1']));
check('approve: needs become "requested", history "approved", then in the worklist', $ap->decide('o1', 'mB', false, $big['requisition_id'], true, '') === 2
    && (int)$one("SELECT COUNT(*) FROM requisition_items WHERE requisition_id=? AND status='requested'", [$big['requisition_id']]) === 2
    && (int)$one("SELECT COUNT(*) FROM requisition_status_history WHERE reason_code='approved' AND changed_by_membership_id='mB'") === 2 && (new Ordering($pdo))->count('o1', null) === 3);
check('deciding twice: nothing left to decide', err(fn() => $ap->decide('o1', 'mB', false, $big['requisition_id'], true, '')) === ['approvals.error_done']);
$big2 = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '20']], true, ['l1'], '', '', null, fn() => 'awaiting_approval');
check('p1 is open again so the second basket was a duplicate', $big2['requisition_id'] === null);
$pdo->exec("UPDATE requisition_items SET status='delivered' WHERE product_id IN ('p1','p3')");
$pdo->exec("DELETE FROM requisition_demand_locks");
$big3 = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '20']], true, ['l1'], '', '', null, $decide);
check('new basket awaits again', $big3['status'] === 'awaiting_approval');
check('reject: needs cancelled with the reason, lock released, never ordered', $ap->decide('o1', 'mB', false, $big3['requisition_id'], false, 'Preskupo') === 1
    && $one("SELECT status FROM requisition_items WHERE requisition_id=?", [$big3['requisition_id']]) === 'cancelled'
    && $one("SELECT note FROM requisition_status_history WHERE reason_code='rejected'") === 'Preskupo' && $ap->pendingCount('o1') === 0);
check('Super Admin may decide', ($x = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '20']], true, ['l1'], '', '', null, $decide)) && $ap->decide('o1', 'mA', true, $x['requisition_id'], true, '') === 1);
check('decisions are audited', (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action IN ('approval.approve','approval.reject')") === 3);

// ---- e-mail notifications (R-15, first slice)
$pdo->exec("DELETE FROM mail_queue");
check('approvers: the designated person', array_column($ap->approvers('o1'), 'id') === ['u2']);
check('waiting basket: one mail to the approver in his language', $ap->notifyWaiting('o1', 'RQ1', 'Ana', 2000) === 1 && (int)$one("SELECT COUNT(*) FROM mail_queue WHERE to_email='b@x.rs' AND status='pending' AND body_text LIKE '%Ana%' AND body_text LIKE '%2.000,00%'") === 1);
check('same basket again: deduplicated', $ap->notifyWaiting('o1', 'RQ1', 'Ana', 2000) === 0);
$ap->setRule('o1', 'mA', true, '1000', 'role', 'rM');
check('role approver: mails go to every holder of the role', array_column($ap->approvers('o1'), 'id') === ['u3']);
$ap->setRule('o1', 'mA', true, '1000', 'membership', 'mB');
$pdo->exec("UPDATE requisition_items SET status='delivered'"); $pdo->exec('DELETE FROM requisition_demand_locks');
$d1 = $n->create('o1', 'mA', 'l1', [['product_id' => 'p1', 'quantity' => '20']], true, ['l1'], '', '', null, fn() => 'awaiting_approval');
$pdo->exec("DELETE FROM mail_queue");
check('decision mails the requester (approve)', $ap->notifyDecided('o1', $d1['requisition_id'], true, '') === 1 && (int)$one("SELECT COUNT(*) FROM mail_queue WHERE to_email='a@x.rs' AND body_text LIKE '%odobren%'") === 1);
check('decision mails the requester (reject with reason)', $ap->notifyDecided('o1', $d1['requisition_id'], false, 'Preskupo') === 1 && (int)$one("SELECT COUNT(*) FROM mail_queue WHERE body_text LIKE '%Preskupo%'") === 1);
$pdo->exec("INSERT INTO notification_prefs (user_id, event_code, channel, enabled, updated_at) VALUES ('u2','approval_requested','email',0,NOW())");
$pdo->exec("DELETE FROM mail_queue");
check('a user who switched the event off gets no mail', $ap->notifyWaiting('o1', 'RQ2', 'Ana', 5) === 0 && (int)$one('SELECT COUNT(*) FROM mail_queue') === 0);
check('unknown requisition: no mail, no error', $ap->notifyDecided('o1', 'nope', true, '') === 0);

echo $fail === 0 ? "\nALL OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
