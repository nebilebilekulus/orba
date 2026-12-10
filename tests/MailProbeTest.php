<?php
declare(strict_types=1);
// php tests/MailProbeTest.php  (no database needed)
require __DIR__ . '/../src/Infra/MailTransport.php';
require __DIR__ . '/../src/Infra/SmtpTransport.php';
require __DIR__ . '/../src/Infra/MailProbe.php';
use Orba\Infra\{MailProbe, MailTransport};

$fail = 0;
function check(string $what, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) { $fail++; } }

check('empty smtp config is reported', MailProbe::send(null, 'a@example.test', null, 's', 'b') === ['ok' => false, 'error' => 'not_configured']);
check('empty host is reported', MailProbe::send(['host' => ''], 'a@example.test', null, 's', 'b')['error'] === 'not_configured');

$sent = [];
$good = new class($sent) implements MailTransport { public function __construct(private array &$s) {} public function send(string $a, ?string $b, string $c, string $d): void { $this->s[] = [$a, $c]; } };
check('success returns ok', MailProbe::send(['host' => 'x'], 'a@example.test', 'Ana', 'Subj', 'Body', $good) === ['ok' => true, 'error' => null]);
check('message went to the given address', $sent === [['a@example.test', 'Subj']]);

$bad = new class implements MailTransport { public function send(string $a, ?string $b, string $c, string $d): void { throw new RuntimeException('535 auth failed'); } };
check('transport failure returns the reason', MailProbe::send(['host' => 'x'], 'a@example.test', null, 's', 'b', $bad) === ['ok' => false, 'error' => '535 auth failed']);

// Real transport, closed port: the error must be reported, not thrown.
$r = MailProbe::send(['host' => '127.0.0.1', 'port' => 1, 'secure' => 'none', 'user' => '', 'pass' => '', 'from_email' => 'o@example.test', 'from_name' => 'O'], 'a@example.test', null, 's', 'b');
check('unreachable server gives a readable error', $r['ok'] === false && str_starts_with((string)$r['error'], 'SMTP connect failed'));
exit($fail ? 1 : 0);
