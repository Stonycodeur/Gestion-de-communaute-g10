<?php
declare(strict_types=1);
/**
 * Noyau partagé : permissions, notifications, corbeille (90 jours), sauvegardes/restauration, planificateur.
 * Chargé par public/index.php avant le routage.
 */

const TRASH_RETENTION_DAYS = 90;
const SYSTEM_ROLES = ['member', 'moderator', 'admin', 'super_admin'];

function storageDir(string $sub = ''): string {
  $dir = dirname(__DIR__) . '/storage/private' . ($sub !== '' ? '/' . $sub : '');
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  return $dir;
}
function currentActor(): ?int { return isset($GLOBALS['g10_user']['id']) ? (int)$GLOBALS['g10_user']['id'] : null; }

/* =====================================================================
 *  PERMISSIONS
 *  Pour ajouter une fonctionnalité contrôlée : ajoutez UNE ligne au catalogue.
 *  Elle est enregistrée automatiquement en base et apparaît dans l'écran « Rôles & permissions ».
 * ===================================================================== */
function permissionCatalog(): array {
  // clé => [module, libellé, description, rôles ayant la permission par défaut]
  return [
    'members.view'        => ['Membres', 'Consulter les membres', 'Voir la liste et les fiches des membres', 'moderator,admin'],
    'members.manage'      => ['Membres', 'Gestion complète des membres', 'Tous les droits ci-dessous réunis', 'admin'],
    'members.add'         => ['Membres', 'Ajouter des membres', 'Créer un compte pour un nouveau membre', 'admin'],
    'members.edit'        => ['Membres', 'Modifier les membres', 'Modifier identité, contact, rôle (jusqu’au niveau de l’acteur)', 'admin'],
    'members.suspend'     => ['Membres', 'Valider, suspendre, désactiver', 'Changer le statut des comptes', 'admin'],
    'members.delete'      => ['Membres', 'Supprimer des comptes', 'Mettre un compte à la corbeille (restaurable 90 jours)', 'admin'],
    'branches.manage'     => ['Géographie', 'Gérer branches et géographie', 'Pays, régions, villes, branches', 'admin'],
    'cards.manage'        => ['Cartes membres', 'Gérer les cartes membres', 'Délivrer, suspendre, concevoir les cartes', 'admin'],
    'cards.view_own'      => ['Cartes membres', 'Voir sa carte membre', 'Afficher, télécharger et imprimer sa propre carte membre', 'member,moderator,admin'],
    'payments.manage'     => ['Adhésions', 'Gestion complète adhésions et paiements', 'Tous les droits ci-dessous réunis', 'admin'],
    'payments.view'       => ['Adhésions', 'Consulter paiements et adhésions', 'Voir les paiements, preuves et adhésions', 'admin'],
    'payments.add'        => ['Adhésions', 'Enregistrer un paiement', 'Ajouter manuellement un paiement ou une adhésion', 'admin'],
    'payments.edit'       => ['Adhésions', 'Modifier paiements et adhésions', 'Corriger montants, statuts, durées', 'admin'],
    'payments.validate'   => ['Adhésions', 'Valider ou refuser les paiements', 'Décider du sort d’un paiement en attente', 'admin'],
    'payments.delete'     => ['Adhésions', 'Supprimer paiements et adhésions', 'Mise à la corbeille (restaurable 90 jours)', ''],
    'plans.manage'        => ['Adhésions', 'Gérer les formules d’adhésion', 'Créer, modifier, supprimer les formules et moyens de paiement', 'admin'],
    'events.view'         => ['Événements', 'Voir les événements', 'Consulter et s’inscrire aux événements', 'member,moderator,admin'],
    'events.manage'       => ['Événements', 'Gérer les événements', 'Créer, modifier, annuler, supprimer', 'admin'],
    'events.checkin'      => ['Événements', 'Pointer les présences', 'Valider la présence des inscrits', 'moderator,admin'],
    'meetings.join'       => ['Réunions', 'Rejoindre les réunions', 'Entrer dans la salle des réunions auxquelles on est invité', 'member,moderator,admin'],
    'meetings.manage'     => ['Réunions', 'Gérer les réunions', 'Planifier, modifier, annuler les réunions et leurs salles', 'admin'],
    'groups.create'       => ['Groupes', 'Créer des groupes de discussion', 'Créer un groupe dont on devient administrateur', 'member,moderator,admin'],
    'groups.moderate'     => ['Groupes', 'Modérer les groupes', 'Voir, geler, renommer, supprimer n’importe quel groupe', 'admin'],
    'documents.view'      => ['Documents', 'Consulter les documents', 'Télécharger les documents partagés', 'member,moderator,admin'],
    'documents.manage'    => ['Documents', 'Gérer les documents', 'Publier et supprimer des documents', 'admin'],
    'polls.vote'          => ['Votes & sondages', 'Participer aux sondages', 'Voter', 'member,moderator,admin'],
    'polls.manage'        => ['Votes & sondages', 'Gérer les sondages', 'Créer, clôturer, supprimer des sondages', 'admin'],
    'courses.manage'      => ['Académie', 'Gérer les formations', 'Créer et publier les formations', 'admin'],
    'posts.moderate'      => ['Communauté', 'Modérer les publications', 'Masquer ou supprimer publications et signalements', 'moderator,admin'],
    'support.create'      => ['Assistance', 'Ouvrir des demandes d’assistance', 'Créer des tickets', 'member,moderator,admin'],
    'support.manage'      => ['Assistance', 'Traiter les demandes d’assistance', 'Répondre, assigner, clôturer les tickets', 'moderator,admin'],
    'reports.view'        => ['Rapports', 'Consulter les rapports', 'Statistiques et tableaux de bord', 'admin'],
    'reports.export'      => ['Rapports', 'Exporter les rapports', 'Téléchargements CSV', 'admin'],
    'settings.manage'     => ['Paramètres', 'Gérer les paramètres système', 'Identité, maintenance, devises, langues', 'admin'],
    'audit.view'          => ['Sécurité', 'Consulter le journal d’audit', 'Historique des actions sensibles', 'admin'],
    'backups.manage'      => ['Sauvegardes', 'Gérer les sauvegardes', 'Planifier et lancer des sauvegardes', 'admin'],
    'meetings.instant'    => ['Réunions', 'Lancer une réunion instantanée', 'Créer et démarrer une réunion immédiatement', 'moderator,admin'],
    'announcements.manage'=> ['Communauté', 'Gérer les annonces', 'Publier et épingler des annonces', 'moderator,admin'],
    'moderation.manage'   => ['Communauté', 'Gérer la modération', 'Règles automatiques, sanctions, file de signalements', 'moderator,admin'],
    'i18n.manage'         => ['Paramètres', 'Gérer langues, traductions et fuseaux', 'Ajouter des langues, traduire, choisir les fuseaux horaires', 'admin'],
    'trash.view'          => ['Sauvegardes', 'Consulter la corbeille', 'Voir les éléments supprimés (restauration : super-admin)', 'admin'],
    'backups.restore'     => ['Sauvegardes', 'Restaurer des données', 'Restaurer une sauvegarde ou la corbeille (super-admin)', ''],
  ];
}

