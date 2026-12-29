<?php
declare(strict_types=1);
/** Plateforme : tâches planifiées intégrées, rôles personnalisés, langues/traductions/fuseaux, accès aux fichiers (preuves, avatars). */

/* ---------------- Tâches planifiées intégrées ---------------- */
if ($path === '/api/system/tick' && $method === 'POST') { authenticatedUser(); maybeRunScheduledTasks(); respond(200, ['ok' => true]); }
if ($path === '/api/admin/system/tasks' && $method === 'GET') {
  $u = authenticatedUser(true); if (!userCan($u, 'backups.manage') && !userCan($u, 'settings.manage')) requirePerm($u, 'backups.manage');
  respond(200, ['tasks' => db()->query('SELECT * FROM system_tasks ORDER BY task_key')->fetchAll(), 'server_time' => date('Y-m-d H:i:s'), 'timezone' => communityTimezone()]);
}
if (preg_match('#^/api/admin/system/tasks/([a-z_]+)/run$#', $path, $m) && $method === 'POST') {
  $u = authenticatedUser(true); requirePerm($u, 'backups.manage'); $ran = [];
  db()->prepare('UPDATE system_tasks SET last_run_at=NULL WHERE task_key=?')->execute([$m[1]]); $ran = runScheduledTasks(); respond(200, ['message' => $ran[$m[1]] ?? 'Tâche exécutée.', 'ran' => $ran]);
}
if (preg_match('#^/api/admin/system/tasks/([a-z_]+)$#', $path, $m) && $method === 'PATCH') {
  $u = authenticatedUser(true); requirePerm($u, 'backups.manage'); $en = (int)(bool)($body['enabled'] ?? true); $iv = max(30, min(86400, (int)($body['interval_seconds'] ?? 300)));
  db()->prepare('UPDATE system_tasks SET enabled=?, interval_seconds=? WHERE task_key=?')->execute([$en, $iv, $m[1]]); respond(200, ['message' => 'Tâche mise à jour.']);
}

/* ---------------- Rôles personnalisés (super-administrateur) ---------------- */
function customRoleInput(array $b): array {
  $name = trim((string)($b['name'] ?? '')); if (mb_strlen($name) < 2 || mb_strlen($name) > 80) respond(422, ['message' => 'Le nom du rôle doit contenir de 2 à 80 caractères.']);
  $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($b['color'] ?? '')) ? $b['color'] : '#6366f1';
  return [$name, mb_substr(trim((string)($b['description'] ?? '')), 0, 250) ?: null, $color, (int)(bool)($b['admin_space'] ?? false)];
}
if ($path === '/api/superadmin/roles' && $method === 'POST') {
  $su = requireSuper(); [$name, $desc, $color, $adm] = customRoleInput($body); $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $name))), '-') ?: 'role';
  $n = (int)db()->query("SELECT COUNT(*) FROM custom_roles WHERE slug LIKE " . db()->quote($slug . '%'))->fetchColumn(); if ($n) $slug .= '-' . ($n + 1);
  db()->prepare('INSERT INTO custom_roles(slug,name,description,color,admin_space,created_by) VALUES(?,?,?,?,?,?)')->execute([$slug, $name, $desc, $color, $adm, $su['id']]); $id = (int)db()->lastInsertId();
  $from = (string)($body['copy_from'] ?? 'member'); $base = in_array($from, ['member', 'moderator', 'admin'], true) ? $from : 'member';
  $explicit = []; $q = db()->prepare('SELECT permission_key,allowed FROM role_permissions WHERE role_name=?'); $q->execute([$base]); foreach ($q->fetchAll() as $r) $explicit[$r['permission_key']] = (bool)$r['allowed'];
  $ins = db()->prepare('INSERT INTO role_permissions(role_name,permission_key,allowed,updated_by) VALUES(?,?,?,?)');
  foreach (permissionCatalog() as $k => [, , , $defaults]) $ins->execute(['role:' . $id, $k, ($explicit[$k] ?? in_array($base, explode(',', $defaults), true)) ? 1 : 0, $su['id']]);
  auditLog((int)$su['id'], 'role.create', 'custom_roles', ['id' => $id, 'name' => $name]); respond(201, ['id' => $id, 'message' => "Rôle « $name » créé : ajustez maintenant ses permissions."]);
}
if (preg_match('#^/api/superadmin/roles/(\d+)$#', $path, $m) && in_array($method, ['PATCH', 'DELETE'], true)) {
  $su = requireSuper(); $id = (int)$m[1]; $q = db()->prepare('SELECT * FROM custom_roles WHERE id=?'); $q->execute([$id]); $r = $q->fetch(); if (!$r) respond(404, ['message' => 'Rôle introuvable.']);
  if ($method === 'PATCH') { [$name, $desc, $color, $adm] = customRoleInput($body); db()->prepare('UPDATE custom_roles SET name=?,description=?,color=?,admin_space=? WHERE id=?')->execute([$name, $desc, $color, $adm, $id]);
    db()->prepare('DELETE s FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE u.custom_role_id=?')->execute([$id]); respond(200, ['message' => 'Rôle mis à jour.']); }
  $cnt = (int)db()->query('SELECT COUNT(*) FROM users WHERE custom_role_id=' . $id)->fetchColumn(); if ($cnt && !($body['reassign'] ?? false)) respond(409, ['message' => "$cnt utilisateur(s) ont ce rôle : ils redeviendront simples membres."]);
  db()->exec('UPDATE users SET custom_role_id=NULL WHERE custom_role_id=' . $id); db()->prepare('DELETE FROM role_permissions WHERE role_name=?')->execute(['role:' . $id]);
  trashRow('custom_roles', $id, (int)$su['id'], 'role'); db()->prepare('DELETE FROM custom_roles WHERE id=?')->execute([$id]); respond(200, ['message' => 'Rôle supprimé.']);
}

