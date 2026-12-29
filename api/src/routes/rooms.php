<?php
declare(strict_types=1);
/**
 * Salles de réunion intégrées (visioconférence WebRTC en maillage, signalisation par le serveur G10 - aucun service externe de salle).
 * Les flux audio/vidéo circulent directement entre participants ; seul un serveur STUN/TURN (configurable) aide à la connexion réseau.
 */
function roomLoad(array $u, string $code): array {
  $q = db()->prepare('SELECT * FROM community_meetings WHERE room_code=?'); $q->execute([$code]); $mt = $q->fetch(); if (!$mt) respond(404, ['message' => 'Salle introuvable.']);
  $host = (int)$mt['created_by'] === (int)$u['id'] || userCan($u, 'meetings.manage');
  $pq = db()->prepare('SELECT status FROM meeting_participants WHERE meeting_id=? AND user_id=?'); $pq->execute([$mt['id'], $u['id']]); $ps = $pq->fetchColumn();
  if (!$host && !in_array($ps, ['invited', 'registered', 'attended'], true)) respond(403, ['message' => 'Vous n’êtes pas invité(e) à cette réunion.']);
  [$from, $to] = meetingWindow($mt);
  if ($mt['status'] !== 'scheduled') respond(409, ['message' => $mt['status'] === 'cancelled' ? 'Cette réunion a été annulée.' : 'Cette réunion est terminée.']);
  if (time() < $from) respond(409, ['message' => 'La salle ouvrira le ' . date('d/m/Y à H:i', $from) . '.']); if (time() > $to) respond(409, ['message' => 'Cette réunion est terminée.']);
  return [$mt, $host];
}
function roomParticipants(int $mid, int $hostId): array {
  $q = db()->prepare('SELECT p.user_id id,u.name,p.state,p.joined_at FROM room_presence p JOIN users u ON u.id=p.user_id WHERE p.meeting_id=? AND p.kicked=0 AND p.last_seen>DATE_SUB(NOW(),INTERVAL 20 SECOND) ORDER BY p.joined_at'); $q->execute([$mid]); $rows = $q->fetchAll();
  foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['state'] = $r['state'] ? json_decode((string)$r['state'], true) : ['mic' => true, 'cam' => true]; $r['is_host'] = $r['id'] === $hostId; } return $rows;
}