function syncPermissionRegistry(): void {
  static $done = false; if ($done) return; $done = true;
  try {
    $cat = permissionCatalog(); $hash = md5(json_encode($cat));
    $q = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key='permission_catalog_hash'"); $q->execute();
    if ($q->fetchColumn() === $hash) return;
    $up = db()->prepare('INSERT INTO permission_registry(permission_key,module,label,description,default_roles) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE module=VALUES(module),label=VALUES(label),description=VALUES(description),default_roles=VALUES(default_roles)');
    foreach ($cat as $k => [$module, $label, $desc, $roles]) $up->execute([$k, $module, $label, $desc, $roles]);
    db()->prepare("INSERT INTO app_settings(setting_key,setting_value) VALUES('permission_catalog_hash',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$hash]);
  } catch (Throwable $e) { /* base non migrée : ignoré */ }
}

/** Droits effectifs : super_admin = tout ; sinon dérogation utilisateur > réglage du rôle > défaut du catalogue. */
function effectivePermissions(array $user): array {
  syncPermissionRegistry();
  $cat = permissionCatalog(); $role = (string)$user['role']; $out = [];
  if ($role === 'super_admin') { foreach ($cat as $k => $_) $out[$k] = true; return $out; }
  $roleRows = []; $userRows = [];
  if (!empty($user['custom_role_id'])) $role = 'role:' . (int)$user['custom_role_id'];
  try {
    $q = db()->prepare('SELECT permission_key,allowed FROM role_permissions WHERE role_name=?'); $q->execute([$role]);
    foreach ($q->fetchAll() as $r) $roleRows[$r['permission_key']] = (bool)$r['allowed'];
    $q = db()->prepare('SELECT permission_key,allowed FROM user_permissions WHERE user_id=?'); $q->execute([$user['id']]);
    foreach ($q->fetchAll() as $r) $userRows[$r['permission_key']] = (bool)$r['allowed'];
  } catch (Throwable $e) {}
  foreach ($cat as $k => [, , , $defaults]) {
    $out[$k] = $userRows[$k] ?? $roleRows[$k] ?? (!str_starts_with($role, 'role:') && in_array($role, explode(',', $defaults), true));
  }
  return $out;
}
function userCan(array $user, string $key): bool {
  $p = effectivePermissions($user); if (!empty($p[$key])) return true;
  foreach (['members.', 'payments.'] as $pre) if (str_starts_with($key, $pre) && $key !== $pre . 'manage' && $key !== 'payments.delete' && !empty($p[$pre . 'manage'])) return true;
  return false;
}
function requirePerm(array $user, string $key): void {
  if (!userCan($user, $key)) respond(403, ['message' => 'Votre rôle ne vous autorise pas cette action (' . $key . '). Contactez le super-administrateur.']);
}
function requireSuper(): array {
  $u = authenticatedUser();
  if (($u['role'] ?? '') !== 'super_admin') respond(403, ['message' => 'Réservé au super-administrateur.']);
  return $u;
}

/* =====================================================================
 *  NOTIFICATIONS (respectent les préférences du membre)
 * ===================================================================== */
function userSettings(int $userId): array {
  try { $q = db()->prepare('SELECT settings FROM user_settings WHERE user_id=?'); $q->execute([$userId]); $j = $q->fetchColumn(); return $j ? (json_decode((string)$j, true) ?: []) : []; }
  catch (Throwable $e) { return []; }
}
/** $category : system | events | groups | support | community */
function notifyUser(int $userId, string $title, string $body = '', string $category = 'system', string $link = ''): void {
  try {
    $s = userSettings($userId);
    if (($s['notifications'][$category] ?? true) === false && $category !== 'system') return;
    db()->prepare('INSERT INTO notifications(user_id,title,body,link) VALUES(?,?,?,?)')->execute([$userId, mb_substr($title, 0, 190), mb_substr($body, 0, 1000), $link !== '' ? mb_substr($link, 0, 250) : null]);
  } catch (Throwable $e) {}
}
function notifyMany(array $userIds, string $title, string $body = '', string $category = 'system', string $link = ''): void { foreach (array_unique($userIds) as $id) notifyUser((int)$id, $title, $body, $category, $link); }

function auditLog(?int $actorId, string $action, string $entity, array $meta = []): void {
  try {
    db()->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,ip_address,metadata) VALUES(?,?,?,?,?)')
      ->execute([$actorId, $action, $entity, $_SERVER['REMOTE_ADDR'] ?? null, json_encode($meta, JSON_UNESCAPED_UNICODE)]);
  } catch (Throwable $e) {}
}

/* =====================================================================
 *  CORBEILLE - restauration possible pendant 90 jours
 * ===================================================================== */
