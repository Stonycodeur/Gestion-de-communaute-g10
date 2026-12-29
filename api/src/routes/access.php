<?php
declare(strict_types=1);
/** Rôles, permissions, corbeille, sauvegardes, restauration. */

/* ---------- Mes permissions (tous les utilisateurs connectés) ---------- */
if ($path === '/api/me/permissions' && $method === 'GET') {
  $u = authenticatedUser(); respond(200, ['role' => $u['role'], 'permissions' => array_keys(array_filter(effectivePermissions($u)))]);
}

/* ---------- Gestion des rôles et permissions : super-administrateur uniquement ---------- */
if ($path === '/api/superadmin/permissions' && $method === 'GET') {
  requireSuper(); syncPermissionRegistry();
  $registry = db()->query('SELECT permission_key,module,label,description,default_roles FROM permission_registry ORDER BY module,label')->fetchAll();
  $explicit = [];
  foreach (db()->query('SELECT role_name,permission_key,allowed FROM role_permissions')->fetchAll() as $r) $explicit[$r['role_name']][$r['permission_key']] = (bool)$r['allowed'];
  $roles = [];
  foreach (['member', 'moderator', 'admin'] as $role) foreach ($registry as $p) {
    $roles[$role][$p['permission_key']] = $explicit[$role][$p['permission_key']] ?? in_array($role, explode(',', $p['default_roles']), true);
  }
  $counts = db()->query("SELECT role, COUNT(*) c FROM users WHERE status<>'deleted' AND custom_role_id IS NULL GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
  $custom = db()->query("SELECT r.id,r.slug,r.name,r.description,r.color,r.admin_space,(SELECT COUNT(*) FROM users u WHERE u.custom_role_id=r.id AND u.status<>'deleted') users FROM custom_roles r ORDER BY r.name")->fetchAll();
  foreach ($custom as $c) foreach ($registry as $p) $roles['role:' . $c['id']][$p['permission_key']] = $explicit['role:' . $c['id']][$p['permission_key']] ?? false;
  respond(200, ['registry' => $registry, 'roles' => $roles, 'role_counts' => $counts, 'custom_roles' => $custom]);
}
if (preg_match('#^/api/superadmin/roles/(member|moderator|admin|role:\d+)/permissions$#', $path, $m) && $method === 'PUT') {
  $su = requireSuper(); $role = $m[1]; $perms = (array)($body['permissions'] ?? []);
  $valid = array_keys(permissionCatalog()); $up = db()->prepare('INSERT INTO role_permissions(role_name,permission_key,allowed,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE allowed=VALUES(allowed),updated_by=VALUES(updated_by)');
  $n = 0; foreach ($perms as $k => $v) { if (!in_array($k, $valid, true)) continue; $up->execute([$role, $k, $v ? 1 : 0, $su['id']]); $n++; }
  auditLog((int)$su['id'], 'permissions.role_update', 'role_permissions', ['role' => $role, 'count' => $n]);
  respond(200, ['message' => "Permissions du rôle « $role » enregistrées ($n)."]);
}
if ($path === '/api/superadmin/users' && $method === 'GET') {
  requireSuper(); $q = '%' . trim((string)($_GET['q'] ?? '')) . '%';
  $st = db()->prepare("SELECT u.id,u.name,u.email,u.role,u.status,u.custom_role_id,(SELECT name FROM custom_roles r WHERE r.id=u.custom_role_id) custom_role_name FROM users u WHERE u.status<>'deleted' AND (u.name LIKE ? OR u.email LIKE ?) ORDER BY FIELD(u.role,'super_admin','admin','moderator','member'), u.name LIMIT 40"); $st->execute([$q, $q]);
  respond(200, ['users' => $st->fetchAll()]);
}
if (preg_match('#^/api/superadmin/users/(\d+)/permissions$#', $path, $m) && $method === 'GET') {
  requireSuper(); $st = db()->prepare('SELECT id,name,email,role,status FROM users WHERE id=?'); $st->execute([(int)$m[1]]); $target = $st->fetch();
  if (!$target) respond(404, ['message' => 'Utilisateur introuvable.']);
  syncPermissionRegistry(); $own = [];
  foreach (db()->query('SELECT user_id,permission_key,allowed FROM user_permissions WHERE user_id=' . (int)$target['id'])->fetchAll() as $r) $own[$r['permission_key']] = (bool)$r['allowed'];
  $roleRows = []; $q2 = db()->prepare('SELECT permission_key,allowed FROM role_permissions WHERE role_name=?'); $q2->execute([$target['role']]);
  foreach ($q2->fetchAll() as $r) $roleRows[$r['permission_key']] = (bool)$r['allowed'];
  $out = [];
  foreach (permissionCatalog() as $k => [$module, $label, , $defaults]) {
    $base = $target['role'] === 'super_admin' ? true : ($roleRows[$k] ?? in_array($target['role'], explode(',', $defaults), true));
    $out[] = ['key' => $k, 'module' => $module, 'label' => $label, 'role_allowed' => $base, 'override' => array_key_exists($k, $own) ? $own[$k] : null,
      'effective' => $target['role'] === 'super_admin' ? true : ($own[$k] ?? $base)];
  }
  respond(200, ['user' => $target, 'permissions' => $out]);
}
if (preg_match('#^/api/superadmin/users/(\d+)/permissions$#', $path, $m) && $method === 'PUT') {
  $su = requireSuper(); $uid = (int)$m[1]; $over = (array)($body['overrides'] ?? []); $valid = array_keys(permissionCatalog());
  $tq = db()->prepare('SELECT role FROM users WHERE id=?'); $tq->execute([$uid]); $trole = $tq->fetchColumn();
  if (!$trole) respond(404, ['message' => 'Utilisateur introuvable.']);
  if ($trole === 'super_admin') respond(422, ['message' => 'Le super-administrateur dispose déjà de tous les droits.']);
  $up = db()->prepare('INSERT INTO user_permissions(user_id,permission_key,allowed,granted_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE allowed=VALUES(allowed),granted_by=VALUES(granted_by)');
  $del = db()->prepare('DELETE FROM user_permissions WHERE user_id=? AND permission_key=?'); $n = 0;
  foreach ($over as $k => $v) { if (!in_array($k, $valid, true)) continue; if ($v === null) $del->execute([$uid, $k]); else $up->execute([$uid, $k, $v ? 1 : 0, $su['id']]); $n++; }
  auditLog((int)$su['id'], 'permissions.user_update', 'user_permissions', ['user_id' => $uid, 'count' => $n]);
  notifyUser($uid, 'Vos droits d’accès ont été modifiés', 'Le super-administrateur a mis à jour vos permissions.', 'system');
  respond(200, ['message' => 'Permissions individuelles enregistrées.']);
}
if (preg_match('#^/api/superadmin/users/(\d+)/role$#', $path, $m) && $method === 'PATCH') {
  $su = requireSuper(); $uid = (int)$m[1]; $role = (string)($body['role'] ?? ''); $customId = null;
  if (str_starts_with($role, 'role:')) { $customId = (int)substr($role, 5); $cq = db()->prepare('SELECT COUNT(*) FROM custom_roles WHERE id=?'); $cq->execute([$customId]); if (!$cq->fetchColumn()) respond(422, ['message' => 'Rôle personnalisé introuvable.']); $role = 'member'; }
  if (!in_array($role, SYSTEM_ROLES, true)) respond(422, ['message' => 'Rôle invalide.']);
  if ($uid === (int)$su['id']) respond(422, ['message' => 'Vous ne pouvez pas modifier votre propre rôle.']);
  $tq = db()->prepare('SELECT role,name FROM users WHERE id=?'); $tq->execute([$uid]); $t = $tq->fetch(); if (!$t) respond(404, ['message' => 'Utilisateur introuvable.']);
  if ($t['role'] === 'super_admin' && $role !== 'super_admin' && (int)db()->query("SELECT COUNT(*) FROM users WHERE role='super_admin' AND status='active'")->fetchColumn() < 2)
    respond(422, ['message' => 'Impossible : il doit rester au moins un super-administrateur.']);
  db()->prepare('UPDATE users SET role=?, custom_role_id=? WHERE id=?')->execute([$role, $customId, $uid]);
  db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$uid]); // reconnexion pour appliquer l'espace correspondant
  auditLog((int)$su['id'], 'user.role_change', 'users', ['user_id' => $uid, 'from' => $t['role'], 'to' => $role]);
  notifyUser($uid, 'Votre rôle a changé', 'Nouveau rôle : ' . $role . '. Reconnectez-vous pour appliquer vos nouveaux accès.', 'system');
  respond(200, ['message' => "Rôle de {$t['name']} : $role."]);
}

