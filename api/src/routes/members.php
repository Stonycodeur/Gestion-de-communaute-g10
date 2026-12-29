<?php
declare(strict_types=1);
/**
 * Gestion complète des membres (création, modification, statut, suppression) avec hiérarchie des rôles :
 * un administrateur ne voit ni ne gère les super-administrateurs ni les rôles de même niveau ou supérieurs ; le super-administrateur gère tout, sauf la suppression de son propre compte.
 */
const MEMBER_STATUSES = ['pending', 'active', 'suspended', 'inactive', 'deleted'];
function memberTarget(int $id): ?array {
  $q = db()->prepare('SELECT u.id,u.name,u.email,u.role,u.status,u.custom_role_id,cr.admin_space,cr.name custom_role_name FROM users u LEFT JOIN custom_roles cr ON cr.id=u.custom_role_id WHERE u.id=?'); $q->execute([$id]); return $q->fetch() ?: null;
}
function memberGuard(array $actor, int $id, bool $allowSelf = false): array {
  $t = memberTarget($id); if (!$t) respond(404, ['message' => 'Compte introuvable.']);
  if ((int)$t['id'] === (int)$actor['id']) { if (!$allowSelf) respond(422, ['message' => 'Utilisez « Paramètres » pour gérer votre propre compte.']); return $t; }
  if (!canManageUser($actor, $t)) respond(403, ['message' => 'Vous ne pouvez pas gérer ce compte : son niveau est égal ou supérieur au vôtre.']);
  return $t;
}
function assignableRoles(array $actor): array {
  $roles = [['value' => 'member', 'label' => 'Membre', 'rank' => 1], ['value' => 'moderator', 'label' => 'Modérateur', 'rank' => 2], ['value' => 'admin', 'label' => 'Administrateur', 'rank' => 3], ['value' => 'super_admin', 'label' => 'Super-administrateur', 'rank' => 4]];
  foreach (db()->query('SELECT id,name,admin_space FROM custom_roles ORDER BY name')->fetchAll() as $c) $roles[] = ['value' => 'role:' . $c['id'], 'label' => $c['name'] . ' (personnalisé)', 'rank' => roleRankOf('member', (bool)$c['admin_space'])];
  $my = ($actor['role'] ?? '') === 'super_admin' ? 99 : userRank($actor); return array_values(array_filter($roles, fn($r) => ($actor['role'] ?? '') === 'super_admin' || $r['rank'] < $my));
}
function memberRoleFields(array $actor, string $role): array {
  $ok = array_column(assignableRoles($actor), 'value'); if (!in_array($role, $ok, true)) respond(403, ['message' => 'Vous ne pouvez pas attribuer ce rôle.']);
  return str_starts_with($role, 'role:') ? ['member', (int)substr($role, 5)] : [$role, null];
}
function memberPasswordOk(string $p): bool { return strlen($p) >= 12 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p); }
function randomPassword(): string { $a = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ'; $d = '23456789'; $p = ''; for ($i = 0; $i < 11; $i++) $p .= $a[random_int(0, strlen($a) - 1)]; return $p . $d[random_int(0, 7)] . $d[random_int(0, 7)] . $d[random_int(0, 7)]; }

if ($path === '/api/admin/members' && $method === 'GET') {
  $a = authenticatedUser(true); requirePerm($a, 'members.view'); $term = '%' . trim((string)($_GET['search'] ?? '')) . '%'; $st = (string)($_GET['status'] ?? ''); $super = $a['role'] === 'super_admin'; $my = userRank($a);
  $rank = "CASE u.role WHEN 'super_admin' THEN 4 WHEN 'admin' THEN 3 WHEN 'moderator' THEN 2 ELSE IF(IFNULL(cr.admin_space,0)=1,2,1) END";
  $vis = $super ? '1=1' : "($rank < $my OR u.id=" . (int)$a['id'] . ')'; $where = "$vis AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)"; $args = [$term, $term, $term];
  if (in_array($st, MEMBER_STATUSES, true)) { $where .= ' AND u.status=?'; $args[] = $st; }
  $q = db()->prepare("SELECT u.id,u.name,u.email,u.phone,u.role,u.status,u.custom_role_id,cr.name custom_role_name,u.created_at,u.last_login_at,u.muted_until,p.country_code,p.city,v.status verification_status,$rank AS rank_value FROM users u LEFT JOIN custom_roles cr ON cr.id=u.custom_role_id LEFT JOIN user_profiles p ON p.user_id=u.id LEFT JOIN member_verifications v ON v.user_id=u.id AND v.id=(SELECT MAX(id) FROM member_verifications WHERE user_id=u.id) WHERE $where ORDER BY u.id DESC LIMIT 500"); $q->execute($args); $rows = $q->fetchAll();
  foreach ($rows as &$r) { $r['is_self'] = (int)$r['id'] === (int)$a['id']; $r['can_manage'] = !$r['is_self'] && ($super || (int)$r['rank_value'] < $my); $r['role_label'] = $r['custom_role_name'] ?: $r['role']; unset($r['rank_value']); }
  $stats = ['pending' => 0, 'active' => 0, 'suspended' => 0, 'inactive' => 0, 'deleted' => 0];
  foreach (db()->query("SELECT u.status,COUNT(*) c FROM users u LEFT JOIN custom_roles cr ON cr.id=u.custom_role_id WHERE $vis GROUP BY u.status")->fetchAll() as $s) $stats[$s['status']] = (int)$s['c'];
  respond(200, ['members' => $rows, 'stats' => $stats, 'roles' => assignableRoles($a), 'me' => (int)$a['id']]);
}
if ($path === '/api/admin/members' && $method === 'POST') {
  $a = authenticatedUser(true); requirePerm($a, 'members.add');
  $name = trim((string)($body['name'] ?? '')); $email = strtolower(trim((string)($body['email'] ?? ''))); $phone = trim((string)($body['phone'] ?? '')); $cc = strtoupper(trim((string)($body['country_code'] ?? ''))); $pw = (string)($body['password'] ?? ''); $status = (string)($body['status'] ?? 'active');
  if (mb_strlen($name) < 2 || mb_strlen($name) > 120) respond(422, ['message' => 'Le nom doit contenir de 2 à 120 caractères.']); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(422, ['message' => 'Adresse e-mail invalide.']);
  if (!in_array($status, ['pending', 'active', 'suspended', 'inactive'], true)) respond(422, ['message' => 'Statut invalide.']); [$role, $custom] = memberRoleFields($a, (string)($body['role'] ?? 'member'));
  $gen = $pw === ''; if ($gen) $pw = randomPassword(); elseif (!memberPasswordOk($pw)) respond(422, ['message' => 'Mot de passe : 12 caractères minimum, avec au moins une lettre et un chiffre.']);
  $calling = ''; if ($cc !== '') { $q = db()->prepare('SELECT calling_code FROM countries WHERE iso_code=?'); $q->execute([$cc]); $calling = (string)$q->fetchColumn(); if (!$calling) respond(422, ['message' => 'Pays inconnu.']); }
  $digits = preg_replace('/[^0-9 ()-]/', '', $phone); $full = $digits !== '' ? trim(($calling ? $calling . ' ' : '') . $digits) : null;
  try { db()->prepare('INSERT INTO users(name,email,phone,phone_country_code,password_hash,role,custom_role_id,status,email_verified_at) VALUES(?,?,?,?,?,?,?,?,NOW())')->execute([$name, $email, $full, $cc ?: null, password_hash($pw, PASSWORD_DEFAULT), $role, $custom, $status]); }
  catch (PDOException $e) { respond(409, ['message' => 'Cette adresse e-mail est déjà utilisée.']); }
  $id = (int)db()->lastInsertId(); db()->prepare('INSERT INTO user_profiles(user_id,country_code,phone_country_code,calling_code) VALUES(?,?,?,?)')->execute([$id, $cc ?: null, $cc ?: null, $calling ?: null]);
  auditLog((int)$a['id'], 'member.create', 'users', ['id' => $id, 'role' => $role]);
  $mailed = false; if (!empty($body['send_welcome'])) $mailed = mailWelcome($email, $name, $pw, $gen);
  respond(201, ['id' => $id, 'message' => 'Compte créé' . ($mailed ? ' et e-mail de bienvenue envoyé.' : '.'), 'generated_password' => $gen && !$mailed ? $pw : null]);
}
if (preg_match('#^/api/admin/members/(\d+)$#', $path, $m) && $method === 'PUT') {
  $a = authenticatedUser(true); requirePerm($a, 'members.edit'); $id = (int)$m[1]; $t = memberGuard($a, $id);
  $name = trim((string)($body['name'] ?? $t['name'])); $email = strtolower(trim((string)($body['email'] ?? $t['email']))); $phone = trim((string)($body['phone'] ?? '')); $cc = strtoupper(trim((string)($body['country_code'] ?? '')));
  if (mb_strlen($name) < 2 || mb_strlen($name) > 120) respond(422, ['message' => 'Le nom doit contenir de 2 à 120 caractères.']); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(422, ['message' => 'Adresse e-mail invalide.']);
  [$role, $custom] = isset($body['role']) ? memberRoleFields($a, (string)$body['role']) : [$t['role'], $t['custom_role_id']];
  $calling = ''; if ($cc !== '') { $q = db()->prepare('SELECT calling_code FROM countries WHERE iso_code=?'); $q->execute([$cc]); $calling = (string)$q->fetchColumn(); }
  $digits = preg_replace('/[^0-9 ()-]/', '', $phone); $full = $digits !== '' ? trim(($calling ? $calling . ' ' : '') . $digits) : null;
  try { db()->prepare('UPDATE users SET name=?,email=?,phone=?,phone_country_code=?,role=?,custom_role_id=? WHERE id=?')->execute([$name, $email, $full, $cc ?: null, $role, $custom, $id]); } catch (PDOException $e) { respond(409, ['message' => 'Cette adresse e-mail est déjà utilisée.']); }
  db()->prepare('INSERT INTO user_profiles(user_id,country_code,phone_country_code,calling_code) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE country_code=VALUES(country_code),phone_country_code=VALUES(phone_country_code),calling_code=VALUES(calling_code)')->execute([$id, $cc ?: null, $cc ?: null, $calling ?: null]);
  if ($role !== $t['role'] || $custom !== ($t['custom_role_id'] === null ? null : (int)$t['custom_role_id'])) { db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$id]); notifyUser($id, 'Votre rôle a changé', 'Reconnectez-vous pour appliquer vos nouveaux accès.', 'system'); }
  auditLog((int)$a['id'], 'member.update', 'users', ['id' => $id]); respond(200, ['message' => 'Compte mis à jour.']);
}
if (preg_match('#^/api/admin/members/(\d+)$#', $path, $m) && $method === 'PATCH') {
  $a = authenticatedUser(true); requirePerm($a, 'members.suspend'); $id = (int)$m[1]; $t = memberGuard($a, $id); $st = (string)($body['status'] ?? '');
  if (!in_array($st, MEMBER_STATUSES, true)) respond(422, ['message' => 'Statut invalide.']);
  if ($st === 'deleted') respond(422, ['message' => 'Utilisez la suppression pour envoyer un compte à la corbeille.']);
  db()->prepare('UPDATE users SET status=?, deleted_at=NULL WHERE id=?')->execute([$st, $id]);
  if (in_array($st, ['suspended', 'inactive'], true)) db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$id]);
  $label = ['pending' => 'en attente', 'active' => 'activé', 'suspended' => 'suspendu', 'inactive' => 'désactivé'][$st]; notifyUser($id, 'Statut de votre compte : ' . $label, '', 'system'); auditLog((int)$a['id'], 'member.status', 'users', ['id' => $id, 'status' => $st]);
  if ($st === 'active' && $t['status'] === 'pending') mailAccountApproved((string)$t['email'], (string)$t['name']);
  respond(200, ['message' => $t['name'] . ' : compte ' . $label . '.']);
}
if (preg_match('#^/api/admin/members/(\d+)/reset-password$#', $path, $m) && $method === 'POST') {
  $a = authenticatedUser(true); requirePerm($a, 'members.edit'); $id = (int)$m[1]; $t = memberGuard($a, $id); $pw = randomPassword();
  db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]); db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$id]); auditLog((int)$a['id'], 'member.reset_password', 'users', ['id' => $id]);
  $mailed = mailWelcome((string)$t['email'], (string)$t['name'], $pw, true, true); respond(200, ['message' => $mailed ? 'Nouveau mot de passe envoyé par e-mail.' : 'Nouveau mot de passe généré.', 'generated_password' => $mailed ? null : $pw]);
}
/* ---------- Mon compte (chaque utilisateur gère son propre compte) ---------- */
if ($path === '/api/me/account' && $method === 'GET') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT u.id,u.name,u.email,u.phone,u.phone_country_code,u.role,u.created_at,p.country_code,p.calling_code FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?'); $q->execute([$u['id']]); $r = $q->fetch();
  $calling = (string)($r['calling_code'] ?? ''); $nat = trim(preg_replace('/^' . preg_quote($calling, '/') . '\s*/', '', (string)$r['phone'])); respond(200, ['account' => $r + ['national_phone' => $nat], 'can_delete' => $u['role'] !== 'super_admin']);
}
if ($path === '/api/me/account' && $method === 'PUT') {
  $u = authenticatedUser(); $name = trim((string)($body['name'] ?? '')); $email = strtolower(trim((string)($body['email'] ?? ''))); $cc = strtoupper(trim((string)($body['country_code'] ?? ''))); $digits = preg_replace('/[^0-9 ()-]/', '', (string)($body['phone'] ?? ''));
  $q = db()->prepare('SELECT email,password_hash FROM users WHERE id=?'); $q->execute([$u['id']]); $cur = $q->fetch();
  if (mb_strlen($name) < 2 || mb_strlen($name) > 120) respond(422, ['message' => 'Le nom doit contenir de 2 à 120 caractères.']); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(422, ['message' => 'Adresse e-mail invalide.']);
  if ($email !== strtolower((string)$cur['email']) && !password_verify((string)($body['current_password'] ?? ''), (string)$cur['password_hash'])) respond(403, ['message' => 'Saisissez votre mot de passe actuel pour changer d’adresse e-mail.']);
  $calling = ''; if ($cc !== '') { $c = db()->prepare('SELECT calling_code FROM countries WHERE iso_code=?'); $c->execute([$cc]); $calling = (string)$c->fetchColumn(); } $full = $digits !== '' ? trim(($calling ? $calling . ' ' : '') . $digits) : null;
  try { db()->prepare('UPDATE users SET name=?,email=?,phone=?,phone_country_code=? WHERE id=?')->execute([$name, $email, $full, $cc ?: null, $u['id']]); } catch (PDOException $e) { respond(409, ['message' => 'Cette adresse e-mail est déjà utilisée.']); }
  db()->prepare('INSERT INTO user_profiles(user_id,country_code,phone_country_code,calling_code) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE country_code=VALUES(country_code),phone_country_code=VALUES(phone_country_code),calling_code=VALUES(calling_code)')->execute([$u['id'], $cc ?: null, $cc ?: null, $calling ?: null]);
  auditLog((int)$u['id'], 'account.update', 'users', []); respond(200, ['message' => 'Votre compte a été mis à jour.']);
}
if ($path === '/api/me/account' && $method === 'DELETE') {
  $u = authenticatedUser(); if ($u['role'] === 'super_admin') respond(403, ['message' => 'Le super-administrateur ne peut pas supprimer son propre compte.']);
  $q = db()->prepare('SELECT password_hash,status FROM users WHERE id=?'); $q->execute([$u['id']]); $r = $q->fetch(); if (!password_verify((string)($body['password'] ?? ''), (string)$r['password_hash'])) respond(403, ['message' => 'Mot de passe incorrect.']);
  db()->prepare("UPDATE users SET status='deleted', deleted_at=NOW() WHERE id=?")->execute([$u['id']]); db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$u['id']]); trashUser((int)$u['id'], (string)$u['name'], (string)$r['status'], (int)$u['id']); auditLog((int)$u['id'], 'account.self_delete', 'users', []);
  respond(200, ['message' => 'Votre compte a été supprimé. Il peut être restauré par le super-administrateur pendant ' . TRASH_RETENTION_DAYS . ' jours.']);
}

