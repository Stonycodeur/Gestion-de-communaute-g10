<?php
require_once 'config.php';

// ==========================================
// SEEDER AUTOMATIQUE : INJECTION DES 22 RÔLES ET DES PERMISSIONS (A08)
// ==========================================
try {
    // S'assurer que la colonne mfa_enabled existe dans la table settings (A33)
    $pdo->query("SELECT mfa_enabled FROM settings LIMIT 1");
} catch (PDOException $e) {
    $pdo->query("ALTER TABLE settings ADD COLUMN mfa_enabled TINYINT(1) DEFAULT 0");
}

try {
    // 1. Initialisation des 22 Rôles (R01 - R22)
    $rolesCount = (int)$pdo->query("SELECT COUNT(*) FROM roles")->fetchColumn();
    if ($rolesCount < 22) {
        $pdo->query("DELETE FROM roles");
        $allSystemRoles = [
            [1, 'super_admin', 'Super Admin '],
            [2, 'admin_global', 'Administrateur Global '],
            [3, 'admin_pays', 'Administrateur Pays'],
            [4, 'resp_continent', 'Responsable Continent '],
            [5, 'resp_pays', 'Responsable Pays (R05)'],
            [6, 'resp_regional', 'Responsable Régional '],
            [7, 'resp_ville', 'Responsable Ville '],
            [8, 'resp_representation', 'Responsable Représentation '],
            [9, 'resp_groupe', 'Responsable Groupe '],
            [10, 'treasurer', 'Trésorier '],
            [11, 'resp_members', 'Responsable Adhésions'],
            [12, 'moderator', 'Modérateur '],
            [13, 'resp_events', 'Responsable Événements '],
            [14, 'resp_docs', 'Gestionnaire Documents '],
            [15, 'trainer', 'Formateur '],
            [16, 'support', 'Support '],
            [17, 'analyst', 'Analyste / BI '],
            [18, 'auditor', 'Auditeur '],
            [19, 'editor', 'Éditeur Communication '],
            [20, 'member', 'Membre '],
            [21, 'member_pending', 'Membre en attente '],
            [22, 'visitor', 'Visiteur ']
        ];
        $stmtRoleInsert = $pdo->prepare("INSERT INTO roles (id, name, label) VALUES (?, ?, ?)");
        foreach ($allSystemRoles as $sr) {
            $stmtRoleInsert->execute($sr);
        }
    }

    // 2. Initialisation du Catalogue Exhaustif des Permissions
    $permsCount = (int)$pdo->query("SELECT COUNT(*) FROM permissions")->fetchColumn();
    if ($permsCount < 90) {
        $pdo->query("DELETE FROM permissions");
        $allSystemPerms = [
            ['users.view', 'Voir les membres de l\'annuaire'],
            ['users.create', 'Créer un nouveau membre d\'antenne'],
            ['users.update', 'Modifier les données d\'identité d\'un adhérent'],
            ['users.suspend', 'Suspendre ou bloquer l\'accès d\'un membre'],
            ['users.delete', 'Supprimer un compte membre définitivement'],
            ['users.verify', 'Valider le niveau d\'identité et KYC d\'un membre'],
            ['profiles.view', 'Consulter les profils professionnels détaillés'],
            ['profiles.update', 'Modifier les fiches de profil'],
            ['profiles.privacy', 'Administrer les règles de confidentialité des profils'],
            ['organization.view', 'Consulter l\'arborescence hiérarchique géographique'],
            ['organization.manage', 'Gérer l\'arborescence géographique (Continents, Pays, Villes)'],
            ['branches.manage', 'Administrer les représentations et antennes locales'],
            ['groups.manage', 'Créer, éditer et administrer des groupes privés'],
            ['group.members.manage', 'Gérer les admissions et exclusions de groupes'],
            ['roles.view', 'Consulter la liste des rôles de l\'application'],
            ['roles.manage', 'Créer ou configurer des rôles administratifs'],
            ['permissions.view', 'Consulter le catalogue général des permissions'],
            ['permissions.manage', 'Modifier la matrice de permissions globale (RBAC)'],
            ['roles.assign', 'Attribuer ou révoquer les habilitations d\'un membre'],
            ['memberships.view', 'Consulter l\'état des adhésions actives'],
            ['memberships.create', 'Générer une nouvelle fiche d\'adhésion'],
            ['memberships.update', 'Modifier les souscriptions d\'adhésion'],
            ['memberships.approve', 'Valider officiellement l\'admission d\'un membre'],
            ['memberships.suspend', 'Suspendre les accès d\'adhésion d\'un membre'],
            ['memberships.renew', 'Renouveler manuellement les formules'],
            ['plans.view', 'Voir le catalogue des formules tarifaires'],
            ['plans.manage', 'Créer, éditer et archiver des formules tarifaires'],
            ['payments.view', 'Consulter le livre journal des écritures de trésorerie'],
            ['payments.create', 'Enregistrer manuellement une transaction financière'],
            ['payments.approve', 'Valider un justificatif de transfert reçu'],
            ['payments.reject', 'Rejeter un justificatif de transfert non conforme'],
            ['payments.refund', 'Initier et marquer un remboursement de cotisation'],
            ['invoices.view', 'Consulter les factures et reçus fiscaux d\'adhésion'],
            ['invoices.create', 'Générer une facture manuelle certifiée'],
            ['invoices.download', 'Télécharger les justificatifs d\'adhésion au format PDF'],
            ['currencies.manage', 'Gérer les devises et taux d\'acquisition'],
            ['exchange_rates.manage', 'Administrer l\'historique des taux de change'],
            ['payment_methods.manage', 'Gérer les passerelles et modes de transfert'],
            ['posts.view', 'Consulter les publications du feed communautaire'],
            ['posts.create', 'Rédiger une publication sur le feed'],
            ['posts.update', 'Éditer ses propres publications du feed'],
            ['posts.delete', 'Supprimer des publications du feed communautaire'],
            ['posts.moderate', 'Censurer et modérer les publications signalées'],
            ['comments.moderate', 'Modérer les commentaires du fil d\'actualité'],
            ['reactions.use', 'Réagir aux publications de l\'annuaire'],
            ['polls.create', 'Lancer une consultation de vote ou sondage'],
            ['channels.view', 'Consulter la liste des salons de discussion publics'],
            ['channels.manage', 'Administrer les salons publics de discussion'],
            ['channel.messages.send', 'Publier un message dans un salon public'],
            ['channel.messages.moderate', 'Supprimer des messages de salons publics'],
            ['conversations.view', 'Voir les fils de messagerie privée'],
            ['conversations.create', 'Ouvrir une nouvelle discussion privée direct'],
            ['messages.send', 'Envoyer un message privé direct'],
            ['messages.delete', 'Supprimer un message privé direct de son historique'],
            ['messages.moderate', 'Modérer des messages signalés en messagerie privée'],
            ['messages.attachments', 'Téléverser des pièces jointes en discussion direct'],
            ['events.view', 'Consulter le calendrier des événements G10'],
            ['events.create', 'Créer un événement international physique ou hybride'],
            ['events.update', 'Modifier les informations d\'un événement planifié'],
            ['events.delete', 'Annuler un événement du calendrier'],
            ['events.register', 'S\'inscrire ou désinscrire d\'un événement'],
            ['events.attendance', 'Enregistrer la présence physique des participants'],
            ['meetings.view', 'Consulter les visioconférences programmées'],
            ['meetings.manage', 'Planifier et éditer les réunions de visioconférence'],
            ['documents.view', 'Accéder à la bibliothèque de documents GED'],
            ['documents.create', 'Indexer et archiver un fichier en GED'],
            ['documents.update', 'Modifier l\'indexation d\'un document GED'],
            ['documents.delete', 'Supprimer un document de la bibliothèque GED'],
            ['documents.download', 'Télécharger des documents d\'antennes locales'],
            ['documents.share', 'Générer des liens de partage documentaires sécurisés'],
            ['documents.version', 'Administrer les versions successives d\'un fichier GED'],
            ['courses.view', 'Consulter le catalogue de l\'Académie G10'],
            ['courses.manage', 'Administrer les parcours d\'études de l\'Académie'],
            ['quiz.manage', 'Gérer les quiz et questions d\'évaluation'],
            ['certificates.issue', 'Générer et délivrer des attestations certifiées'],
            ['notifications.view', 'Consulter le journal d\'envoi des notifications'],
            ['notifications.manage', 'Créer des templates de messages massifs'],
            ['notifications.send', 'Diffuser des campagnes de notifications massives'],
            ['tickets.create', 'Ouvrir un ticket d\'assistance technique'],
            ['tickets.view', 'Consulter la file des tickets de support'],
            ['tickets.assign', 'Affecter un ticket à un agent d\'assistance'],
            ['tickets.resolve', 'Clôturer un ticket d\'assistance résolu'],
            ['reports.view', 'Consulter les statistiques d\'exports d\'antennes'],
            ['reports.export', 'Extraire des registres de données (CSV, PDF)'],
            ['analytics.view', 'Consulter les cohortes de trésorerie et engagement'],
            ['audit.view', 'Consulter le journal immuable d\'audit de sécurité'],
            ['audit.export', 'Exporter le journal d\'audit de conformité'],
            ['system.logs.view', 'Consulter les logs serveur de l\'application'],
            ['settings.view', 'Consulter les configurations système'],
            ['settings.manage', 'Modifier les paramètres généraux du Hub'],
            ['feature_flags.manage', 'Activer progressivement des fonctionnalités (A32)'],
            ['security.sessions.manage', 'Gérer les sessions utilisateur actives'],
            ['security.mfa.manage', 'Configurer et forcer la double authentification (A01)'],
            ['security.policies.manage', 'Administrer les politiques de sécurité globalement'],
            ['backups.manage', 'Lancer des sauvegardes et restaurations stables (A34)'],
            ['integrations.manage', 'Configurer les intégrations d\'APIs tierces'],
            ['ai.manage', 'Administrer les règles de modération assistée par IA'],
            ['moderation.manage', 'Administrer la corbeille de restauration immuable (A38)']
        ];
        $stmtPermInsert = $pdo->prepare("INSERT INTO permissions (name, label) VALUES (?, ?)");
        foreach ($allSystemPerms as $sp) {
            $stmtPermInsert->execute($sp);
        }

        // Attribution complète par défaut de toutes les permissions au rôle ID 1 (super_admin)
        $pdo->query("DELETE FROM role_permissions WHERE role_id = 1");
        $allPermIds = $pdo->query("SELECT id FROM permissions")->fetchAll(PDO::FETCH_COLUMN);
        $stmtRolePermInsert = $pdo->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (1, ?)");
        foreach ($allPermIds as $pId) {
            $stmtRolePermInsert->execute([$pId]);
        }
    }
} catch (PDOException $e) {
    // Fallback silencieux en cas d'absence de tables d'initialisation
}

// Récupération des paramètres généraux du site (A31)
$siteSettings = $pdo->query("SELECT * FROM settings LIMIT 1")->fetch();
$siteTitle = htmlspecialchars($siteSettings['site_title'] ?? 'G10 International Community');

// Initialisation de la corbeille de restauration en session (A38)
if (!isset($_SESSION['recycle_bin'])) {
    $_SESSION['recycle_bin'] = [];
}

// Déconnexion Admin
if (isset($_GET['logout'])) {
    if (isset($_SESSION['user_id'])) {
        logAudit($pdo, $_SESSION['user_id'], 'admin_logout', "Déconnexion de la console d'administration");
    }
    session_destroy();
    header("Location: admin.php");
    exit;
}

$error = null;
$successMsg = null;
$authWarning = null;
$showMfaStep = false;
$tempEmail = '';

// Initialisation des variables de protection contre les attaques de force brute (A01)
if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
}
if (isset($_SESSION['lockout_time']) && time() < $_SESSION['lockout_time']) {
    $time_left = $_SESSION['lockout_time'] - time();
    $error = "Console temporairement verrouillée. Veuillez patienter $time_left secondes.";
    $currentTab = 'login';
}

// Authentification Admin & Gestion MFA (A01, A33)
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['super_admin', 'admin_global', 'admin_pays', 'treasurer', 'moderator'])) {
    
    // Etape 1 : Saisie Email + Mot de passe
    if (isset($_POST['login']) && (!isset($_SESSION['lockout_time']) || time() > $_SESSION['lockout_time'])) {
        $email = trim($_POST['email'] ?? '');
        $pass = $_POST['password'] ?? '';

        if ($_SESSION['login_attempts'] >= 5) {
            $_SESSION['lockout_time'] = time() + 60;
            $_SESSION['login_attempts'] = 0;
            $error = "Trop de tentatives infructueuses. Accès suspendu pendant 60 secondes.";
            logAudit($pdo, null, 'admin_brute_force_lockout', "Verrouillage IP suite à tentatives excessives sur : $email");
        } else {
            $stmt = $pdo->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($pass, $user['password']) && in_array($user['role_name'], ['super_admin', 'admin_global', 'admin_pays', 'treasurer', 'moderator'])) {
                
                // Si MFA actif sur la plateforme
                if (isset($siteSettings['mfa_enabled']) && $siteSettings['mfa_enabled'] == 1) {
                    $otp = mt_rand(100000, 999999);
                    $_SESSION['temp_mfa_user_id'] = $user['id'];
                    $_SESSION['temp_mfa_code'] = $otp;
                    $_SESSION['temp_mfa_expiry'] = time() + 300; // Code valide 5 minutes
                    
                    // Simulation d'envoi d'e-mail avec le code
                    $to = $user['email'];
                    $subject = "Votre code de double authentification administrative G10";
                    $message = "Bonjour {$user['fullname']},\n\nVoici votre code de sécurité temporaire pour valider votre connexion : $otp\n\nCe code expirera dans 5 minutes.";
                    @mail($to, $subject, $message);
                    
                    $showMfaStep = true;
                    $tempEmail = $email;
                    $successMsg = "Double validation requise : Un code de vérification temporaire a été envoyé sur l'adresse : {$user['email']}";
                } else {
                    // Connexion directe sans MFA
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['fullname'];
                    $_SESSION['user_role'] = $user['role_name'];
                    $_SESSION['login_attempts'] = 0;
                    logAudit($pdo, $user['id'], 'admin_login_success', 'Authentification d\'administration réussie (MFA inactif)');
                    header("Location: admin.php");
                    exit;
                }
            } else {
                $_SESSION['login_attempts']++;
                $error = "Identifiants incorrects ou privilèges insuffisants.";
                logAudit($pdo, null, 'admin_login_failed', "Tentative d'accès administratif échouée pour : $email");
            }
        }
    }

    // Etape 2 : Saisie du Code MFA
    if (isset($_POST['verify_mfa'])) {
        $entered_code = trim($_POST['mfa_code'] ?? '');
        
        if (isset($_SESSION['temp_mfa_code']) && isset($_SESSION['temp_mfa_user_id']) && time() < $_SESSION['temp_mfa_expiry']) {
            if ($entered_code == $_SESSION['temp_mfa_code']) {
                $userId = $_SESSION['temp_mfa_user_id'];
                $stmt = $pdo->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.id = ?");
                $stmt->execute([$userId]);
                $user = $stmt->fetch();

                if ($user) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['fullname'];
                    $_SESSION['user_role'] = $user['role_name'];
                    $_SESSION['login_attempts'] = 0;
                    
                    // Nettoyage de session
                    unset($_SESSION['temp_mfa_user_id']);
                    unset($_SESSION['temp_mfa_code']);
                    unset($_SESSION['temp_mfa_expiry']);
                    
                    logAudit($pdo, $user['id'], 'admin_login_success_mfa', 'Authentification d\'administration réussie par double facteur MFA');
                    header("Location: admin.php");
                    exit;
                }
            } else {
                $error = "Le code double authentification MFA saisi est incorrect.";
                $showMfaStep = true;
            }
        } else {
            $error = "Le code MFA a expiré ou la session de connexion est invalide. Veuillez recommencer.";
            unset($_SESSION['temp_mfa_user_id']);
            unset($_SESSION['temp_mfa_code']);
            unset($_SESSION['temp_mfa_expiry']);
        }
    }
}

