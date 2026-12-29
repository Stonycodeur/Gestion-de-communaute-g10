<?php
declare(strict_types=1);
/**
 * Discussions : messages privés et groupes au fonctionnement proche de WhatsApp.
 * Rôles de groupe : « admin » (créateur + admins nommés) et « member ». Le super-administrateur garde la main globale
 * (permission groups.moderate : voir, geler, retirer un membre, supprimer - sans lire les messages s'il n'est pas membre).
 */
const CHAT_ICONS_MAX = 16;
const CHAT_MAX_MEMBERS = 500;
const CHAT_EDIT_WINDOW = 900;        // 15 min
const CHAT_DELETE_WINDOW = 172800;   // 48 h pour « supprimer pour tous »
const CHAT_FILE_TYPES = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'text/plain' => 'txt',
  'audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav'];
const CHAT_REACTIONS = ['like', 'love', 'laugh', 'wow', 'sad', 'thanks'];
function chatBlocked(int $a, int $b): array { $q = db()->prepare('SELECT blocker_id FROM user_blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?)'); $q->execute([$a, $b, $b, $a]); $r = $q->fetchAll(PDO::FETCH_COLUMN); return ['by_me' => in_array((string)$a, array_map('strval', $r), true), 'by_them' => in_array((string)$b, array_map('strval', $r), true)]; }
function chatOther(int $convId, int $uid): ?int { $q = db()->prepare('SELECT user_id FROM conversation_members WHERE conversation_id=? AND user_id<>? LIMIT 1'); $q->execute([$convId, $uid]); $v = $q->fetchColumn(); return $v === false ? null : (int)$v; }

function chatConv(int $id): ?array { $q = db()->prepare('SELECT * FROM conversations WHERE id=? AND deleted_at IS NULL'); $q->execute([$id]); return $q->fetch() ?: null; }
function chatMember(int $convId, int $uid): ?array { $q = db()->prepare('SELECT * FROM conversation_members WHERE conversation_id=? AND user_id=? AND left_at IS NULL'); $q->execute([$convId, $uid]); return $q->fetch() ?: null; }
function chatSystem(int $convId, int $actor, string $text): void {
  db()->prepare("INSERT INTO messages(conversation_id,sender_id,body,kind) VALUES(?,?,?,'system')")->execute([$convId, $actor, mb_substr($text, 0, 500)]);
  db()->prepare('UPDATE conversations SET updated_at=NOW() WHERE id=?')->execute([$convId]);
}
/** Charge conversation + droits de l'utilisateur ; 404 si inaccessible. $needMember : false autorise la lecture des infos aux modérateurs globaux. */
function chatAccess(array $u, int $id, bool $needMember = true): array {
  $c = chatConv($id); if (!$c) respond(404, ['message' => 'Discussion introuvable.']);
  $m = chatMember($id, (int)$u['id']); $mod = $c['type'] === 'group' && userCan($u, 'groups.moderate');
  if (!$m && ($needMember || !$mod)) respond(404, ['message' => 'Discussion introuvable.']);
  return ['c' => $c, 'm' => $m, 'isAdmin' => ($m && $m['role'] === 'admin') || $mod, 'isGroupAdmin' => (bool)($m && $m['role'] === 'admin'), 'mod' => $mod];
}
function chatNewInvite(): string { return rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '='); }
function chatSnippet(?string $b): string { $b = (string)$b; return mb_strlen($b) > 90 ? mb_substr($b, 0, 90) . '…' : $b; }
function chatUsersActive(array $ids): array {
  $ids = array_values(array_unique(array_map('intval', $ids))); if (!$ids) return [];
  $in = implode(',', array_fill(0, count($ids), '?')); $q = db()->prepare("SELECT id,name FROM users WHERE status='active' AND id IN ($in)"); $q->execute($ids); return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}

/* ---------- Annuaire pour ajouter des participants ---------- */
if ($path === '/api/chats/people' && $method === 'GET') {
  $u = authenticatedUser(); $term = '%' . trim((string)($_GET['q'] ?? '')) . '%';
  $q = db()->prepare("SELECT u.id,u.name,p.profession,p.city FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.status='active' AND u.id<>? AND (u.name LIKE ? OR u.email LIKE ?) ORDER BY u.name LIMIT 40");
  $q->execute([$u['id'], $term, $term]); respond(200, ['people' => $q->fetchAll()]);
}
if ($path === '/api/chats/unread' && $method === 'GET') {
  $u = authenticatedUser();
  $q = db()->prepare("SELECT COUNT(*) FROM messages m JOIN conversation_members cm ON cm.conversation_id=m.conversation_id AND cm.user_id=? AND cm.left_at IS NULL JOIN conversations c ON c.id=m.conversation_id AND c.deleted_at IS NULL WHERE m.sender_id<>? AND m.status='sent' AND m.kind<>'system' AND (cm.muted_until IS NULL OR cm.muted_until<NOW()) AND m.created_at>COALESCE(cm.last_read_at,'1970-01-01')");
  $q->execute([$u['id'], $u['id']]); respond(200, ['unread' => (int)$q->fetchColumn()]);
}

