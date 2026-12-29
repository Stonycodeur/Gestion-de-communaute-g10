<?php
declare(strict_types=1);
/**
 * Modération intelligente : analyse automatique (règles, liens, majuscules, répétitions, doublons, flood), file de signalements,
 * sanctions progressives (avertissement → mise en sourdine → suspension) et réglages administrables.
 */
function modSettings(): array {
  static $s = null; if ($s) return $s;
  $d = ['mod_enabled' => '1', 'mod_flag_score' => '4', 'mod_hide_score' => '8', 'mod_block_score' => '14', 'mod_max_links' => '2', 'mod_flood_per_min' => '10', 'mod_mute_strikes' => '3', 'mod_mute_hours' => '24', 'mod_suspend_strikes' => '8', 'mod_strike_days' => '60'];
  try { foreach (db()->query("SELECT setting_key,setting_value FROM app_settings WHERE setting_key LIKE 'mod\\_%'")->fetchAll() as $r) $d[$r['setting_key']] = $r['setting_value']; } catch (Throwable $e) {}
  return $s = $d;
}
function modSeedRules(): void {
  static $done = false; if ($done) return; $done = true;
  try { if ((int)db()->query('SELECT COUNT(*) FROM moderation_rules')->fetchColumn() > 0) return;
    $ins = db()->prepare('INSERT INTO moderation_rules(kind,pattern,action,severity,category) VALUES(?,?,?,?,?)');
    foreach ([['word', 'idiot', 'flag', 2, 'insulte'], ['word', 'imbécile', 'flag', 2, 'insulte'], ['word', 'connard', 'flag', 3, 'insulte'], ['word', 'casino', 'flag', 3, 'spam'], ['word', 'viagra', 'hide', 4, 'spam'], ['word', 'arnaque', 'flag', 2, 'fraude'],
      ['regex', 'gagn(ez|er) .{0,20}(argent|euros?|dollars?) .{0,15}(facile|rapide|sans effort)', 'hide', 4, 'fraude'], ['regex', '\\b(envoy(ez|er)|virement|western union|mandat) .{0,25}(code|iban|rib|carte bancaire)', 'hide', 4, 'fraude'], ['domain', 'bit.ly', 'flag', 2, 'lien suspect'], ['domain', 'tinyurl.com', 'flag', 2, 'lien suspect']] as $r) $ins->execute($r);
  } catch (Throwable $e) {}
}
function modNormalize(string $s): string { $s = mb_strtolower($s); $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s); return $t !== false ? preg_replace('/[^a-z0-9\s]/', '', $t) : $s; }
/** Analyse un texte. Retourne ['score'=>int,'action'=>allow|flag|hide|block,'reasons'=>string[]]. */
function moderationAnalyze(string $text, int $userId, string $entity = 'post'): array {
  $set = modSettings(); if (($set['mod_enabled'] ?? '1') !== '1') return ['score' => 0, 'action' => 'allow', 'reasons' => []];
  modSeedRules(); $score = 0; $reasons = []; $forced = null; $norm = modNormalize($text);
  foreach (db()->query('SELECT * FROM moderation_rules WHERE active=1')->fetchAll() as $r) {
    $hit = false;
    if ($r['kind'] === 'word') { $w = modNormalize((string)$r['pattern']); $hit = $w !== '' && preg_match('/\b' . preg_quote($w, '/') . '\b/', $norm) === 1; }
    elseif ($r['kind'] === 'domain') { $hit = preg_match('#https?://([a-z0-9-]+\.)*' . preg_quote((string)$r['pattern'], '#') . '#i', $text) === 1; }
    else { $hit = @preg_match('/' . str_replace('/', '\/', (string)$r['pattern']) . '/iu', $text) === 1; }
    if ($hit) { $score += (int)$r['severity'] * 3; $reasons[] = 'Règle « ' . $r['category'] . ' »'; if ($r['action'] === 'block') $forced = 'block'; elseif ($r['action'] === 'hide' && !$forced) $forced = 'hide'; }
  }
  $links = preg_match_all('#https?://|www\.#i', $text); if ($links > (int)$set['mod_max_links']) { $score += 3 * ($links - (int)$set['mod_max_links']); $reasons[] = "$links liens dans le message"; }
  $letters = preg_match_all('/\p{L}/u', $text); if ($letters >= 20 && preg_match_all('/\p{Lu}/u', $text) / $letters > 0.7) { $score += 3; $reasons[] = 'Texte en majuscules'; }
  if (preg_match('/(.)\1{7,}/u', $text)) { $score += 2; $reasons[] = 'Caractères répétés'; }
  if (preg_match('/[!?]{5,}/', $text)) { $score += 1; $reasons[] = 'Ponctuation excessive'; }
  if ($userId > 0 && mb_strlen($text) > 12) {
    $q = db()->prepare("SELECT COUNT(*) FROM (SELECT body FROM posts WHERE user_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE) UNION ALL SELECT body FROM messages WHERE sender_id=? AND kind='text' AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)) x WHERE body=?");
    $q->execute([$userId, $userId, $text]); if ((int)$q->fetchColumn() >= 2) { $score += 6; $reasons[] = 'Message répété (spam)'; }
    $f = db()->prepare("SELECT (SELECT COUNT(*) FROM messages WHERE sender_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 MINUTE)) + (SELECT COUNT(*) FROM posts WHERE user_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 MINUTE))");
    $f->execute([$userId, $userId]); $n = (int)$f->fetchColumn(); if ($n >= (int)$set['mod_flood_per_min']) { $score += 6; $reasons[] = 'Envoi trop rapide'; } if ($n >= 2 * (int)$set['mod_flood_per_min']) $forced = 'block';
  }
  $action = $forced === 'block' || $score >= (int)$set['mod_block_score'] ? 'block' : ($forced === 'hide' || $score >= (int)$set['mod_hide_score'] ? 'hide' : ($score >= (int)$set['mod_flag_score'] ? 'flag' : 'allow'));
  return ['score' => $score, 'action' => $action, 'reasons' => array_values(array_unique($reasons))];
}
function modFlag(string $type, int $id, ?int $userId, string $reason, int $score, string $excerpt, string $source = 'auto', ?int $reporter = null): void {
  try { db()->prepare('INSERT INTO moderation_flags(entity_type,entity_id,user_id,source,reason,score,excerpt,reporter_id) VALUES(?,?,?,?,?,?,?,?)')->execute([$type, $id, $userId, $source, mb_substr($reason, 0, 490), $score, mb_substr($excerpt, 0, 490), $reporter]); } catch (Throwable $e) {}
}
function modStrike(int $userId, int $points, string $reason, ?int $by = null): string {
  $set = modSettings(); db()->prepare('INSERT INTO user_strikes(user_id,points,reason,created_by,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL ? DAY))')->execute([$userId, $points, mb_substr($reason, 0, 250), $by, (int)$set['mod_strike_days']]);
  $q = db()->prepare('SELECT COALESCE(SUM(points),0) FROM user_strikes WHERE user_id=? AND (expires_at IS NULL OR expires_at>NOW())'); $q->execute([$userId]); $tot = (int)$q->fetchColumn(); $res = 'avertissement';
  if ($tot >= (int)$set['mod_suspend_strikes']) { db()->prepare("UPDATE users SET status='suspended' WHERE id=? AND role='member'")->execute([$userId]); db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$userId]); $res = 'suspension du compte'; }
  elseif ($tot >= (int)$set['mod_mute_strikes']) { db()->prepare('UPDATE users SET muted_until=DATE_ADD(NOW(),INTERVAL ? HOUR) WHERE id=?')->execute([(int)$set['mod_mute_hours'], $userId]); $res = 'mise en sourdine ' . (int)$set['mod_mute_hours'] . ' h'; }
  notifyUser($userId, 'Avertissement de la modération', $reason . ' - ' . $tot . ' point(s) actif(s) : ' . $res . '.', 'system'); return $res;
}
function modAssertCanPost(array $u): void {
  if (!empty($u['muted_until']) && strtotime((string)$u['muted_until']) > time()) respond(403, ['message' => 'Vous ne pouvez pas publier ni écrire jusqu’au ' . date('d/m/Y H:i', strtotime((string)$u['muted_until'])) . ' (sanction de modération).']);
}