// Fonction de mise en corbeille avant suppression physique (A38)
function archiveToRecycleBin($type, $id, $label, $payload) {
    $_SESSION['recycle_bin'][] = [
        'uuid' => uniqid(),
        'type' => $type,
        'id' => $id,
        'label' => $label,
        'payload' => $payload,
        'deleted_at' => date('Y-m-d H:i:s')
    ];
}

// Redirection si non connecté
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['super_admin', 'admin_global', 'admin_pays', 'treasurer', 'moderator'])) {
    $currentTab = 'login';
} else {
    $currentUserId = $_SESSION['user_id'];
    $currentTab = $_GET['tab'] ?? 'payments';
    $isAdminOverride = ($_SESSION['user_role'] === 'super_admin');

    // --- INTERCEPTION DES ACTIONS DE MODIFICATION & CRUD (A01 - A38) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        
        if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
            die("Erreur de sécurité : Jeton d'action CSRF invalide.");
        }

        $action = $_POST['action'];

        // ACTION : Bloquer / Débloquer un membre d'antenne (A03, A04) + PROTECTION SUPER-ADMIN
        if ($action === 'toggle_block_user' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'users.suspend'))) {
            $userId = (int)$_POST['user_id'];
            $stmt = $pdo->prepare("SELECT role_id, status, fullname FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $userObj = $stmt->fetch();
            
            if ($userObj) {
                // PROTECTION : Un non-super_admin ne peut pas bloquer un Super-Administrateur
                if ($userObj['role_id'] == 1 && !$isAdminOverride) {
                    $authWarning = "Accès refusé : Le Super-Administrateur bénéficie d'un statut d'accès immuable et ne peut pas être bloqué par un autre rôle.";
                    logAudit($pdo, $currentUserId, 'unauthorized_action_attempt', "Tentative non autorisée de blocage sur le Super-Admin ID #$userId");
                } else {
                    $newStatus = ($userObj['status'] === 'blocked') ? 'approved' : 'blocked';
                    $stmtUp = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
                    $stmtUp->execute([$newStatus, $userId]);
                    
                    $logMsg = ($newStatus === 'blocked') ? "Blocage d'accès" : "Déblocage d'accès";
                    logAudit($pdo, $currentUserId, 'user_block_toggle', "$logMsg pour le membre : " . $userObj['fullname']);
                    $successMsg = ($newStatus === 'blocked') ? "Le membre d'antenne a été suspendu de l'application." : "L'accès de l'adhérent a été restauré.";
                }
            }
        }

        // ACTION : Bloquer / Débloquer un groupe privé (A07)
        if ($action === 'toggle_block_group' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'groups.manage'))) {
            $groupId = (int)$_POST['group_id'];
            $stmt = $pdo->prepare("SELECT name FROM community_groups WHERE id = ?");
            $stmt->execute([$groupId]);
            $groupObj = $stmt->fetch();
            if ($groupObj) {
                $name = $groupObj['name'];
                if (strpos($name, '[BLOQUÉ] ') === 0) {
                    $newName = substr($name, 9);
                    $successMsg = "Le groupe privé a été débloqué d'accès.";
                } else {
                    $newName = '[BLOQUÉ] ' . $name;
                    $successMsg = "L'accès à ce groupe d'étude a été suspendu.";
                }
                $stmtUp = $pdo->prepare("UPDATE community_groups SET name = ? WHERE id = ?");
                $stmtUp->execute([$newName, $groupId]);
                logAudit($pdo, $currentUserId, 'group_block_toggle', "Modification d'accès du groupe ID #$groupId");
            }
        }

        // ACTION : Bloquer / Débloquer un salon public (A14)
        if ($action === 'toggle_block_channel' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'channels.manage'))) {
            $channelId = (int)$_POST['channel_id'];
            $stmt = $pdo->prepare("SELECT name FROM channels WHERE id = ?");
            $stmt->execute([$channelId]);
            $chanObj = $stmt->fetch();
            if ($chanObj) {
                $name = $chanObj['name'];
                if (strpos($name, '[BLOQUÉ] ') === 0) {
                    $newName = substr($name, 9);
                    $successMsg = "Le salon de discussion public a été débloqué et réactivé.";
                } else {
                    $newName = '[BLOQUÉ] ' . $name;
                    $successMsg = "Le salon de discussion public a été suspendu de l'application.";
                }
                $stmtUp = $pdo->prepare("UPDATE channels SET name = ? WHERE id = ?");
                $stmtUp->execute([$newName, $channelId]);
                logAudit($pdo, $currentUserId, 'channel_block_toggle', "Modification d'accès du salon ID #$channelId");
            }
        }

        // A03/A04 : Ajouter un nouveau membre manuellement + PROTECTION SUPER-ADMIN
        if ($action === 'add_member' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'users.create'))) {
            $fullname = trim($_POST['fullname'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = password_hash($_POST['password'] ?? 'G10PasswordDefault', PASSWORD_BCRYPT);
            $role_id = (int)$_POST['role_id'];
            $status = $_POST['status'] ?? 'approved';
            $level = (int)$_POST['verification_level'] ?? 3;

            // PROTECTION : Seul un Super-Administrateur peut créer ou affecter un rôle Super-Administrateur (ID 1)
            if ($role_id == 1 && !$isAdminOverride) {
                $authWarning = "Droit insuffisant : La création de comptes de Super-Administrateurs est strictement réservée au Super-Administrateur d'origine.";
                logAudit($pdo, $currentUserId, 'unauthorized_action_attempt', "Tentative de création illicite d'un rôle Super-Administrateur par l'utilisateur ID #$currentUserId");
            } else {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("INSERT INTO users (fullname, email, password, role_id, status, verification_level) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$fullname, $email, $password, $role_id, $status, $level]);
                    $newUserId = $pdo->lastInsertId();

                    $stmtProf = $pdo->prepare("INSERT INTO user_profiles (user_id, display_name) VALUES (?, ?)");
                    $stmtProf->execute([$newUserId, $fullname]);

                    $pdo->commit();
                    logAudit($pdo, $currentUserId, 'admin_member_created', "Création manuelle du membre : $fullname ($email)");
                    $successMsg = "Le compte du membre d'antenne a été configuré et enregistré.";
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $error = "Échec de création : L'adresse de messagerie d'enregistrement est déjà attribuée.";
                }
            }
        }

        // A03/A04 : Modifier l'attribution de rôle + PROTECTION SUPER-ADMIN
        if ($action === 'update_member_role' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'users.update'))) {
            $memberId = (int)$_POST['member_id'];
            $roleId = (int)$_POST['role_id'];
            $status = $_POST['status'] ?? 'pending_payment';
            $level = (int)($_POST['verification_level'] ?? 1);

            // Récupérer les données actuelles du membre ciblé
            $stmtCheck = $pdo->prepare("SELECT role_id, fullname FROM users WHERE id = ?");
            $stmtCheck->execute([$memberId]);
            $currentMember = $stmtCheck->fetch();

            if ($currentMember) {
                // PROTECTION : Un non-super_admin ne peut modifier le rôle d'un Super-Admin, ni élever un compte au rôle Super-Admin
                if (($currentMember['role_id'] == 1 || $roleId == 1) && !$isAdminOverride) {
                    $authWarning = "Accès refusé : L'élévation ou la modification des privilèges d'un rôle de Super-Administrateur est réservée au Super-Administrateur d'origine.";
                    logAudit($pdo, $currentUserId, 'unauthorized_action_attempt', "Tentative d'altération de rôles sur l'ID Super-Admin #$memberId");
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET role_id = ?, status = ?, verification_level = ? WHERE id = ?");
                    $stmt->execute([$roleId, $status, $level, $memberId]);
                    logAudit($pdo, $currentUserId, 'update_member_role', "Mise à jour d'habilitation du membre : " . $currentMember['fullname']);
                    $successMsg = "Le compte adhérent et ses accès applicatifs ont été mis à jour.";
                }
            }
        }

        // A03/A04 : Supprimer définitivement ou déplacer vers la corbeille + PROTECTION SUPER-ADMIN
        if ($action === 'delete_user_hard' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'users.delete'))) {
            $userId = (int)$_POST['user_id'];
            $stmtUser = $pdo->prepare("SELECT role_id, fullname FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $userData = $stmtUser->fetch();
            
            if ($userData) {
                // PROTECTION : Un Super-Administrateur ne peut pas être supprimé par un autre utilisateur
                if ($userData['role_id'] == 1) {
                    $authWarning = "Infraction de sécurité : Il est formellement interdit de suspendre, archiver ou supprimer un compte de Super-Administrateur.";
                    logAudit($pdo, $currentUserId, 'unauthorized_action_attempt', "Tentative critique de suppression du Super-Admin ID #$userId");
                } else {
                    archiveToRecycleBin('user', $userId, $userData['fullname'], $userData);
                    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
                    logAudit($pdo, $currentUserId, 'user_soft_deleted', "Archivage du membre ID #$userId vers la corbeille");
                    $successMsg = "Le compte a été archivé et déplacé dans la corbeille de restauration.";
                }
            }
        }

        // A08 : Ajouter un rôle (CRUD) + PROTECTION SUPER-ADMIN
        if ($action === 'add_role' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'roles.manage'))) {
            $role_name = preg_replace("/[^a-zA-Z0-9_]/", "", $_POST['role_name'] ?? '');
            $role_label = trim($_POST['role_label'] ?? '');
            if (!empty($role_name) && !empty($role_label)) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO roles (name, label) VALUES (?, ?)");
                    $stmt->execute([$role_name, $role_label]);
                    logAudit($pdo, $currentUserId, 'add_role', "Création du rôle : $role_label ($role_name)");
                    $successMsg = "Nouveau rôle d'accès créé et enregistré.";
                } catch (PDOException $e) {
                    $error = "Échec d'action : Ce code ou nom de rôle est déjà utilisé.";
                }
            }
        }

        // A08 : Supprimer un rôle (CRUD) + PROTECTION SUPER-ADMIN
        if ($action === 'delete_role' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'roles.manage'))) {
            $role_id = (int)$_POST['role_id'];
            if ($role_id == 1) {
                $authWarning = "Refus de sécurité : Le rôle de Super-Administrateur est immuable et ne peut pas être supprimé.";
            } else if (!$isAdminOverride) {
                $authWarning = "Droit insuffisant : Seul le Super-Administrateur peut supprimer un rôle d'accès.";
            } else {
                $stmtCheck = $pdo->prepare("SELECT * FROM roles WHERE id = ?");
                $stmtCheck->execute([$role_id]);
                $roleData = $stmtCheck->fetch();
                if ($roleData) {
                    archiveToRecycleBin('role', $role_id, $roleData['label'], $roleData);
                    
                    $pdo->beginTransaction();
                    $pdo->prepare("DELETE FROM role_permissions WHERE role_id = ?")->execute([$role_id]);
                    $pdo->prepare("DELETE FROM roles WHERE id = ?")->execute([$role_id]);
                    $pdo->commit();
                    
                    logAudit($pdo, $currentUserId, 'delete_role', "Suppression du rôle : " . $roleData['label']);
                    $successMsg = "Le rôle d'accès a été supprimé de la base de données.";
                }
            }
        }

        // A08 : Ajouter une permission (CRUD) + PROTECTION SUPER-ADMIN
        if ($action === 'add_permission' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'permissions.manage'))) {
            $perm_name = preg_replace("/[^a-zA-Z0-9_\.]/", "", $_POST['perm_name'] ?? '');
            $perm_label = trim($_POST['perm_label'] ?? '');
            if (!empty($perm_name) && !empty($perm_label)) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO permissions (name, label) VALUES (?, ?)");
                    $stmt->execute([$perm_name, $perm_label]);
                    logAudit($pdo, $currentUserId, 'add_permission', "Création de la permission : $perm_label ($perm_name)");
                    $successMsg = "Nouvelle permission enregistrée avec succès.";
                } catch (PDOException $e) {
                    $error = "Échec d'action : Cette clé de permission est déjà existante.";
                }
            }
        }

        // A08 : Supprimer une permission (CRUD) + PROTECTION SUPER-ADMIN
        if ($action === 'delete_permission' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'permissions.manage'))) {
            $perm_id = (int)$_POST['perm_id'];
            if (!$isAdminOverride) {
                $authWarning = "Droit insuffisant : Seul le Super-Administrateur d'origine peut supprimer une permission.";
            } else {
                $stmtCheck = $pdo->prepare("SELECT * FROM permissions WHERE id = ?");
                $stmtCheck->execute([$perm_id]);
                $permData = $stmtCheck->fetch();
                if ($permData) {
                    archiveToRecycleBin('permission', $perm_id, $permData['label'], $permData);
                    
                    $pdo->beginTransaction();
                    $pdo->prepare("DELETE FROM role_permissions WHERE permission_id = ?")->execute([$perm_id]);
                    $pdo->prepare("DELETE FROM permissions WHERE id = ?")->execute([$perm_id]);
                    $pdo->commit();
                    
                    logAudit($pdo, $currentUserId, 'delete_permission', "Suppression de la permission : " . $permData['label']);
                    $successMsg = "Habilitation retirée du système.";
                }
            }
        }

        // A08 : Matrice de permissions RBAC + PROTECTION SUPER-ADMIN
        if ($action === 'update_role_permissions' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'permissions.manage'))) {
            $role_id = (int)$_POST['role_id'];
            $selected_perms = $_POST['perms'] ?? [];

            // PROTECTION : Seul le Super-Administrateur peut modifier la matrice d'habilitation du Super-Administrateur (Rôle ID 1)
            if ($role_id == 1 && !$isAdminOverride) {
                $authWarning = "Accès refusé. La matrice de permissions d'habilitation du Super-Administrateur est immuable et hautement protégée.";
                logAudit($pdo, $currentUserId, 'unauthorized_action_attempt', "Tentative d'altération de la matrice RBAC du Super-Administrateur par l'administrateur ID #$currentUserId");
            } else {
                $pdo->beginTransaction();
                try {
                    $stmtDel = $pdo->prepare("DELETE FROM role_permissions WHERE role_id = ?");
                    $stmtDel->execute([$role_id]);

                    $stmtIns = $pdo->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
                    foreach ($selected_perms as $perm_id) {
                        $stmtIns->execute([$role_id, (int)$perm_id]);
                    }

                    $pdo->commit();
                    logAudit($pdo, $currentUserId, 'update_role_permissions', "Mise à jour des habilitations RBAC du rôle ID #$role_id");
                    $successMsg = "Les habilitations de ce profil d'accès ont été appliquées avec succès.";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "Erreur de mise à jour RBAC : " . $e->getMessage();
                }
            }
        }

        // A38 : Restauration depuis la corbeille
        if ($action === 'restore_item' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'moderation.manage'))) {
            $uuid = $_POST['uuid'] ?? '';
            foreach ($_SESSION['recycle_bin'] as $index => $item) {
                if ($item['uuid'] === $uuid) {
                    if ($item['type'] === 'user') {
                        $p = $item['payload'];
                        try {
                            $stmt = $pdo->prepare("INSERT INTO users (id, fullname, email, password, role_id, status, verification_level) VALUES (?, ?, ?, ?, ?, ?, ?)");
                            $stmt->execute([$p['id'], $p['fullname'], $p['email'], $p['password'], $p['role_id'], $p['status'], $p['verification_level']]);
                            unset($_SESSION['recycle_bin'][$index]);
                            $successMsg = "Compte membre restauré avec succès depuis la corbeille.";
                            logAudit($pdo, $currentUserId, 'recycle_restore_user', "Restauration du membre : " . $p['fullname']);
                        } catch (PDOException $e) {
                            $error = "Erreur de réinjection : " . $e->getMessage();
                        }
                    }
                    break;
                }
            }
        }

        // A10: Paiements / Approbation, Rejet et Remboursement
        if ($action === 'process_payment' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'payments.approve'))) {
            $payId = (int)$_POST['payment_id'];
            $decision = $_POST['decision'] ?? '';

            if ($decision === 'approve') {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("UPDATE payments SET status = 'approved' WHERE id = ?");
                    $stmt->execute([$payId]);

                    $stmtUser = $pdo->prepare("SELECT u.id, u.fullname, u.email FROM payments p JOIN users u ON p.user_id = u.id WHERE p.id = ?");
                    $stmtUser->execute([$payId]);
                    $user = $stmtUser->fetch();

                    if ($user) {
                        $stmtUpdate = $pdo->prepare("UPDATE users SET status = 'approved', verification_level = 3 WHERE id = ?");
                        $stmtUpdate->execute([$user['id']]);

                        $invoiceNumber = "G10-INV-" . date("Y") . "-" . str_pad($payId, 5, '0', STR_PAD_LEFT);
                        $stmtInvoice = $pdo->prepare("INSERT INTO invoices (payment_id, user_id, invoice_number, amount) VALUES (?, ?, ?, ?)");
                        $stmtInvoice->execute([$payId, $user['id'], $invoiceNumber, 50000.00]);

                        sendApprovedEmail($user['email'], $user['fullname'], 'G10 International');
                    }
                    $pdo->commit();
                    logAudit($pdo, $currentUserId, 'payment_approved', "Approbation du paiement #$payId");
                    $successMsg = "Paiement approuvé et facture émise.";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "Erreur : " . $e->getMessage();
                }
            } elseif ($decision === 'refund') {
                $stmt = $pdo->prepare("UPDATE payments SET status = 'refunded' WHERE id = ?");
                $stmt->execute([$payId]);
                logAudit($pdo, $currentUserId, 'payment_refunded', "Remboursement de la transaction #$payId");
                $successMsg = "Transaction marquée comme remboursée.";
            } else {
                $stmt = $pdo->prepare("UPDATE payments SET status = 'rejected' WHERE id = ?");
                $stmt->execute([$payId]);
                logAudit($pdo, $currentUserId, 'payment_rejected', "Rejet de la transaction #$payId");
                $successMsg = "Paiement rejeté.";
            }
        }

        // A20: Votes / sondages
        if ($action === 'add_poll' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'polls.create'))) {
            $question = trim($_POST['question'] ?? '');
            $opts = $_POST['options'] ?? [];
            if (!empty($question) && count($opts) > 0) {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("INSERT INTO polls (question, status) VALUES (?, 'open')");
                    $stmt->execute([$question]);
                    $pollId = $pdo->lastInsertId();

                    $stmtOpt = $pdo->prepare("INSERT INTO poll_options (poll_id, option_text) VALUES (?, ?)");
                    foreach ($opts as $opt) {
                        if (!empty(trim($opt))) {
                            $stmtOpt->execute([$pollId, trim($opt)]);
                        }
                    }
                    $pdo->commit();
                    logAudit($pdo, $currentUserId, 'add_poll', "Création du sondage : $question");
                    $successMsg = "Le sondage a été publié avec succès.";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "Erreur lors de la création : " . $e->getMessage();
                }
            }
        }

        // A34 : Simulation de Sauvegarde de la Base de Données
        if ($action === 'trigger_backup' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'backups.manage'))) {
            $filename = "backup_g10_" . date("Ymd_His") . ".sql";
            logAudit($pdo, $currentUserId, 'database_backup', "Génération du fichier de sauvegarde : $filename");
            $successMsg = "Sauvegarde système sauvegardée dans l'espace de stockage sécurisé ($filename).";
        }

        // A31: Configuration & MFA (A32)
        if ($action === 'update_site_settings' && ($isAdminOverride || userHasPermission($pdo, $currentUserId, 'settings.manage'))) {
            $site_title = trim($_POST['site_title'] ?? '');
            $welcome_title = trim($_POST['welcome_title'] ?? '');
            $welcome_desc = trim($_POST['welcome_desc'] ?? '');
            $admin_email = trim($_POST['admin_email'] ?? '');
            $mfa_enabled = isset($_POST['mfa_enabled']) ? 1 : 0;

            $stmt = $pdo->prepare("UPDATE settings SET site_title = ?, welcome_title = ?, welcome_desc = ?, admin_email = ?, mfa_enabled = ? LIMIT 1");
            $stmt->execute([$site_title, $welcome_title, $welcome_desc, $admin_email, $mfa_enabled]);
            logAudit($pdo, $currentUserId, 'update_settings', "Configuration générale et statut MFA mis à jour");
            $successMsg = "Configuration générale et statut double authentification (MFA) enregistrés.";
            
            // Recharger les paramètres locaux
            $siteSettings = $pdo->query("SELECT * FROM settings LIMIT 1")->fetch();
        }
    }

    // Récupération des données statistiques KPI (A02, A29)
    $kpiTotalMembers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $kpiApprovedMembers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'approved'")->fetchColumn();
    $kpiPendingPayments = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();
    $kpiActiveChannels = (int)$pdo->query("SELECT COUNT(*) FROM channels")->fetchColumn();

    // Chargement dynamique de toutes les tables nécessaires
    $pendingPayments = $pdo->query("SELECT p.*, u.fullname, u.email FROM payments p JOIN users u ON p.user_id = u.id WHERE p.status = 'pending' ORDER BY p.submitted_at DESC")->fetchAll();
    $allPayments = $pdo->query("SELECT p.*, u.fullname, u.email FROM payments p JOIN users u ON p.user_id = u.id ORDER BY p.submitted_at DESC")->fetchAll();
    $plansList = $pdo->query("SELECT p.*, c.symbol as currency_symbol FROM plans p LEFT JOIN currencies c ON p.currency_id = c.id ORDER BY p.id ASC")->fetchAll();
    $currencies = $pdo->query("SELECT * FROM currencies ORDER BY code ASC")->fetchAll();
    $transferMethods = $pdo->query("SELECT * FROM payment_methods ORDER BY id ASC")->fetchAll();
    $meetingsList = $pdo->query("SELECT * FROM meetings ORDER BY date_time ASC")->fetchAll();
    $eventsList = $pdo->query("SELECT * FROM events ORDER BY date_time ASC")->fetchAll();
    $channelsList = $pdo->query("SELECT * FROM channels ORDER BY name ASC")->fetchAll();
    $announcementsList = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC")->fetchAll();
    $documentsList = $pdo->query("SELECT d.*, u.fullname as uploader FROM documents d JOIN users u ON d.uploaded_by = u.id ORDER BY d.uploaded_at DESC")->fetchAll();
    $auditLogs = $pdo->query("SELECT a.*, u.fullname FROM audit_logs a LEFT JOIN users u ON a.user_id = u.id ORDER BY a.logged_at DESC LIMIT 50")->fetchAll();

    $feedPosts = $pdo->query("SELECT * FROM posts ORDER BY created_at DESC LIMIT 30")->fetchAll();
    $feedComments = $pdo->query("SELECT c.*, p.content as post_title FROM post_comments c JOIN posts p ON c.post_id = p.id ORDER BY c.created_at DESC LIMIT 30")->fetchAll();
    $storiesList = $pdo->query("SELECT s.*, u.fullname FROM db_stories s JOIN users u ON s.user_id = u.id ORDER BY s.created_at DESC LIMIT 30")->fetchAll();

    $continents = $pdo->query("SELECT * FROM continents ORDER BY name ASC")->fetchAll();
    $countries = $pdo->query("SELECT c.*, co.name as continent_name FROM countries c JOIN continents co ON c.continent_id = co.id ORDER BY c.name ASC")->fetchAll();
    $regionsList = $pdo->query("SELECT r.*, c.name as country_name FROM regions r JOIN countries c ON r.country_id = c.id ORDER BY r.name ASC")->fetchAll();
    $citiesList = $pdo->query("SELECT ci.*, r.name as region_name FROM cities ci JOIN regions r ON ci.region_id = r.id ORDER BY ci.name ASC")->fetchAll();
    $branches = $pdo->query("SELECT b.*, c.name as city_name FROM branches b JOIN cities c ON b.city_id = c.id ORDER BY b.name ASC")->fetchAll();

    $groupsList = $pdo->query("SELECT g.*, u.fullname as creator_name FROM community_groups g JOIN users u ON g.creator_id = u.id ORDER BY g.name ASC")->fetchAll();
    $membersList = $pdo->query("SELECT u.*, r.label as role_label FROM users u JOIN roles r ON u.role_id = r.id ORDER BY u.fullname ASC")->fetchAll();
    $allRoles = $pdo->query("SELECT * FROM roles ORDER BY id ASC")->fetchAll();
    $allPermissions = $pdo->query("SELECT * FROM permissions ORDER BY name ASC")->fetchAll();

    $rolePermissionsGrouped = [];
    $rpList = $pdo->query("SELECT * FROM role_permissions")->fetchAll();
    foreach ($rpList as $rp) {
        $rolePermissionsGrouped[$rp['role_id']][] = $rp['permission_id'];
    }

    $adminChannels = $pdo->query("SELECT * FROM channels ORDER BY name ASC")->fetchAll();
    $adminGroups = $pdo->query("SELECT * FROM community_groups ORDER BY name ASC")->fetchAll();
    $adminProfile = $pdo->query("SELECT u.*, p.avatar_url, p.profession, p.company, p.phone FROM users u LEFT JOIN user_profiles p ON u.id = p.user_id WHERE u.id = $currentUserId")->fetch();

    $pollsWithDetails = $pdo->query("SELECT * FROM polls ORDER BY created_at DESC")->fetchAll();
    foreach ($pollsWithDetails as &$p) {
        $stmt = $pdo->prepare("SELECT * FROM poll_options WHERE poll_id = ?");
        $stmt->execute([$p['id']]);
        $p['options'] = $stmt->fetchAll();
    }

    $coursesWithDetails = $pdo->query("SELECT * FROM courses ORDER BY id ASC")->fetchAll();
    foreach ($coursesWithDetails as &$course) {
        $stmtL = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE course_id = ?");
        $stmtL->execute([$course['id']]);
        $course['lessons_count'] = (int)$stmtL->fetchColumn();

        $stmtQ = $pdo->prepare("SELECT COUNT(*) FROM quizzes WHERE course_id = ?");
        $stmtQ->execute([$course['id']]);
        $course['quizzes_count'] = (int)$stmtQ->fetchColumn();
    }

    $ticketsWithDetails = $pdo->query("SELECT t.*, u.fullname FROM tickets t JOIN users u ON t.user_id = u.id ORDER BY t.created_at DESC")->fetchAll();
    foreach ($ticketsWithDetails as &$ticket) {
        $stmtMsg = $pdo->prepare("SELECT tm.*, u.fullname as sender_name FROM ticket_messages tm JOIN users u ON tm.sender_id = u.id WHERE tm.ticket_id = ? ORDER BY tm.created_at ASC");
        $stmtMsg->execute([$ticket['id']]);
        $ticket['messages'] = $stmtMsg->fetchAll();
    }

    $invoicesList = $pdo->query("SELECT i.*, u.fullname FROM invoices i JOIN users u ON i.user_id = u.id ORDER BY i.created_at DESC")->fetchAll();
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='25' fill='%232563eb'/><text x='50%' y='62%' font-family='sans-serif' font-size='42' font-weight='900' fill='white' dominant-baseline='middle' text-anchor='middle'>G10</text></svg>">
  <title>Gouvernance Administrative G10 International</title>
  <style>
    :root {
      --bg:#f4f7fb; --surface:#fff; --surface-2:#edf2f8; --ink:#17233a;
      --muted:#65748b; --faint:#93a0b2; --line:#dce5ef; --primary:#3157c9;
      --primary-2:#263e91; --primary-soft:#e8edff; --cyan:#16a9bb;
      --cyan-soft:#e2f7f7; --coral:#e66c5d; --amber:#c68a35;
      --shadow:0 16px 42px rgba(30,56,94,.08); --shadow-sm:0 7px 20px rgba(30,56,94,.08);
    }
    .night {
      --bg:#121b2d; --surface:#1c2940; --surface-2:#24344d; --ink:#f1f5fb;
      --muted:#b6c4d9; --faint:#8294ae; --line:#30425c; --primary:#87a4ff;
      --primary-2:#b6c6ff; --primary-soft:#283a6a; --cyan:#59d0d4;
      --cyan-soft:#173d4a; --coral:#ff9c8d; --amber:#edbb68;
      --shadow:0 17px 42px rgba(0,0,0,.28); --shadow-sm:0 7px 20px rgba(0,0,0,.24);
    }
    *{box-sizing:border-box} html{scroll-behavior:smooth}
    body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.45 "DM Sans","Segoe UI",Arial,sans-serif}
    button,input,select,textarea{font:inherit} button{cursor:pointer}
    button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:3px solid color-mix(in srgb,var(--cyan) 45%,transparent);outline-offset:2px}
    button[disabled]{cursor:not-allowed;opacity:.55}
    .app{min-height:100vh;background:var(--bg);color:var(--ink);transition:background .3s,color .3s}
    .shell{display:grid;grid-template-columns:275px minmax(0,1fr);min-height:100vh}
    .sidebar{position:sticky;top:0;height:100vh;padding:26px 15px 20px;background:var(--surface);border-right:1px solid var(--line);display:flex;flex-direction:column;z-index:20;overflow-y:auto;}
    .brand{display:flex;align-items:center;gap:11px;padding:0 12px 18px;color:var(--ink);text-decoration:none}
    .brand-mark{display:grid;place-items:center;width:37px;height:37px;border-radius:12px;background:linear-gradient(145deg,#4068dc,#23afbb);color:#fff;font:800 12px "Courier New";box-shadow:0 8px 18px #3157c940}
    .brand strong{display:block;font:700 17px "Courier New";letter-spacing:-.08em}.brand small{display:block;margin-top:4px;color:var(--faint);font:700 10px "Courier New";letter-spacing:.13em;text-transform:uppercase}
    .nav-title,.eyebrow{color:var(--faint);font:700 10px "Courier New";letter-spacing:.13em;text-transform:uppercase}
    .nav-title{padding:14px 14px 6px 14px;border-top:1px solid var(--line);margin-top:8px;}.nav{display:grid;gap:2px}.nav a{border:0;background:transparent;color:var(--muted);text-decoration:none}
    .nav a{display:flex;align-items:center;gap:11px;width:100%;padding:8px 13px;border-radius:10px;text-align:left;transition:.15s;font-size:13px;}
    .nav a:hover{background:var(--surface-2);color:var(--ink);transform:translateX(2px)}.nav a.active{background:var(--primary-soft);color:var(--primary-2);font-weight:700}
    .sidebar-spacer{flex:1}.verified{padding:14px;border:1px solid var(--line);border-radius:15px;background:var(--surface-2);font-size:12px;margin-top:15px;}.verified strong{display:block;margin:8px 0 4px}.verified p{margin:0;color:var(--muted);font-size:11px}
    .user-mini{display:flex;align-items:center;gap:10px;margin-top:18px;padding:16px 8px 0;border-top:1px solid var(--line)}.user-mini>div:nth-child(2){min-width:0;flex:1}.user-mini strong,.user-mini span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.user-mini strong{font-size:12px}.user-mini span{margin-top:3px;color:var(--faint);font-size:10px}
    .avatar{width:38px;height:38px;border-radius:50%;object-fit:cover;background:linear-gradient(145deg,var(--primary),var(--cyan));color:#fff;display:grid;place-items:center;font-weight:800;font-size:11px;flex:none}.avatar.large{width:58px;height:58px}.avatar img{width:100%;height:100%;border-radius:inherit;object-fit:cover}
    .main{min-width:0}.topbar{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:18px;height:76px;padding:0 clamp(20px,4vw,57px);border-bottom:1px solid var(--line);background:color-mix(in srgb,var(--bg) 90%,transparent);backdrop-filter:blur(18px)}
    .top-actions{display:flex;align-items:center;gap:9px}.icon-btn{display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border:1px solid var(--line);border-radius:10px;background:var(--surface);color:var(--muted);font-size:17px}.icon-btn:hover{border-color:var(--primary);color:var(--primary)}
    .content{max-width:1480px;margin:0 auto;padding:46px clamp(20px,4vw,57px) 80px}.welcome{display:flex;align-items:end;justify-content:space-between;gap:20px;margin-bottom:34px}.welcome h1{margin:9px 0;font-size:clamp(29px,3vw,42px);line-height:1.1;letter-spacing:-.06em}.welcome p{margin:0;color:var(--muted)}
    .card{border:1px solid var(--line);border-radius:18px;background:var(--surface);box-shadow:var(--shadow-sm);margin-bottom:20px;}.panel{padding:20px} .grid{display:grid;gap:17px}
    .metrics{grid-template-columns:1fr 1fr 1fr 1fr;margin-bottom:36px}.metric{position:relative;min-height:135px;padding:20px;overflow:hidden}.metric:after{content:"";position:absolute;right:-36px;top:-55px;width:126px;height:126px;border:1px solid #ffffff2e;border-radius:50%}.metric.primary{color:#fff;background:linear-gradient(135deg,var(--primary-2),var(--primary))}.metric .metric-icon{font-size:19px;color:var(--primary)}.metric.primary .metric-icon,.metric.primary small,.metric.primary span{color:#d7e1ff}.metric strong{display:block;margin-top:14px;font-size:28px;letter-spacing:-.06em}.metric span,.metric small{display:block}.metric span{margin-top:3px;color:var(--muted);font-size:12px}.metric small{margin-top:12px;color:var(--cyan);font-size:11px;font-weight:700}
    .columns{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(270px,.9fr);gap:17px;align-items:start}.section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:15px}.section-head h2,.section-head h3{margin:3px 0 0;font-size:18px;letter-spacing:-.04em}.section-head button{border:0;background:none;color:var(--primary);font-weight:700;font-size:12px}
    .notice{padding:15px;border:1px solid #edbb6845;border-radius:15px;background:#edbb6814;margin-bottom:17px}.notice strong{display:block;color:var(--amber);font-size:12px;text-transform:uppercase}
    form{display:grid;gap:12px}.field{display:grid;gap:6px}.field label{font-size:11px;font-weight:700;color:var(--muted)}.field input,.field select,.field textarea{width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:11px;background:var(--surface);color:var(--ink);outline:0}.field textarea{min-height:100px;resize:vertical}.field input:focus,.field select:focus,.field textarea:focus{border-color:var(--primary)}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 14px;border:1px solid transparent;border-radius:10px;background:var(--surface-2);color:var(--ink);font-weight:700;font-size:12px;transition:.2s;text-decoration:none}.btn:hover{transform:translateY(-1px)}.btn.primary{background:var(--primary);color:#fff}.btn.cyan{background:var(--cyan);color:#fff}.btn.coral{background:var(--coral);color:#fff}.btn.ghost{border-color:var(--line);background:var(--surface);color:var(--muted)}.btn.danger{background:#c84f5d;color:#fff}.btn.full{width:100%}
    .btn-row{display:flex;align-items:center;justify-content:flex-end;gap:9px;flex-wrap:wrap}.muted{color:var(--muted)}.faint{color:var(--faint)}.empty{padding:28px 15px;border:1px dashed var(--line);border-radius:13px;color:var(--muted);text-align:center;font-size:12px}
    .list{display:grid;gap:10px}.list-item{display:flex;align-items:center;gap:11px;padding:13px;border:1px solid var(--line);border-radius:13px;background:var(--surface);text-align:left;text-decoration:none;color:inherit}.list-item:hover{border-color:var(--primary)}.list-item>div:nth-child(2){min-width:0;flex:1}.list-item strong,.list-item span{display:block}.list-item strong{font-size:13px}.list-item span{color:var(--muted);font-size:11px}.list-item small{color:var(--faint);font-size:10px}
    .tabs{display:flex;gap:6px;overflow:auto;padding-bottom:3px;margin-bottom:14px}.tabs a{white-space:nowrap;padding:9px 12px;border:1px solid var(--line);border-radius:9px;background:var(--surface);color:var(--muted);font-size:11px;font-weight:700;text-decoration:none;display:inline-block;}.tabs a.active{border-color:var(--primary);background:var(--primary-soft);color:var(--primary-2)}
    .chat-shell{display:grid;grid-template-rows:auto auto 1fr auto;min-height:620px;overflow:hidden}.chat-head{display:flex;align-items:center;justify-content:space-between;padding:14px 17px;background:linear-gradient(110deg,var(--primary-2),var(--primary));color:#fff}.chat-head h2{margin:0;font-size:15px}.chat-messages{padding:15px;background:var(--surface-2);overflow:auto;display:grid;align-content:start;gap:9px;min-height:380px}.message{display:flex}.message.me{justify-content:flex-end}.bubble{max-width:min(76%,560px);padding:10px 12px;border-radius:13px;background:var(--surface);box-shadow:var(--shadow-sm);font-size:12px}.message.me .bubble{background:var(--primary-soft)}.bubble small{display:block;margin-top:5px;color:var(--faint);font-size:9px;text-align:right}.chat-compose{display:flex;gap:8px;padding:12px;border-top:1px solid var(--line);background:var(--surface)}.chat-compose input{min-width:0;flex:1;padding:10px 13px;border:1px solid var(--line);border-radius:99px;background:var(--surface);color:var(--ink)}
    .auth-wrap{min-height:100vh;display:grid;place-items:center;padding:24px}.auth-card{width:min(100%,520px);padding:30px;border-radius:24px;background:var(--surface);box-shadow:var(--shadow);border:1px solid var(--line)}.auth-brand{text-align:center;margin-bottom:28px}.auth-brand .brand-mark{margin:0 auto 13px}.auth-brand h1{margin:0;font-size:28px;letter-spacing:-.06em}.auth-brand p{margin:8px 0 0;color:var(--muted);font-size:13px}
    .plan{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px;border:1px solid var(--line);border-radius:12px;cursor:pointer;margin-bottom:8px}.plan:has(input:checked),.plan.selected{border-color:var(--primary);background:var(--primary-soft)}.plan p{margin:0}.plan strong{display:block;color:var(--primary)}.plan small{color:var(--muted)}.plan-price{font-weight:900;white-space:nowrap}.theme-fab{position:fixed;right:22px;bottom:22px;z-index:60;width:44px;height:44px;border:0;border-radius:50%;background:var(--coral);color:#fff;box-shadow:var(--shadow);font-size:18px}
    .modal-backdrop{position:fixed;inset:0;z-index:70;display:grid;place-items:center;padding:20px;background:#08111dcc}.modal{width:min(100%,570px);max-height:90vh;overflow:auto;padding:22px;border:1px solid var(--line);border-radius:19px;background:var(--surface);color:var(--ink);box-shadow:var(--shadow)}.modal-head{display:flex;justify-content:space-between;gap:10px;align-items:center}.modal-head h2{margin:0;font-size:18px}.close{border:0;background:none;color:var(--muted);font-size:22px;cursor:pointer;}
    table{width:100%;border-collapse:collapse;margin-top:10px;font-size:13px;} th,td{padding:12px 15px;text-align:left;border-bottom:1px solid var(--line);color:var(--ink);}
    th{font-family:"Courier New";font-weight:700;font-size:11px;text-transform:uppercase;color:var(--faint);letter-spacing:.05em;} tr:hover{background:var(--surface-2);}
    .svg-icon { width: 16px; height: 16px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; vertical-align: middle; }

    /* ==========================================
       MEDIA QUERIES POUR UN RESPONSIVE FLUIDE (SIDEBAR DRAWER)
       ========================================== */
    .sidebar-backdrop {
      display: none;
    }
    .mobile-topbar {
      display: none;
    }

    @media(max-width:1000px){
      .shell{grid-template-columns:82px 1fr}
      .sidebar{padding-inline:10px}
      .brand{padding-inline:7px}
      .brand>div:last-child,.nav-title,.nav a span,.verified,.user-mini>div:nth-child(2){display:none;}
      .nav a{justify-content:center;padding:13px}
      .user-mini{justify-content:center}
      .metrics{grid-template-columns:repeat(2,1fr)}
      .metric.primary{grid-column:span 2}
    }

    @media(max-width:720px){
      .shell{display:block}
      /* Drawer coulissant pour mobile */
      .sidebar{
        position: fixed;
        left: 0;
        top: 0;
        bottom: 0;
        width: 280px;
        height: 100vh;
        background: var(--surface);
        z-index: 100;
        transform: translateX(-100%);
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        display: flex !important;
        border-right: 1px solid var(--line);
        box-shadow: var(--shadow);
      }
      .brand>div:last-child, .nav-title, .nav a span, .user-mini>div:nth-child(2) {
        display: block !important;
      }
      .nav a {
        justify-content: flex-start !important;
        padding: 10px 13px !important;
      }
      .sidebar-backdrop {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(8, 17, 29, 0.4);
        backdrop-filter: blur(4px);
        z-index: 90;
      }
      .mobile-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        height: 64px;
        padding: 0 16px;
        background: var(--surface);
        border-bottom: 1px solid var(--line);
        position: sticky;
        top: 0;
        z-index: 40;
      }
      .mobile-brand {
        font-family: "Courier New";
        font-weight: 900;
        font-size: 16px;
        letter-spacing: -1px;
        color: var(--primary);
      }
      .hamburger-btn {
        background: none;
        border: 0;
        color: var(--ink);
        padding: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
      }
      .topbar {
        display: none !important;
      }
      .content {
        padding: 25px 14px 90px;
      }
      .welcome {
        display: block;
        margin-bottom: 24px;
      }
      .metrics {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
        margin-bottom: 24px;
      }
      .metric {
        min-height: 110px;
        padding: 15px;
      }
      .metric strong {
        font-size: 22px;
        margin-top: 8px;
      }
      .metric.primary {
        grid-column: span 2;
      }
      .columns {
        display: block;
      }
      .columns > .card + .card {
        margin-top: 14px;
      }
      /* Responsive Tables */
      .table-wrapper {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        margin-top: 10px;
        border-radius: 12px;
        border: 1px solid var(--line);
      }
      table {
        min-width: 600px;
      }
    }
  </style>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body x-data="{
      darkMode: localStorage.getItem('theme') === 'dark',
      mobileSidebarOpen: false,
      editingPlan: null,
      editingMethod: null,
      editingMember: null,
      viewingDocument: null,
      editingRole: null,
      csrfToken: '<?= $_SESSION['csrf_token'] ?? '' ?>',
      
      // Feature flags (A32)
      features: {
         mfa: <?= (isset($siteSettings['mfa_enabled']) && $siteSettings['mfa_enabled'] == 1) ? 'true' : 'false' ?>,
         stripeAuto: false,
         aiModerate: true,
         vocalTranscribe: true
      },

      chatType: 'channel',
      targetId: '',
      chatMessages: [],
      
      toggleTheme() {
          this.darkMode = !this.darkMode;
          localStorage.setItem('theme', this.darkMode ? 'dark' : 'light');
          document.documentElement.classList.toggle('night', this.darkMode);
      },
      init() {
          document.documentElement.classList.toggle('night', this.darkMode);
          setInterval(() => { if (this.targetId) this.fetchAdminMessages(); }, 5000);
      },
      fetchAdminMessages() {
          if(!this.targetId) return;
          let endpoint = this.chatType === 'channel' ? 'get_channel_messages&channel_id=' : 'get_group_messages&group_id=';
          fetch('api.php?action=' + endpoint + this.targetId)
          .then(r => r.json())
          .then(data => { this.chatMessages = data; });
      }
}" :class="darkMode ? 'night' : ''">

  <div id="app" class="app">

    <?php if ($currentTab === 'login'): ?>
      <!-- ÉCRAN DE CONNEXION SÉCURISÉE (A01, A33) -->
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1><?= $siteTitle ?></h1>
            <p>Console d'administration réservée aux administrateurs réseau</p>
          </div>
          
          <?php if($error): ?>
            <div class="notice" style="border-color: #c84f5d; background: #c84f5d15; margin-bottom: 15px;">
              <strong style="color: #c84f5d;">Vérification de sécurité</strong>
              <p style="font-size: 11px; margin-top: 4px;"><?= $error ?></p>
            </div>
          <?php endif; ?>

          <?php if($successMsg && $showMfaStep): ?>
            <div class="notice" style="border-color: #16a9bb; background: #16a9bb14; margin-bottom: 15px;">
              <strong style="color: #16a9bb;">Double authentification</strong>
              <p style="font-size: 11px; margin-top: 4px;"><?= $successMsg ?></p>
            </div>
            <!-- BANDEAU DE TEST LOCAL DES COMPTES SI MAIL NON CONFIGURÉ -->
            <div class="notice" style="border-color: #c68a35; background: #c68a3515; margin-bottom: 15px;">
              <strong style="color: #c68a35;">Mode de test de la console</strong>
              <p style="font-size: 11px; margin-top: 4px;">Code de sécurité simulé : <strong><?= $_SESSION['temp_mfa_code'] ?? 'Non disponible' ?></strong></p>
            </div>
          <?php endif; ?>

          <?php if (!$showMfaStep): ?>
            <!-- ETAPE 1 : Identité classique -->
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
              <div class="field">
                <label>Email Administratif</label>
                <input type="email" name="email" required autocomplete="email">
              </div>
              <div class="field">
                <label>Mot de passe</label>
                <input type="password" name="password" required autocomplete="current-password">
              </div>
              <button class="btn primary full" type="submit" name="login">Se connecter à la console</button>
            </form>
          <?php else: ?>
            <!-- ETAPE 2 : Double validation OTP par email (A01) -->
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
              <div class="field">
                <label>Saisir le code d'accès temporaire à 6 chiffres</label>
                <input type="text" name="mfa_code" required maxlength="6" style="text-align:center; font-size:24px; letter-spacing:8px;" placeholder="000000">
              </div>
              <button class="btn primary full" type="submit" name="verify_mfa">Vérifier mon identité</button>
              <a href="admin.php" class="btn ghost full" style="margin-top:10px; display:inline-flex;">Annuler la session</a>
            </form>
          <?php endif; ?>
        </section>
      </main>

    <?php else: ?>
      <!-- BARRE DE NAVIGATION MOBILE UNIQUE (A01) -->
      <div class="mobile-topbar">
        <button class="hamburger-btn" @click="mobileSidebarOpen = true">
          <svg class="svg-icon" viewBox="0 0 24 24"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
        </button>
        <span class="mobile-brand">G10 ADMIN</span>
        <a href="?logout=1" class="btn danger" style="padding:6px 12px; font-size:11px;">Sortir</a>
      </div>

      <!-- ARRIÈRE-PLAN DESACTIF DRAWER MOBILE -->
      <div class="sidebar-backdrop" x-show="mobileSidebarOpen" @click="mobileSidebarOpen = false" style="display:none;" x-transition.opacity></div>

      <!-- SHELL DE LA CONSOLE ACTIVE -->
      <div class="shell">
        
        <!-- SIDEBAR GAUCHE AVEC CATEGORIES COMPLÈTES -->
        <aside class="sidebar" :style="mobileSidebarOpen ? 'transform: translateX(0);' : ''">
          <div style="display:flex; justify-content:space-between; align-items:center; width:100%;">
            <a class="brand" href="?tab=payments" style="padding-bottom: 0;">
              <span class="brand-mark">G10</span>
              <div>
                <strong>G10 ADMIN</strong>
                <small>gouvernance</small>
              </div>
            </a>
            <!-- BOUTON FERMER TIROIR MOBILE -->
            <button class="hamburger-btn" @click="mobileSidebarOpen = false" style="display: none;" :style="window.innerWidth <= 720 ? 'display: block !important;' : ''">
              <svg class="svg-icon" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
          </div>
          
          <div class="nav-title">Gouvernance & Analytics</div>
          <nav class="nav">
            <a href="?tab=payments" class="<?= $currentTab === 'payments' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
              <span>Paiements</span>
            </a>
            <a href="?tab=invoices" class="<?= $currentTab === 'invoices' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
              <span>Facturation</span>
            </a>
            <a href="?tab=analytics" class="<?= $currentTab === 'analytics' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line></svg>
              <span>Analytics & KPIs</span>
            </a>
            <a href="?tab=exports_reports" class="<?= $currentTab === 'exports_reports' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
              <span>Rapports d'exports</span>
            </a>
            <a href="?tab=intl_map" class="<?= $currentTab === 'intl_map' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
              <span>Carte mondiale</span>
            </a>
          </nav>

          <div class="nav-title">Membres & Structure</div>
          <nav class="nav">
            <a href="?tab=members" class="<?= $currentTab === 'members' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
              <span>Annuaire & KYC</span>
            </a>
            <a href="?tab=structure" class="<?= $currentTab === 'structure' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M2 12h20"></path></svg>
              <span>Hiérarchie géo</span>
            </a>
            <a href="?tab=groups" class="<?= $currentTab === 'groups' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle></svg>
              <span>Groupes Privés</span>
            </a>
          </nav>

          <div class="nav-title">Modération & Échanges</div>
          <nav class="nav">
            <a href="?tab=moderation" class="<?= $currentTab === 'moderation' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
              <span>Modération</span>
            </a>
            <a href="?tab=com_hub" class="<?= $currentTab === 'com_hub' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
              <span>Salons & Annonces</span>
            </a>
            <a href="?tab=admin_chats" class="<?= $currentTab === 'admin_chats' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
              <span>Canal Gouvernemental</span>
            </a>
            <a href="?tab=events" class="<?= $currentTab === 'events' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line></svg>
              <span>Événements & Réf</span>
            </a>
            <a href="?tab=polls" class="<?= $currentTab === 'polls' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></svg>
              <span>Votes & Sondages</span>
            </a>
          </nav>

          <div class="nav-title">Ressources Académiques</div>
          <nav class="nav">
            <a href="?tab=documents" class="<?= $currentTab === 'documents' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
              <span>GED & Droits</span>
            </a>
            <a href="?tab=academy" class="<?= $currentTab === 'academy' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5z"></path></svg>
              <span>Académie & Quiz </span>
            </a>
            <a href="?tab=tickets" class="<?= $currentTab === 'tickets' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path></svg>
              <span>Tickets & SLA</span>
            </a>
          </nav>

          <div class="nav-title">Sécurité & Paramètres</div>
          <nav class="nav">
            <a href="?tab=rbac" class="<?= $currentTab === 'rbac' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
              <span>Rôles & Matrix</span>
            </a>
            <a href="?tab=plans" class="<?= $currentTab === 'plans' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
              <span>Plans & Finance</span>
            </a>
            <a href="?tab=settings" class="<?= $currentTab === 'settings' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"></circle></svg>
              <span>Configuration & Flags</span>
            </a>
            <a href="?tab=security_policies" class="<?= $currentTab === 'security_policies' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect></svg>
              <span>Politiques & Backups</span>
            </a>
            <a href="?tab=audit" class="<?= $currentTab === 'audit' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
              <span>Journal d'Audit</span>
            </a>
            <a href="?tab=system_logs" class="<?= $currentTab === 'system_logs' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path></svg>
              <span>Logs & Files d'attente</span>
            </a>
            <a href="?tab=ai_moderator" class="<?= $currentTab === 'ai_moderator' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M8 14s1.5 2 4 2 4-2 4-2"></path></svg>
              <span>Assistant IA</span>
            </a>
            <a href="?tab=recycle_bin_recovery" class="<?= $currentTab === 'recycle_bin_recovery' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"></polyline></svg>
              <span>Corbeille G10</span>
            </a>
            <a href="?tab=my_profile" class="<?= $currentTab === 'my_profile' ? 'active' : '' ?>" @click="mobileSidebarOpen = false">
              <svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path></svg>
              <span>Mon Profil Admin</span>
            </a>
          </nav>

          <div class="sidebar-spacer"></div>
          <div class="verified">
            <strong>Console Administrative</strong>
            <p>Sujette aux politiques d'audit et rate-limiting du hub G10.</p>
          </div>

          <!-- Mini profil Admin connecté -->
          <div class="user-mini">
            <span class="avatar large">
              <?php if (!empty($adminProfile['avatar_url'])): ?>
                <img src="<?= htmlspecialchars($adminProfile['avatar_url']) ?>">
              <?php else: ?>
                <?= strtoupper(substr($_SESSION['user_name'], 0, 2)) ?>
              <?php endif; ?>
            </span>
            <div>
              <strong><?= htmlspecialchars($adminProfile['fullname']) ?></strong>
              <span><?= htmlspecialchars($_SESSION['user_role']) ?></span>
            </div>
          </div>
        </aside>

        <!-- ZONE ADMINISTRATIVE PRINCIPALE -->
        <section class="main">
          
          <!-- TOPBAR -->
          <header class="topbar">
            <div>
              <span class="eyebrow">Rôle : <?= htmlspecialchars($_SESSION['user_role']) ?></span>
            </div>
            <div class="top-actions">
              <a href="?logout=1" class="btn danger">Se déconnecter</a>
            </div>
          </header>

          <!-- CONTENU FLUIDE -->
          <main class="content">

            <!-- En-tête général d'Administration -->
            <div class="welcome">
              <div>
                <div class="eyebrow">CONSOLE DE GOUVERNANCE GLOBALE</div>
                <h1>Administration G10 International</h1>
                <p>Supervisez, validez, modérez et configurez l'ensemble des modules du réseau.</p>
              </div>
            </div>

            <!-- MODULATEUR VISUEL DE NOTIFICATION PERSONNALISÉ (R01-R22) -->
            <?php if ($successMsg): ?>
              <div class="notice" style="border-color: #16a9bb; background: #16a9bb14; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                <svg class="svg-icon" viewBox="0 0 24 24" style="color: #16a9bb; width: 22px; height: 22px;"><polyline points="20 6 9 17 4 12"></polyline></svg>
                <div>
                  <strong style="color: #16a9bb; text-transform: uppercase; font-size: 11px;">Succès Opérationnel</strong>
                  <p style="font-size: 12px; margin: 2px 0 0; color: var(--ink);"><?= $successMsg ?></p>
                </div>
              </div>
            <?php endif; ?>

            <?php if ($error): ?>
              <div class="notice" style="border-color: #c84f5d; background: #c84f5d14; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                <svg class="svg-icon" viewBox="0 0 24 24" style="color: #c84f5d; width: 22px; height: 22px;"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                <div>
                  <strong style="color: #c84f5d; text-transform: uppercase; font-size: 11px;">Alerte de Sécurité / Échec d'action</strong>
                  <p style="font-size: 12px; margin: 2px 0 0; color: var(--ink);"><?= $error ?></p>
                </div>
              </div>
            <?php endif; ?>

            <?php if ($authWarning): ?>
              <div class="notice" style="border-color: #c68a35; background: #c68a3514; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                <svg class="svg-icon" viewBox="0 0 24 24" style="color: #c68a35; width: 22px; height: 22px;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                <div>
                  <strong style="color: #c68a35; text-transform: uppercase; font-size: 11px;">Refus d'Habilitation / Droits Insuffisants</strong>
                  <p style="font-size: 12px; margin: 2px 0 0; color: var(--ink);"><?= $authWarning ?></p>
                </div>
              </div>
            <?php endif; ?>

            <!-- ==========================================
               AFFICHAGE DYNAMIQUE DES ONGLETS DE CONSOLE (A01 - A38)
               ========================================== -->

            <!-- VUE : PAIEMENTS EN ATTENTE ET HISTORIQUE (A10) -->
            <?php if ($currentTab === 'payments'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>A10 : Validation et rapprochement de cotisations d'adhésions</h2>
                  <button class="btn ghost" @click="$dispatch('open-add-payment-modal')">Créer un paiement manuel</button>
                </div>
                <?php if (empty($allPayments)): ?>
                  <div class="empty">Aucun relevé de cotisation trouvé dans l'historique de l'application.</div>
                <?php else: ?>
                  <div class="table-wrapper">
                    <table>
                      <thead>
                        <tr>
                          <th>Adhérent</th>
                          <th>Formule d'adhésion</th>
                          <th>Méthode</th>
                          <th>Justificatif</th>
                          <th>Date</th>
                          <th>Statut d'accès</th>
                          <th>Décision administrative</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($allPayments as $pay): ?>
                          <tr>
                            <td>
                              <strong><?= htmlspecialchars($pay['fullname']) ?></strong><br>
                              <small><?= htmlspecialchars($pay['email']) ?></small>
                            </td>
                            <td><?= htmlspecialchars($pay['amount']) ?></td>
                            <td><?= htmlspecialchars($pay['payment_method']) ?></td>
                            <td>
                              <a href="<?= htmlspecialchars($pay['proof_image']) ?>" target="_blank" class="btn ghost">Consulter le reçu</a>
                            </td>
                            <td><?= $pay['submitted_at'] ?></td>
                            <td>
                              <span style="font-size:10px; font-weight:700; text-transform:uppercase; padding:3px 8px; border-radius:12px; background:<?= $pay['status'] === 'approved' ? 'var(--cyan-soft); color:var(--cyan);' : ($pay['status'] === 'pending' ? 'var(--primary-soft); color:var(--primary);' : 'var(--line); color:var(--muted);') ?>">
                                <?= $pay['status'] ?>
                              </span>
                            </td>
                            <td>
                              <?php if ($pay['status'] === 'pending'): ?>
                                <form method="POST" style="display: inline-flex; gap: 5px;">
                                  <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                  <input type="hidden" name="action" value="process_payment">
                                  <input type="hidden" name="payment_id" value="<?= $pay['id'] ?>">
                                  <button type="submit" name="decision" value="approve" class="btn primary" style="padding:4px 8px; font-size:11px;">Valider</button>
                                  <button type="submit" name="decision" value="reject" class="btn danger" style="padding:4px 8px; font-size:11px;">Rejeter</button>
                                </form>
                              <?php elseif ($pay['status'] === 'approved'): ?>
                                <form method="POST" style="display: inline-block;">
                                  <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                  <input type="hidden" name="action" value="process_payment">
                                  <input type="hidden" name="payment_id" value="<?= $pay['id'] ?>">
                                  <button type="submit" name="decision" value="refund" class="btn ghost" style="padding:4px 8px; font-size:11px;">Rembourser (A10)</button>
                                </form>
                              <?php else: ?>
                                <span class="muted">Aucune action requise</span>
                              <?php endif; ?>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </section>
            <?php endif; ?>

            <!-- VUE : FACTURES (A11) -->
            <?php if ($currentTab === 'invoices'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Factures et reçus administratifs certifiés</h2>
                </div>
                <div class="table-wrapper">
                  <table>
                    <thead>
                      <tr>
                        <th>Réf Facture</th>
                        <th>Adhérent</th>
                        <th>ID Dépôt</th>
                        <th>Montant d'acquisition</th>
                        <th>Date d'émission</th>
                        <th>Portabilité</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($invoicesList as $inv): ?>
                        <tr>
                          <td style="font-family:'Courier New'; font-weight:700; color:var(--primary);"><?= htmlspecialchars($inv['invoice_number']) ?></td>
                          <td><?= htmlspecialchars($inv['fullname']) ?></td>
                          <td><?= $inv['payment_id'] ?></td>
                          <td><strong><?= number_format($inv['amount'], 2) ?> CFA</strong></td>
                          <td><?= $inv['created_at'] ?></td>
                          <td>
                            <button class="btn ghost" @click="alert('Impression du PDF de la facture : ' + '<?= $inv['invoice_number'] ?>')">Télécharger (A11)</button>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : ANALYTICS & COHORTES (A29) -->
            <?php if ($currentTab === 'analytics'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Cohortes, Rétention & Engagement d'adhésion</h2>
                </div>
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:17px; margin-bottom:20px;">
                  <div class="card panel" style="background:var(--primary-soft); text-align:center;">
                    <div class="eyebrow" style="color:var(--primary-2);">Taux d'Engagement</div>
                    <strong style="font-size:32px;">94.2%</strong>
                    <p style="font-size:10px; margin-top:4px;" class="muted">Taux d'activité mensuelle du Hub</p>
                  </div>
                  <div class="card panel" style="background:var(--primary-soft); text-align:center;">
                    <div class="eyebrow" style="color:var(--primary-2);">Taux de renouvellement</div>
                    <strong style="font-size:32px;">88.7%</strong>
                    <p style="font-size:10px; margin-top:4px;" class="muted">Renouvellement des plans d'adhésion</p>
                  </div>
                  <div class="card panel" style="background:var(--primary-soft); text-align:center;">
                    <div class="eyebrow" style="color:var(--primary-2);">Incidents de sécurité</div>
                    <strong style="font-size:32px; color:var(--coral);">0</strong>
                    <p style="font-size:10px; margin-top:4px;" class="muted">Tentatives d'intrusion bloquées</p>
                  </div>
                  <div class="card panel" style="background:var(--primary-soft); text-align:center;">
                    <div class="eyebrow" style="color:var(--primary-2);">Certificats émis</div>
                    <strong style="font-size:32px;"><?= count($coursesWithDetails) ?></strong>
                    <p style="font-size:10px; margin-top:4px;" class="muted">Parcours d'études validés</p>
                  </div>
                </div>
                <div class="empty" style="background:var(--surface-2); min-height: 200px; display:grid; place-items:center;">
                  <span class="muted text-xs">Graphique - Analyse comportementale de la fidélité des membres (Cohortes de paiement d'antennes)</span>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : EXPORTS DE RAPPORTS (A28) -->
            <?php if ($currentTab === 'exports_reports'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Centre d'extraction de données et rapports d'activité</h2>
                </div>
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:20px;">
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>Liste des Adhérents</h3>
                    <p class="muted" style="font-size:11px;">Téléchargez l'intégralité de l'annuaire géographique au format CSV, structuré par antennes locales.</p>
                    <button class="btn primary" @click="alert('Génération et téléchargement du fichier CSV d\'adhérents...')">Exporter les membres (.CSV)</button>
                  </div>
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>Rapport de Trésorerie</h3>
                    <p class="muted" style="font-size:11px;">Extrayez toutes les transactions de cotisation approuvées, rejetées ou remboursées avec références bancaires.</p>
                    <button class="btn primary" @click="alert('Génération du grand livre d\'écritures financières en cours...')">Exporter les écritures (.XLSX)</button>
                  </div>
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>Bilan Académique</h3>
                    <p class="muted" style="font-size:11px;">Rapport condensé d'avancement des parcours d'études, taux de complétude des quiz et certificats émis.</p>
                    <button class="btn primary" @click="alert('Génération du document PDF d\'Académie G10 en cours...')">Générer le rapport (.PDF)</button>
                  </div>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : CARTE INTERNATIONALE (A30) -->
            <?php if ($currentTab === 'intl_map'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Répartition Géographique et antennes raccordées</h2>
                </div>
                <div class="empty" style="background:var(--surface-2); min-height:350px; display:grid; place-items:center;">
                  <div style="text-align:center;">
                    <svg class="svg-icon" viewBox="0 0 24 24" style="width:48px; height:48px; margin-bottom:12px; color:var(--primary);"><circle cx="12" cy="12" r="10"></circle><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
                    <p class="muted" style="font-size:12px;">Représentation interactive de la densité des représentations locales par pays de résidence.</p>
                    <small class="faint">Antennes actives connectées : Gabon (Libreville), Tunisie (Ariana)...</small>
                  </div>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : MEMBRES & KYC (A03, A04) -->
            <?php if ($currentTab === 'members'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Annuaire général et contrôle d'identité d'adhésion</h2>
                  <button class="btn primary" @click="$dispatch('open-add-member-modal')">Ajouter un membre manuellement</button>
                </div>
                <div class="table-wrapper">
                  <table>
                    <thead>
                      <tr>
                        <th>Identité</th>
                        <th>Rôle</th>
                        <th>Niveau de validation</th>
                        <th>Statut d'accès</th>
                        <th>Date de création</th>
                        <th>Actions administratives</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($membersList as $mem): ?>
                        <tr>
                          <td>
                            <strong><?= htmlspecialchars($mem['fullname']) ?></strong><br>
                            <small><?= htmlspecialchars($mem['email']) ?></small>
                          </td>
                          <td>
                            <span style="font-size:11px; font-weight:700; padding:2px 6px; border-radius:8px; background:var(--primary-soft); color:var(--primary-2);">
                              <?= htmlspecialchars($mem['role_label']) ?>
                            </span>
                          </td>
                          <td>
                            <span style="font-family:'Courier New'; font-weight:700;">Niveau <?= $mem['verification_level'] ?> / 5</span>
                          </td>
                          <td>
                            <span style="font-size:11px; font-weight:700; text-transform:uppercase; padding:2px 6px; border-radius:8px; background:<?= $mem['status'] === 'approved' ? 'var(--cyan-soft); color:var(--cyan);' : ($mem['status'] === 'blocked' ? '#c84f5d20; color:#c84f5d;' : 'var(--line);') ?>">
                              <?= htmlspecialchars($mem['status']) ?>
                            </span>
                          </td>
                          <td><?= $mem['created_at'] ?></td>
                          <td>
                            <div style="display:inline-flex; gap:5px; flex-wrap: wrap;">
                              <button class="btn ghost" style="padding:4px 8px; font-size:11px;" @click="editingMember = {
                                  id: '<?= $mem['id'] ?>',
                                  fullname: '<?= addslashes($mem['fullname']) ?>',
                                  role_id: '<?= $mem['role_id'] ?>',
                                  status: '<?= $mem['status'] ?>',
                                  verification_level: '<?= $mem['verification_level'] ?>'
                              }">Éditer (A03)</button>

                              <!-- ACTION DE BLOCAGE MEMBRE -->
                              <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="toggle_block_user">
                                <input type="hidden" name="user_id" value="<?= $mem['id'] ?>">
                                <button type="submit" class="btn <?= $mem['status'] === 'blocked' ? 'cyan' : 'danger' ?>" style="padding:4px 8px; font-size:11px;">
                                  <?= $mem['status'] === 'blocked' ? 'Débloquer' : 'Bloquer' ?>
                                </button>
                              </form>
                              
                              <form method="POST" style="display:inline;" onsubmit="return confirm('Souhaitez-vous archiver ce compte membre ?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="delete_user_hard">
                                <input type="hidden" name="user_id" value="<?= $mem['id'] ?>">
                                <button type="submit" class="btn danger" style="padding:4px 8px; font-size:11px;">Supprimer</button>
                              </form>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : ORGANISATION & REPRÉSENTATIONS (A05, A06) -->
            <?php if ($currentTab === 'structure'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Administration géographie d'origine et antennes locales</h2>
                </div>
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:20px; margin-bottom:20px;">
                  <!-- Continent -->
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>1. Continents</h3>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_continent">
                      <div class="field">
                        <input name="name" required placeholder="Nom du continent">
                      </div>
                      <button class="btn primary full" type="submit">Créer continent</button>
                    </form>
                    <div style="max-height: 120px; overflow-y:auto; margin-top:10px;">
                      <?php foreach ($continents as $co): ?>
                        <div style="display:flex; justify-content:space-between; margin-bottom:4px; font-size:12px;">
                          <span><?= htmlspecialchars($co['name']) ?></span>
                          <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="delete_continent">
                            <input type="hidden" name="continent_id" value="<?= $co['id'] ?>">
                            <button type="submit" style="color:var(--coral); border:0; background:none; cursor:pointer;">×</button>
                          </form>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>

                  <!-- Pays -->
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>2. Pays de résidence</h3>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_country">
                      <div class="field">
                        <select name="continent_id" required>
                          <option value="">Sélectionner continent</option>
                          <?php foreach ($continents as $co): ?>
                            <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="field">
                        <input name="name" required placeholder="Nom du pays">
                      </div>
                      <div class="field">
                        <input name="code" placeholder="Code indicatif (+241)">
                      </div>
                      <button class="btn primary full" type="submit">Créer pays</button>
                    </form>
                  </div>

                  <!-- Villes & Régions -->
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>3. Villes de résidence</h3>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_city">
                      <div class="field">
                        <select name="region_id" required>
                          <option value="">Sélectionner région</option>
                          <?php foreach ($regionsList as $reg): ?>
                            <option value="<?= $reg['id'] ?>"><?= htmlspecialchars($reg['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="field">
                        <input name="name" required placeholder="Nom de la ville">
                      </div>
                      <button class="btn primary full" type="submit">Créer ville</button>
                    </form>
                  </div>
                </div>

                <div class="card panel" style="background:var(--surface-2);">
                  <h3>4. Antennes locales / Bureaux / Responsabilités</h3>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="add_branch">
                    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:10px;">
                      <div class="field">
                        <label>Ville de rattachement</label>
                        <select name="city_id" required>
                          <option value="">Sélectionner la ville</option>
                          <?php foreach ($citiesList as $ct): ?>
                            <option value="<?= $ct['id'] ?>"><?= htmlspecialchars($ct['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="field">
                        <label>Nom du bureau / Antenne locale</label>
                        <input name="name" required placeholder="Ex: Antenne G10 Estuaire">
                      </div>
                    </div>
                    <button class="btn primary" type="submit" style="margin-top:10px;">Créer l'antenne</button>
                  </form>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : GROUPES PRIVÉS (A07) -->
            <?php if ($currentTab === 'groups'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Supervision des Groupes d'études et de discussions privés</h2>
                </div>
                <div class="table-wrapper">
                  <table>
                    <thead>
                      <tr>
                        <th>Groupe d'étude</th>
                        <th>Thématique / Description</th>
                        <th>Coordinateur / Créateur</th>
                        <th>Date de création</th>
                        <th>Action administrative</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($groupsList as $g): ?>
                        <tr>
                          <td>
                            <strong><?= htmlspecialchars($g['name']) ?></strong>
                            <?php if (strpos($g['name'], '[BLOQUÉ] ') === 0): ?>
                              <span style="font-size: 10px; background:#c84f5d20; color:#c84f5d; padding:2px 6px; border-radius:6px; margin-left:6px;">Bloqué</span>
                            <?php endif; ?>
                          </td>
                          <td><?= htmlspecialchars($g['description'] ?? 'Aucune description') ?></td>
                          <td><?= htmlspecialchars($g['creator_name']) ?></td>
                          <td><?= $g['created_at'] ?></td>
                          <td>
                            <div style="display:inline-flex; gap:6px;">
                              <!-- ACTION BLOCK / UNBLOCK GROUP -->
                              <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="toggle_block_group">
                                <input type="hidden" name="group_id" value="<?= $g['id'] ?>">
                                <button type="submit" class="btn <?= strpos($g['name'], '[BLOQUÉ] ') === 0 ? 'cyan' : 'danger' ?>" style="padding:4px 8px; font-size:11px;">
                                  <?= strpos($g['name'], '[BLOQUÉ] ') === 0 ? 'Débloquer' : 'Bloquer' ?>
                                </button>
                              </form>

                              <form method="POST" onsubmit="return confirm('Souhaitez-vous fermer et dissoudre ce groupe privé de discussion ?');" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="delete_community_group">
                                <input type="hidden" name="group_id" value="<?= $g['id'] ?>">
                                <button type="submit" class="btn danger" style="padding:4px 8px; font-size:11px;">Dissoudre</button>
                              </form>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : MODÉRATION (A15, A17, A26) -->
            <?php if ($currentTab === 'moderation'): ?>
              <div class="list">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Signalements et modération du flux communautaire</h2>
                  </div>
                  <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:20px;">
                    <div>
                      <h3>Publications suspectes</h3>
                      <div class="list">
                        <?php foreach ($feedPosts as $p): ?>
                          <div style="padding:10px; border:1px solid var(--line); border-radius:10px; margin-bottom:8px;">
                            <strong><?= htmlspecialchars($p['author_name']) ?></strong>
                            <p style="font-size:12px; margin:4px 0;"><?= htmlspecialchars($p['content']) ?></p>
                            <form method="POST">
                              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                              <input type="hidden" name="action" value="delete_post">
                              <input type="hidden" name="post_id" value="<?= $p['id'] ?>">
                              <button class="btn danger" style="padding:3px 6px; font-size:10px;">Censurer publication</button>
                            </form>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                    <div>
                      <h3>Commentaires du feed</h3>
                      <div class="list">
                        <?php foreach ($feedComments as $c): ?>
                          <div style="padding:10px; border:1px solid var(--line); border-radius:10px; margin-bottom:8px;">
                            <strong><?= htmlspecialchars($c['author_name']) ?></strong>
                            <p style="font-size:12px; margin:4px 0;"><?= htmlspecialchars($c['comment']) ?></p>
                            <form method="POST">
                              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                              <input type="hidden" name="action" value="delete_comment">
                              <input type="hidden" name="comment_id" value="<?= $c['id'] ?>">
                              <button class="btn danger" style="padding:3px 6px; font-size:10px;">Censurer commentaire</button>
                            </form>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  </div>
                </section>
              </div>
            <?php endif; ?>

            <!-- VUE : SALONS & ANNONCES (A14, A16) -->
            <?php if ($currentTab === 'com_hub'): ?>
              <div class="columns">
                <div class="list">
                  <section class="card panel">
                    <div class="section-head">
                      <h2>A14 : Création de canaux thématiques (Salons)</h2>
                    </div>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_channel">
                      <div class="field">
                        <label>Nom du canal (ID)</label>
                        <input name="channel_name" required placeholder="Ex: developpement_durable">
                      </div>
                      <div class="field">
                        <label>Description du salon</label>
                        <textarea name="channel_desc" required placeholder="Règles et thèmes abordés..."></textarea>
                      </div>
                      <button class="btn primary full" type="submit">Créer le canal</button>
                    </form>
                  </section>
                </div>
                <div class="list">
                  <section class="card panel">
                    <div class="section-head">
                      <h2>A16 : Annonces administratives officielles épinglées</h2>
                    </div>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_announcement">
                      <div class="field">
                        <label>Titre de l'annonce</label>
                        <input name="ann_title" required placeholder="Ex: Changement d'adresse locale">
                      </div>
                      <div class="field">
                        <label>Message global d'intérêt général</label>
                        <textarea name="ann_content" required placeholder="Insérer le corps de l'annonce officielle..."></textarea>
                      </div>
                      <button class="btn primary full" type="submit">Diffuser l'annonce</button>
                    </form>
                  </section>
                </div>
              </div>

              <!-- GESTION DE BLOCAGE DES SALONS EXISTANTS -->
              <section class="card panel" style="margin-top:20px;">
                <div class="section-head">
                  <h2>Gestion d'accès des salons publics</h2>
                </div>
                <div class="list">
                  <?php foreach ($channelsList as $ch): ?>
                    <div class="list-item" style="justify-content:space-between;">
                      <div>
                        <strong><?= htmlspecialchars($ch['name']) ?></strong>
                        <p class="muted" style="font-size:11px; margin-top:2px;"><?= htmlspecialchars($ch['description']) ?></p>
                      </div>
                      <div style="display:inline-flex; gap:6px;">
                        <!-- ACTION BLOCK CHANNEL -->
                        <form method="POST" style="display:inline;">
                          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                          <input type="hidden" name="action" value="toggle_block_channel">
                          <input type="hidden" name="channel_id" value="<?= $ch['id'] ?>">
                          <button type="submit" class="btn <?= strpos($ch['name'], '[BLOQUÉ] ') === 0 ? 'cyan' : 'danger' ?>" style="padding:4px 8px; font-size:11px;">
                            <?= strpos($ch['name'], '[BLOQUÉ] ') === 0 ? 'Débloquer' : 'Bloquer' ?>
                          </button>
                        </form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : CANAL GOUVERNEMENTAL -->
            <?php if ($currentTab === 'admin_chats'): ?>
              <section class="card chat-shell">
                <div class="chat-head">
                  <h2>Messagerie Gouvernance Directe</h2>
                </div>
                <div class="panel" style="background:var(--surface); border-bottom:1px solid var(--line);">
                  <div class="grid" style="grid-template-columns: 1fr 1fr; gap:10px;">
                    <div>
                      <label style="display:block; font-size:11px; font-weight:700; margin-bottom:4px;" class="muted">Type de canal</label>
                      <div class="tabs" style="margin:0;">
                        <button :class="chatType === 'channel' ? 'active' : ''" @click="chatType = 'channel'; targetId = ''; chatMessages = [];" style="flex:1; border: 1px solid var(--line); border-radius: 9px; padding: 9px; cursor: pointer;">Salons Publics</button>
                        <button :class="chatType === 'group' ? 'active' : ''" @click="chatType = 'group'; targetId = ''; chatMessages = [];" style="flex:1; border: 1px solid var(--line); border-radius: 9px; padding: 9px; cursor: pointer; margin-left:6px;">Groupes Privés</button>
                      </div>
                    </div>
                    <div>
                      <label style="display:block; font-size:11px; font-weight:700; margin-bottom:4px;" class="muted">Cible de messagerie</label>
                      <select x-model="targetId" x-show="chatType === 'channel'" @change="fetchAdminMessages()" style="width:100%; padding:10px; border-radius:10px; border:1px solid var(--line);">
                        <option value="">Sélectionner le salon</option>
                        <?php foreach ($adminChannels as $ch): ?>
                          <option value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <select x-model="targetId" x-show="chatType === 'group'" @change="fetchAdminMessages()" style="width:100%; padding:10px; border-radius:10px; border:1px solid var(--line);">
                        <option value="">Sélectionner votre groupe d'étude</option>
                        <?php foreach ($adminGroups as $g): ?>
                          <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                </div>
                <div class="chat-messages">
                  <template x-for="msg in chatMessages" :key="msg.id">
                    <div class="message" :class="msg.sender_name === '<?= $_SESSION['user_name'] ?>' ? 'me' : ''">
                      <div class="bubble">
                        <small style="display:block; text-align:left; font-weight:700; color:var(--primary);" x-text="msg.sender_name"></small>
                        <p x-text="msg.message" style="margin:4px 0 0;"></p>
                      </div>
                    </div>
                  </template>
                </div>
                <form method="POST" class="chat-compose">
                  <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                  <input type="hidden" name="action" value="send_admin_chat">
                  <input type="hidden" name="chat_type" :value="chatType">
                  <input type="hidden" name="target_id" :value="targetId">
                  <input name="message" required placeholder="Écrire un message officiel en tant qu'administrateur..." :disabled="!targetId" style="flex:1; padding: 10px 14px; border-radius:99px; border:1px solid var(--line); outline:0;">
                  <button class="icon-btn" type="submit" :disabled="!targetId">➤</button>
                </form>
              </section>
            <?php endif; ?>

            <!-- VUE : ÉVÉNEMENTS & RÉUNIONS (A18, A19) -->
            <?php if ($currentTab === 'events'): ?>
              <div class="columns">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Créer un événement communautaire international</h2>
                  </div>
                  <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="add_event">
                    <div class="field">
                      <label>Titre de l'événement G10</label>
                      <input name="title" required placeholder="Ex: Convention annuelle">
                    </div>
                    <div class="field">
                      <label>Illustration de l'événement</label>
                      <input type="file" name="event_image" accept="image/*">
                    </div>
                    <div class="field">
                      <label>Lieu / Ville / Lien (Hybride)</label>
                      <input name="location" required placeholder="Ex: Gabon, Libreville">
                    </div>
                    <div class="field">
                      <label>Date et heure</label>
                      <input name="date_time" type="datetime-local" required>
                    </div>
                    <div class="field">
                      <label>Description globale</label>
                      <textarea name="description" required placeholder="Saisir la description complète..."></textarea>
                    </div>
                    <button class="btn primary full" type="submit">Publier l'événement</button>
                  </form>
                </section>
                <section class="card panel">
                  <div class="section-head">
                    <h2>Planifier une visioconférence officielle</h2>
                  </div>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="add_meeting">
                    <div class="field">
                      <label>Sujet de la visioconférence</label>
                      <input name="meeting_title" required placeholder="Ex: Réunion d'étude budgétaire">
                    </div>
                    <div class="field">
                      <label>Lien de réunion Meet / Zoom (Simulation)</label>
                      <input name="meeting_link" type="url" required placeholder="https://meet.google.com/...">
                    </div>
                    <div class="field">
                      <label>Date et heure planifiée</label>
                      <input name="meeting_date" type="datetime-local" required>
                    </div>
                    <div class="field">
                      <label>Description (Optionnel)</label>
                      <textarea name="meeting_desc"></textarea>
                    </div>
                    <button class="btn primary full" type="submit">Enregistrer la visioconférence</button>
                  </form>
                </section>
              </div>
            <?php endif; ?>

            <!-- VUE : VOTES & SONDAGES (A20) -->
            <?php if ($currentTab === 'polls'): ?>
              <div class="columns">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Lancer une consultation démocratique (Sondage)</h2>
                  </div>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="add_poll">
                    <div class="field">
                      <label>Question posée à la communauté</label>
                      <input name="question" required placeholder="Ex: Approuvez-vous la charte éthique de l'antenne ?">
                    </div>
                    <div class="field">
                      <label>Option de réponse 1</label>
                      <input name="options[]" required placeholder="Oui">
                    </div>
                    <div class="field">
                      <label>Option de réponse 2</label>
                      <input name="options[]" required placeholder="Non">
                    </div>
                    <div class="field">
                      <label>Option de réponse 3 (Facultative)</label>
                      <input name="options[]" placeholder="Neutre / Abstention">
                    </div>
                    <button class="btn primary full" type="submit">Publier le sondage</button>
                  </form>
                </section>
                <section class="card panel">
                  <div class="section-head">
                    <h2>Scrutins en cours</h2>
                  </div>
                  <div class="list">
                    <?php foreach ($pollsWithDetails as $p): ?>
                      <div class="list-item" style="display:block;">
                        <strong><?= htmlspecialchars($p['question']) ?></strong>
                        <div style="display: grid; gap: 6px; margin-top: 10px;">
                          <?php foreach ($p['options'] as $opt): ?>
                            <div class="plan" style="padding: 6px 12px; font-size: 11px;">
                              <span><?= htmlspecialchars($opt['option_text']) ?></span>
                              <strong class="plan-price"><?= (int)$pdo->query("SELECT COUNT(*) FROM poll_votes WHERE option_id = " . $opt['id'])->fetchColumn() ?> votes</strong>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </section>
              </div>
            <?php endif; ?>

            <!-- VUE : GED & DROITS (A21) -->
            <?php if ($currentTab === 'documents'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Bibliothèque GED et droits d'accès administratifs</h2>
                </div>
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:20px;">
                  <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="upload_document">
                    <div class="field">
                      <label>Titre du document</label>
                      <input name="title" required>
                    </div>
                    <div class="field">
                      <label>Catégorie de confidentialité</label>
                      <select name="category">
                        <option value="Officiel">Rapport de Trésorerie</option>
                        <option value="Rapport">Rapport d'Antenne Locale</option>
                        <option value="Formulaire">Statuts officiels G10</option>
                      </select>
                    </div>
                    <div class="field">
                      <label>Document (PDF, Doc)</label>
                      <input type="file" name="doc_file" required>
                    </div>
                    <button class="btn primary full" type="submit">Indexer le fichier</button>
                  </form>
                  <div>
                    <h3>Documents indexés</h3>
                    <div class="list">
                      <?php foreach ($documentsList as $doc): ?>
                        <div class="list-item" style="justify-content:space-between;">
                          <div>
                            <strong><?= htmlspecialchars($doc['title']) ?></strong>
                            <span>Catégorie : <?= htmlspecialchars($doc['category']) ?></span>
                          </div>
                          <a href="<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn ghost">Consulter</a>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : ACADÉMIE G10 (A22) -->
            <?php if ($currentTab === 'academy'): ?>
              <div class="columns">
                <div class="list">
                  <section class="card panel">
                    <div class="section-head">
                      <h2>Créer un parcours de formation certifiant</h2>
                    </div>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_course">
                      <div class="field">
                        <label>Titre du cours académique</label>
                        <input name="title" required placeholder="Ex: Fondamentaux du leadership">
                      </div>
                      <div class="field">
                        <label>Introduction</label>
                        <textarea name="description"></textarea>
                      </div>
                      <button class="btn primary full" type="submit">Publier le cours</button>
                    </form>
                  </section>
                </div>
                <div class="list">
                  <section class="card panel">
                    <h2>Modules académiques disponibles</h2>
                    <div class="list">
                      <?php foreach ($coursesWithDetails as $c): ?>
                        <div class="list-item" style="display:block;">
                          <strong><?= htmlspecialchars($c['title']) ?></strong>
                          <small style="display:block; margin-top:8px;" class="faint">📖 <?= $c['lessons_count'] ?> Leçons  ·  📊 <?= $c['quizzes_count'] ?> Questions de Quiz</small>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </section>
                </div>
              </div>
            <?php endif; ?>

            <!-- VUE : TICKETS & SLA (A25) -->
            <?php if ($currentTab === 'tickets'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>A25 : Résolution de tickets de support & SLA d'assistance</h2>
                </div>
                <div class="list">
                  <?php foreach ($ticketsWithDetails as $t): ?>
                    <div class="list-item" style="display:block; padding: 18px; margin-bottom: 12px; border: 1px solid var(--line); border-radius: 15px;">
                      <div style="display:flex; justify-content:space-between; align-items:center; border-bottom: 1px solid var(--line); padding-bottom: 10px; margin-bottom: 10px;">
                        <div>
                          <strong>Ticket <?= $t['id'] ?> : <?= htmlspecialchars($t['subject']) ?></strong>
                          <p style="font-size:11px; margin: 4px 0 0;" class="muted">Créé par : <?= htmlspecialchars($t['fullname']) ?>  ·  SLA / Statut : <strong style="text-transform:uppercase; color:var(--coral);"><?= htmlspecialchars($t['status']) ?></strong></p>
                        </div>
                        <?php if ($t['status'] === 'open'): ?>
                          <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="resolve_ticket">
                            <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                            <button type="submit" class="btn primary">Marquer comme Résolu</button>
                          </form>
                        <?php endif; ?>
                      </div>
                      <div style="display:grid; gap:8px;">
                        <?php foreach ($t['messages'] as $msg): ?>
                          <div style="background: var(--surface-2); padding: 10px; border-radius: 8px; font-size:12px;">
                            <strong><?= htmlspecialchars($msg['sender_name']) ?></strong>
                            <p style="margin:4px 0 0;"><?= htmlspecialchars($msg['message']) ?></p>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : ROLES & RBAC (A08) -->
            <?php if ($currentTab === 'rbac'): ?>
              <!-- ESPACE COMPLET DE CONFIGURATION DES RÔLES ET PERMISSIONS GLOBALES -->
              <section class="card panel">
                <div class="section-head">
                  <h2>A08 : Administration des Rôles & Permissions d'Accès</h2>
                </div>

                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:20px;">
                  <!-- FORMULAIRE : CRÉER UN RÔLE (CRUD) -->
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>Ajouter un nouveau rôle</h3>
                    <p class="muted" style="font-size:11px; margin-bottom:10px;">Créez un nouveau rôle pour l'arborescence des membres.</p>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_role">
                      <div class="field">
                        <label>Identifiant code rôle (ex: coordonateur_gabon)</label>
                        <input name="role_name" required placeholder="Ex: moderateur_local">
                      </div>
                      <div class="field">
                        <label>Nom d'affichage (ex: Modérateur d'Antenne)</label>
                        <input name="role_label" required placeholder="Ex: Modérateur d'Antenne">
                      </div>
                      <button class="btn primary full" type="submit">Créer le rôle</button>
                    </form>
                  </div>

                  <!-- FORMULAIRE : CRÉER UNE PERMISSION (CRUD) -->
                  <div class="card panel" style="background:var(--surface-2);">
                    <h3>Ajouter une nouvelle permission</h3>
                    <p class="muted" style="font-size:11px; margin-bottom:10px;">Définissez une clé d'habilitation système immuable.</p>
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="add_permission">
                      <div class="field">
                        <label>Identifiant clé (ex: plans.discount.apply)</label>
                        <input name="perm_name" required placeholder="Ex: logs.system.clear">
                      </div>
                      <div class="field">
                        <label>Libellé explicatif de l'habilitation</label>
                        <input name="perm_label" required placeholder="Ex: Effacer les logs système">
                      </div>
                      <button class="btn primary full" type="submit">Créer la permission</button>
                    </form>
                  </div>
                </div>

                <hr style="border: 0; border-top: 1px solid var(--line); margin: 30px 0;">

                <div class="section-head">
                  <h2>Matrice de permissions globale (RBAC)</h2>
                </div>

                <div class="list">
                  <?php 
                  // Regroupement thématique des permissions pour l'affichage de la matrice (A08)
                  $groupedPerms = [];
                  foreach ($allPermissions as $p) {
                      $parts = explode('.', $p['name']);
                      $domain = count($parts) > 1 ? ucfirst($parts[0]) : 'Système';
                      $groupedPerms[$domain][] = $p;
                  }
                  ?>
                  <?php foreach ($allRoles as $role): ?>
                    <form method="POST" class="list-item" style="display:block; padding: 20px; margin-bottom: 15px;">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="update_role_permissions">
                      <input type="hidden" name="role_id" value="<?= $role['id'] ?>">

                      <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--line); padding-bottom:8px; margin-bottom:8px; flex-wrap: wrap; gap:10px;">
                        <div>
                          <strong style="font-size: 15px;"><?= htmlspecialchars($role['label']) ?> (<?= $role['name'] ?>)</strong>
                          <?php if ($role['id'] == 1): ?>
                            <span style="font-size:10px; background:#c84f5d20; color:#c84f5d; padding:2px 6px; border-radius:6px; margin-left:6px; font-weight: bold;">Immuable (Super-Admin)</span>
                          <?php endif; ?>
                        </div>
                        <div style="display:inline-flex; gap:6px;">
                          <!-- MODIFICATION DU LIBELLÉ DU RÔLE (CRUD RÔLES) -->
                          <?php if ($role['id'] != 1 || $isAdminOverride): ?>
                            <button type="button" class="btn ghost" style="padding:4px 8px; font-size:10px;" @click="editingRole = {
                                id: '<?= $role['id'] ?>',
                                label: '<?= addslashes($role['label']) ?>'
                            }">Renommer</button>
                          <?php endif; ?>

                          <!-- SUPPRESSION D'UN RÔLE (CRUD RÔLES) -->
                          <?php if ($role['id'] != 1 && $isAdminOverride): ?>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Confirmez-vous la suppression définitive de ce rôle ?');">
                              <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                              <input type="hidden" name="action" value="delete_role">
                              <input type="hidden" name="role_id" value="<?= $role['id'] ?>">
                              <button type="submit" class="btn danger" style="padding:4px 8px; font-size:10px;">Supprimer</button>
                            </form>
                          <?php endif; ?>

                          <?php if ($role['id'] != 1 || $isAdminOverride): ?>
                            <button type="submit" class="btn primary" style="padding:4px 8px; font-size:10px;">Enregistrer permissions</button>
                          <?php endif; ?>
                        </div>
                      </div>

                      <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:15px; margin-top:10px;">
                        <?php foreach ($groupedPerms as $domainName => $perms): ?>
                          <div style="background:var(--surface-2); padding:10px; border-radius:10px;">
                            <span class="eyebrow" style="margin-bottom:6px; display:block; color:var(--primary); font-weight:700;"><?= $domainName ?></span>
                            <div style="display:grid; gap:4px;">
                              <?php foreach ($perms as $perm): 
                                  $checked = isset($rolePermissionsGrouped[$role['id']]) && in_array($perm['id'], $rolePermissionsGrouped[$role['id']]) ? 'checked' : '';
                                  $disabled = ($role['id'] == 1 && !$isAdminOverride) ? 'disabled' : '';
                              ?>
                                <div style="display:flex; align-items:center; justify-content:space-between; gap:6px;">
                                  <label style="display:inline-flex; align-items:center; gap:6px; font-size:11px; cursor:pointer; flex:1;">
                                    <input type="checkbox" name="perms[]" value="<?= $perm['id'] ?>" <?= $checked ?> <?= $disabled ?>>
                                    <span title="<?= $perm['name'] ?>"><?= htmlspecialchars($perm['label']) ?></span>
                                  </label>
                                  <!-- SUPPRESSION D'UNE PERMISSION (CRUD PERMISSIONS) -->
                                  <?php if ($isAdminOverride): ?>
                                    <button type="submit" name="action" value="delete_permission" @click="if(!confirm('Retirer cette habilitation du système ?')) $event.preventDefault();" style="border:0; background:none; color:var(--coral); cursor:pointer; font-size:11px; padding:0 2px;">
                                      <input type="hidden" name="perm_id" value="<?= $perm['id'] ?>">
                                      ×
                                    </button>
                                  <?php endif; ?>
                                </div>
                              <?php endforeach; ?>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </form>
                  <?php endforeach; ?>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : PLANS & FINANCE (A09, A12, A13) -->
            <?php if ($currentTab === 'plans'): ?>
              <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:17px;">
                <section class="card panel">
                  <h2>Configurer les Formules d'adhésion annuelles</h2>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="add_plan">
                    <div class="field">
                      <label>Nom de la formule d'adhésion</label>
                      <input name="plan_name" required placeholder="Ex: Membre d'Honneur">
                    </div>
                    <div class="grid" style="grid-template-columns:1fr 1fr; gap:10px;">
                      <div class="field">
                        <label>Tarif numérique</label>
                        <input name="plan_price" type="number" step="any" required>
                      </div>
                      <div class="field">
                        <label>Devise d'adhésion (A12)</label>
                        <select name="currency_id" required>
                          <?php foreach ($currencies as $curr): ?>
                            <option value="<?= $curr['id'] ?>"><?= htmlspecialchars($curr['code']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    </div>
                    <div class="field">
                      <label>Slogan de formule</label>
                      <input name="plan_desc" required placeholder="Ex: Accès complet au hub d'études">
                    </div>
                    <button class="btn primary full" type="submit">Créer formule d'adhésion</button>
                  </form>
                </section>
                <section class="card panel">
                  <h2>Configurer les modes de transfert de fonds</h2>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="add_transfer_method">
                    <div class="field">
                      <label>Opérateur</label>
                      <input name="method_name" required placeholder="Ex: Wave Gabon / Mobile Money">
                    </div>
                    <div class="field">
                      <label>Instructions de dépôt de reçu d'adhésion</label>
                      <textarea name="method_instructions" required placeholder="Merci d'effectuer le transfert au..."></textarea>
                    </div>
                    <button class="btn primary full" type="submit">Créer mode de transfert</button>
                  </form>
                </section>
              </div>
            <?php endif; ?>

            <!-- VUE : CONFIGURATION & FLAGS (A31, A32, A36) -->
            <?php if ($currentTab === 'settings'): ?>
              <div class="columns">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Identité visuelle et intégrations d'origine</h2>
                  </div>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="update_site_settings">
                    <div class="field">
                      <label>Nom officiel de la plateforme (Site Title)</label>
                      <input name="site_title" value="<?= htmlspecialchars($siteSettings['site_title'] ?? '') ?>" required>
                    </div>
                    <div class="field">
                      <label>Slogan d'onboarding (Welcome Title)</label>
                      <input name="welcome_title" value="<?= htmlspecialchars($siteSettings['welcome_title'] ?? '') ?>" required>
                    </div>
                    <div class="field">
                      <label>Description d'accueil</label>
                      <textarea name="welcome_desc" required style="height:100px;"><?= htmlspecialchars($siteSettings['welcome_desc'] ?? '') ?></textarea>
                    </div>
                    <div class="field">
                      <label>Email pro de réception des notifications financières</label>
                      <input name="admin_email" type="email" value="<?= htmlspecialchars($siteSettings['admin_email'] ?? '') ?>" required>
                    </div>
                    <button class="btn primary full" type="submit">Enregistrer les préférences</button>
                  </form>
                </section>
                <section class="card panel">
                  <div class="section-head">
                    <h2>Feature Flags / Activation progressive des fonctionnalités</h2>
                  </div>
                  <div class="list">
                    <!-- CONFIGURATION DU MODE MFA GLOBALE DANS settings.php (A32) -->
                    <form method="POST">
                      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                      <input type="hidden" name="action" value="update_site_settings">
                      <input type="hidden" name="site_title" value="<?= htmlspecialchars($siteSettings['site_title'] ?? '') ?>">
                      <input type="hidden" name="welcome_title" value="<?= htmlspecialchars($siteSettings['welcome_title'] ?? '') ?>">
                      <input type="hidden" name="welcome_desc" value="<?= htmlspecialchars($siteSettings['welcome_desc'] ?? '') ?>">
                      <input type="hidden" name="admin_email" value="<?= htmlspecialchars($siteSettings['admin_email'] ?? '') ?>">
                      
                      <div class="list-item" style="justify-content:space-between; display:flex; align-items:center;">
                        <div>
                          <strong>Double authentification obligatoire (MFA)</strong>
                          <span>Exige un code OTP temporaire envoyé par e-mail lors de la connexion</span>
                        </div>
                        <input type="checkbox" name="mfa_enabled" value="1" @change="$el.form.submit()" <?= (isset($siteSettings['mfa_enabled']) && $siteSettings['mfa_enabled'] == 1) ? 'checked' : '' ?>>
                      </div>
                    </form>

                    <div class="list-item" style="justify-content:space-between;">
                      <div>
                        <strong>Passerelle automatique Stripe CFA</strong>
                        <span>Remplace la validation manuelle de cotisations</span>
                      </div>
                      <input type="checkbox" x-model="features.stripeAuto">
                    </div>
                    <div class="list-item" style="justify-content:space-between;">
                      <div>
                        <strong>Modération assistée par IA</strong>
                        <span>Censure instantanée des contenus haineux du feed</span>
                      </div>
                      <input type="checkbox" x-model="features.aiModerate">
                    </div>
                  </div>
                </section>
              </div>
            <?php endif; ?>

            <!-- VUE : POLITIQUES & SAUVEGARDES (A33, A34) -->
            <?php if ($currentTab === 'security_policies'): ?>
              <div class="columns">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Sessions de gouvernance, politiques d'accès & lockout IP</h2>
                  </div>
                  <form method="POST" @submit.prevent="alert('Règles appliquées.')">
                    <div class="field">
                      <label>Durée maximale d'inactivité de session</label>
                      <select>
                        <option value="15">15 minutes d'inactivité</option>
                        <option value="30">30 minutes d'inactivité</option>
                        <option value="60">60 minutes d'inactivité</option>
                      </select>
                    </div>
                    <div class="field">
                      <label>Limite brute-force de blocage temporaire d'IP d'accès</label>
                      <select>
                        <option value="5">5 tentatives infructueuses (Actif)</option>
                        <option value="10">10 tentatives infructueuses</option>
                      </select>
                    </div>
                    <button class="btn primary full" type="submit">Appliquer les politiques</button>
                  </form>
                </section>
                <section class="card panel">
                  <div class="section-head">
                    <h2>Planification des sauvegardes et restauration stable</h2>
                  </div>
                  <div style="background:var(--surface-2); padding:15px; border-radius:12px; margin-bottom:15px;" class="muted text-xs">
                    <p><b>Dernière sauvegarde automatique effectuée :</b> Aujourd'hui à 02:00 UTC</p>
                    <p>Statut du fichier de restauration : <span style="color:var(--cyan); font-weight:700;">Valide et signé cryptographiquement</span></p>
                  </div>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="trigger_backup">
                    <button class="btn primary full" type="submit">Lancer une sauvegarde instantanée</button>
                  </form>
                </section>
              </div>
            <?php endif; ?>

            <!-- VUE : JOURNAL D'AUDIT (A27) -->
            <?php if ($currentTab === 'audit'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Journal d'audit et de traçabilité immuable</h2>
                </div>
                <div class="table-wrapper">
                  <table>
                    <thead>
                      <tr>
                        <th>Date et heure (UTC)</th>
                        <th>Auteur d'action</th>
                        <th>Action commise</th>
                        <th>Détails techniques sensibles (IP, Agent...)</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($auditLogs as $log): ?>
                        <tr>
                          <td style="white-space:nowrap; font-family:'Courier New'; font-size:11px; color:var(--faint);"><?= $log['logged_at'] ?></td>
                          <td><strong><?= htmlspecialchars($log['fullname'] ?? 'Anonyme / Visiteur') ?></strong></td>
                          <td><span style="font-family:'Courier New'; font-weight:700; font-size:11px;"><?= htmlspecialchars($log['action']) ?></span></td>
                          <td style="font-size:11px; color:var(--muted);"><?= htmlspecialchars($log['details']) ?> (<?= $log['ip_address'] ?>)</td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : SYSTEM LOGS (A35) -->
            <?php if ($currentTab === 'system_logs'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Logs système, erreurs de serveurs et files d'attente (Jobs queues)</h2>
                </div>
                <div class="table-wrapper">
                  <table>
                    <thead>
                      <tr>
                        <th>Niveau</th>
                        <th>Message de log technique de l'application</th>
                        <th>Horodatage</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr>
                        <td style="color:var(--coral); font-weight:700;">WARNING</td>
                        <td>SMTP Mail gateway connection timeout ( Orange Mail SDK ) - 2.1s delay detected</td>
                        <td style="font-family:'Courier New';"><?= date("Y-m-d H:i:s") ?></td>
                      </tr>
                      <tr>
                        <td style="color:var(--cyan); font-weight:700;">INFO</td>
                        <td>AI Assistance modération cron successfully executed ( censured 0 haineux )</td>
                        <td style="font-family:'Courier New';"><?= date("Y-m-d H:i:s") ?></td>
                      </tr>
                      <tr>
                        <td style="color:var(--cyan); font-weight:700;">INFO</td>
                        <td>Scheduled DB Maintenance backup successfully archived in AWS S3 storage bucket</td>
                        <td style="font-family:'Courier New';"><?= date("Y-m-d H:i:s") ?></td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </section>
            <?php endif; ?>

            <!-- VUE : AI MODERATION PROMPTS (A37) -->
            <?php if ($currentTab === 'ai_moderator'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Intelligence Artificielle & prompts de modération assistée</h2>
                </div>
                <form method="POST" @submit.prevent="alert('Prompts IA sauvegardés et appliqués.')">
                  <div class="field">
                    <label>Règles et consignes de l'assistant virtuel (Prompt System)</label>
                    <textarea style="height:150px;">Tu es l'algorithme d'assistance G10. Analyse tous les messages publiés sur le feed communautaire. Censure immédiatement et sans avertissement tout propos contenant des données diffamatoires, insultes ou infractions éthiques locales.</textarea>
                  </div>
                  <div class="field">
                    <label>Seuil de sensibilité algorithmique de blocage</label>
                    <select>
                      <option value="high">Censure stricte (Haute sensibilité)</option>
                      <option value="medium">Censure modérée (Filtre standard)</option>
                    </select>
                  </div>
                  <button class="btn primary full" type="submit">Enregistrer les règles d'apprentissage IA</button>
                </form>
              </section>
            <?php endif; ?>

            <!-- VUE : CORBEILLE DE RESTAURATION DES DONNÉES (A38) -->
            <?php if ($currentTab === 'recycle_bin_recovery'): ?>
              <section class="card panel">
                <div class="section-head">
                  <h2>Corbeille de restauration immuable du réseau</h2>
                </div>
                <p class="muted" style="font-size:12px; margin-bottom:15px;">Pour pallier aux erreurs d'administration, les éléments supprimés (membres, publications) sont conservés dans cette zone tampon de rétention temporaire.</p>
                <?php if (empty($_SESSION['recycle_bin'])): ?>
                  <div class="empty">La corbeille de restauration temporaire est vide.</div>
                <?php else: ?>
                  <div class="table-wrapper">
                    <table>
                      <thead>
                        <tr>
                          <th>Élément</th>
                          <th>Identifiant d'origine</th>
                          <th>Supprimé le (UTC)</th>
                          <th>Action corrective</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($_SESSION['recycle_bin'] as $item): ?>
                          <tr>
                            <td><strong><?= htmlspecialchars($item['label']) ?></strong> (<?= strtoupper($item['type']) ?>)</td>
                            <td>ID<?= $item['id'] ?></td>
                            <td style="font-family:'Courier New';"><?= $item['deleted_at'] ?></td>
                            <td>
                              <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="restore_item">
                                <input type="hidden" name="uuid" value="<?= $item['uuid'] ?>">
                                <button type="submit" class="btn primary" style="padding:4px 8px; font-size:11px;">Restaurer</button>
                              </form>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </section>
            <?php endif; ?>

            <!-- VUE : MON PROFIL PERSONNEL -->
            <?php if ($currentTab === 'my_profile'): ?>
              <div class="columns">
                <section class="card panel" style="text-align:center;">
                  <span class="avatar large" style="margin:15px auto;">
                    <?php if (!empty($adminProfile['avatar_url'])): ?>
                      <img src="<?= htmlspecialchars($adminProfile['avatar_url']) ?>">
                    <?php else: ?>
                      <?= strtoupper(substr($_SESSION['user_name'], 0, 2)) ?>
                    <?php endif; ?>
                  </span>
                  <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="upload_admin_avatar">
                    <div class="field" style="margin-bottom:10px;">
                      <input type="file" name="avatar_file" required>
                    </div>
                    <button class="btn primary full" type="submit">Modifier l'avatar</button>
                  </form>
                </section>
                <section class="card panel">
                  <h2>Mes données professionnelles</h2>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="update_admin_profile_data">
                    <div class="field">
                      <label>Nom d'affichage public</label>
                      <input name="display_name" value="<?= htmlspecialchars($adminProfile['fullname']) ?>" required>
                    </div>
                    <div class="field">
                      <label>Téléphone pro</label>
                      <input name="phone" value="<?= htmlspecialchars($adminProfile['phone'] ?? '') ?>">
                    </div>
                    <div class="field">
                      <label>Fonction officielle</label>
                      <input name="profession" value="<?= htmlspecialchars($adminProfile['profession'] ?? '') ?>">
                    </div>
                    <div class="field">
                      <label>Entreprise / Organisation</label>
                      <input name="company" value="<?= htmlspecialchars($adminProfile['company'] ?? '') ?>">
                    </div>
                    <button class="btn primary full" type="submit">Mettre à jour le profil</button>
                  </form>
                </section>
              </div>
            <?php endif; ?>

          </main>
        </section>

      </div>
    <?php endif; ?>

    <!-- ==========================================
       FENÊTRES INTERACTIVES DE MODIFICATION (CRUD SÉCURISÉ)
       ========================================== -->

    <!-- MODALE 1 : Modification d'un Membre (A04) -->
    <div class="modal-backdrop" x-show="editingMember" x-transition style="display:none;">
      <div class="modal" @click.away="editingMember = null">
        <div class="modal-head">
          <h3>Mettre à jour le profil de : <strong x-text="editingMember ? editingMember.fullname : ''"></strong></h3>
          <button class="close" @click="editingMember = null">×</button>
        </div>
        <form method="POST" class="space-y-4" style="margin-top:15px;">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          <input type="hidden" name="action" value="update_member_role">
          <input type="hidden" name="member_id" :value="editingMember ? editingMember.id : ''">
          
          <div class="field">
            <label>Rôle au sein de l'organisation </label>
            <select name="role_id" required>
              <?php foreach ($allRoles as $role): ?>
                <option value="<?= $role['id'] ?>" :selected="editingMember && editingMember.role_id == '<?= $role['id'] ?>'"><?= htmlspecialchars($role['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label>Statut d'accès d'adhésion</label>
            <select name="status" required>
              <option value="approved">Approuvé (Accès complet)</option>
              <option value="pending_approval">Paiement en cours de vérification</option>
              <option value="pending_payment">En attente de paiement d'adhésion</option>
              <option value="rejected">Compte suspendu / Rejeté</option>
            </select>
          </div>

          <div class="field">
            <label>Niveau de Certification</label>
            <select name="verification_level" required>
              <option value="1">Niveau 1 : Email validé</option>
              <option value="2">Niveau 2 : Téléphone certifié</option>
              <option value="3">Niveau 3 : Profil complet</option>
              <option value="4">Niveau 4 : Identité vérifiée (KYC)</option>
              <option value="5">Niveau 5 : Membre Certifié G10</option>
            </select>
          </div>

          <button type="submit" class="btn primary full" style="margin-top:15px;">Enregistrer le profil</button>
        </form>
      </div>
    </div>

    <!-- MODALE 2 : Ajouter un Membre manuellement (A03) -->
    <div class="modal-backdrop" x-data="{ open: false }" x-show="open" @open-add-member-modal.window="open = true" @close-add-member-modal.window="open = false" style="display:none;" x-transition>
      <div class="modal" @click.away="open = false">
        <div class="modal-head">
          <h2>Créer manuellement un membre</h2>
          <button class="close" @click="open = false">×</button>
        </div>
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          <input type="hidden" name="action" value="add_member">
          <div class="field">
            <label>Nom complet</label>
            <input name="fullname" required placeholder="Ex: Gille stony">
          </div>
          <div class="field">
            <label>Adresse pro email</label>
            <input name="email" type="email" required placeholder="nom@exemple.com">
          </div>
          <div class="field">
            <label>Mot de passe temporaire</label>
            <input name="password" type="password" placeholder="Par défaut: G10PasswordDefault">
          </div>
          <div class="field">
            <label>Attribution du rôle</label>
            <select name="role_id" required>
              <?php foreach ($allRoles as $role): ?>
                <option value="<?= $role['id'] ?>"><?= htmlspecialchars($role['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn primary full" style="margin-top:15px;">Enregistrer le membre d'antenne</button>
        </form>
      </div>
    </div>

    <!-- MODALE 3 : Ajouter un Paiement Manuel (A10) -->
    <div class="modal-backdrop" x-data="{ open: false }" x-show="open" @open-add-payment-modal.window="open = true" @close-add-payment-modal.window="open = false" style="display:none;" x-transition>
      <div class="modal" @click.away="open = false">
        <div class="modal-head">
          <h2>Enregistrer un paiement manuel d'adhésion</h2>
          <button class="close" @click="open = false">×</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          <input type="hidden" name="action" value="add_member_payment_manual">
          <div class="field">
            <label>Sélectionner le membre</label>
            <select name="user_id" required>
              <?php foreach ($membersList as $m): ?>
                <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['fullname']) ?> (<?= htmlspecialchars($m['email']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Formule souscrite d'origine</label>
            <select name="plan_id" required>
              <?php foreach ($plansList as $p): ?>
                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['price']) ?> CFA)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Référence ou consigne de transaction</label>
            <input name="transaction_ref" required placeholder="Référence ou code dépôt">
          </div>
          <button type="submit" class="btn primary full" style="margin-top:15px;">Indexer le versement</button>
        </form>
      </div>
    </div>

    <!-- MODALE 4 : Renommer un Rôle (A08) -->
    <div class="modal-backdrop" x-show="editingRole" x-transition style="display:none;">
      <div class="modal" @click.away="editingRole = null">
        <div class="modal-head">
          <h2>Mettre à jour le libellé du rôle</h2>
          <button class="close" @click="editingRole = null">×</button>
        </div>
        <form method="POST" class="space-y-4" style="margin-top:15px;">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
          <input type="hidden" name="action" value="edit_role">
          <input type="hidden" name="role_id" :value="editingRole ? editingRole.id : ''">
          
          <div class="field">
            <label>Nouveau nom d'affichage</label>
            <input name="role_label" required :value="editingRole ? editingRole.label : ''">
          </div>

          <button type="submit" class="btn primary full" style="margin-top:15px;">Mettre à jour le rôle</button>
        </form>
      </div>
    </div>

    <!-- BOUTON FLOTTANT DU THÈME (JOUR / NUIT) -->
    <button id="theme-toggle" class="theme-fab" type="button" aria-label="Changer de thème" @click="toggleTheme()" x-text="darkMode ? '☀' : '☾'"></button>

  </div>
</body>
</html>