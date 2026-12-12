<?php
declare(strict_types=1);
namespace Orba\Infra;

use PDO;

/**
 * How old a product's last price entry may get before it is shown orange (warn) and red (alert). Per organisation; each threshold can be
 * switched off and is a number of days or months. Without a row: warn after 2 months, alert after 3 months. The age is judged by the
 * database clock (SQL), never the PHP clock.
 */
final class PriceAge
{
    public const DEFAULTS = ['warn_enabled' => 1, 'warn_value' => 2, 'warn_unit' => 'months', 'alert_enabled' => 1, 'alert_value' => 3, 'alert_unit' => 'months'];

    public function __construct(private PDO $pdo) {}

    /** @return array{warn_enabled:int,warn_value:int,warn_unit:string,alert_enabled:int,alert_value:int,alert_unit:string} */
    public function get(string $orgId): array
    {
        $st = $this->pdo->prepare('SELECT warn_enabled, warn_value, warn_unit, alert_enabled, alert_value, alert_unit FROM price_age_settings WHERE organization_id = ?');
        $st->execute([$orgId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) { return self::DEFAULTS; }
        return ['warn_enabled' => (int)$r['warn_enabled'], 'warn_value' => (int)$r['warn_value'], 'warn_unit' => $r['warn_unit'] === 'days' ? 'days' : 'months',
            'alert_enabled' => (int)$r['alert_enabled'], 'alert_value' => (int)$r['alert_value'], 'alert_unit' => $r['alert_unit'] === 'days' ? 'days' : 'months'];
    }

    /** SQL expression giving 'none' (no price entry), 'alert', 'warn' or 'ok' for the datetime column $col. Only whitelisted values are interpolated. */
    public function caseSql(string $orgId, string $col): string
    {
        $s = $this->get($orgId);
        $cond = static fn(string $k) => 'DATE_SUB(NOW(), INTERVAL ' . max(1, (int)$s[$k . '_value']) . ' ' . ($s[$k . '_unit'] === 'days' ? 'DAY' : 'MONTH') . ')';
        $sql = "CASE WHEN $col IS NULL THEN 'none'";
        if ($s['alert_enabled']) { $sql .= " WHEN $col < " . $cond('alert') . " THEN 'alert'"; }
        if ($s['warn_enabled']) { $sql .= " WHEN $col < " . $cond('warn') . " THEN 'warn'"; }
        return $sql . " ELSE 'ok' END";
    }

    /** @throws UserInputException */
    public function save(string $orgId, ?string $actor, array $in, string $ip = '', string $ua = ''): void
    {
        $n = [];
        foreach (['warn', 'alert'] as $k) {
            $unit = (string)($in[$k . '_unit'] ?? 'months');
            $v = (int)($in[$k . '_value'] ?? 0);
            if (!in_array($unit, ['days', 'months'], true)) { throw new UserInputException(['settings.age_error']); }
            $max = $unit === 'days' ? 3650 : 120;
            if (!empty($in[$k . '_enabled']) && ($v < 1 || $v > $max)) { throw new UserInputException(['settings.age_error']); }
            $n[$k . '_enabled'] = empty($in[$k . '_enabled']) ? 0 : 1;
            $n[$k . '_value'] = max(1, min($max, $v));
            $n[$k . '_unit'] = $unit;
        }
        $days = static fn(string $k) => $n[$k . '_value'] * ($n[$k . '_unit'] === 'months' ? 30 : 1);
        if ($n['warn_enabled'] && $n['alert_enabled'] && $days('alert') < $days('warn')) { throw new UserInputException(['settings.age_order']); }
        $before = $this->get($orgId);
        $this->pdo->prepare('INSERT INTO price_age_settings (organization_id, warn_enabled, warn_value, warn_unit, alert_enabled, alert_value, alert_unit, updated_by_membership_id, updated_at) VALUES (?,?,?,?,?,?,?,?,NOW())
            ON DUPLICATE KEY UPDATE warn_enabled = VALUES(warn_enabled), warn_value = VALUES(warn_value), warn_unit = VALUES(warn_unit), alert_enabled = VALUES(alert_enabled), alert_value = VALUES(alert_value), alert_unit = VALUES(alert_unit),
            updated_by_membership_id = VALUES(updated_by_membership_id), updated_at = NOW()')
            ->execute([$orgId, $n['warn_enabled'], $n['warn_value'], $n['warn_unit'], $n['alert_enabled'], $n['alert_value'], $n['alert_unit'], $actor]);
        if ($before !== $n) {
            $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())')
                ->execute([UserAdmin::uuid(), $orgId, $actor, 'settings.price_age', 'organization', $orgId, json_encode($before), json_encode($n), $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
        }
    }
}