/* ---------- Signalement par un membre ---------- */
if ($path === '/api/moderation/report' && $method === 'POST') {
  $u = authenticatedUser(); $type = (string)($body['entity_type'] ?? ''); $id = (int)($body['entity_id'] ?? 0); $reason = trim((string)($body['reason'] ?? ''));
  if (!in_array($type, ['post', 'comment', 'chat_message', 'user'], true) || $id < 1) respond(422, ['message' => 'Contenu invalide.']); if (mb_strlen($reason) < 3 || mb_strlen($reason) > 400) respond(422, ['message' => 'Précisez le motif (3 à 400 caractères).']);
  $ex = ['post' => 'SELECT body, user_id FROM posts WHERE id=?', 'comment' => 'SELECT body, user_id FROM comments WHERE id=?', 'chat_message' => 'SELECT body, sender_id user_id FROM messages WHERE id=?', 'user' => "SELECT name body, id user_id FROM users WHERE id=?"][$type];
  $q = db()->prepare($ex); $q->execute([$id]); $c = $q->fetch(); if (!$c) respond(404, ['message' => 'Contenu introuvable.']);
  $dup = db()->prepare("SELECT id FROM moderation_flags WHERE entity_type=? AND entity_id=? AND reporter_id=? AND status='pending'"); $dup->execute([$type, $id, $u['id']]); if ($dup->fetch()) respond(200, ['message' => 'Vous avez déjà signalé ce contenu.']);
  modFlag($type, $id, (int)$c['user_id'], $reason, 5, (string)$c['body'], 'report', (int)$u['id']);
  $n = db()->prepare("SELECT COUNT(DISTINCT reporter_id) FROM moderation_flags WHERE entity_type=? AND entity_id=? AND source='report' AND status='pending'"); $n->execute([$type, $id]);
  if ((int)$n->fetchColumn() >= 3 && $type === 'post') db()->prepare("UPDATE posts SET status='pending' WHERE id=? AND status='published'")->execute([$id]);  // masqué en attente de revue après 3 signalements
  respond(201, ['message' => 'Merci : votre signalement a été transmis à la modération.']);
}

