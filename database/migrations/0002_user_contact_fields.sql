-- Contact and forced-password-change fields (used by notifications and invitations).
ALTER TABLE `users`
  ADD COLUMN `phone` varchar(40) DEFAULT NULL AFTER `full_name`,
  ADD COLUMN `must_change_password` tinyint(1) NOT NULL DEFAULT 0 AFTER `password_hash`;
