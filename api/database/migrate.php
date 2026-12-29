<?php
declare(strict_types=1);
/**
 * Migrations idempotentes (MySQL 5.7+/8 et MariaDB). Usage : php database/migrate.php
 * Peut être relancé sans risque : chaque étape vérifie l'existence avant d'agir.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$envPath = dirname(__DIR__) . '/.env';
if (is_file($envPath)) foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
  $line = trim($line); if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
  [$k, $v] = explode('=', $line, 2); if (getenv(trim($k)) === false) putenv(trim($k) . '=' . trim($v, " \t\n\r\0\x0B\"'"));
}
$name = getenv('DB_DATABASE') ?: 'g10_community';
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ";dbname=$name;charset=utf8mb4",
  getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

function hasTable(PDO $p, string $t): bool { $q = $p->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'); $q->execute([$t]); return (bool)$q->fetchColumn(); }
function hasColumn(PDO $p, string $t, string $c): bool { $q = $p->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?'); $q->execute([$t, $c]); return (bool)$q->fetchColumn(); }
function hasIndex(PDO $p, string $t, string $i): bool { $q = $p->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?'); $q->execute([$t, $i]); return (bool)$q->fetchColumn(); }
function addCol(PDO $p, string $t, string $c, string $def): void { if (!hasColumn($p, $t, $c)) { $p->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def"); echo "  + $t.$c\n"; } }
function addIdx(PDO $p, string $t, string $i, string $def): void { if (!hasIndex($p, $t, $i)) { $p->exec("ALTER TABLE `$t` ADD $def"); echo "  + index $t.$i\n"; } }
function mk(PDO $p, string $t, string $sql): void { if (!hasTable($p, $t)) { $p->exec($sql); echo "  + table $t\n"; } }
$T = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

echo "Migration G10 → base $name\n";

/* ---- Étape 13 : sondages ---- */
mk($pdo, 'polls', "CREATE TABLE polls (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, question VARCHAR(255) NOT NULL, status ENUM('open','closed') NOT NULL DEFAULT 'open', closes_at DATETIME NULL, created_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) $T");
mk($pdo, 'poll_options', "CREATE TABLE poll_options (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, poll_id BIGINT UNSIGNED NOT NULL, label VARCHAR(190) NOT NULL, KEY idx_po_poll (poll_id)) $T");
mk($pdo, 'poll_votes', "CREATE TABLE poll_votes (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, poll_id BIGINT UNSIGNED NOT NULL, option_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_vote (poll_id,user_id), KEY idx_pv_opt (option_id)) $T");

/* ---- Étape 14 : rôles & permissions ---- */
mk($pdo, 'permission_registry', "CREATE TABLE permission_registry (permission_key VARCHAR(120) NOT NULL PRIMARY KEY, module VARCHAR(60) NOT NULL, label VARCHAR(160) NOT NULL, description VARCHAR(255) NULL, default_roles VARCHAR(120) NOT NULL DEFAULT '', created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pr_module (module)) $T");
mk($pdo, 'user_permissions', "CREATE TABLE user_permissions (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, permission_key VARCHAR(120) NOT NULL, allowed TINYINT(1) NOT NULL, granted_by BIGINT UNSIGNED NULL, updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uniq_up (user_id,permission_key)) $T");
addIdx($pdo, 'role_permissions', 'uniq_role_perm', 'UNIQUE KEY uniq_role_perm (role_name, permission_key)');

/* ---- Corbeille (restauration sous 90 jours) ---- */
mk($pdo, 'trash_items', "CREATE TABLE trash_items (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, entity_type VARCHAR(60) NOT NULL, entity_id VARCHAR(64) NOT NULL, label VARCHAR(255) NOT NULL, payload LONGTEXT NOT NULL, deleted_by BIGINT UNSIGNED NULL, deleted_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, purge_at DATETIME NOT NULL, restored_at DATETIME NULL, restored_by BIGINT UNSIGNED NULL, KEY idx_trash_type (entity_type), KEY idx_trash_purge (purge_at)) $T");
addCol($pdo, 'users', 'deleted_at', 'DATETIME NULL');