/* ---------------- Langues, traductions, fuseaux ---------------- */
function i18nHash(string $k): string { return md5($k); }
if ($path === '/api/public/i18n' && $method === 'GET') {
  $langs = db()->query("SELECT code,name,native_name,direction,is_default FROM app_languages WHERE is_active=1 ORDER BY sort_order,name")->fetchAll();
  $def = 'fr'; foreach ($langs as $l) if ((int)$l['is_default']) $def = $l['code'];
  $lang = preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', (string)($_GET['lang'] ?? '')) ? (string)$_GET['lang'] : $def; $dict = [];
  if ($lang !== 'fr') { $q = db()->prepare('SELECT msg_key,msg_value FROM translations WHERE lang_code=?'); $q->execute([$lang]); $dict = $q->fetchAll(PDO::FETCH_KEY_PAIR); }
  $tz = db()->query("SELECT setting_value FROM app_settings WHERE setting_key='enabled_timezones'")->fetchColumn();
  respond(200, ['languages' => $langs, 'default' => $def, 'lang' => $lang, 'dict' => $dict, 'community_timezone' => communityTimezone(), 'timezones' => $tz ? json_decode((string)$tz, true) : null]);
}
if ($path === '/api/admin/i18n/keys' && $method === 'POST') {
  $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); $keys = array_slice((array)($body['keys'] ?? []), 0, 600); $ins = db()->prepare('INSERT IGNORE INTO i18n_keys(msg_hash,msg_key) VALUES(?,?)'); $n = 0;
  foreach ($keys as $k) { $k = trim((string)$k); if ($k === '' || mb_strlen($k) > 400 || !preg_match('/\p{L}/u', $k)) continue; $ins->execute([i18nHash($k), $k]); $n += $ins->rowCount(); } respond(200, ['added' => $n]);
}
if (preg_match('#^/api/admin/i18n/([a-z]{2,3}(?:-[A-Za-z]{2,4})?)$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); $lang = $m[1]; $only = ($_GET['missing'] ?? '') === '1'; $term = '%' . trim((string)($_GET['q'] ?? '')) . '%';
  $q = db()->prepare('SELECT k.msg_hash h,k.msg_key `key`,t.msg_value value FROM i18n_keys k LEFT JOIN translations t ON t.msg_hash=k.msg_hash AND t.lang_code=? WHERE k.msg_key LIKE ? ' . ($only ? 'AND t.msg_value IS NULL ' : '') . 'ORDER BY (t.msg_value IS NULL) DESC, k.msg_key LIMIT 800'); $q->execute([$lang, $term]);
  $tot = (int)db()->query('SELECT COUNT(*) FROM i18n_keys')->fetchColumn(); $done = (int)db()->prepare('SELECT COUNT(*) FROM translations WHERE lang_code=?')->execute([$lang]) ; $c = db()->prepare('SELECT COUNT(*) FROM translations WHERE lang_code=?'); $c->execute([$lang]);
  respond(200, ['entries' => $q->fetchAll(), 'total' => $tot, 'translated' => (int)$c->fetchColumn()]);
}
if (preg_match('#^/api/admin/i18n/([a-z]{2,3}(?:-[A-Za-z]{2,4})?)$#', $path, $m) && $method === 'PUT') {
  $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); $lang = $m[1]; $up = db()->prepare('INSERT INTO translations(lang_code,msg_hash,msg_key,msg_value) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE msg_value=VALUES(msg_value)'); $del = db()->prepare('DELETE FROM translations WHERE lang_code=? AND msg_hash=?'); $n = 0;
  foreach (array_slice((array)($body['entries'] ?? []), 0, 1500) as $e) { $k = trim((string)($e['key'] ?? '')); $v = trim((string)($e['value'] ?? '')); if ($k === '' || mb_strlen($k) > 400 || mb_strlen($v) > 1000) continue;
    if ($v === '') $del->execute([$lang, i18nHash($k)]); else $up->execute([$lang, i18nHash($k), $k, $v]); db()->prepare('INSERT IGNORE INTO i18n_keys(msg_hash,msg_key) VALUES(?,?)')->execute([i18nHash($k), $k]); $n++; }
  auditLog((int)$u['id'], 'i18n.update', 'translations', ['lang' => $lang, 'count' => $n]); respond(200, ['message' => "$n traduction(s) enregistrée(s)."]);
}
if ($path === '/api/admin/languages' && $method === 'GET') { $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); respond(200, ['languages' => db()->query('SELECT l.*,(SELECT COUNT(*) FROM translations t WHERE t.lang_code=l.code) translated FROM app_languages l ORDER BY sort_order,name')->fetchAll()]); }
function langInput(array $b): array {
  $code = strtolower(trim((string)($b['code'] ?? ''))); $name = trim((string)($b['name'] ?? '')); $nat = trim((string)($b['native_name'] ?? '')) ?: $name;
  if (!preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $code)) respond(422, ['message' => 'Code de langue invalide (ex. fr, en, ar, es, pt-br).']); if (mb_strlen($name) < 2 || mb_strlen($name) > 100) respond(422, ['message' => 'Nom de langue invalide.']);
  return [$code, $name, mb_substr($nat, 0, 100), in_array($b['direction'] ?? 'ltr', ['ltr', 'rtl'], true) ? $b['direction'] : 'ltr', (int)(bool)($b['is_active'] ?? true)];
}
if ($path === '/api/admin/languages' && $method === 'POST') {
  $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); [$code, $name, $nat, $dir, $act] = langInput($body);
  try { db()->prepare('INSERT INTO app_languages(code,name,native_name,direction,is_active,sort_order) VALUES(?,?,?,?,?,(SELECT IFNULL(MAX(s.sort_order),0)+1 FROM app_languages s))')->execute([$code, $name, $nat, $dir, $act]); } catch (PDOException $e) { respond(409, ['message' => 'Cette langue existe déjà.']); }
  respond(201, ['message' => "Langue « $name » ajoutée. Traduisez maintenant les textes dans « Traductions »."]);
}
if (preg_match('#^/api/admin/languages/(\d+)$#', $path, $m) && in_array($method, ['PATCH', 'DELETE'], true)) {
  $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); $id = (int)$m[1]; $q = db()->prepare('SELECT * FROM app_languages WHERE id=?'); $q->execute([$id]); $l = $q->fetch(); if (!$l) respond(404, ['message' => 'Langue introuvable.']);
  if ($method === 'DELETE') { if ((int)$l['is_default'] || $l['code'] === 'fr') respond(422, ['message' => 'La langue par défaut ne peut pas être supprimée.']); trashRow('app_languages', $id, (int)$u['id'], 'language'); db()->prepare('DELETE FROM app_languages WHERE id=?')->execute([$id]); respond(200, ['message' => 'Langue supprimée (restaurable 90 jours).']); }
  if (!empty($body['make_default'])) { db()->exec('UPDATE app_languages SET is_default=0'); db()->prepare('UPDATE app_languages SET is_default=1,is_active=1 WHERE id=?')->execute([$id]); db()->prepare("INSERT INTO app_settings(setting_key,setting_value) VALUES('default_language',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute([$l['code']]); respond(200, ['message' => 'Langue par défaut définie.']); }
  [$code, $name, $nat, $dir, $act] = langInput(array_merge($l, $body)); if ((int)$l['is_default'] && !$act) respond(422, ['message' => 'La langue par défaut doit rester active.']);
  db()->prepare('UPDATE app_languages SET name=?,native_name=?,direction=?,is_active=? WHERE id=?')->execute([$name, $nat, $dir, $act, $id]); respond(200, ['message' => 'Langue mise à jour.']);
}
if ($path === '/api/admin/timezones' && $method === 'GET') {
  $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); $en = db()->query("SELECT setting_value FROM app_settings WHERE setting_key='enabled_timezones'")->fetchColumn();
  $byCountry = []; $used = [];
  foreach (db()->query('SELECT iso_code,name FROM countries ORDER BY name')->fetchAll() as $c) { try { $z = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, strtoupper((string)$c['iso_code'])); } catch (Throwable $e) { $z = []; } if ($z) { $byCountry[] = ['code' => $c['iso_code'], 'name' => $c['name'], 'zones' => $z]; foreach ($z as $zz) $used[$zz] = true; } }
  $others = array_values(array_filter(timezone_identifiers_list(), fn($z) => !isset($used[$z])));
  respond(200, ['default' => communityTimezone(), 'enabled' => $en ? json_decode((string)$en, true) : ['Africa/Tunis', 'Europe/Paris', 'UTC'], 'all' => timezone_identifiers_list(), 'by_country' => $byCountry, 'others' => $others, 'server_time' => date('Y-m-d H:i:s')]);
}
if ($path === '/api/admin/timezones' && $method === 'PUT') {
  $u = authenticatedUser(true); requirePerm($u, 'i18n.manage'); $all = timezone_identifiers_list(); $def = (string)($body['default'] ?? ''); $en = array_values(array_unique(array_filter((array)($body['enabled'] ?? []), fn($z) => in_array($z, $all, true))));
  if (!in_array($def, $all, true)) respond(422, ['message' => 'Fuseau par défaut invalide.']); if (!in_array($def, $en, true)) $en[] = $def; $set = db()->prepare('INSERT INTO app_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
  $set->execute(['default_timezone', $def]); $set->execute(['enabled_timezones', json_encode($en)]); auditLog((int)$u['id'], 'timezone.update', 'app_settings', ['default' => $def]); respond(200, ['message' => 'Fuseaux horaires enregistrés. L’heure de la communauté est appliquée à toutes les dates.']);
}

/* ---------------- Fichiers : preuve de paiement, avatars ---------------- */
if (preg_match('#^/api/payments/(\d+)/proof$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $q = db()->prepare('SELECT user_id,proof_path FROM payments WHERE id=?'); $q->execute([(int)$m[1]]); $r = $q->fetch();
  if (!$r || !$r['proof_path'] || ((int)$r['user_id'] !== (int)$u['id'] && !userCan($u, 'payments.manage'))) respond(404, ['message' => 'Aucune preuve de paiement disponible.']);
  $file = dirname(__DIR__, 2) . '/storage/' . $r['proof_path']; if (!is_file($file)) respond(404, ['message' => 'Fichier de preuve introuvable sur le serveur.']);
  $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION)); $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][$ext] ?? 'application/octet-stream';
  header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($file)); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: inline; filename="preuve-paiement-' . (int)$m[1] . '.' . $ext . '"'); readfile($file); exit;
}
if (preg_match('#^/api/users/(\d+)/avatar$#', $path, $m) && $method === 'GET') {
  $u = authenticatedUser(); $id = (int)$m[1]; $q = db()->prepare('SELECT avatar_url,visibility FROM user_profiles WHERE user_id=?'); $q->execute([$id]); $p = $q->fetch();
  $stored = (string)($p['avatar_url'] ?? ''); if (!str_starts_with($stored, 'private-avatar:')) { http_response_code(404); exit; }
  $staff = in_array($u['role'], ['super_admin', 'admin', 'moderator'], true) || !empty($u['admin_space']);
  if ($id !== (int)$u['id'] && !$staff && ($p['visibility'] ?? 'members') === 'private') { http_response_code(404); exit; }
  $file = dirname(__DIR__, 2) . '/storage/private/' . basename(substr($stored, 15)); if (!is_file($file)) { http_response_code(404); exit; }
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file); if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) { http_response_code(404); exit; }
  $etag = '"' . md5((string)filemtime($file) . $stored) . '"'; header('ETag: ' . $etag); header('Cache-Control: private, max-age=300');
  if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
  header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($file)); readfile($file); exit;
}


