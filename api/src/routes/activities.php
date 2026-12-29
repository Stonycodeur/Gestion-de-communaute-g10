<?php
declare(strict_types=1);
/** Événements et réunions (chaque réunion possède sa propre salle). Ces routes remplacent les versions simplifiées de index.php. */

function dt(string $v): ?string { $v = trim($v); if ($v === '') return null; if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $v)) return null; $v = str_replace('T', ' ', $v); return strlen($v) === 16 ? $v . ':00' : $v; }
function activeMemberRows(): array { return db()->query("SELECT id,email,name FROM users WHERE status='active'")->fetchAll(); }
function queueReminder(string $type, int $entityId, int $userId, string $startsAt): void {
  db()->prepare("INSERT INTO reminder_queue(entity_type,entity_id,user_id,remind_at) VALUES(?,?,?,DATE_SUB(?,INTERVAL 24 HOUR)) ON DUPLICATE KEY UPDATE status='queued',remind_at=VALUES(remind_at)")->execute([$type, $entityId, $userId, $startsAt]);
}
function eventValidate(array $b): array {
  $title = trim((string)($b['title'] ?? '')); $starts = dt((string)($b['starts_at'] ?? '')); $ends = dt((string)($b['ends_at'] ?? ''));
  $vis = (string)($b['visibility'] ?? 'members'); $status = (string)($b['status'] ?? 'draft'); $cap = ($b['max_capacity'] ?? '') === '' || $b['max_capacity'] === null ? null : (int)$b['max_capacity'];
  $url = trim((string)($b['online_url'] ?? ''));
  if (mb_strlen($title) < 3 || mb_strlen($title) > 190) respond(422, ['message' => 'Le titre doit contenir de 3 à 190 caractères.']);
  if (!$starts) respond(422, ['message' => 'Date de début invalide.']);
  if ($ends && strtotime($ends) <= strtotime($starts)) respond(422, ['message' => 'La fin doit être postérieure au début.']);
  if (!in_array($vis, ['public', 'members', 'private'], true) || !in_array($status, ['draft', 'published', 'cancelled'], true)) respond(422, ['message' => 'Visibilité ou statut invalide.']);
  if ($cap !== null && ($cap < 1 || $cap > 100000)) respond(422, ['message' => 'Capacité invalide.']);
  if ($url !== '' && !preg_match('#^https://#i', $url)) respond(422, ['message' => 'Le lien en ligne doit commencer par https://']);
  return ['title' => $title, 'description' => trim((string)($b['description'] ?? '')) ?: null, 'location' => trim((string)($b['location'] ?? '')) ?: null, 'online_url' => $url ?: null, 'starts_at' => $starts, 'ends_at' => $ends, 'visibility' => $vis, 'status' => $status, 'max_capacity' => $cap];
}
function eventInviteAll(int $eventId, array $ev): void {
  $inv = db()->prepare("INSERT IGNORE INTO event_invitations(event_id,user_id,email,status) VALUES(?,?,?,'queued')"); $ids = [];
  foreach (activeMemberRows() as $m) { $inv->execute([$eventId, $m['id'], $m['email']]); $ids[] = (int)$m['id']; }
  notifyMany($ids, 'Nouvel événement : ' . $ev['title'], date('d/m/Y H:i', strtotime((string)$ev['starts_at'])) . ($ev['location'] ? ' - ' . $ev['location'] : ''), 'events');
}
function eventRegisteredIds(int $id): array { $q = db()->prepare("SELECT user_id FROM event_registrations WHERE event_id=? AND status IN ('registered','attended')"); $q->execute([$id]); return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); }
function eventById(int $id): ?array { $q = db()->prepare('SELECT * FROM events WHERE id=?'); $q->execute([$id]); return $q->fetch() ?: null; }

