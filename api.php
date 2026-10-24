<?php
require_once 'config.php';
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

// --- ACTIONS PUBLIQUES ---

if ($action === 'register') {
    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($fullname) || empty($email) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Veuillez remplir tous les champs.']);
        exit;
    }

    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("INSERT INTO users (fullname, email, password, role_id, status) VALUES (?, ?, ?, 4, 'pending_payment')");
        $stmt->execute([$fullname, $email, $passwordHash]);
        $userId = $pdo->lastInsertId();

        // Initialiser le profil utilisateur vide
        $stmtProf = $pdo->prepare("INSERT INTO user_profiles (user_id, display_name) VALUES (?, ?)");
        $stmtProf->execute([$userId, $fullname]);

        // Initialiser les préférences de chat par défaut
        $stmtPref = $pdo->prepare("INSERT INTO chat_preferences (user_id) VALUES (?)");
        $stmtPref->execute([$userId]);

        $pdo->commit();

        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $fullname;
        $_SESSION['user_role'] = 'member';

        logAudit($pdo, $userId, 'user_registration', "Enregistrement du membre : $fullname");
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Cette adresse email est déjà enregistrée.']);
    }
    exit;
}

if ($action === 'login') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['fullname'];
        $_SESSION['user_role'] = $user['role_name'];
        logAudit($pdo, $user['id'], 'user_login', 'Connexion réussie');
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Identifiants incorrects ou inexistants.']);
    }
    exit;
}

if ($action === 'logout') {
    if (isset($_SESSION['user_id'])) {
        logAudit($pdo, $_SESSION['user_id'], 'user_logout', 'Déconnexion manuelle');
    }
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

// CORRECTION : Déplacé dans la zone publique car l'écran d'accueil/onboarding en a besoin avant connexion
if ($action === 'get_geo_structure') {
    $continents = $pdo->query("SELECT * FROM continents ORDER BY name ASC")->fetchAll();
    $countries = $pdo->query("SELECT * FROM countries ORDER BY name ASC")->fetchAll();
    $regions = $pdo->query("SELECT * FROM regions ORDER BY name ASC")->fetchAll();
    $cities = $pdo->query("SELECT * FROM cities ORDER BY name ASC")->fetchAll();
    $branches = $pdo->query("SELECT * FROM branches ORDER BY name ASC")->fetchAll();
    echo json_encode([
        'continents' => $continents,
        'countries' => $countries,
        'regions' => $regions,
        'cities' => $cities,
        'branches' => $branches
    ]);
    exit;
}

// --- ZONE SÉCURISÉE (Membres connectés obligatoires) ---
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Accès refusé. Veuillez vous connecter.']);
    exit;
}

$currentUserId = $_SESSION['user_id'];

// Récupérer le statut complet de l'adhésion
if ($action === 'get_membership_status') {
    $stmtUser = $pdo->prepare("SELECT status, fullname, verification_level FROM users WHERE id = ?");
    $stmtUser->execute([$currentUserId]);
    $user = $stmtUser->fetch();

    $stmtPay = $pdo->prepare("SELECT p.*, pl.name as plan_name FROM payments p JOIN plans pl ON p.plan_id = pl.id WHERE p.user_id = ? ORDER BY p.submitted_at DESC");
    $stmtPay->execute([$currentUserId]);
    $payments = $stmtPay->fetchAll();

    echo json_encode([
        'logged' => true,
        'user_id' => $currentUserId, // CORRECTION : Utile pour la synchronisation du front-end
        'username' => $user['fullname'],
        'status' => $user['status'],
        'verification_level' => $user['verification_level'],
        'is_approved' => ($user['status'] === 'approved'),
        'history' => $payments
    ]);
    exit;
}

