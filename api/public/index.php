<?php
declare(strict_types=1);
$envPath = dirname(__DIR__).'/.env';
if (is_file($envPath)) {
  foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line=trim($line); if ($line==='' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
    [$k,$v] = explode('=', $line, 2); if (getenv(trim($k)) === false) putenv(trim($k).'='.trim($v, " \t\n\r\0\x0B\"'"));
  }
}
header('Content-Type: application/json; charset=utf-8');
/* CORS : en production, uniquement les origines listées dans CORS_ORIGIN (séparées par des virgules).
   En développement (APP_ENV != production), localhost / 127.0.0.1 / réseau local sont acceptés automatiquement. */
$reqOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_filter(array_map('trim', explode(',', getenv('CORS_ORIGIN') ?: '')));
$isDev = (getenv('APP_ENV') ?: 'local') !== 'production';
$okOrigin = $reqOrigin !== '' && (in_array($reqOrigin, $allowed, true) || ($isDev && preg_match('#^https?://(localhost|127\.0\.0\.1|\[::1\]|10\.\d+\.\d+\.\d+|192\.168\.\d+\.\d+|172\.(1[6-9]|2\d|3[01])\.\d+\.\d+)(:\d+)?$#', $reqOrigin)));
if ($okOrigin) header('Access-Control-Allow-Origin: ' . $reqOrigin);
elseif (!$reqOrigin && $allowed) header('Access-Control-Allow-Origin: ' . $allowed[0]);
header('Vary: Origin');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Max-Age: 600');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
function respond(int $status, array $data): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function db(): PDO {
  static $pdo = null; if ($pdo instanceof PDO) return $pdo;
  $host=getenv('DB_HOST')?:'127.0.0.1'; $port=getenv('DB_PORT')?:'3306'; $name=getenv('DB_DATABASE')?:'g10_community';
  $pdo=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",getenv('DB_USERNAME')?:'root',getenv('DB_PASSWORD')?:'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false
  ]); return $pdo;
}
function smtpWrite($socket, string $line): void {
  fwrite($socket, $line."\r\n");
}
function smtpExpect($socket, array $expected): string {
  $response='';
  while (($line=fgets($socket, 515)) !== false) {
    $response.=$line;
    if (strlen($line)<4 || $line[3] === ' ') break;
  }
  $code=(int)substr($response,0,3);
  if (!in_array($code,$expected,true)) throw new RuntimeException('Réponse SMTP inattendue: '.$code);
  return $response;
}
function sendConfiguredSmtp(string $to, string $subject, string $message, string $from, string $fromName, ?string $attachmentName=null, ?string $attachmentContent=null): bool {
  $host=getenv('MAIL_HOST')?:''; if($host==='') return false;
  $port=(int)(getenv('MAIL_PORT')?:587); $encryption=strtolower(getenv('MAIL_ENCRYPTION')?:'tls');
  $connectHost=$encryption==='ssl'?'ssl://'.$host:$host;
  $socket=@stream_socket_client($connectHost.':'.$port,$errno,$errstr,12,STREAM_CLIENT_CONNECT);
  if(!$socket) return false;
  stream_set_timeout($socket,12);
  try {
    smtpExpect($socket,[220]); smtpWrite($socket,'EHLO g10-community.local'); smtpExpect($socket,[250]);
    if($encryption==='tls') { smtpWrite($socket,'STARTTLS'); smtpExpect($socket,[220]); if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('TLS impossible'); smtpWrite($socket,'EHLO g10-community.local'); smtpExpect($socket,[250]); }
    $username=getenv('MAIL_USERNAME')?:''; $password=getenv('MAIL_PASSWORD')?:'';
    if($username!=='') { smtpWrite($socket,'AUTH LOGIN'); smtpExpect($socket,[334]); smtpWrite($socket,base64_encode($username)); smtpExpect($socket,[334]); smtpWrite($socket,base64_encode($password)); smtpExpect($socket,[235]); }
    smtpWrite($socket,'MAIL FROM:<'.$from.'>'); smtpExpect($socket,[250]); smtpWrite($socket,'RCPT TO:<'.$to.'>'); smtpExpect($socket,[250,251]); smtpWrite($socket,'DATA'); smtpExpect($socket,[354]);
    $encodedSubject='=?UTF-8?B?'.base64_encode($subject).'?=';
    $headers='From: '.mb_encode_mimeheader($fromName).' <'.$from."\r\n".'To: <'.$to.">\r\n".'Subject: '.$encodedSubject."\r\n".'MIME-Version: 1.0' ."\r\n";
    if($attachmentName!==null && $attachmentContent!==null){
      $boundary='=_G10_'.bin2hex(random_bytes(12));$headers.='Content-Type: multipart/mixed; boundary="'.$boundary.'"' ."\r\n\r\n";
      $payload='--'.$boundary."\r\n".'Content-Type: text/plain; charset=UTF-8' ."\r\n".'Content-Transfer-Encoding: 8bit' ."\r\n\r\n".str_replace("\n","\r\n",str_replace("\r",'', $message))."\r\n";
      $payload.='--'.$boundary."\r\n".'Content-Type: application/pdf; name="'.$attachmentName.'"' ."\r\n".'Content-Transfer-Encoding: base64' ."\r\n".'Content-Disposition: attachment; filename="'.$attachmentName.'"' ."\r\n\r\n".chunk_split(base64_encode($attachmentContent)).'--'.$boundary."--\r\n";
    }else{$headers.='Content-Type: text/plain; charset=UTF-8' ."\r\n".'Content-Transfer-Encoding: 8bit' ."\r\n\r\n";$payload=str_replace("\n","\r\n",str_replace("\r",'', $message));}
    $payload=preg_replace('/(^|\r\n)\./','$1..',$payload)??$payload;
    fwrite($socket,$payload."\r\n.\r\n"); smtpExpect($socket,[250]); smtpWrite($socket,'QUIT'); smtpExpect($socket,[221]); fclose($socket); return true;
  } catch (Throwable $e) { fclose($socket); return false; }
}
function sendAccountApprovedEmail(string $email, string $name): bool { return mailAccountApproved($email, $name); }
function makeMembershipSummaryPdf(string $name,string $plan,string $amount,string $currency,string $decision): string {
  $lines=['G10 INTERNATIONAL COMMUNITY','RECAPITULATIF DE DEMANDE D ADHESION','', 'Membre : '.$name,'Formule : '.$plan,'Montant : '.$amount.' '.$currency,'Statut : '.strtoupper($decision),'Date : '.date('Y-m-d H:i:s'),'','Ce document est un recapitulatif de la decision administrative.'];
  $escape=static function(string $v): string {$v=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$v)?:$v;return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$v);};
  $stream="BT\n/F1 14 Tf\n50 790 Td\n";foreach($lines as $i=>$line){if($i>0)$stream.="0 -24 Td\n";$stream.='('.$escape($line).") Tj\n";} $stream.="ET";
  $objs=[];$objs[]='<< /Type /Catalog /Pages 2 0 R >>';$objs[]='<< /Type /Pages /Kids [3 0 R] /Count 1 >>';$objs[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>';$objs[]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';$objs[]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";$pdf="%PDF-1.4\n";$offsets=[0];foreach($objs as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 ".(count($objs)+1)."\n0000000000 65535 f \n";for($i=1;$i<count($offsets);$i++)$pdf.=sprintf('%010d 00000 n ', $offsets[$i])."\n";$pdf.='trailer << /Size '.(count($objs)+1).' /Root 1 0 R >>' ."\nstartxref\n".$xref."\n%%EOF";return $pdf;
}
function sendMembershipDecisionEmail(string $email,string $name,string $planName,string $amount,string $currency,string $decision): bool {
  return mailMembershipDecision($email, $name, $decision, [['Titulaire', $name], ['Formule', $planName], ['Montant', $amount . ' ' . $currency], ['Décision', ['approved' => 'Validée', 'rejected' => 'Refusée'][$decision] ?? strtoupper($decision)], ['Date', date('d/m/Y H:i')]]);
}
function hasActiveMembership(int $userId): bool {
  try { $q=db()->prepare("SELECT COUNT(*) FROM memberships WHERE user_id=? AND status='active' AND (expires_at IS NULL OR expires_at>=CURDATE())"); $q->execute([$userId]); return (int)$q->fetchColumn()>0; }
  catch (PDOException $e) { return false; }
}
function bearerToken(): ?string {
  $auth=$_SERVER['HTTP_AUTHORIZATION']??'';
  return preg_match('/^Bearer\s+([a-f0-9]{64})$/i',trim($auth),$m) ? $m[1] : null;
}
function requireSuperAdmin(): array {
  $user=authenticatedUser();
  if (($user['role'] ?? '') !== 'super_admin') respond(403,['message'=>'Seul le super administrateur peut modifier les droits globaux.']);
  return $user;
}
function authenticatedUser(bool $adminOnly=false): array {
  $token=bearerToken(); if (!$token) respond(401,['message'=>'Authentification requise.']);
  try {
    $q=db()->prepare('SELECT u.id,u.name,u.email,u.role,u.status,u.custom_role_id,u.muted_until,cr.admin_space,cr.name AS custom_role_name FROM user_sessions s JOIN users u ON u.id=s.user_id LEFT JOIN custom_roles cr ON cr.id=u.custom_role_id WHERE s.token_hash=? AND s.expires_at>NOW() LIMIT 1');
    $q->execute([hash('sha256',$token)]); $u=$q->fetch();
    if (!$u || $u['status']!=='active') respond(401,['message'=>'Session expirée ou compte inactif.']);
    $isAdmin=in_array($u['role'],['admin','super_admin','moderator'],true) || !empty($u['admin_space']) || hasAdminGradePerms($u);
    if ($adminOnly && !$isAdmin) respond(403,['message'=>'Accès administrateur refusé.']);
    $requestPath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: strtok((string)($_SERVER['REQUEST_URI']??'/'),'?');
    $membershipAllowed=str_starts_with($requestPath,'/api/membership/') || $requestPath==='/api/notifications' || str_starts_with($requestPath,'/api/notifications/') || $requestPath==='/api/auth/me' || $requestPath==='/api/auth/logout' || str_starts_with($requestPath,'/api/support/') || str_starts_with($requestPath,'/api/me/');
    if (!$isAdmin && !$membershipAllowed && !hasActiveMembership((int)$u['id'])) respond(403,['message'=>'Votre compte est validé. Pour accéder aux autres fonctionnalités, votre adhésion doit être validée par l’administration après confirmation du paiement.','code'=>'MEMBERSHIP_REQUIRED']);
    $GLOBALS['g10_user']=$u; if ($adminOnly) enforceRoutePermission($u); return $u;
  } catch (PDOException $e) { respond(500,['message'=>'Erreur de base de données. Vérifiez la configuration MySQL.']); }
}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: strtok((string)($_SERVER['REQUEST_URI']??'/'),'?');
$method=$_SERVER['REQUEST_METHOD'];
$body=json_decode(file_get_contents('php://input') ?: '{}',true) ?: [];
require_once __DIR__.'/../src/core.php';
applyCommunityTimezone();
require __DIR__.'/routes_extra.php';
if ($path==='/api/health' && $method==='GET') respond(200,['ok'=>true,'app'=>'G10 International Community']);
if ($path==='/api/member-card/verify' && $method==='GET') { $code=trim((string)($_GET['code']??'')); if($code===''||mb_strlen($code)>80)respond(400,['valid'=>false,'message'=>'Code de vérification manquant ou invalide.']); try{$q=db()->prepare("SELECT mc.card_number,mc.status,mc.issued_at,u.name FROM member_cards mc JOIN users u ON u.id=mc.user_id WHERE mc.card_number=? LIMIT 1");$q->execute([$code]);$c=$q->fetch();if(!$c||$c['status']!=='active')respond(200,['valid'=>false,'community'=>'G10 International Community','message'=>'Carte introuvable, suspendue ou révoquée.']);respond(200,['valid'=>true,'community'=>'G10 International Community','card_number'=>$c['card_number'],'member_name'=>$c['name'],'issued_at'=>$c['issued_at'],'status'=>'active','message'=>'Carte membre G10 authentique et active.']);}catch(PDOException $e){respond(503,['valid'=>false,'message'=>'Vérification temporairement indisponible.']);} }
if (preg_match('#^/uploads/((?:favicon|login-hero)-[a-f0-9]+\.(?:png|jpg|webp))$#',$path,$fm) && $method==='GET') { $file=__DIR__.'/uploads/'.$fm[1];if(!is_file($file)){http_response_code(404);exit;} $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file);if(!in_array($mime,['image/png','image/jpeg','image/webp'],true)){http_response_code(404);exit;}header('Content-Type: '.$mime);header('Cache-Control: public, max-age=86400');readfile($file);exit;}
if ($path==='/api/public/status' && $method==='GET') { try { $v=db()->query("SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN ('maintenance_mode','site_title','community_name','community_description','welcome_eyebrow','welcome_title','welcome_description','welcome_footer','login_image_path','favicon_path','logo_path','brand_primary','mobile_app_url','ios_app_url','android_app_url')")->fetchAll();$s=[];foreach($v as $x)$s[$x['setting_key']]=$x['setting_value'];respond(200,['maintenance'=>($s['maintenance_mode']??'0')==='1','settings'=>$s]); } catch(Throwable $e){respond(200,['maintenance'=>false,'settings'=>[]]);} }