/* ---------------- Images téléversées (favicon, image de connexion, fond de carte) servies sous /api/uploads/ ---------------- */
if (preg_match('#^/api/uploads/((?:favicon|login-hero|member-card|logo)-[a-f0-9]+\.(?:png|jpg|webp))$#', $path, $m) && $method === 'GET') {
  $file = dirname(__DIR__, 2) . '/public/uploads/' . $m[1]; if (!is_file($file)) { http_response_code(404); exit; }
  $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file); if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) { http_response_code(404); exit; }
  header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($file)); header('Cache-Control: public, max-age=3600'); header('X-Content-Type-Options: nosniff'); readfile($file); exit;
}

if ($path === '/api/admin/logo' && in_array($method, ['POST', 'DELETE'], true)) {
  $u = authenticatedUser(true); requirePerm($u, 'settings.manage'); $set = db()->prepare('INSERT INTO app_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
  if ($method === 'DELETE') { $set->execute(['logo_path', '']); respond(200, ['message' => 'Logo retiré.', 'logo_path' => '']); }
  $bytes = base64_decode((string)($body['image'] ?? ''), true); if ($bytes === false || strlen($bytes) < 60 || strlen($bytes) > 2 * 1024 * 1024) respond(422, ['message' => 'Image invalide ou supérieure à 2 Mo.']);
  $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes); $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null; if (!$ext) respond(422, ['message' => 'Le logo doit être au format PNG, JPG ou WEBP.']);
  $dir = dirname(__DIR__, 2) . '/public/uploads'; if (!is_dir($dir)) mkdir($dir, 0755, true); $file = 'logo-' . bin2hex(random_bytes(8)) . '.' . $ext; file_put_contents($dir . '/' . $file, $bytes);
  $set->execute(['logo_path', '/uploads/' . $file]); auditLog((int)$u['id'], 'settings.logo', 'app_settings', []); respond(200, ['message' => 'Logo enregistré.', 'logo_path' => '/uploads/' . $file]);
}
