# API PHP + MySQL
API minimale pour démarrage local. PHP 8.2+ et extensions PDO/PDO_MySQL nécessaires.
- `GET /api/health`
- `POST /api/auth/login` avec `{ "email": "...", "password": "..." }`
- `GET /api/admin/dashboard` avec `Authorization: Bearer <token>`

Pour créer un premier utilisateur, générez un hash avec :
`php -r "echo password_hash('VotreMotDePasseFort', PASSWORD_DEFAULT), PHP_EOL;"`
Puis insérez le compte via phpMyAdmin dans `users` avec `role='super_admin'`, `status='active'`.
Ne réutilisez pas cet exemple de mot de passe. Configurez les sessions HTTPS, limitation de tentatives, validation email/MFA, protection CSRF si cookies, journalisation et politique de conservation avant la production.

## Étape 2 - authentification réelle
Routes ajoutées :
- `POST /api/auth/register` : demande de compte membre, statut initial `pending`.
- `POST /api/auth/login` : vérification du hash du mot de passe et création d'une session 12 heures.
- `GET /api/auth/me` : retourne l'utilisateur correspondant au jeton Bearer valide.
- `POST /api/auth/logout` : révoque la session côté serveur.
- `GET /api/admin/dashboard` : exemple de route réservée aux rôles admin.

Créer le premier administrateur depuis le terminal dans le dossier `api` : `php create_user.php`. Cet utilitaire est CLI uniquement et ne doit pas être exécuté via le navigateur. Les nouvelles inscriptions restent `pending` jusqu'à activation en base par un administrateur.

Limites à traiter avant production : limitation des tentatives de connexion, vérification d'adresse e-mail, flux sécurisé de réinitialisation du mot de passe, journalisation complète, tests de permissions pour chaque route et HTTPS obligatoire.


### Académie (étape 9)
- `GET /api/courses` : catalogue publié du membre connecté.
- `GET /api/courses/{id}` : détail, leçons et progression de l'utilisateur.
- `POST /api/courses/{id}/enroll` : inscription à une formation publiée.
- `POST /api/courses/{id}/lessons/{lessonId}/complete` : valider une leçon inscrite.
- `GET /api/my/courses` : formations de l'utilisateur et progression.
- `GET /api/my/certificates` : certificats de l'utilisateur.
- `GET /api/admin/courses`, `POST /api/admin/courses`, `PATCH /api/admin/courses/{id}/status` : gestion administrative des formations.

Les routes admin exigent une session avec rôle autorisé. Le contenu des leçons doit être ajouté directement en base pour l'instant ; l'éditeur pédagogique complet sera une prochaine amélioration.

## Étape 12 - vérification d’identité, événements et réunions

1. Sauvegardez la base `g10_community` avant toute modification.
2. Exécutez `database/migration_step12.sql` dans phpMyAdmin sur cette base. Le script est une migration d'une base existante ; ne l'exécutez qu'une fois (la colonne `events.max_capacity` doit ne pas exister).
3. Configurez les paramètres SMTP dans l'environnement serveur avant d'activer l'envoi réel d'e-mails. Les invitations sont mises en file dans `event_invitations`; le worker `cron/process_notifications.php` les traite si le service de messagerie est configuré.
4. Les cartes d'identité sont stockées dans `api/storage/private`, hors du répertoire public. Protégez ce dossier par les permissions du serveur et chiffrez le disque/sauvegardes. Prévoir une politique de rétention/suppression conforme aux lois applicables.
5. Les réunions utilisent un lien de visioconférence fourni par l'organisateur (Jitsi/Teams/Meet ou autre) ; G10 gère la planification, les invitations et la capacité, mais n'héberge pas lui-même l'audio/vidéo.


## Démarrage local (important pour éviter le 404 sur /api/auth/login)

Depuis ce dossier `api`, démarrez le serveur avec le contrôleur comme routeur :

```bash
php -S 127.0.0.1:8000 -t public public/index.php
```

Sous Windows, vous pouvez double-cliquer sur `start-server.bat` si PHP est accessible dans le PATH. **Ne lancez pas** seulement `php -S 127.0.0.1:8000 -t public` : sans le routeur `public/index.php`, le serveur PHP intégré peut répondre 404 pour les routes `/api/...`.

Testez d'abord `GET http://127.0.0.1:8000/api/health` (doit retourner du JSON avec `ok: true`), puis testez la connexion. Pour Apache/WampServer, configurez le DocumentRoot sur `api/public`, activez `mod_rewrite` et autorisez les fichiers `.htaccess`.

La gestion des droits globaux (`GET/PATCH /api/admin/permissions`) est réservée au rôle `super_admin`.