/* ---------- Liste ---------- */
if ($path === '/api/chats' && $method === 'GET') {
  $u = authenticatedUser(); $uid = (int)$u['id'];
  $q = db()->prepare("SELECT c.id,c.type,c.title,c.description,c.icon,c.color,c.only_admins_send,c.is_frozen,c.disappear_after,c.created_by,c.updated_at,
      cm.role my_role,cm.muted_until,cm.archived,cm.pinned,
      (SELECT COUNT(*) FROM conversation_members x WHERE x.conversation_id=c.id AND x.left_at IS NULL) member_count,
      (SELECT u2.name FROM conversation_members x JOIN users u2 ON u2.id=x.user_id WHERE x.conversation_id=c.id AND x.user_id<>? AND c.type='direct' LIMIT 1) direct_name,
      (SELECT x.user_id FROM conversation_members x WHERE x.conversation_id=c.id AND x.user_id<>? AND c.type='direct' LIMIT 1) direct_user_id,
      (SELECT m.id FROM messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_id,
      (SELECT COUNT(*) FROM messages m WHERE m.conversation_id=c.id AND m.sender_id<>? AND m.status='sent' AND m.kind<>'system' AND m.created_at>COALESCE(cm.last_read_at,'1970-01-01')) unread
    FROM conversations c JOIN conversation_members cm ON cm.conversation_id=c.id AND cm.user_id=? AND cm.left_at IS NULL WHERE c.deleted_at IS NULL ORDER BY cm.pinned DESC, c.updated_at DESC LIMIT 300");
  $q->execute([$uid, $uid, $uid, $uid]); $rows = $q->fetchAll();
  $lm = db()->prepare('SELECT m.id,m.body,m.status,m.kind,m.created_at,m.sender_id,u.name sender_name,m.attachment_name FROM messages m JOIN users u ON u.id=m.sender_id WHERE m.id=?');
  foreach ($rows as &$r) {
    $r['name'] = $r['type'] === 'direct' ? ($r['direct_name'] ?? 'Discussion') : $r['title'];
    $r['last'] = null; if ($r['last_id']) { $lm->execute([$r['last_id']]); $m = $lm->fetch();
      if ($m) $r['last'] = ['id' => (int)$m['id'], 'text' => $m['status'] === 'deleted' ? 'Message supprimé' : ($m['body'] !== '' && $m['body'] !== null ? chatSnippet($m['body']) : ($m['kind'] === 'audio' ? 'Message vocal' : 'Pièce jointe : ' . ($m['attachment_name'] ?? ''))), 'at' => $m['created_at'], 'sender_id' => (int)$m['sender_id'], 'sender_name' => $m['sender_name'], 'system' => $m['kind'] === 'system']; }
    $r['muted'] = $r['muted_until'] !== null && strtotime((string)$r['muted_until']) > time();
  }
  respond(200, ['chats' => $rows]);
}

/* ---------- Création ---------- */
if ($path === '/api/chats/direct' && $method === 'POST') {
  $u = authenticatedUser(); $uid = (int)$u['id']; $other = (int)($body['user_id'] ?? 0);
  if ($other < 1 || $other === $uid) respond(422, ['message' => 'Destinataire invalide.']);
  $tq = db()->prepare("SELECT id,name FROM users WHERE id=? AND status='active'"); $tq->execute([$other]); $t = $tq->fetch(); if (!$t) respond(404, ['message' => 'Membre introuvable.']);
  $bl = chatBlocked($uid, $other); if ($bl['by_me']) respond(403, ['message' => 'Vous avez bloqué ce contact. Débloquez-le pour lui écrire.']); if ($bl['by_them']) respond(403, ['message' => 'Ce contact n’est pas joignable.']);
  if ((userSettings($other)['privacy']['allow_dm'] ?? 'everyone') === 'nobody' && !userCan($u, 'groups.moderate')) respond(403, ['message' => $t['name'] . ' n’accepte pas les messages privés.']);
  $ex = db()->prepare("SELECT c.id FROM conversations c JOIN conversation_members a ON a.conversation_id=c.id AND a.user_id=? JOIN conversation_members b ON b.conversation_id=c.id AND b.user_id=? WHERE c.type='direct' AND c.deleted_at IS NULL LIMIT 1");
  $ex->execute([$uid, $other]); $id = (int)$ex->fetchColumn();
  if (!$id) {
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO conversations(type,title,created_by) VALUES('direct',NULL,?)")->execute([$uid]); $id = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO conversation_members(conversation_id,user_id,role) VALUES(?,?,\'member\')'); $ins->execute([$id, $uid]); $ins->execute([$id, $other]); $pdo->commit();
  } else db()->prepare('UPDATE conversation_members SET left_at=NULL WHERE conversation_id=? AND user_id IN (?,?)')->execute([$id, $uid, $other]);
  respond(200, ['id' => $id]);
}
if ($path === '/api/chats/group' && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'groups.create'); $uid = (int)$u['id'];
  $title = trim((string)($body['title'] ?? '')); $desc = trim((string)($body['description'] ?? '')); $icon = mb_substr(trim((string)($body['icon'] ?? '')), 0, CHAT_ICONS_MAX);
  $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($body['color'] ?? '')) ? $body['color'] : '#6366f1';
  if (mb_strlen($title) < 2 || mb_strlen($title) > 100) respond(422, ['message' => 'Le nom du groupe doit contenir de 2 à 100 caractères.']);
  if (mb_strlen($desc) > 500) respond(422, ['message' => 'La description est limitée à 500 caractères.']);
  $members = chatUsersActive((array)($body['member_ids'] ?? [])); unset($members[$uid]);
  if (count($members) + 1 > CHAT_MAX_MEMBERS) respond(422, ['message' => 'Un groupe est limité à ' . CHAT_MAX_MEMBERS . ' participants.']);
  $pdo = db(); $pdo->beginTransaction();
  $pdo->prepare("INSERT INTO conversations(type,title,description,icon,color,only_admins_send,only_admins_edit,members_can_add,invite_code,created_by) VALUES('group',?,?,?,?,?,?,?,?,?)")
    ->execute([$title, $desc ?: null, $icon ?: null, $color, (int)(bool)($body['only_admins_send'] ?? 0), (int)(bool)($body['only_admins_edit'] ?? 1), (int)(bool)($body['members_can_add'] ?? 0), chatNewInvite(), $uid]);
  $id = (int)$pdo->lastInsertId();
  $ins = $pdo->prepare('INSERT INTO conversation_members(conversation_id,user_id,role,added_by) VALUES(?,?,?,?)'); $ins->execute([$id, $uid, 'admin', $uid]);
  foreach ($members as $mid => $_) $ins->execute([$id, $mid, 'member', $uid]);
  chatSystem($id, $uid, $u['name'] . ' a créé le groupe « ' . $title . ' »');
  $pdo->commit(); notifyMany(array_keys($members), 'Nouveau groupe : ' . $title, $u['name'] . ' vous a ajouté(e) au groupe.', 'groups', '/{space}/groups?chat=' . $id);
  respond(201, ['id' => $id, 'message' => 'Groupe créé. Vous en êtes l’administrateur.']);
}

/* ---------- Blocage de contacts ---------- */
if ($path === '/api/chats/blocks' && $method === 'GET') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT u.id,u.name,b.created_at FROM user_blocks b JOIN users u ON u.id=b.blocked_id WHERE b.blocker_id=? ORDER BY b.created_at DESC'); $q->execute([$u['id']]); respond(200, ['blocked' => $q->fetchAll()]);
}
if ($path === '/api/chats/blocks' && $method === 'POST') {
  $u = authenticatedUser(); $t = (int)($body['user_id'] ?? 0); if ($t < 1 || $t === (int)$u['id']) respond(422, ['message' => 'Contact invalide.']);
  $q = db()->prepare("SELECT name,role FROM users WHERE id=?"); $q->execute([$t]); $x = $q->fetch(); if (!$x) respond(404, ['message' => 'Contact introuvable.']);
  if (in_array($x['role'], ['super_admin', 'admin'], true)) respond(403, ['message' => 'Les administrateurs de la communauté ne peuvent pas être bloqués.']);
  db()->prepare('INSERT IGNORE INTO user_blocks(blocker_id,blocked_id) VALUES(?,?)')->execute([$u['id'], $t]); respond(200, ['message' => $x['name'] . ' est bloqué(e). Vous ne recevrez plus de messages privés de sa part.']);
}
if (preg_match('#^/api/chats/blocks/(\\d+)$#', $path, $m) && $method === 'DELETE') { $u = authenticatedUser(); db()->prepare('DELETE FROM user_blocks WHERE blocker_id=? AND blocked_id=?')->execute([$u['id'], (int)$m[1]]); respond(200, ['message' => 'Contact débloqué.']); }

