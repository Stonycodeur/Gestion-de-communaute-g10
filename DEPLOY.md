# G10 International Community - démarrage et mise en ligne

## Développement local (une seule commande)
Prérequis : PHP 8.2+ (extensions `pdo_mysql`, `mbstring`, `fileinfo`, `zlib`), MySQL/MariaDB (WampServer convient), Node 18+.
1. Base : créez `g10_community` (utf8mb4_unicode_ci) puis importez **un seul fichier** : `api/database/g10_community_nouvelle_base.sql` (structure complète + données de référence, déjà à jour de toutes les migrations).
2. `api/.env` : copiez `api/.env.example` (en local : `APP_ENV=local`, identifiants MySQL).
3. Lancez : **`npm install`** puis **`npm run dev`** à la racine (ou double-clic sur `start-dev.bat` sous Windows). Cela exécute les migrations, démarre l'API PHP et le site, et ouvre http://localhost:5173.
   - En développement le site appelle `/api` en relatif : Vite relaie vers PHP (aucun problème de CORS, quelle que soit l'adresse : localhost, 127.0.0.1 ou IP du réseau local pour tester sur téléphone).
4. Premier super-administrateur : `php api/create_user.php` (rôle `super_admin`).

## Mise en ligne (production)
1. **Base neuve** : importez `api/database/g10_community_nouvelle_base.sql` (un seul fichier, une seule fois). **Base existante** : lancez `php api/database/migrate.php` (idempotent) après chaque mise à jour du code : il ajoute uniquement ce qui manque.
2. **API** (DocumentRoot = `api/public`) : `api/.env` avec `APP_ENV=production`, `APP_DEBUG=false`, `CORS_ORIGIN=https://votre-domaine.com` (plusieurs origines séparées par des virgules), `APP_URL=https://votre-domaine.com`, identifiants MySQL, SMTP. HTTPS obligatoire.
3. **Site** : `cd web && npm install && npm run build`, puis publiez `web/dist/` à la racine du domaine.
   - Même domaine que l'API (reverse proxy `/api` → PHP) : laissez `VITE_API_URL` vide.
   - API sur un autre domaine : `web/.env.production` avec `VITE_API_URL=https://api.votre-domaine.com`.
   - Le `.htaccess` fourni gère les routes (Apache). Nginx : `try_files $uri /index.html;`.
4. `api/storage/private` (documents, preuves, pièces jointes, **sauvegardes**) : inscriptible par PHP, hors du DocumentRoot, inclus dans vos sauvegardes serveur.

## Tâches planifiées : intégrées
Sauvegardes planifiées, envoi des invitations/rappels, purge (sauvegardes et corbeille à 90 jours), messages éphémères et nettoyage des salles s'exécutent **dans l'application** (toutes les ~45 s tant qu'au moins une personne l'utilise) : aucune commande à lancer. Pour qu'elles tournent même sans visiteur, vous pouvez en plus planifier `php api/cron/run_backups.php` toutes les 5 minutes (facultatif). Suivi et exécution manuelle : « Sauvegardes & restauration » → « Tâches système ».
Les heures de planification suivent le **fuseau de la communauté** (« Langues & fuseaux »).

## Visioconférence intégrée (sans service externe)
Chaque réunion (planifiée ou instantanée) a sa salle dans l'application (`/room/<code>`), en WebRTC entre participants (maillage : idéal jusqu'à ~8 personnes). La signalisation passe par votre API. Exigences : **HTTPS** (caméra/micro bloqués sinon, sauf localhost) et, pour traverser tous les réseaux, un serveur **STUN/TURN** à vous : `INSERT INTO app_settings(setting_key,setting_value) VALUES('ice_servers','[{"urls":"turn:turn.votre-domaine.com:3478","username":"u","credential":"p"}]') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);` (par défaut : STUN public pour la découverte réseau uniquement ; aucun flux média ne transite par un tiers).

## Langues
« Langues & fuseaux » : ajoutez une langue, cliquez « Synchroniser le catalogue » (≈ 1 100 textes), traduisez à l'écran ou exportez/importez un fichier JSON (traduction externe). L'anglais est fourni pour les textes principaux. Les membres choisissent leur langue (connexion, en-tête, paramètres) : le site bascule instantanément.

## Ajouter une fonctionnalité avec ses permissions
Ajoutez UNE ligne à `permissionCatalog()` (`api/src/core.php`) : la permission est enregistrée automatiquement et apparaît dans « Rôles & permissions ». Protégez la route avec `requirePerm($user, 'ma.permission')` ; les routes d'administration historiques sont déjà filtrées par `routePermissionFor()`.

## Tests
`cd web && npm run test:smoke` (API démarrée + comptes de test) : 44 vérifications d'écrans, de la recherche, des langues et des dialogues contre l'API réelle.

## Avant l'ouverture
Révoquez tout mot de passe/secret présent dans d'anciens fichiers, testez `GET /api/health`, la connexion, l'envoi d'un e-mail, une réunion à deux navigateurs, une sauvegarde puis une restauration d'essai, et sauvegardez la base.

## E-mails (modèle HTML + PDF)
Renseignez `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM`, `MAIL_FROM_NAME` et `APP_URL` dans `api/.env`. Les e-mails reprennent les couleurs de la communauté (réglages `brand_primary`, `brand_secondary`, `community_name`, `support_email`). Seuls trois e-mails portent un récapitulatif, joint en PDF : compte validé, décision d'adhésion, reçu de paiement. Sans SMTP configuré, les rappels sont envoyés dans l'application et les invitations restent en attente.

## Images téléversées (favicon, image de connexion)
Elles sont servies sous `/api/uploads/...` : aucun réglage de proxy supplémentaire n'est nécessaire (seul `/api` doit être relayé vers PHP).

## Droits, hiérarchie et comptes
Un administrateur ne voit ni ne gère les comptes de niveau égal ou supérieur ; le super-administrateur gère tout, sauf la suppression de son propre compte. Toute personne disposant d'au moins un droit d'administration délégué accède à l'espace d'administration, limité à ces droits (« Rôles & permissions »).

## Personnalisation par chaque utilisateur
Le menu de la photo de profil (en haut à droite) donne accès à : Mon profil, Ma carte membre (droit « Voir sa carte membre »), Mes paramètres et mon compte, **Personnaliser** (mode, couleur, densité, arrondis, taille du texte, menu latéral, contraste, animations, sonnerie y compris un son personnel de 7 Mo maximum, langue), Synchronisation, Installer l'application, Thème et Déconnexion. Ces réglages sont personnels : ils ne dépendent pas des « Paramètres système » gérés par l'administration.

## Identité de la communauté
« Paramètres système » : nom de la communauté, **logo** (affiché dans la barre latérale à la place de tout texte écrit en dur), favicon, image de connexion et couleurs. Pour proposer l'application mobile : renseignez `mobile_app_url`, `ios_app_url` et `android_app_url` dans `app_settings`.

## Dépôt GitHub
Le dossier du projet est prêt à être versionné (`.gitignore` fourni, intégration continue dans `.github/workflows/ci.yml`). Ne publiez jamais `api/.env`.