/* ---------- Suppression de compte (corbeille 90 jours) ---------- */
if (preg_match('#^/api/admin/members/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $a = authenticatedUser(true); requirePerm($a, 'members.delete'); $uid = (int)$m[1];
  if ($uid === (int)$a['id']) respond(422, ['message' => 'Vous ne pouvez pas supprimer votre propre compte ici.']);
  $q = db()->prepare('SELECT id,name,role,status FROM users WHERE id=?'); $q->execute([$uid]); $t = $q->fetch();
  if (!$t || $t['status'] === 'deleted') respond(404, ['message' => 'Compte introuvable.']);
  $tt = memberTarget($uid); if (!$tt || !canManageUser($a, $tt)) respond(403, ['message' => 'Vous ne pouvez pas supprimer ce compte : son niveau est égal ou supérieur au vôtre.']);
  db()->prepare("UPDATE users SET status='deleted', deleted_at=NOW() WHERE id=?")->execute([$uid]);
  db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$uid]);
  trashUser($uid, $t['name'], $t['status'], (int)$a['id']); auditLog((int)$a['id'], 'user.delete', 'users', ['user_id' => $uid]);
  respond(200, ['message' => 'Compte placé dans la corbeille : restaurable pendant ' . TRASH_RETENTION_DAYS . ' jours par le super-administrateur.']);
}

