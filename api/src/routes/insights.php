<?php
declare(strict_types=1);
/** Recherche globale, rapports de gestion de la communauté, paramètres personnels du membre. */

/* ---------------- RECHERCHE GLOBALE ---------------- */
if ($path === '/api/search' && $method === 'GET') {
  $u = authenticatedUser(); $term = trim((string)($_GET['q'] ?? '')); if (mb_strlen($term) < 2) respond(200, ['results' => []]);
  $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%'; $uid = (int)$u['id']; $res = []; $perms = effectivePermissions($u); $isStaff = in_array($u['role'], ['super_admin', 'admin', 'moderator'], true);
  $run = function (string $sql, array $args) { $q = db()->prepare($sql); $q->execute($args); return $q->fetchAll(); };
  $vis = $isStaff ? "1=1" : "(p.visibility IN ('public','members') OR p.visibility IS NULL)";
  foreach ($run("SELECT u.id,u.name,p.profession,p.city FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.status='active' AND $vis AND (u.name LIKE ? OR p.profession LIKE ? OR p.city LIKE ?) ORDER BY u.name LIMIT 6", [$like, $like, $like]) as $r)
    $res[] = ['type' => 'member', 'id' => (int)$r['id'], 'title' => $r['name'], 'subtitle' => trim(($r['profession'] ?: 'Membre') . ($r['city'] ? ' · ' . $r['city'] : ''))];
  if ($perms['events.view'] ?? false) foreach ($run("SELECT id,title,location,starts_at FROM events WHERE status IN ('published','cancelled') AND (visibility<>'private' OR ?) AND (title LIKE ? OR location LIKE ?) ORDER BY starts_at DESC LIMIT 5", [$perms['events.manage'] ? 1 : 0, $like, $like]) as $r)
    $res[] = ['type' => 'event', 'id' => (int)$r['id'], 'title' => $r['title'], 'subtitle' => date('d/m/Y H:i', strtotime((string)$r['starts_at'])) . ($r['location'] ? ' · ' . $r['location'] : '')];
  if ($perms['meetings.join'] ?? false) foreach ($run("SELECT m.id,m.title,m.starts_at FROM community_meetings m WHERE m.status<>'cancelled' AND m.title LIKE ? AND (? OR EXISTS(SELECT 1 FROM meeting_participants p WHERE p.meeting_id=m.id AND p.user_id=?)) ORDER BY m.starts_at DESC LIMIT 5", [$like, $perms['meetings.manage'] ? 1 : 0, $uid]) as $r)
    $res[] = ['type' => 'meeting', 'id' => (int)$r['id'], 'title' => $r['title'], 'subtitle' => 'Réunion · ' . date('d/m/Y H:i', strtotime((string)$r['starts_at']))];
  foreach ($run("SELECT c.id,c.type,c.title,(SELECT u2.name FROM conversation_members x JOIN users u2 ON u2.id=x.user_id WHERE x.conversation_id=c.id AND x.user_id<>? AND c.type='direct' LIMIT 1) dn FROM conversations c JOIN conversation_members cm ON cm.conversation_id=c.id AND cm.user_id=? AND cm.left_at IS NULL WHERE c.deleted_at IS NULL HAVING (c.type='group' AND c.title LIKE ?) OR (c.type='direct' AND dn LIKE ?) LIMIT 6", [$uid, $uid, $like, $like]) as $r)
    $res[] = ['type' => 'chat', 'id' => (int)$r['id'], 'title' => $r['type'] === 'group' ? $r['title'] : $r['dn'], 'subtitle' => $r['type'] === 'group' ? 'Groupe' : 'Discussion privée'];
  if ($perms['documents.view'] ?? false) foreach ($run("SELECT id,title,category FROM documents WHERE (visibility IN ('public','members') OR ?) AND (title LIKE ? OR category LIKE ?) ORDER BY id DESC LIMIT 5", [$perms['documents.manage'] ? 1 : 0, $like, $like]) as $r)
    $res[] = ['type' => 'document', 'id' => (int)$r['id'], 'title' => $r['title'], 'subtitle' => 'Document' . ($r['category'] ? ' · ' . $r['category'] : '')];
  foreach ($run("SELECT id,title FROM courses WHERE status='published' AND title LIKE ? LIMIT 5", [$like]) as $r) $res[] = ['type' => 'course', 'id' => (int)$r['id'], 'title' => $r['title'], 'subtitle' => 'Formation'];
  if ($perms['polls.vote'] ?? false) foreach ($run('SELECT id,question,status FROM polls WHERE question LIKE ? ORDER BY id DESC LIMIT 4', [$like]) as $r) $res[] = ['type' => 'poll', 'id' => (int)$r['id'], 'title' => $r['question'], 'subtitle' => 'Sondage · ' . ($r['status'] === 'open' ? 'ouvert' : 'clos')];
  foreach ($run('SELECT id,subject,status FROM tickets WHERE (user_id=? OR ?) AND subject LIKE ? ORDER BY id DESC LIMIT 4', [$uid, ($perms['support.manage'] ?? false) ? 1 : 0, $like]) as $r) $res[] = ['type' => 'ticket', 'id' => (int)$r['id'], 'title' => $r['subject'], 'subtitle' => 'Demande d’assistance'];
  respond(200, ['results' => $res, 'query' => $term]);
}