if ($path === '/api/meetings/instant' && $method === 'POST') {
  $u = authenticatedUser(); if (!userCan($u, 'meetings.instant') && !userCan($u, 'meetings.manage')) requirePerm($u, 'meetings.instant');
  $title = trim((string)($body['title'] ?? '')) ?: 'Réunion instantanée de ' . $u['name']; if (mb_strlen($title) > 190) respond(422, ['message' => 'Titre trop long.']); $room = bin2hex(random_bytes(8));
  db()->prepare("INSERT INTO community_meetings(title,description,starts_at,ends_at,meeting_url,max_capacity,status,created_by,room_code,allow_early_minutes,is_instant) VALUES(?,?,NOW(),DATE_ADD(NOW(),INTERVAL 3 HOUR),'',NULL,'scheduled',?,?,0,1)")->execute([$title, trim((string)($body['description'] ?? '')) ?: null, $u['id'], $room]);
  $id = (int)db()->lastInsertId(); db()->prepare("INSERT INTO meeting_participants(meeting_id,user_id,status) VALUES(?,?,'registered')")->execute([$id, $u['id']]); $ids = array_map('intval', (array)($body['user_ids'] ?? []));
  if (!empty($body['invite_all'])) $ids = array_map('intval', db()->query("SELECT id FROM users WHERE status='active'")->fetchAll(PDO::FETCH_COLUMN));
  $pi = db()->prepare("INSERT IGNORE INTO meeting_participants(meeting_id,user_id,status) SELECT ?,id,'invited' FROM users WHERE id=? AND status='active'"); $inv = [];
  foreach (array_unique($ids) as $x) { if ($x === (int)$u['id']) continue; $pi->execute([$id, $x]); $inv[] = $x; }
  notifyMany($inv, $u['name'] . ' vous invite à une réunion immédiate', $title . ' - rejoignez la salle depuis « Réunions ».', 'events'); auditLog((int)$u['id'], 'meeting.instant', 'community_meetings', ['id' => $id]);
  respond(201, ['id' => $id, 'room_code' => $room, 'room_url' => '/room/' . $room, 'message' => 'Réunion lancée : votre salle est ouverte.']);
}
if (preg_match('#^/api/rooms/([a-f0-9]{8,40})/enter$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); [$mt, $host] = roomLoad($u, $m[1]); $uid = (int)$u['id'];
  $st = json_encode(['mic' => (bool)($body['mic'] ?? true), 'cam' => (bool)($body['cam'] ?? true), 'hand' => false, 'screen' => false]);
  db()->prepare('INSERT INTO room_presence(meeting_id,user_id,last_seen,state,kicked) VALUES(?,?,NOW(),?,0) ON DUPLICATE KEY UPDATE last_seen=NOW(),state=VALUES(state),kicked=0,joined_at=NOW()')->execute([$mt['id'], $uid, $st]);
  db()->prepare('DELETE FROM room_signals WHERE meeting_id=? AND to_user=?')->execute([$mt['id'], $uid]);
  db()->prepare("INSERT INTO meeting_participants(meeting_id,user_id,status,joined_at) VALUES(?,?,'attended',NOW()) ON DUPLICATE KEY UPDATE status='attended', joined_at=COALESCE(joined_at,NOW())")->execute([$mt['id'], $uid]);
  $last = (int)db()->query('SELECT COALESCE(MAX(id),0) FROM room_signals')->fetchColumn(); $cl = db()->prepare('SELECT COALESCE(MAX(id),0) FROM room_chat WHERE meeting_id=?'); $cl->execute([$mt['id']]);
  respond(200, ['me' => $uid, 'is_host' => $host, 'host_id' => (int)$mt['created_by'], 'title' => $mt['title'], 'participants' => roomParticipants((int)$mt['id'], (int)$mt['created_by']), 'since' => $last, 'ice' => iceServers()]);
}
if (preg_match('#^/api/rooms/([a-f0-9]{8,40})/poll$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $uid = (int)$u['id']; $q = db()->prepare('SELECT * FROM community_meetings WHERE room_code=?'); $q->execute([$m[1]]); $mt = $q->fetch(); if (!$mt) respond(404, ['message' => 'Salle introuvable.']);
  $pr = db()->prepare('SELECT kicked FROM room_presence WHERE meeting_id=? AND user_id=?'); $pr->execute([$mt['id'], $uid]); $me = $pr->fetch(); if (!$me) respond(200, ['left' => true]);
  db()->prepare('UPDATE room_presence SET last_seen=NOW() WHERE meeting_id=? AND user_id=?')->execute([$mt['id'], $uid]);
  $since = (int)($_GET['since'] ?? 0); $csince = (int)($_GET['chat'] ?? 0);
  $sg = db()->prepare('SELECT id,from_user,kind,payload FROM room_signals WHERE meeting_id=? AND to_user=? AND id>? ORDER BY id LIMIT 100'); $sg->execute([$mt['id'], $uid, $since]);
  $ch = db()->prepare('SELECT c.id,c.user_id,u.name,c.body,c.created_at,c.to_user,tu.name to_name,c.attachment_name,c.attachment_mime,c.attachment_size FROM room_chat c JOIN users u ON u.id=c.user_id LEFT JOIN users tu ON tu.id=c.to_user WHERE c.meeting_id=? AND c.id>? AND (c.to_user IS NULL OR c.to_user=? OR c.user_id=?) ORDER BY c.id LIMIT 100'); $ch->execute([$mt['id'], $csince, $uid, $uid]);
  respond(200, ['kicked' => (bool)$me['kicked'], 'ended' => $mt['status'] !== 'scheduled', 'participants' => roomParticipants((int)$mt['id'], (int)$mt['created_by']), 'signals' => $sg->fetchAll(), 'chat' => $ch->fetchAll()]);
}
if (preg_match('#^/api/rooms/([a-f0-9]{8,40})/signal$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT id FROM community_meetings WHERE room_code=?'); $q->execute([$m[1]]); $mid = (int)$q->fetchColumn(); if (!$mid) respond(404, ['message' => 'Salle introuvable.']);
  $to = (int)($body['to'] ?? 0); $kind = (string)($body['kind'] ?? ''); $payload = is_string($body['payload'] ?? null) ? $body['payload'] : json_encode($body['payload'] ?? new stdClass());
  if (!in_array($kind, ['offer', 'answer', 'ice', 'bye'], true) || strlen($payload) > 60000) respond(422, ['message' => 'Signal invalide.']);
  $pr = db()->prepare('SELECT 1 FROM room_presence WHERE meeting_id=? AND user_id IN (?,?) HAVING COUNT(*)=2'); $pr->execute([$mid, $u['id'], $to]); if (!$pr->fetch()) respond(404, ['message' => 'Participant absent de la salle.']);
  db()->prepare('INSERT INTO room_signals(meeting_id,from_user,to_user,kind,payload) VALUES(?,?,?,?,?)')->execute([$mid, $u['id'], $to, $kind, $payload]); respond(200, ['ok' => true]);
}
if (preg_match('#^/api/rooms/([a-f0-9]{8,40})/(state|chat|leave|host)$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $uid = (int)$u['id']; $q = db()->prepare('SELECT * FROM community_meetings WHERE room_code=?'); $q->execute([$m[1]]); $mt = $q->fetch(); if (!$mt) respond(404, ['message' => 'Salle introuvable.']); $mid = (int)$mt['id'];
  $pr = db()->prepare('SELECT 1 FROM room_presence WHERE meeting_id=? AND user_id=? AND kicked=0'); $pr->execute([$mid, $uid]); if (!$pr->fetch() && $m[2] !== 'leave') respond(403, ['message' => 'Vous n’êtes pas dans la salle.']);
  if ($m[2] === 'state') { $st = json_encode(['mic' => (bool)($body['mic'] ?? true), 'cam' => (bool)($body['cam'] ?? true), 'hand' => (bool)($body['hand'] ?? false), 'screen' => (bool)($body['screen'] ?? false)]); db()->prepare('UPDATE room_presence SET state=? WHERE meeting_id=? AND user_id=?')->execute([$st, $mid, $uid]); respond(200, ['ok' => true]); }
  if ($m[2] === 'chat') {
    modAssertCanPost($u); $t = trim((string)($body['body'] ?? '')); $to = (int)($body['to_user'] ?? 0); $f = $body['file'] ?? null; $ap = $an = $am = null; $as = null;
    if ($to) { $tp = db()->prepare('SELECT 1 FROM room_presence WHERE meeting_id=? AND user_id=? AND kicked=0'); $tp->execute([$mid, $to]); if (!$tp->fetch() || $to === $uid) respond(422, ['message' => 'Ce destinataire n’est pas dans la salle.']); }
    if ($f) {
      $bytes = base64_decode((string)($f['data'] ?? ''), true); if ($bytes === false || $bytes === '' || strlen($bytes) > 10 * 1024 * 1024) respond(422, ['message' => 'Fichier invalide ou supérieur à 10 Mo.']);
      $nm = mb_substr(preg_replace('/[\\\\:*?"<>|]+/u', '_', (string)($f['name'] ?? 'fichier')), 0, 240); $ext = strtolower(pathinfo($nm, PATHINFO_EXTENSION));
      if (in_array($ext, ['php', 'phtml', 'phar', 'exe', 'bat', 'cmd', 'sh', 'js', 'jar', 'msi', 'vbs', 'scr', 'com'], true)) respond(422, ['message' => 'Ce type de fichier n’est pas autorisé.']);
      $ap = bin2hex(random_bytes(16)) . ($ext ? '.' . preg_replace('/[^a-z0-9]/', '', $ext) : ''); file_put_contents(storageDir('room') . '/' . $ap, $bytes); $an = $nm; $am = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream'; $as = strlen($bytes);
    }
    if ($t === '' && !$f) respond(422, ['message' => 'Message vide.']); if (mb_strlen($t) > 1000) respond(422, ['message' => 'Message trop long.']);
    db()->prepare('INSERT INTO room_chat(meeting_id,user_id,body,to_user,attachment_path,attachment_name,attachment_mime,attachment_size) VALUES(?,?,?,?,?,?,?,?)')->execute([$mid, $uid, $t, $to ?: null, $ap, $an, $am, $as]); respond(200, ['ok' => true]);
  }
  if ($m[2] === 'leave') { db()->prepare('DELETE FROM room_presence WHERE meeting_id=? AND user_id=?')->execute([$mid, $uid]); respond(200, ['ok' => true]); }
  $host = (int)$mt['created_by'] === $uid || userCan($u, 'meetings.manage'); if (!$host) respond(403, ['message' => 'Réservé à l’organisateur.']); $act = (string)($body['action'] ?? ''); $target = (int)($body['user_id'] ?? 0);
  if ($act === 'end') { db()->prepare("UPDATE community_meetings SET status='completed' WHERE id=?")->execute([$mid]); db()->prepare('DELETE FROM room_presence WHERE meeting_id=?')->execute([$mid]); respond(200, ['message' => 'Réunion terminée pour tous.']); }
  if ($act === 'kick' && $target !== $uid) { db()->prepare('UPDATE room_presence SET kicked=1 WHERE meeting_id=? AND user_id=?')->execute([$mid, $target]); respond(200, ['message' => 'Participant retiré.']); }
  if ($act === 'mute' && $target) { db()->prepare("INSERT INTO room_signals(meeting_id,from_user,to_user,kind,payload) VALUES(?,?,?,'host-mute','{}')")->execute([$mid, $uid, $target]); respond(200, ['message' => 'Demande de coupure du micro envoyée.']); }
  respond(422, ['message' => 'Action invalide.']);
}

if (preg_match('#^/api/rooms/([a-f0-9]{8,40})/file/(\d+)$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $uid = (int)$u['id']; $q = db()->prepare('SELECT c.attachment_path,c.attachment_name,c.attachment_mime,c.user_id,c.to_user FROM room_chat c JOIN community_meetings m ON m.id=c.meeting_id WHERE m.room_code=? AND c.id=? AND c.attachment_path IS NOT NULL'); $q->execute([$m[1], (int)$m[2]]); $f = $q->fetch();
  if (!$f || ($f['to_user'] !== null && (int)$f['to_user'] !== $uid && (int)$f['user_id'] !== $uid)) respond(404, ['message' => 'Fichier introuvable.']);
  $file = storageDir('room') . '/' . basename((string)$f['attachment_path']); if (!is_file($file)) respond(404, ['message' => 'Fichier introuvable.']);
  header('Content-Type: ' . $f['attachment_mime']); header('Content-Length: ' . filesize($file)); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string)$f['attachment_name']) . '"'); readfile($file); exit;
}