/* ---------- Corbeille ---------- */
if ($path === '/api/superadmin/trash/bulk' && $method === 'POST') {
  $su = requireSuper(); $ids = array_map('intval', (array)($body['ids'] ?? [])); $act = (string)($body['action'] ?? ''); $ok = 0; $ko = 0;
  if (!in_array($act, ['restore', 'purge', 'restore_all', 'empty'], true)) respond(422, ['message' => 'Action invalide.']);
  if ($act === 'restore_all') $ids = array_map('intval', db()->query('SELECT id FROM trash_items WHERE restored_at IS NULL AND purge_at>=NOW()')->fetchAll(PDO::FETCH_COLUMN));
  if ($act === 'empty') { db()->exec('UPDATE trash_items SET purge_at=NOW() WHERE restored_at IS NULL'); $n = purgeExpiredTrash(); auditLog((int)$su['id'], 'trash.empty', 'trash_items', ['count' => $n]); respond(200, ['message' => "Corbeille vidée ($n élément(s) supprimé(s) définitivement)."]); }
  foreach ($ids as $id) { try { if (str_starts_with($act, 'restore')) { trashRestore($id, (int)$su['id']); $ok++; } else { db()->prepare('UPDATE trash_items SET purge_at=NOW() WHERE id=? AND restored_at IS NULL')->execute([$id]); $ok++; } } catch (Throwable $e) { $ko++; } }
  if ($act === 'purge') purgeExpiredTrash();
  respond(200, ['message' => ($act === 'purge' ? "$ok élément(s) supprimé(s) définitivement." : "$ok élément(s) restauré(s)") . ($ko ? " - $ko échec(s)." : '')]);
}
if ($path === '/api/superadmin/trash' && $method === 'GET') {
  requireSuper(); $type = trim((string)($_GET['type'] ?? '')); $term = '%' . trim((string)($_GET['q'] ?? '')) . '%';
  $sql = "SELECT t.id,t.entity_type,t.entity_id,t.label,t.deleted_at,t.purge_at,t.restored_at,u.name deleted_by_name,DATEDIFF(t.purge_at,NOW()) days_left FROM trash_items t LEFT JOIN users u ON u.id=t.deleted_by WHERE t.restored_at IS NULL AND t.purge_at>=NOW() AND t.label LIKE ?";
  $args = [$term]; if ($type !== '') { $sql .= ' AND t.entity_type=?'; $args[] = $type; }
  $st = db()->prepare($sql . ' ORDER BY t.deleted_at DESC LIMIT 300'); $st->execute($args);
  $types = db()->query("SELECT entity_type,COUNT(*) c FROM trash_items WHERE restored_at IS NULL AND purge_at>=NOW() GROUP BY entity_type")->fetchAll(PDO::FETCH_KEY_PAIR);
  respond(200, ['items' => $st->fetchAll(), 'types' => $types, 'retention_days' => TRASH_RETENTION_DAYS]);
}
if (preg_match('#^/api/superadmin/trash/(\d+)/restore$#', $path, $m) && $method === 'POST') {
  $su = requireSuper();
  try { $label = trashRestore((int)$m[1], (int)$su['id']); respond(200, ['message' => "« $label » a été restauré."]); }
  catch (RuntimeException $e) { respond(422, ['message' => $e->getMessage()]); }
  catch (PDOException $e) { respond(409, ['message' => 'Restauration impossible : un élément équivalent existe déjà ou une dépendance manque.']); }
}
if (preg_match('#^/api/superadmin/trash/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $su = requireSuper(); db()->prepare('UPDATE trash_items SET purge_at=NOW() WHERE id=? AND restored_at IS NULL')->execute([(int)$m[1]]); purgeExpiredTrash();
  auditLog((int)$su['id'], 'trash.purge', 'trash_items', ['id' => (int)$m[1]]); respond(200, ['message' => 'Élément supprimé définitivement.']);
}

/* ---------- Sauvegardes ---------- */
function validSchedule(array $b): array {
  $name = trim((string)($b['name'] ?? '')); $scope = (string)($b['scope'] ?? 'full'); $freq = (string)($b['frequency'] ?? 'daily'); $time = (string)($b['run_time'] ?? '02:00');
  $ret = (int)($b['retention_days'] ?? 90);
  if (mb_strlen($name) < 2 || mb_strlen($name) > 120) respond(422, ['message' => 'Donnez un nom à la planification (2 à 120 caractères).']);
  if (!in_array($scope, ['full', 'data'], true) || !in_array($freq, ['hourly', 'daily', 'weekly', 'monthly'], true)) respond(422, ['message' => 'Type ou fréquence invalide.']);
  if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) respond(422, ['message' => 'Heure invalide (format HH:MM).']);
  if ($ret < 7 || $ret > 365) respond(422, ['message' => 'La conservation doit être comprise entre 7 et 365 jours.']);
  $wd = $freq === 'weekly' ? (int)($b['weekday'] ?? 1) : null; $md = $freq === 'monthly' ? (int)($b['month_day'] ?? 1) : null;
  if ($wd !== null && ($wd < 0 || $wd > 6)) respond(422, ['message' => 'Jour de la semaine invalide.']);
  if ($md !== null && ($md < 1 || $md > 28)) respond(422, ['message' => 'Jour du mois invalide (1 à 28).']);
  return ['name' => $name, 'scope' => $scope, 'frequency' => $freq, 'run_time' => $time, 'weekday' => $wd, 'month_day' => $md, 'retention_days' => $ret, 'enabled' => (int)(bool)($b['enabled'] ?? true)];
}
if ($path === '/api/admin/backups' && $method === 'GET') {
  $a = authenticatedUser(true); requirePerm($a, 'backups.manage');
  $backups = db()->query('SELECT b.id,b.filename,b.kind,b.scope,b.status,b.size_bytes,b.tables_count,b.rows_count,b.note,b.error_message,b.created_at,b.expires_at,b.schedule_id,u.name created_by_name FROM backups b LEFT JOIN users u ON u.id=b.created_by ORDER BY b.id DESC LIMIT 200')->fetchAll();
  $schedules = db()->query('SELECT * FROM backup_schedules ORDER BY id')->fetchAll();
  $trash = (int)db()->query('SELECT COUNT(*) FROM trash_items WHERE restored_at IS NULL AND purge_at>=NOW()')->fetchColumn();
  respond(200, ['backups' => $backups, 'schedules' => $schedules, 'trash_count' => $trash, 'server_time' => date('Y-m-d H:i:s'), 'can_restore' => userCan($a, 'backups.restore'),
    'last_scheduler_check' => is_file(storageDir() . '/.scheduler') ? date('Y-m-d H:i:s', (int)filemtime(storageDir() . '/.scheduler')) : null]);
}
if ($path === '/api/admin/backups' && $method === 'POST') {
  $a = authenticatedUser(true); requirePerm($a, 'backups.manage'); $scope = (string)($body['scope'] ?? 'full');
  if (!in_array($scope, ['full', 'data'], true)) respond(422, ['message' => 'Type de sauvegarde invalide.']);
  try { $r = backupCreate('manual', $scope, (int)$a['id'], null, mb_substr(trim((string)($body['note'] ?? '')), 0, 250), 90); auditLog((int)$a['id'], 'backup.create', 'backups', ['id' => $r['id']]);
    respond(201, ['message' => "Sauvegarde créée : {$r['tables']} tables, {$r['rows']} lignes.", 'backup' => $r]); }
  catch (Throwable $e) { respond(500, ['message' => 'Sauvegarde impossible : ' . $e->getMessage()]); }
}
if (preg_match('#^/api/admin/backups/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $a = authenticatedUser(true); requirePerm($a, 'backups.manage');
  $q = db()->prepare('SELECT * FROM backups WHERE id=?'); $q->execute([(int)$m[1]]); $b = $q->fetch(); if (!$b) respond(404, ['message' => 'Sauvegarde introuvable.']);
  @unlink(storageDir('backups') . '/' . basename((string)$b['filename'])); db()->prepare('DELETE FROM backups WHERE id=?')->execute([$b['id']]);
  auditLog((int)$a['id'], 'backup.delete', 'backups', ['id' => (int)$b['id']]); respond(200, ['message' => 'Sauvegarde supprimée.']);
}
if (preg_match('#^/api/admin/backups/(\d+)/download$#', $path, $m) && $method === 'GET') {
  $a = authenticatedUser(true); requirePerm($a, 'backups.restore');
  $q = db()->prepare('SELECT * FROM backups WHERE id=?'); $q->execute([(int)$m[1]]); $b = $q->fetch(); if (!$b) respond(404, ['message' => 'Sauvegarde introuvable.']);
  try { $f = backupFile($b); } catch (RuntimeException $e) { respond(404, ['message' => $e->getMessage()]); }
  $fmt = (string)($_GET['format'] ?? 'gz'); if (!in_array($fmt, ['gz', 'sql', 'json', 'csv'], true)) respond(422, ['message' => 'Format inconnu (gz, sql, json, csv).']);
  auditLog((int)$a['id'], 'backup.download', 'backups', ['id' => (int)$b['id'], 'format' => $fmt]);
  backupExport($b, $fmt);
}
if ($path === '/api/admin/backup-schedules' && $method === 'POST') {
  $a = authenticatedUser(true); requirePerm($a, 'backups.manage'); $s = validSchedule($body); $s['next_run_at'] = $s['enabled'] ? computeNextRun($s) : null;
  db()->prepare('INSERT INTO backup_schedules(name,scope,frequency,run_time,weekday,month_day,retention_days,enabled,next_run_at,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)')
    ->execute([$s['name'], $s['scope'], $s['frequency'], $s['run_time'], $s['weekday'], $s['month_day'], $s['retention_days'], $s['enabled'], $s['next_run_at'], $a['id']]);
  auditLog((int)$a['id'], 'backup.schedule_create', 'backup_schedules', ['name' => $s['name']]);
  respond(201, ['message' => 'Planification créée. Prochaine exécution : ' . ($s['next_run_at'] ?? 'désactivée') . '.']);
}
if (preg_match('#^/api/admin/backup-schedules/(\d+)$#', $path, $m) && in_array($method, ['PATCH', 'DELETE'], true)) {
  $a = authenticatedUser(true); requirePerm($a, 'backups.manage'); $id = (int)$m[1];
  if ($method === 'DELETE') { db()->prepare('DELETE FROM backup_schedules WHERE id=?')->execute([$id]); auditLog((int)$a['id'], 'backup.schedule_delete', 'backup_schedules', ['id' => $id]); respond(200, ['message' => 'Planification supprimée.']); }
  $s = validSchedule($body); $s['next_run_at'] = $s['enabled'] ? computeNextRun($s) : null;
  db()->prepare('UPDATE backup_schedules SET name=?,scope=?,frequency=?,run_time=?,weekday=?,month_day=?,retention_days=?,enabled=?,next_run_at=? WHERE id=?')
    ->execute([$s['name'], $s['scope'], $s['frequency'], $s['run_time'], $s['weekday'], $s['month_day'], $s['retention_days'], $s['enabled'], $s['next_run_at'], $id]);
  auditLog((int)$a['id'], 'backup.schedule_update', 'backup_schedules', ['id' => $id]);
  respond(200, ['message' => 'Planification mise à jour. Prochaine exécution : ' . ($s['next_run_at'] ?? 'désactivée') . '.']);
}
if (preg_match('#^/api/admin/backup-schedules/(\d+)/run$#', $path, $m) && $method === 'POST') {
  $a = authenticatedUser(true); requirePerm($a, 'backups.manage');
  $q = db()->prepare('SELECT * FROM backup_schedules WHERE id=?'); $q->execute([(int)$m[1]]); $s = $q->fetch(); if (!$s) respond(404, ['message' => 'Planification introuvable.']);
  try { $r = backupCreate('auto', $s['scope'], (int)$a['id'], (int)$s['id'], 'Exécution manuelle de « ' . $s['name'] . ' »', (int)$s['retention_days']);
    db()->prepare('UPDATE backup_schedules SET last_run_at=NOW(), last_status=\'ok\' WHERE id=?')->execute([$s['id']]); respond(200, ['message' => "Sauvegarde exécutée ({$r['rows']} lignes).", 'backup' => $r]); }
  catch (Throwable $e) { respond(500, ['message' => 'Sauvegarde impossible : ' . $e->getMessage()]); }
}
if (preg_match('#^/api/superadmin/backups/(\d+)/tables$#', $path, $m) && $method === 'GET') {
  $su = requireSuper(); $q = db()->prepare('SELECT * FROM backups WHERE id=?'); $q->execute([(int)$m[1]]); $b = $q->fetch(); if (!$b) respond(404, ['message' => 'Sauvegarde introuvable.']);
  try { respond(200, ['tables' => backupInspect($b), 'scope' => $b['scope']]); } catch (RuntimeException $e) { respond(404, ['message' => $e->getMessage()]); }
}
if (preg_match('#^/api/superadmin/backups/(\d+)/restore$#', $path, $m) && $method === 'POST') {
  $su = requireSuper(); $q = db()->prepare('SELECT * FROM backups WHERE id=?'); $q->execute([(int)$m[1]]); $b = $q->fetch(); if (!$b || $b['status'] !== 'ok') respond(404, ['message' => 'Sauvegarde introuvable.']);
  $mode = (string)($body['mode'] ?? 'missing'); $tables = array_values(array_filter((array)($body['tables'] ?? []), fn($t) => is_string($t) && preg_match('/^[A-Za-z0-9_]+$/', $t))); $dry = (bool)($body['dry_run'] ?? false);
  if (!in_array($mode, ['missing', 'replace', 'full'], true)) respond(422, ['message' => 'Mode de restauration invalide.']);
  if ($mode !== 'missing' && !$dry && trim((string)($body['confirm'] ?? '')) !== 'RESTAURER') respond(422, ['message' => 'Tapez RESTAURER pour confirmer cette opération qui remplace des données.']);
  if ($mode === 'replace' && !$tables) respond(422, ['message' => 'Sélectionnez au moins une table.']);
  if ($mode === 'full' && $dry) respond(422, ['message' => 'La simulation n’est pas disponible pour une restauration complète.']);
  try { $r = backupRestore($b, $mode, $tables, $dry, (int)$su['id']);
    $ins = array_sum(array_column($r['stats'], 'inserted'));
    respond(200, ['message' => $dry ? "Simulation : $ins ligne(s) seraient restaurées." : "Restauration terminée : $ins ligne(s) écrites. Une sauvegarde de sécurité a été créée avant l’opération.", 'result' => $r]); }
  catch (Throwable $e) { respond(500, ['message' => 'Restauration impossible : ' . $e->getMessage()]); }
}