/* ---------------- RAPPORTS ---------------- */
function repScalar(string $sql, array $a = []) { $q = db()->prepare($sql); $q->execute($a); return $q->fetchColumn(); }
function repRows(string $sql, array $a = []): array { $q = db()->prepare($sql); $q->execute($a); return $q->fetchAll(); }
if ($path === '/api/admin/reports' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'reports.view'); $days = in_array((int)($_GET['days'] ?? 30), [7, 30, 90, 365], true) ? (int)$_GET['days'] : 30; $since = date('Y-m-d H:i:s', time() - $days * 86400); $prev = date('Y-m-d H:i:s', time() - 2 * $days * 86400);
  $statusCounts = repRows("SELECT status,COUNT(*) c FROM users WHERE status<>'deleted' GROUP BY status");
  $newNow = (int)repScalar("SELECT COUNT(*) FROM users WHERE created_at>=?", [$since]); $newPrev = (int)repScalar("SELECT COUNT(*) FROM users WHERE created_at>=? AND created_at<?", [$prev, $since]);
  $evTotal = (int)repScalar("SELECT COUNT(*) FROM events WHERE status='published' AND starts_at>=?", [$since]);
  $regs = (int)repScalar("SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id=r.event_id WHERE r.status IN ('registered','attended') AND e.starts_at>=? AND e.starts_at<NOW()", [$since]);
  $att = (int)repScalar("SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id=r.event_id WHERE r.status='attended' AND e.starts_at>=?", [$since]);
  $mt = (int)repScalar("SELECT COUNT(*) FROM community_meetings WHERE status<>'cancelled' AND starts_at>=? AND starts_at<NOW()", [$since]);
  $mtInv = (int)repScalar("SELECT COUNT(*) FROM meeting_participants p JOIN community_meetings m ON m.id=p.meeting_id WHERE m.starts_at>=? AND m.starts_at<NOW() AND p.status IN ('registered','attended','invited')", [$since]);
  $mtAtt = (int)repScalar("SELECT COUNT(*) FROM meeting_participants p JOIN community_meetings m ON m.id=p.meeting_id WHERE m.starts_at>=? AND p.status='attended'", [$since]);
  $tk = repRows("SELECT status,COUNT(*) c FROM tickets WHERE created_at>=? GROUP BY status", [$since]);
  $out = ['days' => $days, 'generated_at' => date('c'),
    'kpis' => ['members_total' => (int)repScalar("SELECT COUNT(*) FROM users WHERE status<>'deleted'"), 'members_active' => (int)repScalar("SELECT COUNT(*) FROM users WHERE status='active'"), 'members_pending' => (int)repScalar("SELECT COUNT(*) FROM users WHERE status='pending'"),
      'new_members' => $newNow, 'new_members_prev' => $newPrev, 'memberships_active' => (int)repScalar("SELECT COUNT(*) FROM memberships WHERE status='active' AND (expires_at IS NULL OR expires_at>=CURDATE())"),
      'events' => $evTotal, 'event_registrations' => $regs, 'event_attendance' => $att, 'meetings' => $mt, 'meeting_invited' => $mtInv, 'meeting_attended' => $mtAtt,
      'groups' => (int)repScalar("SELECT COUNT(*) FROM conversations WHERE type='group' AND deleted_at IS NULL"), 'messages' => (int)repScalar("SELECT COUNT(*) FROM messages WHERE kind<>'system' AND created_at>=?", [$since]),
      'tickets_open' => (int)repScalar("SELECT COUNT(*) FROM tickets WHERE status IN ('open','in_progress')"), 'tickets_avg_hours' => round((float)repScalar("SELECT AVG(TIMESTAMPDIFF(HOUR,created_at,closed_at)) FROM tickets WHERE closed_at IS NOT NULL AND created_at>=?", [$since]), 1),
      'enrollments' => (int)repScalar('SELECT COUNT(*) FROM course_enrollments WHERE enrolled_at>=?', [$since]), 'completions' => (int)repScalar('SELECT COUNT(*) FROM course_enrollments WHERE completed_at>=?', [$since]), 'certificates' => (int)repScalar('SELECT COUNT(*) FROM certificates WHERE issued_at>=?', [$since]),
      'polls' => (int)repScalar('SELECT COUNT(*) FROM polls WHERE created_at>=?', [$since]), 'votes' => (int)repScalar('SELECT COUNT(*) FROM poll_votes WHERE created_at>=?', [$since]), 'posts' => (int)repScalar("SELECT COUNT(*) FROM posts WHERE status='published' AND created_at>=?", [$since]),
      'reports_pending' => (int)repScalar("SELECT COUNT(*) FROM message_reports WHERE status='pending'")],
    'revenue' => repRows("SELECT currency,SUM(amount) total,COUNT(*) payments FROM payments WHERE status='approved' AND created_at>=? GROUP BY currency", [$since]),
    'series' => [
      'new_members_by_day' => repRows('SELECT DATE(created_at) d,COUNT(*) c FROM users WHERE created_at>=? GROUP BY DATE(created_at) ORDER BY d', [$since]),
      'members_by_month' => repRows("SELECT DATE_FORMAT(created_at,'%Y-%m') m,COUNT(*) c FROM users WHERE created_at>=DATE_SUB(CURDATE(),INTERVAL 11 MONTH) GROUP BY m ORDER BY m"),
      'revenue_by_month' => repRows("SELECT DATE_FORMAT(created_at,'%Y-%m') m,currency,SUM(amount) t FROM payments WHERE status='approved' AND created_at>=DATE_SUB(CURDATE(),INTERVAL 11 MONTH) GROUP BY m,currency ORDER BY m"),
      'messages_by_day' => repRows("SELECT DATE(created_at) d,COUNT(*) c FROM messages WHERE kind<>'system' AND created_at>=? GROUP BY DATE(created_at) ORDER BY d", [$since]),
      'members_by_status' => $statusCounts, 'members_by_role' => repRows("SELECT role,COUNT(*) c FROM users WHERE status<>'deleted' GROUP BY role"),
      'members_by_country' => repRows("SELECT COALESCE(c.name,p.country_code,'Non renseigné') label,COUNT(*) c FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id LEFT JOIN countries c ON c.iso_code=p.country_code WHERE u.status<>'deleted' GROUP BY label ORDER BY c DESC LIMIT 10"),
      'members_by_branch' => repRows("SELECT b.name label,COUNT(*) c FROM branch_members bm JOIN branches b ON b.id=bm.branch_id GROUP BY b.id ORDER BY c DESC LIMIT 10"),
      'top_events' => repRows("SELECT e.title label,e.starts_at,COUNT(r.user_id) registered,SUM(r.status='attended') attended,e.max_capacity FROM events e LEFT JOIN event_registrations r ON r.event_id=e.id AND r.status<>'cancelled' WHERE e.status='published' AND e.starts_at>=? GROUP BY e.id ORDER BY registered DESC LIMIT 8", [$since]),
      'tickets_by_status' => $tk, 'tickets_by_category' => repRows('SELECT category label,COUNT(*) c FROM tickets WHERE created_at>=? GROUP BY category ORDER BY c DESC', [$since]),
      'top_groups' => repRows("SELECT c.title label,COUNT(m.id) c FROM conversations c JOIN messages m ON m.conversation_id=c.id AND m.kind<>'system' AND m.created_at>=? WHERE c.type='group' AND c.deleted_at IS NULL GROUP BY c.id ORDER BY c DESC LIMIT 8", [$since]),
      'courses' => repRows('SELECT co.title label,COUNT(e.id) enrolled,SUM(e.completed_at IS NOT NULL) completed FROM courses co LEFT JOIN course_enrollments e ON e.course_id=co.id GROUP BY co.id ORDER BY enrolled DESC LIMIT 8')]];
  respond(200, $out);
}
if ($path === '/api/admin/reports/export' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'reports.export'); $set = (string)($_GET['dataset'] ?? '');
  $sqls = ['members' => "SELECT u.id,u.name,u.email,u.role,u.status,p.profession,p.country_code,p.city,u.created_at FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.status<>'deleted' ORDER BY u.id",
    'events' => "SELECT e.id,e.title,e.starts_at,e.location,e.status,e.max_capacity,(SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status IN ('registered','attended')) inscrits,(SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='attended') presents FROM events e ORDER BY e.starts_at DESC",
    'payments' => "SELECT p.id,u.name,u.email,p.amount,p.currency,p.method,p.reference,p.status,p.created_at FROM payments p JOIN users u ON u.id=p.user_id ORDER BY p.id DESC",
    'tickets' => "SELECT t.id,u.name,t.subject,t.category,t.priority,t.status,t.created_at,t.closed_at FROM tickets t JOIN users u ON u.id=t.user_id ORDER BY t.id DESC",
    'meetings' => "SELECT m.id,m.title,m.starts_at,m.status,(SELECT COUNT(*) FROM meeting_participants p WHERE p.meeting_id=m.id AND p.status IN ('invited','registered','attended')) invites,(SELECT COUNT(*) FROM meeting_participants p WHERE p.meeting_id=m.id AND p.status='attended') presents FROM community_meetings m ORDER BY m.starts_at DESC"];
  if (!isset($sqls[$set])) respond(422, ['message' => 'Jeu de données inconnu.']);
  $rows = db()->query($sqls[$set])->fetchAll(); auditLog((int)$u['id'], 'report.export', 'reports', ['dataset' => $set]);
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="g10-' . $set . '-' . date('Ymd') . '.csv"'); echo "\xEF\xBB\xBF"; $o = fopen('php://output', 'w');
  if ($rows) { fputcsv($o, array_keys($rows[0]), ';'); foreach ($rows as $r) fputcsv($o, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r), ';'); } fclose($o); exit;
}

