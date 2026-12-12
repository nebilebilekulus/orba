<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/** Decides, per user and event, which channels receive a notification. Only e-mail is delivered for now. */
final class Notifier
{
    /** event code => default enabled channels when the user has no stored preference */
    public const EVENTS = [
        'requisition_ordered' => ['email'],
        'requisition_on_hold' => ['email'],
        'delivery_ready_to_confirm' => ['email'],
        'approval_requested' => ['email'],
        'approval_decided' => ['email'],
        'procurement_daily_digest' => [],
    ];
    public const CHANNELS = ['email', 'telegram', 'push'];

    public function __construct(private PDO $pdo, private MailQueue $queue) {}

    /** @return list<string> channels enabled for this user and event */
    public function channelsFor(string $userId, string $event): array
    {
        $on = self::EVENTS[$event] ?? [];
        $st = $this->pdo->prepare('SELECT channel, enabled FROM notification_prefs WHERE user_id = ? AND event_code = ?');
        $st->execute([$userId, $event]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $on = array_values(array_diff($on, [$r['channel']]));
            if ((int)$r['enabled'] === 1 && in_array($r['channel'], self::CHANNELS, true)) { $on[] = $r['channel']; }
        }
        return array_values(array_unique($on));
    }

    public function setPreference(string $userId, string $event, string $channel, bool $enabled): void
    {
        if (!isset(self::EVENTS[$event]) || !in_array($channel, self::CHANNELS, true)) {
            throw new \InvalidArgumentException('Unknown event or channel');
        }
        $this->pdo->prepare('INSERT INTO notification_prefs (user_id, event_code, channel, enabled, updated_at) VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_at = NOW()')->execute([$userId, $event, $channel, $enabled ? 1 : 0]);
    }

    /** @return list<string> channels actually used (queued) */
    public function notify(string $userId, string $event, string $subject, string $body, ?string $dedupeKey = null): array
    {
        $used = [];
        $u = $this->pdo->prepare('SELECT email, full_name, is_active FROM users WHERE id = ?');
        $u->execute([$userId]);
        $user = $u->fetch(PDO::FETCH_ASSOC);
        if (!$user || (int)$user['is_active'] !== 1) { return []; }
        if (in_array('email', $this->channelsFor($userId, $event), true) && $user['email'] !== '') {
            if ($this->queue->enqueue($user['email'], $user['full_name'], $subject, $body, $dedupeKey)) { $used[] = 'email'; }
        }
        return $used;
    }
}
