# Worker d'invitations et de rappels

Le worker est un script CLI et doit être planifié sur le serveur toutes les 5 à 15 minutes :

```bash
php /chemin/vers/G10-International-Community/api/cron/process_notifications.php
```

Ajoutez `MAIL_FROM` et `MAIL_FROM_NAME` à `api/.env`. Le serveur doit avoir un agent de transport de courrier configuré pour PHP `mail()`. Sur un hébergement où `mail()` n'est pas activé, remplacez cet adaptateur par le fournisseur SMTP/API de votre hébergeur. Les envois ne peuvent pas être testés depuis l'environnement de développement sans cette configuration.

Exemple cron Linux (toutes les 10 minutes) :

```cron
*/10 * * * * /usr/bin/php /var/www/g10/api/cron/process_notifications.php >> /var/log/g10-notifications.log 2>&1
```

Sous Windows/WampServer, utilisez le Planificateur de tâches Windows pour exécuter `php.exe` avec le chemin du script. Le worker traite jusqu'à 100 invitations et 200 rappels par exécution.