/* ---------- Administration de la modération ---------- */
function modStaff(): array { $u = authenticatedUser(true); if (!userCan($u, 'moderation.manage') && !userCan($u, 'posts.moderate')) requirePerm($u, 'moderation.manage'); return $u; }
if ($path === '/api/admin/moderation/overview' && $method === 'GET') {
  modStaff(); modSeedRules(); $one = fn($sql) => (int)db()->query($sql)->fetchColumn();
  respond(200, ['pending' => $one("SELECT COUNT(*) FROM moderation_flags WHERE status='pending'"), 'auto_pending' => $one("SELECT COUNT(*) FROM moderation_flags WHERE status='pending' AND source='auto'"), 'reports_pending' => $one("SELECT COUNT(*) FROM moderation_flags WHERE status='pending' AND source='report'"),
    'actioned_30d' => $one("SELECT COUNT(*) FROM moderation_flags WHERE status='actioned' AND reviewed_at>DATE_SUB(NOW(),INTERVAL 30 DAY)"), 'posts_pending' => $one("SELECT COUNT(*) FROM posts WHERE status='pending'"),
    'muted_users' => $one('SELECT COUNT(*) FROM users WHERE muted_until>NOW()'), 'strikes_active' => $one('SELECT COUNT(*) FROM user_strikes WHERE expires_at>NOW() OR expires_at IS NULL'), 'rules' => $one('SELECT COUNT(*) FROM moderation_rules WHERE active=1'),
    'settings' => modSettings(), 'by_reason' => db()->query("SELECT reason,COUNT(*) c FROM moderation_flags WHERE created_at>DATE_SUB(NOW(),INTERVAL 30 DAY) GROUP BY reason ORDER BY c DESC LIMIT 6")->fetchAll()]);
}
if ($path === '/api/admin/moderation/flags' && $method === 'GET') {
  modStaff(); $st = (string)($_GET['status'] ?? 'pending'); $src = (string)($_GET['source'] ?? ''); $w = '1=1'; $a = [];
  if (in_array($st, ['pending', 'dismissed', 'actioned'], true)) { $w .= ' AND f.status=?'; $a[] = $st; } if (in_array($src, ['auto', 'report'], true)) { $w .= ' AND f.source=?'; $a[] = $src; }
  $q = db()->prepare("SELECT f.*,u.name author_name,u.status author_status,u.muted_until,r.name reporter_name,(SELECT COALESCE(SUM(points),0) FROM user_strikes s WHERE s.user_id=f.user_id AND (s.expires_at IS NULL OR s.expires_at>NOW())) strikes FROM moderation_flags f LEFT JOIN users u ON u.id=f.user_id LEFT JOIN users r ON r.id=f.reporter_id WHERE $w ORDER BY f.score DESC,f.id DESC LIMIT 200"); $q->execute($a); respond(200, ['flags' => $q->fetchAll()]);
}
if (preg_match('#^/api/admin/moderation/flags/(\d+)/resolve$#', $path, $m) && $method === 'POST') {
  $a = modStaff(); $q = db()->prepare('SELECT * FROM moderation_flags WHERE id=?'); $q->execute([(int)$m[1]]); $f = $q->fetch(); if (!$f) respond(404, ['message' => 'Signalement introuvable.']); $act = (string)($body['action'] ?? '');
  if (!in_array($act, ['dismiss', 'hide', 'remove', 'warn'], true)) respond(422, ['message' => 'Action invalide.']); $msg = 'Signalement classé.';
  if ($act !== 'dismiss') {
    $id = (int)$f['entity_id']; $t = $f['entity_type'];
    if ($act !== 'warn') { if ($t === 'post') db()->prepare('UPDATE posts SET status=? WHERE id=?')->execute([$act === 'hide' ? 'hidden' : 'removed', $id]);
      elseif ($t === 'comment') db()->prepare("UPDATE comments SET status='hidden' WHERE id=?")->execute([$id]);
      elseif ($t === 'chat_message') { db()->prepare("UPDATE messages SET status='deleted' WHERE id=?")->execute([$id]); db()->prepare('INSERT INTO trash_items(entity_type,entity_id,label,payload,deleted_by,purge_at) VALUES(\'message\',?,?,?,?,DATE_ADD(NOW(),INTERVAL ' . TRASH_RETENTION_DAYS . ' DAY))')->execute([(string)$id, 'Message modéré : ' . mb_substr((string)$f['excerpt'], 0, 80), json_encode(['kind' => 'flag', 'table' => 'messages', 'id' => $id, 'set' => ['status' => 'sent']]), $a['id']]); } }
    if ($f['user_id'] && !empty($body['strike'])) $msg = 'Contenu traité ; sanction : ' . modStrike((int)$f['user_id'], max(1, min(5, (int)$body['strike'])), (string)($body['note'] ?? $f['reason']), (int)$a['id']) . '.';
    else { $msg = $act === 'warn' ? 'Avertissement envoyé.' : 'Contenu masqué.'; if ($f['user_id']) notifyUser((int)$f['user_id'], 'Contenu modéré', 'Un de vos contenus a été ' . ($act === 'warn' ? 'signalé' : 'masqué') . ' par la modération : ' . $f['reason'], 'system'); }
  }
  db()->prepare('UPDATE moderation_flags SET status=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$act === 'dismiss' ? 'dismissed' : 'actioned', $a['id'], $f['id']]); auditLog((int)$a['id'], 'moderation.' . $act, 'moderation_flags', ['id' => (int)$f['id']]); respond(200, ['message' => $msg]);
}
if ($path === '/api/admin/moderation/rules' && $method === 'GET') { modStaff(); modSeedRules(); respond(200, ['rules' => db()->query('SELECT * FROM moderation_rules ORDER BY active DESC, category, pattern')->fetchAll()]); }
if ($path === '/api/admin/moderation/rules' && $method === 'POST') {
  $a = modStaff(); $kind = (string)($body['kind'] ?? 'word'); $pat = trim((string)($body['pattern'] ?? '')); $act = (string)($body['action'] ?? 'flag'); $sev = max(1, min(5, (int)($body['severity'] ?? 2)));
  if (!in_array($kind, ['word', 'regex', 'domain'], true) || !in_array($act, ['flag', 'hide', 'block'], true) || $pat === '' || mb_strlen($pat) > 250) respond(422, ['message' => 'Règle invalide.']);
  if ($kind === 'regex' && @preg_match('/' . str_replace('/', '\/', $pat) . '/iu', '') === false) respond(422, ['message' => 'Expression régulière invalide.']);
  db()->prepare('INSERT INTO moderation_rules(kind,pattern,action,severity,category,created_by) VALUES(?,?,?,?,?,?)')->execute([$kind, $pat, $act, $sev, mb_substr(trim((string)($body['category'] ?? 'général')), 0, 40) ?: 'général', $a['id']]); respond(201, ['message' => 'Règle ajoutée.']);
}
if (preg_match('#^/api/admin/moderation/rules/(\d+)$#', $path, $m) && in_array($method, ['PATCH', 'DELETE'], true)) {
  modStaff(); if ($method === 'DELETE') { db()->prepare('DELETE FROM moderation_rules WHERE id=?')->execute([(int)$m[1]]); respond(200, ['message' => 'Règle supprimée.']); }
  db()->prepare('UPDATE moderation_rules SET active=? WHERE id=?')->execute([(int)(bool)($body['active'] ?? true), (int)$m[1]]); respond(200, ['message' => 'Règle mise à jour.']);
}
if ($path === '/api/admin/moderation/settings' && $method === 'PUT') {
  $a = modStaff(); $allowed = array_keys(modSettings()); $set = db()->prepare('INSERT INTO app_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
  foreach ((array)($body['settings'] ?? []) as $k => $v) if (in_array($k, $allowed, true)) $set->execute([$k, (string)max(0, min(1000, (int)$v))]); auditLog((int)$a['id'], 'moderation.settings', 'app_settings', []); respond(200, ['message' => 'Réglages de modération enregistrés.']);
}
if ($path === '/api/admin/moderation/sanctions' && $method === 'GET') {
  modStaff(); respond(200, ['strikes' => db()->query("SELECT s.id,s.points,s.reason,s.created_at,s.expires_at,u.id user_id,u.name,u.status,u.muted_until FROM user_strikes s JOIN users u ON u.id=s.user_id WHERE s.expires_at IS NULL OR s.expires_at>NOW() ORDER BY s.id DESC LIMIT 200")->fetchAll(),
    'muted' => db()->query("SELECT id,name,muted_until FROM users WHERE muted_until>NOW() ORDER BY muted_until DESC")->fetchAll()]);
}
if (preg_match('#^/api/admin/moderation/users/(\d+)/sanction$#', $path, $m) && $method === 'POST') {
  $a = modStaff(); $uid = (int)$m[1]; $type = (string)($body['type'] ?? ''); $reason = trim((string)($body['reason'] ?? '')) ?: 'Décision de la modération';
  $q = db()->prepare('SELECT role,name FROM users WHERE id=?'); $q->execute([$uid]); $t = $q->fetch(); if (!$t || in_array($t['role'], ['super_admin', 'admin'], true)) respond(403, ['message' => 'Ce compte ne peut pas être sanctionné ici.']);
  if ($type === 'warn') $r = modStrike($uid, 1, $reason, (int)$a['id']); elseif ($type === 'mute') { $h = max(1, min(24 * 90, (int)($body['hours'] ?? 24))); db()->prepare('UPDATE users SET muted_until=DATE_ADD(NOW(),INTERVAL ? HOUR) WHERE id=?')->execute([$h, $uid]); notifyUser($uid, 'Mise en sourdine', "Vous ne pouvez plus publier pendant $h h : $reason", 'system'); $r = "mise en sourdine $h h"; }
  elseif ($type === 'unmute') { db()->prepare('UPDATE users SET muted_until=NULL WHERE id=?')->execute([$uid]); db()->prepare('UPDATE user_strikes SET expires_at=NOW() WHERE user_id=?')->execute([$uid]); $r = 'sanctions levées'; }
  elseif ($type === 'suspend') { db()->prepare("UPDATE users SET status='suspended' WHERE id=?")->execute([$uid]); db()->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$uid]); $r = 'compte suspendu'; } else respond(422, ['message' => 'Sanction invalide.']);
  auditLog((int)$a['id'], 'moderation.sanction', 'users', ['user_id' => $uid, 'type' => $type]); respond(200, ['message' => $t['name'] . ' : ' . $r . '.']);
}