/** Met des lignes à la corbeille. $sets = [['table'=>'events','rows'=>[[...]]], ...] (la 1re est l'élément principal). */
function trashPut(string $type, string $id, string $label, array $sets, ?int $by = null): int {
  $payload = json_encode(['kind' => 'rows', 'sets' => $sets], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  db()->prepare('INSERT INTO trash_items(entity_type,entity_id,label,payload,deleted_by,purge_at) VALUES(?,?,?,?,?,DATE_ADD(NOW(),INTERVAL ' . TRASH_RETENTION_DAYS . ' DAY))')
    ->execute([$type, $id, mb_substr($label, 0, 250), $payload, $by ?? currentActor()]);
  return (int)db()->lastInsertId();
}
/** Sauvegarde une ligne par clé primaire « id » avant suppression définitive. */
function trashRow(string $table, int $id, ?int $by = null, string $type = '', string $labelCol = ''): void {
  if (!preg_match('/^[a-z_]+$/', $table)) return;
  try {
    $q = db()->prepare("SELECT * FROM `$table` WHERE id=?"); $q->execute([$id]); $row = $q->fetch();
    if (!$row) return;
    $label = $labelCol !== '' && isset($row[$labelCol]) ? (string)$row[$labelCol] : ($row['name'] ?? $row['title'] ?? $row['label'] ?? $table . ' #' . $id);
    trashPut($type ?: $table, (string)$id, (string)$label, [['table' => $table, 'rows' => [$row]]], $by);
  } catch (Throwable $e) {}
}
function trashUser(int $userId, string $label, string $prevStatus, ?int $by = null): void {
  $payload = json_encode(['kind' => 'user', 'user_id' => $userId, 'prev_status' => $prevStatus]);
  db()->prepare('INSERT INTO trash_items(entity_type,entity_id,label,payload,deleted_by,purge_at) VALUES(\'user\',?,?,?,?,DATE_ADD(NOW(),INTERVAL ' . TRASH_RETENTION_DAYS . ' DAY))')
    ->execute([(string)$userId, mb_substr($label, 0, 250), $payload, $by ?? currentActor()]);
}
function insertRow(PDO $pdo, string $table, array $row): void {
  if (!preg_match('/^[a-z_]+$/', $table) || !$row) return;
  $cols = array_keys($row); foreach ($cols as $c) if (!preg_match('/^[A-Za-z_]+$/', $c)) return;
  $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
  $pdo->prepare($sql)->execute(array_values($row));
}
function trashRestore(int $trashId, int $by): string {
  $pdo = db(); $q = $pdo->prepare('SELECT * FROM trash_items WHERE id=? AND restored_at IS NULL'); $q->execute([$trashId]); $t = $q->fetch();
  if (!$t) throw new RuntimeException('Élément introuvable ou déjà restauré.');
  if (strtotime((string)$t['purge_at']) < time()) throw new RuntimeException('Le délai de restauration de 90 jours est dépassé.');
  $p = json_decode((string)$t['payload'], true) ?: [];
  $pdo->beginTransaction();
  try {
    if (($p['kind'] ?? '') === 'user') {
      $pdo->prepare("UPDATE users SET status=?, deleted_at=NULL WHERE id=?")->execute([$p['prev_status'] ?: 'active', (int)$p['user_id']]);
    } elseif (($p['kind'] ?? '') === 'flag') {
      if (!in_array($p['table'] ?? '', ['conversations', 'messages', 'events', 'community_meetings', 'polls'], true)) throw new RuntimeException('Type d’élément non restaurable.');
      foreach ($p['set'] as $col => $val) if (preg_match('/^[a-z_]+$/', $col)) $pdo->prepare("UPDATE `{$p['table']}` SET `$col`=? WHERE id=?")->execute([$val, (int)$p['id']]);
    } else {
      $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
      foreach ($p['sets'] ?? [] as $set) foreach ($set['rows'] as $row) {
        $cols = array_keys($row);
        $sql = "INSERT IGNORE INTO `{$set['table']}` (`" . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        if (preg_match('/^[a-z_]+$/', $set['table'])) $pdo->prepare($sql)->execute(array_values($row));
      }
      $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }
    $pdo->prepare('UPDATE trash_items SET restored_at=NOW(), restored_by=? WHERE id=?')->execute([$by, $trashId]);
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  auditLog($by, 'trash.restore', (string)$t['entity_type'], ['trash_id' => $trashId, 'label' => $t['label']]);
  return (string)$t['label'];
}
function purgeExpiredTrash(): int {
  $n = 0; $pdo = db();
  foreach ($pdo->query('SELECT id,payload FROM trash_items WHERE purge_at<NOW() AND restored_at IS NULL LIMIT 500')->fetchAll() as $t) {
    $p = json_decode((string)$t['payload'], true) ?: [];
    foreach ($p['sets'] ?? [] as $set) if (($set['table'] ?? '') === 'documents') foreach ($set['rows'] as $r) if (!empty($r['file_path'])) @unlink(storageDir('documents') . '/' . basename((string)$r['file_path']));
    if (($p['kind'] ?? '') === 'flag' && ($p['purge'] ?? '') === 'conversation') {
      $cid = (int)$p['id']; foreach (['message_reactions' => 'message_id IN (SELECT id FROM messages WHERE conversation_id=' . $cid . ')', 'message_stars' => 'message_id IN (SELECT id FROM messages WHERE conversation_id=' . $cid . ')', 'messages' => 'conversation_id=' . $cid, 'conversation_members' => 'conversation_id=' . $cid, 'conversations' => 'id=' . $cid . ' AND deleted_at IS NOT NULL'] as $tb => $w) $pdo->exec("DELETE FROM `$tb` WHERE $w");
    }
    $pdo->prepare('DELETE FROM trash_items WHERE id=?')->execute([$t['id']]); $n++;
  }
  return $n;
}

/* =====================================================================
 *  SAUVEGARDES
 * ===================================================================== */
const BACKUP_EXCLUDE = ['user_sessions', 'login_otps'];
/** Tables jamais écrasées par une restauration : l'historique (sauvegardes, planifications, corbeille, audit) doit survivre à l'opération. */
const RESTORE_PROTECTED = ['backups', 'backup_schedules', 'trash_items', 'audit_logs', 'user_sessions', 'login_otps'];

function sqlValue(PDO $pdo, $v): string {
  if ($v === null) return 'NULL';
  if (is_int($v) || is_float($v)) return (string)$v;
  $s = (string)$v;
  if ($s !== '' && !mb_check_encoding($s, 'UTF-8')) return '0x' . bin2hex($s);
  return $pdo->quote($s);
}
function backupCreate(string $kind, string $scope, ?int $by, ?int $scheduleId = null, string $note = '', int $retentionDays = 90): array {
  @set_time_limit(600);
  $pdo = db();
  $dir = storageDir('backups'); $fname = 'g10-' . date('Ymd-His') . '-' . $kind . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.sql.gz';
  $path = $dir . '/' . $fname;
  $gz = gzopen($path, 'wb6'); if (!$gz) throw new RuntimeException('Impossible d’écrire dans storage/private/backups.');
  $tables = []; $rows = 0;
  try {
    gzwrite($gz, "-- G10 backup\n-- created: " . date('c') . "\n-- scope: $scope\n-- kind: $kind\n");
    $all = $pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    // connexion dédiée en lecture non tamponnée pour ne pas saturer la mémoire
    $ro = new PDO(backupDsn(), getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false]);
    foreach ($all as $t) {
      if (in_array($t, BACKUP_EXCLUDE, true) || !preg_match('/^[A-Za-z0-9_]+$/', $t)) continue;
      gzwrite($gz, "-- TABLE `$t`\n");
      if ($scope === 'full') {
        $ct = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n" . str_replace(["\r", "\n"], ' ', $ct) . ";\n");
      }
      $n = 0; $cols = null;
      $st = $ro->query("SELECT * FROM `$t`");
      while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $cols ??= '`' . implode('`,`', array_keys($r)) . '`';
        gzwrite($gz, "INSERT INTO `$t` ($cols) VALUES (" . implode(',', array_map(fn($v) => sqlValue($pdo, $v), array_values($r))) . ");\n"); $n++;
      }
      $st->closeCursor(); $tables[$t] = $n; $rows += $n;
    }
    gzwrite($gz, "-- END\n");
  } catch (Throwable $e) {
    gzclose($gz); @unlink($path);
    $pdo->prepare("INSERT INTO backups(filename,kind,scope,status,schedule_id,note,error_message,created_by) VALUES(?,?,?,'failed',?,?,?,?)")->execute([$fname, $kind, $scope, $scheduleId, $note ?: null, mb_substr($e->getMessage(), 0, 480), $by]);
    throw $e;
  }
  gzclose($gz);
  $size = (int)filesize($path); $sha = hash_file('sha256', $path);
  $pdo->prepare("INSERT INTO backups(filename,kind,scope,status,size_bytes,tables_count,rows_count,sha256,schedule_id,note,created_by,expires_at) VALUES(?,?,?,'ok',?,?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL ? DAY))")
    ->execute([$fname, $kind, $scope, $size, count($tables), $rows, $sha, $scheduleId, $note ?: null, $by, $retentionDays]);
  return ['id' => (int)$pdo->lastInsertId(), 'filename' => $fname, 'size' => $size, 'tables' => count($tables), 'rows' => $rows];
}
function backupDsn(): string {
  return 'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . (getenv('DB_DATABASE') ?: 'g10_community') . ';charset=utf8mb4';
}
function backupFile(array $b): string {
  $f = storageDir('backups') . '/' . basename((string)$b['filename']);
  if (!is_file($f)) throw new RuntimeException('Fichier de sauvegarde introuvable sur le serveur.');
  return $f;
}
/** Liste des tables d'une sauvegarde avec leur nombre de lignes. */
function backupInspect(array $b): array {
  $gz = gzopen(backupFile($b), 'rb'); $tables = []; $cur = null;
  while (($line = gzgets($gz)) !== false) {
    if (preg_match('/^-- TABLE `([A-Za-z0-9_]+)`/', $line, $m)) { $cur = $m[1]; $tables[$cur] = 0; }
    elseif ($cur && str_starts_with($line, 'INSERT INTO')) $tables[$cur]++;
  }
  gzclose($gz); return $tables;
}
/**
 * mode : 'missing' (réinsère les lignes disparues, sans toucher aux existantes) | 'replace' (remplace les tables choisies) | 'full' (base entière, structure incluse).
 * $dry = simulation (annulée à la fin ; impossible en mode full).
 */