/* ---- Sauvegardes ---- */
mk($pdo, 'backup_schedules', "CREATE TABLE backup_schedules (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, scope ENUM('full','data') NOT NULL DEFAULT 'full', frequency ENUM('hourly','daily','weekly','monthly') NOT NULL DEFAULT 'daily', run_time CHAR(5) NOT NULL DEFAULT '02:00', weekday TINYINT NULL, month_day TINYINT NULL, retention_days INT NOT NULL DEFAULT 90, enabled TINYINT(1) NOT NULL DEFAULT 1, last_run_at DATETIME NULL, last_status VARCHAR(20) NULL, next_run_at DATETIME NULL, created_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) $T");
mk($pdo, 'backups', "CREATE TABLE backups (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, filename VARCHAR(190) NOT NULL, kind ENUM('manual','auto','pre_restore') NOT NULL DEFAULT 'manual', scope ENUM('full','data') NOT NULL DEFAULT 'full', status ENUM('ok','failed') NOT NULL DEFAULT 'ok', size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0, tables_count INT NOT NULL DEFAULT 0, rows_count BIGINT NOT NULL DEFAULT 0, sha256 CHAR(64) NULL, schedule_id BIGINT UNSIGNED NULL, note VARCHAR(255) NULL, error_message VARCHAR(500) NULL, created_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NULL, KEY idx_bk_created (created_at)) $T");

/* ---- Paramètres personnels du membre ---- */
mk($pdo, 'user_settings', "CREATE TABLE user_settings (user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, settings LONGTEXT NOT NULL, updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) $T");

/* ---- Centre d'assistance ---- */
addCol($pdo, 'tickets', 'category', "VARCHAR(40) NOT NULL DEFAULT 'general'");
addCol($pdo, 'tickets', 'closed_at', 'DATETIME NULL');
mk($pdo, 'ticket_messages', "CREATE TABLE ticket_messages (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ticket_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, body TEXT NOT NULL, is_staff TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_tm_ticket (ticket_id)) $T");

/* ---- Messagerie / groupes (modèle WhatsApp) ---- */
addCol($pdo, 'conversations', 'description', 'VARCHAR(500) NULL');
addCol($pdo, 'conversations', 'icon', 'VARCHAR(16) NULL');
addCol($pdo, 'conversations', 'color', "VARCHAR(9) NOT NULL DEFAULT '#6366f1'");
addCol($pdo, 'conversations', 'only_admins_send', 'TINYINT(1) NOT NULL DEFAULT 0');
addCol($pdo, 'conversations', 'only_admins_edit', 'TINYINT(1) NOT NULL DEFAULT 1');
addCol($pdo, 'conversations', 'members_can_add', 'TINYINT(1) NOT NULL DEFAULT 0');
addCol($pdo, 'conversations', 'invite_code', 'VARCHAR(24) NULL');
addCol($pdo, 'conversations', 'disappear_after', 'INT NULL');
addCol($pdo, 'conversations', 'pinned_message_id', 'BIGINT UNSIGNED NULL');
addCol($pdo, 'conversations', 'is_frozen', 'TINYINT(1) NOT NULL DEFAULT 0');
addCol($pdo, 'conversations', 'deleted_at', 'DATETIME NULL');
addIdx($pdo, 'conversations', 'uniq_conv_invite', 'UNIQUE KEY uniq_conv_invite (invite_code)');
addCol($pdo, 'conversation_members', 'role', "ENUM('member','admin') NOT NULL DEFAULT 'member'");
addCol($pdo, 'conversation_members', 'muted_until', 'DATETIME NULL');
addCol($pdo, 'conversation_members', 'archived', 'TINYINT(1) NOT NULL DEFAULT 0');
addCol($pdo, 'conversation_members', 'pinned', 'TINYINT(1) NOT NULL DEFAULT 0');
addCol($pdo, 'conversation_members', 'left_at', 'DATETIME NULL');
addCol($pdo, 'conversation_members', 'added_by', 'BIGINT UNSIGNED NULL');
addCol($pdo, 'messages', 'reply_to_id', 'BIGINT UNSIGNED NULL');
addCol($pdo, 'messages', 'edited_at', 'DATETIME NULL');
addCol($pdo, 'messages', 'kind', "ENUM('text','system','image','file') NOT NULL DEFAULT 'text'");
addCol($pdo, 'messages', 'attachment_path', 'VARCHAR(190) NULL');
addCol($pdo, 'messages', 'attachment_name', 'VARCHAR(190) NULL');
addCol($pdo, 'messages', 'attachment_mime', 'VARCHAR(100) NULL');
addIdx($pdo, 'messages', 'idx_msg_conv_id', 'KEY idx_msg_conv_id (conversation_id, id)');
mk($pdo, 'message_reactions', "CREATE TABLE message_reactions (message_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, emoji VARCHAR(16) NOT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (message_id,user_id)) $T");
mk($pdo, 'message_stars', "CREATE TABLE message_stars (message_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (message_id,user_id)) $T");