// Soumettre un justificatif de paiement
if ($action === 'submit_payment') {
    $planId = (int)($_POST['plan_id'] ?? 0);
    $methodId = (int)($_POST['method_id'] ?? 0);

    $stmtPlan = $pdo->prepare("SELECT p.*, c.symbol as currency_symbol FROM plans p JOIN currencies c ON p.currency_id = c.id WHERE p.id = ?");
    $stmtPlan->execute([$planId]);
    $plan = $stmtPlan->fetch();

    if (!$plan) {
        echo json_encode(['success' => false, 'message' => 'Plan sélectionné invalide.']);
        exit;
    }

    $stmtMethod = $pdo->prepare("SELECT * FROM payment_methods WHERE id = ?");
    $stmtMethod->execute([$methodId]);
    $method = $stmtMethod->fetch();

    if (!$method) {
        echo json_encode(['success' => false, 'message' => 'Mode de transfert sélectionné invalide.']);
        exit;
    }

    $amountLabel = $plan['name'] . " (" . $plan['price'] . " " . $plan['currency_symbol'] . ")";
    $methodName = $method['name'];

    if (isset($_FILES['proof']) && $_FILES['proof']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['proof']['tmp_name'];
        $fileName = time() . '_' . preg_replace("/[^a-zA-Z0-9\._-]/", "", basename($_FILES['proof']['name']));
        $destPath = 'uploads/' . $fileName;

        if (!is_dir('uploads')) {
            mkdir('uploads', 0755, true);
        }

        if (move_uploaded_file($fileTmpPath, $destPath)) {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("INSERT INTO payments (user_id, plan_id, amount, payment_method, proof_image) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$currentUserId, $planId, $amountLabel, $methodName, $destPath]);

                $stmtUser = $pdo->prepare("UPDATE users SET status = 'pending_approval' WHERE id = ?");
                $stmtUser->execute([$currentUserId]);

                $pdo->commit();
                logAudit($pdo, $currentUserId, 'payment_submission', "Paiement de $amountLabel soumis via $methodName");

                // Envoi d'email à l'admin
                $stmtSettings = $pdo->query("SELECT admin_email FROM settings LIMIT 1");
                $settings = $stmtSettings->fetch();
                if ($settings) {
                    $msg = "<h3>Nouveau paiement en attente</h3>
                            <p><strong>Membre :</strong> {$_SESSION['user_name']}</p>
                            <p><strong>Offre :</strong> {$plan['name']}</p>";
                    sendAdminEmail($settings['admin_email'], "Nouveau paiement G10", $msg, $destPath);
                }

                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Erreur lors du traitement.']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'enregistrement du fichier.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Justificatif de paiement manquant ou incorrect.']);
    }
    exit;
}

// Notifications admin
if ($action === 'admin_notifications') {
    if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['super_admin', 'admin_national'])) {
        echo json_encode(['success' => false]);
        exit;
    }
    $stmt = $pdo->query("SELECT COUNT(*) AS count FROM payments WHERE status = 'pending'");
    $notif = $stmt->fetch();
    echo json_encode(['pending_payments' => (int)$notif['count']]);
    exit;
}