if ($path==='/api/auth/register' && $method==='POST') {
  try { $registrationSetting=db()->query("SELECT setting_value FROM app_settings WHERE setting_key='member_registration' LIMIT 1")->fetchColumn(); if($registrationSetting==='0') respond(403,['message'=>'Les inscriptions publiques sont temporairement désactivées. Contactez la communauté.']); } catch(PDOException $e) { /* La base doit être migrée avant la mise en service. */ }
  $name=trim((string)($body['name']??'')); $email=strtolower(trim((string)($body['email']??''))); $password=(string)($body['password']??''); $phone=trim((string)($body['phone']??'')); $phoneCountry=strtoupper(trim((string)($body['phone_country_code']??''))); $countryCalling=trim((string)($body['calling_code']??''));
  $identity=(string)($body['identity_image']??''); $identityMime=(string)($body['identity_mime']??''); $avatar=(string)($body['avatar_image']??''); $avatarMime=(string)($body['avatar_mime']??'');
  if (mb_strlen($name)<2 || mb_strlen($name)>160) respond(422,['message'=>'Le nom doit contenir entre 2 et 160 caractères.']);
  if (!filter_var($email,FILTER_VALIDATE_EMAIL)) respond(422,['message'=>'Adresse e-mail invalide.']);
  if (strlen($password)<12 || !preg_match('/[A-Za-z]/',$password) || !preg_match('/\d/',$password)) respond(422,['message'=>'Le mot de passe doit contenir au moins 12 caractères, une lettre et un chiffre.']);
  if ($identity==='' || !in_array($identityMime,['image/jpeg','image/png','image/webp','application/pdf'],true)) respond(422,['message'=>'Une pièce d’identité au format JPG, PNG, WEBP ou PDF est obligatoire.']);
  if ($phone!=='' && (!preg_match('/^[0-9 ()-]{5,25}$/',$phone) || !preg_match('/^[A-Z]{2}$/',$phoneCountry) || !preg_match('/^\+[0-9]{1,4}$/',$countryCalling))) respond(422,['message'=>'Sélectionnez un pays et saisissez un numéro de téléphone valide sans indicatif.']);
  if ($avatar!=='' && !in_array($avatarMime,['image/jpeg','image/png','image/webp'],true)) respond(422,['message'=>'La photo de profil doit être au format JPG, PNG ou WEBP.']);
  $identityBytes=base64_decode($identity,true); $avatarBytes=$avatar!==''?base64_decode($avatar,true):null;
  if ($identityBytes===false || strlen($identityBytes)>5*1024*1024) respond(422,['message'=>'La pièce d’identité est invalide ou dépasse 5 Mo.']);
  if ($identityBytes!==false) { $detected=(new finfo(FILEINFO_MIME_TYPE))->buffer($identityBytes); if (!in_array($detected,['image/jpeg','image/png','image/webp','application/pdf'],true) || $detected!==$identityMime) respond(422,['message'=>'Le contenu du fichier ne correspond pas au format annoncé.']); }
  if ($avatar!=='' && ($avatarBytes===false || strlen((string)$avatarBytes)>5*1024*1024)) respond(422,['message'=>'La photo de profil est invalide ou dépasse 5 Mo.']);
  $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf']; $storage=dirname(__DIR__).'/storage/private';
  if (!is_dir($storage) && !mkdir($storage,0700,true) && !is_dir($storage)) respond(500,['message'=>'Stockage privé indisponible.']);
  $identityName=bin2hex(random_bytes(20)).'.'.$ext[$identityMime]; $avatarName=$avatar!==''?bin2hex(random_bytes(20)).'.'.$ext[$avatarMime]:null;
  try {
    if (file_put_contents($storage.'/'.$identityName,$identityBytes,LOCK_EX)===false) respond(500,['message'=>'Impossible de stocker le document d’identité.']);
    if ($avatarName && file_put_contents($storage.'/'.$avatarName,(string)$avatarBytes,LOCK_EX)===false) { @unlink($storage.'/'.$identityName); respond(500,['message'=>'Impossible de stocker la photo de profil.']); }
    $pdo=db();$pdo->beginTransaction();
    $fullPhone=$phone!==''?$countryCalling.' '.preg_replace('/[^0-9]/','',$phone):null;
    $q=$pdo->prepare("INSERT INTO users (name,email,phone,phone_country_code,password_hash,role,status) VALUES (?,?,?,?,?,'member','pending')");
    $q->execute([$name,$email,$fullPhone,$phoneCountry?:null,password_hash($password,PASSWORD_DEFAULT)]);$id=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO user_profiles(user_id,avatar_url,country_code,phone_country_code,calling_code) VALUES(?,?,?,?,?)')->execute([$id,$avatarName?'private-avatar:'.$avatarName:null,$phoneCountry?:null,$phoneCountry?:null,$countryCalling?:null]);
    $pdo->prepare("INSERT INTO member_verifications(user_id,identity_path,identity_mime,status) VALUES(?,?,?,'pending')")->execute([$id,$identityName,$identityMime]);
    $pdo->prepare("INSERT INTO notifications(user_id,title,body) VALUES(?,?,?)")->execute([$id,'Demande d’inscription reçue','Votre compte est en attente de validation par un administrateur.']);
    $pdo->commit();respond(201,['message'=>'Votre demande d’inscription et vos pièces d’identité ont été envoyées. Vous pourrez vous connecter après validation par un administrateur.']);
  } catch (PDOException $e) { if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack(); if(isset($identityName))@unlink($storage.'/'.$identityName);if(isset($avatarName)&&$avatarName)@unlink($storage.'/'.$avatarName);if ($e->getCode()==='23000') respond(409,['message'=>'Cette adresse e-mail est déjà utilisée.']); respond(500,['message'=>'Impossible de créer le compte. Vérifiez le schéma MySQL et la migration.']); }
}
if ($path==='/api/auth/login' && $method==='POST') {
  $email=strtolower(trim((string)($body['email']??''))); $password=(string)($body['password']??'');
  if (!filter_var($email,FILTER_VALIDATE_EMAIL) || $password==='') respond(422,['message'=>'Veuillez saisir un e-mail et un mot de passe valides.']);
  try {
    $stmt=db()->prepare('SELECT id,name,email,password_hash,role,status FROM users WHERE email=? LIMIT 1'); $stmt->execute([$email]); $user=$stmt->fetch();
    if (!$user || !password_verify($password,$user['password_hash'])) respond(401,['message'=>'E-mail ou mot de passe incorrect.']);
    if ($user['status']!=='active') respond(403,['message'=>'Votre compte n’est pas encore actif. Contactez un administrateur.']);
    $flag=db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key='feature_mfa_required'");$flag->execute();if($flag->fetchColumn()==='1'){$otp=(string)random_int(100000,999999);db()->prepare('DELETE FROM login_otps WHERE user_id=?')->execute([$user['id']]);db()->prepare('INSERT INTO login_otps(user_id,code_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE))')->execute([$user['id'],hash('sha256',$otp)]);$sent=mailOtp($user['email'],(string)$user['name'],(string)$otp);if(!$sent){db()->prepare('DELETE FROM login_otps WHERE user_id=?')->execute([$user['id']]);respond(503,['message'=>'La double authentification est activée mais l’e-mail OTP n’a pas pu être envoyé. Vérifiez la configuration SMTP.']);}respond(202,['otp_required'=>true,'email'=>$user['email'],'message'=>'Un code de vérification temporaire a été envoyé par e-mail.']);}
    $token=bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO user_sessions (user_id,token_hash,expires_at,created_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 12 HOUR),NOW())')->execute([$user['id'],hash('sha256',$token)]);
    db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$user['id']]);
    $membershipActive=hasActiveMembership((int)$user['id']); unset($user['password_hash'],$user['status']); $user['membership_active']=$membershipActive; $user['admin_space']=userAdminSpace($user); $user['must_change_password']=(bool)db()->query('SELECT must_change_password FROM users WHERE id='.(int)$user['id'])->fetchColumn(); respond(200,['token'=>$token,'user'=>$user]);
  } catch (PDOException $e) { respond(500,['message'=>'Erreur de base de données. Vérifiez la configuration et le schéma MySQL.']); }
}
if ($path==='/api/auth/verify-otp' && $method==='POST') { $email=strtolower(trim((string)($body['email']??'')));$code=trim((string)($body['code']??''));if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[0-9]{6}$/',$code))respond(422,['message'=>'Saisissez le code à 6 chiffres reçu par e-mail.']);try{$q=db()->prepare('SELECT o.id,o.user_id,u.id,u.name,u.email,u.role,u.status FROM login_otps o JOIN users u ON u.id=o.user_id WHERE u.email=? AND o.code_hash=? AND o.expires_at>NOW() ORDER BY o.id DESC LIMIT 1');$q->execute([$email,hash('sha256',$code)]);$user=$q->fetch();if(!$user)respond(401,['message'=>'Code incorrect ou expiré. Recommencez la connexion.']);db()->prepare('DELETE FROM login_otps WHERE user_id=?')->execute([$user['user_id']]);if($user['status']!=='active')respond(403,['message'=>'Compte non actif.']);$token=bin2hex(random_bytes(32));db()->prepare('INSERT INTO user_sessions(user_id,token_hash,expires_at,created_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 12 HOUR),NOW())')->execute([$user['user_id'],hash('sha256',$token)]);db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$user['user_id']]);$membershipActive=hasActiveMembership((int)$user['user_id']);unset($user['password_hash'],$user['status'],$user['user_id'],$user['id']);$user['membership_active']=$membershipActive; $user['admin_space']=userAdminSpace($user); $user['must_change_password']=(bool)db()->query('SELECT must_change_password FROM users WHERE id='.(int)$user['id'])->fetchColumn();respond(200,['token'=>$token,'user'=>$user]);}catch(PDOException $e){respond(500,['message'=>'Erreur lors de la vérification OTP.']);}}
if ($path==='/api/auth/me' && $method==='GET') { $u=authenticatedUser(); unset($u['status']); $u['admin_space']=in_array($u['role'],['admin','super_admin','moderator'],true)||!empty($u['admin_space'])||hasAdminGradePerms($u); $u['membership_active']=hasActiveMembership((int)$u['id']); $u['must_change_password']=(bool)db()->query('SELECT must_change_password FROM users WHERE id='.(int)$u['id'])->fetchColumn(); $u['permissions']=array_keys(array_filter(effectivePermissions($u))); $u['settings']=userSettings((int)$u['id']); respond(200,['user'=>$u]); }
if ($path==='/api/auth/logout' && $method==='POST') {
  $token=bearerToken(); if (!$token) respond(401,['message'=>'Authentification requise.']);
  try { db()->prepare('DELETE FROM user_sessions WHERE token_hash=?')->execute([hash('sha256',$token)]); respond(200,['message'=>'Déconnexion effectuée.']); }
  catch(PDOException $e) { respond(500,['message'=>'Erreur lors de la déconnexion.']); }
}
if ($path==='/api/admin/dashboard' && $method==='GET') {
  $u=authenticatedUser(true);
  try { $members=(int)db()->query("SELECT COUNT(*) FROM users WHERE role='member'")->fetchColumn(); respond(200,['user'=>$u,'stats'=>['members'=>$members]]); }
  catch(PDOException $e) { respond(500,['message'=>'Erreur de base de données.']); }
}

// Profil personnel : l'utilisateur ne peut lire/modifier que son propre profil.
if ($path==='/api/profile/avatar' && $method==='GET') {
  $u=authenticatedUser();try{$q=db()->prepare('SELECT avatar_url FROM user_profiles WHERE user_id=?');$q->execute([$u['id']]);$v=$q->fetch();$stored=(string)($v['avatar_url']??'');if(!str_starts_with($stored,'private-avatar:'))respond(404,['message'=>'Aucune photo de profil.']);$file=dirname(__DIR__).'/storage/private/'.substr($stored,15);if(!is_file($file))respond(404,['message'=>'Photo introuvable.']);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file);if(!in_array($mime,['image/jpeg','image/png','image/webp'],true))respond(404,['message'=>'Format d’image invalide.']);header('Content-Type: '.$mime);header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');readfile($file);exit;}catch(PDOException $e){respond(500,['message'=>'Impossible de charger la photo.']);}
}
if ($path==='/api/reference/geography' && $method==='GET') {
  try { $countries=db()->query('SELECT iso_code,name,calling_code FROM countries ORDER BY name')->fetchAll(); $regions=db()->query('SELECT r.id,r.name,c.iso_code country_code FROM regions r JOIN countries c ON c.id=r.country_id ORDER BY r.name')->fetchAll(); $cities=db()->query('SELECT ci.id,ci.name,r.name region_name,c.iso_code country_code FROM cities ci JOIN regions r ON r.id=ci.region_id JOIN countries c ON c.id=r.country_id ORDER BY ci.name')->fetchAll(); respond(200,['countries'=>$countries,'regions'=>$regions,'cities'=>$cities]); } catch(PDOException $e) { respond(200,['countries'=>[],'regions'=>[],'cities'=>[]]); }
}
if ($path==='/api/profile' && $method==='GET') {
  $u=authenticatedUser();
  try {
    $q=db()->prepare('SELECT u.id,u.name,u.email,u.phone,p.avatar_url,p.bio,p.profession,p.country_code,p.region,p.city,p.phone_country_code,p.calling_code,p.visibility FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=? LIMIT 1');
    $q->execute([$u['id']]); $profile=$q->fetch();if($profile&&str_starts_with((string)($profile['avatar_url']??''),'private-avatar:')){$avatarFile=dirname(__DIR__).'/storage/private/'.substr((string)$profile['avatar_url'],15);if(is_file($avatarFile)){$mime=(new finfo(FILEINFO_MIME_TYPE))->file($avatarFile);if(in_array($mime,['image/jpeg','image/png','image/webp'],true))$profile['avatar_url']='data:'.$mime.';base64,'.base64_encode((string)file_get_contents($avatarFile));else $profile['avatar_url']=null;}else $profile['avatar_url']=null;}
    respond(200,['profile'=>$profile]);
  } catch(PDOException $e) { respond(500,['message'=>'Impossible de charger votre profil. Vérifiez le schéma MySQL.']); }
}
if ($path==='/api/profile' && $method==='PATCH') {
  $u=authenticatedUser();
  $name=trim((string)($body['name']??'')); $phone=trim((string)($body['phone']??'')); $phoneCountry=strtoupper(trim((string)($body['phone_country_code']??''))); $countryCalling=trim((string)($body['calling_code']??''));
  $bio=trim((string)($body['bio']??'')); $profession=trim((string)($body['profession']??''));
  $country=strtoupper(trim((string)($body['country_code']??''))); $region=trim((string)($body['region']??'')); $city=trim((string)($body['city']??''));
  $visibility=(string)($body['visibility']??'members'); $avatarImage=(string)($body['avatar_image']??''); $avatarMime=(string)($body['avatar_mime']??''); if($avatarImage!==''&&!in_array($avatarMime,['image/jpeg','image/png','image/webp'],true))respond(422,['message'=>'La photo doit être au format JPG, PNG ou WEBP.']); $avatarBytes=$avatarImage!==''?base64_decode($avatarImage,true):null; if($avatarImage!==''&&($avatarBytes===false||strlen((string)$avatarBytes)>5*1024*1024))respond(422,['message'=>'Photo invalide ou supérieure à 5 Mo.']);
  if(mb_strlen($name)<2 || mb_strlen($name)>160) respond(422,['message'=>'Le nom doit contenir entre 2 et 160 caractères.']);
  if(mb_strlen($phone)>40 || mb_strlen($bio)>2000 || mb_strlen($profession)>160 || mb_strlen($region)>120 || mb_strlen($city)>120) respond(422,['message'=>'Un des champs dépasse la longueur autorisée.']);
  if($country!=='' && !preg_match('/^[A-Z]{2}$/',$country)) respond(422,['message'=>'Le code pays doit comporter deux lettres (ex. GA, TN, FR).']);
  if(!in_array($visibility,['public','members','private'],true)) respond(422,['message'=>'Niveau de visibilité invalide.']);
  try {
    db()->beginTransaction();
    db()->prepare('UPDATE users SET name=?,phone=? WHERE id=?')->execute([$name,$phone?:null,$u['id']]);
    $q=db()->prepare('INSERT INTO user_profiles(user_id,bio,profession,country_code,region,city,phone_country_code,calling_code,visibility) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE bio=VALUES(bio),profession=VALUES(profession),country_code=VALUES(country_code),region=VALUES(region),city=VALUES(city),phone_country_code=VALUES(phone_country_code),calling_code=VALUES(calling_code),visibility=VALUES(visibility)');
    $q->execute([$u['id'],$bio?:null,$profession?:null,$country?:null,$region?:null,$city?:null,$phoneCountry?:($country?:null),$countryCalling?:null,$visibility]);
    if($avatarImage!==''){ $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$avatarMime];$dir=dirname(__DIR__).'/storage/private';if(!is_dir($dir))mkdir($dir,0750,true);$file=bin2hex(random_bytes(20)).'.'.$ext;if(file_put_contents($dir.'/'.$file,(string)$avatarBytes,LOCK_EX)===false)throw new RuntimeException('Stockage photo impossible.');$db=db();$db->prepare('INSERT INTO user_profiles(user_id,avatar_url) VALUES(?,?) ON DUPLICATE KEY UPDATE avatar_url=VALUES(avatar_url)')->execute([$u['id'],'private-avatar:'.$file]);}
    db()->commit(); respond(200,['message'=>'Profil mis à jour.','name'=>$name]);
  } catch(PDOException $e) { if(db()->inTransaction())db()->rollBack(); respond(500,['message'=>'Impossible d’enregistrer le profil.']); }
}
if ($path==='/api/directory' && $method==='GET') {
  authenticatedUser();
  try {
    $search=trim((string)($_GET['search']??'')); $country=strtoupper(trim((string)($_GET['country']??'')));
    $sql="SELECT u.id,u.name,p.avatar_url,p.bio,p.profession,p.country_code,p.region,p.city FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.role IN ('member','moderator') AND u.status='active' AND COALESCE(p.visibility,'members') IN ('public','members')"; $params=[];
    if($search!==''){ $sql.=' AND (u.name LIKE ? OR p.profession LIKE ? OR p.city LIKE ? OR p.region LIKE ?)'; $term='%'.$search.'%'; array_push($params,$term,$term,$term,$term); }
    if($country!=='' && preg_match('/^[A-Z]{2}$/',$country)){ $sql.=' AND p.country_code=?'; $params[]=$country; }
    $sql.=' ORDER BY u.name ASC LIMIT 200'; $q=db()->prepare($sql);$q->execute($params);respond(200,['members'=>$q->fetchAll(),'limit'=>200]);
  } catch(PDOException $e) { respond(500,['message'=>'Impossible de charger l’annuaire. Vérifiez le schéma MySQL.']); }
}

