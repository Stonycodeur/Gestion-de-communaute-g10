<?php
declare(strict_types=1);
/** Fil communautaire (publications, commentaires, j'aime - avec modération automatique), annonces, calendrier. */

function modGate(array $u, string $text, string $type, string $label): array {
  modAssertCanPost($u); $v = moderationAnalyze($text, (int)$u['id'], $type);
  if ($v['action'] === 'block') { modFlag($type, 0, (int)$u['id'], implode(' ; ', $v['reasons']) ?: 'Contenu bloqué', $v['score'], $text, 'auto'); modStrike((int)$u['id'], 1, 'Contenu bloqué automatiquement : ' . implode(' ; ', $v['reasons']));
    respond(422, ['message' => 'Votre ' . $label . ' n’a pas pu être publié(e) : ' . (implode(' ; ', $v['reasons']) ?: 'contenu non conforme') . '. Reformulez-le en respectant les règles de la communauté.', 'moderation' => 'blocked']); }
  return $v;
}
if ($path === '/api/posts' && $method === 'GET') {
  $u = authenticatedUser(); $uid = (int)$u['id']; $mod = userCan($u, 'posts.moderate'); $before = (int)($_GET['before'] ?? 0);
  $q = db()->prepare("SELECT p.id,p.user_id author_id,p.body,p.status,p.created_at,u.name author_name,
      (SELECT COUNT(*) FROM post_likes l WHERE l.post_id=p.id) likes,(SELECT COUNT(*) FROM post_likes l WHERE l.post_id=p.id AND l.user_id=?) liked,
      (SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id AND c.status='published') comments,
      (SELECT GROUP_CONCAT(CONCAT(a.id,'|',a.mime,'|',a.size,'|',a.name) SEPARATOR '\n') FROM post_attachments a WHERE a.post_id=p.id) att
    FROM posts p JOIN users u ON u.id=p.user_id WHERE (p.status='published' OR (p.status='pending' AND (p.user_id=? OR ?))) " . ($before ? 'AND p.id<? ' : '') . "ORDER BY p.id DESC LIMIT 30");
  $q->execute($before ? [$uid, $uid, $mod ? 1 : 0, $before] : [$uid, $uid, $mod ? 1 : 0]); $rows = $q->fetchAll(); foreach ($rows as &$r) { $r['mine'] = (int)$r['author_id'] === $uid; $r['liked'] = (bool)$r['liked']; $r['attachments'] = []; foreach (array_filter(explode("\n", (string)$r['att'])) as $ln) { $x = explode('|', $ln, 4); if (count($x) === 4) $r['attachments'][] = ['id' => (int)$x[0], 'mime' => $x[1], 'size' => (int)$x[2], 'name' => $x[3]]; } unset($r['att']); }
  respond(200, ['posts' => $rows, 'can_moderate' => $mod]);
}
if ($path === '/api/posts' && $method === 'POST') {
  $u = authenticatedUser(); $text = trim((string)($body['body'] ?? '')); $files = array_slice((array)($body['attachments'] ?? []), 0, 6); if (mb_strlen($text) > 5000 || ($text === '' && !$files)) respond(422, ['message' => 'Une publication doit contenir du texte (jusqu’à 5 000 caractères) ou une pièce jointe.']);
  $v = $text !== '' ? modGate($u, $text, 'post', 'publication') : ['action' => 'allow', 'score' => 0, 'reasons' => []]; $status = $v['action'] === 'hide' ? 'pending' : 'published';
  $saved = []; foreach ($files as $f) { $bytes = base64_decode((string)($f['data'] ?? ''), true); if ($bytes === false || $bytes === '' || strlen($bytes) > 15 * 1024 * 1024) respond(422, ['message' => 'Pièce jointe invalide ou supérieure à 15 Mo.']);
    $nm = mb_substr(preg_replace('/[\\\\:*?"<>|]+/u', '_', (string)($f['name'] ?? 'fichier')), 0, 200); $ext = strtolower(pathinfo($nm, PATHINFO_EXTENSION)); if (in_array($ext, ['php', 'phtml', 'phar', 'exe', 'bat', 'cmd', 'sh', 'js', 'jar', 'msi', 'vbs', 'scr', 'com', 'html', 'htm', 'svg'], true)) respond(422, ['message' => 'Ce type de fichier n’est pas autorisé.']);
    $fn = bin2hex(random_bytes(16)) . ($ext ? '.' . preg_replace('/[^a-z0-9]/', '', $ext) : ''); file_put_contents(storageDir('posts') . '/' . $fn, $bytes); $saved[] = [$fn, $nm, (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream', strlen($bytes)]; }
  db()->prepare('INSERT INTO posts(user_id,body,status) VALUES(?,?,?)')->execute([$u['id'], $text, $status]); $id = (int)db()->lastInsertId(); foreach ($saved as $s) db()->prepare('INSERT INTO post_attachments(post_id,path,name,mime,size) VALUES(?,?,?,?,?)')->execute([$id, $s[0], $s[1], $s[2], $s[3]]);
  if ($v['action'] !== 'allow') modFlag('post', $id, (int)$u['id'], implode(' ; ', $v['reasons']), $v['score'], $text, 'auto');
  respond(201, ['id' => $id, 'status' => $status, 'message' => $status === 'pending' ? 'Votre publication est en attente de validation par la modération.' : 'Publication partagée.']);
}
if (preg_match('#^/api/posts/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT user_id FROM posts WHERE id=?'); $q->execute([(int)$m[1]]); $o = $q->fetchColumn(); if ($o === false) respond(404, ['message' => 'Publication introuvable.']);
  if ((int)$o !== (int)$u['id'] && !userCan($u, 'posts.moderate')) respond(403, ['message' => 'Vous ne pouvez supprimer que vos publications.']);
  db()->prepare("UPDATE posts SET status='removed' WHERE id=?")->execute([(int)$m[1]]); respond(200, ['message' => 'Publication supprimée.']);
}
if (preg_match('#^/api/posts/(\d+)/like$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $e = db()->prepare('SELECT 1 FROM post_likes WHERE post_id=? AND user_id=?'); $e->execute([(int)$m[1], $u['id']]);
  if ($e->fetch()) db()->prepare('DELETE FROM post_likes WHERE post_id=? AND user_id=?')->execute([(int)$m[1], $u['id']]); else db()->prepare("INSERT IGNORE INTO post_likes(post_id,user_id) SELECT id,? FROM posts WHERE id=? AND status='published'")->execute([$u['id'], (int)$m[1]]);
  $c = db()->prepare('SELECT COUNT(*) FROM post_likes WHERE post_id=?'); $c->execute([(int)$m[1]]); respond(200, ['likes' => (int)$c->fetchColumn()]);
}
if (preg_match('#^/api/posts/(\d+)/comments$#', $path, $m) && $method === 'GET') {
  authenticatedUser(); $q = db()->prepare("SELECT c.id,c.user_id author_id,c.body,c.created_at,u.name author_name FROM comments c JOIN users u ON u.id=c.user_id WHERE c.post_id=? AND c.status='published' ORDER BY c.id LIMIT 200"); $q->execute([(int)$m[1]]); respond(200, ['comments' => $q->fetchAll()]);
}
if (preg_match('#^/api/posts/(\d+)/comments$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $text = trim((string)($body['body'] ?? '')); if (mb_strlen($text) < 1 || mb_strlen($text) > 1500) respond(422, ['message' => 'Un commentaire contient de 1 à 1 500 caractères.']);
  $p = db()->prepare("SELECT user_id,status FROM posts WHERE id=?"); $p->execute([(int)$m[1]]); $post = $p->fetch(); if (!$post || $post['status'] !== 'published') respond(404, ['message' => 'Publication introuvable.']);
  $v = modGate($u, $text, 'comment', 'commentaire'); $status = $v['action'] === 'hide' ? 'hidden' : 'published';
  db()->prepare('INSERT INTO comments(post_id,user_id,body,status) VALUES(?,?,?,?)')->execute([(int)$m[1], $u['id'], $text, $status]); $id = (int)db()->lastInsertId();
  if ($v['action'] !== 'allow') modFlag('comment', $id, (int)$u['id'], implode(' ; ', $v['reasons']), $v['score'], $text, 'auto');
  if ($status === 'published' && (int)$post['user_id'] !== (int)$u['id']) notifyUser((int)$post['user_id'], $u['name'] . ' a commenté votre publication', mb_substr($text, 0, 120), 'community', '/{space}/feed');
  respond(201, ['id' => $id, 'message' => $status === 'hidden' ? 'Votre commentaire est en attente de modération.' : 'Commentaire publié.']);
}
if (preg_match('#^/api/comments/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT user_id FROM comments WHERE id=?'); $q->execute([(int)$m[1]]); $o = $q->fetchColumn(); if ($o === false) respond(404, ['message' => 'Commentaire introuvable.']);
  if ((int)$o !== (int)$u['id'] && !userCan($u, 'posts.moderate')) respond(403, ['message' => 'Action non autorisée.']); db()->prepare("UPDATE comments SET status='hidden' WHERE id=?")->execute([(int)$m[1]]); respond(200, ['message' => 'Commentaire supprimé.']);
}

/* ---------- Annonces ---------- */
if ($path === '/api/announcements' && $method === 'GET') {
  $u = authenticatedUser(); $staff = in_array($u['role'], ['super_admin', 'admin', 'moderator'], true) || !empty($u['admin_space']);
  $q = db()->prepare("SELECT a.id,a.title,a.body,a.level,a.pinned,a.audience,a.created_at,u.name author_name FROM announcements a LEFT JOIN users u ON u.id=a.created_by WHERE a.status='published' AND (a.expires_at IS NULL OR a.expires_at>NOW()) AND (a.audience='all' OR (a.audience='members' AND ?) OR (a.audience='admins' AND ?)) ORDER BY a.pinned DESC, FIELD(a.level,'urgent','important','info'), a.id DESC LIMIT 20"); $q->execute([1, $staff ? 1 : 0]); respond(200, ['announcements' => $q->fetchAll()]);
}
if ($path === '/api/admin/announcements' && $method === 'GET') { $u = authenticatedUser(); requirePerm($u, 'announcements.manage'); respond(200, ['announcements' => db()->query('SELECT a.*,u.name author_name FROM announcements a LEFT JOIN users u ON u.id=a.created_by ORDER BY a.id DESC LIMIT 200')->fetchAll()]); }
function announcementInput(array $b): array {
  $t = trim((string)($b['title'] ?? '')); $x = trim((string)($b['body'] ?? '')); $aud = in_array($b['audience'] ?? 'all', ['all', 'members', 'admins'], true) ? $b['audience'] : 'all'; $lv = in_array($b['level'] ?? 'info', ['info', 'important', 'urgent'], true) ? $b['level'] : 'info';
  if (mb_strlen($t) < 3 || mb_strlen($t) > 190) respond(422, ['message' => 'Le titre doit contenir de 3 à 190 caractères.']); if (mb_strlen($x) < 3 || mb_strlen($x) > 5000) respond(422, ['message' => 'Le texte doit contenir de 3 à 5 000 caractères.']);
  $exp = dt((string)($b['expires_at'] ?? '')); return [$t, $x, $aud, $lv, (int)(bool)($b['pinned'] ?? false), in_array($b['status'] ?? 'published', ['draft', 'published'], true) ? $b['status'] : 'published', $exp];
}
if ($path === '/api/admin/announcements' && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'announcements.manage'); [$t, $x, $aud, $lv, $pin, $st, $exp] = announcementInput($body);
  db()->prepare('INSERT INTO announcements(title,body,audience,level,pinned,status,expires_at,created_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$t, $x, $aud, $lv, $pin, $st, $exp, $u['id']]);
  if ($st === 'published') notifyAll(($lv === 'urgent' ? 'Annonce urgente : ' : 'Annonce : ') . $t, mb_substr($x, 0, 160), (int)$u['id'], 'community', '/{space}/announcements'); respond(201, ['message' => $st === 'published' ? 'Annonce publiée et membres notifiés.' : 'Annonce enregistrée en brouillon.']);
}
if (preg_match('#^/api/admin/announcements/(\d+)$#', $path, $m) && in_array($method, ['PUT', 'DELETE'], true)) {
  $u = authenticatedUser(); requirePerm($u, 'announcements.manage'); $id = (int)$m[1];
  if ($method === 'DELETE') { trashRow('announcements', $id, (int)$u['id'], 'announcement', 'title'); db()->prepare('DELETE FROM announcements WHERE id=?')->execute([$id]); respond(200, ['message' => 'Annonce supprimée (restaurable 90 jours).']); }
  [$t, $x, $aud, $lv, $pin, $st, $exp] = announcementInput($body); db()->prepare('UPDATE announcements SET title=?,body=?,audience=?,level=?,pinned=?,status=?,expires_at=? WHERE id=?')->execute([$t, $x, $aud, $lv, $pin, $st, $exp, $id]); respond(200, ['message' => 'Annonce mise à jour.']);
}

/* ---------- Calendrier communautaire ---------- */
if ($path === '/api/calendar' && $method === 'GET') {
  $u = authenticatedUser(); $uid = (int)$u['id']; $from = dt((string)($_GET['from'] ?? date('Y-m-01') . ' 00:00')) ?: date('Y-m-01 00:00:00'); $to = dt((string)($_GET['to'] ?? date('Y-m-t') . ' 23:59')) ?: date('Y-m-t 23:59:59'); $mgr = userCan($u, 'events.manage'); $items = [];
  $q = db()->prepare("SELECT e.id,e.title,e.starts_at,e.ends_at,e.location,e.status,(SELECT r.status FROM event_registrations r WHERE r.event_id=e.id AND r.user_id=?) my FROM events e WHERE e.starts_at BETWEEN ? AND ? AND (e.status='published' OR (? AND e.status<>'draft')) AND (e.visibility<>'private' OR ?) ORDER BY e.starts_at"); $q->execute([$uid, $from, $to, $mgr ? 1 : 0, $mgr ? 1 : 0]);
  foreach ($q->fetchAll() as $r) $items[] = ['type' => 'event', 'id' => (int)$r['id'], 'title' => $r['title'], 'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'place' => $r['location'], 'status' => $r['status'], 'registered' => in_array($r['my'], ['registered', 'attended'], true)];
  $q = db()->prepare("SELECT m.id,m.title,m.starts_at,m.ends_at,m.status,m.room_code,(SELECT p.status FROM meeting_participants p WHERE p.meeting_id=m.id AND p.user_id=?) my FROM community_meetings m WHERE m.starts_at BETWEEN ? AND ? AND m.status<>'completed' AND (? OR EXISTS(SELECT 1 FROM meeting_participants p WHERE p.meeting_id=m.id AND p.user_id=?)) ORDER BY m.starts_at"); $q->execute([$uid, $from, $to, userCan($u, 'meetings.manage') ? 1 : 0, $uid]);
  foreach ($q->fetchAll() as $r) $items[] = ['type' => 'meeting', 'id' => (int)$r['id'], 'title' => $r['title'], 'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'status' => $r['status'], 'registered' => in_array($r['my'], ['registered', 'attended', 'invited'], true), 'room_url' => '/room/' . $r['room_code']];
  usort($items, fn($a, $b) => strcmp($a['starts_at'], $b['starts_at'])); respond(200, ['items' => $items, 'from' => $from, 'to' => $to]);
}

if (preg_match('#^/api/posts/attachments/(\d+)$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $q = db()->prepare("SELECT a.path,a.name,a.mime FROM post_attachments a JOIN posts p ON p.id=a.post_id WHERE a.id=? AND (p.status='published' OR p.user_id=? OR ?)"); $q->execute([(int)$m[1], $u['id'], userCan($u, 'posts.moderate') ? 1 : 0]); $f = $q->fetch(); if (!$f) respond(404, ['message' => 'Fichier introuvable.']);
  $file = storageDir('posts') . '/' . basename((string)$f['path']); if (!is_file($file)) respond(404, ['message' => 'Fichier introuvable.']);
  header('Content-Type: ' . $f['mime']); header('Content-Length: ' . filesize($file)); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: inline; filename="' . str_replace('"', '', (string)$f['name']) . '"'); readfile($file); exit;
}
