# cmem2 API

![Version](https://img.shields.io/badge/version-2.42.0-blue.svg)
![PHP](https://img.shields.io/badge/PHP-8.3+-purple.svg)
![Status](https://img.shields.io/badge/status-production%20ready-green.svg)
![License](https://img.shields.io/badge/license-MIT-orange.svg)

API REST modulaire pour la plateforme **Memories v2**. Elle regroupe les modules : authentification/groupes (core), calendriers ICS/CalDAV, Pomodoro, Quiz interactif, jeu de frise « Je sais quand » (jesaisquand), gestionnaire générique Items, pilier Contacts (CRM), gestion de projet (Projets), puzzle collaboratif, jeu Traque, accès sur approbation (Access), notifications push web VAPID (Push) et enregistrement d'appareils Android/web/Windows (WebDevice).

Authentification **JWT** HS256 (Bearer, 15 jours). Deux méthodes de connexion : **email + mot de passe** ou **email + code OTP**.

## Table des matières

- [Vue d'ensemble](#vue-densemble)
- [Technologies](#technologies)
- [Installation](#installation)
- [Configuration](#configuration)
- [Architecture](#architecture)
- [Authentification](#authentification)
- [Modules et endpoints](#modules-et-endpoints)
- [Documentation](#documentation)
- [Tests](#tests)
- [Conventions](#conventions)
- [Roadmap](#roadmap)
- [Licence](#licence)

## Vue d'ensemble

cmem2 API fournit :

- **Core (auth_groups)** : JWT, utilisateurs, groupes, fichiers, tags, statistiques, webhooks
- **ICS/CalDAV** : Calendriers iCalendar, tâches (VTODO), journaux (VJOURNAL), étiquettes par calendrier, export `.ics`, synchronisation CalDAV RFC 5545
- **Pomo** : Plugin Pomodoro — backend de la PWA : support, synchronisation sessions/tâches/paramètres
- **Quiz** : Quiz interactifs en temps réel (style Kahoot) — sessions, scoring dégressif, leaderboard
- **Jesaisquand** : « Je sais quand » — paquets de cartes chronologiques, multijoueur au tour par tour arbitré par le serveur (invités), édition admin des illustrations et crédits
- **Items** : Gestionnaire générique d'items (private/public/share), catégories JSON, partages utilisateurs
- **Contacts** : Pilier Contacts (CRM) — fiches personnes/organisations owner-strict, vCard 4.0, cap `max_contacts`, envoi de courriel, historique d'interactions (appels/notes/rdv/sms)
- **Projets** : Gestion de projet — tâches, hiérarchie, dépendances (FS/SS/FF/SF), round-trip JSON, export `.ics`
- **Booking** : Réservation publique par lien — page hôte sans authentification, zones matérialisées, réservation atomique, annulation par jeton
- **Puzzle** : Puzzle collaboratif — pick/drop de pièces, parties partagées par lien ou par pseudonyme
- **Traque** : Jeu type combat/exploration — monstres, biomes OSM, achievements, rôles (`gm`, `traque_admin`)
- **Access** : Accès sur approbation — statut de compte, invitations, modules cochés, caps, budget IA
- **WebDevice** : Enregistrement d'appareils Android, web et Windows (device_token, pseudonyme)
- **Push** : Notifications Web Push (VAPID) — abonnements par device, préférences par compte, envoi cron
- **Modules** : Registre de modules activables — gating par plan, toggle usager
- **IA** : Proxy IA — résumé d'agenda via `POST /ai/summarize`, gating par module `ia`, budget mensuel en dollars (`GET /ai/usage`)
- **Assistant** : Chat avec Claude (JSON / SSE), consentement Loi 25, outils tâches et rappels, SMTP par usager, résumé quotidien par courriel
- **Carte ouverte** : Fiche publique d'un point (territoire, zone agricole, zones inondables, milieux humides, feux de forêt, internet), services à proximité (écoles, santé, épiceries), travaux routiers à 500 m et projets du PQI, provenance des sources
- **App words** : Listes de mots validés partagées par application (Wondloop « Mot du jour »), ajouts invités revérifiés sur Wiktionary

## Technologies

- **PHP 8.3+** — langage principal
- **MySQL / MariaDB** — base de données
- **PHPMailer** — envoi d'emails (inscription, OTP, support)
- **sabre/vobject** — génération et parsage iCalendar
- **simshaun/recurr** — moteur de récurrence RRULE
- **PHPUnit** — tests unitaires
- **Composer** — gestion des dépendances

## Installation

**Prérequis** : PHP >= 8.3, MySQL >= 5.7 ou MariaDB >= 10.3, Composer, extensions PDO / mbstring / openssl / fileinfo.

```bash
git clone https://github.com/Jrobitaille360/cmem2.git
cd cmem2_API
composer install
```

Créer la base de données :

```bash
mysql -u root -p < docs/v-2-42-0/build_DB-v-2.42.0.sql
```

Configurer l'environnement :

```bash
cp .env.example .env
# éditer .env avec vos valeurs
```

Permissions :

```bash
chmod -R 755 uploads/ tmp_assets/
```

Lancer le serveur de développement :

```bash
composer serve
# écoute sur http://localhost:8080
```

## Configuration

Toutes les variables sont dans `.env` (gitignored). Gabarit : [`.env.example`](.env.example).

### Variables dépendantes de l'environnement

Ces variables changent selon la cible de déploiement (marquées `↓ à ajuster` dans `.env`) :

| Variable | dev.local | dev.online | prod |
| - | - | - | - |
| `APP_ENV` | `development` | `development` | `production` |
| `APP_DEBUG` | `true` | `true` | `false` |
| `DB_HOST` | `localhost` | `nom de l'hôte de developpement` | `nom de l'hôte' de production` |
| `DB_NAME` | `nom de la base de donnée en développement local` | `nom de la base de donnée en développement online` | `nom de la base de donnée en production` |
| `APP_URL` / `BASE_URL` | `http://localhost/api` | `https://dev-votre_site.com` | `https://api.votre_site.com` |
| `BASE_PATH` | `/api` | `/` | `/` |
| `ALLOWED_ORIGINS` | origines localhost | domaine dev | domaine prod |
| `LOG_LEVEL` | `debug` | `debug` | `info` |
| `LOG_DIR` | `logs/` | `logs/` | `logs/` |
| `BACKUP_DIR` | chemin local | `/home/xxx/backups/` | `/home/xxx/backups/` |

`LOG_DIR` accepte un chemin relatif à la racine du projet (`logs/`) ou un chemin absolu
(`/home/xxx/logs/`, `C:\logs`). `BACKUP_DIR` attend un chemin absolu.

### Variables sensibles

À ne jamais committer. Générer des valeurs fortes en production :

| Variable | Description |
| - | - |
| `JWT_SECRET` | Clé HMAC HS256 — minimum 32 caractères |
| `ADMIN_SECRET_KEY` | Clé d'accès à l'API d'administration |
| `SECRET_ADMIN_ENDPOINT` | Segment d'URL de l'endpoint admin |
| `DB_PASS` | Mot de passe MySQL |
| `SMTP_PASSWORD` | Mot de passe SMTP |
| `BACKUP_PASSPHRASE` | Passphrase de chiffrement des backups |

## Architecture

```text
cmem2_API/
├── index.php                  # Point d'entrée unique
├── composer.json
├── src/
│   ├── auth_groups/           # Module core (auth, groupes, fichiers, tags)
│   │   ├── Controllers/
│   │   ├── Models/
│   │   ├── Services/          # AuthService, MailService, LogService
│   │   ├── Routing/           # Router + RouteHandlers
│   │   ├── Middleware/        # LoggingMiddleware
│   │   ├── Utils/             # Response, Validator, helpers
│   │   ├── database.php
│   │   ├── environment.php
│   │   └── loader.php
│   ├── ics/                   # Module calendriers ICS/CalDAV
│   │   ├── Controllers/
│   │   ├── Models/
│   │   ├── Services/          # ICSService, CalDAVService, RecurrenceService
│   │   └── Routing/
│   ├── pomo/                  # Plugin Pomodoro
│   │   ├── Controllers/
│   │   ├── Models/
│   │   └── Routing/
│   ├── quiz/                  # Plugin Quiz interactif
│   │   ├── Controllers/       # QuizController, SessionController, ParticipantController
│   │   ├── Models/
│   │   ├── Validators/        # QuizValidator
│   │   └── Routing/
│   ├── jesaisquand/           # Plugin « Je sais quand » — paquets, multijoueur, admin cartes
│   ├── carte_ouverte/         # Fiche publique d'un point, services, travaux routiers, import CLI
│   ├── app_words/             # Listes de mots validés par application
│   ├── assistant/             # Chat Claude, SMTP par usager, résumé quotidien
│   ├── items/                 # Gestionnaire générique d'items
│   ├── projets/                # Gestion de projet — tâches, hiérarchie, dépendances
│   │   ├── Controllers/
│   │   ├── Models/
│   │   ├── Services/           # GraphValidator, JsonRoundTrip
│   │   ├── Ical/                # VEventSerializer (export .ics)
│   │   └── Routing/
│   ├── puzzle/                # Puzzle collaboratif
│   ├── traque/                # Jeu combat/exploration
│   ├── access/                # Accès sur approbation, modules, caps, budget IA
│   ├── webdevice/             # Appareils Android/web/Windows
│   ├── notifications/         # Scripts notifications email (pas de routing)
│   ├── cron/                  # Scripts cron backup (pas de routing)
│   └── logs/
├── docs/
│   ├── core/                  # Documentation module core
│   ├── ics/                   # Documentation module ICS
│   ├── pomo/                  # Documentation plugin Pomo
│   └── quiz/                  # Documentation plugin Quiz
├── uploads/                   # Fichiers uploadés (avatars, groupes)
└── tmp_assets/                # Fichiers temporaires / exports
```

Namespaces PSR-4 :

- `AuthGroups\` → `src/auth_groups/`
- `ICS\` → `src/ics/`
- `Pomo\` → `src/pomo/`
- `Quiz\` → `src/quiz/`
- `Jesaisquand\` → `src/jesaisquand/`
- `Items\` → `src/items/`
- `Projets\` → `src/projets/`
- `Puzzle\` → `src/puzzle/`
- `Traque\` → `src/traque/`
- `Access\` → `src/access/`
- `WebDevice\` → `src/webdevice/`

## Authentification

Toutes les requêtes protégées utilisent `Authorization: Bearer <jwt_token>`.

### Obtenir un token — email + mot de passe

```http
POST /auth/login
Content-Type: application/json

{"email": "user@example.com", "password": "monMotDePasse"}
```

Réponse :

```json
{
  "token": "eyJhbGci...",
  "token_type": "Bearer",
  "expires_at": "2026-04-20 12:00:00",
  "user": {"id": 1, "name": "Alice", "email": "...", "role": "UTILISATEUR"}
}
```

### Obtenir un token — code OTP

```http
POST /auth/send-code
Content-Type: application/json
{"email": "user@example.com"}

POST /auth/verify-code
Content-Type: application/json
{"email": "user@example.com", "code": "482917"}
```

### Déconnexion

```http
POST /auth/logout
Authorization: Bearer eyJhbGci...
```

### Protection anti-brute-force

5 tentatives max toutes les 10 minutes par email+IP (table `login_attempts`). Retourne HTTP 429 au dépassement.

## Modules et endpoints

### Core — Auth

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| POST | `/auth/login` | Connexion email + mot de passe | Non |
| POST | `/auth/send-code` | Demander un code OTP | Non |
| POST | `/auth/verify-code` | Vérifier OTP → JWT | Non |
| POST | `/auth/logout` | Invalider le JWT | JWT |
| POST | `/auth/refresh` | Renouveler via device token | Non |

### Core — Utilisateurs

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| POST | `/users/register` | Inscription | Non |
| GET | `/users/me` | Profil courant | JWT |
| PUT | `/users/me` | Modifier profil | JWT |
| DELETE | `/users/me` | Supprimer compte | JWT |
| POST | `/users/avatar` | Upload avatar | JWT |
| GET | `/users/{id}` | Détails utilisateur | JWT |
| POST | `/users/verify-email` | Vérifier email (token à 8 chiffres reçu par courriel) | Non |
| POST | `/users/resend-verification-email` | Renvoyer le courriel de vérification | Non |
| POST | `/users/request-password-reset` | Demander un code de réinitialisation | Non |
| POST | `/users/reset-password` | Réinitialiser mot de passe | Non |

### Core — Groupes

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET | `/groups` | Liste des groupes | JWT |
| POST | `/groups` | Créer un groupe | JWT |
| GET | `/groups/{id}` | Détails d'un groupe | JWT |
| PUT | `/groups/{id}` | Modifier un groupe | JWT |
| DELETE | `/groups/{id}` | Supprimer un groupe | JWT |
| POST | `/groups/{id}/invite` | Inviter un membre | JWT |
| GET | `/groups/search` | Rechercher des groupes | JWT |

### Core — Fichiers, Tags, Stats, Webhooks

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET | `/files` | Lister les fichiers d'un dossier (`?folder=<slug>`) | JWT ADMIN |
| POST | `/files` | Uploader un fichier (images, docs, audio, vidéo, exe/zip jusqu'à 200 MB) | JWT |
| GET | `/files/{id}` | Télécharger le contenu binaire | JWT |
| GET | `/files/{id}/info` | Métadonnées d'un fichier | JWT |
| DELETE | `/files/{id}` | Supprimer (soft) | JWT |
| POST | `/files/{id}/restore` | Restaurer | JWT |
| GET | `/files/user/{user_id}` | Liste paginée des fichiers d'un utilisateur | JWT |
| GET/POST/PUT/DELETE | `/tags/*` | CRUD tags | JWT |
| GET | `/stats/user/{id}` | Stats utilisateur | JWT |
| GET | `/stats/online` | Utilisateurs en ligne | JWT |
| GET/POST/PUT/DELETE | `/webhooks/*` | CRUD webhooks | JWT |
| POST | `/support` | Demande de support / amélioration / bogue commune à toutes les applications (`app_id`, 5/h) | JWT |

### ICS / CalDAV

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET | `/calendar/{token}.ics` | Téléchargement ICS public | Non |
| OPTIONS | `/caldav/` | Discovery CalDAV | Non |
| GET/POST/PUT/DELETE | `/calendars/*` | CRUD calendriers | JWT |
| GET/POST/PUT/DELETE | `/events/*` | CRUD événements | JWT |
| GET/POST/PUT/DELETE | `/attendees/*` | Participants (Ph3) | JWT |
| GET/POST/PUT/DELETE | `/calendars/{id}/tags[/{tagId}]` | Étiquettes partagées par calendrier, cascade sur `categories[]` | JWT |
| PUT/PATCH | `/calendars/{id}/preferences` | Préférence propre à l'usager : `{ "hidden": bool }` (renvoyée par `GET /calendars`) | JWT |
| POST | `/calendars/import` | Import ICS (upsert par UID) | JWT |
| * | `/caldav/*` | Protocole CalDAV complet | JWT |

Voir [docs/docs-api/ics/GUIDE.md](docs/docs-api/ics/GUIDE.md) pour la référence complète.

### Pomo

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET, POST | `/pomo/sessions` | Sessions (delta `?since=`, ids client) | JWT |
| PUT, DELETE | `/pomo/sessions/{id}` | Modifier / supprimer (tombstone) | JWT |
| GET, POST | `/pomo/tasks` | Tâches (delta `?since=`, ids client, liens cmemweb, filtres `?cmemProjectId=` / `?cmemCalendarId=`) | JWT |
| PUT, DELETE | `/pomo/tasks/{id}` | Modifier / supprimer (tombstone) | JWT |
| GET, PUT | `/pomo/settings` | Document de paramètres | JWT |

Voir [docs/docs-api/pomo/GUIDE.md](docs/docs-api/pomo/GUIDE.md) pour la référence complète.

### Quiz

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| POST | `/quiz/join` | Rejoindre une session (code) | Non |
| GET | `/quiz/session/{id}` | État de la session | participant_token |
| POST | `/quiz/session/{id}/answer` | Soumettre une réponse | participant_token |
| GET | `/quiz/session/{id}/leaderboard` | Classement en direct | participant_token |
| GET/POST | `/quiz` et `/quiz/{id}` | CRUD quiz | JWT |
| POST/PUT/DELETE | `/quiz/{id}/questions[/{q_id}]` | CRUD questions | JWT |
| POST | `/quiz/{id}/sessions` | Créer une session | JWT |
| POST | `/quiz/sessions/{sid}/next` | Question suivante | JWT |
| POST | `/quiz/sessions/{sid}/end` | Terminer la session | JWT |
| GET | `/quiz/sessions/{sid}/results` | Résultats finaux | JWT |
| GET | `/quiz/history` | Historique des sessions | JWT |

Voir [docs/docs-api/quiz/GUIDE.md](docs/docs-api/quiz/GUIDE.md) pour la référence complète.

### Jesaisquand

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET | `/jesaisquand/paquets` | Paquets publics | Non |
| GET | `/jesaisquand/paquets/{slug}` | Paquet complet, cartes avec dates (solo) | Non |
| POST | `/jesaisquand/parties` | Créer un salon → code + jeton joueur | Non (JWT facultatif) |
| POST | `/jesaisquand/parties/{code}/rejoindre` | Rejoindre un salon | Non (JWT facultatif) |
| POST | `/jesaisquand/parties/{code}/demarrer` | Démarrer (créateur) | Jeton joueur |
| GET | `/jesaisquand/parties/{code}?depuis=` | État (main sans dates), 304 si inchangé | Jeton joueur |
| POST | `/jesaisquand/parties/{code}/coups` | Poser une carte | Jeton joueur |
| POST | `/jesaisquand/admin/paquets` | Importer un paquet (upsert) | JWT admin |
| PATCH | `/jesaisquand/paquets/{slug}/cartes/{carte_id}` | Illustration et crédit (journalisés) | JWT admin |
| GET | `/jesaisquand/admin/cartes-sans-credit` | Cartes illustrées sans crédit | JWT admin |

Voir [docs/docs-api/jesaisquand/GUIDE.md](docs/docs-api/jesaisquand/GUIDE.md) pour la référence complète.

### Carte ouverte

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET | `/carte/couches` | Couches, provenance (`sources_liees` facultatif), municipalités couvertes | Non |
| GET | `/carte/fiche?lon=&lat=` | Croisement d'un point : territoire, couches « terrain », services, travaux routiers, projets du PQI | Non |
| GET | `/carte/travaux` | Chantiers en cours ou à venir, GeoJSON brut (gzip) | Non |

Voir [docs/docs-api/carte_ouverte/GUIDE.md](docs/docs-api/carte_ouverte/GUIDE.md) pour la référence complète.

### App words

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET | `/apps/{app}/words?lang=` | Liste validée (`ETag` / `304`) | Non |
| POST | `/apps/{app}/words` | Ajouter un mot (revérifié sur Wiktionary) | Non (JWT facultatif) |
| GET | `/apps/{app}/admin/words?lang=` | Liste avec auteurs et dates | JWT admin |
| DELETE | `/apps/{app}/admin/words/{lang}/{word}` | Retirer (ou `?purge=1`) | JWT admin |

Voir [docs/docs-api/app_words/GUIDE.md](docs/docs-api/app_words/GUIDE.md) pour la référence complète.

### Items

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET | `/items/publics` | Liste les items publics sans JWT (filtres : category, limit, offset) | Aucune |
| GET | `/items` | Liste des items accessibles (filtres : owner, access, category, limit) | JWT |
| POST | `/items` | Créer un item | JWT |
| GET | `/items/categories` | Catégories distinctes accessibles | JWT |
| GET | `/items/categories/{name}` | Items d'une catégorie | JWT |
| GET | `/items/{id}` | Lire un item (sans JWT si `access=public`) | JWT / aucune |
| PUT | `/items/{id}` | Mettre à jour categories / json_item | JWT |
| DELETE | `/items/{id}` | Soft-delete (owner/admin) | JWT |
| PUT | `/items/{id}/access` | Changer le mode d'accès (owner/admin) | JWT |
| GET/POST | `/items/{id}/shares` | Lister / ajouter des invités | JWT |
| PUT/DELETE | `/items/{id}/shares/{user_id}` | Modifier / retirer un invité (owner/admin) | JWT |

Voir [docs/docs-api/items/GUIDE.md](docs/docs-api/items/GUIDE.md) pour la référence complète.

### MCP (Claude)

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| POST | `/mcp` | Serveur MCP JSON-RPC 2.0 sans état (`initialize`, `tools/list`, `tools/call`) : lecture des calendriers, événements, tâches et projets ; écriture des événements et tâches de calendrier (scopes `*.write`) | Jeton OAuth |
| GET | `/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server` | Métadonnées OAuth (RFC 9728, RFC 8414) | Non |
| POST | `/oauth/register` | Enregistrement dynamique du client (RFC 7591) | Non |
| GET/POST | `/oauth/authorize` | Page de connexion (code OTP) et de consentement | Non |
| POST | `/oauth/token`, `/oauth/revoke` | Jetons (PKCE S256, rafraîchissement rotatif) et révocation | Client OAuth |
| GET/DELETE | `/oauth/clients[/{client_id}]` | Applications connectées de l'usager / déconnexion | JWT |

Voir [docs/docs-api/mcp/GUIDE.md](docs/docs-api/mcp/GUIDE.md) pour la référence complète.

### Booking

| Méthode | Endpoint | Description | Auth |
| --- | --- | --- | --- |
| GET/PUT/DELETE | `/booking/page` | Configuration de la page de réservation de l'hôte | JWT |
| GET | `/booking/public/{slug}` | Nom d'affichage, durée, fuseau de l'hôte | Non |
| GET | `/booking/public/{slug}/slots` | Zones libres dans une plage (max 60 jours) | Non |
| POST | `/booking/public/{slug}/book` | Réserver une zone (atomique) | Non |
| POST | `/booking/public/cancel/{token}` | Annuler par lien à jeton | Non |

Voir [docs/docs-api/booking/GUIDE.md](docs/docs-api/booking/GUIDE.md) pour la référence complète.

### Public

| Méthode | Endpoint | Description |
| --- | --- | --- |
| GET | `/` | Informations API |
| GET | `/health` | Statut de l'API |
| GET | `/entrypoints` | Liste des modules avec documentation JSON des endpoints |
| GET | `/entrypoints/{module}` | Contenu JSON des endpoints du module |

## Documentation

| Module | Référence JSON | Guide |
| --- | --- | --- |
| Core (auth_groups) | [docs/docs-api/core/API_ENDPOINTS.json](docs/docs-api/core/API_ENDPOINTS.json) | [docs/docs-api/core/GUIDE.md](docs/docs-api/core/GUIDE.md) |
| ICS / CalDAV | [docs/docs-api/ics/API_ICS_ENDPOINTS.json](docs/docs-api/ics/API_ICS_ENDPOINTS.json) | [docs/docs-api/ics/GUIDE.md](docs/docs-api/ics/GUIDE.md) |
| Pomo | [docs/docs-api/pomo/API_POMO_ENDPOINTS_v4_0_0.json](docs/docs-api/pomo/API_POMO_ENDPOINTS_v4_0_0.json) | [docs/docs-api/pomo/GUIDE.md](docs/docs-api/pomo/GUIDE.md) |
| Quiz | [docs/docs-api/quiz/API_QUIZ_ENDPOINTS_v1_0_0.json](docs/docs-api/quiz/API_QUIZ_ENDPOINTS_v1_0_0.json) | [docs/docs-api/quiz/GUIDE.md](docs/docs-api/quiz/GUIDE.md) |
| Items | [docs/docs-api/items/API_ITEMS_ENDPOINTS.json](docs/docs-api/items/API_ITEMS_ENDPOINTS.json) | [docs/docs-api/items/GUIDE.md](docs/docs-api/items/GUIDE.md) |
| Contacts | [docs/docs-api/contacts/API_CONTACTS_ENDPOINTS.json](docs/docs-api/contacts/API_CONTACTS_ENDPOINTS.json) | [docs/docs-api/contacts/GUIDE.md](docs/docs-api/contacts/GUIDE.md) |
| Projets | [docs/docs-api/projets/API_PROJETS_ENDPOINTS.json](docs/docs-api/projets/API_PROJETS_ENDPOINTS.json) | — |
| Booking | [docs/docs-api/booking/API_BOOKING_ENDPOINTS.json](docs/docs-api/booking/API_BOOKING_ENDPOINTS.json) | [docs/docs-api/booking/GUIDE.md](docs/docs-api/booking/GUIDE.md) |
| Puzzle | [docs/docs-api/puzzle/API_PUZZLE_ENDPOINTS.json](docs/docs-api/puzzle/API_PUZZLE_ENDPOINTS.json) | [docs/docs-api/puzzle/GUIDE.md](docs/docs-api/puzzle/GUIDE.md) |
| Traque | [docs/docs-api/traque/API_TRAQUE_ENDPOINTS.json](docs/docs-api/traque/API_TRAQUE_ENDPOINTS.json) | [docs/docs-api/traque/GUIDE.md](docs/docs-api/traque/GUIDE.md) |
| Access | [docs/docs-api/access/API_ACCESS_ENDPOINTS.json](docs/docs-api/access/API_ACCESS_ENDPOINTS.json) | [docs/docs-api/access/GUIDE.md](docs/docs-api/access/GUIDE.md) |
| WebDevice | [docs/docs-api/webdevice/API_WEBDEVICE_ENDPOINTS.json](docs/docs-api/webdevice/API_WEBDEVICE_ENDPOINTS.json) | [docs/docs-api/webdevice/GUIDE.md](docs/docs-api/webdevice/GUIDE.md) |
| Push | [docs/docs-api/push/API_PUSH_ENDPOINTS.json](docs/docs-api/push/API_PUSH_ENDPOINTS.json) | [docs/docs-api/push/GUIDE.md](docs/docs-api/push/GUIDE.md) |
| Modules | [docs/docs-api/modules/API_MODULES_ENDPOINTS.json](docs/docs-api/modules/API_MODULES_ENDPOINTS.json) | [docs/docs-api/modules/GUIDE.md](docs/docs-api/modules/GUIDE.md) |
| IA | [docs/docs-api/ai/API_AI_ENDPOINTS.json](docs/docs-api/ai/API_AI_ENDPOINTS.json) | [docs/docs-api/ai/GUIDE.md](docs/docs-api/ai/GUIDE.md) |
| Assistant | [docs/docs-api/assistant/API_ASSISTANT_ENDPOINTS.json](docs/docs-api/assistant/API_ASSISTANT_ENDPOINTS.json) | [docs/docs-api/assistant/GUIDE.md](docs/docs-api/assistant/GUIDE.md) |
| Carte ouverte | [docs/docs-api/carte_ouverte/API_CARTE_OUVERTE_ENDPOINTS.json](docs/docs-api/carte_ouverte/API_CARTE_OUVERTE_ENDPOINTS.json) | [docs/docs-api/carte_ouverte/GUIDE.md](docs/docs-api/carte_ouverte/GUIDE.md) |
| App words | [docs/docs-api/app_words/API_APP_WORDS_ENDPOINTS.json](docs/docs-api/app_words/API_APP_WORDS_ENDPOINTS.json) | [docs/docs-api/app_words/GUIDE.md](docs/docs-api/app_words/GUIDE.md) |

Migrations : [docs/docs-api/core/](docs/docs-api/core/) · Schéma courant : [docs/v-2-42-0/build_DB-v-2.42.0.sql](docs/v-2-42-0/build_DB-v-2.42.0.sql)

## Tests

```bash
# Plugin Items
php private/tests/test_items.php

# Plugin Quiz
php private/tests/test_quiz.php

# Module ICS (calendriers, événements, récurrence, tags)
php private/tests/test_calendars.php

# Module Pomo
php private/tests/test_pomo.php

# Tous les tests
php private/tests/run_all_tests.php
```

Chaque module a son propre fichier `private/tests/test_<module>.php` (voir la liste complète dans `CLAUDE.md`). Les scripts utilisent les helpers de `private/tests/test_new_base.php` (`callNewApi`, `callApiWithJWT`, `testNewResult`, `printNewSection`).

## Conventions

- **Namespaces** : `AuthGroups\`, `Pomo\`, `Quiz\`, `Items\`
- **Classes** : PascalCase
- **Méthodes** : camelCase
- **Colonnes DB** : snake_case
- **Réponses** : `{ success: bool, message?: string, data?: object, errors?: array }`
- **Codes HTTP** : 200 succès · 201 créé · 401 non authentifié · 403 interdit · 404 introuvable · 409 conflit · 422 validation · 429 rate limit

## Roadmap

- [x] Core auth/groupes/fichiers/tags (v2.0)
- [x] JWT + OTP + blacklist + anti-brute-force (v2.2)
- [x] Module ICS/CalDAV (Ph1–Ph5) (v2.2)
- [x] Plugin Pomo Ph1 (v2.2)
- [x] Plugin Quiz Ph1 — MVP REST (v2.2.3)
- [x] Plugin Items — gestionnaire générique private/public/share
- [x] Plugin Puzzle — collaboratif pick/drop
- [x] Plugin Traque — combat/exploration, biomes OSM, achievements
- [x] Access/Stripe/Playstore — abonnements croisés Stripe + Playstore
- [x] Module ICS — tâches (VTODO), journaux (VJOURNAL), étiquettes par calendrier, corbeille récupérable
- [x] Plugin Projets — CRUD + hiérarchie/dépendances (arbre/DAG), round-trip JSON, export `.ics` (backend ; frontend cmem-web hors dépôt)
- [ ] Plugin Quiz Ph2 — Variables dynamiques
- [ ] Plugin Quiz Ph3 — Moteur math (mossadal/math-executor)
- [ ] Plugin Quiz Ph4 — WebSocket Node.js (temps réel)
- [ ] Plugin Quiz Ph5 — Export CSV
- [x] Pilier Contacts (CRM) — CRUD, vCard 4.0, interactions, pipeline `/opportunites`
- [x] Push web (VAPID) — abonnements par device, préférences par compte, envoi cron
- [x] Registre de modules activables — gating par plan, toggle usager (v2.12.0)
- [x] Traque — socle des rôles de jeu (`gm`, `traque_admin`) (v2.15.0)
- [x] Proxy IA — résumé d'agenda (`POST /ai/summarize`) (v2.15.0)
- [x] Plan équipe — facturation Stripe portée par un groupe + modules de groupe (v2.16.0)
- [x] Plugin Booking — réservation publique par lien, zones matérialisées (v2.16.0)
- [x] Suivi du temps par tâche — sessions start/stop, un seul minuteur actif par usager (v2.17.0)
- [x] Accès sur approbation — fin de la commercialisation : invitations + approbation, modules cochés par personne, budget IA en $, caps à 3 niveaux, retrait Stripe/Play Store ([plan](docs/archives/PLAN_acces-sur-approbation.md) — suivi : task cmem #269) — Phase 1 (budget IA en $) livrée en v2.18.0 ; Phases 2 (approbation, invitations) et 3 (modules cochés) livrées en v2.19.0 ; Phase 3 bis (caps) en v2.20.0 ; Phases 4 et 6 (retrait Stripe / Play Store, plans legacy) en v2.21.0
- [x] Rappels unifiés — courriel + push, défauts par type, liste par élément, filtre par appareil, cron unifié (contrat cmem_web #236 — directive #487) (v2.22.0)
- [x] Module Assistant — chat avec Claude (JSON / SSE), consentement Loi 25, historique, outils sur les tâches et rappels, suppression sur confirmation, budget IA commun ([plan](docs/versions-old/v-2-23-0/PLAN_module-assistant.md) — suivi : task cmem #515) (v2.23.0) — voix reportée
- [x] SMTP par usager pour les rappels courriel — `/assistant/smtp`, mot de passe chiffré, repli SMTP système (tasks cmem #252-#254) (v2.24.0)
- [x] Résumé quotidien par courriel du module Assistant, `users.timezone_mode` (v2.30.0)
- [x] Carte ouverte — fiche publique d'un point et services à proximité (directives carte_ouverte #595, #613, #625) (v2.30.0)
- [x] Carte ouverte — section Territoire, vagues régionales (Québec complet), travaux routiers et projets du PQI (directives carte_ouverte #635–#670) (v2.31.0)
- [x] Pomodoro PWA — support et synchronisation « local d'abord » du plugin Pomo (directive pomodoro #690) ; temps restant du quiz calculé par le serveur (directive kestyon #676) (v2.32.0)
- [x] Support commun à toutes les applications JdB (`POST /support`, directive pomodoro #743) ; liens cmemweb sur les tâches Pomo — projet, tâche, calendrier (directives #744, #749) ; retrait de la Ph1A Pomo (#701) (v2.33.0)
- [x] Serveur MCP pour Claude — `POST /mcp`, OAuth 2.1, lecture des calendriers, événements, tâches et projets, écriture des événements et tâches de calendrier sur consentement ([plan](docs/PLAN_mcp_cmemweb.md) — suivi : task cmem #703) ; visibilité des calendriers par usager (directive pomodoro #755) (v2.34.0)
- [x] Serveur MCP, phase 4 — tâches de projet, modification d'une seule occurrence, liens croisés (`list_links`), clients CIMD (tasks cmem #733, #734) (v2.35.0)
- [x] Retrait de l'alias `POST /pomo/support` et de la table `pomo_support_requests` (directive pomodoro #758) ; connexion de Claude par CIMD corrigée (v2.36.0)
- [x] Tâches cmemweb source unique de Pomodoro — compteurs `estimated_pomodoros` / `completed_pomodoros`, chiffrement e2e des tâches de projet, casse snake_case sur `/projets/*` avec camelCase déprécié (directives pomodoro #774, #775, #776) (v2.37.0)
- [x] Sessions Pomo liées à une tâche cmemweb — champ `cmemTaskKey` (`project:<id>` / `todo:<id>`) (directive pomodoro #778) (v2.38.0)
- [x] Temps prévu / réel des tâches en minutes — `estimated_minutes` / `actual_minutes`, compteurs pomodoros dépréciés (directive pomodoro #810) (v2.39.0)
- [x] Puzzle gratuit pour tous — thèmes, remplacement complet et sauvegarde sans compte, `backup/claim` protégé, limites de débit, purge à 180 jours (directive puzzle #893) (v2.40.0)
- [x] Puzzle à plusieurs sans compte — parties par lien jusqu'à 6 joueurs, blocs de pièces, rotation ; admin en cinq langues (directives puzzle #897, #898, #899) (v2.41.0)
- [x] Traque web — âge minimum à la création du personnage, rôles et administration des joueurs et des monstres, niveau lu par le serveur (directives traque #914, #915, #916) (v2.42.0)
- [x] Listes de mots validés par application — Wondloop « Mot du jour » (directive XMGame #600) (v2.30.0)
- [ ] Rate limiting Redis

## Licence

MIT — voir [LICENSE](LICENSE). Dépendances tierces : [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md).

---

**Version** : 2.42.0 · **Mis à jour** : 2026-12-18 · **Auteur** : [Jrobitaille360](https://github.com/Jrobitaille360)