/* ---------------- ÉVÉNEMENTS : côté membre ---------------- */
if ($path === '/api/events' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'events.view'); $uid = (int)$u['id']; $scope = (string)($_GET['scope'] ?? 'upcoming'); $mgr = userCan($u, 'events.manage');
  $where = $mgr ? "e.status IN ('published','cancelled')" : "e.visibility IN ('public','members') AND (e.status='published' OR (e.status='cancelled' AND EXISTS(SELECT 1 FROM event_registrations r2 WHERE r2.event_id=e.id AND r2.user_id=$uid)))";
  if ($scope === 'past') $where .= " AND COALESCE(e.ends_at,e.starts_at)<NOW()"; elseif ($scope === 'mine') $where .= " AND EXISTS(SELECT 1 FROM event_registrations r3 WHERE r3.event_id=e.id AND r3.user_id=$uid AND r3.status IN ('registered','attended'))"; else $where .= " AND COALESCE(e.ends_at,e.starts_at)>=NOW()";
  $q = db()->query("SELECT e.id,e.title,e.description,e.location,e.online_url,e.starts_at,e.ends_at,e.max_capacity,e.status,e.visibility,
    (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status IN ('registered','attended')) registered_count,
    (SELECT r.status FROM event_registrations r WHERE r.event_id=e.id AND r.user_id=$uid) my_status FROM events e WHERE $where ORDER BY " . ($scope === 'past' ? 'e.starts_at DESC' : 'e.starts_at ASC') . ' LIMIT 200');
  $rows = $q->fetchAll(); foreach ($rows as &$r) { $reg = in_array($r['my_status'], ['registered', 'attended'], true); if (!$reg && !$mgr) $r['online_url'] = null;
    $r['is_full'] = $r['max_capacity'] !== null && (int)$r['registered_count'] >= (int)$r['max_capacity']; $r['registered'] = $reg; }
  respond(200, ['events' => $rows]);
}
if ((($path === '/api/events/register') || preg_match('#^/api/events/(\d+)/register$#', $path, $mm)) && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'events.view'); $id = isset($mm[1]) ? (int)$mm[1] : (int)($body['event_id'] ?? 0); $e = eventById($id);
  if (!$e || $e['status'] !== 'published' || ($e['visibility'] === 'private' && !userCan($u, 'events.manage'))) respond(404, ['message' => 'Événement introuvable ou fermé aux inscriptions.']);
  if (strtotime((string)($e['ends_at'] ?: $e['starts_at'])) < time()) respond(409, ['message' => 'Cet événement est terminé.']);
  $pdo = db(); $pdo->beginTransaction();
  $pdo->prepare('SELECT id FROM events WHERE id=? FOR UPDATE')->execute([$id]);
  $cnt = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id=? AND status IN ('registered','attended') AND user_id<>?"); $cnt->execute([$id, $u['id']]);
  if ($e['max_capacity'] !== null && (int)$cnt->fetchColumn() >= (int)$e['max_capacity']) { $pdo->rollBack(); respond(409, ['message' => 'Désolé, l’événement est complet.']); }
  $pdo->prepare("INSERT INTO event_registrations(event_id,user_id,status) VALUES(?,?,'registered') ON DUPLICATE KEY UPDATE status=IF(status='attended','attended','registered')")->execute([$id, $u['id']]); $pdo->commit();
  queueReminder('event', $id, (int)$u['id'], (string)$e['starts_at']); notifyUser((int)$u['id'], 'Inscription confirmée', $e['title'] . ' - ' . date('d/m/Y H:i', strtotime((string)$e['starts_at'])), 'events');
  respond(200, ['message' => 'Votre inscription est confirmée.']);
}
if (preg_match('#^/api/events/(\d+)/cancel-registration$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $e = eventById((int)$m[1]); if (!$e) respond(404, ['message' => 'Événement introuvable.']);
  db()->prepare("UPDATE event_registrations SET status='cancelled' WHERE event_id=? AND user_id=? AND status='registered'")->execute([$e['id'], $u['id']]);
  db()->prepare("UPDATE reminder_queue SET status='failed',error_message='Inscription annulée' WHERE entity_type='event' AND entity_id=? AND user_id=? AND status='queued'")->execute([$e['id'], $u['id']]);
  respond(200, ['message' => 'Votre inscription est annulée.']);
}
if (preg_match('#^/api/events/(\d+)/ics$#', $path, $m) && $method === 'GET') {
  authenticatedUser(); $e = eventById((int)$m[1]); if (!$e || $e['status'] === 'draft') respond(404, ['message' => 'Événement introuvable.']);
  $f = fn(string $d) => gmdate('Ymd\THis\Z', strtotime($d)); $esc = fn(?string $s) => str_replace(["\\", ";", ",", "\n", "\r"], ["\\\\", "\\;", "\\,", "\\n", ''], (string)$s);
  $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//G10 International Community//FR\r\nBEGIN:VEVENT\r\nUID:event-{$e['id']}@g10\r\nDTSTAMP:" . $f(date('Y-m-d H:i:s')) . "\r\nDTSTART:" . $f((string)$e['starts_at']) . "\r\nDTEND:" . $f((string)($e['ends_at'] ?: date('Y-m-d H:i:s', strtotime((string)$e['starts_at']) + 7200))) . "\r\nSUMMARY:" . $esc($e['title']) . "\r\nLOCATION:" . $esc($e['location']) . "\r\nDESCRIPTION:" . $esc($e['description']) . "\r\nSTATUS:" . ($e['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED') . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
  header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: attachment; filename="evenement-' . (int)$e['id'] . '.ics"'); echo $ics; exit;
}

/* ---------------- ÉVÉNEMENTS : administration ---------------- */
if ($path === '/api/admin/events' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'events.manage');
  $rows = db()->query("SELECT e.*, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status IN ('registered','attended')) registered_count, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='attended') attended_count FROM events e ORDER BY e.starts_at DESC LIMIT 300")->fetchAll();
  respond(200, ['events' => $rows]);
}
if ($path === '/api/admin/events' && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'events.manage'); $d = eventValidate($body);
  db()->prepare('INSERT INTO events(title,description,location,online_url,starts_at,ends_at,visibility,status,max_capacity,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)')
    ->execute([$d['title'], $d['description'], $d['location'], $d['online_url'], $d['starts_at'], $d['ends_at'], $d['visibility'], $d['status'], $d['max_capacity'], $u['id']]);
  $id = (int)db()->lastInsertId(); if ($d['status'] === 'published' && $d['visibility'] !== 'private') eventInviteAll($id, $d);
  auditLog((int)$u['id'], 'event.create', 'events', ['id' => $id]); respond(201, ['id' => $id, 'message' => $d['status'] === 'published' ? 'Événement publié et membres notifiés.' : 'Événement enregistré en brouillon.']);
}
if (preg_match('#^/api/admin/events/(\d+)$#', $path, $m) && $method === 'PUT') {
  $u = authenticatedUser(); requirePerm($u, 'events.manage'); $old = eventById((int)$m[1]); if (!$old) respond(404, ['message' => 'Événement introuvable.']); $d = eventValidate($body);
  if ($d['max_capacity'] !== null && $d['max_capacity'] < count(eventRegisteredIds((int)$old['id']))) respond(422, ['message' => 'La capacité est inférieure au nombre d’inscrits actuels.']);
  db()->prepare('UPDATE events SET title=?,description=?,location=?,online_url=?,starts_at=?,ends_at=?,visibility=?,max_capacity=?,updated_at=NOW() WHERE id=?')
    ->execute([$d['title'], $d['description'], $d['location'], $d['online_url'], $d['starts_at'], $d['ends_at'], $d['visibility'], $d['max_capacity'], $old['id']]);
  $changed = $old['starts_at'] !== $d['starts_at'] || $old['location'] !== $d['location'] || $old['online_url'] !== $d['online_url'];
  if ($changed && $old['status'] === 'published') { $ids = eventRegisteredIds((int)$old['id']); notifyMany($ids, 'Événement modifié : ' . $d['title'], 'Nouvelle date ou nouveau lieu : ' . date('d/m/Y H:i', strtotime((string)$d['starts_at'])) . ($d['location'] ? ' - ' . $d['location'] : ''), 'events');
    foreach ($ids as $uid) queueReminder('event', (int)$old['id'], $uid, (string)$d['starts_at']); }
  auditLog((int)$u['id'], 'event.update', 'events', ['id' => (int)$old['id']]); respond(200, ['message' => 'Événement mis à jour' . ($changed && $old['status'] === 'published' ? ' ; les inscrits ont été prévenus.' : '.')]);
}
if (preg_match('#^/api/admin/events/(\d+)$#', $path, $m) && $method === 'PATCH') {
  $u = authenticatedUser(); requirePerm($u, 'events.manage'); $e = eventById((int)$m[1]); if (!$e) respond(404, ['message' => 'Événement introuvable.']);
  $s = (string)($body['status'] ?? ''); if (!in_array($s, ['draft', 'published', 'cancelled'], true)) respond(422, ['message' => 'Statut invalide.']);
  db()->prepare('UPDATE events SET status=? WHERE id=?')->execute([$s, $e['id']]);
  if ($s === 'cancelled' && $e['status'] !== 'cancelled') notifyMany(eventRegisteredIds((int)$e['id']), 'Événement annulé : ' . $e['title'], 'Cet événement n’aura pas lieu.', 'events', '/{space}/events?open=' . (int)$e['id']);
  if ($s === 'published' && $e['status'] !== 'published' && $e['visibility'] !== 'private') eventInviteAll((int)$e['id'], $e);
  auditLog((int)$u['id'], 'event.status', 'events', ['id' => (int)$e['id'], 'status' => $s]); respond(200, ['message' => ['draft' => 'Événement repassé en brouillon.', 'published' => 'Événement publié.', 'cancelled' => 'Événement annulé ; les inscrits ont été prévenus.'][$s]]);
}
if (preg_match('#^/api/admin/events/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(); requirePerm($u, 'events.manage'); $e = eventById((int)$m[1]); if (!$e) respond(404, ['message' => 'Événement introuvable.']);
  $regs = db()->prepare('SELECT * FROM event_registrations WHERE event_id=?'); $regs->execute([$e['id']]); $invs = db()->prepare('SELECT * FROM event_invitations WHERE event_id=?'); $invs->execute([$e['id']]);
  trashPut('event', (string)$e['id'], $e['title'], [['table' => 'events', 'rows' => [$e]], ['table' => 'event_registrations', 'rows' => $regs->fetchAll()], ['table' => 'event_invitations', 'rows' => $invs->fetchAll()]], (int)$u['id']);
  foreach (['event_registrations', 'event_invitations'] as $t) db()->prepare("DELETE FROM $t WHERE event_id=?")->execute([$e['id']]);
  db()->prepare("DELETE FROM reminder_queue WHERE entity_type='event' AND entity_id=?")->execute([$e['id']]); db()->prepare('DELETE FROM events WHERE id=?')->execute([$e['id']]);
  auditLog((int)$u['id'], 'event.delete', 'events', ['id' => (int)$e['id']]); respond(200, ['message' => 'Événement supprimé (restaurable pendant ' . TRASH_RETENTION_DAYS . ' jours par le super-administrateur).']);
}
if (preg_match('#^/api/admin/events/(\d+)/attendees$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); if (!userCan($u, 'events.manage') && !userCan($u, 'events.checkin')) requirePerm($u, 'events.checkin');
  $q = db()->prepare("SELECT u.id,u.name,u.email,r.status,r.created_at,r.checked_in_at FROM event_registrations r JOIN users u ON u.id=r.user_id WHERE r.event_id=? AND r.status<>'cancelled' ORDER BY u.name"); $q->execute([(int)$m[1]]); respond(200, ['attendees' => $q->fetchAll()]);
}
if (preg_match('#^/api/admin/events/(\d+)/checkin$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); if (!userCan($u, 'events.manage') && !userCan($u, 'events.checkin')) requirePerm($u, 'events.checkin');
  $present = (bool)($body['attended'] ?? true); $st = $present ? 'attended' : 'registered';
  db()->prepare("UPDATE event_registrations SET status=?,checked_in_at=? WHERE event_id=? AND user_id=? AND status<>'cancelled'")->execute([$st, $present ? date('Y-m-d H:i:s') : null, (int)$m[1], (int)($body['user_id'] ?? 0)]);
  respond(200, ['message' => $present ? 'Présence enregistrée.' : 'Présence annulée.']);
}

/* ---------------- RÉUNIONS : chaque réunion a sa salle ---------------- */
function meetingDomain(): string { $q = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key='jitsi_domain'"); $q->execute(); $d = (string)$q->fetchColumn(); return preg_match('/^[a-z0-9.-]+$/i', $d) ? $d : 'meet.jit.si'; }
function meetingWindow(array $m): array {
  $start = strtotime((string)$m['starts_at']); $end = $m['ends_at'] ? strtotime((string)$m['ends_at']) : $start + 3 * 3600;
  return [$start - (int)$m['allow_early_minutes'] * 60, $end + 1800];
}
function meetingLoad(int $id): ?array { $q = db()->prepare('SELECT * FROM community_meetings WHERE id=?'); $q->execute([$id]); return $q->fetch() ?: null; }

if ($path === '/api/meetings' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'meetings.join'); $uid = (int)$u['id']; $mgr = userCan($u, 'meetings.manage'); $scope = (string)($_GET['scope'] ?? 'upcoming');
  $time = $scope === 'past' ? "COALESCE(m.ends_at,DATE_ADD(m.starts_at,INTERVAL 3 HOUR))<NOW()" : "COALESCE(m.ends_at,DATE_ADD(m.starts_at,INTERVAL 3 HOUR))>=NOW()";
  $vis = $mgr ? '1=1' : "EXISTS(SELECT 1 FROM meeting_participants p WHERE p.meeting_id=m.id AND p.user_id=$uid) OR m.status='scheduled'";
  $q = db()->query("SELECT m.id,m.title,m.description,m.starts_at,m.ends_at,m.max_capacity,m.status,m.room_code,m.allow_early_minutes,m.meeting_url,u.name host_name,
     (SELECT COUNT(*) FROM meeting_participants p WHERE p.meeting_id=m.id AND p.status IN ('registered','attended')) participants,
     (SELECT p.status FROM meeting_participants p WHERE p.meeting_id=m.id AND p.user_id=$uid) my_status FROM community_meetings m LEFT JOIN users u ON u.id=m.created_by WHERE $time AND ($vis) ORDER BY m.starts_at " . ($scope === 'past' ? 'DESC' : 'ASC') . ' LIMIT 200');
  $rows = $q->fetchAll(); foreach ($rows as &$r) { [$from, $to] = meetingWindow($r); $r['can_join_now'] = $r['status'] === 'scheduled' && time() >= $from && time() <= $to && ($mgr || in_array($r['my_status'], ['invited', 'registered', 'attended'], true));
    $r['room_url'] = '/room/' . $r['room_code']; $r['is_full'] = $r['max_capacity'] !== null && (int)$r['participants'] >= (int)$r['max_capacity']; if (!$mgr && !in_array($r['my_status'], ['registered', 'attended'], true)) $r['meeting_url'] = null; }
  respond(200, ['meetings' => $rows, 'can_manage' => $mgr]);
}
if (preg_match('#^/api/meetings/(\d+)/(register|cancel)$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'meetings.join'); $mt = meetingLoad((int)$m[1]); if (!$mt || $mt['status'] !== 'scheduled') respond(404, ['message' => 'Réunion introuvable ou annulée.']);
  if ($m[2] === 'cancel') { db()->prepare("UPDATE meeting_participants SET status='cancelled' WHERE meeting_id=? AND user_id=? AND status IN ('invited','registered')")->execute([$mt['id'], $u['id']]); respond(200, ['message' => 'Votre participation est annulée.']); }
  $cnt = db()->prepare("SELECT COUNT(*) FROM meeting_participants WHERE meeting_id=? AND status IN ('registered','attended') AND user_id<>?"); $cnt->execute([$mt['id'], $u['id']]);
  if ($mt['max_capacity'] !== null && (int)$cnt->fetchColumn() >= (int)$mt['max_capacity']) respond(409, ['message' => 'La réunion est complète.']);
  db()->prepare("INSERT INTO meeting_participants(meeting_id,user_id,status) VALUES(?,?,'registered') ON DUPLICATE KEY UPDATE status=IF(status='attended','attended','registered')")->execute([$mt['id'], $u['id']]);
  queueReminder('meeting', (int)$mt['id'], (int)$u['id'], (string)$mt['starts_at']); respond(200, ['message' => 'Participation confirmée. La salle s’ouvrira ' . (int)$mt['allow_early_minutes'] . ' minutes avant le début.']);
}
if (preg_match('#^/api/meetings/room/([a-f0-9]{8,40})$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT * FROM community_meetings WHERE room_code=?'); $q->execute([$m[1]]); $mt = $q->fetch(); if (!$mt) respond(404, ['message' => 'Salle introuvable.']);
  $mgr = userCan($u, 'meetings.manage') || (int)$mt['created_by'] === (int)$u['id'];
  $pq = db()->prepare('SELECT status FROM meeting_participants WHERE meeting_id=? AND user_id=?'); $pq->execute([$mt['id'], $u['id']]); $ps = $pq->fetchColumn();
  if (!$mgr && !in_array($ps, ['invited', 'registered', 'attended'], true)) respond(403, ['message' => 'Vous n’êtes pas inscrit(e) à cette réunion.']);
  [$from, $to] = meetingWindow($mt); $reason = null;
  if ($mt['status'] === 'cancelled') $reason = 'Cette réunion a été annulée.'; elseif (time() < $from) $reason = 'La salle ouvrira le ' . date('d/m/Y à H:i', $from) . '.'; elseif (time() > $to) $reason = 'Cette réunion est terminée.';
  respond(200, ['meeting' => ['id' => (int)$mt['id'], 'title' => $mt['title'], 'description' => $mt['description'], 'starts_at' => $mt['starts_at'], 'ends_at' => $mt['ends_at'], 'status' => $mt['status']],
    'can_join' => $reason === null, 'reason' => $reason, 'is_host' => $mgr, 'display_name' => $u['name'], 'room_code' => $mt['room_code'], 'ice' => iceServers(), 'external_url' => $mt['meeting_url'] ?: null, 'is_instant' => (bool)$mt['is_instant']]);
}
if (preg_match('#^/api/meetings/room/([a-f0-9]{8,40})/join$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT id,status FROM community_meetings WHERE room_code=?'); $q->execute([$m[1]]); $mt = $q->fetch(); if (!$mt || $mt['status'] !== 'scheduled') respond(404, ['message' => 'Salle introuvable.']);
  db()->prepare("INSERT INTO meeting_participants(meeting_id,user_id,status,joined_at) VALUES(?,?,'attended',NOW()) ON DUPLICATE KEY UPDATE status='attended', joined_at=COALESCE(joined_at,NOW())")->execute([$mt['id'], $u['id']]); respond(200, ['ok' => true]);
}
if ($path === '/api/admin/meetings' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'meetings.manage');
  $rows = db()->query("SELECT m.*,u.name host_name,(SELECT COUNT(*) FROM meeting_participants p WHERE p.meeting_id=m.id AND p.status IN ('registered','attended','invited')) invited_count,(SELECT COUNT(*) FROM meeting_participants p WHERE p.meeting_id=m.id AND p.status='attended') attended_count FROM community_meetings m LEFT JOIN users u ON u.id=m.created_by ORDER BY m.starts_at DESC LIMIT 300")->fetchAll();
  foreach ($rows as &$r) $r['room_url'] = '/room/' . $r['room_code']; respond(200, ['meetings' => $rows]);
}
function meetingValidate(array $b): array {
  $title = trim((string)($b['title'] ?? '')); $starts = dt((string)($b['starts_at'] ?? '')); $ends = dt((string)($b['ends_at'] ?? '')); $cap = ($b['max_capacity'] ?? '') === '' || ($b['max_capacity'] ?? null) === null ? null : (int)$b['max_capacity'];
  $early = max(0, min(120, (int)($b['allow_early_minutes'] ?? 15))); $url = trim((string)($b['meeting_url'] ?? ''));
  if (mb_strlen($title) < 3 || mb_strlen($title) > 190) respond(422, ['message' => 'Le titre doit contenir de 3 à 190 caractères.']); if (!$starts) respond(422, ['message' => 'Date de début invalide.']);
  if ($ends && strtotime($ends) <= strtotime($starts)) respond(422, ['message' => 'La fin doit être postérieure au début.']); if ($cap !== null && ($cap < 2 || $cap > 5000)) respond(422, ['message' => 'Capacité invalide (2 à 5000).']);
  if ($url !== '' && !preg_match('#^https://#i', $url)) respond(422, ['message' => 'Le lien externe doit commencer par https://']);
  return ['title' => $title, 'description' => trim((string)($b['description'] ?? '')) ?: null, 'starts_at' => $starts, 'ends_at' => $ends, 'max_capacity' => $cap, 'allow_early_minutes' => $early, 'meeting_url' => $url];
}
if ($path === '/api/admin/meetings' && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'meetings.manage'); $d = meetingValidate($body); $room = bin2hex(random_bytes(8)); $all = (bool)($body['invite_all'] ?? true);
  db()->prepare("INSERT INTO community_meetings(title,description,starts_at,ends_at,meeting_url,max_capacity,status,created_by,room_code,allow_early_minutes) VALUES(?,?,?,?,?,?, 'scheduled',?,?,?)")
    ->execute([$d['title'], $d['description'], $d['starts_at'], $d['ends_at'], $d['meeting_url'], $d['max_capacity'], $u['id'], $room, $d['allow_early_minutes']]);
  $id = (int)db()->lastInsertId(); $ids = [];
  db()->prepare("INSERT INTO meeting_participants(meeting_id,user_id,status) VALUES(?,?,'registered') ON DUPLICATE KEY UPDATE status='registered'")->execute([$id, $u['id']]);
  if ($all) { $pi = db()->prepare("INSERT IGNORE INTO meeting_participants(meeting_id,user_id,status) VALUES(?,?,'invited')"); $mi = db()->prepare("INSERT IGNORE INTO meeting_invitations(meeting_id,user_id,email,status) VALUES(?,?,?,'queued')");
    foreach (activeMemberRows() as $mem) { if ((int)$mem['id'] === (int)$u['id']) continue; $pi->execute([$id, $mem['id']]); $mi->execute([$id, $mem['id'], $mem['email']]); queueReminder('meeting', $id, (int)$mem['id'], (string)$d['starts_at']); $ids[] = (int)$mem['id']; } }
  notifyMany($ids, 'Nouvelle réunion : ' . $d['title'], date('d/m/Y H:i', strtotime((string)$d['starts_at'])) . ' - salle disponible dans l’application.', 'events');
  auditLog((int)$u['id'], 'meeting.create', 'community_meetings', ['id' => $id]); respond(201, ['id' => $id, 'room_code' => $room, 'message' => 'Réunion créée : sa salle dédiée est prête.' . ($all ? ' Les membres ont été invités.' : '')]);
}
if (preg_match('#^/api/admin/meetings/(\d+)$#', $path, $m) && in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
  $u = authenticatedUser(); requirePerm($u, 'meetings.manage'); $mt = meetingLoad((int)$m[1]); if (!$mt) respond(404, ['message' => 'Réunion introuvable.']);
  $ids = db()->prepare("SELECT user_id FROM meeting_participants WHERE meeting_id=? AND status IN ('invited','registered','attended')"); $ids->execute([$mt['id']]); $people = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN));
  if ($method === 'PATCH') { $s = (string)($body['status'] ?? ''); if (!in_array($s, ['scheduled', 'cancelled', 'completed'], true)) respond(422, ['message' => 'Statut invalide.']);
    db()->prepare('UPDATE community_meetings SET status=? WHERE id=?')->execute([$s, $mt['id']]); if ($s === 'cancelled' && $mt['status'] !== 'cancelled') notifyMany($people, 'Réunion annulée : ' . $mt['title'], 'La salle est fermée.', 'events');
    respond(200, ['message' => $s === 'cancelled' ? 'Réunion annulée ; les participants ont été prévenus.' : 'Statut mis à jour.']); }
  if ($method === 'PUT') { $d = meetingValidate($body); db()->prepare('UPDATE community_meetings SET title=?,description=?,starts_at=?,ends_at=?,meeting_url=?,max_capacity=?,allow_early_minutes=? WHERE id=?')
      ->execute([$d['title'], $d['description'], $d['starts_at'], $d['ends_at'], $d['meeting_url'], $d['max_capacity'], $d['allow_early_minutes'], $mt['id']]);
    if ($mt['starts_at'] !== $d['starts_at']) { notifyMany($people, 'Réunion déplacée : ' . $d['title'], 'Nouvelle date : ' . date('d/m/Y H:i', strtotime((string)$d['starts_at'])), 'events'); foreach ($people as $pid) queueReminder('meeting', (int)$mt['id'], $pid, (string)$d['starts_at']); }
    respond(200, ['message' => 'Réunion mise à jour.']); }
  $parts = db()->prepare('SELECT * FROM meeting_participants WHERE meeting_id=?'); $parts->execute([$mt['id']]); $invs = db()->prepare('SELECT * FROM meeting_invitations WHERE meeting_id=?'); $invs->execute([$mt['id']]);
  trashPut('meeting', (string)$mt['id'], $mt['title'], [['table' => 'community_meetings', 'rows' => [$mt]], ['table' => 'meeting_participants', 'rows' => $parts->fetchAll()], ['table' => 'meeting_invitations', 'rows' => $invs->fetchAll()]], (int)$u['id']);
  foreach (['meeting_participants', 'meeting_invitations'] as $t) db()->prepare("DELETE FROM $t WHERE meeting_id=?")->execute([$mt['id']]);
  db()->prepare("DELETE FROM reminder_queue WHERE entity_type='meeting' AND entity_id=?")->execute([$mt['id']]); db()->prepare('DELETE FROM community_meetings WHERE id=?')->execute([$mt['id']]);
  respond(200, ['message' => 'Réunion supprimée (restaurable pendant ' . TRASH_RETENTION_DAYS . ' jours).']);
}
if (preg_match('#^/api/admin/meetings/(\d+)/participants$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'meetings.manage');
  $q = db()->prepare('SELECT u.id,u.name,u.email,p.status,p.joined_at FROM meeting_participants p JOIN users u ON u.id=p.user_id WHERE p.meeting_id=? ORDER BY p.status=\'attended\' DESC,u.name'); $q->execute([(int)$m[1]]); respond(200, ['participants' => $q->fetchAll()]);
}