function backupRestore(array $b, string $mode, array $only, bool $dry, int $by): array {
  @set_time_limit(900);
  if ($mode === 'full' && $b['scope'] !== 'full') throw new RuntimeException('Cette sauvegarde ne contient que les données : utilisez « lignes manquantes » ou « remplacer les tables ».');
  $pdo = db(); $file = backupFile($b);
  if (!$dry) backupCreate('pre_restore', 'full', $by, null, 'Sauvegarde automatique avant restauration #' . $b['id']);
  $gz = gzopen($file, 'rb'); $cur = null; $skip = false; $stats = []; $errors = [];
  $pdo->exec('SET FOREIGN_KEY_CHECKS=0'); $pdo->exec("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'");
  $useTx = $mode !== 'full';
  if ($useTx) $pdo->beginTransaction();
  try {
    while (($line = gzgets($gz)) !== false) {
      $line = rtrim($line, "\r\n");
      if (preg_match('/^-- TABLE `([A-Za-z0-9_]+)`/', $line, $m)) {
        $cur = $m[1]; $skip = ($only && !in_array($cur, $only, true)) || in_array($cur, RESTORE_PROTECTED, true); $stats[$cur] ??= ['inserted' => 0, 'seen' => 0];
        if (!$skip && $mode === 'replace') $pdo->exec("DELETE FROM `$cur`");
        continue;
      }
      if ($skip || $cur === null || $line === '' || str_starts_with($line, '--')) continue;
      if (str_starts_with($line, 'DROP TABLE') || str_starts_with($line, 'CREATE TABLE')) { if ($mode === 'full') $pdo->exec($line); continue; }
      if (!str_starts_with($line, 'INSERT INTO')) continue;
      $stats[$cur]['seen']++;
      if ($mode === 'missing') $line = 'INSERT IGNORE INTO' . substr($line, 11);
      try { $stats[$cur]['inserted'] += (int)$pdo->exec($line); }
      catch (PDOException $e) { if (count($errors) < 5) $errors[] = $cur . ' : ' . mb_substr($e->getMessage(), 0, 160); }
    }
    if ($useTx) { $dry ? $pdo->rollBack() : $pdo->commit(); }
  } catch (Throwable $e) { if ($useTx && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  finally { gzclose($gz); $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
  if (!$dry) auditLog($by, 'backup.restore', 'backups', ['id' => $b['id'], 'mode' => $mode, 'tables' => $only]);
  return ['stats' => $stats, 'errors' => $errors, 'dry' => $dry];
}
function backupPurgeExpired(): int {
  $n = 0; $pdo = db();
  foreach ($pdo->query('SELECT id,filename FROM backups WHERE expires_at IS NOT NULL AND expires_at<NOW() LIMIT 200')->fetchAll() as $b) {
    @unlink(storageDir('backups') . '/' . basename((string)$b['filename'])); $pdo->prepare('DELETE FROM backups WHERE id=?')->execute([$b['id']]); $n++;
  }
  return $n;
}

/** Prochaine échéance (heure du serveur) d'une planification. */
function computeNextRun(array $s, ?int $from = null): string {
  $from ??= time(); [$h, $m] = array_map('intval', explode(':', $s['run_time'] ?: '02:00'));
  switch ($s['frequency']) {
    case 'hourly': $t = mktime((int)date('G', $from), $m, 0, (int)date('n', $from), (int)date('j', $from), (int)date('Y', $from)); if ($t <= $from) $t += 3600; break;
    case 'weekly': $wd = (int)($s['weekday'] ?? 1); $t = mktime($h, $m, 0, (int)date('n', $from), (int)date('j', $from), (int)date('Y', $from));
      while ($t <= $from || (int)date('w', $t) !== $wd) $t += 86400; break;
    case 'monthly': $d = max(1, min(28, (int)($s['month_day'] ?? 1))); $t = mktime($h, $m, 0, (int)date('n', $from), $d, (int)date('Y', $from));
      if ($t <= $from) $t = mktime($h, $m, 0, (int)date('n', $from) + 1, $d, (int)date('Y', $from)); break;
    default: $t = mktime($h, $m, 0, (int)date('n', $from), (int)date('j', $from), (int)date('Y', $from)); if ($t <= $from) $t += 86400;
  }
  return date('Y-m-d H:i:s', $t);
}

/** Exécute une tâche et enregistre son résultat. */
function runTask(string $key, callable $fn): ?string {
  $pdo = db(); $q = $pdo->prepare('SELECT * FROM system_tasks WHERE task_key=?'); $q->execute([$key]); $row = $q->fetch();
  if ($row && !(int)$row['enabled']) return null;
  try { $msg = (string)$fn(); $st = 'ok'; } catch (Throwable $e) { $msg = mb_substr($e->getMessage(), 0, 240); $st = 'failed'; }
  $pdo->prepare('UPDATE system_tasks SET last_run_at=NOW(), last_status=?, last_message=? WHERE task_key=?')->execute([$st, $msg, $key]);
  return $st === 'ok' ? $msg : null;
}
function runBackupSchedules(): string {
  $pdo = db(); $done = [];
  foreach ($pdo->query("SELECT * FROM backup_schedules WHERE enabled=1 AND next_run_at IS NOT NULL AND next_run_at<=NOW() ORDER BY next_run_at LIMIT 3")->fetchAll() as $s) {
    try { backupCreate('auto', $s['scope'], null, (int)$s['id'], 'Planification « ' . $s['name'] . ' »', (int)$s['retention_days']); $status = 'ok'; $done[] = $s['name']; } catch (Throwable $e) { $status = 'failed'; }
    $pdo->prepare('UPDATE backup_schedules SET last_run_at=NOW(), last_status=?, next_run_at=? WHERE id=?')->execute([$status, computeNextRun($s), $s['id']]);
  }
  return $done ? 'sauvegardes : ' . implode(', ', $done) : 'rien à exécuter';
}
/** Exécute toutes les tâches échues (intervalle propre à chaque tâche). Verrou pour éviter les exécutions concurrentes. $force = ignorer les intervalles. */
function runScheduledTasks(bool $force = false): array {
  $pdo = db(); $ran = [];
  if (!$pdo->query("SELECT GET_LOCK('g10_scheduler',0)")->fetchColumn()) return $ran;
  try {
    $tasks = ['backups' => 'runBackupSchedules', 'notifications' => 'processNotificationQueue',
      'purge' => fn() => 'sauvegardes purgées : ' . backupPurgeExpired() . ', corbeille : ' . purgeExpiredTrash(),
      'ephemeral' => function () use ($pdo) { return 'messages éphémères : ' . $pdo->exec("UPDATE messages m JOIN conversations c ON c.id=m.conversation_id SET m.status='deleted' WHERE c.disappear_after IS NOT NULL AND m.status='sent' AND m.created_at < DATE_SUB(NOW(), INTERVAL c.disappear_after SECOND)"); },
      'rooms' => function () use ($pdo) { $pdo->exec('DELETE FROM room_presence WHERE last_seen < DATE_SUB(NOW(), INTERVAL 40 SECOND)'); $pdo->exec('DELETE FROM room_signals WHERE created_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)'); return 'salles nettoyées'; }];
    foreach ($pdo->query('SELECT task_key,interval_seconds,last_run_at,enabled FROM system_tasks')->fetchAll() as $t) {
      if (!isset($tasks[$t['task_key']]) || !(int)$t['enabled']) continue;
      if (!$force && $t['last_run_at'] && time() - strtotime((string)$t['last_run_at']) < (int)$t['interval_seconds']) continue;
      $r = runTask($t['task_key'], $tasks[$t['task_key']]); if ($r !== null) $ran[$t['task_key']] = $r;
    }
  } finally { $pdo->query("SELECT RELEASE_LOCK('g10_scheduler')"); }
  return $ran;
}
/** Appelé de façon opportuniste (au plus une fois toutes les 20 s) : les tâches partent sans cron tant que l'application est ouverte. */
function maybeRunScheduledTasks(): void {
  $f = storageDir() . '/.scheduler'; if (is_file($f) && time() - (int)filemtime($f) < 20) return;
  @touch($f); try { runScheduledTasks(); } catch (Throwable $e) {}
}

/* =====================================================================
 *  FUSEAU HORAIRE DE LA COMMUNAUTÉ (heure des dates saisies et affichées par défaut)
 * ===================================================================== */
function communityTimezone(): string {
  static $tz = null; if ($tz) return $tz;
  try { $q = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key='default_timezone'"); $q->execute(); $v = (string)$q->fetchColumn(); } catch (Throwable $e) { $v = ''; }
  return $tz = in_array($v, timezone_identifiers_list(), true) ? $v : 'UTC';
}
function applyCommunityTimezone(): void {
  static $done = false; if ($done) return; $done = true;
  try { $tz = new DateTimeZone(communityTimezone()); date_default_timezone_set($tz->getName()); $off = $tz->getOffset(new DateTime('now', $tz)); $sign = $off < 0 ? '-' : '+'; $off = abs($off);
    db()->exec(sprintf("SET time_zone='%s%02d:%02d'", $sign, intdiv($off, 3600), intdiv($off % 3600, 60))); } catch (Throwable $e) {}
}

/* =====================================================================
 *  PERMISSIONS DES ROUTES HISTORIQUES (appliquées dans authenticatedUser(true))
 * ===================================================================== */
function routePermissionFor(string $path, string $method): ?string {
  static $map = [
    '#^/api/admin/members#' => ['GET' => 'members.view', 'POST' => 'members.add', 'PUT' => 'members.edit', 'PATCH' => 'members.suspend', 'DELETE' => 'members.delete', '*' => 'members.manage'],
    '#^/api/admin/(member-cards|member-card-image)#' => 'cards.manage',
    '#^/api/admin/(countries|regions|cities|continents|branches|geography)#' => 'branches.manage',
    '#^/api/admin/(posts|message-reports|moderation|reports/messages)#' => 'posts.moderate',
    '#^/api/admin/membership/plans#' => 'plans.manage',
    '#^/api/admin/(payment-methods|billing)#' => 'plans.manage',
    '#^/api/admin/(payments|memberships|membership)#' => ['GET' => 'payments.view', 'POST' => 'payments.add', 'PUT' => 'payments.edit', 'PATCH' => 'payments.validate', 'DELETE' => 'payments.delete', '*' => 'payments.manage'],
    '#^/api/admin/courses#' => 'courses.manage',
    '#^/api/admin/(settings|currencies|languages)#' => 'settings.manage',
    '#^/api/admin/audit#' => 'audit.view',
    '#^/api/admin/permissions#' => '@super',
  ];
  foreach ($map as $re => $perm) if (preg_match($re, $path)) return is_array($perm) ? ($perm[$method] ?? $perm['*']) : $perm;
  return null;
}
function enforceRoutePermission(array $user): void {
  $need = routePermissionFor((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?')), $_SERVER['REQUEST_METHOD'] ?? 'GET');
  if ($need === null) return;
  if ($need === '@super') { if (($user['role'] ?? '') !== 'super_admin') respond(403, ['message' => 'Réservé au super-administrateur.']); return; }
  if (!userCan($user, $need)) respond(403, ['message' => 'Votre rôle ne vous autorise pas cette action (' . $need . '). Contactez le super-administrateur.']);
}

/* =====================================================================
 *  E-MAILS (utilisés par les tâches intégrées)
 * ===================================================================== */
function appSendMail(string $to, string $subject, string $body): bool {
  return mailSend($to, $subject, ['title' => $subject, 'paragraphs' => array_values(array_filter(preg_split("/\n\s*\n/", trim($body))))]);
}
function appSendMailLegacy(string $to, string $subject, string $body): bool {
  $from = getenv('MAIL_FROM') ?: ''; $name = getenv('MAIL_FROM_NAME') ?: 'G10 International Community';
  if (!filter_var($from, FILTER_VALIDATE_EMAIL)) { try { $q = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key IN ('smtp_from','mail_from') AND setting_value<>'' LIMIT 1"); $q->execute(); $from = (string)$q->fetchColumn(); } catch (Throwable $e) {} }
  if (!filter_var($from, FILTER_VALIDATE_EMAIL)) return false;
  if (function_exists('sendConfiguredSmtp')) { try { return (bool)sendConfiguredSmtp($to, $subject, $body, $from, $name); } catch (Throwable $e) {} }
  return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, 'From: ' . $name . ' <' . $from . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n");
}
function userWantsEmail(int $userId): bool { return (userSettings($userId)['notifications']['email'] ?? true) !== false; }

/** File d'attente : invitations aux événements/réunions et rappels. Retourne un résumé. */
function mailConfigured(): bool {
  [$mf] = mailFrom(); if ($mf !== '') return true;
  $from = getenv('MAIL_FROM') ?: ''; if (filter_var($from, FILTER_VALIDATE_EMAIL)) return true;
  try { $q = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key IN ('smtp_from','mail_from') AND setting_value<>'' LIMIT 1"); $q->execute(); return (bool)filter_var((string)$q->fetchColumn(), FILTER_VALIDATE_EMAIL); } catch (Throwable $e) { return false; }
}
function processNotificationQueue(): string {
  $pdo = db(); $appUrl = rtrim(getenv('APP_URL') ?: '', '/'); $sent = 0; $failed = 0; $skipped = 0; $fmt = fn($d) => date('d/m/Y H:i', strtotime((string)$d));
  $mark = fn(string $table, int $id, bool $ok, ?string $err) => $pdo->prepare("UPDATE $table SET status=?,sent_at=IF(?='sent',NOW(),NULL),error_message=? WHERE id=?")->execute([$ok ? 'sent' : 'failed', $ok ? 'sent' : 'failed', $err, $id]);
  if (!mailConfigured()) {
    foreach ($pdo->query("SELECT r.id,r.user_id,r.entity_type,r.entity_id FROM reminder_queue r WHERE r.status='queued' AND r.remind_at<=NOW() LIMIT 60")->fetchAll() as $r) {
      $x = $pdo->prepare($r['entity_type'] === 'event' ? 'SELECT title,starts_at FROM events WHERE id=?' : 'SELECT title,starts_at FROM community_meetings WHERE id=?'); $x->execute([$r['entity_id']]);
      if ($e = $x->fetch()) notifyUser((int)$r['user_id'], 'Rappel : ' . $e['title'], 'Début : ' . $fmt($e['starts_at']), 'events', $r['entity_type'] === 'event' ? '/{space}/events?open=' . (int)$r['entity_id'] : '/{space}/meetings?open=' . (int)$r['entity_id']);
      $pdo->prepare("UPDATE reminder_queue SET status='sent',sent_at=NOW(),error_message='Notification dans l’application (e-mail non configuré)' WHERE id=?")->execute([$r['id']]);
    }
    return 'e-mail non configuré : rappels envoyés dans l’application, invitations en attente';
  }
  foreach ($pdo->query("SELECT i.id,i.event_id,i.user_id,i.email,e.title,e.description,e.starts_at,e.location FROM event_invitations i JOIN events e ON e.id=i.event_id WHERE i.status='queued' AND e.status='published' AND e.starts_at>NOW() ORDER BY i.id LIMIT 30")->fetchAll() as $r) {
    if (!userWantsEmail((int)$r['user_id'])) { $mark('event_invitations', (int)$r['id'], false, 'E-mails désactivés par le membre.'); $skipped++; continue; }
    $ok = mailInvitation($r['email'], 'event', $r['title'], $fmt($r['starts_at']), (string)($r['location'] ?: ''), (string)$r['description'], $appUrl . '/member/events?open=' . (int)$r['event_id']); $mark('event_invitations', (int)$r['id'], $ok, $ok ? null : 'Envoi e-mail impossible.'); $ok ? $sent++ : $failed++;
  }
  foreach ($pdo->query("SELECT i.id,i.meeting_id,i.user_id,i.email,m.title,m.description,m.starts_at,m.room_code,m.meeting_url FROM meeting_invitations i JOIN community_meetings m ON m.id=i.meeting_id WHERE i.status='queued' AND m.status='scheduled' AND m.starts_at>NOW() ORDER BY i.id LIMIT 30")->fetchAll() as $r) {
    if (!userWantsEmail((int)$r['user_id'])) { $mark('meeting_invitations', (int)$r['id'], false, 'E-mails désactivés par le membre.'); $skipped++; continue; }
    $link = $r['meeting_url'] ?: $appUrl . '/room/' . $r['room_code']; $ok = mailInvitation($r['email'], 'meeting', $r['title'], $fmt($r['starts_at']), 'Salle intégrée à la plateforme', (string)$r['description'], $link); $mark('meeting_invitations', (int)$r['id'], $ok, $ok ? null : 'Envoi e-mail impossible.'); $ok ? $sent++ : $failed++;
  }
  foreach ($pdo->query("SELECT r.id,r.entity_type,r.entity_id,r.user_id,u.email,u.name FROM reminder_queue r JOIN users u ON u.id=r.user_id WHERE r.status='queued' AND r.remind_at<=NOW() AND u.status='active' ORDER BY r.remind_at LIMIT 40")->fetchAll() as $r) {
    if ($r['entity_type'] === 'event') { $x = $pdo->prepare('SELECT title,starts_at,location FROM events WHERE id=?'); $x->execute([$r['entity_id']]); $e = $x->fetch(); $where = $e['location'] ?? ''; $url = $appUrl . '/member/events?open=' . (int)$r['entity_id']; }
    else { $x = $pdo->prepare('SELECT title,starts_at,room_code,meeting_url FROM community_meetings WHERE id=?'); $x->execute([$r['entity_id']]); $e = $x->fetch(); $where = $e ? ($e['meeting_url'] ?: 'Salle intégrée') : ''; $url = $e ? ($e['meeting_url'] ?: $appUrl . '/room/' . $e['room_code']) : ''; }
    if (!$e) { $mark('reminder_queue', (int)$r['id'], false, 'Élément introuvable.'); $failed++; continue; }
    notifyUser((int)$r['user_id'], 'Rappel : ' . $e['title'], 'Début : ' . $fmt($e['starts_at']), 'events', $r['entity_type'] === 'event' ? '/{space}/events?open=' . (int)$r['entity_id'] : '/{space}/meetings?open=' . (int)$r['entity_id']);
    if (!userWantsEmail((int)$r['user_id'])) { $mark('reminder_queue', (int)$r['id'], true, null); $skipped++; continue; }
    $ok = mailReminder($r['email'], (string)$r['name'], $e['title'], $fmt($e['starts_at']), (string)$where, $url); $mark('reminder_queue', (int)$r['id'], $ok, $ok ? null : 'Envoi e-mail impossible.'); $ok ? $sent++ : $failed++;
  }
  return "e-mails : $sent envoyé(s), $failed échec(s), $skipped ignoré(s)";
}


/* =====================================================================
 *  EXPORT DES SAUVEGARDES : .sql.gz, .sql, .json, .zip (CSV par table)
 * ===================================================================== */
function parseInsertLine(string $line): ?array {
  if (!preg_match('/^INSERT (?:IGNORE )?INTO `([^`]+)` \(([^)]*)\) VALUES \(/', $line, $m)) return null;
  $table = $m[1]; $cols = array_map(fn($c) => trim($c, '` '), explode(',', $m[2])); $i = strlen($m[0]); $n = strlen($line); $vals = [];
  $esc = ['n' => "\n", 'r' => "\r", '0' => "\0", 'Z' => "\x1a", 't' => "\t"];
  while ($i < $n) {
    $ch = $line[$i];
    if ($ch === "'") { $i++; $buf = '';
      while ($i < $n) { $c = $line[$i];
        if ($c === '\\') { $nx = $line[$i + 1] ?? ''; $buf .= $esc[$nx] ?? $nx; $i += 2; continue; }
        if ($c === "'") { if (($line[$i + 1] ?? '') === "'") { $buf .= "'"; $i += 2; continue; } $i++; break; }
        $buf .= $c; $i++; }
      $vals[] = $buf;
    } elseif (substr($line, $i, 4) === 'NULL') { $vals[] = null; $i += 4; }
    elseif (substr($line, $i, 2) === '0x') { $j = $i + 2; while ($j < $n && ctype_xdigit($line[$j])) $j++; $vals[] = hex2bin(substr($line, $i + 2, $j - $i - 2)); $i = $j; }
    else { $j = $i; while ($j < $n && $line[$j] !== ',' && $line[$j] !== ')') $j++; $vals[] = substr($line, $i, $j - $i); $i = $j; }
    while ($i < $n && ($line[$i] === ',' || $line[$i] === ' ')) $i++;
    if ($i < $n && $line[$i] === ')') break;
  }
  return count($vals) === count($cols) ? [$table, $cols, $vals] : null;
}
function zipStore(array $files): string {
  $out = ''; $central = ''; $off = 0; $time = (int)date('His') ; $dt = ((int)date('Y') - 1980) << 9 | ((int)date('n') << 5) | (int)date('j'); $tm = ((int)date('G') << 11) | ((int)date('i') << 5) | ((int)date('s') >> 1);
  foreach ($files as $name => $data) {
    $crc = crc32($data); $len = strlen($data); $nm = $name;
    $hdr = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $tm, $dt, $crc, $len, $len, strlen($nm), 0) . $nm;
    $out .= $hdr . $data;
    $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $tm, $dt, $crc, $len, $len, strlen($nm), 0, 0, 0, 0, 0, $off) . $nm;
    $off += strlen($hdr) + $len;
  }
  return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), $off, 0);
}
function csvLine(array $row): string { $o = fopen('php://memory', 'r+'); fputcsv($o, $row, ';'); rewind($o); $s = stream_get_contents($o); fclose($o); return $s; }
/** Envoie la sauvegarde dans le format demandé (gz | sql | json | csv). Les secrets (mots de passe, jetons) sont masqués hors gz/sql. */
function backupExport(array $b, string $format): never {
  $file = backupFile($b); $base = preg_replace('/\.sql\.gz$/', '', basename((string)$b['filename']));
  if ($format === 'gz') { header('Content-Type: application/gzip'); header('Content-Length: ' . filesize($file)); header('Content-Disposition: attachment; filename="' . $base . '.sql.gz"'); readfile($file); exit; }
  if ($format === 'sql') { header('Content-Type: application/sql; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $base . '.sql"'); $gz = gzopen($file, 'rb'); while (($l = gzgets($gz)) !== false) echo $l; gzclose($gz); exit; }
  $secret = fn(string $c) => (bool)preg_match('/password|token|secret|otp|hash/i', $c);
  $gz = gzopen($file, 'rb'); $tables = [];
  if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $base . '.json"');
    echo '{"meta":' . json_encode(['app' => 'G10', 'created_at' => $b['created_at'], 'scope' => $b['scope'], 'note' => 'Secrets masqués'], JSON_UNESCAPED_UNICODE) . ',"tables":{'; $curT = null; $first = true; $firstRow = true;
    while (($l = gzgets($gz)) !== false) { $r = parseInsertLine(rtrim($l, "\r\n")); if (!$r) continue; [$tb, $cols, $vals] = $r;
      if ($tb !== $curT) { if ($curT !== null) echo ']'; echo ($first ? '' : ',') . json_encode($tb) . ':['; $first = false; $firstRow = true; $curT = $tb; }
      $row = []; foreach ($cols as $i => $c) $row[$c] = $secret($c) ? '***' : (is_string($vals[$i]) && !mb_check_encoding($vals[$i], 'UTF-8') ? '[binaire]' : $vals[$i]);
      echo ($firstRow ? '' : ',') . json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); $firstRow = false; }
    if ($curT !== null) echo ']'; echo '}}'; gzclose($gz); exit;
  }
  $files = [];
  while (($l = gzgets($gz)) !== false) { $r = parseInsertLine(rtrim($l, "\r\n")); if (!$r) continue; [$tb, $cols, $vals] = $r;
    if (!isset($files["$tb.csv"])) $files["$tb.csv"] = "\xEF\xBB\xBF" . csvLine($cols);
    $files["$tb.csv"] .= csvLine(array_map(fn($v, $i) => $secret($cols[$i]) ? '***' : (is_string($v) && !mb_check_encoding($v, 'UTF-8') ? '[binaire]' : (is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v)), $vals, array_keys($vals))); }
  gzclose($gz); $zip = zipStore($files);
  header('Content-Type: application/zip'); header('Content-Length: ' . strlen($zip)); header('Content-Disposition: attachment; filename="' . $base . '-csv.zip"'); echo $zip; exit;
}


/** Serveurs ICE pour les salles de réunion (WebRTC). Modifiables via app_settings « ice_servers » (JSON) pour utiliser votre propre STUN/TURN. */
function iceServers(): array {
  try { $q = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key='ice_servers'"); $q->execute(); $v = json_decode((string)$q->fetchColumn(), true); if (is_array($v) && $v) return $v; } catch (Throwable $e) {}
  return [['urls' => ['stun:stun.l.google.com:19302', 'stun:global.stun.twilio.com:3478']]];
}


/* =====================================================================
 *  RANG DES RÔLES ET DROITS D'ADMINISTRATION
 * ===================================================================== */
function roleRankOf(string $role, bool $adminSpace = false): int { return ['super_admin' => 4, 'admin' => 3, 'moderator' => 2][$role] ?? ($adminSpace ? 2 : 1); }
function userRank(array $u): int { return roleRankOf((string)($u['role'] ?? 'member'), !empty($u['admin_space'])); }
/** Un super-admin gère tout le monde ; les autres uniquement les rangs strictement inférieurs au leur. */
function canManageUser(array $actor, array $target): bool { if (($actor['role'] ?? '') === 'super_admin') return true; return userRank($actor) > userRank($target); }
const ADMIN_GRADE_PERMS = ['members.view', 'members.add', 'members.edit', 'members.suspend', 'members.delete', 'members.manage', 'payments.view', 'payments.add', 'payments.edit', 'payments.validate', 'payments.delete', 'payments.manage', 'plans.manage', 'cards.manage', 'branches.manage', 'courses.manage', 'events.manage', 'events.checkin', 'meetings.manage', 'documents.manage', 'polls.manage', 'reports.view', 'audit.view', 'settings.manage', 'backups.manage', 'i18n.manage', 'announcements.manage', 'moderation.manage', 'posts.moderate', 'support.manage', 'groups.moderate', 'trash.view'];
/** Vrai si l'utilisateur dispose d'au moins un droit d'administration : il accède alors à l'espace d'administration, limité à ces droits. */
function hasAdminGradePerms(array $u): bool {
  static $cache = []; $id = (int)($u['id'] ?? 0); if (isset($cache[$id])) return $cache[$id];
  $p = effectivePermissions($u); foreach (ADMIN_GRADE_PERMS as $k) if (!empty($p[$k])) return $cache[$id] = true; return $cache[$id] = false;
}
function userAdminSpace(array $user): bool {
  if (in_array($user['role'] ?? '', ['admin', 'super_admin', 'moderator'], true)) return true;
  $cid = $user['custom_role_id'] ?? null;
  if ($cid === null && !empty($user['id'])) { $q = db()->prepare('SELECT custom_role_id FROM users WHERE id=?'); $q->execute([$user['id']]); $cid = $q->fetchColumn() ?: null; }
  if ($cid) { $q = db()->prepare('SELECT admin_space FROM custom_roles WHERE id=?'); $q->execute([$cid]); if ((int)$q->fetchColumn() === 1) return true; }
  return hasAdminGradePerms(['id' => $user['id'], 'role' => $user['role'] ?? 'member', 'custom_role_id' => $cid]);
}
require_once __DIR__ . '/mail.php';