/* ---------- Fiche détaillée et actions avancées ---------- */
if (preg_match('#^/api/admin/members/(\d+)$#', $path, $m) && $method === 'GET') {
  $a = authenticatedUser(true); requirePerm($a, 'members.view'); $id = (int)$m[1]; $t = memberGuard($a, $id, true);
  $q = db()->prepare('SELECT u.id,u.name,u.email,u.phone,u.role,u.status,u.custom_role_id,cr.name custom_role_name,u.created_at,u.last_login_at,u.must_change_password,p.country_code,p.city,(SELECT COUNT(*) FROM user_sessions s WHERE s.user_id=u.id AND s.expires_at>NOW()) sessions_open FROM users u LEFT JOIN custom_roles cr ON cr.id=u.custom_role_id LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?'); $q->execute([$id]); $r = $q->fetch();
  $mfa = db()->query("SELECT setting_value FROM app_settings WHERE setting_key IN ('mfa_required','two_factor_enabled') AND setting_value='1' LIMIT 1")->fetchColumn();
  $r['mfa'] = (bool)$mfa; $r['can_manage'] = (int)$id !== (int)$a['id'] && canManageUser($a, $t); $r['is_self'] = (int)$id === (int)$a['id']; $r['can_impersonate'] = $a['role'] === 'super_admin' && !$r['is_self'] && $t['role'] !== 'super_admin' && $t['status'] === 'active';
  respond(200, ['member' => $r]);
}
if (preg_match('#^/api/admin/members/(\d+)/sessions$#', $path, $m) && $method === 'GET') {
  $a = authenticatedUser(true); requirePerm($a, 'members.view'); $id = (int)$m[1]; memberGuard($a, $id);
  $q = db()->prepare('SELECT created_at,expires_at,(expires_at>NOW()) active FROM user_sessions WHERE user_id=? ORDER BY id DESC LIMIT 30'); $q->execute([$id]); respond(200, ['sessions' => $q->fetchAll()]);
}
if (preg_match('#^/api/admin/members/(\d+)/(close-sessions|force-change|set-password|impersonate)$#', $path, $m) && $method === 'POST') {
  $a = authenticatedUser(true); $id = (int)$m[1]; $act = $m[2];
  if ($act === 'impersonate') { if ($a['role'] !== 'super_admin') respond(403, ['message' => 'Réservé au super-administrateur.']); }
  else requirePerm($a, 'members.edit');
  $t = memberGuard($a, $id);
  if ($act === 'close-sessions') { db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$id]); auditLog((int)$a['id'], 'member.close_sessions', 'users', ['id' => $id]); respond(200, ['message' => 'Toutes les sessions de ' . $t['name'] . ' ont été fermées.']); }
  if ($act === 'force-change') { db()->prepare('UPDATE users SET must_change_password=1 WHERE id=?')->execute([$id]); notifyUser($id, 'Changement de mot de passe demandé', 'Vous devrez choisir un nouveau mot de passe à votre prochaine connexion.', 'system'); auditLog((int)$a['id'], 'member.force_change', 'users', ['id' => $id]); respond(200, ['message' => $t['name'] . ' devra changer son mot de passe à la prochaine connexion.']); }
  if ($act === 'set-password') {
    $pw = (string)($body['password'] ?? ''); if (!memberPasswordOk($pw)) respond(422, ['message' => 'Mot de passe : 12 caractères minimum, avec au moins une lettre et un chiffre.']);
    db()->prepare('UPDATE users SET password_hash=?, must_change_password=? WHERE id=?')->execute([password_hash($pw, PASSWORD_DEFAULT), !empty($body['force_change']) ? 1 : 0, $id]); db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$id]);
    auditLog((int)$a['id'], 'member.set_password', 'users', ['id' => $id]); respond(200, ['message' => 'Mot de passe défini. Les sessions de ' . $t['name'] . ' ont été fermées.']);
  }
  if ($t['role'] === 'super_admin' || $t['status'] !== 'active') respond(403, ['message' => 'Prise de contrôle impossible pour ce compte.']);
  $token = bin2hex(random_bytes(32)); db()->prepare('INSERT INTO user_sessions(user_id,token_hash,expires_at,created_at) VALUES(?,?,DATE_ADD(NOW(), INTERVAL 2 HOUR),NOW())')->execute([$id, hash('sha256', $token)]);
  auditLog((int)$a['id'], 'member.impersonate', 'users', ['id' => $id]); $row = memberTarget($id); $adm = userAdminSpace($row);
  respond(200, ['token' => $token, 'user' => ['id' => $id, 'name' => $t['name'], 'email' => $t['email'], 'role' => $t['role'], 'admin_space' => $adm], 'message' => 'Vous agissez maintenant en tant que ' . $t['name'] . ' (2 heures maximum).']);
}
