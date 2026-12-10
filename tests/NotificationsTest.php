<?php
declare(strict_types=1);
// php tests/NotificationsTest.php  (needs scratch MariaDB with all migrations; see MigratorTest for env vars)
require __DIR__ . '/../src/Infra/MailTransport.php';
require __DIR__ . '/../src/Infra/SmtpTransport.php';
require __DIR__ . '/../src/Infra/MailQueue.php';
require __DIR__ . '/../src/Infra/Notifier.php';
require __DIR__ . '/../src/Infra/Migrator.php';

use Orba\Infra\{MailQueue, MailTransport, Migrator, Notifier, SmtpTransport};

$pdo = new PDO(getenv('ORBA_TEST_DSN') ?: 'mysql:unix_socket=/tmp/mdb.sock;dbname=orba_t', getenv('ORBA_TEST_USER') ?: 'root', getenv('ORBA_TEST_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
(new Migrator($pdo, __DIR__ . '/../database/migrations'))->run();

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }

$pdo->exec("INSERT INTO users (id,email,password_hash,full_name,is_active,created_at,updated_at) VALUES ('u1','a@example.test','x','Ana Č',1,NOW(),NOW()),('u2','b@example.test','x','Off',0,NOW(),NOW())");
$q = new MailQueue($pdo);
$n = new Notifier($pdo, $q);

check('default channel is e-mail for requisition_ordered', $n->channelsFor('u1', 'requisition_ordered') === ['email']);
check('digest is off by default', $n->channelsFor('u1', 'procurement_daily_digest') === []);
check('notify queues e-mail', $n->notify('u1', 'requisition_ordered', 'Poručeno', 'Telo', 'k1') === ['email']);
check('same dedupe key is not queued twice', $n->notify('u1', 'requisition_ordered', 'Poručeno', 'Telo', 'k1') === []);
check('inactive user gets nothing', $n->notify('u2', 'requisition_ordered', 's', 'b', 'k2') === []);
$n->setPreference('u1', 'requisition_on_hold', 'email', false);
check('user can switch e-mail off', $n->notify('u1', 'requisition_on_hold', 's', 'b', 'k3') === []);
$n->setPreference('u1', 'procurement_daily_digest', 'email', true);
check('user can switch e-mail on', $n->channelsFor('u1', 'procurement_daily_digest') === ['email']);
$threw = false; try { $n->setPreference('u1', 'nope', 'email', true); } catch (InvalidArgumentException) { $threw = true; }
check('unknown event rejected', $threw);

// retry and final failure
$fails = new class implements MailTransport { public function send(string $a, ?string $b, string $c, string $d): void { throw new RuntimeException('boom'); } };
$r1 = $q->process($fails); $r2 = $q->process($fails); $r3 = $q->process($fails);
check('failures retried twice then marked failed', $r1['retry'] === 1 && $r2['retry'] === 1 && $r3['failed'] === 1);
check('failed mail is not retried again', $q->process($fails) === ['sent' => 0, 'failed' => 0, 'retry' => 0]);

// real SMTP client against the fake server
$out = sys_get_temp_dir() . '/orba-smtp-out.txt'; @unlink($out);
$srv = proc_open(['python3', __DIR__ . '/fake_smtp.py', '2599', $out], [], $pipes);
usleep(600000);
$pdo->exec("INSERT INTO mail_queue (dedupe_key,to_email,to_name,subject,body_text,status,created_at) VALUES ('k9','a@example.test','Ana Č','Šta je novo','Zdravo, ćirilica i latinica: šđčćž',  'pending', NOW())");
$smtp = new SmtpTransport(['host' => '127.0.0.1', 'port' => 2599, 'secure' => 'none', 'user' => 'u', 'pass' => 'p', 'from_email' => 'orba@example.test', 'from_name' => 'ORBA']);
$r = $q->process($smtp);
check('SMTP client sends queued mail', $r['sent'] === 1);
$raw = (string)@file_get_contents($out);
check('message has UTF-8 base64 body and encoded subject', str_contains($raw, 'charset=UTF-8') && str_contains($raw, 'Subject: =?UTF-8?B?') && str_contains($raw, base64_encode('Zdravo, ćirilica i latinica: šđčćž')));
proc_terminate($srv);
exit($fail === 0 ? 0 : 1);
