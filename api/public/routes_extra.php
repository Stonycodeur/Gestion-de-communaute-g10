<?php
declare(strict_types=1);
/**
 * Routes complémentaires, chargées AVANT les routes historiques de index.php (elles ont donc priorité).
 * Partage $path, $method, $body. Modules détaillés dans ../src/routes/.
 */
foreach (['platform', 'members', 'access', 'moderation', 'chat', 'support', 'activities', 'insights', 'community', 'rooms', 'billing'] as $__f) require __DIR__ . '/../src/routes/' . $__f . '.php';

/** Envoie une notification à tous les comptes actifs (sauf l'auteur de l'action). */
function notifyAll(string $title, string $body, int $exceptUserId = 0, string $category = 'community', string $link = ''): void {
  try { $ids = db()->query("SELECT id FROM users WHERE status='active'")->fetchAll(PDO::FETCH_COLUMN); foreach ($ids as $id) if ((int)$id !== $exceptUserId) notifyUser((int)$id, $title, $body, $category, $link); } catch (Throwable $e) {}
}

/* ---------- Notifications ---------- */
if ($path === '/api/notifications' && $method === 'GET') {
  $u = authenticatedUser(); maybeRunScheduledTasks();
  $q = db()->prepare('SELECT id,title,body,link,read_at,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 200');
  $q->execute([$u['id']]);
  $rows = $q->fetchAll();
  respond(200, ['notifications' => $rows, 'unread' => count(array_filter($rows, fn($r) => $r['read_at'] === null))]);
}
if ($path === '/api/notifications/read-all' && $method === 'POST') {
  $u = authenticatedUser();
  db()->prepare('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL')->execute([$u['id']]);
  respond(200, ['message' => 'Toutes les notifications sont marquées comme lues.']);
}
if (preg_match('#^/api/notifications/(\d+)/read$#', $path, $m) && $method === 'PATCH') {
  $u = authenticatedUser();
  db()->prepare('UPDATE notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=? AND user_id=?')->execute([(int)$m[1], $u['id']]);
  respond(200, ['message' => 'Notification lue.']);
}

