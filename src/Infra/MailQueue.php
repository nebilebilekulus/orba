<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;
use Throwable;

/** Outgoing e-mail queue: dedupe by key, at most MAX_ATTEMPTS tries, processed by tools/cron.php. */
final class MailQueue
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private PDO $pdo) {}

    /** @return bool true if queued, false if a message with the same dedupe key already exists */
    public function enqueue(string $toEmail, ?string $toName, string $subject, string $body, ?string $dedupeKey = null): bool
    {
        $st = $this->pdo->prepare('INSERT IGNORE INTO mail_queue (dedupe_key, to_email, to_name, subject, body_text, status, created_at) VALUES (?, ?, ?, ?, ?, \'pending\', NOW())');
        $st->execute([$dedupeKey, $toEmail, $toName, $subject, $body]);
        return $st->rowCount() === 1;
    }

    /** @return array{sent:int,failed:int,retry:int} */
    public function process(MailTransport $transport, int $limit = 50): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'retry' => 0];
        $rows = $this->pdo->query("SELECT * FROM mail_queue WHERE status = 'pending' ORDER BY id LIMIT " . (int)$limit)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            // Claim the row so two overlapping cron runs never send the same message twice.
            $claim = $this->pdo->prepare("UPDATE mail_queue SET status = 'sending', attempts = attempts + 1 WHERE id = ? AND status = 'pending'");
            $claim->execute([$r['id']]);
            if ($claim->rowCount() !== 1) { continue; }
            $attempts = (int)$r['attempts'] + 1;
            try {
                $transport->send($r['to_email'], $r['to_name'], $r['subject'], $r['body_text']);
                $this->pdo->prepare("UPDATE mail_queue SET status = 'sent', sent_at = NOW(), last_error = NULL WHERE id = ?")->execute([$r['id']]);
                $out['sent']++;
            } catch (Throwable $e) {
                $final = $attempts >= self::MAX_ATTEMPTS;
                $this->pdo->prepare('UPDATE mail_queue SET status = ?, last_error = ? WHERE id = ?')
                    ->execute([$final ? 'failed' : 'pending', mb_substr($e->getMessage(), 0, 500), $r['id']]);
                $out[$final ? 'failed' : 'retry']++;
            }
        }
        return $out;
    }
}
