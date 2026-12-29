-- ============================================================================
-- G10 International Community - base de données NEUVE (structure complète + données de référence)
-- Toutes les tables et migrations, pays/continents, devises, langues, tâches système, droits par défaut. Aucune donnée personnelle.
-- À importer UNE SEULE FOIS dans une base vide (utf8mb4_unicode_ci) :
--   phpMyAdmin > créer la base « g10_community » > Importer ce fichier, ou : mysql -u root g10_community < g10_community_nouvelle_base.sql
-- Puis créez votre super-administrateur : php api/create_user.php
-- ============================================================================

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `announcements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `body` text NOT NULL,
  `audience` enum('all','members','admins') NOT NULL DEFAULT 'all',
  `level` enum('info','important','urgent') NOT NULL DEFAULT 'info',
  `pinned` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('draft','published') NOT NULL DEFAULT 'published',
  `expires_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `app_languages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_languages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(8) NOT NULL,
  `name` varchar(100) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `native_name` varchar(100) DEFAULT NULL,
  `direction` enum('ltr','rtl') NOT NULL DEFAULT 'ltr',
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `app_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_settings` (
  `setting_key` varchar(120) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `app_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(120) NOT NULL,
  `entity_type` varchar(120) DEFAULT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `actor_user_id` (`actor_user_id`),
  KEY `idx_audit_date` (`created_at`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `backup_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `backup_schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `scope` enum('full','data') NOT NULL DEFAULT 'full',
  `frequency` enum('hourly','daily','weekly','monthly') NOT NULL DEFAULT 'daily',
  `run_time` char(5) NOT NULL DEFAULT '02:00',
  `weekday` tinyint DEFAULT NULL,
  `month_day` tinyint DEFAULT NULL,
  `retention_days` int NOT NULL DEFAULT 90,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `last_run_at` datetime DEFAULT NULL,
  `last_status` varchar(20) DEFAULT NULL,
  `next_run_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `backups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `backups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `filename` varchar(190) NOT NULL,
  `kind` enum('manual','auto','pre_restore') NOT NULL DEFAULT 'manual',
  `scope` enum('full','data') NOT NULL DEFAULT 'full',
  `status` enum('ok','failed') NOT NULL DEFAULT 'ok',
  `size_bytes` bigint unsigned NOT NULL DEFAULT 0,
  `tables_count` int NOT NULL DEFAULT 0,
  `rows_count` bigint NOT NULL DEFAULT 0,
  `sha256` char(64) DEFAULT NULL,
  `schedule_id` bigint unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `error_message` varchar(500) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bk_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `branch_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `branch_members` (
  `branch_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `member_title` varchar(120) DEFAULT NULL,
  `joined_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`branch_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `branch_members_ibfk_1` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `branch_members_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `branches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `branches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `country_id` bigint unsigned DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `city` varchar(120) DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `city_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `country_id` (`country_id`),
  KEY `fk_branches_city` (`city_id`),
  CONSTRAINT `branches_ibfk_1` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_branches_city` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `certificates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `certificates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `course_id` bigint unsigned NOT NULL,
  `certificate_code` varchar(100) NOT NULL,
  `issued_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificate_code` (`certificate_code`),
  KEY `user_id` (`user_id`),
  KEY `course_id` (`course_id`),
  CONSTRAINT `certificates_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `certificates_ibfk_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `channel_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `channel_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `channel_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `body` text NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `channel_id` (`channel_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `channel_messages_ibfk_1` FOREIGN KEY (`channel_id`) REFERENCES `channels` (`id`) ON DELETE CASCADE,
  CONSTRAINT `channel_messages_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `channels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `channels` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `is_private` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `chat_poll_votes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_poll_votes` (
  `message_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `option_idx` tinyint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`message_id`,`user_id`),
  KEY `idx_cpv_msg` (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `region_id` bigint unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_city_region_name` (`region_id`,`name`),
  CONSTRAINT `cities_ibfk_1` FOREIGN KEY (`region_id`) REFERENCES `regions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `comments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `body` text NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('published','hidden') NOT NULL DEFAULT 'published',
  PRIMARY KEY (`id`),
  KEY `post_id` (`post_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `comments_ibfk_1` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `comments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `community_meetings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `community_meetings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `description` text DEFAULT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime DEFAULT NULL,
  `meeting_url` varchar(1000) NOT NULL,
  `max_capacity` int unsigned DEFAULT NULL,
  `status` enum('scheduled','cancelled','completed') NOT NULL DEFAULT 'scheduled',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `room_code` varchar(40) DEFAULT NULL,
  `allow_early_minutes` int NOT NULL DEFAULT 15,
  `is_instant` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_meeting_room` (`room_code`),
  KEY `created_by` (`created_by`),
  KEY `idx_meetings_date` (`status`,`starts_at`),
  CONSTRAINT `community_meetings_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `continents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `continents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `code` varchar(10) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conversation_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversation_members` (
  `conversation_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `joined_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `last_read_at` datetime DEFAULT NULL,
  `role` enum('member','admin') NOT NULL DEFAULT 'member',
  `muted_until` datetime DEFAULT NULL,
  `archived` tinyint(1) NOT NULL DEFAULT 0,
  `pinned` tinyint(1) NOT NULL DEFAULT 0,
  `left_at` datetime DEFAULT NULL,
  `added_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`conversation_id`,`user_id`),
  KEY `idx_conversation_members_user` (`user_id`),
  CONSTRAINT `conversation_members_ibfk_1` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `conversation_members_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('direct','group') NOT NULL DEFAULT 'direct',
  `title` varchar(160) DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `description` varchar(500) DEFAULT NULL,
  `icon` varchar(16) DEFAULT NULL,
  `color` varchar(9) NOT NULL DEFAULT '#6366f1',
  `only_admins_send` tinyint(1) NOT NULL DEFAULT 0,
  `only_admins_edit` tinyint(1) NOT NULL DEFAULT 1,
  `members_can_add` tinyint(1) NOT NULL DEFAULT 0,
  `invite_code` varchar(24) DEFAULT NULL,
  `disappear_after` int DEFAULT NULL,
  `pinned_message_id` bigint unsigned DEFAULT NULL,
  `is_frozen` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_conv_invite` (`invite_code`),
  KEY `created_by` (`created_by`),
  KEY `idx_conversations_updated` (`updated_at`),
  CONSTRAINT `conversations_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `countries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `countries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `iso_code` char(2) NOT NULL,
  `name` varchar(120) NOT NULL,
  `calling_code` varchar(12) DEFAULT NULL,
  `continent_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `iso_code` (`iso_code`),
  KEY `fk_countries_continent` (`continent_id`),
  CONSTRAINT `fk_countries_continent` FOREIGN KEY (`continent_id`) REFERENCES `continents` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_enrollments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_enrollments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `course_id` bigint unsigned NOT NULL,
  `status` enum('enrolled','in_progress','completed') NOT NULL DEFAULT 'enrolled',
  `enrolled_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_course_enrollment` (`user_id`,`course_id`),
  KEY `course_id` (`course_id`),
  CONSTRAINT `course_enrollments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `course_enrollments_ibfk_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_lessons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_lessons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `course_id` bigint unsigned NOT NULL,
  `title` varchar(190) NOT NULL,
  `content` mediumtext DEFAULT NULL,
  `sort_order` int NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_course_lessons_order` (`course_id`,`sort_order`),
  CONSTRAINT `course_lessons_ibfk_1` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `courses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `courses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('draft','published','archived') DEFAULT 'draft',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `currencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `currencies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` char(3) NOT NULL,
  `name` varchar(100) NOT NULL,
  `symbol` varchar(12) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `custom_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `custom_roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(40) NOT NULL,
  `name` varchar(80) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `color` varchar(9) NOT NULL DEFAULT '#6366f1',
  `admin_space` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cr_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `file_path` varchar(500) NOT NULL,
  `visibility` enum('public','members','private') DEFAULT 'members',
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `uploaded_by` (`uploaded_by`),
  CONSTRAINT `documents_ibfk_1` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `event_invitations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_invitations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `email` varchar(190) NOT NULL,
  `status` enum('queued','sent','failed') NOT NULL DEFAULT 'queued',
  `sent_at` datetime DEFAULT NULL,
  `error_message` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_event_invitation` (`event_id`,`user_id`),
  KEY `user_id` (`user_id`),
  KEY `idx_invitation_status` (`status`),
  CONSTRAINT `event_invitations_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_invitations_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `event_registrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_registrations` (
  `event_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `status` enum('registered','cancelled','attended') DEFAULT 'registered',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `checked_in_at` datetime DEFAULT NULL,
  PRIMARY KEY (`event_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `event_registrations_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_registrations_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `description` text DEFAULT NULL,
  `location` varchar(190) DEFAULT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime DEFAULT NULL,
  `visibility` enum('public','members','private') DEFAULT 'members',
  `status` enum('draft','published','cancelled') DEFAULT 'draft',
  `created_by` bigint unsigned DEFAULT NULL,
  `max_capacity` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `online_url` varchar(1000) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  KEY `idx_events_date` (`status`,`starts_at`),
  CONSTRAINT `events_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `group_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `group_members` (
  `group_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `role` enum('member','moderator','owner') DEFAULT 'member',
  `joined_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`group_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `group_members_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  CONSTRAINT `group_members_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `groups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `visibility` enum('public','private') DEFAULT 'public',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `groups_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `i18n_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `i18n_keys` (
  `msg_hash` char(32) NOT NULL,
  `msg_key` text NOT NULL,
  `seen_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`msg_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lesson_progress`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `lesson_progress` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_id` bigint unsigned NOT NULL,
  `lesson_id` bigint unsigned NOT NULL,
  `completed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lesson_progress` (`enrollment_id`,`lesson_id`),
  KEY `lesson_id` (`lesson_id`),
  CONSTRAINT `lesson_progress_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `course_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_progress_ibfk_2` FOREIGN KEY (`lesson_id`) REFERENCES `course_lessons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `login_otps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_otps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `code_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `idx_login_otp_expiry` (`expires_at`),
  CONSTRAINT `login_otps_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `meeting_invitations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `meeting_invitations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `email` varchar(190) NOT NULL,
  `status` enum('queued','sent','failed') NOT NULL DEFAULT 'queued',
  `sent_at` datetime DEFAULT NULL,
  `error_message` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_meeting_invitation` (`meeting_id`,`user_id`),
  KEY `user_id` (`user_id`),
  KEY `idx_meeting_invitation_status` (`status`),
  CONSTRAINT `meeting_invitations_ibfk_1` FOREIGN KEY (`meeting_id`) REFERENCES `community_meetings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `meeting_invitations_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `meeting_participants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `meeting_participants` (
  `meeting_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `status` enum('invited','registered','cancelled','attended') NOT NULL DEFAULT 'invited',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `joined_at` datetime DEFAULT NULL,
  PRIMARY KEY (`meeting_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `meeting_participants_ibfk_1` FOREIGN KEY (`meeting_id`) REFERENCES `community_meetings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `meeting_participants_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `member_card_custom_designs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_card_custom_designs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `card_id` bigint unsigned NOT NULL,
  `layout_json` longtext NOT NULL,
  `background_color` char(7) NOT NULL DEFAULT '#f8fafc',
  `accent_color` char(7) NOT NULL DEFAULT '#0d9488',
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `card_id` (`card_id`),
  KEY `fk_member_card_custom_design_user` (`updated_by`),
  CONSTRAINT `fk_member_card_custom_design_card` FOREIGN KEY (`card_id`) REFERENCES `member_cards` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_member_card_custom_design_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `member_card_design_elements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_card_design_elements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `design_id` bigint unsigned NOT NULL,
  `element_key` varchar(40) NOT NULL,
  `element_label` varchar(120) NOT NULL,
  `element_content` text DEFAULT NULL,
  `x_percent` decimal(6,2) NOT NULL DEFAULT 0.00,
  `y_percent` decimal(6,2) NOT NULL DEFAULT 0.00,
  `width_percent` decimal(6,2) NOT NULL DEFAULT 20.00,
  `height_percent` decimal(6,2) NOT NULL DEFAULT 10.00,
  `font_size` smallint unsigned NOT NULL DEFAULT 14,
  `color` varchar(20) NOT NULL DEFAULT '#ffffff',
  `image_path` varchar(255) DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_card_design_elements_design` (`design_id`),
  CONSTRAINT `fk_card_design_elements_design` FOREIGN KEY (`design_id`) REFERENCES `member_card_designs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `member_card_designs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_card_designs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `design_name` varchar(120) NOT NULL DEFAULT 'Maquette principale',
  `background_color` varchar(20) NOT NULL DEFAULT '#172554',
  `accent_color` varchar(20) NOT NULL DEFAULT '#818cf8',
  `canvas_width` smallint unsigned NOT NULL DEFAULT 1000,
  `canvas_height` smallint unsigned NOT NULL DEFAULT 600,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_member_card_design_created_by` (`created_by`),
  KEY `fk_member_card_design_updated_by` (`updated_by`),
  CONSTRAINT `fk_member_card_design_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_member_card_design_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `member_cards`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_cards` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `card_number` varchar(80) NOT NULL,
  `status` enum('active','suspended','revoked') NOT NULL DEFAULT 'active',
  `issued_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` date DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  UNIQUE KEY `card_number` (`card_number`),
  CONSTRAINT `member_cards_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `member_verifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `member_verifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `identity_path` varchar(255) NOT NULL,
  `identity_mime` varchar(80) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `review_note` varchar(500) DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `fk_verification_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_verification_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_verification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `membership_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `membership_plans` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `currency` char(3) NOT NULL DEFAULT 'EUR',
  `duration_months` smallint unsigned NOT NULL DEFAULT 12,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `memberships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `memberships` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `plan_id` bigint unsigned NOT NULL,
  `status` enum('pending','active','expired','cancelled') DEFAULT 'pending',
  `starts_at` date DEFAULT NULL,
  `expires_at` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `note` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `plan_id` (`plan_id`),
  KEY `idx_membership_status` (`status`,`expires_at`),
  CONSTRAINT `memberships_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `memberships_ibfk_2` FOREIGN KEY (`plan_id`) REFERENCES `membership_plans` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `message_reactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `message_reactions` (
  `message_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `emoji` varchar(16) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`message_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `message_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `message_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `message_id` bigint unsigned NOT NULL,
  `reporter_id` bigint unsigned NOT NULL,
  `reason` varchar(500) NOT NULL,
  `status` enum('pending','reviewed','dismissed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_message_reporter` (`message_id`,`reporter_id`),
  KEY `reporter_id` (`reporter_id`),
  CONSTRAINT `message_reports_ibfk_1` FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `message_reports_ibfk_2` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `message_stars`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `message_stars` (
  `message_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`message_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint unsigned NOT NULL,
  `sender_id` bigint unsigned NOT NULL,
  `body` text NOT NULL,
  `status` enum('sent','deleted') NOT NULL DEFAULT 'sent',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `reply_to_id` bigint unsigned DEFAULT NULL,
  `edited_at` datetime DEFAULT NULL,
  `kind` enum('text','system','image','file','audio','video','contact','poll','event','location','sticker') NOT NULL DEFAULT 'text',
  `attachment_path` varchar(190) DEFAULT NULL,
  `attachment_name` varchar(190) DEFAULT NULL,
  `attachment_mime` varchar(100) DEFAULT NULL,
  `duration` int DEFAULT NULL,
  `data` longtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sender_id` (`sender_id`),
  KEY `idx_messages_conversation_date` (`conversation_id`,`created_at`),
  KEY `idx_msg_conv_id` (`conversation_id`,`id`),
  CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `messages_ibfk_2` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `moderation_flags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `moderation_flags` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(30) NOT NULL,
  `entity_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `source` enum('auto','report') NOT NULL DEFAULT 'auto',
  `reason` varchar(500) NOT NULL,
  `score` int NOT NULL DEFAULT 0,
  `excerpt` varchar(500) DEFAULT NULL,
  `status` enum('pending','dismissed','actioned') NOT NULL DEFAULT 'pending',
  `reporter_id` bigint unsigned DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mf_status` (`status`),
  KEY `idx_mf_entity` (`entity_type`,`entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `moderation_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `moderation_rules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` enum('word','regex','domain') NOT NULL DEFAULT 'word',
  `pattern` varchar(255) NOT NULL,
  `action` enum('flag','hide','block') NOT NULL DEFAULT 'flag',
  `severity` tinyint NOT NULL DEFAULT 2,
  `category` varchar(40) NOT NULL DEFAULT 'general',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `title` varchar(190) NOT NULL,
  `body` text DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `link` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`,`read_at`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_methods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_methods` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `operator` varchar(120) DEFAULT NULL,
  `type` enum('mobile_money','bank_transfer','card','cash','other') NOT NULL DEFAULT 'other',
  `custom_type` varchar(120) DEFAULT NULL,
  `country_calling_code` varchar(12) DEFAULT NULL,
  `account_number` varchar(190) DEFAULT NULL,
  `instructions` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `membership_id` bigint unsigned DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'EUR',
  `method` varchar(80) DEFAULT NULL,
  `reference` varchar(190) DEFAULT NULL,
  `status` enum('pending','approved','rejected','refunded') DEFAULT 'pending',
  `proof_path` varchar(500) DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `payment_method_id` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `membership_id` (`membership_id`),
  KEY `reviewed_by` (`reviewed_by`),
  KEY `fk_payments_method` (`payment_method_id`),
  CONSTRAINT `fk_payments_method` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`membership_id`) REFERENCES `memberships` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_ibfk_3` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permission_registry`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permission_registry` (
  `permission_key` varchar(120) NOT NULL,
  `module` varchar(60) NOT NULL,
  `label` varchar(160) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `default_roles` varchar(120) NOT NULL DEFAULT '',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`permission_key`),
  KEY `idx_pr_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `poll_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `poll_options` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `poll_id` bigint unsigned NOT NULL,
  `label` varchar(190) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_po_poll` (`poll_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `poll_votes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `poll_votes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `poll_id` bigint unsigned NOT NULL,
  `option_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_vote` (`poll_id`,`user_id`),
  KEY `idx_pv_opt` (`option_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `polls`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `polls` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `question` varchar(255) NOT NULL,
  `status` enum('open','closed') NOT NULL DEFAULT 'open',
  `closes_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `post_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `post_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint unsigned NOT NULL,
  `path` varchar(190) NOT NULL,
  `name` varchar(255) NOT NULL,
  `mime` varchar(100) NOT NULL,
  `size` int unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pa_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `post_likes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `post_likes` (
  `post_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`post_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `posts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `body` text NOT NULL,
  `status` enum('published','pending','hidden','removed') DEFAULT 'published',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `idx_posts_status_date` (`status`,`created_at`),
  CONSTRAINT `posts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `regions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `regions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `country_id` bigint unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_region_country_name` (`country_id`,`name`),
  CONSTRAINT `regions_ibfk_1` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reminder_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reminder_queue` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` enum('event','meeting') NOT NULL,
  `entity_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `remind_at` datetime NOT NULL,
  `status` enum('queued','sent','failed') NOT NULL DEFAULT 'queued',
  `sent_at` datetime DEFAULT NULL,
  `error_message` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reminder` (`entity_type`,`entity_id`,`user_id`,`remind_at`),
  KEY `idx_reminder_queue` (`status`,`remind_at`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `reminder_queue_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_name` varchar(60) NOT NULL,
  `permission_key` varchar(120) NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role_permission` (`role_name`,`permission_key`),
  UNIQUE KEY `uniq_role_perm` (`role_name`,`permission_key`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `role_permissions_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `room_chat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `room_chat` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `body` varchar(1000) NOT NULL DEFAULT '',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `to_user` bigint unsigned DEFAULT NULL,
  `attachment_path` varchar(190) DEFAULT NULL,
  `attachment_name` varchar(255) DEFAULT NULL,
  `attachment_mime` varchar(100) DEFAULT NULL,
  `attachment_size` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rc_m` (`meeting_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `room_presence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `room_presence` (
  `meeting_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `joined_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `last_seen` datetime NOT NULL,
  `state` varchar(255) DEFAULT NULL,
  `kicked` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`meeting_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `room_signals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `room_signals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint unsigned NOT NULL,
  `from_user` bigint unsigned NOT NULL,
  `to_user` bigint unsigned NOT NULL,
  `kind` varchar(20) NOT NULL,
  `payload` mediumtext NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rs_to` (`meeting_id`,`to_user`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `system_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_tasks` (
  `task_key` varchar(40) NOT NULL,
  `label` varchar(120) NOT NULL,
  `interval_seconds` int NOT NULL DEFAULT 300,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `last_run_at` datetime DEFAULT NULL,
  `last_status` varchar(20) DEFAULT NULL,
  `last_message` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`task_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `body` text NOT NULL,
  `is_staff` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tm_ticket` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tickets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `subject` varchar(190) NOT NULL,
  `description` text NOT NULL,
  `status` enum('open','in_progress','resolved','closed') DEFAULT 'open',
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `assigned_to` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `category` varchar(40) NOT NULL DEFAULT 'general',
  `closed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `assigned_to` (`assigned_to`),
  CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `tickets_ibfk_2` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `translations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `translations` (
  `lang_code` varchar(8) NOT NULL,
  `msg_hash` char(32) NOT NULL,
  `msg_key` text NOT NULL,
  `msg_value` text NOT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`lang_code`,`msg_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trash_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `trash_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(60) NOT NULL,
  `entity_id` varchar(64) NOT NULL,
  `label` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `purge_at` datetime NOT NULL,
  `restored_at` datetime DEFAULT NULL,
  `restored_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_trash_type` (`entity_type`),
  KEY `idx_trash_purge` (`purge_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_blocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_blocks` (
  `blocker_id` bigint unsigned NOT NULL,
  `blocked_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`blocker_id`,`blocked_id`),
  KEY `idx_ub_blocked` (`blocked_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `permission_key` varchar(120) NOT NULL,
  `allowed` tinyint(1) NOT NULL,
  `granted_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_up` (`user_id`,`permission_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_profiles` (
  `user_id` bigint unsigned NOT NULL,
  `avatar_url` varchar(500) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `profession` varchar(160) DEFAULT NULL,
  `country_code` char(2) DEFAULT NULL,
  `region` varchar(120) DEFAULT NULL,
  `city` varchar(120) DEFAULT NULL,
  `phone_country_code` char(2) DEFAULT NULL,
  `calling_code` varchar(12) DEFAULT NULL,
  `visibility` enum('public','members','private') NOT NULL DEFAULT 'members',
  PRIMARY KEY (`user_id`),
  CONSTRAINT `user_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `user_id` (`user_id`),
  KEY `idx_session_expiry` (`expires_at`),
  CONSTRAINT `user_sessions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_settings` (
  `user_id` bigint unsigned NOT NULL,
  `settings` longtext NOT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_strikes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_strikes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `points` tinyint NOT NULL DEFAULT 1,
  `reason` varchar(255) NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_us_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) NOT NULL,
  `email` varchar(190) NOT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `phone_country_code` char(2) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('member','moderator','admin','super_admin') NOT NULL DEFAULT 'member',
  `status` enum('pending','active','suspended','inactive','deleted') NOT NULL DEFAULT 'pending',
  `email_verified_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  `custom_role_id` bigint unsigned DEFAULT NULL,
  `muted_until` datetime DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_users_role_status` (`role`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

-- ---- Données de référence ----
SET FOREIGN_KEY_CHECKS=0;


LOCK TABLES `continents` WRITE;
INSERT INTO `continents` VALUES
(1,'Afrique','AF','2026-10-27 14:12:18'),
(2,'Amérique du Nord','NA','2026-10-27 14:12:18'),
(3,'Amérique du Sud','SA','2026-10-27 14:12:18'),
(4,'Asie','AS','2026-10-27 14:12:18'),
(5,'Europe','EU','2026-10-27 14:12:18'),
(6,'Océanie','OC','2026-10-27 14:12:18'),
(7,'Antarctique','AN','2026-10-27 14:12:18');
UNLOCK TABLES;

LOCK TABLES `countries` WRITE;
INSERT INTO `countries` VALUES
(1,'GA','Gabon','+241',1),
(2,'TN','Tunisie','+216',1),
(3,'FR','France','+33',5),
(4,'CA','Canada','+1',NULL),
(10,'AF','Afghanistan','+93',NULL),
(11,'ZA','Afrique du Sud','+27',NULL),
(12,'AL','Albanie','+355',NULL),
(13,'DZ','Algérie','+213',NULL),
(14,'DE','Allemagne','+49',NULL),
(15,'AD','Andorre','',NULL),
(16,'AO','Angola','+244',NULL),
(17,'AI','Anguilla','+1264',NULL),
(18,'AQ','Antarctique','',NULL),
(19,'AG','Antigua-et-Barbuda','+1268',NULL),
(20,'SA','Arabie saoudite','+966',NULL),
(21,'AR','Argentine','+54',NULL),
(22,'AM','Arménie','+374',NULL),
(23,'AW','Aruba','+297',NULL),
(24,'AU','Australie','+61',NULL),
(25,'AT','Autriche','+43',NULL),
(26,'AZ','Azerbaïdjan','+994',NULL),
(27,'BS','Bahamas','',NULL),
(28,'BH','Bahreïn','+973',NULL),
(29,'BD','Bangladesh','+880',NULL),
(30,'BB','Barbade','+1246',NULL),
(31,'BE','Belgique','+32',NULL),
(32,'BZ','Belize','+501',NULL),
(33,'BM','Bermudes','+1441',NULL),
(34,'BT','Bhoutan','+975',NULL),
(35,'BY','Biélorussie','+375',NULL),
(36,'BO','Bolivie','+591',NULL),
(37,'BA','Bosnie-Herzégovine','+387',NULL),
(38,'BW','Botswana','+267',NULL),
(39,'BN','Brunei','',NULL),
(40,'BR','Brésil','+55',NULL),
(41,'BG','Bulgarie','+359',NULL),
(42,'BF','Burkina Faso','+226',NULL),
(43,'BI','Burundi','+257',NULL),
(44,'BJ','Bénin','+229',NULL),
(45,'KH','Cambodge','+855',NULL),
(46,'CM','Cameroun','+237',NULL),
(47,'CV','Cap-Vert','',NULL),
(48,'CL','Chili','+56',NULL),
(49,'CN','Chine','+86',NULL),
(50,'CY','Chypre','+357',NULL),
(51,'CO','Colombie','+57',NULL),
(52,'KM','Comores','+269',NULL),
(53,'CG','Congo-Brazzaville','',NULL),
(54,'CD','Congo-Kinshasa','',NULL),
(55,'KP','Corée du Nord','+850',NULL),
(56,'KR','Corée du Sud','+82',NULL),
(57,'CR','Costa Rica','+506',NULL),
(58,'HR','Croatie','+385',NULL),
(59,'CU','Cuba','+53',NULL),
(60,'CW','Curaçao','+599',NULL),
(61,'CI','Côte d’Ivoire','',NULL),
(62,'DK','Danemark','+45',NULL),
(63,'DJ','Djibouti','+253',NULL),
(64,'DM','Dominique','+1767',NULL),
(65,'ES','Espagne','+34',NULL),
(66,'EE','Estonie','+372',NULL),
(67,'SZ','Eswatini','',NULL),
(68,'FJ','Fidji','+679',NULL),
(69,'FI','Finlande','+358',NULL),
(70,'GM','Gambie','',NULL),
(71,'GH','Ghana','+233',NULL),
(72,'GI','Gibraltar','+350',NULL),
(73,'GD','Grenade','+1473',NULL),
(74,'GL','Groenland','+299',NULL),
(75,'GR','Grèce','+30',NULL),
(76,'GP','Guadeloupe','+590',NULL),
(77,'GU','Guam','+1671',NULL),
(78,'GT','Guatemala','+502',NULL),
(79,'GG','Guernesey','+44',NULL),
(80,'GN','Guinée','+224',NULL),
(81,'GQ','Guinée équatoriale','+240',NULL),
(82,'GW','Guinée-Bissau','+245',NULL),
(83,'GY','Guyana','+592',NULL),
(84,'GF','Guyane française','+594',NULL),
(85,'GE','Géorgie','+995',NULL),
(86,'GS','Géorgie du Sud-et-les Îles Sandwich du Sud','+500',NULL),
(87,'HT','Haïti','+509',NULL),
(88,'HN','Honduras','+504',NULL),
(89,'HU','Hongrie','+36',NULL),
(90,'IN','Inde','+91',NULL),
(91,'ID','Indonésie','+62',NULL),
(92,'IQ','Irak','+964',NULL),
(93,'IR','Iran','+98',NULL),
(94,'IE','Irlande','+353',NULL),
(95,'IS','Islande','+354',NULL),
(96,'IL','Israël','+972',NULL),
(97,'IT','Italie','+39',NULL),
(98,'JM','Jamaïque','+1876',NULL),
(99,'JP','Japon','+81',NULL),
(100,'JE','Jersey','+44',NULL),
(101,'JO','Jordanie','+962',NULL),
(102,'KZ','Kazakhstan','+76,+77',NULL),
(103,'KE','Kenya','+254',NULL),
(104,'KG','Kirghizstan','+996',NULL),
(105,'KI','Kiribati','+686',NULL),
(106,'KW','Koweït','+965',NULL),
(107,'RE','La Réunion','+262',NULL),
(108,'LA','Laos','+856',NULL),
(109,'LS','Lesotho','+266',NULL),
(110,'LV','Lettonie','+371',NULL),
(111,'LB','Liban','+961',NULL),
(112,'LR','Liberia','+231',NULL),
(113,'LY','Libye','+218',NULL),
(114,'LI','Liechtenstein','+423',NULL),
(115,'LT','Lituanie','+370',NULL),
(116,'LU','Luxembourg','+352',NULL),
(117,'MK','Macédoine du Nord','',NULL),
(118,'MG','Madagascar','+261',NULL),
(119,'MY','Malaisie','+60',NULL),
(120,'MW','Malawi','+265',NULL),
(121,'MV','Maldives','+960',NULL),
(122,'ML','Mali','+223',NULL),
(123,'MT','Malte','+356',NULL),
(124,'MA','Maroc','+212',NULL),
(125,'MQ','Martinique','+596',NULL),
(126,'MU','Maurice','+230',NULL),
(127,'MR','Mauritanie','+222',NULL),
(128,'YT','Mayotte','+262',NULL),
(129,'MX','Mexique','+52',NULL),
(130,'FM','Micronésie','',NULL),
(131,'MD','Moldavie','+373',NULL),
(132,'MC','Monaco','+377',NULL),
(133,'MN','Mongolie','+976',NULL),
(134,'MS','Montserrat','+1664',NULL),
(135,'ME','Monténégro','',NULL),
(136,'MZ','Mozambique','+258',NULL),
(137,'MM','Myanmar (Birmanie)','',NULL),
(138,'NA','Namibie','+264',NULL),
(139,'NR','Nauru','+674',NULL),
(140,'NI','Nicaragua','+505',NULL),
(141,'NE','Niger','+227',NULL),
(142,'NG','Nigeria','+234',NULL),
(143,'NU','Niue','+683',NULL),
(144,'NO','Norvège','+47',NULL),
(145,'NC','Nouvelle-Calédonie','+687',NULL),
(146,'NZ','Nouvelle-Zélande','+64',NULL),
(147,'NP','Népal','+977',NULL),
(148,'OM','Oman','+968',NULL),
(149,'UG','Ouganda','+256',NULL),
(150,'UZ','Ouzbékistan','+998',NULL),
(151,'PK','Pakistan','+92',NULL),
(152,'PW','Palaos','+680',NULL),
(153,'PA','Panama','+507',NULL),
(154,'PG','Papouasie-Nouvelle-Guinée','+675',NULL),
(155,'PY','Paraguay','+595',NULL),
(156,'NL','Pays-Bas','+31',NULL),
(157,'BQ','Pays-Bas caribéens','+599',NULL),
(158,'PH','Philippines','+63',NULL),
(159,'PL','Pologne','+48',NULL),
(160,'PF','Polynésie française','+689',NULL),
(161,'PR','Porto Rico','+1787,+1939',NULL),
(162,'PT','Portugal','+351',NULL),
(163,'PE','Pérou','+51',NULL),
(164,'QA','Qatar','+974',NULL),
(165,'HK','R.A.S. chinoise de Hong Kong','+852',NULL),
(166,'MO','R.A.S. chinoise de Macao','',NULL),
(167,'RO','Roumanie','+40',NULL),
(168,'GB','Royaume-Uni','+44',NULL),
(169,'RU','Russie','+7',NULL),
(170,'RW','Rwanda','+250',NULL),
(171,'CF','République centrafricaine','+236',NULL),
(172,'DO','République dominicaine','+1809,+1829,',NULL),
(173,'EH','Sahara occidental','+212',NULL),
(174,'BL','Saint-Barthélemy','+590',NULL),
(175,'KN','Saint-Christophe-et-Niévès','+1869',NULL),
(176,'SM','Saint-Marin','+378',NULL),
(177,'MF','Saint-Martin','+590',NULL),
(178,'SX','Saint-Martin (partie néerlandaise)','+1',NULL),
(179,'PM','Saint-Pierre-et-Miquelon','+508',NULL),
(180,'VC','Saint-Vincent-et-les Grenadines','+1784',NULL),
(181,'SH','Sainte-Hélène','',NULL),
(182,'LC','Sainte-Lucie','+1758',NULL),
(183,'SV','Salvador','+503',NULL),
(184,'WS','Samoa','+685',NULL),
(185,'AS','Samoa américaines','+1684',NULL),
(186,'ST','Sao Tomé-et-Principe','',NULL),
(187,'RS','Serbie','+381',NULL),
(188,'SC','Seychelles','+248',NULL),
(189,'SL','Sierra Leone','+232',NULL),
(190,'SG','Singapour','+65',NULL),
(191,'SK','Slovaquie','+421',NULL),
(192,'SI','Slovénie','+386',NULL),
(193,'SO','Somalie','+252',NULL),
(194,'SD','Soudan','+249',NULL),
(195,'SS','Soudan du Sud','+211',NULL),
(196,'LK','Sri Lanka','+94',NULL),
(197,'CH','Suisse','+41',NULL),
(198,'SR','Suriname','+597',NULL),
(199,'SE','Suède','+46',NULL),
(200,'SJ','Svalbard et Jan Mayen','+4779',NULL),
(201,'SY','Syrie','+963',NULL),
(202,'SN','Sénégal','+221',NULL),
(203,'TJ','Tadjikistan','+992',NULL),
(204,'TZ','Tanzanie','+255',NULL),
(205,'TW','Taïwan','+886',NULL),
(206,'TD','Tchad','+235',NULL),
(207,'CZ','Tchéquie','',NULL),
(208,'TF','Terres australes françaises','',NULL),
(209,'IO','Territoire britannique de l’océan Indien','+246',NULL),
(210,'PS','Territoires palestiniens','+970',NULL),
(211,'TH','Thaïlande','+66',NULL),
(212,'TL','Timor oriental','',NULL),
(213,'TG','Togo','+228',NULL),
(214,'TK','Tokelau','+690',NULL),
(215,'TO','Tonga','+676',NULL),
(216,'TT','Trinité-et-Tobago','+1868',NULL),
(217,'TM','Turkménistan','+993',NULL),
(218,'TR','Turquie','',NULL),
(219,'TV','Tuvalu','+688',NULL),
(220,'UA','Ukraine','+380',NULL),
(221,'UY','Uruguay','+598',NULL),
(222,'VU','Vanuatu','+678',NULL),
(223,'VE','Venezuela','+58',NULL),
(224,'VN','Viêt Nam','+84',NULL),
(225,'WF','Wallis-et-Futuna','+681',NULL),
(226,'YE','Yémen','+967',NULL),
(227,'ZM','Zambie','+260',NULL),
(228,'ZW','Zimbabwe','+263',NULL),
(229,'EG','Égypte','+20',NULL),
(230,'AE','Émirats arabes unis','+971',NULL),
(231,'EC','Équateur','+593',NULL),
(232,'ER','Érythrée','+291',NULL),
(233,'VA','État de la Cité du Vatican','+39',NULL),
(234,'US','États-Unis','+1',NULL),
(235,'ET','Éthiopie','+251',NULL),
(236,'BV','Île Bouvet','',NULL),
(237,'CX','Île Christmas','+61',NULL),
(238,'IM','Île de Man','+44',NULL),
(239,'NF','Île Norfolk','+672',NULL),
(240,'KY','Îles Caïmans','+1345',NULL),
(241,'CC','Îles Cocos','+61',NULL),
(242,'CK','Îles Cook','+682',NULL),
(243,'FO','Îles Féroé','+298',NULL),
(244,'HM','Îles Heard-et-MacDonald','',NULL),
(245,'FK','Îles Malouines','',NULL),
(246,'MP','Îles Mariannes du Nord','+1670',NULL),
(247,'MH','Îles Marshall','+692',NULL),
(248,'UM','Îles mineures éloignées des États-Unis','+1',NULL),
(249,'PN','Îles Pitcairn','',NULL),
(250,'SB','Îles Salomon','+677',NULL),
(251,'TC','Îles Turques-et-Caïques','',NULL),
(252,'VG','Îles Vierges britanniques','',NULL),
(253,'VI','Îles Vierges des États-Unis','+1',NULL),
(254,'AX','Îles Åland','+358',NULL);
UNLOCK TABLES;

LOCK TABLES `currencies` WRITE;
INSERT INTO `currencies` VALUES
(1,'XAF','Franc CFA BEAC','FCFA',1,'2026-10-27 16:49:51','2026-10-27 16:49:51'),
(2,'XOF','Franc CFA BCEAO','CFA',1,'2026-10-27 16:49:51','2026-10-27 16:49:51'),
(3,'EUR','Euro','€',1,'2026-10-27 16:49:51','2026-10-27 16:49:51'),
(4,'USD','Dollar américain','$',1,'2026-10-27 16:49:51','2026-10-27 16:49:51'),
(5,'TND','Dinar tunisien','د.ت',1,'2026-10-27 16:49:51','2026-10-27 16:49:51'),
(6,'CAD','Dollar canadien','CA$',1,'2026-10-27 16:49:51','2026-10-27 16:49:51'),
(7,'GBP','Livre sterling','£',1,'2026-10-27 16:49:51','2026-10-27 16:49:51');
UNLOCK TABLES;

LOCK TABLES `app_languages` WRITE;
INSERT INTO `app_languages` VALUES
(1,'fr','Français',1,'2026-10-27 16:49:51','Français','ltr',0,0),
(2,'en','English',1,'2026-10-27 16:49:51','English','ltr',0,0),
(11,'es','Español',1,'2026-10-27 17:13:48','Español','ltr',0,0);
UNLOCK TABLES;

LOCK TABLES `system_tasks` WRITE;
INSERT INTO `system_tasks` VALUES
('backups','Sauvegardes planifiées',60,1,NULL,NULL,NULL),
('ephemeral','Suppression des messages éphémères',300,1,NULL,NULL,NULL),
('notifications','Envoi des invitations et rappels par e-mail',120,1,NULL,NULL,NULL),
('purge','Purge des sauvegardes expirées et de la corbeille (90 jours)',3600,1,NULL,NULL,NULL),
('rooms','Nettoyage des salles de réunion inactives',60,1,NULL,NULL,NULL);
UNLOCK TABLES;

LOCK TABLES `role_permissions` WRITE;
INSERT INTO `role_permissions` VALUES
(1,'admin','members.manage',1,NULL,'2026-10-26 16:11:10'),
(2,'admin','branches.manage',1,NULL,'2026-10-26 16:11:10'),
(3,'admin','events.manage',1,NULL,'2026-10-26 16:11:10'),
(4,'admin','courses.manage',1,NULL,'2026-10-26 16:11:10'),
(5,'admin','payments.manage',1,NULL,'2026-10-26 16:11:10'),
(6,'moderator','members.manage',0,NULL,'2026-10-26 16:11:10'),
(7,'moderator','branches.manage',0,NULL,'2026-10-26 16:11:10'),
(8,'moderator','events.manage',0,NULL,'2026-10-26 16:11:10'),
(9,'moderator','courses.manage',0,NULL,'2026-10-26 16:11:10'),
(10,'moderator','payments.manage',0,NULL,'2026-10-26 16:11:10'),
(11,'member','members.manage',0,NULL,'2026-10-26 16:11:10'),
(12,'member','branches.manage',0,NULL,'2026-10-26 16:11:10'),
(13,'member','events.manage',0,4,'2026-10-28 16:33:45'),
(14,'member','courses.manage',0,4,'2026-10-27 17:31:08'),
(15,'member','payments.manage',0,NULL,'2026-10-26 16:11:10');
UNLOCK TABLES;

LOCK TABLES `permission_registry` WRITE;
INSERT INTO `permission_registry` VALUES
('announcements.manage','Communauté','Gérer les annonces','Publier et épingler des annonces','moderator,admin','2026-12-20 07:42:00'),
('audit.view','Sécurité','Consulter le journal d’audit','Historique des actions sensibles','admin','2026-12-20 07:42:00'),
('backups.manage','Sauvegardes','Gérer les sauvegardes','Planifier et lancer des sauvegardes','admin','2026-12-20 07:42:00'),
('backups.restore','Sauvegardes','Restaurer des données','Restaurer une sauvegarde ou la corbeille (super-admin)','','2026-12-20 07:42:00'),
('branches.manage','Géographie','Gérer branches et géographie','Pays, régions, villes, branches','admin','2026-12-20 07:42:00'),
('cards.manage','Cartes membres','Gérer les cartes membres','Délivrer, suspendre, concevoir les cartes','admin','2026-12-20 07:42:00'),
('cards.view_own','Cartes membres','Voir sa carte membre','Afficher, télécharger et imprimer sa propre carte membre','member,moderator,admin','2026-12-20 07:42:00'),
('courses.manage','Académie','Gérer les formations','Créer et publier les formations','admin','2026-12-20 07:42:00'),
('documents.manage','Documents','Gérer les documents','Publier et supprimer des documents','admin','2026-12-20 07:42:00'),
('documents.view','Documents','Consulter les documents','Télécharger les documents partagés','member,moderator,admin','2026-12-20 07:42:00'),
('events.checkin','Événements','Pointer les présences','Valider la présence des inscrits','moderator,admin','2026-12-20 07:42:00'),
('events.manage','Événements','Gérer les événements','Créer, modifier, annuler, supprimer','admin','2026-12-20 07:42:00'),
('events.view','Événements','Voir les événements','Consulter et s’inscrire aux événements','member,moderator,admin','2026-12-20 07:42:00'),
('groups.create','Groupes','Créer des groupes de discussion','Créer un groupe dont on devient administrateur','member,moderator,admin','2026-12-20 07:42:00'),
('groups.moderate','Groupes','Modérer les groupes','Voir, geler, renommer, supprimer n’importe quel groupe','admin','2026-12-20 07:42:00'),
('i18n.manage','Paramètres','Gérer langues, traductions et fuseaux','Ajouter des langues, traduire, choisir les fuseaux horaires','admin','2026-12-20 07:42:00'),
('meetings.instant','Réunions','Lancer une réunion instantanée','Créer et démarrer une réunion immédiatement','moderator,admin','2026-12-20 07:42:00'),
('meetings.join','Réunions','Rejoindre les réunions','Entrer dans la salle des réunions auxquelles on est invité','member,moderator,admin','2026-12-20 07:42:00'),
('meetings.manage','Réunions','Gérer les réunions','Planifier, modifier, annuler les réunions et leurs salles','admin','2026-12-20 07:42:00'),
('members.add','Membres','Ajouter des membres','Créer un compte pour un nouveau membre','admin','2026-12-20 07:42:00'),
('members.delete','Membres','Supprimer des comptes','Mettre un compte à la corbeille (restaurable 90 jours)','admin','2026-12-20 07:42:00'),
('members.edit','Membres','Modifier les membres','Modifier identité, contact, rôle (jusqu’au niveau de l’acteur)','admin','2026-12-20 07:42:00'),
('members.manage','Membres','Gestion complète des membres','Tous les droits ci-dessous réunis','admin','2026-12-20 07:42:00'),
('members.suspend','Membres','Valider, suspendre, désactiver','Changer le statut des comptes','admin','2026-12-20 07:42:00'),
('members.view','Membres','Consulter les membres','Voir la liste et les fiches des membres','moderator,admin','2026-12-20 07:42:00'),
('moderation.manage','Communauté','Gérer la modération','Règles automatiques, sanctions, file de signalements','moderator,admin','2026-12-20 07:42:00'),
('payments.add','Adhésions','Enregistrer un paiement','Ajouter manuellement un paiement ou une adhésion','admin','2026-12-20 07:42:00'),
('payments.delete','Adhésions','Supprimer paiements et adhésions','Mise à la corbeille (restaurable 90 jours)','','2026-12-20 07:42:00'),
('payments.edit','Adhésions','Modifier paiements et adhésions','Corriger montants, statuts, durées','admin','2026-12-20 07:42:00'),
('payments.manage','Adhésions','Gestion complète adhésions et paiements','Tous les droits ci-dessous réunis','admin','2026-12-20 07:42:00'),
('payments.validate','Adhésions','Valider ou refuser les paiements','Décider du sort d’un paiement en attente','admin','2026-12-20 07:42:00'),
('payments.view','Adhésions','Consulter paiements et adhésions','Voir les paiements, preuves et adhésions','admin','2026-12-20 07:42:00'),
('plans.manage','Adhésions','Gérer les formules d’adhésion','Créer, modifier, supprimer les formules et moyens de paiement','admin','2026-12-20 07:42:00'),
('polls.manage','Votes & sondages','Gérer les sondages','Créer, clôturer, supprimer des sondages','admin','2026-12-20 07:42:00'),
('polls.vote','Votes & sondages','Participer aux sondages','Voter','member,moderator,admin','2026-12-20 07:42:00'),
('posts.moderate','Communauté','Modérer les publications','Masquer ou supprimer publications et signalements','moderator,admin','2026-12-20 07:42:00'),
('reports.export','Rapports','Exporter les rapports','Téléchargements CSV','admin','2026-12-20 07:42:00'),
('reports.view','Rapports','Consulter les rapports','Statistiques et tableaux de bord','admin','2026-12-20 07:42:00'),
('settings.manage','Paramètres','Gérer les paramètres système','Identité, maintenance, devises, langues','admin','2026-12-20 07:42:00'),
('support.create','Assistance','Ouvrir des demandes d’assistance','Créer des tickets','member,moderator,admin','2026-12-20 07:42:00'),
('support.manage','Assistance','Traiter les demandes d’assistance','Répondre, assigner, clôturer les tickets','moderator,admin','2026-12-20 07:42:00'),
('trash.view','Sauvegardes','Consulter la corbeille','Voir les éléments supprimés (restauration : super-admin)','admin','2026-12-20 07:42:00');
UNLOCK TABLES;





LOCK TABLES `app_settings` WRITE;
INSERT INTO `app_settings` VALUES
('brand_primary','#4338ca',4,'2026-10-27 16:20:24'),
('brand_secondary','#0f172a',4,'2026-10-27 16:20:24'),
('community_description','Ensemble,\nallons plus loin. et bâtissons pour notre Gabon',4,'2026-10-27 22:35:52'),
('community_name','G10 International Community',4,'2026-10-27 22:32:41'),
('date_format','d/m/Y',4,'2026-10-27 16:20:24'),
('default_language','fr',4,'2026-10-27 16:20:24'),
('default_timezone','Africa/Tunis',NULL,'2026-12-20 07:42:00'),
('feature_ai_moderation','0',4,'2026-10-27 16:20:24'),
('feature_mfa_required','0',4,'2026-10-27 16:20:24'),
('feature_stripe_enabled','0',4,'2026-10-27 16:20:24'),
('maintenance_mode','0',4,'2026-10-27 17:16:13'),
('member_card_enabled','1',4,'2026-10-27 16:20:24'),
('member_card_primary','#4338ca',4,'2026-10-27 16:20:24'),
('member_card_secondary','#0f172a',4,'2026-10-27 16:20:24'),
('member_card_subtitle','CARTE DE MEMBRE',4,'2026-10-27 16:20:24'),
('member_card_title','G10 INTERNATIONAL COMMUNITY',4,'2026-10-27 16:20:24'),
('member_registration','1',4,'2026-10-27 16:20:24'),
('mobile_app_url','',4,'2026-10-27 16:20:24'),
('moderation_block_hate','1',4,'2026-10-27 16:20:24'),
('moderation_keywords','',4,'2026-10-27 16:20:24'),
('moderation_review_links','0',4,'2026-10-27 16:20:24'),
('site_title','G10 International Community',4,'2026-10-27 22:32:41'),
('timezone','Africa/Libreville',4,'2026-10-27 16:20:24'),
('welcome_description','Connecter les personnes, renforcer les communautés et bâtir l’avenir de notre pays.',4,'2026-10-27 22:37:35'),
('welcome_eyebrow','UNE COMMUNAUTÉ • UN AVENIR',4,'2026-10-27 22:32:41'),
('welcome_footer','Connectés partout dans le monde',4,'2026-10-27 22:32:41'),
('welcome_title','UNE COMMUNAUTÉ • UN AVENIR',4,'2026-10-27 22:32:41');
UNLOCK TABLES;



SET FOREIGN_KEY_CHECKS=1;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

