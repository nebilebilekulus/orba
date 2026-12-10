-- Notification preferences, linked channels and the outgoing e-mail queue (ADR-0004).
CREATE TABLE `notification_prefs` (
  `user_id` char(36) NOT NULL,
  `event_code` varchar(60) NOT NULL,
  `channel` varchar(20) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`,`event_code`,`channel`),
  CONSTRAINT `fk_notification_prefs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_channels` (
  `user_id` char(36) NOT NULL,
  `channel` varchar(20) NOT NULL,
  `address` varchar(190) NOT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`,`channel`),
  CONSTRAINT `fk_user_channels_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mail_queue` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `dedupe_key` varchar(190) DEFAULT NULL,
  `to_email` varchar(190) NOT NULL,
  `to_name` varchar(190) DEFAULT NULL,
  `subject` varchar(250) NOT NULL,
  `body_text` mediumtext NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'pending',
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `last_error` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mail_queue_dedupe` (`dedupe_key`),
  KEY `idx_mail_queue_status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