/* ---------- Invitation par lien ---------- */
if (preg_match('#^/api/chats/invite/([A-Za-z0-9_-]{8,24})$#', $path, $m) && $method === 'GET') {
  authenticatedUser(); $q = db()->prepare("SELECT c.id,c.title,c.description,c.icon,c.color,(SELECT COUNT(*) FROM conversation_members x WHERE x.conversation_id=c.id AND x.left_at IS NULL) member_count FROM conversations c WHERE c.invite_code=? AND c.type='group' AND c.deleted_at IS NULL"); $q->execute([$m[1]]);
  $c = $q->fetch(); if (!$c) respond(404, ['message' => 'Lien d’invitation invalide ou expiré.']); respond(200, ['group' => $c]);
}
if ($path === '/api/chats/join' && $method === 'POST') {
  $u = authenticatedUser(); $code = (string)($body['code'] ?? ''); $c = null;
  if (preg_match('/^[A-Za-z0-9_-]{8,24}$/', $code)) { $q = db()->prepare("SELECT * FROM conversations WHERE invite_code=? AND type='group' AND deleted_at IS NULL"); $q->execute([$code]); $c = $q->fetch(); }
  if (!$c) respond(404, ['message' => 'Lien d’invitation invalide ou expiré.']);
  if ((int)$c['is_frozen']) respond(423, ['message' => 'Ce groupe est actuellement verrouillé par l’administration.']);
  $n = (int)db()->query('SELECT COUNT(*) FROM conversation_members WHERE left_at IS NULL AND conversation_id=' . (int)$c['id'])->fetchColumn();
  if (!chatMember((int)$c['id'], (int)$u['id'])) {
    if ($n >= CHAT_MAX_MEMBERS) respond(409, ['message' => 'Ce groupe est complet.']);
    db()->prepare("INSERT INTO conversation_members(conversation_id,user_id,role) VALUES(?,?,'member') ON DUPLICATE KEY UPDATE left_at=NULL,role='member',joined_at=NOW()")->execute([$c['id'], $u['id']]);
    chatSystem((int)$c['id'], (int)$u['id'], $u['name'] . ' a rejoint via le lien d’invitation');
  }
  respond(200, ['id' => (int)$c['id']]);
}

