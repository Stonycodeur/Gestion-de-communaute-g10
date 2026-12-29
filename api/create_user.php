<?php
// Utilitaire CLI local uniquement : php create_user.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$envPath=__DIR__.'/.env';
if (is_file($envPath)) foreach(file($envPath, FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){$line=trim($line);if($line===''||str_starts_with($line,'#')||!str_contains($line,'='))continue;[$k,$v]=explode('=',$line,2);putenv(trim($k).'='.trim($v," \t\n\r\0\x0B\"'"));}
$host=getenv('DB_HOST')?:'127.0.0.1';$port=getenv('DB_PORT')?:'3306';$name=getenv('DB_DATABASE')?:'g10_community';
try{$pdo=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",getenv('DB_USERNAME')?:'root',getenv('DB_PASSWORD')?:'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
catch(Throwable $e){fwrite(STDERR,"Connexion MySQL impossible. Vérifiez api/.env\n");exit(1);}
$nameUser=trim(readline('Nom complet : '));$email=strtolower(trim(readline('E-mail : ')));$role=strtolower(trim(readline('Rôle (super_admin/admin/member) [super_admin] : ')))?:'super_admin';
if(!in_array($role,['super_admin','admin','member'],true)){fwrite(STDERR,"Rôle non autorisé.\n");exit(1);}if(!filter_var($email,FILTER_VALIDATE_EMAIL)){fwrite(STDERR,"E-mail invalide.\n");exit(1);}
$password=readline('Mot de passe (12 caractères minimum, lettre + chiffre) : ');
if(strlen($password)<12||!preg_match('/[A-Za-z]/',$password)||!preg_match('/\d/',$password)){fwrite(STDERR,"Mot de passe trop faible.\n");exit(1);}
try{$q=$pdo->prepare("INSERT INTO users(name,email,password_hash,role,status) VALUES(?,?,?,?, 'active')");$q->execute([$nameUser,$email,password_hash($password,PASSWORD_DEFAULT),$role]);echo "Compte créé : $email (rôle $role).\n";}
catch(PDOException $e){fwrite(STDERR,"Création impossible : adresse déjà utilisée ou erreur MySQL.\n");exit(1);}