// Gestion des pays et des branches - réservée à l'administration.
if ($path==='/api/admin/countries' && $method==='GET') {
  authenticatedUser(true);
  try { $rows=db()->query('SELECT c.id,c.iso_code,c.name,c.calling_code,COUNT(DISTINCT b.id) branch_count,COUNT(DISTINCT bm.user_id) member_count FROM countries c LEFT JOIN branches b ON b.country_id=c.id LEFT JOIN branch_members bm ON bm.branch_id=b.id GROUP BY c.id ORDER BY c.name')->fetchAll(); respond(200,['countries'=>$rows]); }
  catch(PDOException $e) { respond(500,['message'=>'Impossible de charger les pays.']); }
}
if ($path==='/api/admin/countries' && $method==='POST') {
  authenticatedUser(true); $code=strtoupper(trim((string)($body['iso_code']??''))); $name=trim((string)($body['name']??''));
  if(!preg_match('/^[A-Z]{2}$/',$code)||mb_strlen($name)<2||mb_strlen($name)>120) respond(422,['message'=>'Indiquez un code ISO de 2 lettres et un nom de pays valide.']);
  try { $q=db()->prepare('INSERT INTO countries(iso_code,name,calling_code) VALUES(?,?,NULL)');$q->execute([$code,$name]);respond(201,['message'=>'Pays ajouté.','id'=>(int)db()->lastInsertId()]); }
  catch(PDOException $e) { if($e->getCode()==='23000') respond(409,['message'=>'Ce code pays existe déjà.']);respond(500,['message'=>'Impossible d’ajouter le pays.']); }
}
if ($path==='/api/admin/branches' && $method==='GET') {
  authenticatedUser(true);
  try { $rows=db()->query('SELECT b.id,b.name,COALESCE(ci.name,b.city) city,b.status,b.country_id,c.iso_code,c.name country_name,b.city_id,COUNT(DISTINCT bm.user_id) member_count FROM branches b LEFT JOIN countries c ON c.id=b.country_id LEFT JOIN cities ci ON ci.id=b.city_id LEFT JOIN branch_members bm ON bm.branch_id=b.id GROUP BY b.id ORDER BY c.name,b.name')->fetchAll();respond(200,['branches'=>$rows]); }
  catch(PDOException $e) { respond(500,['message'=>'Impossible de charger les branches.']); }
}
if ($path==='/api/admin/branches' && $method==='POST') {
  authenticatedUser(true);$name=trim((string)($body['name']??''));$city=trim((string)($body['city']??''));$cityId=isset($body['city_id'])&&$body['city_id']!==''?(int)$body['city_id']:null;$countryId=isset($body['country_id'])&&$body['country_id']!==''?(int)$body['country_id']:null;
  if(mb_strlen($name)<2||mb_strlen($name)>160||mb_strlen($city)>120) respond(422,['message'=>'Nom de branche invalide.']);
  try { if($cityId!==null){$q=db()->prepare('SELECT c.id country_id FROM cities ci JOIN regions r ON r.id=ci.region_id JOIN countries c ON c.id=r.country_id WHERE ci.id=?');$q->execute([$cityId]);$cityRow=$q->fetch();if(!$cityRow)respond(422,['message'=>'Ville introuvable.']);$countryId=(int)$cityRow['country_id'];$q=db()->prepare('INSERT INTO branches(country_id,city_id,name,city,status) VALUES(?,?,?,NULL,\'active\')');$q->execute([$countryId,$cityId,$name]);}else{$q=db()->prepare('INSERT INTO branches(country_id,name,city,status) VALUES(?,?,?,\'active\')');$q->execute([$countryId,$name,$city?:null]);}respond(201,['message'=>'Branche créée.','id'=>(int)db()->lastInsertId()]); }
  catch(PDOException $e) { respond(500,['message'=>'Impossible de créer la branche.']); }
}
if (preg_match('#^/api/admin/branches/(\d+)$#',$path,$m) && $method==='PATCH') {
  authenticatedUser(true);$id=(int)$m[1];$status=(string)($body['status']??'');
  if(!in_array($status,['active','inactive'],true))respond(422,['message'=>'Statut invalide.']);
  try {$q=db()->prepare('UPDATE branches SET status=? WHERE id=?');$q->execute([$status,$id]);if(!$q->rowCount()){$c=db()->prepare('SELECT id FROM branches WHERE id=?');$c->execute([$id]);if(!$c->fetch())respond(404,['message'=>'Branche introuvable.']);}respond(200,['message'=>'Statut de la branche mis à jour.']);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de modifier la branche.']);}
}
if ($path==='/api/admin/members/assign-all-branches' && $method==='POST') {
  $admin=authenticatedUser(true);$userId=(int)($body['user_id']??0);$confirmed=($body['confirmed']??false)===true;
  if($userId<1)respond(422,['message'=>'Sélectionnez un membre valide.']);
  if(!$confirmed)respond(409,['message'=>'Une confirmation explicite est requise pour affecter ce membre à toutes les branches.']);
  try {$q=db()->prepare("SELECT id FROM users WHERE id=? AND status='active' AND role IN ('member','moderator')");$q->execute([$userId]);if(!$q->fetch())respond(404,['message'=>'Membre actif introuvable.']);
    $q=db()->prepare("SELECT id FROM branches WHERE status='active'");$q->execute();$branches=$q->fetchAll(PDO::FETCH_COLUMN);
    if(!$branches)respond(422,['message'=>'Aucune branche active n’est disponible.']);
    db()->beginTransaction();$ins=db()->prepare('INSERT INTO branch_members(branch_id,user_id,member_title) VALUES(?,?,NULL) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)');foreach($branches as $branchId)$ins->execute([(int)$branchId,$userId]);
    db()->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,ip_address,metadata) VALUES(?,?,?,?,?)')->execute([$admin['id'],'member.assigned_all_branches','branch_members',$_SERVER['REMOTE_ADDR']??null,json_encode(['user_id'=>$userId,'branch_count'=>count($branches)])]);db()->commit();respond(200,['message'=>'Le membre a été ajouté à toutes les '.count($branches).' branches actives.','count'=>count($branches)]);
  } catch(Throwable $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible d’affecter le membre à toutes les branches.']);}
}
if (preg_match('#^/api/admin/branches/(\d+)/members$#',$path,$m) && $method==='POST') {
  authenticatedUser(true);$branchId=(int)$m[1];$userId=(int)($body['user_id']??0);$title=trim((string)($body['member_title']??''));
  if($userId<1)respond(422,['message'=>'Sélectionnez un membre valide.']);
  try {$q=db()->prepare("SELECT id FROM branches WHERE id=? AND status='active'");$q->execute([$branchId]);if(!$q->fetch())respond(404,['message'=>'Branche active introuvable.']);$q=db()->prepare("SELECT id FROM users WHERE id=? AND status='active' AND role IN ('member','moderator')");$q->execute([$userId]);if(!$q->fetch())respond(404,['message'=>'Membre actif introuvable.']);$q=db()->prepare('INSERT INTO branch_members(branch_id,user_id,member_title) VALUES(?,?,?) ON DUPLICATE KEY UPDATE member_title=VALUES(member_title)');$q->execute([$branchId,$userId,$title?:null]);respond(200,['message'=>'Membre affecté à la branche.']);}
  catch(PDOException $e){respond(500,['message'=>'Impossible d’affecter le membre.']);}
}

// Administration des membres : toutes les opérations sont protégées côté serveur.
if ($path==='/api/admin/members' && $method==='GET') {
  authenticatedUser(true);
  try {
    $search=trim((string)($_GET['search']??'')); $status=trim((string)($_GET['status']??''));
    $sql="SELECT u.id,u.name,u.email,u.phone,u.role,u.status,u.created_at,u.last_login_at,v.status verification_status FROM users u LEFT JOIN member_verifications v ON v.user_id=u.id WHERE u.role IN ('member','moderator')"; $params=[];
    if ($search!=='') { $sql.=' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; $term='%'.$search.'%'; array_push($params,$term,$term,$term); }
    if (in_array($status,['pending','active','suspended','deleted'],true)) { $sql.=' AND u.status=?'; $params[]=$status; }
    $sql.=' ORDER BY u.created_at DESC LIMIT 300'; $q=db()->prepare($sql); $q->execute($params); $rows=$q->fetchAll();
    $counts=db()->query("SELECT status,COUNT(*) total FROM users WHERE role IN ('member','moderator') GROUP BY status")->fetchAll(); $stats=['pending'=>0,'active'=>0,'suspended'=>0,'deleted'=>0]; foreach($counts as $c){$stats[$c['status']]=(int)$c['total'];}
    respond(200,['members'=>$rows,'stats'=>$stats]);
  } catch(PDOException $e) { respond(500,['message'=>'Impossible de charger les membres. Vérifiez le schéma MySQL.']); }
}
if ($path==='/api/admin/members' && $method==='POST') {
  authenticatedUser(true); respond(403,['message'=>'Les membres doivent créer leur propre compte depuis la page de connexion. Utilisez la gestion des membres uniquement pour vérifier et activer les demandes.']);
}

if (preg_match('#^/api/admin/members/(\d+)/identity$#',$path,$m) && $method==='GET') {
  $reviewer=authenticatedUser(true);if(!in_array($reviewer['role'],['admin','super_admin'],true))respond(403,['message'=>'Seuls les administrateurs peuvent consulter les cartes d’identité.']);$id=(int)$m[1];
  try {$q=db()->prepare('SELECT identity_path,identity_mime FROM member_verifications WHERE user_id=?');$q->execute([$id]);$v=$q->fetch();if(!$v)respond(404,['message'=>'Aucune pièce d’identité trouvée.']);$file=dirname(__DIR__).'/storage/private/'.$v['identity_path'];if(!is_file($file))respond(404,['message'=>'La pièce d’identité est introuvable sur le serveur.']);header('Content-Type: '.$v['identity_mime']);header('Content-Disposition: inline; filename="identity-'.$id.'.'.pathinfo($file,PATHINFO_EXTENSION).'"');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');readfile($file);exit;}catch(PDOException $e){respond(500,['message'=>'Impossible de consulter le document.']);}
}
if (preg_match('#^/api/admin/members/(\d+)$#',$path,$match) && $method==='PATCH') {
  $actor=authenticatedUser(true); $id=(int)$match[1]; $status=(string)($body['status']??'');
  if($id===(int)$actor['id'] && $status!=='active') respond(422,['message'=>'Vous ne pouvez pas désactiver votre propre compte.']);
  if(!in_array($status,['active','pending','suspended','deleted'],true)) respond(422,['message'=>'Statut invalide.']);
  try { $pdo=db();$before=$pdo->prepare("SELECT name,email,status FROM users WHERE id=? AND role IN ('member','moderator')");$before->execute([$id]);$previous=$before->fetch();if(!$previous)respond(404,['message'=>'Membre introuvable.']);$q=$pdo->prepare("UPDATE users SET status=? WHERE id=? AND role IN ('member','moderator')");$q->execute([$status,$id]);if($status==='active')$pdo->prepare("UPDATE member_verifications SET status='approved',reviewed_by=?,reviewed_at=NOW() WHERE user_id=?")->execute([$actor['id'],$id]); else $pdo->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$id]);$mailSent=false;if($status==='active' && $previous['status']!=='active')$mailSent=sendAccountApprovedEmail($previous['email'],$previous['name']);$message='Statut du membre mis à jour.';if($status==='active' && $previous['status']!=='active')$message.=$mailSent?' Un e-mail de validation a été envoyé.':' Attention : compte activé, mais l’envoi d’e-mail a échoué. Vérifiez la configuration mail du serveur PHP.';respond(200,['message'=>$message,'email_sent'=>$mailSent]); }
  catch(PDOException $e){respond(500,['message'=>'Mise à jour impossible.']);}
}


// Modes de transfert : configurés par l'administration, consultables par les membres.
if ($path==='/api/membership/payment-methods' && $method==='GET') {
  authenticatedUser();
  try { $rows=db()->query("SELECT id,name,operator,type,custom_type,country_calling_code,account_number,instructions FROM payment_methods WHERE is_active=1 ORDER BY name")->fetchAll(); respond(200,['payment_methods'=>$rows]); }
  catch(PDOException $e){respond(200,['payment_methods'=>[]]);}
}
if ($path==='/api/admin/payment-calling-codes' && $method==='GET') { authenticatedUser(true);try{respond(200,['countries'=>db()->query("SELECT id,name,iso_code,calling_code FROM countries WHERE calling_code IS NOT NULL AND calling_code<>'' ORDER BY name")->fetchAll()]);}catch(PDOException $e){respond(500,['message'=>'Impossible de charger les indicatifs pays.']);} }
if ($path==='/api/admin/payment-methods' && $method==='GET') {
  authenticatedUser(true);
  try { respond(200,['payment_methods'=>db()->query('SELECT * FROM payment_methods ORDER BY created_at DESC')->fetchAll()]); }
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les modes de paiement.']);}
}
if ($path==='/api/admin/payment-methods' && $method==='POST') {
  authenticatedUser(true); $name=trim((string)($body['name']??''));$operator=trim((string)($body['operator']??''));$type=(string)($body['type']??'other');$customType=trim((string)($body['custom_type']??''));$calling=trim((string)($body['country_calling_code']??''));$account=trim((string)($body['account_number']??''));$instructions=trim((string)($body['instructions']??''));
  if(mb_strlen($name)<2||mb_strlen($name)>120||!in_array($type,['mobile_money','bank_transfer','card','cash','other'],true)||($type==='other'&&mb_strlen($customType)<2)||mb_strlen($customType)>120||mb_strlen($operator)>120||mb_strlen($calling)>12||mb_strlen($account)>190||mb_strlen($instructions)>4000)respond(422,['message'=>'Vérifiez les informations du mode de paiement.']);
  try{$q=db()->prepare('INSERT INTO payment_methods(name,operator,type,custom_type,country_calling_code,account_number,instructions,is_active) VALUES(?,?,?,?,?,?,?,1)');$q->execute([$name,$operator?:null,$type,$type==='other'?$customType:null,$calling?:null,$account?:null,$instructions?:null]);respond(201,['message'=>'Mode de paiement créé.','id'=>(int)db()->lastInsertId()]);}catch(PDOException $e){respond(500,['message'=>'Impossible de créer ce mode de paiement.']);}
}
if (preg_match('#^/api/admin/payment-methods/(\d+)$#',$path,$m) && $method==='PATCH') {
  authenticatedUser(true);$id=(int)$m[1];$active=(int)(bool)($body['is_active']??false);
  try{$q=db()->prepare('UPDATE payment_methods SET is_active=? WHERE id=?');$q->execute([$active,$id]);respond(200,['message'=>'Mode de paiement mis à jour.']);}catch(PDOException $e){respond(500,['message'=>'Modification impossible.']);}
}
// Hiérarchie géographique complète : création, rattachement, modification et suppression.
if ($path==='/api/admin/geography' && $method==='GET') {
 authenticatedUser(true);try{$pdo=db();respond(200,[
 'continents'=>$pdo->query('SELECT co.*,COUNT(DISTINCT c.id) country_count FROM continents co LEFT JOIN countries c ON c.continent_id=co.id GROUP BY co.id ORDER BY co.name')->fetchAll(),
 'countries'=>$pdo->query('SELECT c.*,co.name continent_name,COUNT(DISTINCT r.id) region_count FROM countries c LEFT JOIN continents co ON co.id=c.continent_id LEFT JOIN regions r ON r.country_id=c.id GROUP BY c.id ORDER BY c.name')->fetchAll(),
 'regions'=>$pdo->query('SELECT r.*,c.name country_name,COUNT(DISTINCT ci.id) city_count FROM regions r JOIN countries c ON c.id=r.country_id LEFT JOIN cities ci ON ci.region_id=r.id GROUP BY r.id ORDER BY c.name,r.name')->fetchAll(),
 'cities'=>$pdo->query('SELECT ci.*,r.name region_name,c.name country_name,COUNT(DISTINCT b.id) branch_count FROM cities ci JOIN regions r ON r.id=ci.region_id JOIN countries c ON c.id=r.country_id LEFT JOIN branches b ON b.city_id=ci.id GROUP BY ci.id ORDER BY c.name,r.name,ci.name')->fetchAll(),
 'branches'=>$pdo->query('SELECT b.id,b.name,b.status,b.city_id,b.country_id,COALESCE(ci.name,b.city) city,c.name country_name,c.iso_code,COUNT(DISTINCT bm.user_id) member_count FROM branches b LEFT JOIN cities ci ON ci.id=b.city_id LEFT JOIN countries c ON c.id=b.country_id LEFT JOIN branch_members bm ON bm.branch_id=b.id GROUP BY b.id ORDER BY b.name')->fetchAll()
 ]);}catch(PDOException $e){respond(500,['message'=>'Exécutez les migrations géographiques requises.']);}
}
if ($path==='/api/admin/geography' && $method==='POST') {
 authenticatedUser(true);$type=(string)($body['type']??'');$name=trim((string)($body['name']??''));if(mb_strlen($name)<2||mb_strlen($name)>120)respond(422,['message'=>'Nom invalide.']);$pdo=db();
 try{$pdo->beginTransaction();
 if($type==='continent'){$q=$pdo->prepare('SELECT id FROM continents WHERE LOWER(name)=LOWER(?)');$q->execute([$name]);$old=$q->fetch();if($old){$pdo->commit();respond(200,['message'=>'Ce continent existe déjà. Vous pouvez le modifier ou le sélectionner.','id'=>(int)$old['id'],'existing'=>true]);}$q=$pdo->prepare('INSERT INTO continents(name,code) VALUES(?,?)');$q->execute([$name,strtoupper(substr(preg_replace('/[^A-Za-z]/','',$name),0,3))?:null]);}
 elseif($type==='country'){$parent=(int)($body['continent_id']??0);$code=strtoupper(trim((string)($body['iso_code']??'')));if(!$parent||!preg_match('/^[A-Z]{2}$/',$code))respond(422,['message'=>'Sélectionnez un continent et un code ISO valide.']);$q=$pdo->prepare('SELECT id FROM countries WHERE iso_code=? OR LOWER(name)=LOWER(?)');$q->execute([$code,$name]);$old=$q->fetch();if($old){$pdo->prepare('UPDATE countries SET continent_id=?,name=? WHERE id=?')->execute([$parent,$name,$old['id']]);$pdo->commit();respond(200,['message'=>'Pays existant rattaché au continent sélectionné.','id'=>(int)$old['id'],'existing'=>true]);}$q=$pdo->prepare('INSERT INTO countries(iso_code,name,continent_id) VALUES(?,?,?)');$q->execute([$code,$name,$parent]);}
 elseif($type==='region'){$parent=(int)($body['country_id']??0);if(!$parent)respond(422,['message'=>'Sélectionnez un pays.']);$q=$pdo->prepare('SELECT id FROM regions WHERE country_id=? AND LOWER(name)=LOWER(?)');$q->execute([$parent,$name]);$old=$q->fetch();if($old){$pdo->commit();respond(200,['message'=>'Cette région existe déjà dans ce pays.','id'=>(int)$old['id'],'existing'=>true]);}$q=$pdo->prepare('INSERT INTO regions(country_id,name) VALUES(?,?)');$q->execute([$parent,$name]);}
 elseif($type==='city'){$parent=(int)($body['region_id']??0);if(!$parent)respond(422,['message'=>'Sélectionnez une région.']);$q=$pdo->prepare('SELECT id FROM cities WHERE region_id=? AND LOWER(name)=LOWER(?)');$q->execute([$parent,$name]);$old=$q->fetch();if($old){$pdo->commit();respond(200,['message'=>'Cette ville existe déjà dans cette région.','id'=>(int)$old['id'],'existing'=>true]);}$q=$pdo->prepare('INSERT INTO cities(region_id,name) VALUES(?,?)');$q->execute([$parent,$name]);}
 elseif($type==='branch'){$city=(int)($body['city_id']??0);if(!$city)respond(422,['message'=>'Sélectionnez une ville.']);$q=$pdo->prepare('SELECT c.id country_id FROM cities ci JOIN regions r ON r.id=ci.region_id JOIN countries c ON c.id=r.country_id WHERE ci.id=?');$q->execute([$city]);$loc=$q->fetch();if(!$loc)respond(422,['message'=>'Ville introuvable.']);$q=$pdo->prepare('SELECT id FROM branches WHERE city_id=? AND LOWER(name)=LOWER(?)');$q->execute([$city,$name]);$old=$q->fetch();if($old){$pdo->commit();respond(200,['message'=>'Cette branche existe déjà dans cette ville.','id'=>(int)$old['id'],'existing'=>true]);}$q=$pdo->prepare("INSERT INTO branches(country_id,city_id,name,city,status) VALUES(?,?,?,NULL,'active')");$q->execute([$loc['country_id'],$city,$name]);}
 else respond(422,['message'=>'Type géographique non pris en charge.']);$id=(int)$pdo->lastInsertId();$pdo->commit();respond(201,['message'=>'Élément géographique créé.','id'=>$id]);
 }catch(PDOException $e){if($pdo->inTransaction())$pdo->rollBack();respond(409,['message'=>'Création impossible : vérifiez les doublons et les rattachements.']);}
}
if (preg_match('#^/api/admin/geography/(continent|country|region|city|branch)/(\d+)$#',$path,$m) && in_array($method,['PATCH','DELETE'],true)) {
 authenticatedUser(true);$type=$m[1];$id=(int)$m[2];$pdo=db();$tables=['continent'=>'continents','country'=>'countries','region'=>'regions','city'=>'cities','branch'=>'branches'];$table=$tables[$type];
 try{
 if($method==='DELETE'){trashRow($table,(int)$id);$q=$pdo->prepare("DELETE FROM `$table` WHERE id=?");$q->execute([$id]);if(!$q->rowCount())respond(404,['message'=>'Élément introuvable.']);respond(200,['message'=>'Élément supprimé.']);}
 $name=trim((string)($body['name']??''));if(mb_strlen($name)<2||mb_strlen($name)>160)respond(422,['message'=>'Nom invalide.']);
 if($type==='continent'){$q=$pdo->prepare('UPDATE continents SET name=?,code=? WHERE id=?');$q->execute([$name,strtoupper(substr(preg_replace('/[^A-Za-z]/','',$name),0,3)),$id]);}
 elseif($type==='country'){$parent=(int)($body['continent_id']??0);$code=strtoupper(trim((string)($body['iso_code']??'')));if(!$parent||!preg_match('/^[A-Z]{2}$/',$code))respond(422,['message'=>'Continent et code ISO requis.']);$q=$pdo->prepare('UPDATE countries SET name=?,continent_id=?,iso_code=? WHERE id=?');$q->execute([$name,$parent,$code,$id]);}
 elseif($type==='region'){$parent=(int)($body['country_id']??0);if(!$parent)respond(422,['message'=>'Pays requis.']);$q=$pdo->prepare('UPDATE regions SET name=?,country_id=? WHERE id=?');$q->execute([$name,$parent,$id]);}
 elseif($type==='city'){$parent=(int)($body['region_id']??0);if(!$parent)respond(422,['message'=>'Région requise.']);$q=$pdo->prepare('UPDATE cities SET name=?,region_id=? WHERE id=?');$q->execute([$name,$parent,$id]);}
 else{$city=(int)($body['city_id']??0);$q=$pdo->prepare('SELECT c.id country_id FROM cities ci JOIN regions r ON r.id=ci.region_id JOIN countries c ON c.id=r.country_id WHERE ci.id=?');$q->execute([$city]);$loc=$q->fetch();if(!$loc)respond(422,['message'=>'Ville requise.']);$q=$pdo->prepare('UPDATE branches SET name=?,city_id=?,country_id=?,city=NULL WHERE id=?');$q->execute([$name,$city,$loc['country_id'],$id]);}
 respond(200,['message'=>'Élément modifié et rattachement mis à jour.']);
 }catch(PDOException $e){respond(409,['message'=>'Modification impossible : des éléments rattachés ou un doublon peuvent bloquer cette opération.']);}
}

// Adhésions et paiements - API de base. Les paiements sont enregistrés en attente : aucun débit réel n'est effectué.
if ($path==='/api/membership/plans' && $method==='GET') {
  authenticatedUser();
  try { $rows=db()->query('SELECT id,name,description,amount,currency,duration_months FROM membership_plans WHERE is_active=1 ORDER BY amount,name')->fetchAll(); respond(200,['plans'=>$rows]); }
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les formules.']);}
}
if ($path==='/api/membership/me' && $method==='GET') {
  $u=authenticatedUser();
  try { $q=db()->prepare('SELECT m.id,m.status,m.starts_at,m.expires_at,m.created_at,p.name plan_name,p.amount,p.currency,p.duration_months FROM memberships m JOIN membership_plans p ON p.id=m.plan_id WHERE m.user_id=? ORDER BY m.created_at DESC LIMIT 20');$q->execute([$u['id']]);$memberships=$q->fetchAll();$q=db()->prepare('SELECT id,amount,currency,method,reference,status,created_at FROM payments WHERE user_id=? ORDER BY created_at DESC LIMIT 30');$q->execute([$u['id']]);respond(200,['memberships'=>$memberships,'payments'=>$q->fetchAll()]); }
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger votre historique d’adhésion.']);}
}
if ($path==='/api/membership/request' && $method==='POST') {
  $u=authenticatedUser();$planId=(int)($body['plan_id']??0);$methodId=(int)($body['payment_method_id']??0);$methodName=trim((string)($body['method']??''));$reference=trim((string)($body['reference']??''));$proof=trim((string)($body['proof_base64']??''));$proofMime=(string)($body['proof_mime']??'');
  if($planId<1||mb_strlen($methodName)>120||mb_strlen($reference)>190)respond(422,['message'=>'Informations de demande invalides.']);
  if($proof!=='' && (!in_array($proofMime,['image/jpeg','image/png','image/webp','application/pdf'],true)||strlen($proof)>7*1024*1024))respond(422,['message'=>'La preuve doit être un JPG, PNG, WEBP ou PDF de 5 Mo maximum.']);
  try { $pdo=db();$pdo->beginTransaction();$q=$pdo->prepare('SELECT id,amount,currency,duration_months FROM membership_plans WHERE id=? AND is_active=1');$q->execute([$planId]);$plan=$q->fetch();if(!$plan){$pdo->rollBack();respond(404,['message'=>'Formule indisponible.']);}$methodRow=null;if($methodId){$q=$pdo->prepare('SELECT id,name,is_active FROM payment_methods WHERE id=?');$q->execute([$methodId]);$methodRow=$q->fetch();if(!$methodRow||!(int)$methodRow['is_active']){$pdo->rollBack();respond(422,['message'=>'Mode de paiement indisponible.']);}$methodName=$methodRow['name'];}$proofPath=null;if($proof!==''){$binary=base64_decode($proof,true);if($binary===false||strlen($binary)>5*1024*1024){$pdo->rollBack();respond(422,['message'=>'Preuve de paiement invalide ou trop volumineuse.']);}$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'][$proofMime];$dir=dirname(__DIR__).'/storage/payment-proofs';if(!is_dir($dir))mkdir($dir,0750,true);$file='proof_'.bin2hex(random_bytes(16)).'.'.$ext;if(file_put_contents($dir.'/'.$file,$binary)===false){$pdo->rollBack();respond(500,['message'=>'Impossible de conserver la preuve de paiement.']);}$proofPath='payment-proofs/'.$file;}$q=$pdo->prepare("INSERT INTO memberships(user_id,plan_id,status) VALUES(?,?,'pending')");$q->execute([$u['id'],$planId]);$membershipId=(int)$pdo->lastInsertId();$q=$pdo->prepare("INSERT INTO payments(user_id,membership_id,amount,currency,method,payment_method_id,reference,proof_path,status) VALUES(?,?,?,?,?,?,?,?, 'pending')");$q->execute([$u['id'],$membershipId,$plan['amount'],$plan['currency'],$methodName?:null,$methodId?:null,$reference?:null,$proofPath]);$pdo->commit();respond(201,['message'=>'Demande d’adhésion enregistrée. La preuve est jointe à la demande et le paiement attend la vérification de l’administration.','membership_id'=>$membershipId]); }
  catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible d’enregistrer la demande.']);}
}
if ($path==='/api/admin/membership/plans' && $method==='GET') {
  authenticatedUser(true);
  try { $rows=db()->query('SELECT p.id,p.name,p.description,p.amount,p.currency,p.duration_months,p.is_active,COUNT(m.id) membership_count FROM membership_plans p LEFT JOIN memberships m ON m.plan_id=p.id GROUP BY p.id ORDER BY p.created_at DESC')->fetchAll();respond(200,['plans'=>$rows]); }
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les formules.']);}
}
if ($path==='/api/admin/membership/plans' && $method==='POST') {
  authenticatedUser(true);$name=trim((string)($body['name']??''));$description=trim((string)($body['description']??''));$amount=$body['amount']??null;$currency=strtoupper(trim((string)($body['currency']??'EUR')));$months=(int)($body['duration_months']??12);
  if(mb_strlen($name)<2||mb_strlen($name)>120||!is_numeric($amount)||(float)$amount<0||(float)$amount>999999999||!preg_match('/^[A-Z]{3}$/',$currency)||$months<1||$months>120)respond(422,['message'=>'Vérifiez le nom, le montant, la devise et la durée (1 à 120 mois).']);
  try {$q=db()->prepare('INSERT INTO membership_plans(name,description,amount,currency,duration_months,is_active) VALUES(?,?,?,?,?,1)');$q->execute([$name,$description?:null,(float)$amount,$currency,$months]);respond(201,['message'=>'Formule créée.','id'=>(int)db()->lastInsertId()]);}catch(PDOException $e){respond(500,['message'=>'Impossible de créer la formule.']);}
}
if (preg_match('#^/api/admin/membership/plans/(\d+)$#',$path,$m) && $method==='PATCH') {
  authenticatedUser(true);$id=(int)$m[1];$active=(int)(bool)($body['is_active']??false);
  try {$q=db()->prepare('UPDATE membership_plans SET is_active=? WHERE id=?');$q->execute([$active,$id]);if(!$q->rowCount()){$c=db()->prepare('SELECT id FROM membership_plans WHERE id=?');$c->execute([$id]);if(!$c->fetch())respond(404,['message'=>'Formule introuvable.']);}respond(200,['message'=>'Statut de la formule mis à jour.']);}catch(PDOException $e){respond(500,['message'=>'Impossible de modifier la formule.']);}
}
if (preg_match('#^/api/admin/payments/(\d+)/proof$#',$path,$m) && $method==='GET') {
  authenticatedUser(true);$id=(int)$m[1];try{$q=db()->prepare('SELECT proof_path FROM payments WHERE id=?');$q->execute([$id]);$row=$q->fetch();if(!$row||!$row['proof_path'])respond(404,['message'=>'Aucune preuve de paiement disponible.']);$file=dirname(__DIR__).'/storage/'.$row['proof_path'];if(!is_file($file))respond(404,['message'=>'Fichier de preuve introuvable sur le serveur.']);$ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));$mime=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'][$ext]??'application/octet-stream';header('Content-Type: '.$mime);header('Content-Disposition: inline; filename="preuve-paiement-'.$id.'.'.$ext.'"');header('X-Content-Type-Options: nosniff');readfile($file);exit;}catch(PDOException $e){respond(500,['message'=>'Impossible d’ouvrir la preuve.']);}
}
if ($path==='/api/admin/payments' && $method==='GET') {
  authenticatedUser(true);
  try {$status=trim((string)($_GET['status']??''));$sql='SELECT p.id,p.user_id,u.name member_name,u.email,p.membership_id,p.amount,p.currency,p.method,p.reference,p.proof_path,p.payment_method_id,p.status,p.created_at,mp.name plan_name FROM payments p JOIN users u ON u.id=p.user_id LEFT JOIN memberships m ON m.id=p.membership_id LEFT JOIN membership_plans mp ON mp.id=m.plan_id';$params=[];if(in_array($status,['pending','approved','rejected','refunded'],true)){$sql.=' WHERE p.status=?';$params[]=$status;}$sql.=' ORDER BY p.created_at DESC LIMIT 300';$q=db()->prepare($sql);$q->execute($params);$rows=$q->fetchAll();$totals=db()->query('SELECT status,COUNT(*) total,COALESCE(SUM(amount),0) amount FROM payments GROUP BY status')->fetchAll();respond(200,['payments'=>$rows,'totals'=>$totals]);}catch(PDOException $e){respond(500,['message'=>'Impossible de charger les paiements.']);}
}
if (preg_match('#^/api/admin/payments/(\d+)$#',$path,$m) && $method==='PATCH') {
  $actor=authenticatedUser(true);$id=(int)$m[1];$status=(string)($body['status']??'');if(!in_array($status,['approved','rejected','refunded'],true))respond(422,['message'=>'Statut de paiement invalide.']);
  try {$pdo=db();$pdo->beginTransaction();$q=$pdo->prepare('SELECT membership_id,status FROM payments WHERE id=? FOR UPDATE');$q->execute([$id]);$p=$q->fetch();if(!$p){$pdo->rollBack();respond(404,['message'=>'Paiement introuvable.']);}if($p['status']!=='pending' && $status!=='refunded'){$pdo->rollBack();respond(409,['message'=>'Seuls les paiements en attente peuvent être validés ou rejetés.']);}$pdo->prepare('UPDATE payments SET status=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$status,$actor['id'],$id]);if($p['membership_id']){if($status==='approved')$pdo->prepare("UPDATE memberships SET status='active',starts_at=CURDATE(),expires_at=DATE_ADD(CURDATE(),INTERVAL (SELECT duration_months FROM membership_plans WHERE id=plan_id) MONTH) WHERE id=?")->execute([$p['membership_id']]);elseif($status==='rejected')$pdo->prepare("UPDATE memberships SET status='cancelled' WHERE id=? AND status='pending'")->execute([$p['membership_id']]);elseif($status==='refunded')$pdo->prepare("UPDATE memberships SET status='cancelled' WHERE id=?")->execute([$p['membership_id']]);}$pdo->commit();$emailSent=false;if($status==='approved'&&$p['membership_id']){try{$info=$pdo->prepare('SELECT u.name,u.email,mp.name plan_name,mp.amount,mp.currency FROM memberships m JOIN users u ON u.id=m.user_id JOIN membership_plans mp ON mp.id=m.plan_id WHERE m.id=?');$info->execute([$p['membership_id']]);$person=$info->fetch();if($person)$emailSent=sendMembershipDecisionEmail($person['email'],$person['name'],$person['plan_name'],(string)$person['amount'],$person['currency'],'approved');}catch(Throwable $ignored){$emailSent=false;}}respond(200,['message'=>'Paiement mis à jour.'.($status==='approved'?($emailSent?' Un e-mail personnalisé de confirmation a été envoyé.':' Attention : validation enregistrée, mais l’e-mail de confirmation n’a pas pu être envoyé. Vérifiez SMTP.') : ''),'email_sent'=>$emailSent]);}catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible de traiter le paiement.']);}
}


// Événements communautaires : consultation membre, inscription et gestion admin.
if ($path==='/api/events' && $method==='GET') {
  $u=authenticatedUser(false);
  try { $q=db()->prepare("SELECT e.id,e.title,e.description,e.location,e.starts_at,e.ends_at,e.visibility,e.status,e.max_capacity,(SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered') attendee_count,(SELECT status FROM event_registrations r WHERE r.event_id=e.id AND r.user_id=?) my_registration FROM events e WHERE e.status='published' AND e.starts_at>=NOW() AND e.visibility IN ('public','members') ORDER BY e.starts_at ASC LIMIT 100");$q->execute([$u['id']]);respond(200,['events'=>$q->fetchAll()]); }
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les événements.']);}
}
if ($path==='/api/events/register' && $method==='POST') {
  $u=authenticatedUser(false);$eventId=(int)($body['event_id']??0);if($eventId<1)respond(422,['message'=>'Événement invalide.']);
  try {$pdo=db();$pdo->beginTransaction();$q=$pdo->prepare("SELECT id,max_capacity FROM events WHERE id=? AND status='published' AND starts_at>NOW() AND visibility IN ('public','members') FOR UPDATE");$q->execute([$eventId]);$ev=$q->fetch();if(!$ev){$pdo->rollBack();respond(404,['message'=>'Événement indisponible.']);}$q=$pdo->prepare("SELECT status FROM event_registrations WHERE event_id=? AND user_id=?");$q->execute([$eventId,$u['id']]);$existing=$q->fetch();$countQ=$pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id=? AND status='registered'");$countQ->execute([$eventId]);$count=(int)$countQ->fetchColumn();if((!$existing || $existing['status']!=='registered') && $ev['max_capacity']!==null && $count>=(int)$ev['max_capacity']){$pdo->rollBack();respond(409,['message'=>'La capacité maximale de cet événement est atteinte.']);}$q=$pdo->prepare("INSERT INTO event_registrations(event_id,user_id,status) VALUES(?,?,'registered') ON DUPLICATE KEY UPDATE status='registered'");$q->execute([$eventId,$u['id']]);$pdo->commit();respond(200,['message'=>'Votre inscription à l’événement est confirmée.']);}
  catch(PDOException $e){respond(500,['message'=>'Impossible d’enregistrer votre inscription.']);}
}
if ($path==='/api/membership/events' && $method==='GET') { respond(410,['message'=>'Utilisez /api/events.']); }
if ($path==='/api/admin/events' && $method==='GET') {
  authenticatedUser(true);
  try {$rows=db()->query("SELECT e.id,e.title,e.description,e.location,e.starts_at,e.ends_at,e.visibility,e.status,e.max_capacity,e.created_at,u.name creator_name,(SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered') attendee_count FROM events e LEFT JOIN users u ON u.id=e.created_by ORDER BY e.starts_at DESC LIMIT 300")->fetchAll();respond(200,['events'=>$rows]);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les événements.']);}
}
if ($path==='/api/admin/events' && $method==='POST') {
  $u=authenticatedUser(true);$title=trim((string)($body['title']??''));$description=trim((string)($body['description']??''));$location=trim((string)($body['location']??''));$starts=trim((string)($body['starts_at']??''));$ends=trim((string)($body['ends_at']??''));$visibility=(string)($body['visibility']??'members');$status=(string)($body['status']??'draft');$capacity=isset($body['max_capacity'])&&$body['max_capacity']!==''?(int)$body['max_capacity']:null;
  if(mb_strlen($title)<3||mb_strlen($title)>190||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$starts)||($ends!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$ends))||!in_array($visibility,['public','members','private'],true)||!in_array($status,['draft','published'],true))respond(422,['message'=>'Vérifiez le titre, les dates, la visibilité et le statut.']);
  if($ends!==''&&strtotime($ends)<=strtotime($starts))respond(422,['message'=>'La date de fin doit être postérieure à la date de début.']);
  if($capacity!==null&&($capacity<1||$capacity>1000000))respond(422,['message'=>'La capacité doit être comprise entre 1 et 1 000 000.']);
  try {$pdo=db();$q=$pdo->prepare('INSERT INTO events(title,description,location,starts_at,ends_at,visibility,status,created_by,max_capacity) VALUES(?,?,?,?,?,?,?,?,?)');$q->execute([$title,$description?:null,$location?:null,str_replace('T',' ',$starts).':00',$ends!==''?str_replace('T',' ',$ends).':00':null,$visibility,$status,$u['id'],$capacity]);$eventId=(int)db()->lastInsertId();if($status==='published'){ $members=db()->query("SELECT id,email FROM users WHERE status='active' AND role IN ('member','moderator')")->fetchAll();$invite=db()->prepare("INSERT IGNORE INTO event_invitations(event_id,user_id,email,status) VALUES(?,?,?,'queued')");foreach($members as $member){$invite->execute([$eventId,$member['id'],$member['email']]);db()->prepare("INSERT INTO notifications(user_id,title,body) VALUES(?,?,?)")->execute([$member['id'],'Invitation : '.$title,'Un nouvel événement est publié le '.$starts.'.']);$pdo->prepare("INSERT INTO reminder_queue(entity_type,entity_id,user_id,remind_at) VALUES('event',?,?,DATE_SUB(?,INTERVAL 24 HOUR)) ON DUPLICATE KEY UPDATE remind_at=VALUES(remind_at)")->execute([$eventId,$member['id'],str_replace('T',' ',$starts).':00']);}}respond(201,['message'=>'Événement créé. Les invitations aux membres actifs ont été mises en file si l’événement est publié.','id'=>$eventId]);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de créer l’événement.']);}
}
if (preg_match('#^/api/admin/events/(\d+)$#',$path,$m) && $method==='PATCH') {
  authenticatedUser(true);$id=(int)$m[1];$status=(string)($body['status']??'');if(!in_array($status,['draft','published','cancelled'],true))respond(422,['message'=>'Statut d’événement invalide.']);
  try {$pdo=db();$q=$pdo->prepare('UPDATE events SET status=? WHERE id=?');$q->execute([$status,$id]);$evq=$pdo->prepare('SELECT id,title,starts_at FROM events WHERE id=?');$evq->execute([$id]);$ev=$evq->fetch();if(!$ev)respond(404,['message'=>'Événement introuvable.']);if($status==='published'){$members=$pdo->query("SELECT id,email FROM users WHERE status='active' AND role IN ('member','moderator')")->fetchAll();$invite=$pdo->prepare("INSERT IGNORE INTO event_invitations(event_id,user_id,email,status) VALUES(?,?,?,'queued')");$rem=$pdo->prepare("INSERT INTO reminder_queue(entity_type,entity_id,user_id,remind_at) VALUES('event',?,?,DATE_SUB(?,INTERVAL 24 HOUR)) ON DUPLICATE KEY UPDATE status='queued',remind_at=VALUES(remind_at)");foreach($members as $member){$invite->execute([$id,$member['id'],$member['email']]);$rem->execute([$id,$member['id'],$ev['starts_at']]);$pdo->prepare('INSERT INTO notifications(user_id,title,body) VALUES(?,?,?)')->execute([$member['id'],'Invitation : '.$ev['title'],'Un événement est publié le '.$ev['starts_at'].'.']);}}respond(200,['message'=>'Statut mis à jour. Les invitations et rappels ont été programmés si l’événement est publié.']);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de modifier l’événement.']);}
}


// Étape 8 - groupes et messagerie. Toutes les lectures/écritures vérifient l'appartenance.
if ($path==='/api/groups' && $method==='GET') {
  $u=authenticatedUser();
  try {$q=db()->prepare("SELECT g.id,g.name,g.description,g.visibility,(SELECT COUNT(*) FROM group_members gm WHERE gm.group_id=g.id) member_count,(SELECT role FROM group_members gm WHERE gm.group_id=g.id AND gm.user_id=?) my_role FROM groups g WHERE g.visibility='public' OR EXISTS(SELECT 1 FROM group_members x WHERE x.group_id=g.id AND x.user_id=?) ORDER BY g.name LIMIT 200");$q->execute([$u['id'],$u['id']]);respond(200,['groups'=>$q->fetchAll()]);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les groupes.']);}
}
if ($path==='/api/groups' && $method==='POST') {
  $u=authenticatedUser();$name=trim((string)($body['name']??''));$description=trim((string)($body['description']??''));$visibility=(string)($body['visibility']??'public');
  if(mb_strlen($name)<3||mb_strlen($name)>160||mb_strlen($description)>4000||!in_array($visibility,['public','private'],true))respond(422,['message'=>'Vérifiez le nom, la description et la visibilité.']);
  try {$pdo=db();$pdo->beginTransaction();$q=$pdo->prepare('INSERT INTO groups(name,description,visibility,created_by) VALUES(?,?,?,?)');$q->execute([$name,$description?:null,$visibility,$u['id']]);$id=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO group_members(group_id,user_id,role) VALUES(?,?,'owner')")->execute([$id,$u['id']]);$pdo->commit();respond(201,['message'=>'Groupe créé.','id'=>$id]);}
  catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible de créer le groupe.']);}
}
if (preg_match('#^/api/groups/(\d+)/join$#',$path,$m) && $method==='POST') {
  $u=authenticatedUser();$id=(int)$m[1];try {$q=db()->prepare("SELECT id FROM groups WHERE id=? AND visibility='public'");$q->execute([$id]);if(!$q->fetch())respond(404,['message'=>'Groupe public introuvable.']);db()->prepare("INSERT INTO group_members(group_id,user_id,role) VALUES(?,?,'member') ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)")->execute([$id,$u['id']]);respond(200,['message'=>'Vous avez rejoint le groupe.']);}catch(PDOException $e){respond(500,['message'=>'Impossible de rejoindre le groupe.']);}
}
if ($path==='/api/conversations' && $method==='GET') {
  $u=authenticatedUser();try {$q=db()->prepare("SELECT c.id,c.type,c.title,c.updated_at,(SELECT m.body FROM messages m WHERE m.conversation_id=c.id AND m.status='sent' ORDER BY m.id DESC LIMIT 1) last_message,(SELECT m.created_at FROM messages m WHERE m.conversation_id=c.id AND m.status='sent' ORDER BY m.id DESC LIMIT 1) last_message_at,(SELECT GROUP_CONCAT(u2.name SEPARATOR ', ') FROM conversation_members cm2 JOIN users u2 ON u2.id=cm2.user_id WHERE cm2.conversation_id=c.id AND cm2.user_id<>?) participants FROM conversations c JOIN conversation_members cm ON cm.conversation_id=c.id AND cm.user_id=? ORDER BY COALESCE((SELECT MAX(m.created_at) FROM messages m WHERE m.conversation_id=c.id),c.updated_at) DESC LIMIT 100");$q->execute([$u['id'],$u['id']]);respond(200,['conversations'=>$q->fetchAll()]);}catch(PDOException $e){respond(500,['message'=>'Impossible de charger les conversations.']);}
}
if ($path==='/api/conversations/direct' && $method==='POST') {
  $u=authenticatedUser();$other=(int)($body['user_id']??0);if($other<1||(int)$u['id']===$other)respond(422,['message'=>'Sélectionnez un autre membre.']);
  try {$pdo=db();$q=$pdo->prepare("SELECT id FROM users WHERE id=? AND status='active' AND role IN ('member','moderator','admin','super_admin')");$q->execute([$other]);if(!$q->fetch())respond(404,['message'=>'Membre actif introuvable.']);
    $q=$pdo->prepare("SELECT c.id FROM conversations c JOIN conversation_members a ON a.conversation_id=c.id AND a.user_id=? JOIN conversation_members b ON b.conversation_id=c.id AND b.user_id=? WHERE c.type='direct' LIMIT 1");$q->execute([$u['id'],$other]);$existing=$q->fetchColumn();if($existing)respond(200,['conversation_id'=>(int)$existing,'message'=>'Conversation existante.']);
    $pdo->beginTransaction();$pdo->prepare("INSERT INTO conversations(type,created_by) VALUES('direct',?)")->execute([$u['id']]);$id=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO conversation_members(conversation_id,user_id) VALUES(?,?),(?,?)')->execute([$id,$u['id'],$id,$other]);$pdo->commit();respond(201,['conversation_id'=>$id,'message'=>'Conversation créée.']);
  }catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible de créer la conversation.']);}
}
if (preg_match('#^/api/conversations/(\d+)/messages$#',$path,$m) && $method==='GET') {
  $u=authenticatedUser();$id=(int)$m[1];try {$q=db()->prepare('SELECT 1 FROM conversation_members WHERE conversation_id=? AND user_id=?');$q->execute([$id,$u['id']]);if(!$q->fetch())respond(403,['message'=>'Vous ne faites pas partie de cette conversation.']);$q=db()->prepare("SELECT m.id,m.sender_id,m.body,m.created_at,u.name sender_name FROM messages m JOIN users u ON u.id=m.sender_id WHERE m.conversation_id=? AND m.status='sent' ORDER BY m.id DESC LIMIT 200");$q->execute([$id]);$messages=array_reverse($q->fetchAll());db()->prepare('UPDATE conversation_members SET last_read_at=NOW() WHERE conversation_id=? AND user_id=?')->execute([$id,$u['id']]);respond(200,['messages'=>$messages]);}catch(PDOException $e){respond(500,['message'=>'Impossible de charger les messages.']);}
}
if (preg_match('#^/api/conversations/(\d+)/messages$#',$path,$m) && $method==='POST') {
  $u=authenticatedUser();$id=(int)$m[1];$text=trim((string)($body['body']??''));if($text===''||mb_strlen($text)>5000)respond(422,['message'=>'Le message doit contenir entre 1 et 5000 caractères.']);try {$pdo=db();$q=$pdo->prepare('SELECT 1 FROM conversation_members WHERE conversation_id=? AND user_id=?');$q->execute([$id,$u['id']]);if(!$q->fetch())respond(403,['message'=>'Vous ne faites pas partie de cette conversation.']);$pdo->beginTransaction();$pdo->prepare("INSERT INTO messages(conversation_id,sender_id,body) VALUES(?,?,?)")->execute([$id,$u['id'],$text]);$pdo->prepare('UPDATE conversations SET updated_at=NOW() WHERE id=?')->execute([$id]);$pdo->commit();respond(201,['message'=>'Message envoyé.']);}catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible d’envoyer le message.']);}
}
if (preg_match('#^/api/messages/(\d+)/report$#',$path,$m) && $method==='POST') {
  $u=authenticatedUser();$id=(int)$m[1];$reason=trim((string)($body['reason']??''));if(mb_strlen($reason)<3||mb_strlen($reason)>500)respond(422,['message'=>'Précisez le motif du signalement.']);try {$q=db()->prepare('SELECT conversation_id FROM messages WHERE id=? AND status=\'sent\'');$q->execute([$id]);$message=$q->fetch();if(!$message)respond(404,['message'=>'Message introuvable.']);$q=db()->prepare('SELECT 1 FROM conversation_members WHERE conversation_id=? AND user_id=?');$q->execute([$message['conversation_id'],$u['id']]);if(!$q->fetch())respond(403,['message'=>'Accès refusé.']);db()->prepare("INSERT INTO message_reports(message_id,reporter_id,reason) VALUES(?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason),status='pending'")->execute([$id,$u['id'],$reason]);respond(201,['message'=>'Signalement transmis à la modération.']);}catch(PDOException $e){respond(500,['message'=>'Impossible de signaler ce message.']);}
}


// Académie : cours, leçons, inscriptions et progression personnelle.
if ($path==='/api/courses' && $method==='GET') {
  $u=authenticatedUser();
  try {
    $q=db()->prepare("SELECT c.id,c.title,c.description,c.status,c.created_at,(SELECT COUNT(*) FROM course_lessons l WHERE l.course_id=c.id) lesson_count,(SELECT COUNT(*) FROM course_enrollments e WHERE e.course_id=c.id) learner_count,(SELECT e.status FROM course_enrollments e WHERE e.course_id=c.id AND e.user_id=?) my_status FROM courses c WHERE c.status='published' ORDER BY c.created_at DESC");
    $q->execute([$u['id']]); respond(200,['courses'=>$q->fetchAll()]);
  } catch(PDOException $e){respond(500,['message'=>'Impossible de charger les formations. Vérifiez le schéma SQL.']);}
}
if ($path==='/api/admin/courses' && $method==='GET') {
  authenticatedUser(true);
  try {$q=db()->query("SELECT c.id,c.title,c.description,c.status,c.created_at,(SELECT COUNT(*) FROM course_lessons l WHERE l.course_id=c.id) lesson_count,(SELECT COUNT(*) FROM course_enrollments e WHERE e.course_id=c.id) learner_count FROM courses c ORDER BY c.created_at DESC");respond(200,['courses'=>$q->fetchAll()]);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les formations.']);}
}
if ($path==='/api/admin/courses' && $method==='POST') {
  authenticatedUser(true);$title=trim((string)($body['title']??''));$description=trim((string)($body['description']??''));$status=(string)($body['status']??'draft');
  if(mb_strlen($title)<3||mb_strlen($title)>190||mb_strlen($description)>10000||!in_array($status,['draft','published','archived'],true))respond(422,['message'=>'Vérifiez le titre, la description et le statut.']);
  try {db()->prepare('INSERT INTO courses(title,description,status) VALUES(?,?,?)')->execute([$title,$description?:null,$status]);respond(201,['message'=>'Formation créée.']);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de créer la formation.']);}
}
if (preg_match('#^/api/admin/courses/(\d+)/status$#',$path,$m) && $method==='PATCH') {
  authenticatedUser(true);$status=(string)($body['status']??'');if(!in_array($status,['draft','published','archived'],true))respond(422,['message'=>'Statut invalide.']);
  try {$q=db()->prepare('UPDATE courses SET status=? WHERE id=?');$q->execute([$status,(int)$m[1]]);if(!$q->rowCount())respond(404,['message'=>'Formation introuvable ou statut inchangé.']);respond(200,['message'=>'Statut de la formation mis à jour.']);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de modifier la formation.']);}
}
if (preg_match('#^/api/courses/(\d+)$#',$path,$m) && $method==='GET') {
  $u=authenticatedUser();$id=(int)$m[1];try {$q=db()->prepare("SELECT id,title,description,status FROM courses WHERE id=? AND status='published'");$q->execute([$id]);$course=$q->fetch();if(!$course)respond(404,['message'=>'Formation introuvable.']);
    $q=db()->prepare('SELECT id,title,content,sort_order FROM course_lessons WHERE course_id=? ORDER BY sort_order,id');$q->execute([$id]);$lessons=$q->fetchAll();
    $q=db()->prepare('SELECT id,status FROM course_enrollments WHERE user_id=? AND course_id=?');$q->execute([$u['id'],$id]);$enrollment=$q->fetch();$completed=[];
    if($enrollment){$q=db()->prepare('SELECT lesson_id FROM lesson_progress WHERE enrollment_id=?');$q->execute([$enrollment['id']]);$completed=array_map('intval',array_column($q->fetchAll(),'lesson_id'));}
    respond(200,['course'=>$course,'lessons'=>$lessons,'enrollment'=>$enrollment?:null,'completed_lesson_ids'=>$completed]);
  }catch(PDOException $e){respond(500,['message'=>'Impossible de charger le détail de la formation.']);}
}
if (preg_match('#^/api/courses/(\d+)/enroll$#',$path,$m) && $method==='POST') {
  $u=authenticatedUser();$id=(int)$m[1];try {$q=db()->prepare("SELECT id FROM courses WHERE id=? AND status='published'");$q->execute([$id]);if(!$q->fetch())respond(404,['message'=>'Formation publiée introuvable.']);
    db()->prepare("INSERT INTO course_enrollments(user_id,course_id,status) VALUES(?,?,'enrolled') ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)")->execute([$u['id'],$id]);respond(200,['message'=>'Inscription à la formation enregistrée.']);
  }catch(PDOException $e){respond(500,['message'=>'Impossible de vous inscrire. Vérifiez les tables de l’Académie.']);}
}
if (preg_match('#^/api/courses/(\d+)/lessons/(\d+)/complete$#',$path,$m) && $method==='POST') {
  $u=authenticatedUser();$courseId=(int)$m[1];$lessonId=(int)$m[2];try {$q=db()->prepare('SELECT id FROM course_enrollments WHERE user_id=? AND course_id=?');$q->execute([$u['id'],$courseId]);$enrollment=$q->fetch();if(!$enrollment)respond(403,['message'=>'Inscrivez-vous à cette formation avant de valider une leçon.']);
    $q=db()->prepare('SELECT id FROM course_lessons WHERE id=? AND course_id=?');$q->execute([$lessonId,$courseId]);if(!$q->fetch())respond(404,['message'=>'Leçon introuvable.']);
    db()->prepare('INSERT IGNORE INTO lesson_progress(enrollment_id,lesson_id) VALUES(?,?)')->execute([$enrollment['id'],$lessonId]);
    $q=db()->prepare('SELECT COUNT(*) FROM course_lessons WHERE course_id=?');$q->execute([$courseId]);$total=(int)$q->fetchColumn();$q=db()->prepare('SELECT COUNT(*) FROM lesson_progress WHERE enrollment_id=?');$q->execute([$enrollment['id']]);$done=(int)$q->fetchColumn();
    if($total>0&&$done>=$total){db()->prepare("UPDATE course_enrollments SET status='completed',completed_at=COALESCE(completed_at,NOW()) WHERE id=?")->execute([$enrollment['id']]);
      $q=db()->prepare('SELECT id FROM certificates WHERE user_id=? AND course_id=?');$q->execute([$u['id'],$courseId]);if(!$q->fetch()){ $code='G10-'.strtoupper(bin2hex(random_bytes(6)));db()->prepare('INSERT INTO certificates(user_id,course_id,certificate_code) VALUES(?,?,?)')->execute([$u['id'],$courseId,$code]); }
    }else{db()->prepare("UPDATE course_enrollments SET status='in_progress' WHERE id=? AND status='enrolled'")->execute([$enrollment['id']]);}
    respond(200,['message'=>$total>0&&$done>=$total?'Formation terminée. Votre certificat est disponible dans Mes certificats.':'Progression enregistrée.','completed'=>$done,'total'=>$total,'course_completed'=>$total>0&&$done>=$total]);
  }catch(PDOException $e){respond(500,['message'=>'Impossible d’enregistrer la progression.']);}
}
if ($path==='/api/my/courses' && $method==='GET') {
  $u=authenticatedUser();try {$q=db()->prepare("SELECT c.id,c.title,c.description,e.status,e.enrolled_at,e.completed_at,(SELECT COUNT(*) FROM course_lessons l WHERE l.course_id=c.id) lesson_count,(SELECT COUNT(*) FROM lesson_progress lp WHERE lp.enrollment_id=e.id) completed_lessons FROM course_enrollments e JOIN courses c ON c.id=e.course_id WHERE e.user_id=? ORDER BY e.enrolled_at DESC");$q->execute([$u['id']]);respond(200,['courses'=>$q->fetchAll()]);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger vos formations.']);}
}
if ($path==='/api/my/certificates' && $method==='GET') {
  $u=authenticatedUser();try {$q=db()->prepare('SELECT c.certificate_code,c.issued_at,co.title course_title FROM certificates c JOIN courses co ON co.id=c.course_id WHERE c.user_id=? ORDER BY c.issued_at DESC');$q->execute([$u['id']]);respond(200,['certificates'=>$q->fetchAll()]);}
  catch(PDOException $e){respond(500,['message'=>'Impossible de charger les certificats.']);}
}

// Etape 10 : journal d'audit, paramètres et permissions. Toutes les routes sont protégées.
if ($path==='/api/admin/audit-logs' && $method==='GET') {
  authenticatedUser(true);
  try { $q=db()->query('SELECT a.id,a.action,a.entity_type,a.entity_id,a.ip_address,a.metadata,a.created_at,u.name actor_name FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_user_id ORDER BY a.created_at DESC LIMIT 200'); respond(200,['logs'=>$q->fetchAll()]); }
  catch(PDOException $e) { respond(500,['message'=>'Impossible de charger les journaux. Vérifiez le schéma SQL.']); }
}
// Publications du fil communautaire avec modération configurable côté serveur.
if ($path==='/api/posts' && $method==='GET') {
 authenticatedUser();try{$q=db()->query("SELECT p.id,p.body,p.status,p.created_at,u.name author_name FROM posts p JOIN users u ON u.id=p.user_id WHERE p.status='published' ORDER BY p.created_at DESC LIMIT 100");respond(200,['posts'=>$q->fetchAll()]);}catch(PDOException $e){respond(500,['message'=>'Impossible de charger le fil communautaire.']);}
}
if ($path==='/api/posts' && $method==='POST') {
 $u=authenticatedUser();$bodyText=trim((string)($body['body']??''));if(mb_strlen($bodyText)<1||mb_strlen($bodyText)>5000)respond(422,['message'=>'Une publication doit contenir entre 1 et 5 000 caractères.']);
 try{$settings=[];$q=db()->query("SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN ('feature_ai_moderation','moderation_keywords','moderation_block_hate','moderation_review_links')");foreach($q->fetchAll() as $r)$settings[$r['setting_key']]=$r['setting_value'];$status='published';$reason='';$terms=array_filter(array_map('trim',explode(',',(string)($settings['moderation_keywords']??''))));if(($settings['moderation_block_hate']??'1')==='1'){foreach($terms as $term){if(mb_strlen($term)>=3&&mb_stripos($bodyText,$term)!==false){$status='pending';$reason='Votre publication est en attente de modération en raison des règles de contenu configurées.';break;}}}if(($settings['moderation_review_links']??'0')==='1'&&preg_match('~https?://|www\.~i',$bodyText)){$status='pending';$reason='Les publications contenant un lien sont envoyées en modération.';}$q=db()->prepare('INSERT INTO posts(user_id,body,status) VALUES(?,?,?)');$q->execute([$u['id'],$bodyText,$status]);respond(201,['message'=>$status==='pending'?($reason?:'Publication envoyée en modération.'):'Publication publiée.','status'=>$status,'id'=>(int)db()->lastInsertId()]);}catch(PDOException $e){respond(500,['message'=>'Impossible d’enregistrer la publication.']);}
}
if ($path==='/api/admin/posts' && $method==='GET') {
 authenticatedUser(true);$status=trim((string)($_GET['status']??'all'));try{$sql="SELECT p.id,p.body,p.status,p.created_at,u.name author_name,u.email author_email FROM posts p JOIN users u ON u.id=p.user_id";$params=[];if($status!=='all'&&in_array($status,['pending','published','hidden','removed'],true)){$sql.=' WHERE p.status=?';$params[]=$status;}$sql.=' ORDER BY p.created_at DESC LIMIT 300';$q=db()->prepare($sql);$q->execute($params);respond(200,['posts'=>$q->fetchAll()]);}catch(PDOException $e){respond(500,['message'=>'Impossible de charger les publications.']);}
}
if (preg_match('#^/api/admin/posts/(\d+)$#',$path,$m) && $method==='PATCH') {
 authenticatedUser(true);$id=(int)$m[1];$status=(string)($body['status']??'');if(!in_array($status,['published','pending','hidden','removed'],true))respond(422,['message'=>'Statut de publication invalide.']);try{$q=db()->prepare('UPDATE posts SET status=? WHERE id=?');$q->execute([$status,$id]);if(!$q->rowCount()){ $q=db()->prepare('SELECT id FROM posts WHERE id=?');$q->execute([$id]);if(!$q->fetch())respond(404,['message'=>'Publication introuvable.']);}respond(200,['message'=>'Statut de publication mis à jour.']);}catch(PDOException $e){respond(500,['message'=>'Impossible de modérer cette publication.']);}
}
// Cartes de membre : émission et gestion réservées à l'administration.
if ($path==='/api/admin/member-cards' && $method==='GET') {
 authenticatedUser(true);try{$q=db()->query('SELECT mc.id,mc.user_id,mc.card_number,mc.status,mc.issued_at,mc.expires_at,u.name,u.email,u.phone,p.avatar_url,p.profession,p.city,p.region,p.country_code,(SELECT b.name FROM branch_members bm JOIN branches b ON b.id=bm.branch_id WHERE bm.user_id=u.id AND b.status=\'active\' ORDER BY bm.joined_at DESC LIMIT 1) AS branch_name,(SELECT mp.name FROM memberships ms JOIN membership_plans mp ON mp.id=ms.plan_id WHERE ms.user_id=u.id ORDER BY (ms.status=\'active\') DESC,ms.created_at DESC LIMIT 1) AS membership_name,ccd.layout_json AS custom_layout,ccd.background_color AS custom_background,ccd.accent_color AS custom_accent FROM member_cards mc JOIN users u ON u.id=mc.user_id LEFT JOIN user_profiles p ON p.user_id=u.id LEFT JOIN member_card_custom_designs ccd ON ccd.card_id=mc.id ORDER BY mc.issued_at DESC LIMIT 500');$cards=$q->fetchAll();foreach($cards as &$card){if(str_starts_with((string)($card['avatar_url']??''),'private-avatar:')){$af=dirname(__DIR__).'/storage/private/'.substr((string)$card['avatar_url'],15);if(is_file($af)){$am=(new finfo(FILEINFO_MIME_TYPE))->file($af);$card['avatar_url']=in_array($am,['image/jpeg','image/png','image/webp'],true)?'data:'.$am.';base64,'.base64_encode((string)file_get_contents($af)):null;}else $card['avatar_url']=null;}}unset($card);respond(200,['cards'=>$cards]);}catch(PDOException $e){respond(500,['message'=>'Exécutez la migration Step 16 pour activer les cartes membres.']);}
}
if ($path==='/api/admin/member-cards' && $method==='POST') {
 authenticatedUser(true);$userId=(int)($body['user_id']??0);$number=trim((string)($body['card_number']??''));if($userId<1)respond(422,['message'=>'Sélectionnez un membre.']);if($number==='' )$number='G10-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(3)));try{$q=db()->prepare("INSERT INTO member_cards(user_id,card_number,status) VALUES(?,?,'active') ON DUPLICATE KEY UPDATE card_number=VALUES(card_number),status='active'");$q->execute([$userId,$number]);notifyUser((int)$userId,'Votre carte membre est disponible','Numéro '.$number.' : retrouvez-la dans « Ma carte membre ».','system','/{space}/card');respond(201,['message'=>'Carte membre créée ou actualisée.','card_number'=>$number]);}catch(PDOException $e){respond(500,['message'=>'Impossible de créer la carte membre.']);}
}
if (preg_match('#^/api/admin/member-cards/(\d+)$#',$path,$m) && $method==='PATCH') {
 authenticatedUser(true);$id=(int)$m[1];$status=(string)($body['status']??'active');$number=trim((string)($body['card_number']??''));if(!in_array($status,['active','suspended','revoked'],true))respond(422,['message'=>'Statut de carte invalide.']);if($number!==''&&mb_strlen($number)>80)respond(422,['message'=>'Numéro de carte trop long.']);try{if($number!==''){$q=db()->prepare('UPDATE member_cards SET status=?,card_number=? WHERE id=?');$q->execute([$status,$number,$id]);}else{$q=db()->prepare('UPDATE member_cards SET status=? WHERE id=?');$q->execute([$status,$id]);}respond(200,['message'=>'Carte membre mise à jour.']);}catch(PDOException $e){respond(500,['message'=>'Modification impossible.']);}
}
if (preg_match('#^/api/admin/member-cards/(\d+)/design$#',$path,$m) && $method==='GET') {
 authenticatedUser(true);$id=(int)$m[1];try{$q=db()->prepare('SELECT id,card_number,user_id FROM member_cards WHERE id=?');$q->execute([$id]);$card=$q->fetch();if(!$card)respond(404,['message'=>'Carte membre introuvable.']);$q=db()->prepare('SELECT layout_json,background_color,accent_color FROM member_card_custom_designs WHERE card_id=?');$q->execute([$id]);$design=$q->fetch()?:['layout_json'=>null,'background_color'=>'#f8fafc','accent_color'=>'#0d9488'];respond(200,['card'=>$card,'design'=>$design]);}catch(PDOException $e){respond(500,['message'=>'Exécutez la migration Step 22 pour activer les maquettes individuelles.']);}
}
if (preg_match('#^/api/admin/member-cards/(\d+)/design$#',$path,$m) && $method==='PUT') {
 $u=authenticatedUser(true);$id=(int)$m[1];$layout=$body['layout']??null;$bg=(string)($body['background_color']??'#f8fafc');$accent=(string)($body['accent_color']??'#0d9488');if(!is_array($layout)||count($layout)>100)respond(422,['message'=>'La maquette doit contenir au maximum 100 éléments.']);foreach([$bg,$accent] as $color){if(!preg_match('/^#[0-9a-fA-F]{6}$/',$color))respond(422,['message'=>'Couleur invalide.']);}try{$q=db()->prepare('SELECT id FROM member_cards WHERE id=?');$q->execute([$id]);if(!$q->fetch())respond(404,['message'=>'Carte membre introuvable.']);$json=json_encode($layout,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$q=db()->prepare('INSERT INTO member_card_custom_designs(card_id,layout_json,background_color,accent_color,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE layout_json=VALUES(layout_json),background_color=VALUES(background_color),accent_color=VALUES(accent_color),updated_by=VALUES(updated_by)');$q->execute([$id,$json,$bg,$accent,$u['id']]);respond(200,['message'=>'Maquette individuelle de la carte enregistrée.']);}catch(PDOException $e){respond(500,['message'=>'Impossible d’enregistrer la maquette individuelle. Vérifiez la migration Step 22.']);}
}
if ($path==='/api/member-card/me' && $method==='GET') {
 $u=authenticatedUser(); requirePerm($u,'cards.view_own');try{$q=db()->prepare("SELECT mc.id AS card_id,mc.card_number,mc.status,mc.issued_at,mc.expires_at,u.name,u.phone,p.profession,p.country_code,p.city,p.region,p.avatar_url,(SELECT c.name FROM countries c WHERE c.iso_code=p.country_code LIMIT 1) AS country_name,(SELECT b.name FROM branch_members bm JOIN branches b ON b.id=bm.branch_id WHERE bm.user_id=u.id AND b.status='active' ORDER BY bm.joined_at DESC LIMIT 1) AS branch_name,(SELECT mp.name FROM memberships ms JOIN membership_plans mp ON mp.id=ms.plan_id WHERE ms.user_id=u.id ORDER BY (ms.status='active') DESC,ms.created_at DESC LIMIT 1) AS membership_name,ccd.layout_json AS custom_layout,ccd.background_color AS custom_background,ccd.accent_color AS custom_accent FROM member_cards mc LEFT JOIN member_card_custom_designs ccd ON ccd.card_id=mc.id JOIN users u ON u.id=mc.user_id LEFT JOIN user_profiles p ON p.user_id=u.id WHERE mc.user_id=? AND mc.status='active' ORDER BY mc.issued_at DESC LIMIT 1");$q->execute([$u['id']]);$card=$q->fetch();if($card&&str_starts_with((string)($card['avatar_url']??''),'private-avatar:')){$af=dirname(__DIR__).'/storage/private/'.substr((string)$card['avatar_url'],15);if(is_file($af)){$am=(new finfo(FILEINFO_MIME_TYPE))->file($af);if(in_array($am,['image/jpeg','image/png','image/webp'],true))$card['avatar_url']='data:'.$am.';base64,'.base64_encode((string)file_get_contents($af));else $card['avatar_url']=null;}else $card['avatar_url']=null;}$keys=['member_card_title','member_card_subtitle','member_card_primary','member_card_secondary','member_card_enabled','member_card_layout','member_card_image_path','favicon_path','site_title','welcome_title','welcome_description'];$settings=[];$st=db()->prepare('SELECT setting_key,setting_value FROM app_settings WHERE setting_key IN ('.implode(',',array_fill(0,count($keys),'?')).')');$st->execute($keys);foreach($st->fetchAll() as $v)$settings[$v['setting_key']]=$v['setting_value'];respond(200,['card'=>$card?:null,'settings'=>$settings]);}catch(PDOException $e){respond(200,['card'=>null,'settings'=>[]]);}
}
// Référentiels administrables des devises et langues.
if ($path==='/api/membership/currencies' && $method==='GET') { try{respond(200,['currencies'=>db()->query('SELECT code,name,symbol FROM currencies WHERE is_active=1 ORDER BY code')->fetchAll()]);}catch(PDOException $e){respond(200,['currencies'=>[['code'=>'EUR','name'=>'Euro','symbol'=>'€'],['code'=>'XAF','name'=>'Franc CFA BEAC','symbol'=>'FCFA'],['code'=>'TND','name'=>'Dinar tunisien','symbol'=>'د.ت'],['code'=>'USD','name'=>'Dollar américain','symbol'=>'$']]]);} }
if ($path==='/api/admin/currencies' && $method==='GET') { authenticatedUser(true); try { respond(200,['currencies'=>db()->query('SELECT * FROM currencies ORDER BY code')->fetchAll()]); } catch(PDOException $e){respond(500,['message'=>'Exécutez la migration Step 17 pour les devises.']);} }
if ($path==='/api/admin/currencies' && $method==='POST') { authenticatedUser(true);$code=strtoupper(trim((string)($body['code']??'')));$name=trim((string)($body['name']??''));$symbol=trim((string)($body['symbol']??''));$active=(int)(bool)($body['is_active']??true);if(!preg_match('/^[A-Z]{3}$/',$code)||mb_strlen($name)<2||mb_strlen($name)>100||mb_strlen($symbol)>12)respond(422,['message'=>'Code ISO à 3 lettres, nom et symbole requis.']);try{$q=db()->prepare('INSERT INTO currencies(code,name,symbol,is_active) VALUES(?,?,?,?)');$q->execute([$code,$name,$symbol?:$code,$active]);respond(201,['message'=>'Devise ajoutée.']);}catch(PDOException $e){respond(409,['message'=>'Cette devise existe déjà ou ne peut pas être ajoutée.']);} }
if (preg_match('#^/api/admin/currencies/([0-9]+)$#',$path,$m) && $method==='PATCH') { authenticatedUser(true);$id=(int)$m[1];$code=strtoupper(trim((string)($body['code']??'')));$name=trim((string)($body['name']??''));$symbol=trim((string)($body['symbol']??''));$active=(int)(bool)($body['is_active']??true);if(!preg_match('/^[A-Z]{3}$/',$code)||mb_strlen($name)<2||mb_strlen($name)>100)respond(422,['message'=>'Informations de devise invalides.']);try{$q=db()->prepare('UPDATE currencies SET code=?,name=?,symbol=?,is_active=? WHERE id=?');$q->execute([$code,$name,$symbol?:$code,$active,$id]);respond(200,['message'=>'Devise mise à jour.']);}catch(PDOException $e){respond(409,['message'=>'Cette devise est utilisée ou son code existe déjà.']);} }
if (preg_match('#^/api/admin/currencies/([0-9]+)$#',$path,$m) && $method==='DELETE') { authenticatedUser(true);try{trashRow('currencies',(int)$m[1]);$q=db()->prepare('DELETE FROM currencies WHERE id=?');$q->execute([(int)$m[1]]);respond(200,['message'=>'Devise supprimée.']);}catch(PDOException $e){respond(409,['message'=>'Cette devise est utilisée par des données existantes ; désactivez-la plutôt.']);} }
if ($path==='/api/admin/languages' && $method==='GET') { authenticatedUser(true);respond(200,['languages'=>db()->query('SELECT * FROM app_languages ORDER BY name')->fetchAll()]); }
if ($path==='/api/admin/languages' && $method==='POST') { authenticatedUser(true);$code=strtolower(trim((string)($body['code']??'')));$name=trim((string)($body['name']??''));if(!preg_match('/^[a-z]{2,3}(-[A-Z]{2})?$/',$code)||mb_strlen($name)<2||mb_strlen($name)>100)respond(422,['message'=>'Code langue ou nom invalide.']);try{$q=db()->prepare('INSERT INTO app_languages(code,name,is_active) VALUES(?,?,1)');$q->execute([$code,$name]);respond(201,['message'=>'Langue ajoutée.']);}catch(PDOException $e){respond(409,['message'=>'Cette langue existe déjà.']);} }
if (preg_match('#^/api/admin/languages/([0-9]+)$#',$path,$m) && $method==='DELETE') { authenticatedUser(true);trashRow('app_languages',(int)$m[1]);db()->prepare('DELETE FROM app_languages WHERE id=?')->execute([(int)$m[1]]);respond(200,['message'=>'Langue supprimée.']); }
// Chargement d'une vraie image de favicon (JPG, PNG ou WEBP) par l'administration.
if ($path==='/api/admin/favicon' && $method==='POST') { authenticatedUser(true);$encoded=(string)($body['image']??'');$mime=(string)($body['mime']??'');if(!in_array($mime,['image/png','image/jpeg','image/webp'],true))respond(422,['message'=>'La favicon doit être une image PNG, JPG ou WEBP.']);$bytes=base64_decode($encoded,true);if($bytes===false||strlen($bytes)>2*1024*1024||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$mime)respond(422,['message'=>'Image invalide ou supérieure à 2 Mo.']);$dir=__DIR__.'/uploads';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))respond(500,['message'=>'Dossier de téléversement indisponible.']);$ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$mime];$file='favicon-'.bin2hex(random_bytes(8)).'.'.$ext;if(file_put_contents($dir.'/'.$file,$bytes,LOCK_EX)===false)respond(500,['message'=>'Impossible de sauvegarder la favicon.']);$pathValue='/uploads/'.$file;$q=db()->prepare("INSERT INTO app_settings(setting_key,setting_value) VALUES('favicon_path',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");$q->execute([$pathValue]);respond(200,['message'=>'Favicon enregistrée.','favicon_path'=>$pathValue]); }
if ($path==='/api/admin/login-image' && $method==='POST') { authenticatedUser(true);$encoded=(string)($body['image']??'');$mime=(string)($body['mime']??'');if(!in_array($mime,['image/png','image/jpeg','image/webp'],true))respond(422,['message'=>'L’image de connexion doit être PNG, JPG ou WEBP.']);$bytes=base64_decode($encoded,true);if($bytes===false||strlen($bytes)>5*1024*1024||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$mime)respond(422,['message'=>'Image invalide ou supérieure à 5 Mo.']);$dir=__DIR__.'/uploads';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))respond(500,['message'=>'Dossier de téléversement indisponible.']);$ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$mime];$file='login-hero-'.bin2hex(random_bytes(8)).'.'.$ext;if(file_put_contents($dir.'/'.$file,$bytes,LOCK_EX)===false)respond(500,['message'=>'Impossible de sauvegarder l’image.']);$pathValue='/uploads/'.$file;$q=db()->prepare("INSERT INTO app_settings(setting_key,setting_value,updated_by) VALUES('login_image_path',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");$q->execute([$pathValue,authenticatedUser()['id']]);respond(200,['message'=>'Image de connexion enregistrée.','login_image_path'=>$pathValue]); }
if ($path==='/api/admin/member-card-image' && $method==='POST') { authenticatedUser(true);$encoded=(string)($body['image']??'');$mime=(string)($body['mime']??'');if(!in_array($mime,['image/png','image/jpeg','image/webp'],true))respond(422,['message'=>'L’image de carte doit être PNG, JPG ou WEBP.']);$bytes=base64_decode($encoded,true);if($bytes===false||strlen($bytes)>5*1024*1024||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$mime)respond(422,['message'=>'Image invalide ou supérieure à 5 Mo.']);$dir=__DIR__.'/uploads';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))respond(500,['message'=>'Dossier de téléversement indisponible.']);$ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$mime];$file='member-card-'.bin2hex(random_bytes(8)).'.'.$ext;if(file_put_contents($dir.'/'.$file,$bytes,LOCK_EX)===false)respond(500,['message'=>'Impossible de sauvegarder l’image.']);$pathValue='/uploads/'.$file;$q=db()->prepare("INSERT INTO app_settings(setting_key,setting_value,updated_by) VALUES('member_card_image_path',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)");$q->execute([$pathValue,authenticatedUser()['id']]);respond(200,['message'=>'Image de carte enregistrée.','member_card_image_path'=>$pathValue]); }
if ($path==='/api/admin/settings' && $method==='GET') {
  authenticatedUser(true);
  try { $rows=db()->query('SELECT setting_key,setting_value,updated_at FROM app_settings ORDER BY setting_key')->fetchAll(); foreach($rows as &$row){if($row['setting_key']==='stripe_secret_key')$row['setting_value']='';} unset($row); respond(200,['settings'=>$rows]); }
  catch(PDOException $e) { respond(500,['message'=>'Impossible de charger les paramètres.']); }
}
if ($path==='/api/admin/settings' && $method==='PATCH') {
  $u=authenticatedUser(true); $settings=$body['settings']??null;
  if(!is_array($settings)||count($settings)>40) respond(422,['message'=>'Paramètres invalides.']);
  $allowed=['community_name','community_description','welcome_eyebrow','welcome_footer','login_image_path','community_email','support_email','default_language','timezone','date_format','maintenance_mode','member_registration','site_title','welcome_title','welcome_description','notification_email','favicon_path','brand_primary','brand_secondary','mobile_app_url','feature_mfa_required','feature_stripe_enabled','stripe_publishable_key','stripe_secret_key','feature_ai_moderation','moderation_keywords','moderation_block_hate','moderation_review_links','member_card_title','member_card_subtitle','member_card_primary','member_card_secondary','member_card_enabled','member_card_layout','member_card_image_path'];
  try { db()->beginTransaction(); $q=db()->prepare('INSERT INTO app_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');
    foreach($settings as $key=>$value){ if(!in_array($key,$allowed,true)) continue; $value=trim((string)$value); if($key==='stripe_secret_key' && $value==='') continue; if(mb_strlen($value)>($key==='member_card_layout'?50000:2000)) respond(422,['message'=>'Une valeur de paramètre est trop longue.']); if(in_array($key,['maintenance_mode','member_registration'],true)&&!in_array($value,['0','1'],true)) respond(422,['message'=>'Valeur booléenne invalide.']); if(in_array($key,['community_email','support_email'],true)&&$value!==''&&!filter_var($value,FILTER_VALIDATE_EMAIL)) respond(422,['message'=>'Adresse e-mail de configuration invalide.']); if($key==='timezone'&&!in_array($value,timezone_identifiers_list(),true)) respond(422,['message'=>'Fuseau horaire invalide.']); if($key==='date_format'&&!in_array($value,['d/m/Y','Y-m-d','m/d/Y'],true)) respond(422,['message'=>'Format de date invalide.']); $q->execute([$key,$value,$u['id']]);
      if($key==='member_card_layout'){
        try {
          $elements=json_decode($value,true,512,JSON_THROW_ON_ERROR);
          if(!is_array($elements)||count($elements)>100) respond(422,['message'=>'La maquette doit contenir au maximum 100 éléments.']);
          $designId=(int)db()->query('SELECT id FROM member_card_designs WHERE is_active=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
          if(!$designId){db()->prepare('INSERT INTO member_card_designs(design_name,created_by,updated_by) VALUES(?,?,?)')->execute(['Maquette principale',$u['id'],$u['id']]);$designId=(int)db()->lastInsertId();}
          db()->prepare('UPDATE member_card_designs SET updated_by=? WHERE id=?')->execute([$u['id'],$designId]);
          db()->prepare('DELETE FROM member_card_design_elements WHERE design_id=?')->execute([$designId]);
          $elq=db()->prepare('INSERT INTO member_card_design_elements(design_id,element_key,element_label,element_content,x_percent,y_percent,width_percent,height_percent,font_size,color,image_path,sort_order) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
          foreach($elements as $i=>$el){if(!is_array($el))continue;$keyName=substr((string)($el['key']??'text'),0,40);$label=substr((string)($el['label']??$keyName),0,120);$elq->execute([$designId,$keyName,$label,substr((string)($el['text']??''),0,2000),max(0,min(100,(float)($el['x']??0))),max(0,min(100,(float)($el['y']??0))),max(1,min(100,(float)($el['w']??20))),max(1,min(100,(float)($el['h']??10))),max(8,min(72,(int)($el['size']??14))),substr((string)($el['color']??'#ffffff'),0,20),isset($el['imagePath'])?substr((string)$el['imagePath'],0,255):null,$i]);}
        } catch(JsonException $e){respond(422,['message'=>'Format JSON de la maquette invalide.']);}
        catch(PDOException $e){respond(500,['message'=>'Importez la migration Step 21 pour enregistrer le concepteur de cartes.']);}
      }
    }
    db()->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,ip_address,metadata) VALUES(?,?,?,?,?)')->execute([$u['id'],'settings.updated','app_settings',$_SERVER['REMOTE_ADDR']??null,json_encode(['keys'=>array_values(array_intersect(array_keys($settings),$allowed))])]); db()->commit(); respond(200,['message'=>'Paramètres enregistrés.']);
  } catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible d’enregistrer les paramètres.']);}
}
if ($path==='/api/admin/permissions' && $method==='GET') {
  requireSuperAdmin();
  try { respond(200,['permissions'=>db()->query('SELECT role_name,permission_key,allowed,updated_at FROM role_permissions ORDER BY role_name,permission_key')->fetchAll()]); }
  catch(PDOException $e) { respond(500,['message'=>'Impossible de charger les permissions. Vérifiez le schéma SQL.']); }
}
if ($path==='/api/admin/permissions' && $method==='PATCH') {
  $u=requireSuperAdmin(); $role=(string)($body['role_name']??''); $permission=(string)($body['permission_key']??''); $allowed=(int)($body['allowed']??-1);
  if(!in_array($role,['admin','moderator','member'],true)||!preg_match('/^[a-z][a-z0-9_.-]{2,119}$/',$permission)||!in_array($allowed,[0,1],true)) respond(422,['message'=>'Rôle ou permission invalide.']);
  if($role==='admin' && $allowed===0) respond(422,['message'=>'Les droits fondamentaux du rôle admin ne peuvent pas être modifiés ici.']);
  try { $q=db()->prepare('INSERT INTO role_permissions(role_name,permission_key,allowed,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE allowed=VALUES(allowed),updated_by=VALUES(updated_by)');$q->execute([$role,$permission,$allowed,$u['id']]);db()->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,ip_address,metadata) VALUES(?,?,?,?,?)')->execute([$u['id'],'permission.updated','role_permissions',$_SERVER['REMOTE_ADDR']??null,json_encode(['role'=>$role,'permission'=>$permission,'allowed'=>$allowed])]);respond(200,['message'=>'Permission mise à jour.']); }
  catch(PDOException $e){respond(500,['message'=>'Impossible de modifier cette permission.']);}
}
if ($path==='/api/admin/reports/summary' && $method==='GET') {
  authenticatedUser(true);
  try { $pdo=db(); $stats=[]; foreach(['members'=>"SELECT COUNT(*) FROM users WHERE role='member'",'active_members'=>"SELECT COUNT(*) FROM users WHERE role='member' AND status='active'",'branches'=>'SELECT COUNT(*) FROM branches WHERE status=\'active\'','events'=>'SELECT COUNT(*) FROM events','courses'=>'SELECT COUNT(*) FROM courses','pending_payments'=>"SELECT COUNT(*) FROM payments WHERE status='pending'",'audit_entries'=>'SELECT COUNT(*) FROM audit_logs'] as $key=>$sql){try{$stats[$key]=(int)$pdo->query($sql)->fetchColumn();}catch(PDOException $ignored){$stats[$key]=null;}} respond(200,['stats'=>$stats]); }
  catch(PDOException $e){respond(500,['message'=>'Impossible de produire les statistiques.']);}
}

// Réunions planifiées : la visioconférence est hébergée par un fournisseur externe via meeting_url.
if ($path==='/api/meetings' && $method==='GET') {
  $u=authenticatedUser();try{$q=db()->prepare("SELECT m.id,m.title,m.description,m.starts_at,m.ends_at,m.meeting_url,m.max_capacity,m.status,m.created_by,(SELECT COUNT(*) FROM meeting_participants p WHERE p.meeting_id=m.id AND p.status='registered') participant_count,(SELECT status FROM meeting_participants p WHERE p.meeting_id=m.id AND p.user_id=?) my_status FROM community_meetings m WHERE m.status='scheduled' AND m.starts_at>=NOW() ORDER BY m.starts_at LIMIT 100");$q->execute([$u['id']]);respond(200,['meetings'=>$q->fetchAll()]);}catch(PDOException $e){respond(500,['message'=>'Impossible de charger les réunions.']);}
}
if ($path==='/api/admin/meetings' && $method==='POST') {
  $u=authenticatedUser(true);$title=trim((string)($body['title']??''));$description=trim((string)($body['description']??''));$starts=trim((string)($body['starts_at']??''));$ends=trim((string)($body['ends_at']??''));$url=trim((string)($body['meeting_url']??''));$capacity=isset($body['max_capacity'])&&$body['max_capacity']!==''?(int)$body['max_capacity']:null;
  if(mb_strlen($title)<3||mb_strlen($title)>190||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$starts)||($ends!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$ends))||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['https'],true)||($capacity!==null&&$capacity<1))respond(422,['message'=>'Titre, dates, URL HTTPS de réunion ou capacité invalide.']);
  if($ends!==''&&strtotime($ends)<=strtotime($starts))respond(422,['message'=>'La fin doit être postérieure au début.']);
  try{$pdo=db();$pdo->beginTransaction();$q=$pdo->prepare("INSERT INTO community_meetings(title,description,starts_at,ends_at,meeting_url,max_capacity,created_by) VALUES(?,?,?,?,?,?,?)");$q->execute([$title,$description?:null,str_replace('T',' ',$starts).':00',$ends!==''?str_replace('T',' ',$ends).':00':null,$url,$capacity,$u['id']]);$id=(int)$pdo->lastInsertId();$members=$pdo->query("SELECT id,email FROM users WHERE status='active' AND role IN ('member','moderator')")->fetchAll();$invite=$pdo->prepare("INSERT IGNORE INTO meeting_participants(meeting_id,user_id,status) VALUES(?,?,'invited')");$emailInvite=$pdo->prepare("INSERT IGNORE INTO meeting_invitations(meeting_id,user_id,email,status) VALUES(?,?,?,'queued')");foreach($members as $member){$invite->execute([$id,$member['id']]);$emailInvite->execute([$id,$member['id'],$member['email']]);$pdo->prepare("INSERT INTO reminder_queue(entity_type,entity_id,user_id,remind_at) VALUES('meeting',?,?,DATE_SUB(?,INTERVAL 24 HOUR)) ON DUPLICATE KEY UPDATE remind_at=VALUES(remind_at)")->execute([$id,$member['id'],str_replace('T',' ',$starts).':00']);$pdo->prepare("INSERT INTO notifications(user_id,title,body) VALUES(?,?,?)")->execute([$member['id'],'Invitation à une réunion : '.$title,'Réunion prévue le '.$starts.'.']);}$pdo->commit();respond(201,['message'=>'Réunion planifiée. Les membres actifs ont été invités et les rappels ont été mis en file.','id'=>$id]);}catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible de planifier la réunion.']);}
}
if (preg_match('#^/api/meetings/(\d+)/register$#',$path,$m) && $method==='POST') {
 $u=authenticatedUser();$id=(int)$m[1];try{$pdo=db();$pdo->beginTransaction();$q=$pdo->prepare("SELECT id,max_capacity,starts_at FROM community_meetings WHERE id=? AND status='scheduled' FOR UPDATE");$q->execute([$id]);$meeting=$q->fetch();if(!$meeting){$pdo->rollBack();respond(404,['message'=>'Réunion indisponible.']);}$q=$pdo->prepare('SELECT status FROM meeting_participants WHERE meeting_id=? AND user_id=?');$q->execute([$id,$u['id']]);$existing=$q->fetch();$c=$pdo->prepare("SELECT COUNT(*) FROM meeting_participants WHERE meeting_id=? AND status='registered'");$c->execute([$id]);$count=(int)$c->fetchColumn();if((!$existing||$existing['status']!=='registered')&&$meeting['max_capacity']!==null&&$count>=(int)$meeting['max_capacity']){$pdo->rollBack();respond(409,['message'=>'La capacité maximale de la réunion est atteinte.']);}$pdo->prepare("INSERT INTO meeting_participants(meeting_id,user_id,status) VALUES(?,?,'registered') ON DUPLICATE KEY UPDATE status='registered'")->execute([$id,$u['id']]);$pdo->prepare("INSERT INTO reminder_queue(entity_type,entity_id,user_id,remind_at) VALUES('meeting',?,?,DATE_SUB(?,INTERVAL 24 HOUR)) ON DUPLICATE KEY UPDATE status='queued',remind_at=VALUES(remind_at)")->execute([$id,$u['id'],$meeting['starts_at']]);$pdo->commit();respond(200,['message'=>'Participation confirmée.']);}catch(PDOException $e){if(db()->inTransaction())db()->rollBack();respond(500,['message'=>'Impossible de confirmer la participation.']);}
}
respond(404,['message'=>'Route API inconnue.']);