/* ---- Réunions : salle dédiée ---- */
addCol($pdo, 'community_meetings', 'room_code', 'VARCHAR(40) NULL');
addCol($pdo, 'community_meetings', 'allow_early_minutes', 'INT NOT NULL DEFAULT 15');
addIdx($pdo, 'community_meetings', 'uniq_meeting_room', 'UNIQUE KEY uniq_meeting_room (room_code)');
addCol($pdo, 'meeting_participants', 'joined_at', 'DATETIME NULL');
foreach ($pdo->query('SELECT id FROM community_meetings WHERE room_code IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $id)
  $pdo->prepare('UPDATE community_meetings SET room_code=? WHERE id=?')->execute([bin2hex(random_bytes(8)), $id]);

/* ---- Événements ---- */
addCol($pdo, 'events', 'online_url', 'VARCHAR(1000) NULL');
addCol($pdo, 'events', 'updated_at', 'TIMESTAMP NULL DEFAULT NULL');
addCol($pdo, 'event_registrations', 'checked_in_at', 'DATETIME NULL');


/* ---- Étape 15 : langues, traductions, fuseaux ---- */
addCol($pdo, 'app_languages', 'native_name', 'VARCHAR(100) NULL');
addCol($pdo, 'app_languages', 'direction', "ENUM('ltr','rtl') NOT NULL DEFAULT 'ltr'");
addCol($pdo, 'app_languages', 'is_default', 'TINYINT(1) NOT NULL DEFAULT 0');
addCol($pdo, 'app_languages', 'sort_order', 'INT NOT NULL DEFAULT 0');
mk($pdo, 'translations', "CREATE TABLE translations (lang_code VARCHAR(8) NOT NULL, msg_hash CHAR(32) NOT NULL, msg_key TEXT NOT NULL, msg_value TEXT NOT NULL, updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (lang_code,msg_hash)) $T");
mk($pdo, 'i18n_keys', "CREATE TABLE i18n_keys (msg_hash CHAR(32) NOT NULL PRIMARY KEY, msg_key TEXT NOT NULL, seen_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) $T");
if ((int)$pdo->query("SELECT COUNT(*) FROM app_languages WHERE code='fr'")->fetchColumn() === 0) $pdo->exec("INSERT INTO app_languages(code,name,native_name,is_active,is_default,sort_order) VALUES('fr','Français','Français',1,1,1)");
if ((int)$pdo->query("SELECT COUNT(*) FROM app_languages WHERE code='en'")->fetchColumn() === 0) $pdo->exec("INSERT INTO app_languages(code,name,native_name,is_active,is_default,sort_order) VALUES('en','Anglais','English',1,0,2)");
$pdo->exec("UPDATE app_languages SET native_name=name WHERE native_name IS NULL");

/* ---- Rôles personnalisés ---- */
mk($pdo, 'custom_roles', "CREATE TABLE custom_roles (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(40) NOT NULL, name VARCHAR(80) NOT NULL, description VARCHAR(255) NULL, color VARCHAR(9) NOT NULL DEFAULT '#6366f1', admin_space TINYINT(1) NOT NULL DEFAULT 0, created_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_cr_slug (slug)) $T");
addCol($pdo, 'users', 'custom_role_id', 'BIGINT UNSIGNED NULL');
addCol($pdo, 'users', 'muted_until', 'DATETIME NULL');

/* ---- Blocage de contacts, messages vocaux ---- */
mk($pdo, 'user_blocks', "CREATE TABLE user_blocks (blocker_id BIGINT UNSIGNED NOT NULL, blocked_id BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (blocker_id,blocked_id), KEY idx_ub_blocked (blocked_id)) $T");
addCol($pdo, 'messages', 'duration', 'INT NULL');
/* (le type « kind » des messages est défini à l'étape 19 avec toutes les valeurs) */
foreach (['👍'=>'like','❤️'=>'love','😂'=>'laugh','😮'=>'wow','😢'=>'sad','🙏'=>'thanks'] as $e=>$k) $pdo->prepare('UPDATE message_reactions SET emoji=? WHERE emoji=?')->execute([$k,$e]);
$pdo->exec("UPDATE conversations SET icon=NULL WHERE icon IS NOT NULL AND icon NOT REGEXP '^[a-z]+$'");

/* ---- Modération intelligente ---- */
mk($pdo, 'moderation_rules', "CREATE TABLE moderation_rules (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kind ENUM('word','regex','domain') NOT NULL DEFAULT 'word', pattern VARCHAR(255) NOT NULL, action ENUM('flag','hide','block') NOT NULL DEFAULT 'flag', severity TINYINT NOT NULL DEFAULT 2, category VARCHAR(40) NOT NULL DEFAULT 'general', active TINYINT(1) NOT NULL DEFAULT 1, created_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) $T");
mk($pdo, 'moderation_flags', "CREATE TABLE moderation_flags (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, entity_type VARCHAR(30) NOT NULL, entity_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NULL, source ENUM('auto','report') NOT NULL DEFAULT 'auto', reason VARCHAR(500) NOT NULL, score INT NOT NULL DEFAULT 0, excerpt VARCHAR(500) NULL, status ENUM('pending','dismissed','actioned') NOT NULL DEFAULT 'pending', reporter_id BIGINT UNSIGNED NULL, reviewed_by BIGINT UNSIGNED NULL, reviewed_at DATETIME NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_mf_status (status), KEY idx_mf_entity (entity_type,entity_id)) $T");
mk($pdo, 'user_strikes', "CREATE TABLE user_strikes (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, points TINYINT NOT NULL DEFAULT 1, reason VARCHAR(255) NOT NULL, created_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NULL, KEY idx_us_user (user_id)) $T");
addCol($pdo, 'posts', 'deleted_at', 'DATETIME NULL');
mk($pdo, 'post_likes', "CREATE TABLE post_likes (post_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (post_id,user_id)) $T");
addCol($pdo, 'comments', 'status', "ENUM('published','hidden') NOT NULL DEFAULT 'published'");

/* ---- Annonces ---- */
mk($pdo, 'announcements', "CREATE TABLE announcements (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, audience ENUM('all','members','admins') NOT NULL DEFAULT 'all', level ENUM('info','important','urgent') NOT NULL DEFAULT 'info', pinned TINYINT(1) NOT NULL DEFAULT 0, status ENUM('draft','published') NOT NULL DEFAULT 'published', expires_at DATETIME NULL, created_by BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) $T");

/* ---- Salles de réunion intégrées (signalisation WebRTC) ---- */
addCol($pdo, 'community_meetings', 'is_instant', 'TINYINT(1) NOT NULL DEFAULT 0');
mk($pdo, 'room_presence', "CREATE TABLE room_presence (meeting_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, joined_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, last_seen DATETIME NOT NULL, state VARCHAR(255) NULL, kicked TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (meeting_id,user_id)) $T");
mk($pdo, 'room_signals', "CREATE TABLE room_signals (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, meeting_id BIGINT UNSIGNED NOT NULL, from_user BIGINT UNSIGNED NOT NULL, to_user BIGINT UNSIGNED NOT NULL, kind VARCHAR(20) NOT NULL, payload MEDIUMTEXT NOT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_rs_to (meeting_id,to_user,id)) $T");
mk($pdo, 'room_chat', "CREATE TABLE room_chat (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, meeting_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, body VARCHAR(1000) NOT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_rc_m (meeting_id,id)) $T");

/* ---- Tâches planifiées intégrées ---- */
mk($pdo, 'system_tasks', "CREATE TABLE system_tasks (task_key VARCHAR(40) NOT NULL PRIMARY KEY, label VARCHAR(120) NOT NULL, interval_seconds INT NOT NULL DEFAULT 300, enabled TINYINT(1) NOT NULL DEFAULT 1, last_run_at DATETIME NULL, last_status VARCHAR(20) NULL, last_message VARCHAR(255) NULL) $T");
foreach ([['backups','Sauvegardes planifiées',60],['notifications','Envoi des invitations et rappels par e-mail',120],['purge','Purge des sauvegardes expirées et de la corbeille (90 jours)',3600],['ephemeral','Suppression des messages éphémères',300],['rooms','Nettoyage des salles de réunion inactives',60]] as [$k,$l,$i])
  $pdo->prepare('INSERT IGNORE INTO system_tasks(task_key,label,interval_seconds) VALUES(?,?,?)')->execute([$k,$l,$i]);
foreach (['default_timezone'=>'Africa/Tunis','default_language'=>'fr'] as $k=>$v) $pdo->prepare('INSERT IGNORE INTO app_settings(setting_key,setting_value) VALUES(?,?)')->execute([$k,$v]);

/* ---- Étape 16 : discussion de réunion (publique/privée + fichiers), liens de notification, facturation ---- */
addCol($pdo, 'room_chat', 'to_user', 'BIGINT UNSIGNED NULL');
addCol($pdo, 'room_chat', 'attachment_path', 'VARCHAR(190) NULL');
addCol($pdo, 'room_chat', 'attachment_name', 'VARCHAR(255) NULL');
addCol($pdo, 'room_chat', 'attachment_mime', 'VARCHAR(100) NULL');
addCol($pdo, 'room_chat', 'attachment_size', 'INT NULL');
$pdo->exec('ALTER TABLE room_chat MODIFY COLUMN body VARCHAR(1000) NOT NULL DEFAULT \'\'');
addCol($pdo, 'notifications', 'link', 'VARCHAR(255) NULL');
addCol($pdo, 'payments', 'updated_by', 'BIGINT UNSIGNED NULL');
addCol($pdo, 'payments', 'note', 'VARCHAR(500) NULL');
addCol($pdo, 'memberships', 'note', 'VARCHAR(500) NULL');

/* ---- Étape 17 : pays et indicatif du profil renseignés depuis l'inscription ---- */
$pdo->exec("INSERT IGNORE INTO user_profiles(user_id) SELECT id FROM users");
$pdo->exec("UPDATE user_profiles p JOIN users u ON u.id=p.user_id SET p.country_code=u.phone_country_code WHERE (p.country_code IS NULL OR p.country_code='') AND u.phone_country_code IS NOT NULL AND u.phone_country_code<>''");
$pdo->exec("UPDATE user_profiles p JOIN users u ON u.id=p.user_id SET p.phone_country_code=u.phone_country_code WHERE (p.phone_country_code IS NULL OR p.phone_country_code='') AND u.phone_country_code IS NOT NULL AND u.phone_country_code<>''");
$pdo->exec("UPDATE user_profiles p JOIN countries c ON c.iso_code=p.phone_country_code SET p.calling_code=c.calling_code WHERE (p.calling_code IS NULL OR p.calling_code='') AND c.calling_code IS NOT NULL");

/* ---- Étape 18 : désactivation de compte ---- */
$pdo->exec("ALTER TABLE users MODIFY COLUMN status ENUM('pending','active','suspended','inactive','deleted') NOT NULL DEFAULT 'pending'");

/* ---- Étape 19 : messages enrichis, pièces jointes du fil, changement de mot de passe forcé ---- */
addCol($pdo, 'messages', 'data', 'LONGTEXT NULL');
$pdo->exec("ALTER TABLE messages MODIFY COLUMN kind ENUM('text','system','image','file','audio','video','contact','poll','event','location','sticker') NOT NULL DEFAULT 'text'");
$pdo->exec("CREATE TABLE IF NOT EXISTS chat_poll_votes (message_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, option_idx TINYINT UNSIGNED NOT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (message_id,user_id), KEY idx_cpv_msg (message_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS post_attachments (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, post_id BIGINT UNSIGNED NOT NULL, path VARCHAR(190) NOT NULL, name VARCHAR(255) NOT NULL, mime VARCHAR(100) NOT NULL, size INT UNSIGNED NOT NULL DEFAULT 0, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY idx_pa_post (post_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
addCol($pdo, 'users', 'must_change_password', 'TINYINT(1) NOT NULL DEFAULT 0');
echo "Terminé.\n";