// --- ACCÈS POUR MEMBRES ACCRÉDITÉS UNIQUEMENT ---
function isApproved($pdo, $userId) {
    $stmt = $pdo->prepare("SELECT status FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    return $stmt->fetchColumn() === 'approved';
}

if (!isApproved($pdo, $currentUserId)) {
    echo json_encode(['success' => false, 'message' => 'Adhésion non approuvée. Accès restreint.']);
    exit;
}

// Gestion des profils professionnels complets
if ($action === 'get_my_profile') {
    $stmt = $pdo->prepare("SELECT * FROM user_profiles WHERE user_id = ?");
    $stmt->execute([$currentUserId]);
    $profile = $stmt->fetch();
    echo json_encode($profile ? $profile : []);
    exit;
}

if ($action === 'update_profile') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $display_name = trim($_POST['display_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $whatsapp = trim($_POST['whatsapp'] ?? '');
    $profession = trim($_POST['profession'] ?? '');
    $company = trim($_POST['company'] ?? '');
    $linkedin_url = trim($_POST['linkedin_url'] ?? '');
    $biography = trim($_POST['biography'] ?? '');

    $continent_id = !empty($_POST['continent_id']) ? (int)$_POST['continent_id'] : null;
    $country_id = !empty($_POST['country_id']) ? (int)$_POST['country_id'] : null;
    $city_id = !empty($_POST['city_id']) ? (int)$_POST['city_id'] : null;
    $branch_id = !empty($_POST['branch_id']) ? (int)$_POST['branch_id'] : null;

    $stmt = $pdo->prepare("UPDATE user_profiles SET 
        first_name = ?, last_name = ?, display_name = ?, phone = ?, whatsapp = ?, 
        profession = ?, company = ?, linkedin_url = ?, biography = ?,
        continent_id = ?, country_id = ?, city_id = ?, branch_id = ?
        WHERE user_id = ?");
    $stmt->execute([
        $first_name, $last_name, $display_name, $phone, $whatsapp,
        $profession, $company, $linkedin_url, $biography,
        $continent_id, $country_id, $city_id, $branch_id, $currentUserId
    ]);

    logAudit($pdo, $currentUserId, 'profile_update', "Mise à jour des informations de profil");
    echo json_encode(['success' => true]);
    exit;
}

// --- MÉTHODES DE GESTION DE LA PHOTO DE PROFIL ---

if ($action === 'upload_avatar') {
    if (isset($_FILES['avatar_file']) && $_FILES['avatar_file']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['avatar_file']['tmp_name'];
        $fileName = 'avatar_' . $currentUserId . '_' . time() . '.jpg';
        $destPath = 'uploads/' . $fileName;

        if (!is_dir('uploads')) {
            mkdir('uploads', 0755, true);
        }

        if (move_uploaded_file($fileTmpPath, $destPath)) {
            $stmt = $pdo->prepare("UPDATE user_profiles SET avatar_url = ? WHERE user_id = ?");
            $stmt->execute([$destPath, $currentUserId]);
            logAudit($pdo, $currentUserId, 'avatar_uploaded', "Mise à jour de la photo de profil");
            echo json_encode(['success' => true, 'avatar_url' => $destPath]);
        } else {
            echo json_encode(['success' => false, 'message' => "Erreur lors du déplacement de l'image."]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Fichier incorrect ou manquant.']);
    }
    exit;
}

if ($action === 'delete_avatar') {
    $stmt = $pdo->prepare("UPDATE user_profiles SET avatar_url = NULL WHERE user_id = ?");
    $stmt->execute([$currentUserId]);
    logAudit($pdo, $currentUserId, 'avatar_deleted', "Suppression de la photo de profil");
    echo json_encode(['success' => true]);
    exit;
}

// Réseau Social Interne (Feed)
if ($action === 'get_feed') {
    $stmt = $pdo->query("SELECT * FROM posts ORDER BY created_at DESC LIMIT 30");
    echo json_encode($stmt->fetchAll());
    exit;
}

if ($action === 'create_post') {
    $content = trim($_POST['content'] ?? '');
    if (!empty($content)) {
        $stmt = $pdo->prepare("INSERT INTO posts (user_id, author_name, content) VALUES (?, ?, ?)");
        $stmt->execute([$currentUserId, $_SESSION['user_name'], $content]);
        logAudit($pdo, $currentUserId, 'feed_post_create', 'Publication sur le feed social');
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Le contenu du message ne peut pas être vide.']);
    }
    exit;
}

// Salons publics
if ($action === 'get_channels') {
    echo json_encode($pdo->query("SELECT * FROM channels ORDER BY name ASC")->fetchAll());
    exit;
}

if ($action === 'get_channel_messages') {
    $channelId = (int)($_GET['channel_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM channel_messages WHERE channel_id = ? ORDER BY created_at DESC LIMIT 50");
    $stmt->execute([$channelId]);
    echo json_encode(array_reverse($stmt->fetchAll()));
    exit;
}

if ($action === 'send_channel_message') {
    $channelId = (int)($_POST['channel_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');
    if ($channelId > 0 && !empty($message)) {
        $stmt = $pdo->prepare("INSERT INTO channel_messages (channel_id, sender_id, sender_name, message) VALUES (?, ?, ?, ?)");
        $stmt->execute([$channelId, $currentUserId, $_SESSION['user_name'], $message]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }
    exit;
}

// --- GESTION DES GROUPES PRIVÉS DE LA COMMUNAUTÉ ---
if ($action === 'get_groups') {
    $stmt = $pdo->prepare("
        SELECT g.* FROM community_groups g 
        JOIN community_group_members gm ON g.id = gm.group_id 
        WHERE gm.user_id = ? ORDER BY g.name ASC
    ");
    $stmt->execute([$currentUserId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

if ($action === 'create_group') {
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if (!empty($name)) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO community_groups (name, description, creator_id) VALUES (?, ?, ?)");
            $stmt->execute([$name, $desc, $currentUserId]);
            $groupId = $pdo->lastInsertId();

            $stmtMember = $pdo->prepare("INSERT INTO community_group_members (group_id, user_id) VALUES (?, ?)");
            $stmtMember->execute([$groupId, $currentUserId]);

            $pdo->commit();
            logAudit($pdo, $currentUserId, 'create_group', "Création du groupe de discussion : $name");
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Le nom du groupe est obligatoire.']);
    }
    exit;
}

if ($action === 'add_group_member') {
    $groupId = (int)($_POST['group_id'] ?? 0);
    $userId = (int)($_POST['user_id'] ?? 0);

    if ($groupId > 0 && $userId > 0) {
        try {
            $stmt = $pdo->prepare("INSERT INTO community_group_members (group_id, user_id) VALUES (?, ?)");
            $stmt->execute([$groupId, $userId]);
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Ce membre appartient déjà à ce groupe.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Données invalides.']);
    }
    exit;
}

if ($action === 'get_group_messages') {
    $groupId = (int)($_GET['group_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM community_group_messages WHERE group_id = ? ORDER BY created_at DESC LIMIT 50");
    $stmt->execute([$groupId]);
    echo json_encode(array_reverse($stmt->fetchAll()));
    exit;
}

if ($action === 'send_group_message') {
    $groupId = (int)($_POST['group_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');

    if ($groupId > 0 && !empty($message)) {
        $stmt = $pdo->prepare("INSERT INTO community_group_messages (group_id, sender_id, sender_name, message) VALUES (?, ?, ?, ?)");
        $stmt->execute([$groupId, $currentUserId, $_SESSION['user_name'], $message]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }
    exit;
}

// Messagerie Directe (Privée)
if ($action === 'get_direct_messages') {
    $partnerId = (int)($_GET['partner_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM direct_messages WHERE 
        (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?) 
        ORDER BY created_at DESC LIMIT 50");
    $stmt->execute([$currentUserId, $partnerId, $partnerId, $currentUserId]);
    echo json_encode(array_reverse($stmt->fetchAll()));
    exit;
}

if ($action === 'send_direct_message') {
    $receiverId = (int)($_POST['receiver_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');
    if ($receiverId > 0 && !empty($message)) {
        $stmt = $pdo->prepare("INSERT INTO direct_messages (sender_id, receiver_id, sender_name, message) VALUES (?, ?, ?, ?)");
        $stmt->execute([$currentUserId, $receiverId, $_SESSION['user_name'], $message]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }
    exit;
}

// --- PERSISTANCE DES STORIES ---

if ($action === 'get_db_stories') {
    $stmt = $pdo->prepare("
        SELECT s.*, u.fullname as author, p.avatar_url as avatar 
        FROM db_stories s 
        JOIN users u ON s.user_id = u.id 
        JOIN user_profiles p ON u.id = p.user_id 
        WHERE s.created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
        ORDER BY s.created_at DESC
    ");
    $stmt->execute();
    echo json_encode($stmt->fetchAll());
    exit;
}

if ($action === 'publish_story') {
    $content = trim($_POST['content'] ?? '');
    if (!empty($content)) {
        $stmt = $pdo->prepare("INSERT INTO db_stories (user_id, content) VALUES (?, ?)");
        $stmt->execute([$currentUserId, $content]);
        logAudit($pdo, $currentUserId, 'publish_story', "Publication d'un nouveau statut");
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Le statut ne peut être vide.']);
    }
    exit;
}

// --- PERSISTANCE DES PRÉFÉRENCES DE DISCUSSION ---

if ($action === 'get_chat_preferences') {
    $stmt = $pdo->prepare("SELECT * FROM chat_preferences WHERE user_id = ?");
    $stmt->execute([$currentUserId]);
    $prefs = $stmt->fetch();
    if (!$prefs) {
        $stmtInsert = $pdo->prepare("INSERT INTO chat_preferences (user_id) VALUES (?)");
        $stmtInsert->execute([$currentUserId]);
        $prefs = ['read_receipts' => 1, 'wallpaper' => 'bg-emerald-50 dark:bg-slate-900'];
    }
    echo json_encode($prefs);
    exit;
}

if ($action === 'update_chat_preferences') {
    $read_receipts = isset($_POST['read_receipts']) ? (int)$_POST['read_receipts'] : 1;
    $wallpaper = trim($_POST['wallpaper'] ?? 'bg-emerald-50 dark:bg-slate-900');

    $stmt = $pdo->prepare("UPDATE chat_preferences SET read_receipts = ?, wallpaper = ? WHERE user_id = ?");
    $stmt->execute([$read_receipts, $wallpaper, $currentUserId]);
    echo json_encode(['success' => true]);
    exit;
}

// --- ARCHIVAGE DES DISCUSSIONS ---

if ($action === 'get_archived_chats') {
    $stmt = $pdo->prepare("SELECT * FROM archived_chats WHERE user_id = ?");
    $stmt->execute([$currentUserId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

if ($action === 'toggle_archive_chat') {
    $chat_id = (int)$_POST['chat_id'];
    $chat_type = $_POST['chat_type'];

    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM archived_chats WHERE user_id = ? AND chat_id = ? AND chat_type = ?");
    $stmtCheck->execute([$currentUserId, $chat_id, $chat_type]);
    
    if ($stmtCheck->fetchColumn() > 0) {
        $stmt = $pdo->prepare("DELETE FROM archived_chats WHERE user_id = ? AND chat_id = ? AND chat_type = ?");
        $stmt->execute([$currentUserId, $chat_id, $chat_type]);
        $status = 'unarchived';
    } else {
        $stmt = $pdo->prepare("INSERT INTO archived_chats (user_id, chat_id, chat_type) VALUES (?, ?, ?)");
        $stmt->execute([$currentUserId, $chat_id, $chat_type]);
        $status = 'archived';
    }
    echo json_encode(['success' => true, 'status' => $status]);
    exit;
}

// --- EXPORT GLOBAL DE TOUTES LES DONNÉES (JSON) ---

if ($action === 'export_user_data') {
    $stmtProfile = $pdo->prepare("SELECT * FROM user_profiles WHERE user_id = ?");
    $stmtProfile->execute([$currentUserId]);
    $profile = $stmtProfile->fetch();

    $stmtPayments = $pdo->prepare("SELECT * FROM payments WHERE user_id = ?");
    $stmtPayments->execute([$currentUserId]);
    $payments = $stmtPayments->fetchAll();

    $stmtMessages = $pdo->prepare("SELECT * FROM direct_messages WHERE sender_id = ? OR receiver_id = ?");
    $stmtMessages->execute([$currentUserId, $currentUserId]);
    $messages = $stmtMessages->fetchAll();

    $exportData = [
        'user_id' => $currentUserId,
        'profile' => $profile,
        'payments' => $payments,
        'exported_messages' => $messages,
        'export_date' => date('Y-m-d H:i:s')
    ];

    logAudit($pdo, $currentUserId, 'data_exported', "Export complet de l'archive utilisateur");

    header('Content-Disposition: attachment; filename="g10-export-user-' . $currentUserId . '.json"');
    header('Content-Type: application/json');
    echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// Annuaire
if ($action === 'get_members') {
    $stmt = $pdo->prepare("
        SELECT u.id, u.fullname, u.verification_level, p.profession, p.company, p.avatar_url, c.name as city_name, co.name as country_name 
        FROM users u 
        LEFT JOIN user_profiles p ON u.id = p.user_id 
        LEFT JOIN cities c ON p.city_id = c.id
        LEFT JOIN countries co ON p.country_id = co.id
        WHERE u.status = 'approved' AND u.id != ? 
        ORDER BY u.fullname ASC
    ");
    $stmt->execute([$currentUserId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// Réunions et Événements
if ($action === 'get_meetings') {
    echo json_encode($pdo->query("SELECT * FROM meetings ORDER BY date_time ASC")->fetchAll());
    exit;
}

if ($action === 'get_events') {
    echo json_encode($pdo->query("SELECT * FROM events ORDER BY date_time ASC")->fetchAll());
    exit;
}

// Annonces Officielles Épinglées
if ($action === 'get_announcements') {
    echo json_encode($pdo->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 5")->fetchAll());
    exit;
}

// Gestion de la Documentothèque (GED)
if ($action === 'get_documents') {
    echo json_encode($pdo->query("SELECT d.*, u.fullname as author FROM documents d JOIN users u ON d.uploaded_by = u.id ORDER BY d.uploaded_at DESC")->fetchAll());
    exit;
}

// --- MODULE 1 : SONDAGES & VOTES ---

if ($action === 'get_polls') {
    $polls = $pdo->query("SELECT * FROM polls ORDER BY created_at DESC")->fetchAll();
    foreach ($polls as &$poll) {
        $stmtOpt = $pdo->prepare("SELECT id, option_text, (SELECT COUNT(*) FROM poll_votes WHERE option_id = poll_options.id) as votes_count FROM poll_options WHERE poll_id = ?");
        $stmtOpt->execute([$poll['id']]);
        $poll['options'] = $stmtOpt->fetchAll();

        $stmtHasVoted = $pdo->prepare("SELECT option_id FROM poll_votes WHERE poll_id = ? AND user_id = ?");
        $stmtHasVoted->execute([$poll['id'], $currentUserId]);
        $poll['voted_option'] = $stmtHasVoted->fetchColumn();
    }
    echo json_encode($polls);
    exit;
}

if ($action === 'submit_vote') {
    $pollId = (int)($_POST['poll_id'] ?? 0);
    $optionId = (int)($_POST['option_id'] ?? 0);

    if ($pollId > 0 && $optionId > 0) {
        try {
            $stmt = $pdo->prepare("INSERT INTO poll_votes (poll_id, user_id, option_id) VALUES (?, ?, ?)");
            $stmt->execute([$pollId, $currentUserId, $optionId]);
            logAudit($pdo, $currentUserId, 'vote_submitted', "Vote au sondage #$pollId");
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Vous avez déjà voté à ce scrutin ou option invalide.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Données de vote invalides.']);
    }
    exit;
}

// --- MODULE 2 : ACADÉMIE DE FORMATION ---

if ($action === 'get_courses') {
    $courses = $pdo->query("SELECT * FROM courses ORDER BY id ASC")->fetchAll();
    foreach ($courses as &$course) {
        $stmtCert = $pdo->prepare("SELECT COUNT(*) FROM certificates WHERE course_id = ? AND user_id = ?");
        $stmtCert->execute([$course['id'], $currentUserId]);
        $course['completed'] = ((int)$stmtCert->fetchColumn() > 0);
    }
    echo json_encode($courses);
    exit;
}

if ($action === 'get_course_details') {
    $courseId = (int)($_GET['course_id'] ?? 0);
    $stmtLessons = $pdo->prepare("SELECT * FROM lessons WHERE course_id = ? ORDER BY id ASC");
    $stmtLessons->execute([$courseId]);
    $stmtQuiz = $pdo->prepare("SELECT id, question, option_a, option_b, option_c FROM quizzes WHERE course_id = ? ORDER BY id ASC");
    $stmtQuiz->execute([$courseId]);

    echo json_encode([
        'lessons' => $stmtLessons->fetchAll(),
        'quizzes' => $stmtQuiz->fetchAll()
    ]);
    exit;
}

if ($action === 'submit_quiz') {
    $courseId = (int)($_POST['course_id'] ?? 0);
    $answers = $_POST['answers'] ?? [];
    
    $stmtQuiz = $pdo->prepare("SELECT id, correct_option FROM quizzes WHERE course_id = ?");
    $stmtQuiz->execute([$courseId]);
    $quizzes = $stmtQuiz->fetchAll();

    $score = 0;
    $total = count($quizzes);

    foreach ($quizzes as $q) {
        if (isset($answers[$q['id']]) && strtoupper($answers[$q['id']]) === strtoupper($q['correct_option'])) {
            $score++;
        }
    }

    $passed = ($total > 0 && ($score / $total) >= 0.75);
    if ($passed) {
        try {
            $certCode = "G10-CERT-" . strtoupper(bin2hex(random_bytes(4)));
            $stmtCert = $pdo->prepare("INSERT INTO certificates (user_id, course_id, certificate_code) VALUES (?, ?, ?)");
            $stmtCert->execute([$currentUserId, $courseId, $certCode]);
            logAudit($pdo, $currentUserId, 'course_certified', "Certification validée pour le cours #$courseId");
        } catch (PDOException $e) {
            // Déjà généré
        }
    }

    echo json_encode(['success' => true, 'score' => $score, 'total' => $total, 'passed' => $passed]);
    exit;
}

if ($action === 'get_certificates') {
    $stmt = $pdo->prepare("SELECT c.*, co.title as course_title FROM certificates c JOIN courses co ON c.course_id = co.id WHERE c.user_id = ? ORDER BY c.issued_at DESC");
    $stmt->execute([$currentUserId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// --- MODULE 3 : FACTURATION AUTOMATISÉE ---

if ($action === 'get_invoices') {
    $stmt = $pdo->prepare("SELECT * FROM invoices WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$currentUserId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// --- MODULE 4 : CENTRE DE TICKET SUPPORT ---

if ($action === 'get_tickets') {
    $stmt = $pdo->prepare("SELECT * FROM tickets WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$currentUserId]);
    $tickets = $stmt->fetchAll();
    foreach ($tickets as &$ticket) {
        $stmtMsg = $pdo->prepare("SELECT tm.*, u.fullname as sender_name FROM ticket_messages tm JOIN users u ON tm.sender_id = u.id WHERE tm.ticket_id = ? ORDER BY tm.created_at ASC");
        $stmtMsg->execute([$ticket['id']]);
        $ticket['messages'] = $stmtMsg->fetchAll();
    }
    echo json_encode($tickets);
    exit;
}

if ($action === 'create_ticket') {
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!empty($subject) && !empty($message)) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO tickets (user_id, subject, status) VALUES (?, ?, 'open')");
            $stmt->execute([$currentUserId, $subject]);
            $ticketId = $pdo->lastInsertId();

            $stmtMsg = $pdo->prepare("INSERT INTO ticket_messages (ticket_id, sender_id, message) VALUES (?, ?, ?)");
            $stmtMsg->execute([$ticketId, $currentUserId, $message]);

            $pdo->commit();
            logAudit($pdo, $currentUserId, 'ticket_created', "Création du ticket d'assistance #$ticketId");
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Erreur lors de la création du ticket.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Champs requis manquants.']);
    }
    exit;
}

if ($action === 'reply_ticket') {
    $ticketId = (int)$_POST['ticket_id'];
    $message = trim($_POST['message'] ?? '');

    if ($ticketId > 0 && !empty($message)) {
        $stmt = $pdo->prepare("INSERT INTO ticket_messages (ticket_id, sender_id, message) VALUES (?, ?, ?)");
        $stmt->execute([$ticketId, $currentUserId, $message]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Champs requis manquants.']);
    }
    exit;
}
?>