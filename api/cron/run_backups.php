<?php
declare(strict_types=1);
/** (Facultatif) Planificateur en ligne de commande. L'application exécute déjà ses tâches planifiées toute seule tant qu'elle est ouverte ;
 *  cette commande, lancée par cron/Planificateur Windows toutes les 5 min, garantit leur exécution même quand personne n'est connecté. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
$envPath = dirname(__DIR__) . '/.env';
if (is_file($envPath)) foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
  $line = trim($line); if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
  [$k, $v] = explode('=', $line, 2); if (getenv(trim($k)) === false) putenv(trim($k) . '=' . trim($v, " \t\n\r\0\x0B\"'"));
}
function db(): PDO { static $p = null; return $p ??= new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . (getenv('DB_DATABASE') ?: 'g10_community') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function respond(int $c, array $d): void { fwrite(STDERR, json_encode($d, JSON_UNESCAPED_UNICODE) . "\n"); exit(1); }
require dirname(__DIR__) . '/src/core.php';
applyCommunityTimezone();
$done = runScheduledTasks(true);
echo date('c') . ' - ' . ($done ? json_encode($done, JSON_UNESCAPED_UNICODE) : 'aucune tâche échue') . "\n";
