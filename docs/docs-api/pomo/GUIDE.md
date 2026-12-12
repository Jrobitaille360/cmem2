# Guide — Plugin Pomo (Pomodoro)

Version 3.0.0 · Base URL : `/pomo`

> Référence complète : [API_POMO_ENDPOINTS_v3_0_0.json](API_POMO_ENDPOINTS_v3_0_0.json)

## Table des matières

- [Vue d'ensemble](#vue-densemble)
- [Authentification et CORS](#authentification-et-cors)
- [Support (Ph1B)](#support-ph1b)
- [Synchronisation (Ph2)](#synchronisation-ph2)
- [Erreurs](#erreurs)
- [Migrations](#migrations)

---

## Vue d'ensemble

Le plugin Pomo est le backend de la PWA Pomodoro (`app_id = pomodoro`, directive
pomodoro #690). L'application est « local d'abord » : utilisable sans compte, la
connexion active la synchronisation.

| Phase | Contenu | Statut |
| - | - | - |
| Ph1A | Engagement public (waitlist, sondage) | Retirée en 3.0.0 (directive #701) — `POST /pomo/engagement` → 404, aucune donnée `pomo-api` transférée |
| Ph1B | Support (formulaire, courriels équipe et confirmation) | **Actif** |
| Ph2 | Sync sessions, tâches, paramètres | **Actif** |
| Ph3 | Abonnements Stripe | Abandonnée — non implémentée |

Pas de `/pomo/stats` : le client recalcule ses statistiques (jour, semaine, heure) à
partir des sessions synchronisées.

---

## Authentification et CORS

Toutes les routes exigent `Authorization: Bearer <jwt>`.

Le JWT s'obtient par OTP, comme cmem_web : `POST /auth/send-code` puis
`POST /auth/verify-code` avec `app_id=pomodoro` (crée le lien compte ↔ application,
visible dans `GET /users/me/apps`), renouvellement par `POST /auth/refresh`.

Origines CORS acceptées : `https://pomodoro.journauxdebord.com` (dev et prod),
`http://localhost:5173` (serveur Vite, dev seulement). `If-Unmodified-Since` fait partie
des en-têtes autorisés.

---

## Support (Ph1B)

### POST /pomo/support

> **Déprécié** (directive pomodoro #743) : alias de `POST /support` avec `app_id=pomodoro`
> (voir [support/GUIDE.md](../support/GUIDE.md)). Contrat inchangé, stockage dans
> `support_requests`, limite horaire partagée. Basculer sur `POST /support`.

```json
{
  "email": "alice@example.com",
  "message": "La minuterie se fige après 25 minutes.",
  "infos": {
    "platform": "web",
    "app_version": "2.0.0",
    "locale": "fr_CA",
    "timezone": "America/Montreal"
  }
}
```

| Champ | Requis | Notes |
| - | - | - |
| `email` | Oui | Courriel de contact valide, ≤ 254 |
| `message` | Oui | ≤ 5000 caractères |
| `infos` | Non | Objet libre, ≤ 4 Kio en JSON |

Réponse `201` :

```json
{ "success": true, "message": "Demande de support reçue", "data": { "reference_id": "SUP-2026-000042" } }
```

Un courriel part à l'équipe et une confirmation au courriel fourni. Limite : 5 demandes
par heure et par compte (`429`).

---

## Synchronisation (Ph2)

| Méthode | Endpoint | Description |
| - | - | - |
| GET | `/pomo/sessions[?since=]` | Liste complète ou delta |
| POST | `/pomo/sessions` | Créer (id client) |
| PUT | `/pomo/sessions/{id}` | Modifier (fusion partielle) |
| DELETE | `/pomo/sessions/{id}` | Supprimer (tombstone) |
| GET | `/pomo/tasks[?since=][&cmemProjectId=][&cmemCalendarId=]` | Liste complète ou delta, filtrable par projet ou calendrier cmemweb |
| POST | `/pomo/tasks` | Créer (id client) |
| PUT | `/pomo/tasks/{id}` | Modifier (fusion partielle) |
| DELETE | `/pomo/tasks/{id}` | Supprimer (tombstone) |
| GET | `/pomo/settings` | Document de paramètres |
| PUT | `/pomo/settings` | Remplacer le document |

### Règles communes

- **Ids client** : UUID v4 générés hors ligne. `POST` d'un id déjà reçu pour le même
  compte → `200` avec l'état serveur inchangé (rejeu sans effet) ; id d'un autre compte
  ou ressource supprimée → `409`.
- **Dates** : ISO 8601 en entrée (tout fuseau), UTC `YYYY-MM-DDTHH:MM:SSZ` en sortie,
  précision à la seconde.
- **`updatedAt`** : posé par le serveur à chaque écriture.
- **Conflits** : `If-Unmodified-Since` sur `PUT`/`DELETE` (et `PUT /pomo/settings`) ;
  différent de `updatedAt` → `409`, `data.current` contient l'état serveur. Sans
  l'en-tête, aucune vérification.
- **Suppression** : tombstone. Absente des listes, présente dans `deleted` du delta.
  `DELETE` rejoué → `200`. `PUT` sur une ressource supprimée → `404`.
- **Isolation** : un compte ne voit ni ne modifie les données d'un autre (`404`).

### Delta

```text
GET /pomo/sessions?since=2026-12-01T00:00:00Z
```

```json
{
  "success": true,
  "data": {
    "items": [ { "id": "8f1c2b9e-…", "interruptions": 2, "updatedAt": "2026-12-10T12:00:03Z" } ],
    "deleted": ["0b7d1c2a-…"],
    "serverTime": "2026-12-10T12:00:05Z"
  }
}
```

Passer `serverTime` comme `since` à la synchronisation suivante. La comparaison est
inclusive (`>=`) : un élément peut revenir deux fois, jamais être manqué. Sans `since`,
toutes les ressources vivantes et `deleted: []`.

### Session

```json
{
  "id": "8f1c2b9e-4a7d-4e2b-9c1a-0f3e5d6a7b8c",
  "taskId": "1a2b3c4d-5e6f-4a1b-8c9d-0e1f2a3b4c5d",
  "plannedDuration": 1500,
  "actualDuration": 1500,
  "completed": true,
  "interruptions": 0,
  "startedAt": "2026-12-09T14:00:00Z",
  "endedAt": "2026-12-09T14:25:00Z",
  "status": "completed",
  "updatedAt": "2026-12-10T12:00:00Z",
  "deletedAt": null
}
```

| Champ | Requis (POST) | Contraintes |
| - | - | - |
| `id` | Oui | UUID v4 |
| `taskId` | Non | UUID v4 ou `null` (non vérifié : ordre de synchro libre) |
| `plannedDuration`, `actualDuration` | Non | Entier ≥ 0, secondes (défaut 0) |
| `completed` | Non | Booléen (défaut `false`) |
| `interruptions` | Non | Entier ≥ 0 (défaut 0) |
| `startedAt` | Oui | Date ISO 8601 |
| `endedAt` | Non | Date ou `null` |
| `status` | Non | Chaîne libre ≤ 32 (défaut `""`) |

### Tâche

| Champ | Requis (POST) | Contraintes |
| - | - | - |
| `id` | Oui | UUID v4 |
| `title` | Oui | 1 à 255 caractères |
| `description` | Non | ≤ 10000 ou `null` |
| `priority` | Non | 1 à 3 (défaut 2) |
| `estimatedPomodoros` | Non | Entier ≥ 0 (défaut 1) |
| `completedPomodoros` | Non | Entier ≥ 0 (défaut 0) |
| `status` | Non | `todo` \| `in_progress` \| `done` (défaut `todo`) |
| `orderIndex` | Non | Entier (défaut 0) |
| `createdAt` | Non | Date (défaut : maintenant) |
| `completedAt` | Non | Date ou `null` |
| `cmemProjectId` | Non | Entier ≥ 1 ou `null` (défaut `null`) — id d'un projet cmemweb (`/projets/projects/{id}`) |
| `cmemTaskId` | Non | Entier ≥ 1 ou `null` (défaut `null`) — id d'une tâche cmemweb (`/projets/tasks/{id}`) |
| `cmemCalendarId` | Non | Entier ≥ 1 ou `null` (défaut `null`) — id d'un calendrier cmemweb ordinaire (`/calendars/{id}`) |

Liens cmemweb (`cmemProjectId`, `cmemCalendarId`, `cmemTaskId`) : indépendants les uns des
autres et **non vérifiés** contre `/projets` ni `/calendars` (la cible peut être supprimée
ensuite : le client gère le `404`). Sur `PUT`, `null` retire le lien. Non entier ou ≤ 0 → `422`.

Tâche de calendrier ordinaire (VTODO hors projet, `GET /projets/tasks/{id}` → `404`) : poser
`cmemCalendarId` + `cmemTaskId` (les ids de tâche sont communs), puis lire ou écrire par
`GET|PUT /calendars/{cmemCalendarId}/todos/{cmemTaskId}`. Le serveur n'impose aucune
exclusivité : la PWA pose soit `cmemProjectId`, soit `cmemCalendarId`.

Filtre `GET /pomo/tasks?cmemProjectId=7` (combinable avec `since`) : tâches dont le lien
**courant** vaut 7, tombstones comprises dans le delta. Une tâche détachée du projet n'y
apparaît plus : garder le delta non filtré pour la synchronisation. Entier ≥ 1 sinon `422` ;
sur `/pomo/sessions` → `422` (`invalid_filter`). Même règle pour
`GET /pomo/tasks?cmemCalendarId=3`. La PWA lit et met à jour
l'avancement directement avec le même JWT (`GET /projets/projects/{id}/tasks`,
`PATCH /projets/tasks/{id}`).

### Paramètres

```http
PUT /pomo/settings

{ "settings": { "workSec": 1500, "shortBreakSec": 300, "longBreakSec": 900, "sessionsBeforeLongBreak": 4 } }
```

Document JSON opaque pour le serveur (objet, ≤ 64 Kio), renvoyé tel quel avec
`updatedAt`. Jamais enregistré : `{ "settings": {}, "updatedAt": null }`.

---

## Erreurs

| Code | Signification |
| - | - |
| 401 | JWT absent ou invalide |
| 404 | Ressource inconnue, supprimée ou d'un autre compte ; route hors contrat (`/pomo/engagement`, `/pomo/stats`, `/pomo/stripe/webhook`) |
| 405 | Méthode non prise en charge sur une route existante |
| 409 | Conflit `If-Unmodified-Since`, id pris, ressource supprimée |
| 422 | Validation — détail dans `errors[{ field, code, message }]` |
| 429 | Trop de demandes de support |

---

## Migrations

| Fichier | Description |
| - | - |
| [migrations/001_pomo_engagement.sql](migrations/001_pomo_engagement.sql) | `pomo_engagements` (Ph1A) — historique, retirée |
| `docs/versions-old/v-2-32-0/20261210_pomo_sync_support.sql` | `pomo_support_requests`, `pomo_sessions`, `pomo_tasks`, `pomo_settings` |
| `docs/v-2-33-0/20261211_drop_pomo_engagements.sql` | `DROP TABLE pomo_engagements` (3.0.0) |
| `docs/v-2-33-0/20261211_pomo_tasks_cmem_links.sql` | `pomo_tasks.cmem_project_id`, `cmem_task_id` |
| `docs/v-2-33-0/20261212_pomo_tasks_cmem_calendar.sql` | `pomo_tasks.cmem_calendar_id` |