/* ---------- Documents ---------- */
const DOC_TYPES = [
  'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
];
if ($path === '/api/documents' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'documents.view');
  $sql = 'SELECT d.id,d.title,d.category,d.visibility,d.created_at,u.name AS uploaded_by_name FROM documents d LEFT JOIN users u ON u.id=d.uploaded_by';
  if (!userCan($u, 'documents.manage')) $sql .= " WHERE d.visibility IN ('public','members')";
  respond(200, ['documents' => db()->query($sql . ' ORDER BY d.id DESC LIMIT 200')->fetchAll()]);
}
if (preg_match('#^/api/documents/(\d+)/download$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser();
  $q = db()->prepare('SELECT title,file_path,visibility FROM documents WHERE id=?'); $q->execute([(int)$m[1]]); $d = $q->fetch();
  if (!$d || ($d['visibility'] === 'private' && !userCan($u, 'documents.manage'))) respond(404, ['message' => 'Document introuvable.']);
  $file = storageDir('documents') . '/' . basename((string)$d['file_path']);
  if (!is_file($file)) respond(404, ['message' => 'Fichier absent du serveur.']);
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
  header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($file));
  header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$d['title']) . '.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
  readfile($file); exit;
}
if ($path === '/api/admin/documents' && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'documents.manage');
  $title = trim((string)($body['title'] ?? '')); $category = trim((string)($body['category'] ?? ''));
  $visibility = (string)($body['visibility'] ?? 'members'); $mime = (string)($body['mime'] ?? '');
  $bytes = base64_decode((string)($body['file'] ?? ''), true);
  if (mb_strlen($title) < 2 || mb_strlen($title) > 190) respond(422, ['message' => 'Le titre doit contenir entre 2 et 190 caractères.']);
  if (!in_array($visibility, ['public', 'members', 'private'], true)) respond(422, ['message' => 'Visibilité invalide.']);
  if ($bytes === false || $bytes === '' || strlen($bytes) > 10 * 1024 * 1024) respond(422, ['message' => 'Fichier invalide ou supérieur à 10 Mo.']);
  $detected = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
  // Les .docx/.xlsx sont détectés comme application/zip : on se fie alors au type déclaré.
  $real = ($detected === 'application/zip' && isset(DOC_TYPES[$mime])) ? $mime : $detected;
  if (!isset(DOC_TYPES[$real])) respond(422, ['message' => 'Formats acceptés : PDF, JPG, PNG, DOCX, XLSX.']);
  $name = bin2hex(random_bytes(16)) . '.' . DOC_TYPES[$real];
  $dir = storageDir('documents');
  if (!is_dir($dir) && !mkdir($dir, 0750, true)) respond(500, ['message' => 'Dossier de stockage inaccessible.']);
  if (file_put_contents($dir . '/' . $name, $bytes) === false) respond(500, ['message' => 'Enregistrement du fichier impossible.']);
  db()->prepare('INSERT INTO documents(title,category,file_path,visibility,uploaded_by) VALUES(?,?,?,?,?)')
    ->execute([$title, $category ?: null, $name, $visibility, $u['id']]);
  auditLog((int)$u['id'], 'document.create', 'documents', ['title' => $title]);
  if ($visibility !== 'private') notifyAll('Nouveau document', $title . ($category ? ' (' . $category . ')' : ''), (int)$u['id'], 'community', '/{space}/documents');
  respond(201, ['message' => 'Document publié.']);
}
if (preg_match('#^/api/admin/documents/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(); requirePerm($u, 'documents.manage');
  $q = db()->prepare('SELECT file_path FROM documents WHERE id=?'); $q->execute([(int)$m[1]]); $d = $q->fetch();
  if (!$d) respond(404, ['message' => 'Document introuvable.']);
  trashRow('documents', (int)$m[1], (int)$u['id'], 'document');
  db()->prepare('DELETE FROM documents WHERE id=?')->execute([(int)$m[1]]);
  auditLog((int)$u['id'], 'document.delete', 'documents', ['id' => (int)$m[1]]);
  respond(200, ['message' => 'Document supprimé.']);
}

/* ---------- Votes & sondages (voir database/migration_step13_polls.sql) ---------- */
if ($path === '/api/polls' && $method === 'GET') {
  $u = authenticatedUser(); requirePerm($u, 'polls.vote');
  $q = db()->prepare("SELECT p.id,p.question,p.status,p.closes_at,p.created_at,(SELECT option_id FROM poll_votes v WHERE v.poll_id=p.id AND v.user_id=?) AS my_vote FROM polls p ORDER BY p.id DESC LIMIT 50");
  $q->execute([$u['id']]); $polls = $q->fetchAll();
  $opt = db()->prepare('SELECT o.id,o.label,(SELECT COUNT(*) FROM poll_votes v WHERE v.option_id=o.id) AS votes FROM poll_options o WHERE o.poll_id=? ORDER BY o.id');
  foreach ($polls as &$p) {
    $opt->execute([$p['id']]); $p['options'] = $opt->fetchAll();
    $p['is_open'] = $p['status'] === 'open' && ($p['closes_at'] === null || strtotime((string)$p['closes_at']) > time());
  }
  respond(200, ['polls' => $polls]);
}
if (preg_match('#^/api/polls/(\d+)/vote$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(); $optionId = (int)($body['option_id'] ?? 0);
  $q = db()->prepare("SELECT p.id FROM polls p JOIN poll_options o ON o.poll_id=p.id WHERE p.id=? AND o.id=? AND p.status='open' AND (p.closes_at IS NULL OR p.closes_at>NOW())");
  $q->execute([(int)$m[1], $optionId]);
  if (!$q->fetch()) respond(422, ['message' => 'Sondage clos ou option invalide.']);
  try { db()->prepare('INSERT INTO poll_votes(poll_id,option_id,user_id) VALUES(?,?,?)')->execute([(int)$m[1], $optionId, $u['id']]); }
  catch (PDOException $e) { respond(409, ['message' => 'Vous avez déjà voté pour ce sondage.']); }
  respond(201, ['message' => 'Votre vote a été enregistré.']);
}
if ($path === '/api/admin/polls' && $method === 'POST') {
  $u = authenticatedUser(); requirePerm($u, 'polls.manage');
  $question = trim((string)($body['question'] ?? '')); $closes = trim((string)($body['closes_at'] ?? ''));
  $options = array_values(array_filter(array_map(fn($x) => trim((string)$x), (array)($body['options'] ?? [])), fn($x) => $x !== ''));
  if (mb_strlen($question) < 5 || mb_strlen($question) > 255) respond(422, ['message' => 'La question doit contenir entre 5 et 255 caractères.']);
  if (count($options) < 2 || count($options) > 10) respond(422, ['message' => 'Un sondage doit proposer de 2 à 10 options.']);
  if ($closes !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $closes)) respond(422, ['message' => 'Date de clôture invalide.']);
  $pdo = db(); $pdo->beginTransaction();
  $pdo->prepare('INSERT INTO polls(question,closes_at,created_by) VALUES(?,?,?)')->execute([$question, $closes !== '' ? str_replace('T', ' ', $closes) . ':00' : null, $u['id']]);
  $pid = (int)$pdo->lastInsertId(); $ins = $pdo->prepare('INSERT INTO poll_options(poll_id,label) VALUES(?,?)');
  foreach ($options as $o) $ins->execute([$pid, mb_substr($o, 0, 190)]);
  $pdo->commit(); auditLog((int)$u['id'], 'poll.create', 'polls', ['id' => $pid]);
  notifyAll('Nouveau sondage', $question, (int)$u['id'], 'community', '/{space}/polls');
  respond(201, ['message' => 'Sondage créé.']);
}
if (preg_match('#^/api/admin/polls/(\d+)$#', $path, $m) && $method === 'PATCH') {
  $u = authenticatedUser(); requirePerm($u, 'polls.manage'); $status = (string)($body['status'] ?? '');
  if (!in_array($status, ['open', 'closed'], true)) respond(422, ['message' => 'Statut invalide.']);
  db()->prepare('UPDATE polls SET status=? WHERE id=?')->execute([$status, (int)$m[1]]);
  auditLog((int)$u['id'], 'poll.' . $status, 'polls', ['id' => (int)$m[1]]);
  respond(200, ['message' => $status === 'closed' ? 'Sondage clôturé.' : 'Sondage rouvert.']);
}

if (preg_match('#^/api/admin/polls/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(); requirePerm($u, 'polls.manage'); $id = (int)$m[1];
  $p = db()->prepare('SELECT * FROM polls WHERE id=?'); $p->execute([$id]); $poll = $p->fetch(); if (!$poll) respond(404, ['message' => 'Sondage introuvable.']);
  $o = db()->prepare('SELECT * FROM poll_options WHERE poll_id=?'); $o->execute([$id]); $v = db()->prepare('SELECT * FROM poll_votes WHERE poll_id=?'); $v->execute([$id]);
  trashPut('poll', (string)$id, $poll['question'], [['table' => 'polls', 'rows' => [$poll]], ['table' => 'poll_options', 'rows' => $o->fetchAll()], ['table' => 'poll_votes', 'rows' => $v->fetchAll()]], (int)$u['id']);
  db()->prepare('DELETE FROM polls WHERE id=?')->execute([$id]); db()->exec('DELETE FROM poll_options WHERE poll_id=' . $id); db()->exec('DELETE FROM poll_votes WHERE poll_id=' . $id);
  respond(200, ['message' => 'Sondage supprimé (restaurable pendant ' . TRASH_RETENTION_DAYS . ' jours).']);
}
