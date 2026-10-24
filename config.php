<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$dbname = 'g10';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die(json_encode(['success' => false, 'message' => "Erreur de connexion : " . $e->getMessage()]));
}

// --- SYSTÈME ANTI-CSRF ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// --- JOURNAL D'AUDIT COMPORTEMENTAL ---
function logAudit($pdo, $userId, $action, $details = '') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$userId, $action, $details, $ip, $ua]);
}

// --- ENFORCEMENT RBAC ---
function userHasPermission($pdo, $userId, $permissionName) {
    if (!$userId) return false;
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM users u 
        JOIN role_permissions rp ON u.role_id = rp.role_id 
        JOIN permissions p ON rp.permission_id = p.id 
        WHERE u.id = ? AND p.name = ?
    ");
    $stmt->execute([$userId, $permissionName]);
    return (int)$stmt->fetchColumn() > 0;
}

// Envoi d'emails transactionnels (bouchon d'envoi robuste via mail())
function sendAdminEmail($to, $subject, $message, $file_path = null) {
    $boundary = md5(time());
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "From: noreply@g10-community.com\r\n";
    $headers .= "Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n";

    $body = "--$boundary\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
    $body .= $message . "\r\n\r\n";

    if ($file_path && file_exists($file_path)) {
        $file_name = basename($file_path);
        $file_size = filesize($file_path);
        $handle = fopen($file_path, "r");
        $content = fread($handle, $file_size);
        fclose($handle);
        $content = chunk_split(base64_encode($content));

        $body .= "--$boundary\r\n";
        $body .= "Content-Type: application/octet-stream; name=\"$file_name\"\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n";
        $body .= "Content-Disposition: attachment; filename=\"$file_name\"\r\n\r\n";
        $body .= $content . "\r\n\r\n";
    }
    $body .= "--$boundary--";

    return @mail($to, $subject, $body, $headers);
}

function sendApprovedEmail($to, $name, $site_title) {
    $subject = "Félicitations ! Votre adhésion à la communauté $site_title est active";
    $message = "
    <html>
    <head><title>Bienvenue dans la communauté</title></head>
    <body style='font-family: Arial, sans-serif; background-color: #f3f4f6; padding: 20px; color: #1f2937;'>
        <div style='max-width: 600px; margin: 0 auto; background-color: #ffffff; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);'>
            <h2 style='color: #2563eb; margin-bottom: 20px;'>Félicitations $name !</h2>
            <p>Votre adhésion a été validée avec succès.</p>
            <p>Votre compte dans la communauté <strong>$site_title</strong> est désormais actif.</p>
        </div>
    </body>
    </html>";
    $headers = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: noreply@g10-community.com\r\n";
    return @mail($to, $subject, $message, $headers);
}
?>