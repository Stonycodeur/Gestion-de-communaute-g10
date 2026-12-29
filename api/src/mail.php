<?php
declare(strict_types=1);
/**
 * E-mails de G10 : modèle HTML aux couleurs de la communauté (réglages « brand_primary / brand_secondary »),
 * pièces jointes PDF générées sans dépendance (récapitulatifs, reçus) et envoi SMTP (ou mail() à défaut).
 * Règle : seuls les e-mails qui l'exigent (validation de compte, décision d'adhésion, reçu de paiement) portent un récapitulatif, et il est dans le PDF joint.
 */
final class SimplePdf {
  private array $pages = []; private string $cur = ''; public float $y = 842;
  public function newPage(): void { if ($this->cur !== '') $this->pages[] = $this->cur; $this->cur = ''; $this->y = 842; }
  public static function rgb(string $hex): array { $h = ltrim($hex, '#'); if (strlen($h) !== 6 || !ctype_xdigit($h)) $h = '4338ca'; return [hexdec(substr($h, 0, 2)) / 255, hexdec(substr($h, 2, 2)) / 255, hexdec(substr($h, 4, 2)) / 255]; }
  private function enc(string $s): string { $t = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s); $t = $t === false ? $s : $t; return strtr($t, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']); }
  public function rect(float $x, float $y, float $w, float $h, array $c): void { $this->cur .= sprintf("%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f\n", $c[0], $c[1], $c[2], $x, $y, $w, $h); }
  public function line(float $x1, float $y1, float $x2, float $y2, array $c = [0.85, 0.86, 0.9]): void { $this->cur .= sprintf("%.3f %.3f %.3f RG 0.6 w %.2f %.2f m %.2f %.2f l S\n", $c[0], $c[1], $c[2], $x1, $y1, $x2, $y2); }
  public function text(float $x, float $y, string $s, float $size = 11, bool $bold = false, array $c = [0.1, 0.12, 0.2]): void { $this->cur .= sprintf("BT /%s %.1f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $c[0], $c[1], $c[2], $x, $y, $this->enc($s)); }
  public function width(string $s, float $size, bool $bold = false): float { return strlen($this->enc($s)) * $size * ($bold ? 0.56 : 0.5); }
  public function wrap(string $s, float $size, float $maxW, bool $bold = false): array {
    $lines = []; foreach (preg_split('/\R/u', $s) ?: [''] as $para) { $cur = ''; foreach (preg_split('/\s+/u', trim($para)) ?: [] as $w) { $try = $cur === '' ? $w : $cur . ' ' . $w; if ($cur !== '' && $this->width($try, $size, $bold) > $maxW) { $lines[] = $cur; $cur = $w; } else $cur = $try; } $lines[] = $cur; } return $lines;
  }
  public function build(): string {
    $this->pages[] = $this->cur; $objs = []; $n = count($this->pages); $kids = [];
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>'; $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'; $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    for ($i = 0; $i < $n; $i++) { $c = 5 + $i * 2; $p = 6 + $i * 2; $kids[] = "$p 0 R"; $objs[$c] = '<< /Length ' . strlen($this->pages[$i]) . " >>\nstream\n" . $this->pages[$i] . "endstream"; $objs[$p] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $c 0 R >>"; }
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . "] /Count $n >>"; ksort($objs); $out = "%PDF-1.4\n"; $off = [];
    foreach ($objs as $id => $body) { $off[$id] = strlen($out); $out .= "$id 0 obj\n$body\nendobj\n"; }
    $x = strlen($out); $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n"; foreach ($objs as $id => $_) $out .= sprintf("%010d 00000 n \n", $off[$id]);
    return $out . 'trailer << /Size ' . (count($objs) + 1) . ' /Root 1 0 R >>' . "\nstartxref\n$x\n%%EOF";
  }
}
/** Document PDF de la communauté : bandeau coloré, tampon de statut, tableau de faits, notes, pied de page. */
function brandedPdf(string $title, string $subtitle, array $facts, ?array $stamp = null, array $notes = []): string {
  $b = mailBrand(); $pdf = new SimplePdf(); $p = SimplePdf::rgb($b['primary']); $dark = SimplePdf::rgb($b['secondary']); $grey = [0.45, 0.48, 0.58];
  $pdf->rect(0, 742, 595, 100, $p); $pdf->rect(0, 738, 595, 4, $dark); $pdf->text(48, 800, mb_strtoupper($b['name']), 12, true, [1, 1, 1]); $pdf->text(48, 770, $title, 22, true, [1, 1, 1]); $pdf->text(48, 752, $subtitle, 10.5, false, [0.9, 0.92, 1]);
  $y = 700;
  if ($stamp) { $c = SimplePdf::rgb($stamp[1]); $w = $pdf->width($stamp[0], 12, true) + 28; $pdf->rect(547 - $w, $y - 8, $w, 30, $c); $pdf->text(547 - $w + 14, $y + 2, $stamp[0], 12, true, [1, 1, 1]); }
  $pdf->text(48, $y + 2, 'Date d’émission : ' . date('d/m/Y H:i'), 9.5, false, $grey); $y -= 36;
  foreach ($facts as [$label, $value]) {
    $lines = $pdf->wrap((string)$value, 11, 330, true); $h = max(26, 14 * count($lines) + 12); if ($y - $h < 90) { $pdf->newPage(); $y = 780; }
    $pdf->text(48, $y - 6, mb_strtoupper((string)$label), 8.5, true, $grey); foreach ($lines as $i => $ln) $pdf->text(215, $y - 6 - $i * 14, $ln, 11, true);
    $pdf->line(48, $y - $h + 6, 547, $y - $h + 6); $y -= $h;
  }
  $y -= 14; foreach ($notes as $note) { foreach ($pdf->wrap($note, 10, 499) as $ln) { if ($y < 90) { $pdf->newPage(); $y = 780; } $pdf->text(48, $y, $ln, 10, false, $grey); $y -= 14; } $y -= 4; }
  $pdf->line(48, 64, 547, 64, $p); $pdf->text(48, 48, $b['name'] . ($b['email'] ? ' - ' . $b['email'] : ''), 8.5, false, $grey); $pdf->text(48, 36, 'Document généré automatiquement : il vous est destiné et ne nécessite pas de signature.', 8, false, $grey);
  return $pdf->build();
}
function mailBrand(): array {
  static $b = null; if ($b) return $b; $b = ['name' => 'G10 International Community', 'primary' => '#4338ca', 'secondary' => '#0f172a', 'email' => '', 'footer' => '', 'url' => rtrim((string)(getenv('APP_URL') ?: ''), '/')];
  try { foreach (db()->query("SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN ('community_name','site_title','brand_primary','brand_secondary','support_email','community_email','welcome_footer')")->fetchAll() as $r) { $v = trim((string)$r['setting_value']); if ($v === '') continue;
    if ($r['setting_key'] === 'community_name' || ($r['setting_key'] === 'site_title' && $b['name'] === 'G10 International Community')) $b['name'] = $v; elseif ($r['setting_key'] === 'brand_primary' && preg_match('/^#[0-9a-fA-F]{6}$/', $v)) $b['primary'] = $v; elseif ($r['setting_key'] === 'brand_secondary' && preg_match('/^#[0-9a-fA-F]{6}$/', $v)) $b['secondary'] = $v; elseif (in_array($r['setting_key'], ['support_email', 'community_email'], true)) $b['email'] = $v; elseif ($r['setting_key'] === 'welcome_footer') $b['footer'] = $v; } } catch (Throwable $e) {}
  return $b;
}
function mh(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/** $o : title, preheader, greeting, paragraphs[], facts[[label,value]], code, button[label,url], note, pdfNote. Retourne [html, texte]. */
function mailRender(array $o): array {
  $b = mailBrand(); $p = $b['primary']; $d = $b['secondary']; $title = (string)($o['title'] ?? ''); $initial = mb_strtoupper(mb_substr($b['name'], 0, 1));
  $paras = ''; $text = $b['name'] . "\n" . str_repeat('=', 40) . "\n" . $title . "\n\n";
  if (!empty($o['greeting'])) { $paras .= '<p style="margin:0 0 14px;font-size:16px;font-weight:700;color:#1b1f3b">' . mh($o['greeting']) . '</p>'; $text .= $o['greeting'] . "\n\n"; }
  foreach ($o['paragraphs'] ?? [] as $para) { $paras .= '<p style="margin:0 0 14px;font-size:14.5px;line-height:1.7;color:#3b4160">' . mh($para) . '</p>'; $text .= $para . "\n\n"; }
  if (!empty($o['code'])) { $paras .= '<div style="margin:18px 0;text-align:center"><span style="display:inline-block;padding:14px 28px;border-radius:12px;background:#f1f2ff;border:1px dashed ' . $p . ';font:800 30px/1 Consolas,Menlo,monospace;letter-spacing:8px;color:' . $d . '">' . mh($o['code']) . '</span></div>'; $text .= 'CODE : ' . $o['code'] . "\n\n"; }
  if (!empty($o['facts'])) { $rows = ''; foreach ($o['facts'] as [$l, $v]) { $rows .= '<tr><td style="padding:9px 0;border-bottom:1px solid #eceef7;font-size:12px;color:#7b8199;width:42%">' . mh((string)$l) . '</td><td style="padding:9px 0;border-bottom:1px solid #eceef7;font-size:14px;font-weight:700;color:#1b1f3b">' . mh((string)$v) . '</td></tr>'; $text .= $l . ' : ' . $v . "\n"; } $paras .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:6px 0 18px">' . $rows . '</table>'; $text .= "\n"; }
  if (!empty($o['button'])) { [$bl, $bu] = $o['button']; $paras .= '<div style="margin:22px 0;text-align:center"><a href="' . mh($bu) . '" style="display:inline-block;padding:13px 28px;border-radius:10px;background:' . $p . ';color:#ffffff;font-weight:700;font-size:14.5px;text-decoration:none">' . mh($bl) . '</a></div>'; $text .= $bl . ' : ' . $bu . "\n\n"; }
  if (!empty($o['pdfNote'])) { $paras .= '<div style="margin:18px 0;padding:12px 14px;border-radius:10px;background:#f6f7fc;border-left:4px solid ' . $p . ';font-size:13px;color:#3b4160">' . mh($o['pdfNote']) . '</div>'; $text .= $o['pdfNote'] . "\n\n"; }
  if (!empty($o['note'])) { $paras .= '<p style="margin:14px 0 0;font-size:12.5px;line-height:1.6;color:#7b8199">' . mh($o['note']) . '</p>'; $text .= $o['note'] . "\n"; }
  $foot = $b['name'] . ($b['email'] ? ' - ' . $b['email'] : '') . ($b['footer'] ? ' - ' . $b['footer'] : '');
  $html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . mh($title) . '</title></head><body style="margin:0;padding:0;background:#eef0f8"><span style="display:none;max-height:0;overflow:hidden;color:transparent">' . mh((string)($o['preheader'] ?? $title)) . '</span>'
    . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef0f8"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:18px;overflow:hidden;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;box-shadow:0 8px 30px rgba(30,34,90,.12)">'
    . '<tr><td style="background:' . $p . ';padding:26px 32px"><table role="presentation" width="100%"><tr><td width="48"><div style="width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,.18);color:#fff;font:800 20px/44px Arial,sans-serif;text-align:center">' . mh($initial) . '</div></td><td style="padding-left:12px;color:#ffffff;font-size:13px;font-weight:700;letter-spacing:.6px;text-transform:uppercase">' . mh($b['name']) . '</td></tr></table></td></tr>'
    . '<tr><td style="background:' . $d . ';padding:20px 32px"><h1 style="margin:0;font-size:22px;line-height:1.3;color:#ffffff">' . mh($title) . '</h1></td></tr>'
    . '<tr><td style="padding:28px 32px 10px">' . $paras . '</td></tr><tr><td style="padding:18px 32px 26px;border-top:1px solid #eceef7;font-size:11.5px;line-height:1.6;color:#9aa0b8">' . mh($foot) . '<br>Vous recevez ce message car vous disposez d’un compte sur la plateforme.</td></tr></table></td></tr></table></body></html>';
  return [$html, trim($text) . "\n\n-- \n" . $foot . "\n"];
}
function mailFrom(): array {
  $from = getenv('MAIL_FROM') ?: ''; $name = getenv('MAIL_FROM_NAME') ?: mailBrand()['name'];
  if (!filter_var($from, FILTER_VALIDATE_EMAIL)) { try { $q = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key IN ('smtp_from','mail_from','notification_email') AND setting_value<>'' LIMIT 1"); $q->execute(); $from = (string)$q->fetchColumn(); } catch (Throwable $e) {} }
  return [filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : '', $name];
}
function mailBuildMime(string $to, string $subject, string $html, string $text, array $attachments, string $from, string $fromName): array {
  $b1 = 'g10m-' . bin2hex(random_bytes(8)); $b2 = 'g10a-' . bin2hex(random_bytes(8)); $enc = fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
  $h = 'From: ' . $enc($fromName) . " <$from>\r\nTo: $to\r\nSubject: " . $enc($subject) . "\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(10)) . '@' . (parse_url((string)(getenv('APP_URL') ?: 'http://localhost'), PHP_URL_HOST) ?: 'localhost') . ">\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$b1\"\r\n";
  $body = "--$b1\r\nContent-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b2--\r\n";
  foreach ($attachments as [$name, $data, $mime]) $body .= "--$b1\r\nContent-Type: $mime; name=\"" . addslashes($name) . "\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . addslashes($name) . "\"\r\n\r\n" . chunk_split(base64_encode($data));
  return [$h, $body . "--$b1--\r\n"];
}
function smtpDeliver(string $from, string $to, string $headers, string $body): bool {
  $host = (string)(getenv('MAIL_HOST') ?: ''); $port = (int)(getenv('MAIL_PORT') ?: 587); $encr = strtolower((string)(getenv('MAIL_ENCRYPTION') ?: 'tls')); $user = (string)(getenv('MAIL_USERNAME') ?: ''); $pass = (string)(getenv('MAIL_PASSWORD') ?: '');
  if ($host === '') return false;
  $fp = @stream_socket_client(($encr === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $en, $es, 15); if (!$fp) return false; stream_set_timeout($fp, 15);
  $read = function () use ($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
  $cmd = function (string $c, string $ok) use ($fp, $read) { fwrite($fp, $c . "\r\n"); return str_starts_with($read(), $ok); };
  try {
    if (!str_starts_with($read(), '220')) return false; $ehlo = 'g10.local'; if (!$cmd("EHLO $ehlo", '250')) return false;
    if ($encr === 'tls') { if (!$cmd('STARTTLS', '220') || !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return false; if (!$cmd("EHLO $ehlo", '250')) return false; }
    if ($user !== '') { if (!$cmd('AUTH LOGIN', '334') || !$cmd(base64_encode($user), '334') || !$cmd(base64_encode($pass), '235')) return false; }
    if (!$cmd("MAIL FROM:<$from>", '250') || !$cmd("RCPT TO:<$to>", '250') || !$cmd('DATA', '354')) return false;
    $data = preg_replace('/^\./m', '..', $headers . "\r\n" . $body); fwrite($fp, $data . "\r\n.\r\n"); $ok = str_starts_with($read(), '250'); $cmd('QUIT', '221'); return $ok;
  } finally { @fclose($fp); }
}
/** Envoie un e-mail HTML (avec version texte) et pièces jointes [[nom, contenu, mime]]. */
function mailSend(string $to, string $subject, array $opt, array $attachments = []): bool {
  [$from, $fromName] = mailFrom(); if ($from === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
  [$html, $text] = mailRender($opt); [$headers, $body] = mailBuildMime($to, $subject, $html, $text, $attachments, $from, $fromName);
  if (smtpDeliver($from, $to, $headers, $body)) return true;
  if ((string)(getenv('MAIL_HOST') ?: '') !== '') return false;
  $h = preg_replace('/^(To|Subject): .*\r\n/m', '', $headers); return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $h);
}
function mailUrl(string $path = ''): string { return mailBrand()['url'] . $path; }
function mailOtp(string $to, string $name, string $code): bool {
  return mailSend($to, 'Votre code de connexion', ['title' => 'Code de connexion', 'preheader' => 'Votre code à usage unique', 'greeting' => 'Bonjour ' . $name . ',', 'paragraphs' => ['Voici votre code de connexion à usage unique. Il est valable 10 minutes.'], 'code' => $code, 'note' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message et changez votre mot de passe.']);
}
function mailWelcome(string $to, string $name, string $password, bool $generated, bool $reset = false): bool {
  return mailSend($to, $reset ? 'Votre nouveau mot de passe' : 'Bienvenue : votre compte est prêt', ['title' => $reset ? 'Nouveau mot de passe' : 'Bienvenue dans la communauté', 'preheader' => 'Vos accès', 'greeting' => 'Bonjour ' . $name . ',', 'paragraphs' => [$reset ? 'Un administrateur a réinitialisé votre mot de passe.' : 'Un compte a été créé pour vous. Voici vos accès.', 'Pour votre sécurité, changez ce mot de passe dès votre première connexion (Paramètres > Sécurité).'], 'facts' => [['Adresse e-mail', $to], [$generated ? 'Mot de passe temporaire' : 'Mot de passe', $password]], 'button' => ['Se connecter', mailUrl('/login')]]);
}
function mailInvitation(string $to, string $kind, string $title, string $when, string $where, string $desc, string $url): bool {
  return mailSend($to, ($kind === 'meeting' ? 'Invitation à une réunion : ' : 'Invitation : ') . $title, ['title' => $kind === 'meeting' ? 'Vous êtes invité(e) à une réunion' : 'Vous êtes invité(e) à un événement', 'preheader' => $title . ' - ' . $when, 'paragraphs' => array_values(array_filter([$desc])), 'facts' => array_values(array_filter([['Titre', $title], ['Date', $when], $where !== '' ? [$kind === 'meeting' ? 'Salle' : 'Lieu', $where] : null])), 'button' => [$kind === 'meeting' ? 'Ouvrir la salle' : 'Voir l’événement', $url]]);
}
function mailReminder(string $to, string $name, string $title, string $when, string $where, string $url): bool {
  return mailSend($to, 'Rappel : ' . $title, ['title' => 'C’est bientôt !', 'preheader' => $title . ' - ' . $when, 'greeting' => 'Bonjour ' . $name . ',', 'paragraphs' => ['Un petit rappel pour ne rien manquer.'], 'facts' => array_values(array_filter([['Titre', $title], ['Date', $when], $where !== '' ? ['Lieu / lien', $where] : null])), 'button' => ['Ouvrir', $url]]);
}
function mailAccountApproved(string $to, string $name): bool {
  $pdf = brandedPdf('Compte validé', 'Attestation de validation de compte', [['Titulaire', $name], ['Adresse e-mail', $to], ['Statut du compte', 'Actif'], ['Date de validation', date('d/m/Y H:i')]], ['COMPTE ACTIF', '#16a34a'], ['Il vous reste à choisir votre formule d’adhésion pour accéder à l’ensemble de la plateforme.']);
  return mailSend($to, 'Votre compte est validé', ['title' => 'Votre compte est validé', 'preheader' => 'Bienvenue !', 'greeting' => 'Bonjour ' . $name . ',', 'paragraphs' => ['Bonne nouvelle : votre compte a été validé par l’administration. Vous pouvez dès maintenant vous connecter.'], 'pdfNote' => 'Le récapitulatif est joint à ce message en PDF.', 'button' => ['Se connecter', mailUrl('/login')]], [['attestation-compte.pdf', $pdf, 'application/pdf']]);
}
function mailMembershipDecision(string $to, string $name, string $decision, array $facts, string $note = ''): bool {
  $ok = $decision === 'approved'; $title = $ok ? 'Paiement validé : adhésion active' : ($decision === 'rejected' ? 'Paiement non retenu' : 'Mise à jour de votre adhésion');
  $pdf = brandedPdf($ok ? 'Reçu et récapitulatif d’adhésion' : 'Récapitulatif de votre demande', $title, $facts, [$ok ? 'VALIDÉ' : ($decision === 'rejected' ? 'REFUSÉ' : 'EN COURS'), $ok ? '#16a34a' : ($decision === 'rejected' ? '#dc2626' : '#d97706')], array_values(array_filter([$note, 'Conservez ce document comme justificatif.'])));
  $paras = [$ok ? 'Votre paiement a été validé et votre adhésion est active. Merci pour votre confiance.' : ($decision === 'rejected' ? 'Votre paiement n’a pas pu être validé. Consultez le récapitulatif pour en savoir plus et reprenez contact avec nous si besoin.' : 'Votre demande a été mise à jour.')];
  return mailSend($to, $title, ['title' => $title, 'preheader' => 'Récapitulatif en pièce jointe', 'greeting' => 'Bonjour ' . $name . ',', 'paragraphs' => $paras, 'pdfNote' => 'Le récapitulatif détaillé est joint à ce message en PDF.', 'button' => ['Ouvrir mon espace', mailUrl('/member/membership')]], [[$ok ? 'recu-adhesion.pdf' : 'recapitulatif-adhesion.pdf', $pdf, 'application/pdf']]);
}