/* ---------------- PARAMÈTRES PERSONNELS ---------------- */
function defaultUserSettings(): array {
  return ['theme' => 'system', 'accent' => '#6366f1', 'density' => 'comfortable', 'font_size' => 'md', 'language' => 'fr', 'timezone' => 'Africa/Tunis', 'start_page' => 'home',
    'radius' => 'normal', 'font_scale' => 100, 'sidebar' => 'adaptive', 'quick_replies' => [], 'date_format' => 'auto', 'time_format' => 'auto', 'week_start' => 'auto', 'number_format' => 'auto', 'sound' => 'chime', 'volume' => 70, 'reduce_motion' => false, 'high_contrast' => false,
    'notifications' => ['system' => true, 'events' => true, 'groups' => true, 'support' => true, 'community' => true, 'email' => true],
    'privacy' => ['allow_dm' => 'everyone', 'show_online' => true, 'profile_visibility' => 'members']];
}
if ($path === '/api/me/settings' && $method === 'GET') {
  $u = authenticatedUser(); $userSettingsRaw = userSettings((int)$u['id']); $s = array_replace_recursive(defaultUserSettings(), $userSettingsRaw);
  $p = db()->prepare('SELECT visibility FROM user_profiles WHERE user_id=?'); $p->execute([$u['id']]); if ($v = $p->fetchColumn()) $s['privacy']['profile_visibility'] = $v;
  $en = db()->query("SELECT setting_value FROM app_settings WHERE setting_key='enabled_timezones'")->fetchColumn(); $zones = $en ? json_decode((string)$en, true) : ['Africa/Tunis', 'Europe/Paris', 'Europe/London', 'Africa/Algiers', 'Africa/Casablanca', 'America/Montreal', 'America/New_York', 'Asia/Dubai', 'UTC'];
  if (empty($userSettingsRaw['timezone'])) $s['timezone'] = communityTimezone();
  respond(200, ['settings' => $s, 'timezones' => $zones, 'community_timezone' => communityTimezone()]);
}
if ($path === '/api/me/settings' && $method === 'PUT') {
  $u = authenticatedUser(); $in = (array)($body['settings'] ?? []); $cur = array_replace_recursive(defaultUserSettings(), userSettings((int)$u['id'])); $d = defaultUserSettings();
  $enum = ['theme' => ['light', 'dark', 'system'], 'density' => ['comfortable', 'compact', 'airy'], 'font_size' => ['sm', 'md', 'lg'], 'language' => ['fr', 'en', 'ar'], 'start_page' => ['home', 'feed', 'events', 'groups', 'academy'], 'radius' => ['sharp', 'normal', 'round'], 'sidebar' => ['adaptive', 'icons'], 'date_format' => ['auto', 'dmy', 'mdy', 'ymd'], 'time_format' => ['auto', '24h', '12h'], 'week_start' => ['auto', 'mon', 'sun', 'sat'], 'number_format' => ['auto', 'fr', 'en'], 'sound' => ['none', 'chime', 'bell', 'pop', 'digital', 'soft', 'alert', 'custom']];
  foreach ($enum as $k => $allowed) if (isset($in[$k])) { if (!in_array($in[$k], $allowed, true)) respond(422, ['message' => "Valeur invalide pour « $k »."]); $cur[$k] = $in[$k]; }
  if (isset($in['font_scale'])) $cur['font_scale'] = max(80, min(130, (int)$in['font_scale']));
  if (isset($in['quick_replies']) && is_array($in['quick_replies'])) $cur['quick_replies'] = array_slice(array_values(array_filter(array_map(fn($x) => mb_substr(trim((string)$x), 0, 300), $in['quick_replies']), fn($x) => $x !== '')), 0, 30);
  if (isset($in['volume'])) $cur['volume'] = max(0, min(100, (int)$in['volume']));
  foreach (['reduce_motion', 'high_contrast'] as $bk) if (isset($in[$bk])) $cur[$bk] = (bool)$in[$bk];
  if (isset($in['accent'])) { if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$in['accent'])) respond(422, ['message' => 'Couleur invalide.']); $cur['accent'] = strtolower($in['accent']); }
  if (isset($in['timezone'])) { if (!in_array($in['timezone'], timezone_identifiers_list(), true)) respond(422, ['message' => 'Fuseau horaire invalide.']); $cur['timezone'] = $in['timezone']; }
  foreach (array_keys($d['notifications']) as $k) if (isset($in['notifications'][$k])) $cur['notifications'][$k] = (bool)$in['notifications'][$k];
  if (isset($in['privacy']['allow_dm'])) { if (!in_array($in['privacy']['allow_dm'], ['everyone', 'nobody'], true)) respond(422, ['message' => 'Valeur invalide.']); $cur['privacy']['allow_dm'] = $in['privacy']['allow_dm']; }
  if (isset($in['privacy']['show_online'])) $cur['privacy']['show_online'] = (bool)$in['privacy']['show_online'];
  if (isset($in['privacy']['profile_visibility'])) { if (!in_array($in['privacy']['profile_visibility'], ['public', 'members', 'private'], true)) respond(422, ['message' => 'Visibilité invalide.']); $cur['privacy']['profile_visibility'] = $in['privacy']['profile_visibility'];
    db()->prepare('UPDATE user_profiles SET visibility=? WHERE user_id=?')->execute([$in['privacy']['profile_visibility'], $u['id']]); }
  db()->prepare('INSERT INTO user_settings(user_id,settings) VALUES(?,?) ON DUPLICATE KEY UPDATE settings=VALUES(settings)')->execute([$u['id'], json_encode($cur, JSON_UNESCAPED_UNICODE)]);
  respond(200, ['message' => 'Paramètres enregistrés.', 'settings' => $cur]);
}
if ($path === '/api/me/password' && $method === 'POST') {
  $u = authenticatedUser(); $cur = (string)($body['current_password'] ?? ''); $new = (string)($body['new_password'] ?? '');
  $q = db()->prepare('SELECT password_hash FROM users WHERE id=?'); $q->execute([$u['id']]); if (!password_verify($cur, (string)$q->fetchColumn())) respond(403, ['message' => 'Mot de passe actuel incorrect.']);
  if (strlen($new) < 12 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) respond(422, ['message' => 'Le nouveau mot de passe doit contenir au moins 12 caractères, une lettre et un chiffre.']);
  db()->prepare('UPDATE users SET password_hash=?, must_change_password=0 WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), $u['id']]);
  $tok = hash('sha256', (string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''))));
  db()->prepare('DELETE FROM user_sessions WHERE user_id=? AND token_hash<>?')->execute([$u['id'], $tok]); auditLog((int)$u['id'], 'user.password_change', 'users', []);
  respond(200, ['message' => 'Mot de passe modifié. Vos autres appareils ont été déconnectés.']);
}
if ($path === '/api/me/sessions' && $method === 'GET') {
  $u = authenticatedUser(); $tok = hash('sha256', (string)preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''))));
  $q = db()->prepare('SELECT id,created_at,expires_at,(token_hash=?) current FROM user_sessions WHERE user_id=? AND expires_at>NOW() ORDER BY id DESC'); $q->execute([$tok, $u['id']]); respond(200, ['sessions' => $q->fetchAll()]);
}
if (preg_match('#^/api/me/sessions/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(); db()->prepare('DELETE FROM user_sessions WHERE id=? AND user_id=?')->execute([(int)$m[1], $u['id']]); respond(200, ['message' => 'Appareil déconnecté.']);
}
