<?php
declare(strict_types=1);
namespace Orba\Infra;

use Orba\Core\PasswordPolicy;
use PDO;

/** Admin setting for the new-password rules (minimum length and required kinds of characters). Applies to the next password change only. */
final class PasswordPolicyAdmin
{
    public function __construct(private PDO $pdo) {}

    /**
     * @param array{require_uppercase?:bool,require_lowercase?:bool,require_number?:bool,require_symbol?:bool} $req
     * @throws UserInputException
     */
    public function save(string $orgId, ?string $actor, int $minimumLength, array $req, string $ip = '', string $ua = ''): void
    {
        if ($minimumLength < PasswordPolicy::FLOOR || $minimumLength > PasswordPolicy::MAX) { throw new UserInputException(['settings.pw_error_min']); }
        $before = PasswordPolicy::get($this->pdo, $orgId);
        $new = ['minimum_length' => $minimumLength, 'require_uppercase' => (int)!empty($req['require_uppercase']), 'require_lowercase' => (int)!empty($req['require_lowercase']),
            'require_number' => (int)!empty($req['require_number']), 'require_symbol' => (int)!empty($req['require_symbol'])];
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO organization_password_policies (organization_id, minimum_length, require_uppercase, require_lowercase, require_number, require_symbol, updated_by_membership_id, updated_at)
                VALUES (?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE minimum_length = VALUES(minimum_length), require_uppercase = VALUES(require_uppercase), require_lowercase = VALUES(require_lowercase),
                require_number = VALUES(require_number), require_symbol = VALUES(require_symbol), updated_by_membership_id = VALUES(updated_by_membership_id), updated_at = NOW()')
                ->execute([$orgId, $new['minimum_length'], $new['require_uppercase'], $new['require_lowercase'], $new['require_number'], $new['require_symbol'], $actor]);
            if ($before !== $new) {
                $this->pdo->prepare('INSERT INTO audit_logs (id, organization_id, actor_membership_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())')
                    ->execute([UserAdmin::uuid(), $orgId, $actor, 'settings.password_policy', 'organization', $orgId, json_encode($before), json_encode($new), $ip === '' ? null : substr($ip, 0, 45), $ua === '' ? null : substr($ua, 0, 500)]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
    }
}
