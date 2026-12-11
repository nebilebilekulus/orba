-- First extra roles for ORBA (docs/en/ROLES.md): waiter, desk, hygienist. Additive and idempotent:
-- nothing existing is changed, a role with the same code is left as it is, and a role that already has
-- permissions keeps them. The new roles start with the permissions of `employee` and are then adjusted
-- by the administrator on the Roles page. They are not assigned to anyone here.
SET NAMES utf8mb4;
INSERT IGNORE INTO `roles` (`id`, `organization_id`, `code`, `name`, `is_system`, `created_at`)
SELECT UUID(), o.`id`, v.`code`, v.`name`, 0, NOW()
  FROM `organizations` o
 CROSS JOIN (SELECT 'waiter' AS `code`, 'Konobar' AS `name`
             UNION ALL SELECT 'desk', 'Desk'
             UNION ALL SELECT 'hygienist', 'Higijeničar') v;
INSERT IGNORE INTO `role_permissions` (`organization_id`, `role_id`, `permission_id`)
SELECT r.`organization_id`, r.`id`, rp.`permission_id`
  FROM `roles` r
  JOIN `roles` e ON e.`organization_id` = r.`organization_id` AND e.`code` = 'employee'
  JOIN `role_permissions` rp ON rp.`role_id` = e.`id` AND rp.`organization_id` = e.`organization_id`
 WHERE r.`code` IN ('waiter', 'desk', 'hygienist')
   AND NOT EXISTS (SELECT 1 FROM `role_permissions` x WHERE x.`role_id` = r.`id` AND x.`organization_id` = r.`organization_id`);
