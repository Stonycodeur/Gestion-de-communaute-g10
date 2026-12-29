<?php
declare(strict_types=1);
/** Adhésions et paiements : ajout, modification, suppression (corbeille 90 jours) et gestion des formules. Complète les routes historiques. */
function billingAddMonths(string $from, int $months): string { return date('Y-m-d', strtotime($from . ' +' . max(1, $months) . ' months')); }
function billingActivate(int $userId, int $planId, ?int $paymentId): ?int {
  $q = db()->prepare('SELECT * FROM membership_plans WHERE id=?'); $q->execute([$planId]); $plan = $q->fetch(); if (!$plan) return null;
  $c = db()->prepare("SELECT id,expires_at FROM memberships WHERE user_id=? AND status='active' AND (expires_at IS NULL OR expires_at>=CURDATE()) ORDER BY expires_at DESC LIMIT 1"); $c->execute([$userId]); $cur = $c->fetch();
  $start = $cur && $cur['expires_at'] ? $cur['expires_at'] : date('Y-m-d'); $end = billingAddMonths($start, (int)$plan['duration_months']);
  if ($cur) { db()->prepare('UPDATE memberships SET expires_at=?,plan_id=? WHERE id=?')->execute([$end, $planId, $cur['id']]); $mid = (int)$cur['id']; }
  else { db()->prepare("INSERT INTO memberships(user_id,plan_id,status,starts_at,expires_at) VALUES(?,?,'active',?,?)")->execute([$userId, $planId, $start, $end]); $mid = (int)db()->lastInsertId(); }
  if ($paymentId) db()->prepare('UPDATE payments SET membership_id=? WHERE id=?')->execute([$mid, $paymentId]);
  notifyUser($userId, 'Adhésion activée', 'Formule « ' . $plan['name'] . ' » valable jusqu’au ' . date('d/m/Y', strtotime($end)) . '.', 'system', '/{space}/membership'); return $mid;
}
function paymentInput(array $b): array {
  $amount = round((float)($b['amount'] ?? 0), 2); $cur = strtoupper(trim((string)($b['currency'] ?? ''))); $st = (string)($b['status'] ?? 'pending');
  if ($amount <= 0 || $amount > 100000000) respond(422, ['message' => 'Montant invalide.']); if (!preg_match('/^[A-Z]{3}$/', $cur)) respond(422, ['message' => 'Devise invalide (3 lettres).']);
  if (!in_array($st, ['pending', 'approved', 'rejected'], true)) respond(422, ['message' => 'Statut invalide.']);
  return [$amount, $cur, mb_substr(trim((string)($b['method'] ?? '')), 0, 80) ?: null, mb_substr(trim((string)($b['reference'] ?? '')), 0, 190) ?: null, $st, mb_substr(trim((string)($b['note'] ?? '')), 0, 500) ?: null];
}
function paymentReceipt(int $uid, string $st, float $amount, string $cur, ?string $meth, ?string $ref, ?string $note): void {
  if ($st === 'pending') return; $q = db()->prepare('SELECT name,email FROM users WHERE id=?'); $q->execute([$uid]); if (!($ur = $q->fetch())) return;
  mailMembershipDecision((string)$ur['email'], (string)$ur['name'], $st, [['Titulaire', $ur['name']], ['Montant', number_format($amount, 2, ',', ' ') . ' ' . $cur], ['Mode de paiement', $meth ?: '-'], ['Référence', $ref ?: '-'], ['Statut', $st === 'approved' ? 'Validé' : 'Refusé'], ['Date', date('d/m/Y H:i')]], (string)($note ?? ''));
}
if ($path === '/api/admin/payments' && $method === 'POST') {
  $u = authenticatedUser(true); $uid = (int)($body['user_id'] ?? 0); $plan = (int)($body['plan_id'] ?? 0); [$amount, $cur, $meth, $ref, $st, $note] = paymentInput($body);
  $q = db()->prepare("SELECT id FROM users WHERE id=? AND status<>'deleted'"); $q->execute([$uid]); if (!$q->fetch()) respond(404, ['message' => 'Membre introuvable.']);
  db()->prepare('INSERT INTO payments(user_id,amount,currency,method,reference,status,note,reviewed_by,reviewed_at,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$uid, $amount, $cur, $meth, $ref, $st, $note, $st === 'pending' ? null : $u['id'], $st === 'pending' ? null : date('Y-m-d H:i:s'), $u['id']]);
  $pid = (int)db()->lastInsertId(); if ($st === 'approved' && $plan) billingActivate($uid, $plan, $pid);
  notifyUser($uid, 'Paiement enregistré', number_format($amount, 2, ',', ' ') . ' ' . $cur . ' : ' . ['pending' => 'en attente de validation', 'approved' => 'validé', 'rejected' => 'refusé'][$st], 'system', '/{space}/membership'); paymentReceipt($uid, $st, $amount, $cur, $meth, $ref, $note);
  auditLog((int)$u['id'], 'payment.create', 'payments', ['id' => $pid]); respond(201, ['id' => $pid, 'message' => 'Paiement enregistré' . ($st === 'approved' && $plan ? ' et adhésion activée.' : '.')]);
}
if (preg_match('#^/api/admin/payments/(\d+)$#', $path, $m) && in_array($method, ['PUT', 'DELETE'], true)) {
  $u = authenticatedUser(true); $id = (int)$m[1]; $q = db()->prepare('SELECT * FROM payments WHERE id=?'); $q->execute([$id]); $p = $q->fetch(); if (!$p) respond(404, ['message' => 'Paiement introuvable.']);
  if ($method === 'DELETE') { trashRow('payments', $id, (int)$u['id'], 'payment', 'reference'); db()->prepare('DELETE FROM payments WHERE id=?')->execute([$id]); auditLog((int)$u['id'], 'payment.delete', 'payments', ['id' => $id]); respond(200, ['message' => 'Paiement supprimé (restaurable 90 jours par le super-administrateur).']); }
  [$amount, $cur, $meth, $ref, $st, $note] = paymentInput($body); $plan = (int)($body['plan_id'] ?? 0);
  db()->prepare('UPDATE payments SET amount=?,currency=?,method=?,reference=?,status=?,note=?,updated_by=?,reviewed_by=IF(?<>status,?,reviewed_by),reviewed_at=IF(?<>status,NOW(),reviewed_at) WHERE id=?')->execute([$amount, $cur, $meth, $ref, $st, $note, $u['id'], $st, $u['id'], $st, $id]);
  if ($st === 'approved' && $p['status'] !== 'approved' && $plan) billingActivate((int)$p['user_id'], $plan, $id);
  if ($st !== $p['status']) { paymentReceipt((int)$p['user_id'], $st, $amount, $cur, $meth, $ref, $note); notifyUser((int)$p['user_id'], 'Paiement ' . ['pending' => 'en attente', 'approved' => 'validé', 'rejected' => 'refusé'][$st], number_format($amount, 2, ',', ' ') . ' ' . $cur, 'system', '/{space}/membership'); }
  auditLog((int)$u['id'], 'payment.update', 'payments', ['id' => $id]); respond(200, ['message' => 'Paiement mis à jour.']);
}
if ($path === '/api/admin/memberships' && $method === 'GET') {
  authenticatedUser(true); $q = db()->query("SELECT m.id,m.user_id,u.name member_name,u.email,m.plan_id,p.name plan_name,m.status,m.starts_at,m.expires_at,m.note,m.created_at FROM memberships m JOIN users u ON u.id=m.user_id LEFT JOIN membership_plans p ON p.id=m.plan_id ORDER BY m.id DESC LIMIT 500"); respond(200, ['memberships' => $q->fetchAll()]);
}
function membershipInput(array $b): array {
  $st = (string)($b['status'] ?? 'active'); if (!in_array($st, ['pending', 'active', 'expired', 'cancelled'], true)) respond(422, ['message' => 'Statut d’adhésion invalide.']);
  $s = (string)($b['starts_at'] ?? ''); $e = (string)($b['expires_at'] ?? ''); foreach ([$s, $e] as $d) if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}/', $d)) respond(422, ['message' => 'Date invalide (AAAA-MM-JJ).']);
  $s = substr($s, 0, 10); $e = substr($e, 0, 10); if ($s !== '' && $e !== '' && $e < $s) respond(422, ['message' => 'La fin doit être postérieure au début.']); return [$st, $s ?: date('Y-m-d'), $e ?: null, mb_substr(trim((string)($b['note'] ?? '')), 0, 500) ?: null];
}
if ($path === '/api/admin/memberships' && $method === 'POST') {
  $u = authenticatedUser(true); $uid = (int)($body['user_id'] ?? 0); $plan = (int)($body['plan_id'] ?? 0); [$st, $s, $e, $note] = membershipInput($body);
  $q = db()->prepare("SELECT 1 FROM users WHERE id=? AND status<>'deleted'"); $q->execute([$uid]); if (!$q->fetch()) respond(404, ['message' => 'Membre introuvable.']); $pq = db()->prepare('SELECT duration_months FROM membership_plans WHERE id=?'); $pq->execute([$plan]); $dm = $pq->fetchColumn(); if ($dm === false) respond(404, ['message' => 'Formule introuvable.']);
  if (!$e) $e = billingAddMonths($s, (int)$dm); db()->prepare('INSERT INTO memberships(user_id,plan_id,status,starts_at,expires_at,note) VALUES(?,?,?,?,?,?)')->execute([$uid, $plan, $st, $s, $e, $note]);
  if ($st === 'active') notifyUser($uid, 'Adhésion activée', 'Valable jusqu’au ' . date('d/m/Y', strtotime($e)) . '.', 'system', '/{space}/membership'); auditLog((int)$u['id'], 'membership.create', 'memberships', ['user_id' => $uid]); respond(201, ['message' => 'Adhésion ajoutée.']);
}
if (preg_match('#^/api/admin/memberships/(\d+)$#', $path, $m) && in_array($method, ['PUT', 'DELETE'], true)) {
  $u = authenticatedUser(true); $id = (int)$m[1]; $q = db()->prepare('SELECT * FROM memberships WHERE id=?'); $q->execute([$id]); $r = $q->fetch(); if (!$r) respond(404, ['message' => 'Adhésion introuvable.']);
  if ($method === 'DELETE') { trashRow('memberships', $id, (int)$u['id'], 'membership'); db()->prepare('DELETE FROM memberships WHERE id=?')->execute([$id]); auditLog((int)$u['id'], 'membership.delete', 'memberships', ['id' => $id]); respond(200, ['message' => 'Adhésion supprimée (restaurable 90 jours).']); }
  [$st, $s, $e, $note] = membershipInput($body); $plan = (int)($body['plan_id'] ?? $r['plan_id']); db()->prepare('UPDATE memberships SET plan_id=?,status=?,starts_at=?,expires_at=?,note=? WHERE id=?')->execute([$plan, $st, $s, $e, $note, $id]); respond(200, ['message' => 'Adhésion mise à jour.']);
}
if (preg_match('#^/api/admin/membership/plans/(\d+)$#', $path, $m) && in_array($method, ['PUT', 'DELETE'], true)) {
  $u = authenticatedUser(true); $id = (int)$m[1]; $q = db()->prepare('SELECT * FROM membership_plans WHERE id=?'); $q->execute([$id]); $p = $q->fetch(); if (!$p) respond(404, ['message' => 'Formule introuvable.']);
  if ($method === 'DELETE') { $used = (int)db()->query('SELECT COUNT(*) FROM memberships WHERE plan_id=' . $id)->fetchColumn(); if ($used) { db()->prepare('UPDATE membership_plans SET is_active=0 WHERE id=?')->execute([$id]); respond(200, ['message' => "Formule utilisée par $used adhésion(s) : elle a été désactivée (non supprimée)."]); }
    trashRow('membership_plans', $id, (int)$u['id'], 'plan'); db()->prepare('DELETE FROM membership_plans WHERE id=?')->execute([$id]); respond(200, ['message' => 'Formule supprimée (restaurable 90 jours).']); }
  $name = trim((string)($body['name'] ?? '')); $amount = round((float)($body['amount'] ?? 0), 2); $cur = strtoupper(trim((string)($body['currency'] ?? ''))); $dur = (int)($body['duration_months'] ?? 0);
  if (mb_strlen($name) < 2 || $amount < 0 || !preg_match('/^[A-Z]{3}$/', $cur) || $dur < 1 || $dur > 240) respond(422, ['message' => 'Nom, montant, devise (3 lettres) et durée (1 à 240 mois) sont requis.']);
  db()->prepare('UPDATE membership_plans SET name=?,description=?,amount=?,currency=?,duration_months=?,is_active=? WHERE id=?')->execute([$name, trim((string)($body['description'] ?? '')) ?: null, $amount, $cur, $dur, (int)(bool)($body['is_active'] ?? true), $id]); respond(200, ['message' => 'Formule mise à jour.']);
}
if (preg_match('#^/api/admin/payment-methods/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $u = authenticatedUser(true); trashRow('payment_methods', (int)$m[1], (int)$u['id'], 'payment_method'); db()->prepare('DELETE FROM payment_methods WHERE id=?')->execute([(int)$m[1]]); respond(200, ['message' => 'Moyen de paiement supprimé (restaurable 90 jours).']);
}
if ($path === '/api/admin/billing/plans' && $method === 'GET') { authenticatedUser(true); respond(200, ['plans' => db()->query('SELECT p.*,(SELECT COUNT(*) FROM memberships m WHERE m.plan_id=p.id) used FROM membership_plans p ORDER BY p.is_active DESC,p.amount,p.name')->fetchAll()]); }
if ($path === '/api/admin/billing/methods' && $method === 'GET') { authenticatedUser(true); respond(200, ['methods' => db()->query('SELECT * FROM payment_methods ORDER BY is_active DESC,name')->fetchAll()]); }
