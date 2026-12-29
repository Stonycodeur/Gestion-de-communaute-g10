<?php
declare(strict_types=1);
/** Centre d'assistance : tickets, échanges, FAQ. */
const TICKET_STATUS = ['open', 'in_progress', 'resolved', 'closed'];
function supportStaffIds(): array { return db()->query("SELECT id FROM users WHERE status='active' AND role IN ('super_admin','admin','moderator')")->fetchAll(PDO::FETCH_COLUMN); }
function supportTicket(int $id): ?array {
  $q = db()->prepare('SELECT t.*,u.name requester_name,u.email requester_email,a.name assigned_name FROM tickets t JOIN users u ON u.id=t.user_id LEFT JOIN users a ON a.id=t.assigned_to WHERE t.id=?'); $q->execute([$id]); return $q->fetch() ?: null;
}

if ($path === '/api/support/info' && $method === 'GET') {
  authenticatedUser();
  $s = []; foreach (db()->query("SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN ('support_email','support_phone','support_hours')")->fetchAll() as $r) $s[$r['setting_key']] = $r['setting_value'];
  respond(200, ['email' => $s['support_email'] ?? null, 'phone' => $s['support_phone'] ?? null, 'hours' => $s['support_hours'] ?? null, 'faq' => [
    ['q' => 'Comment activer mon adhésion ?', 'a' => 'Ouvrez « Mon adhésion », choisissez une formule et envoyez votre preuve de paiement. Un administrateur la valide, puis votre espace complet s’ouvre.'],
    ['q' => 'Comment obtenir ma carte membre ?', 'a' => 'Votre carte est délivrée par l’administration dès que votre adhésion est active. Elle apparaît ensuite dans « Ma carte membre » avec un QR-code de vérification.'],
    ['q' => 'Comment créer un groupe de discussion ?', 'a' => 'Dans « Groupes & discussions », touchez « Nouveau groupe », choisissez les participants et un nom. Vous en devenez administrateur et pouvez nommer d’autres administrateurs.'],
    ['q' => 'Comment rejoindre une réunion en ligne ?', 'a' => 'Dans « Réunions », inscrivez-vous puis ouvrez la salle : elle s’ouvre quelques minutes avant l’heure prévue.'],
    ['q' => 'J’ai supprimé quelque chose par erreur.', 'a' => 'Contactez l’assistance en indiquant l’élément concerné : le super-administrateur peut restaurer les données supprimées pendant 90 jours.'],
    ['q' => 'Comment modifier mes informations personnelles ?', 'a' => '« Mon profil » pour votre identité et « Paramètres » pour l’affichage, les notifications et la confidentialité.'],
  ]]);
}
if ($path === '/api/support/tickets' && $method === 'GET') {
  $u = authenticatedUser(); $all = ($_GET['scope'] ?? '') === 'all' && userCan($u, 'support.manage');
  $where = $all ? '1=1' : 't.user_id=?'; $args = $all ? [] : [$u['id']];
  $st = (string)($_GET['status'] ?? ''); if (in_array($st, TICKET_STATUS, true)) { $where .= ' AND t.status=?'; $args[] = $st; }
  $term = trim((string)($_GET['q'] ?? '')); if ($term !== '') { $where .= ' AND (t.subject LIKE ? OR u.name LIKE ?)'; $args[] = "%$term%"; $args[] = "%$term%"; }
  $q = db()->prepare("SELECT t.id,t.subject,t.category,t.priority,t.status,t.created_at,t.updated_at,u.name requester_name,a.name assigned_name,(SELECT COUNT(*) FROM ticket_messages x WHERE x.ticket_id=t.id) replies FROM tickets t JOIN users u ON u.id=t.user_id LEFT JOIN users a ON a.id=t.assigned_to WHERE $where ORDER BY FIELD(t.status,'open','in_progress','resolved','closed'), t.updated_at DESC LIMIT 200");
  $q->execute($args); $counts = $all ? db()->query('SELECT status,COUNT(*) c FROM tickets GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
  respond(200, ['tickets' => $q->fetchAll(), 'counts' => $counts, 'can_manage' => userCan($u, 'support.manage')]);
}
if ($path === '/api/support/tickets' && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'support.create');
  $subject = trim((string)($body['subject'] ?? '')); $desc = trim((string)($body['description'] ?? '')); $cat = (string)($body['category'] ?? 'general'); $prio = (string)($body['priority'] ?? 'normal');
  if (!in_array($cat, ['general', 'account', 'membership', 'payment', 'technical', 'data_restore', 'other'], true)) $cat = 'general';
  if (!in_array($prio, ['low', 'normal', 'high', 'urgent'], true)) $prio = 'normal';
  if (mb_strlen($subject) < 4 || mb_strlen($subject) > 190) respond(422, ['message' => 'Le sujet doit contenir de 4 à 190 caractères.']);
  if (mb_strlen($desc) < 10 || mb_strlen($desc) > 5000) respond(422, ['message' => 'Décrivez votre demande (10 à 5000 caractères).']);
  $recent = (int)db()->query('SELECT COUNT(*) FROM tickets WHERE user_id=' . (int)$u['id'] . " AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)")->fetchColumn();
  if ($recent >= 5) respond(429, ['message' => 'Vous avez créé trop de demandes récemment. Réessayez plus tard.']);
  db()->prepare('INSERT INTO tickets(user_id,subject,description,priority,status,category) VALUES(?,?,?,?,\'open\',?)')->execute([$u['id'], $subject, $desc, $prio, $cat]);
  $id = (int)db()->lastInsertId(); notifyMany(supportStaffIds(), 'Nouvelle demande d’assistance', $u['name'] . ' : ' . $subject, 'support', '/{space}/support?ticket=' . $id);
  respond(201, ['id' => $id, 'message' => 'Votre demande a été envoyée. Vous serez notifié(e) de la réponse.']);
}
if (preg_match('#^/api/support/tickets/(\d+)$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $t = supportTicket((int)$m[1]); $mgr = userCan($u, 'support.manage');
  if (!$t || ((int)$t['user_id'] !== (int)$u['id'] && !$mgr)) respond(404, ['message' => 'Demande introuvable.']);
  $q = db()->prepare('SELECT x.id,x.body,x.is_staff,x.created_at,x.user_id,u.name author FROM ticket_messages x JOIN users u ON u.id=x.user_id WHERE x.ticket_id=? ORDER BY x.id'); $q->execute([$t['id']]);
  $staff = $mgr ? db()->query("SELECT id,name FROM users WHERE status='active' AND role IN ('super_admin','admin','moderator') ORDER BY name")->fetchAll() : [];
  respond(200, ['ticket' => $t, 'messages' => $q->fetchAll(), 'can_manage' => $mgr, 'staff' => $staff]);
}
if (preg_match('#^/api/support/tickets/(\d+)/messages$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $t = supportTicket((int)$m[1]); $mgr = userCan($u, 'support.manage'); $own = $t && (int)$t['user_id'] === (int)$u['id'];
  if (!$t || (!$own && !$mgr)) respond(404, ['message' => 'Demande introuvable.']);
  if ($t['status'] === 'closed') respond(409, ['message' => 'Cette demande est clôturée. Ouvrez-en une nouvelle si besoin.']);
  $text = trim((string)($body['body'] ?? '')); if ($text === '' || mb_strlen($text) > 5000) respond(422, ['message' => 'Message invalide (1 à 5000 caractères).']);
  $staffReply = $mgr && !$own; db()->prepare('INSERT INTO ticket_messages(ticket_id,user_id,body,is_staff) VALUES(?,?,?,?)')->execute([$t['id'], $u['id'], $text, (int)$staffReply]);
  $new = $staffReply ? ($t['status'] === 'open' ? 'in_progress' : $t['status']) : ($t['status'] === 'resolved' ? 'open' : $t['status']);
  db()->prepare('UPDATE tickets SET status=?, assigned_to=COALESCE(assigned_to,?), updated_at=NOW() WHERE id=?')->execute([$new, $staffReply ? $u['id'] : null, $t['id']]);
  if ($staffReply) notifyUser((int)$t['user_id'], 'Réponse à votre demande', $t['subject'], 'support', '/{space}/support?ticket=' . (int)$t['id']);
  else notifyMany($t['assigned_to'] ? [(int)$t['assigned_to']] : supportStaffIds(), 'Nouvelle réponse de ' . $u['name'], $t['subject'], 'support', '/{space}/support?ticket=' . (int)$t['id']);
  respond(201, ['message' => 'Message envoyé.']);
}
if (preg_match('#^/api/support/tickets/(\d+)$#', $path, $m) && $method === 'PATCH') {
  $u = authenticatedUser(); $t = supportTicket((int)$m[1]); $mgr = userCan($u, 'support.manage'); $own = $t && (int)$t['user_id'] === (int)$u['id'];
  if (!$t || (!$own && !$mgr)) respond(404, ['message' => 'Demande introuvable.']);
  $set = []; $args = [];
  if (isset($body['status'])) { $s = (string)$body['status']; if (!in_array($s, TICKET_STATUS, true)) respond(422, ['message' => 'Statut invalide.']);
    if (!$mgr && $s !== 'closed') respond(403, ['message' => 'Vous pouvez seulement clôturer votre demande.']);
    $set[] = 'status=?'; $args[] = $s; if (in_array($s, ['resolved', 'closed'], true)) $set[] = 'closed_at=NOW()'; else $set[] = 'closed_at=NULL'; }
  if ($mgr && isset($body['priority'])) { if (!in_array($body['priority'], ['low', 'normal', 'high', 'urgent'], true)) respond(422, ['message' => 'Priorité invalide.']); $set[] = 'priority=?'; $args[] = $body['priority']; }
  if ($mgr && array_key_exists('assigned_to', $body)) { $set[] = 'assigned_to=?'; $args[] = $body['assigned_to'] ? (int)$body['assigned_to'] : null; }
  if (!$set) respond(422, ['message' => 'Aucune modification.']); $args[] = $t['id'];
  db()->prepare('UPDATE tickets SET ' . implode(',', $set) . ',updated_at=NOW() WHERE id=?')->execute($args);
  if ($mgr && !$own && isset($body['status'])) notifyUser((int)$t['user_id'], 'Votre demande est « ' . ['open' => 'ouverte', 'in_progress' => 'en cours de traitement', 'resolved' => 'résolue', 'closed' => 'clôturée'][$body['status']] . ' »', $t['subject'], 'support');
  respond(200, ['message' => 'Demande mise à jour.']);
}
