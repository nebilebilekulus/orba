-- phpMyAdmin-style fixture, synthetic data only
INSERT INTO `organizations` (`id`, `name`, `slug`, `status`, `timezone`, `default_language`, `created_at`, `updated_at`) VALUES
('o1', 'Test d.o.o.', 'test', 'active', 'Europe/Belgrade', 'sr', '2026-01-01 10:00:00', '2026-01-01 10:00:00');

INSERT INTO `users` (`id`, `email`, `password_hash`, `full_name`, `is_active`, `created_at`, `updated_at`) VALUES
('u1', 'a@example.test', '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234', 'O\'Brien \\ Žarko; (test)', 1, '2026-01-01 10:00:00', '2026-01-01 10:00:00'),
('u2', 'b@example.test', 'x', 'Line\nBreak INSERT INTO `users` VALUES (1);', 1, '2026-01-01 10:00:00', '2026-01-01 10:00:00');

INSERT INTO `memberships` (`id`, `organization_id`, `user_id`, `status`, `location_access_scope`, `created_at`, `updated_at`) VALUES
('m1', 'o1', 'u1', 'active', 'all', '2026-01-01 10:00:00', '2026-01-01 10:00:00'),
('m2', 'o1', 'u2', 'active', 'assigned', '2026-01-01 10:00:00', '2026-01-01 10:00:00');

INSERT INTO `schema_migrations` (`migration`, `checksum`, `applied_at`) VALUES
('0001_old', 'zzz', '2026-01-01 10:00:00');