/* ---------- Détail, réglages ---------- */
if (preg_match('#^/api/chats/(\d+)$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1], false); $c = $a['c'];
  $q = db()->prepare("SELECT u.id,u.name,cm.role,cm.joined_at,p.profession FROM conversation_members cm JOIN users u ON u.id=cm.user_id LEFT JOIN user_profiles p ON p.user_id=u.id WHERE cm.conversation_id=? AND cm.left_at IS NULL ORDER BY cm.role='admin' DESC, u.name");
  $q->execute([$c['id']]); $members = $q->fetchAll();
  $cn = db()->prepare('SELECT name FROM users WHERE id=?'); $cn->execute([$c['created_by']]);
  respond(200, ['chat' => ['id' => (int)$c['id'], 'type' => $c['type'], 'title' => $c['title'], 'description' => $c['description'], 'icon' => $c['icon'], 'color' => $c['color'],
    'only_admins_send' => (bool)$c['only_admins_send'], 'only_admins_edit' => (bool)$c['only_admins_edit'], 'members_can_add' => (bool)$c['members_can_add'], 'disappear_after' => $c['disappear_after'] !== null ? (int)$c['disappear_after'] : null,
    'is_frozen' => (bool)$c['is_frozen'], 'direct_user_id' => $c['type'] === 'direct' && $a['m'] ? chatOther((int)$c['id'], (int)$u['id']) : null, 'created_by' => (int)$c['created_by'], 'created_by_name' => $cn->fetchColumn(), 'created_at' => $c['created_at'], 'pinned_message_id' => $c['pinned_message_id'] ? (int)$c['pinned_message_id'] : null,
    'invite_code' => $a['isAdmin'] ? $c['invite_code'] : null],
    'members' => $members, 'me' => ['role' => $a['m']['role'] ?? null, 'is_member' => (bool)$a['m'], 'is_admin' => $a['isAdmin'], 'is_group_admin' => $a['isGroupAdmin'], 'is_moderator' => $a['mod'],
      'muted_until' => $a['m']['muted_until'] ?? null, 'archived' => (bool)($a['m']['archived'] ?? 0), 'pinned' => (bool)($a['m']['pinned'] ?? 0)]]);
}
if (preg_match('#^/api/chats/(\d+)$#', $path, $m) && $method === 'PATCH') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1], false); $c = $a['c']; if ($c['type'] !== 'group') respond(422, ['message' => 'Réservé aux groupes.']);
  $canInfo = $a['isAdmin'] || ($a['m'] && !(int)$c['only_admins_edit']); $set = []; $args = []; $sys = [];
  foreach (['title' => 100, 'description' => 500, 'icon' => CHAT_ICONS_MAX] as $f => $max) if (array_key_exists($f, $body)) {
    if (!$canInfo) respond(403, ['message' => 'Seuls les administrateurs peuvent modifier les informations du groupe.']);
    $v = trim((string)$body[$f]); if (mb_strlen($v) > $max || ($f === 'title' && mb_strlen($v) < 2)) respond(422, ['message' => "Valeur invalide pour « $f »."]);
    $set[] = "$f=?"; $args[] = $v === '' && $f !== 'title' ? null : $v; if ($f === 'title') $sys[] = $u['name'] . ' a renommé le groupe « ' . $v . ' »'; }
  if (array_key_exists('color', $body)) { if (!$canInfo || !preg_match('/^#[0-9a-fA-F]{6}$/', (string)$body['color'])) respond(403, ['message' => 'Couleur ou droit invalide.']); $set[] = 'color=?'; $args[] = $body['color']; }
  foreach (['only_admins_send', 'only_admins_edit', 'members_can_add'] as $f) if (array_key_exists($f, $body)) {
    if (!$a['isAdmin']) respond(403, ['message' => 'Réservé aux administrateurs du groupe.']); $set[] = "$f=?"; $args[] = (int)(bool)$body[$f];
    $sys[] = $u['name'] . ' a modifié les paramètres du groupe'; }
  if (array_key_exists('disappear_after', $body)) {
    if (!$a['isAdmin']) respond(403, ['message' => 'Réservé aux administrateurs du groupe.']); $v = $body['disappear_after'];
    if ($v !== null && !in_array((int)$v, [86400, 604800, 7776000], true)) respond(422, ['message' => 'Durée invalide (24 h, 7 jours ou 90 jours).']);
    $set[] = 'disappear_after=?'; $args[] = $v === null ? null : (int)$v; $sys[] = $v === null ? $u['name'] . ' a désactivé les messages éphémères' : $u['name'] . ' a activé les messages éphémères'; }
  if (array_key_exists('pinned_message_id', $body)) {
    if (!$a['isAdmin']) respond(403, ['message' => 'Réservé aux administrateurs du groupe.']); $pm = $body['pinned_message_id'];
    if ($pm !== null) { $q = db()->prepare("SELECT id FROM messages WHERE id=? AND conversation_id=? AND status='sent'"); $q->execute([(int)$pm, $c['id']]); if (!$q->fetch()) respond(422, ['message' => 'Message introuvable.']); }
    $set[] = 'pinned_message_id=?'; $args[] = $pm === null ? null : (int)$pm; }
  if (!$set) respond(422, ['message' => 'Aucune modification.']);
  $args[] = $c['id']; db()->prepare('UPDATE conversations SET ' . implode(',', $set) . ',updated_at=NOW() WHERE id=?')->execute($args);
  foreach (array_unique($sys) as $s) chatSystem((int)$c['id'], (int)$u['id'], $s);
  respond(200, ['message' => 'Groupe mis à jour.']);
}
if (preg_match('#^/api/chats/(\d+)/invite/reset$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1], false); if (!$a['isAdmin'] || $a['c']['type'] !== 'group') respond(403, ['message' => 'Réservé aux administrateurs.']);
  $code = chatNewInvite(); db()->prepare('UPDATE conversations SET invite_code=? WHERE id=?')->execute([$code, $a['c']['id']]); respond(200, ['invite_code' => $code, 'message' => 'Nouveau lien généré : l’ancien ne fonctionne plus.']);
}

/* ---------- Membres ---------- */
if (preg_match('#^/api/chats/(\d+)/members$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1], false); $c = $a['c'];
  if ($c['type'] !== 'group') respond(422, ['message' => 'Réservé aux groupes.']);
  if (!$a['isAdmin'] && !($a['m'] && (int)$c['members_can_add'])) respond(403, ['message' => 'Seuls les administrateurs peuvent ajouter des participants.']);
  if ((int)$c['is_frozen'] && !$a['mod']) respond(423, ['message' => 'Ce groupe est verrouillé.']);
  $users = chatUsersActive((array)($body['user_ids'] ?? [])); if (!$users) respond(422, ['message' => 'Aucun membre valide sélectionné.']);
  $n = (int)db()->query('SELECT COUNT(*) FROM conversation_members WHERE left_at IS NULL AND conversation_id=' . (int)$c['id'])->fetchColumn();
  if ($n + count($users) > CHAT_MAX_MEMBERS) respond(422, ['message' => 'Limite de ' . CHAT_MAX_MEMBERS . ' participants dépassée.']);
  $ins = db()->prepare("INSERT INTO conversation_members(conversation_id,user_id,role,added_by) VALUES(?,?,'member',?) ON DUPLICATE KEY UPDATE left_at=NULL,role='member',added_by=VALUES(added_by),joined_at=NOW()"); $added = [];
  foreach ($users as $id => $name) { if (chatMember((int)$c['id'], (int)$id)) continue; $ins->execute([$c['id'], $id, $u['id']]); $added[] = $name; notifyUser((int)$id, 'Ajouté(e) au groupe « ' . $c['title'] . ' »', $u['name'] . ' vous a ajouté(e).', 'groups', '/{space}/groups?chat=' . (int)$c['id']); }
  if ($added) chatSystem((int)$c['id'], (int)$u['id'], $u['name'] . ' a ajouté ' . implode(', ', $added));
  respond(200, ['message' => count($added) . ' participant(s) ajouté(s).']);
}
if (preg_match('#^/api/chats/(\d+)/members/(\d+)$#', $path, $m) && in_array($method, ['DELETE', 'PATCH'], true)) {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1], false); $c = $a['c']; $target = (int)$m[2]; $self = $target === (int)$u['id'];
  if ($c['type'] !== 'group') respond(422, ['message' => 'Réservé aux groupes.']);
  $tm = chatMember((int)$c['id'], $target); if (!$tm) respond(404, ['message' => 'Participant introuvable.']);
  $tn = db()->prepare('SELECT name FROM users WHERE id=?'); $tn->execute([$target]); $tname = (string)$tn->fetchColumn();
  $isCreator = (int)$c['created_by'] === $target;
  if ($method === 'PATCH') {
    if (!$a['isAdmin']) respond(403, ['message' => 'Réservé aux administrateurs.']); $role = (string)($body['role'] ?? '');
    if (!in_array($role, ['admin', 'member'], true)) respond(422, ['message' => 'Rôle invalide.']);
    if ($isCreator && $role !== 'admin' && !$a['mod'] && !$self) respond(403, ['message' => 'Le créateur du groupe ne peut pas être rétrogradé par un autre administrateur.']);
    db()->prepare('UPDATE conversation_members SET role=? WHERE conversation_id=? AND user_id=?')->execute([$role, $c['id'], $target]);
    chatSystem((int)$c['id'], (int)$u['id'], $role === 'admin' ? "$tname est maintenant administrateur" : "$tname n’est plus administrateur");
    if ($role === 'admin') notifyUser($target, 'Vous êtes administrateur de « ' . $c['title'] . ' »', '', 'groups');
    respond(200, ['message' => $role === 'admin' ? "$tname est administrateur." : "$tname est redevenu membre."]);
  }
  if (!$self) {
    if (!$a['isAdmin']) respond(403, ['message' => 'Seuls les administrateurs peuvent retirer un participant.']);
    if ($isCreator && !$a['mod']) respond(403, ['message' => 'Le créateur du groupe ne peut pas être retiré.']);
    db()->prepare('UPDATE conversation_members SET left_at=NOW() WHERE conversation_id=? AND user_id=?')->execute([$c['id'], $target]);
    chatSystem((int)$c['id'], (int)$u['id'], $u['name'] . ' a retiré ' . $tname); notifyUser($target, 'Retiré du groupe « ' . $c['title'] . ' »', '', 'groups');
    respond(200, ['message' => "$tname a été retiré du groupe."]);
  }
}
if (preg_match('#^/api/chats/(\d+)/leave$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $c = $a['c']; $uid = (int)$u['id'];
  db()->prepare('UPDATE conversation_members SET left_at=NOW(),pinned=0 WHERE conversation_id=? AND user_id=?')->execute([$c['id'], $uid]);
  if ($c['type'] === 'group') {
    chatSystem((int)$c['id'], $uid, $u['name'] . ' a quitté le groupe');
    $rest = db()->prepare("SELECT user_id,role FROM conversation_members WHERE conversation_id=? AND left_at IS NULL ORDER BY role='admin' DESC, joined_at LIMIT 1"); $rest->execute([$c['id']]); $first = $rest->fetch();
    if (!$first) { db()->prepare('UPDATE conversations SET deleted_at=NOW() WHERE id=?')->execute([$c['id']]); }
    elseif ($first['role'] !== 'admin') { db()->prepare("UPDATE conversation_members SET role='admin' WHERE conversation_id=? AND user_id=?")->execute([$c['id'], $first['user_id']]); notifyUser((int)$first['user_id'], 'Vous êtes administrateur de « ' . $c['title'] . ' »', 'L’administrateur précédent a quitté le groupe.', 'groups'); }
  }
  respond(200, ['message' => 'Vous avez quitté la discussion.']);
}
if (preg_match('#^/api/chats/(\d+)/prefs$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $set = []; $args = [];
  if (array_key_exists('mute', $body)) { $map = ['8h' => '+8 hours', '1w' => '+1 week', 'always' => '+100 years']; $v = $body['mute'];
    if ($v !== null && !isset($map[$v])) respond(422, ['message' => 'Durée de silence invalide.']); $set[] = 'muted_until=?'; $args[] = $v === null ? null : date('Y-m-d H:i:s', strtotime($map[$v])); }
  foreach (['archived', 'pinned'] as $f) if (array_key_exists($f, $body)) { $set[] = "$f=?"; $args[] = (int)(bool)$body[$f]; }
  if (!$set) respond(422, ['message' => 'Aucune préférence.']); array_push($args, $a['c']['id'], $u['id']);
  db()->prepare('UPDATE conversation_members SET ' . implode(',', $set) . ' WHERE conversation_id=? AND user_id=?')->execute($args); respond(200, ['message' => 'Préférences enregistrées.']);
}
if (preg_match('#^/api/chats/(\d+)/read$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); db()->prepare('UPDATE conversation_members SET last_read_at=NOW() WHERE conversation_id=? AND user_id=?')->execute([$a['c']['id'], $u['id']]); respond(200, ['ok' => true]);
}
if (preg_match('#^/api/chats/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1], false); $c = $a['c'];
  if ($c['type'] !== 'group' || !($a['isGroupAdmin'] || $a['mod'])) respond(403, ['message' => 'Seul un administrateur du groupe peut le supprimer.']);
  db()->prepare('UPDATE conversations SET deleted_at=NOW() WHERE id=?')->execute([$c['id']]);
  db()->prepare('INSERT INTO trash_items(entity_type,entity_id,label,payload,deleted_by,purge_at) VALUES(\'group\',?,?,?,?,DATE_ADD(NOW(),INTERVAL ' . TRASH_RETENTION_DAYS . ' DAY))')
    ->execute([(string)$c['id'], 'Groupe « ' . $c['title'] . ' »', json_encode(['kind' => 'flag', 'table' => 'conversations', 'id' => (int)$c['id'], 'set' => ['deleted_at' => null], 'purge' => 'conversation']), $u['id']]);
  auditLog((int)$u['id'], 'group.delete', 'conversations', ['id' => (int)$c['id']]);
  foreach (db()->query('SELECT user_id FROM conversation_members WHERE left_at IS NULL AND conversation_id=' . (int)$c['id'])->fetchAll(PDO::FETCH_COLUMN) as $mid) if ((int)$mid !== (int)$u['id']) notifyUser((int)$mid, 'Le groupe « ' . $c['title'] . ' » a été supprimé', '', 'groups');
  respond(200, ['message' => 'Groupe supprimé (restaurable par le super-administrateur pendant ' . TRASH_RETENTION_DAYS . ' jours).']);
}

/* ---------- Messages ---------- */
function chatMessagesPayload(array $c, int $uid, string $where, array $args, int $limit, bool $reverse = true): array { return chatEnrich(chatMessagesPayloadRaw($c, $uid, $where, $args, $limit, $reverse), $uid); }
function chatEnrich(array $msgs, int $uid): array {
  $rich = array_filter($msgs, fn($m) => in_array($m['kind'], ['contact', 'poll', 'event', 'location', 'sticker'], true) && empty($m['deleted'])); if (!$rich) return $msgs;
  $ids = array_map(fn($m) => (int)$m['id'], $rich); $in = implode(',', $ids); $data = db()->query("SELECT id,data FROM messages WHERE id IN ($in)")->fetchAll(PDO::FETCH_KEY_PAIR);
  $votes = []; foreach (db()->query("SELECT message_id,option_idx,COUNT(*) c FROM chat_poll_votes WHERE message_id IN ($in) GROUP BY message_id,option_idx")->fetchAll() as $v) $votes[$v['message_id']][(int)$v['option_idx']] = (int)$v['c'];
  $mine = []; $q = db()->prepare("SELECT message_id,option_idx FROM chat_poll_votes WHERE user_id=? AND message_id IN ($in)"); $q->execute([$uid]); foreach ($q->fetchAll() as $v) $mine[$v['message_id']] = (int)$v['option_idx'];
  foreach ($msgs as &$m) { if (!isset($data[$m['id']])) continue; $d = json_decode((string)$data[$m['id']], true) ?: []; if ($m['kind'] === 'poll') { foreach ($d['options'] ?? [] as $i => $o) $d['options'][$i] = ['label' => $o, 'votes' => $votes[$m['id']][$i] ?? 0]; $d['my_vote'] = $mine[$m['id']] ?? null; } $m['data'] = $d; } return $msgs;
}
function chatMessagesPayloadRaw(array $c, int $uid, string $where, array $args, int $limit, bool $reverse = true): array {
  $exp = $c['disappear_after'] ? ' AND m.created_at > DATE_SUB(NOW(), INTERVAL ' . (int)$c['disappear_after'] . ' SECOND)' : '';
  $q = db()->prepare("SELECT m.id,m.sender_id,u.name sender_name,m.body,m.status,m.kind,m.created_at,m.edited_at,m.reply_to_id,m.attachment_name,m.attachment_mime,m.attachment_path,m.duration,
      (SELECT COUNT(*) FROM conversation_members x WHERE x.conversation_id=m.conversation_id AND x.user_id<>m.sender_id AND x.left_at IS NULL AND x.last_read_at>=m.created_at) seen_count,
      (SELECT COUNT(*) FROM conversation_members x WHERE x.conversation_id=m.conversation_id AND x.user_id<>m.sender_id AND x.left_at IS NULL) others
    FROM messages m JOIN users u ON u.id=m.sender_id WHERE m.conversation_id=? $where $exp ORDER BY m.id DESC LIMIT $limit");
  $q->execute(array_merge([$c['id']], $args)); $rows = $q->fetchAll(); if ($reverse) $rows = array_reverse($rows);
  if (!$rows) return [];
  $ids = array_column($rows, 'id'); $in = implode(',', array_map('intval', $ids));
  $react = []; foreach (db()->query("SELECT message_id,emoji,user_id FROM message_reactions WHERE message_id IN ($in)")->fetchAll() as $r) $react[$r['message_id']][] = $r;
  $stars = array_flip(db()->query("SELECT message_id FROM message_stars WHERE user_id=" . (int)$uid . " AND message_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN));
  $replyIds = array_filter(array_unique(array_column($rows, 'reply_to_id'))); $replies = [];
  if ($replyIds) { foreach (db()->query('SELECT m.id,m.body,m.status,m.attachment_name,u.name sender_name FROM messages m JOIN users u ON u.id=m.sender_id WHERE m.id IN (' . implode(',', array_map('intval', $replyIds)) . ')')->fetchAll() as $r) $replies[$r['id']] = $r; }
  $out = [];
  foreach ($rows as $r) {
    $deleted = $r['status'] === 'deleted'; $rs = []; foreach ($react[$r['id']] ?? [] as $x) { $rs[$x['emoji']]['count'] = ($rs[$x['emoji']]['count'] ?? 0) + 1; if ((int)$x['user_id'] === $uid) $rs[$x['emoji']]['mine'] = true; }
    $rep = $r['reply_to_id'] && isset($replies[$r['reply_to_id']]) ? $replies[$r['reply_to_id']] : null;
    $out[] = ['id' => (int)$r['id'], 'sender_id' => (int)$r['sender_id'], 'sender_name' => $r['sender_name'], 'kind' => $r['kind'], 'deleted' => $deleted, 'body' => $deleted ? null : $r['body'],
      'created_at' => $r['created_at'], 'edited_at' => $r['edited_at'],
      'reply' => $rep ? ['id' => (int)$rep['id'], 'sender_name' => $rep['sender_name'], 'text' => $rep['status'] === 'deleted' ? 'Message supprimé' : chatSnippet($rep['body'] ?: ('Pièce jointe : ' . $rep['attachment_name']))] : null,
      'attachment' => !$deleted && $r['attachment_path'] ? ['name' => $r['attachment_name'], 'mime' => $r['attachment_mime'], 'url' => '/api/chats/attachments/' . $r['id'], 'duration' => $r['duration'] !== null ? (int)$r['duration'] : null] : null,
      'reactions' => array_map(fn($e, $v) => ['emoji' => $e, 'count' => $v['count'], 'mine' => !empty($v['mine'])], array_keys($rs), array_values($rs)),
      'starred' => isset($stars[$r['id']]), 'seen' => (int)$r['others'] > 0 && (int)$r['seen_count'] >= (int)$r['others'], 'seen_count' => (int)$r['seen_count'], 'others' => (int)$r['others']];
  }
  return $out;
}
if (preg_match('#^/api/chats/(\d+)/messages$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $c = $a['c']; $uid = (int)$u['id'];
  $limit = max(1, min(100, (int)($_GET['limit'] ?? 60))); $before = (int)($_GET['before'] ?? 0); $term = trim((string)($_GET['q'] ?? ''));
  $where = ''; $args = [];
  if ($before > 0) { $where .= ' AND m.id<?'; $args[] = $before; }
  if ($term !== '') { $where .= " AND m.status='sent' AND m.body LIKE ?"; $args[] = '%' . $term . '%'; }
  if (($_GET['starred'] ?? '') === '1') $where .= ' AND m.id IN (SELECT message_id FROM message_stars WHERE user_id=' . $uid . ')';
  $msgs = chatMessagesPayload($c, $uid, $where, $args, $limit);
  $pinned = null; if ($c['pinned_message_id']) { $pm = db()->prepare("SELECT m.id,m.body,u.name sender_name FROM messages m JOIN users u ON u.id=m.sender_id WHERE m.id=? AND m.status='sent'"); $pm->execute([$c['pinned_message_id']]); $p = $pm->fetch(); if ($p) $pinned = ['id' => (int)$p['id'], 'text' => chatSnippet($p['body']), 'sender_name' => $p['sender_name']]; }
  $blk = ['by_me' => false, 'by_them' => false]; if ($c['type'] === 'direct' && ($o = chatOther((int)$c['id'], $uid))) $blk = chatBlocked($uid, $o); $muted = !empty($u['muted_until']) && strtotime((string)$u['muted_until']) > time();
  respond(200, ['messages' => $msgs, 'has_more' => count($msgs) >= $limit, 'pinned' => $pinned, 'frozen' => (bool)$c['is_frozen'], 'only_admins_send' => (bool)$c['only_admins_send'], 'blocked_by_me' => $blk['by_me'], 'blocked_me' => $blk['by_them'], 'muted' => $muted, 'can_send' => !(int)$c['is_frozen'] && !$blk['by_me'] && !$blk['by_them'] && !$muted && (!(int)$c['only_admins_send'] || $a['m']['role'] === 'admin')]);
}
if (preg_match('#^/api/chats/(\d+)/messages$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $c = $a['c']; $uid = (int)$u['id'];
  if ((int)$c['is_frozen']) respond(423, ['message' => 'Cette discussion est verrouillée par l’administration.']);
  modAssertCanPost($u);
  if ($c['type'] === 'direct' && ($o = chatOther((int)$c['id'], $uid))) { $bl = chatBlocked($uid, $o); if ($bl['by_me']) respond(403, ['message' => 'Vous avez bloqué ce contact. Débloquez-le pour lui écrire.']); if ($bl['by_them']) respond(403, ['message' => 'Ce contact n’est pas joignable.']); }
  if ((int)$c['only_admins_send'] && $a['m']['role'] !== 'admin') respond(403, ['message' => 'Seuls les administrateurs peuvent envoyer des messages dans ce groupe.']);
  $text = trim((string)($body['body'] ?? '')); $reply = (int)($body['reply_to_id'] ?? 0); $att = $body['attachment'] ?? null; $kind = 'text'; $apath = $aname = $amime = null; $dur = null;
  if (!empty($body['document_id'])) { // transfert d'un document de l'application vers la discussion
    $dq = db()->prepare('SELECT title,file_path,visibility FROM documents WHERE id=?'); $dq->execute([(int)$body['document_id']]); $doc = $dq->fetch();
    if (!$doc || ($doc['visibility'] === 'private' && !userCan($u, 'documents.manage'))) respond(404, ['message' => 'Document introuvable.']);
    $df = storageDir('documents') . '/' . basename((string)$doc['file_path']); if (!is_file($df)) respond(404, ['message' => 'Fichier du document introuvable.']);
    $att = ['data' => base64_encode((string)file_get_contents($df)), 'name' => $doc['title'] . '.' . pathinfo($df, PATHINFO_EXTENSION), 'mime' => '']; }
  if ($att) {
    $bytes = base64_decode((string)($att['data'] ?? ''), true); if ($bytes === false || $bytes === '' || strlen($bytes) > 25 * 1024 * 1024) respond(422, ['message' => 'Pièce jointe invalide ou supérieure à 25 Mo.']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes); $decl = strtolower(explode(';', (string)($att['mime'] ?? ''))[0]);
    if ($mime === 'application/zip' && isset(CHAT_FILE_TYPES[$decl])) $mime = $decl;
    if (str_starts_with($decl, 'audio/') && in_array($mime, ['video/webm', 'video/mp4', 'application/ogg', 'audio/x-wav', 'audio/x-m4a', 'audio/webm', 'audio/ogg', 'audio/mp4', 'audio/mpeg', 'audio/wav'], true)) $mime = $decl === 'audio/x-m4a' ? 'audio/mp4' : (isset(CHAT_FILE_TYPES[$decl]) ? $decl : 'audio/webm');
    if (str_starts_with($mime, 'audio/') && strlen($bytes) > 4 * 1024 * 1024) respond(422, ['message' => 'Message vocal trop long.']); $dur = isset($att['duration']) ? max(1, min(600, (int)$att['duration'])) : null;
    if (!str_starts_with($mime, 'video/') && !str_starts_with($mime, 'audio/') && strlen($bytes) > 5 * 1024 * 1024) respond(422, ['message' => 'Pièce jointe supérieure à 5 Mo (25 Mo pour les vidéos).']);
    if (str_starts_with($mime, 'video/') && !str_starts_with($decl, 'audio/') && !isset(CHAT_FILE_TYPES[$mime])) $mime = 'video/mp4';
    if (!isset(CHAT_FILE_TYPES[$mime])) respond(422, ['message' => 'Formats acceptés : images, PDF, DOCX, XLSX, TXT, audio.']);
    $apath = bin2hex(random_bytes(16)) . '.' . CHAT_FILE_TYPES[$mime]; file_put_contents(storageDir('chat') . '/' . $apath, $bytes);
    $aname = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]/u', '_', (string)($att['name'] ?? 'fichier')), 0, 150); $amime = $mime; $kind = str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'audio/') ? 'audio' : (str_starts_with($mime, 'video/') ? 'video' : 'file'));
  }
  if ($text === '' && !$att) respond(422, ['message' => 'Message vide.']); if (mb_strlen($text) > 4000) respond(422, ['message' => 'Message limité à 4000 caractères.']);
  $mv = $text !== '' ? moderationAnalyze($text, $uid, 'chat') : ['action' => 'allow', 'score' => 0, 'reasons' => []];
  if ($mv['action'] === 'block') { modFlag('chat_message', 0, $uid, implode(' ; ', $mv['reasons']), $mv['score'], $text, 'auto'); modStrike($uid, 1, 'Message bloqué automatiquement : ' . implode(' ; ', $mv['reasons'])); respond(422, ['message' => 'Message non envoyé : ' . (implode(' ; ', $mv['reasons']) ?: 'contenu non conforme') . '.']); }
  if ($reply) { $rq = db()->prepare('SELECT id FROM messages WHERE id=? AND conversation_id=?'); $rq->execute([$reply, $c['id']]); if (!$rq->fetch()) $reply = 0; }
  db()->prepare('INSERT INTO messages(conversation_id,sender_id,body,kind,reply_to_id,attachment_path,attachment_name,attachment_mime,duration) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$c['id'], $uid, $text, $kind, $reply ?: null, $apath, $aname, $amime, $dur]);
  $id = (int)db()->lastInsertId(); if ($mv['action'] !== 'allow') modFlag('chat_message', $id, $uid, implode(' ; ', $mv['reasons']), $mv['score'], $text, 'auto'); db()->prepare('UPDATE conversations SET updated_at=NOW() WHERE id=?')->execute([$c['id']]);
  db()->prepare('UPDATE conversation_members SET last_read_at=NOW() WHERE conversation_id=? AND user_id=?')->execute([$c['id'], $uid]);
  respond(201, ['id' => $id]);
}
if (preg_match('#^/api/chats/attachments/(\d+)$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $q = db()->prepare("SELECT m.conversation_id,m.attachment_path,m.attachment_name,m.attachment_mime FROM messages m WHERE m.id=? AND m.status='sent' AND m.attachment_path IS NOT NULL"); $q->execute([(int)$m[1]]); $r = $q->fetch();
  if (!$r || !chatMember((int)$r['conversation_id'], (int)$u['id'])) respond(404, ['message' => 'Fichier introuvable.']);
  $f = storageDir('chat') . '/' . basename((string)$r['attachment_path']); if (!is_file($f)) respond(404, ['message' => 'Fichier introuvable.']);
  header('Content-Type: ' . $r['attachment_mime']); header('Content-Length: ' . filesize($f)); header('X-Content-Type-Options: nosniff');
  header('Content-Disposition: ' . (str_starts_with((string)$r['attachment_mime'], 'image/') ? 'inline' : 'attachment') . '; filename="' . basename((string)$r['attachment_name']) . '"'); readfile($f); exit;
}
if (preg_match('#^/api/chats/(\d+)/messages/(\d+)$#', $path, $m) && in_array($method, ['PATCH', 'DELETE'], true)) {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $uid = (int)$u['id'];
  $q = db()->prepare('SELECT * FROM messages WHERE id=? AND conversation_id=?'); $q->execute([(int)$m[2], $a['c']['id']]); $msg = $q->fetch(); if (!$msg || $msg['kind'] === 'system') respond(404, ['message' => 'Message introuvable.']);
  $age = time() - strtotime((string)$msg['created_at']); $own = (int)$msg['sender_id'] === $uid;
  if ($method === 'PATCH') {
    $text = trim((string)($body['body'] ?? '')); if (!$own || $msg['status'] !== 'sent') respond(403, ['message' => 'Vous ne pouvez modifier que vos propres messages.']);
    if ($age > CHAT_EDIT_WINDOW) respond(403, ['message' => 'Un message ne peut être modifié que dans les 15 minutes.']); if ($text === '' || mb_strlen($text) > 4000) respond(422, ['message' => 'Message invalide.']);
    db()->prepare('UPDATE messages SET body=?,edited_at=NOW() WHERE id=?')->execute([$text, $msg['id']]); respond(200, ['message' => 'Message modifié.']);
  }
  if (!(($own && $age <= CHAT_DELETE_WINDOW) || $a['isAdmin'])) respond(403, ['message' => 'Suppression impossible (délai de 48 h dépassé).']);
  db()->prepare("UPDATE messages SET status='deleted' WHERE id=?")->execute([$msg['id']]);
  db()->prepare('INSERT INTO trash_items(entity_type,entity_id,label,payload,deleted_by,purge_at) VALUES(\'message\',?,?,?,?,DATE_ADD(NOW(),INTERVAL ' . TRASH_RETENTION_DAYS . ' DAY))')
    ->execute([(string)$msg['id'], 'Message dans « ' . ($a['c']['title'] ?: 'discussion privée') . ' » : ' . chatSnippet($msg['body']), json_encode(['kind' => 'flag', 'table' => 'messages', 'id' => (int)$msg['id'], 'set' => ['status' => 'sent']]), $uid]);
  respond(200, ['message' => 'Message supprimé pour tous.']);
}
if (preg_match('#^/api/chats/(\d+)/messages/(\d+)/react$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $emoji = $body['emoji'] ?? null;
  $q = db()->prepare("SELECT id FROM messages WHERE id=? AND conversation_id=? AND status='sent'"); $q->execute([(int)$m[2], $a['c']['id']]); if (!$q->fetch()) respond(404, ['message' => 'Message introuvable.']);
  if ($emoji === null || $emoji === '') db()->prepare('DELETE FROM message_reactions WHERE message_id=? AND user_id=?')->execute([(int)$m[2], $u['id']]);
  else { if (!in_array($emoji, CHAT_REACTIONS, true)) respond(422, ['message' => 'Réaction non disponible.']);
    db()->prepare('INSERT INTO message_reactions(message_id,user_id,emoji) VALUES(?,?,?) ON DUPLICATE KEY UPDATE emoji=VALUES(emoji),created_at=NOW()')->execute([(int)$m[2], $u['id'], $emoji]); }
  respond(200, ['ok' => true]);
}
if (preg_match('#^/api/chats/(\d+)/messages/(\d+)/star$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $q = db()->prepare('SELECT 1 FROM message_stars WHERE message_id=? AND user_id=?'); $q->execute([(int)$m[2], $u['id']]);
  if ($q->fetch()) { db()->prepare('DELETE FROM message_stars WHERE message_id=? AND user_id=?')->execute([(int)$m[2], $u['id']]); respond(200, ['starred' => false]); }
  db()->prepare('INSERT IGNORE INTO message_stars(message_id,user_id) SELECT id,? FROM messages WHERE id=? AND conversation_id=?')->execute([$u['id'], (int)$m[2], $a['c']['id']]); respond(200, ['starred' => true]);
}

/* ---------- Gouvernance globale (super-admin / modérateurs de groupes) ---------- */
if ($path === '/api/admin/chats' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'groups.moderate'); $term = '%' . trim((string)($_GET['q'] ?? '')) . '%';
  $q = db()->prepare("SELECT c.id,c.title,c.icon,c.color,c.is_frozen,c.created_at,c.updated_at,u.name creator_name,(SELECT COUNT(*) FROM conversation_members x WHERE x.conversation_id=c.id AND x.left_at IS NULL) member_count,(SELECT COUNT(*) FROM messages m WHERE m.conversation_id=c.id AND m.kind<>'system') message_count FROM conversations c LEFT JOIN users u ON u.id=c.created_by WHERE c.type='group' AND c.deleted_at IS NULL AND c.title LIKE ? ORDER BY c.updated_at DESC LIMIT 300");
  $q->execute([$term]); respond(200, ['groups' => $q->fetchAll()]);
}
if (preg_match('#^/api/admin/chats/(\d+)/freeze$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'groups.moderate'); $c = chatConv((int)$m[1]); if (!$c || $c['type'] !== 'group') respond(404, ['message' => 'Groupe introuvable.']);
  $f = (int)(bool)($body['frozen'] ?? true); db()->prepare('UPDATE conversations SET is_frozen=? WHERE id=?')->execute([$f, $c['id']]);
  chatSystem((int)$c['id'], (int)$u['id'], $f ? 'L’administration a verrouillé ce groupe' : 'L’administration a déverrouillé ce groupe'); auditLog((int)$u['id'], $f ? 'group.freeze' : 'group.unfreeze', 'conversations', ['id' => (int)$c['id']]);
  respond(200, ['message' => $f ? 'Groupe verrouillé.' : 'Groupe déverrouillé.']);
}


/* ---------- Messages enrichis : contact, sondage, événement, localisation, sticker ---------- */
if (preg_match('#^/api/chats/(\d+)/rich$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $a = chatAccess($u, (int)$m[1]); $c = $a['c']; $uid = (int)$u['id']; modAssertCanPost($u);
  if ((int)$c['is_frozen']) respond(423, ['message' => 'Cette discussion est verrouillée par l’administration.']);
  if ((int)$c['only_admins_send'] && $a['m']['role'] !== 'admin') respond(403, ['message' => 'Seuls les administrateurs peuvent envoyer des messages dans ce groupe.']);
  if ($c['type'] === 'direct' && ($o = chatOther((int)$c['id'], $uid))) { $bl = chatBlocked($uid, $o); if ($bl['by_me'] || $bl['by_them']) respond(403, ['message' => 'Ce contact n’est pas joignable.']); }
  $kind = (string)($body['kind'] ?? ''); $d = (array)($body['data'] ?? []); $summary = '';
  if ($kind === 'contact') { $q = db()->prepare("SELECT u.id,u.name,p.profession,p.city FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=? AND u.status='active'"); $q->execute([(int)($d['user_id'] ?? 0)]); $x = $q->fetch(); if (!$x) respond(422, ['message' => 'Contact introuvable.']); $d = ['user_id' => (int)$x['id'], 'name' => $x['name'], 'profession' => $x['profession'], 'city' => $x['city']]; $summary = 'Contact : ' . $x['name']; }
  elseif ($kind === 'poll') { $qs = trim((string)($d['question'] ?? '')); $opts = array_values(array_filter(array_map(fn($o) => mb_substr(trim((string)$o), 0, 100), (array)($d['options'] ?? [])), fn($o) => $o !== '')); if (mb_strlen($qs) < 3 || mb_strlen($qs) > 200 || count($opts) < 2 || count($opts) > 8) respond(422, ['message' => 'Un sondage demande une question (3 à 200 caractères) et 2 à 8 options.']); $d = ['question' => $qs, 'options' => $opts]; $summary = 'Sondage : ' . $qs; }
  elseif ($kind === 'event') { $q = db()->prepare("SELECT id,title,starts_at,location FROM events WHERE id=? AND status='published'"); $q->execute([(int)($d['event_id'] ?? 0)]); $x = $q->fetch(); if (!$x) respond(422, ['message' => 'Événement introuvable.']); $d = ['event_id' => (int)$x['id'], 'title' => $x['title'], 'starts_at' => $x['starts_at'], 'location' => $x['location']]; $summary = 'Événement : ' . $x['title']; }
  elseif ($kind === 'location') { $lat = (float)($d['lat'] ?? 999); $lng = (float)($d['lng'] ?? 999); if (abs($lat) > 90 || abs($lng) > 180) respond(422, ['message' => 'Position invalide.']); $d = ['lat' => round($lat, 6), 'lng' => round($lng, 6), 'label' => mb_substr(trim((string)($d['label'] ?? '')), 0, 120)]; $summary = 'Localisation partagée'; }
  elseif ($kind === 'sticker') { $k = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($d['key'] ?? ''))); if ($k === '') respond(422, ['message' => 'Sticker invalide.']); $d = ['key' => $k]; $summary = 'Sticker'; }
  else respond(422, ['message' => 'Type de message invalide.']);
  db()->prepare('INSERT INTO messages(conversation_id,sender_id,body,kind,data) VALUES(?,?,?,?,?)')->execute([$c['id'], $uid, $summary, $kind, json_encode($d, JSON_UNESCAPED_UNICODE)]); $id = (int)db()->lastInsertId();
  db()->prepare('UPDATE conversations SET updated_at=NOW() WHERE id=?')->execute([$c['id']]); respond(201, ['id' => $id, 'message' => 'Envoyé.']);
}
if (preg_match('#^/api/chats/(\d+)/messages/(\d+)/vote$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); chatAccess($u, (int)$m[1]); $q = db()->prepare("SELECT data FROM messages WHERE id=? AND conversation_id=? AND kind='poll' AND status<>'deleted'"); $q->execute([(int)$m[2], (int)$m[1]]); $raw = $q->fetchColumn(); if ($raw === false) respond(404, ['message' => 'Sondage introuvable.']);
  $d = json_decode((string)$raw, true) ?: []; $opt = (int)($body['option'] ?? -1); if ($opt < 0 || $opt >= count($d['options'] ?? [])) respond(422, ['message' => 'Option invalide.']);
  db()->prepare('INSERT INTO chat_poll_votes(message_id,user_id,option_idx) VALUES(?,?,?) ON DUPLICATE KEY UPDATE option_idx=VALUES(option_idx)')->execute([(int)$m[2], $u['id'], $opt]); respond(200, ['message' => 'Vote enregistré.']);
}
