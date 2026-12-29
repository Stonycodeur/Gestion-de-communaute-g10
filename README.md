# G10 International Community

Monorepo : `web/` (React 18 + Vite + TypeScript) et `api/` (PHP 8.2+ / MySQL).

## Démarrage rapide
`npm install` puis `npm run dev` à la racine (voir DEPLOY.md). Mise en ligne : DEPLOY.md.

## Installation (détail)
1. **Base** : créez `g10_community` puis importez `api/database/g10_community_nouvelle_base.sql` (fichier unique ; `migrate.php` ne sert qu'aux mises à jour d'une base existante).
2. **API** : copiez `api/.env.example` vers `api/.env` et renseignez-le. Extensions PHP : `pdo_mysql`, `mbstring`, `fileinfo`.
   Lancez `cd api && php -S 127.0.0.1:8000 -t public public/index.php` (ou `start-server.bat`). Créez l'admin : `php create_user.php`.
3. **Front** : `cd web && cp .env.example .env && npm install && npm run dev` → http://localhost:5173
4. **Notifications e-mail** : planifiez `php api/cron/process_notifications.php` toutes les 10 min (voir `api/cron/README.md`).

## Structure du front (`web/src`)
- `App.tsx` routes et session · `components/Shell.tsx` (menu, en-tête) · `lib/` (`api.ts` client, `menus.tsx`, `countries.ts`)
- `pages/admin/*` · `pages/member/*` · `pages/shared/*` (Événements, Réunions, Académie, Messages, Adhésion, **Documents, Notifications, Sondages**)

## Ajouts de cette version
Routes API `notifications`, `documents` (upload sécurisé, téléchargement contrôlé), `polls` (un vote par membre) - `api/public/routes_extra.php`.

## Modules (v3)
Discussions & groupes (modèle messagerie, administrateurs de groupe, gouvernance globale) · Centre d'assistance · Recherche globale · Rapports · Événements (inscriptions, présences, agenda .ics) · Réunions avec salle dédiée · Paramètres personnels · Rôles & permissions (super-admin) · Sauvegardes planifiées · Restauration & corbeille 90 jours · Cartes membres (studio de conception) · PWA mobile.
