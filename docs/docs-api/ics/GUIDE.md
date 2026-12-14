# Guide — Module ICS / CalDAV

Version 2.0.0 · Base URL : `/calendars` (REST) · `/caldav` (CalDAV)

> Référence complète : [API_ICS_ENDPOINTS.json](API_ICS_ENDPOINTS.json)

## Table des matières

- [Vue d'ensemble](#vue-densemble)
- [Phases d'implémentation](#phases-dimplémentation)
- [Authentification](#authentification)
- [Flux typiques](#flux-typiques)
- [Endpoints — Calendriers](#endpoints--calendriers)
- [Endpoints — Événements](#endpoints--événements)
- [Endpoints — Récurrence](#endpoints--récurrence)
- [Endpoints — Tâches (VTODO)](#endpoints--tâches-vtodo)
- [Endpoints — Sessions de temps](#endpoints--sessions-de-temps)
- [Endpoints — Journaux (VJOURNAL)](#endpoints--journaux-vjournal)
- [Endpoints — Étiquettes (Tags)](#endpoints--étiquettes-tags)
- [Endpoints — Disponibilités (VFREEBUSY)](#endpoints--disponibilités-vfreebusy)
- [Rappels unifiés (v2.22.0, contrat #236)](#rappels-unifiés-v2220-contrat-236)
- [Endpoints — Notifications et RSVP](#endpoints--notifications-et-rsvp)
- [CalDAV](#caldav)
- [Import / Export ICS](#import--export-ics)
- [Erreurs](#erreurs)
- [Migrations](#migrations)

---

## Vue d'ensemble

Le module ICS/CalDAV gère des calendriers iCalendar conformes **RFC 5545** avec :

- CRUD calendriers et événements
- Export `.ics` (public via token, authentifié via JWT)
- Import `.ics` avec upsert par UID
- Récurrence RRULE (moteur simshaun/recurr)
- Support CalDAV complet (PROPFIND, REPORT, PUT, DELETE)
- Participants/ATTENDEE/ORGANIZER et iTIP METHOD:REPLY (Ph3)
- VTODO, VJOURNAL, VFREEBUSY (Ph5)
- Notifications email VALARM

---

## Phases d'implémentation

| Phase | Contenu | Statut |
| --- | --- | --- |
| Ph1 | CRUD calendriers/événements, export `.ics`, import `.ics`, CalDAV basique | Actif |
| Ph2 | PRIORITY, CLASS, TRANSP, champs enrichis | Actif |
| Ph3 | ATTENDEE, ORGANIZER, iTIP (RSVP), notifications email | Actif |
| Ph4 | EXDATE, RDATE, VALARM, DURATION | Actif |
| Ph5 | VTODO (5.1), VJOURNAL (5.2), VFREEBUSY (5.3) | Actif |

---

## Authentification

```http
Authorization: Bearer <jwt_token>
```

Seul `GET /calendar/{token}.ics` est public (pas de JWT).

---

## Flux typiques

### Créer un calendrier et des événements

```txt
POST /calendars                        → { id: 12 }
POST /calendars/12/events              → { id: 45 }  (événement simple)
POST /calendars/12/events              → { id: 46 }  (récurrent RRULE)
GET  /calendars/12/ics                 → fichier .ics complet
```

### Partager un calendrier publiquement

```txt
GET  /calendar/{share_token}.ics       → fichier .ics (sans auth, token généré à la création du calendrier)
```

### Partager un calendrier avec un utilisateur ou un groupe

```txt
POST /calendars/12/share               { user_id: 42, permission: "write" }
POST /calendars/12/share               { email: "a@b.com", permission: "read" }
POST /calendars/12/share               { group_id: 7, permission: "write" }  # tous les membres du groupe héritent de l'accès
GET  /calendars/12/share               → { shares: [{ shared_with_group_id: 7, group_name: "Famille", permission: "write" }, ...] }
DELETE /calendars/12/share             { group_id: 7 }                       # réservé au propriétaire du calendrier
```

### Import ICS — mise à jour

```txt
POST /calendars/12/ics/import          → { events_created: 3, events_updated: 7 }
# Upsert par UID RFC 5545 §3.8.4.7
```

### Synchronisation CalDAV (clients tiers)

Configurer le client CalDAV avec :

```txt
URL    : https://api.example.com/caldav/calendars/{user_id}/{calendar_id}/
Auth   : Basic  (email + mot de passe) ou Bearer JWT
```

---

## Endpoints — Calendriers

| Méthode | Endpoint | Description |
| --- | --- | --- |
| POST | `/calendars` | Créer un calendrier |
| GET | `/calendars` | Lister ses calendriers |
| GET | `/calendars/{id}` | Détails |
| PUT | `/calendars/{id}` | Modifier |
| PUT / PATCH | `/calendars/{id}/preferences` | Préférence d'affichage propre à l'usager (`hidden`) |
| DELETE | `/calendars/{id}` | Soft delete |
| DELETE | `/calendars/{id}/hard` | Suppression définitive |
| GET | `/calendars/{id}/ics` | Export ICS (authentifié) |
| POST | `/calendars/{id}/ics/import` | Import ICS → upsert |
| POST | `/calendars/import` | Créer depuis ICS (import initial) |
| POST | `/calendars/{id}/share` | Partager avec un utilisateur (`user_id`/`email`) ou un groupe (`group_id`) |
| GET | `/calendars/{id}/share` | Lister les partages (utilisateur ou groupe) |
| DELETE | `/calendars/{id}/share` | Supprimer un partage (`user_id`/`email`/`group_id`) |
| GET | `/calendar/{token}.ics` | Téléchargement public |

### POST /calendars

```json
{
  "title": "Réunions d'équipe",
  "description": "Calendrier partagé projets",
  "visibility": "private",
  "color": "#3498db",
  "timezone": "America/Montreal",
  "max_members": 100
}
```

### Visibilité par usager — `hidden`

Chaque calendrier renvoyé par `GET /calendars` porte `hidden` (booléen, `false` par
défaut). C'est une préférence **de l'usager courant** : sur un calendrier partagé,
chacun choisit ce qu'il voit, sans effet sur les autres ni sur le calendrier lui-même.
Un calendrier masqué reste dans la liste ; c'est au client de le filtrer (onglet
Calendrier de cmem_web, sélecteur de calendrier de Pomodoro…).

```http
PUT /calendars/3/preferences
{ "hidden": true }

→ 200 { "data": { "calendar_id": 3, "hidden": true } }
```

- `PATCH` accepté, même contrat.
- Ouvert au propriétaire, aux partages `read`/`write` et aux calendriers publics.
- `400` si `hidden` est absent ou non booléen ; `404` si le calendrier est inaccessible.

### POST /calendars/{id}/ics/import

- Corps : `multipart/form-data`, champ `icsfile`
- Nécessite accès en écriture (propriétaire ou partage write)
- UID existant → mise à jour, UID absent → création
- Retourne : `{ id, title, timezone, events_created, events_updated }`

---

## Endpoints — Événements

| Méthode | Endpoint | Description |
| --- | --- | --- |
| POST | `/calendars/{id}/events` | Créer un événement |
| GET | `/calendars/{id}/events` | Lister les événements |
| GET | `/calendars/{id}/events/{eventId}` | Détails |
| PUT | `/calendars/{id}/events/{eventId}` | Modifier |
| DELETE | `/calendars/{id}/events/{eventId}` | Supprimer (soft) |
| DELETE | `/calendars/{id}/events/{eventId}/hard` | Suppression définitive |

### POST /calendars/{id}/events — exemple complet

```json
{
  "title": "Réunion hebdo",
  "start_datetime": "2026-04-07T09:00:00",
  "end_datetime": "2026-04-07T10:00:00",
  "description": "Point d'équipe",
  "location": "Salle A",
  "all_day": false,
  "timezone": "America/Montreal",
  "status": "confirmed",
  "recurrence_rule": "FREQ=WEEKLY;BYDAY=TU;COUNT=10",
  "priority": 5,
  "class": "PRIVATE",
  "transp": "OPAQUE"
}
```

### Événement avec participants (Ph3)

```json
{
  "title": "Présentation client",
  "start_datetime": "2026-04-10T14:00:00",
  "end_datetime": "2026-04-10T15:00:00",
  "organizer_email": "alice@example.com",
  "organizer_name": "Alice",
  "attendees": [
    {
      "email": "bob@example.com",
      "name": "Bob",
      "role": "REQ-PARTICIPANT",
      "partstat": "NEEDS-ACTION",
      "rsvp": true,
      "cutype": "INDIVIDUAL"
    }
  ]
}
```

### Champs de l'événement

| Champ | Type | Description |
| --- | --- | --- |
| `title` | string (requis) | SUMMARY dans l'ICS |
| `start_datetime` | ISO 8601 | DTSTART |
| `end_datetime` | ISO 8601 | DTEND (exclusif avec `duration`) |
| `duration` | string | ex. `PT1H30M` — exclusif avec `end_datetime` |
| `all_day` | boolean | Événement toute la journée |
| `recurrence_rule` | string | RRULE valide RFC 5545 |
| `timezone` | IANA string | ex. `America/Montreal` |
| `status` | string | `confirmed` \| `tentative` \| `cancelled` |
| `priority` | integer 0–9 | 0=non défini, 1=haute, 5=normale, 9=basse |
| `class` | string | `PUBLIC` \| `PRIVATE` \| `CONFIDENTIAL` |
| `transp` | string | `OPAQUE` \| `TRANSPARENT` |
| `alarms` | array (Ph4) | `[{ action, trigger, description }]` |
| `exdates` | array (Ph4) | Dates d'exclusion de récurrence |
| `rdates` | array (Ph4) | Dates d'ajout à la récurrence |

---

## Endpoints — Récurrence

| Méthode | Endpoint | Description |
| --- | --- | --- |
| GET | `/calendars/{id}/events/{eventId}/occurrences` | Lister les occurrences d'un événement |
| GET | `/calendars/{id}/events/occurrences` | Occurrences de tous les événements du calendrier (`?start=&end=`) |
| PUT | `/calendars/{id}/events/{eventId}/occurrences` | Modifier une occurrence |
| DELETE | `/calendars/{id}/events/{eventId}/occurrences` | Supprimer/annuler une occurrence |
| GET | `/calendars/{id}/events/occurrences/expand` | Expansion RRULE à la demande, timezone-aware (`?start=&end=`) |
| GET | `/calendars/{id}/events/{eventId}/occurrences/expand` | Variante par événement de l'expansion à la demande |

### Expansion à la demande (`/occurrences/expand`)

Route additive (phase 3 rewrite cmem_web) : expanse la RRULE **à la volée sur la seule plage
demandée**, dans le `TZID` de l'événement (DST-safe), sans dépendre de la table
pré-calculée `event_occurrences` ni du CRON. Coexiste avec l'ancien chemin
(`/events/occurrences` sans `/expand`) qui reste inchangé pour le client Flutter — les deux
chemins lisent les mêmes exceptions (`is_cancelled`/`is_modified`).

```txt
GET /calendars/12/events/occurrences/expand?start=2026-03-01&end=2026-03-31
```

- `start`/`end` **requis** (contrairement à l'ancien chemin qui tolère leur absence grâce à
  la table pré-calculée) ; date-seule acceptée (`start` = minuit inclusif, `end` = fin de
  journée 23:59:59 inclusive).
- Occurrence annulée (EXDATE) → absente de la réponse ; occurrence modifiée (RECURRENCE-ID)
  → retournée avec ses `modified_*` déjà appliqués.
- Réponse : mêmes champs que l'ancien endpoint, sauf pas de champ `id` (occurrence non
  stockée) ni `is_on_demand`.
- RRULE hors du sous-ensemble supporté par `simshaun/recurr` → `422` explicite (jamais `500`).

### Exemples de RRULE

| Cas | RRULE |
| --- | --- |
| Chaque semaine le mardi | `FREQ=WEEKLY;BYDAY=TU` |
| Tous les jours ouvrables pendant 2 semaines | `FREQ=DAILY;BYDAY=MO,TU,WE,TH,FR;COUNT=10` |
| Le 1er lundi du mois | `FREQ=MONTHLY;BYDAY=1MO` |
| Chaque année le 25 décembre | `FREQ=YEARLY;BYMONTH=12;BYMONTHDAY=25` |

### Exceptions d'occurrence — double clé (`occurrence_id` XOR `occurrence_date`)

`PUT` et `DELETE /calendars/{id}/events/{eventId}/occurrences` acceptent **exactement une**
des deux clés (les deux présentes ou aucune → `400`) :

| Clé | Type | Usage |
| --- | --- | --- |
| `occurrence_id` | integer | Id de ligne `event_occurrences` — chemin historique (Flutter) |
| `occurrence_date` | string | Clé naturelle RECURRENCE-ID (RFC 5545 §3.8.4.4) — chemin `/expand` (client React) |

Comportement de `occurrence_date` :

- Formats acceptés : `YYYY-MM-DD` (cas courant) ou `YYYY-MM-DD HH:MM:SS` (désambiguïsation
  si plusieurs occurrences le même jour). Interprétée dans le `TZID` de l'événement.
- Ligne matérialisée existante pour `event_id` + date → réutilisée (pas de doublon).
- Aucune ligne : la date est validée contre la grille RRULE (même moteur d'expansion que
  `/expand`, exceptions appliquées) puis la ligne d'exception est **matérialisée à la demande**.
- Date hors grille RRULE → `404` (jamais de `500`, aucune ligne créée).
- `scope=all_future` opère sur `occurrence_date >= date` (et non `id >=`) : les occurrences
  antérieures et leurs exceptions restent intactes ; les occurrences futures non matérialisées
  sont matérialisées sur un horizon de 2 ans pour que l'annulation soit visible via `/expand`.
- Les réponses des deux endpoints incluent `occurrence_date`.
- `PUT` qui déplace l'occurrence vers un autre jour (`start_datetime` / `end_datetime`) :
  `occurrence_date` reste la date d'origine dans la série (RECURRENCE-ID) ; `/expand` renvoie
  l'occurrence sous cette clé avec le nouvel horaire. Utiliser la date d'origine pour toute
  modification ou annulation ultérieure.

```txt
DELETE /calendars/12/events/45/occurrences?occurrence_date=2026-08-11&scope=only_this
PUT    /calendars/12/events/45/occurrences?occurrence_date=2026-08-18
       body { "title": "Réunion déplacée", "scope": "only_this" }
```

### Portée de modification / suppression

```json
{
  "scope": "only_this"
}
```

| Valeur | Effet |
| --- | --- |
| `only_this` | Seulement cette occurrence |
| `all_future` | Cette occurrence et toutes les suivantes |
| `all` | Toutes les occurrences (supprime l'événement entier) |

---

## Endpoints — Tâches (VTODO)

> RFC 5545 §3.6.2 — Phase 5.1

| Méthode | Endpoint | Description |
| --- | --- | --- |
| POST | `/calendars/{id}/todos` | Créer une tâche |
| GET | `/calendars/{id}/todos` | Lister |
| GET | `/calendars/{id}/todos/{todoId}` | Détails |
| PUT \| PATCH | `/calendars/{id}/todos/{todoId}` | Modifier (les deux verbes sont équivalents : seuls les champs envoyés sont modifiés) |
| DELETE | `/calendars/{id}/todos/{todoId}` | Supprimer (soft) |

### Champs principaux

| Champ | Type | Description |
| --- | --- | --- |
| `title` | string (requis, max 2 000) | SUMMARY |
| `description` | string (max 16 000 000) | DESCRIPTION |
| `due` | date \| datetime | Échéance DUE |
| `status` | string | `NEEDS-ACTION` \| `IN-PROCESS` \| `COMPLETED` \| `CANCELLED` |
| `percent_complete` | integer 0–100 | Avancement |
| `estimated_minutes` | integer 0–16 777 215 \| `null` | Temps prévu en minutes (`X-ESTIMATED-MINUTES` à l'export) |
| `actual_minutes` | integer 0–16 777 215 \| `null` | Temps réel en minutes (`X-ACTUAL-MINUTES` à l'export) |
| `estimated_pomodoros` | integer 0–65 535 \| `null` | **Déprécié** — pomodoros prévus (`X-POMODORO-ESTIMATED` à l'export) |
| `completed_pomodoros` | integer 0–65 535 \| `null` | **Déprécié** — pomodoros faits (`X-POMODORO-COMPLETED` à l'export) |
| `priority` | integer 0–9 | Priorité |
| `recurrence_rule` | string | RRULE valide |
| `enc_alg` | string, max 32 | Algorithme de chiffrement client. `null` = tâche en clair |
| `enc_iv` | string, max 32 | Vecteur d'initialisation base64 |

### Temps prévu / réel en minutes

> Directive pomodoro #810

`estimated_minutes` (temps prévu) et `actual_minutes` (temps réel) sont acceptés sur `POST`,
`PUT` et `PATCH`, et restitués par tous les `GET` (détail, liste, corbeille) ; `null` par
défaut. Omis = inchangés, `null` explicite = remis à `null`. Valeur négative, décimale, non
entière ou supérieure à 16 777 215 → `400`. Toujours en clair, même quand `enc_alg` est
renseigné. Le temps réel est tenu par le client : le serveur ne le calcule pas et ne déduit
rien sur `percent_complete`.

Les tâches de projet (`/projets/*`) portent les mêmes champs, sous les mêmes noms snake_case
(prioritaires), avec l'alias camelCase `estimatedMinutes` / `actualMinutes` en entrée comme en
sortie pendant la transition #776. L'export `.ics` d'un calendrier les publie en
`X-ESTIMATED-MINUTES` / `X-ACTUAL-MINUTES` (`DURATION` de la RFC 5545 exclut `DUE` sur un
VTODO : non retenu).

### Compteurs Pomodoro (dépréciés)

> Directive pomodoro #774 — **dépréciés** par #810 au profit de `estimated_minutes` /
> `actual_minutes`. Toujours acceptés et restitués ; leur retrait sera un changement BREAKING,
> annoncé avec sa version.

`estimated_pomodoros` et `completed_pomodoros` sont acceptés sur `POST`, `PUT` et `PATCH`, et
restitués par tous les `GET` (détail, liste, corbeille) ; `null` par défaut. Omis = inchangés,
`null` explicite = remis à `null`. Valeur négative, décimale ou non entière → `400`. Toujours
en clair, même quand `enc_alg` est renseigné. Le serveur ne déduit rien de ces compteurs :
`percent_complete` reste fourni par le client.

Les tâches de projet (`/projets/*`) portent les mêmes compteurs, sous les mêmes noms
snake_case depuis la directive #776 (camelCase `estimatedPomodoros` / `completedPomodoros`
encore servi pendant la transition, déprécié).

### Chiffrement de bout en bout des tâches

> Directive `20260804_090000_cmem_web_vers_cmem2_API__e2e-taches-contacts`

Même modèle que les journaux : chiffrement intégral côté client (PBKDF2-SHA256 → AES-GCM 256),
serveur dépositaire d'octets opaques. Quand `enc_alg` est renseigné, seuls **`title` et
`description`** sont chiffrés ; le serveur ne leur applique **aucune** transformation.

Restent en clair, et doivent le rester : `due`, `dtstart`, `status`, `priority`,
`percent_complete`, `estimated_pomodoros`, `completed_pomodoros`, `estimated_minutes`,
`actual_minutes`, `categories`, `recurrence_rule`, `calendar_id`, `uid`. Le Gantt, le Kanban,
les rappels push et les échéances s'appuient dessus.

`enc_alg` / `enc_iv` sont acceptés sur `POST`, `PUT` et `PATCH`, et restitués par tous les `GET`
(détail, liste, corbeille). Envoyer `null` explicitement remet la tâche en clair ; omettre les
champs les laisse inchangés.

Les rappels push d'une tâche chiffrée affichent un libellé générique
(`DueScanner::genericBody`) — jamais le titre, jamais le blob.

L'export `.ics` restitue la valeur stockée telle quelle : pour une tâche chiffrée, `SUMMARY`
contient donc le base64. L'échappement RFC 5545 et le pliage à 75 octets sont réversibles, le
blob se reconstitue à l'octet près après dépliage.

Les tâches de projet (`/projets/*`) suivent le même contrat depuis la directive pomodoro #775
(`encAlg` / `encIv`, alias `enc_alg` / `enc_iv`). Exception : `GET /projets/projects/{id}/export.ics`
est une vue VEVENT en export seul, sans réimport — une tâche chiffrée y sort avec le libellé
générique « Tâche chiffrée » et sans description. L'aller-retour d'une tâche de projet chiffrée
passe par `export.json` / `import.json`, qui conservent le blob à l'octet près.

---

## Endpoints — Sessions de temps

> Directive `20260814_143000_cmem_web_vers_cmem2_API__time-tracking-sessions` (D3)

Suivi du temps passé sur une tâche sous forme de sessions start/stop (pas un compteur cumulé).
**Un seul minuteur actif à la fois par usager**, tous calendriers et tâches confondus — la
contrainte est appliquée en base (index `UNIQUE` sur une colonne générée), pas seulement côté
application.

| Méthode | Endpoint | Description |
| --- | --- | --- |
| POST | `/calendars/{id}/todos/{todoId}/time-sessions/start` | Démarrer une session |
| GET | `/calendars/{id}/todos/{todoId}/time-sessions` | Lister les sessions d'une tâche |
| GET | `/time-sessions/active` | Session en cours de l'usager, si existante |
| PATCH | `/time-sessions/{id}/stop` | Arrêter une session en cours |
| PUT \| PATCH | `/time-sessions/{id}` | Correction manuelle (`started_at`/`ended_at`/`note`) |
| DELETE | `/time-sessions/{id}` | Supprimer (hard delete — pas de corbeille) |

### Autorisation

Démarrer une session ou lister celles d'une tâche demande la même permission que
`GET .../todos/{id}` (accès en lecture au calendrier — pas nécessairement propriétaire de la
tâche, cohérent avec un calendrier partagé). Arrêter, modifier ou supprimer une session est
réservé au **propriétaire de la session** (celui qui l'a démarrée), indépendamment du
propriétaire de la tâche.

### Champs

| Champ | Type | Description |
| --- | --- | --- |
| `todo_id` | integer | Tâche rattachée |
| `started_at` | datetime | Début, posé serveur à la création |
| `ended_at` | datetime \| null | `null` = session en cours |
| `note` | string, max 2 000 | En clair, ou base64 opaque si `enc_alg` est renseigné |
| `enc_alg` | string, max 32 | Algorithme de chiffrement client. `null` = note en clair |
| `enc_iv` | string, max 32 | Vecteur d'initialisation base64 |

Le total de temps par tâche n'est pas agrégé côté serveur (calcul client à partir de la liste des
sessions) — pas de demande en ce sens à ce jour. Aucun gating `tenant_modules` : le module suit le
même régime que les tâches elles-mêmes (fonctionnalité socle, tous plans).

### Chiffrement de la note

Même convention que `title`/`description` des VTODO : chiffrement intégral côté client, le
serveur ne transforme jamais `note`. `null` explicite remet la note en clair ; omettre le champ
la laisse inchangée.

### Codes d'erreur spécifiques

| Code | Situation |
| --- | --- |
| `409 ACTIVE_SESSION_EXISTS` | `start` alors qu'une session est déjà en cours (`errors.active_session_id`) ; ou `PATCH` qui remettrait `ended_at` à `null` en conflit avec une autre session active |
| `409 SESSION_ALREADY_STOPPED` | `stop` sur une session déjà arrêtée |
| `400` | `PATCH` avec `ended_at` antérieur à `started_at` |

---

## Endpoints — Journaux (VJOURNAL)

> RFC 5545 §3.6.3 — Phase 5.2

| Méthode | Endpoint | Description |
| --- | --- | --- |
| POST | `/calendars/{id}/journals` | Créer une entrée |
| GET | `/calendars/{id}/journals` | Lister |
| GET | `/calendars/{id}/journals/{journalId}` | Détails |
| PUT \| PATCH | `/calendars/{id}/journals/{journalId}` | Modifier (les deux verbes sont équivalents : seuls les champs envoyés sont modifiés) |
| DELETE | `/calendars/{id}/journals/{journalId}` | Supprimer (soft) |

Statuts : `DRAFT` | `FINAL` | `CANCELLED`.

`related_to` (optionnel, string max 255) — UID du journal parent (RFC 5545 §3.8.4.5), accepté
sur `POST`/`PUT` ; envoyer `null` sur `PUT` retire le lien (directive
`20260713_161125_cmem_web_vers_cmem2_API`).

### Chiffrement de bout en bout

> Directive `20260803_165946_cmem_web_vers_cmem2_API__e2e-journaux-champs-chiffres`

Le chiffrement est fait **entièrement côté client** (WebCrypto : PBKDF2-SHA256 pour la
dérivation, AES-GCM 256 pour le contenu). Le serveur stocke et restitue des octets opaques :
il n'a besoin d'aucune primitive cryptographique. **Aucune clé, aucune passphrase, aucun code
de secours ne doit transiter vers l'API** — si l'API en reçoit un, c'est un bug client.

| Champ | Type | Défaut | Rôle |
| - | - | - | - |
| `enc_alg` | string, max 32 | `null` | Algorithme, ex. `AES-GCM-256`. `null` = journal en clair |
| `enc_iv` | string, max 32 | `null` | Vecteur d'initialisation base64 (12 octets → 16 caractères) |

Les deux champs sont acceptés sur `POST`, `PUT` et `PATCH`, et restitués par tous les `GET`
(détail, liste, corbeille). Sur `PUT`/`PATCH`, envoyer `null` explicitement remet le journal
en clair.

**Règle de non-transformation.** Quand `enc_alg` est renseigné, `summary` et `description`
contiennent du base64 opaque. Le serveur n'applique **aucune** transformation : ni
`strip_tags`, ni `htmlspecialchars`, ni purificateur HTML, ni normalisation d'espaces. Un seul
octet modifié rend le journal définitivement indéchiffrable — AES-GCM échoue à
l'authentification et il n'existe aucune récupération partielle.

**Longueurs.** Le base64 gonfle le contenu d'environ 4/3 : `summary` accepte jusqu'à 2 000
caractères (`VARCHAR(2000)`) et `description` jusqu'à 16 000 000 (`MEDIUMTEXT`). Encodage
`utf8mb4` — l'alphabet base64 (`A-Za-z0-9+/=`) traverse intact.

**Métadonnées en clair.** `dtstart`, `calendar_id`, `uid`, `status`, `categories`,
`related_to`, `url`, `created_at` et `updated_at` restent en clair et pleinement exploitables
par l'API : le client s'appuie dessus pour la note du jour, la revue hebdomadaire et la heatmap.

**Interdits côté serveur.** Aucun endpoint ne déchiffre, n'indexe ni ne résume un journal dont
`enc_alg` est renseigné (recherche, export, IA, notifications, courriels). Un contenu chiffré
qui devrait apparaître dans un gabarit de courriel ou une notification est remplacé par un
libellé générique — jamais le blob.

L'export `.ics` reste possible : l'échappement RFC 5545 et le pliage de lignes à 75 octets
appliqués par sabre/vobject sont réversibles et l'alphabet base64 ne contient aucun caractère
échappé, donc le blob se reconstitue à l'octet près après dépliage.

---

## Endpoints — Étiquettes (Tags)

> Directive `20260715_090000_cmem_web_vers_cmem2_API` — entité distincte de `/tags` (scopée
> utilisateur) : réservoir de noms d'étiquettes scopé par calendrier, partagé entre tous les
> membres, appliqué via `categories[]` sur events/todos/journals.

| Méthode | Endpoint | Description |
| --- | --- | --- |
| GET | `/calendars/{id}/tags` | Lister les étiquettes, triées par `name` |
| POST | `/calendars/{id}/tags` | Créer une étiquette |
| PUT | `/calendars/{id}/tags/{tagId}` | Renommer/recolorer — cascade sur `categories[]` |
| DELETE | `/calendars/{id}/tags/{tagId}` | Supprimer — cascade sur `categories[]` |

Autorisation identique aux autres sous-ressources du calendrier : lecture = tout membre avec
accès (`getUserPermissionForCalendar`), écriture (create/rename/delete) = tout membre en
écriture (`canUserWrite`), pas seulement le propriétaire.

Renommer ou supprimer un tag propage le changement (transaction serveur) dans le tableau
`categories[]` de tous les events/todos/journals du calendrier qui contiennent l'ancienne
valeur — le client n'a plus à boucler un `PUT` par enregistrement.

```http
POST /calendars/42/tags
{ "name": "urgent" }
→ 201 { "tag": { "id": 9, "calendar_id": 42, "name": "urgent", "color": null } }

POST /calendars/42/tags   { "name": "URGENT" }   (existe déjà, case-insensitive)
→ 409 TAG_ALREADY_EXISTS

PUT /calendars/42/tags/9   { "name": "priorité" }
→ 200 (tout event/todo/journal du calendrier 42 avec "urgent" dans categories → "priorité")
```

---

## Endpoints — Disponibilités (VFREEBUSY)

> RFC 5545 §3.6.4 — Phase 5.3

```http
GET /calendars/{id}/freebusy?start=2026-04-01&end=2026-04-30
```

Retourne les plages occupées (`TRANSP=OPAQUE`, ou sans `TRANSP`) sur la période demandée.
Récurrence expansée à la volée (RRULE `TZID`-aware, même moteur que
`/events/occurrences/expand`) : un événement récurrent OPAQUE produit **un créneau busy par
occurrence réelle** dans la plage — occurrence annulée absente, occurrence modifiée reflète
ses `modified_start_datetime`/`modified_end_datetime`. `end` date-seule normalisée en fin de
journée avant la requête (même correctif que `/occurrences`, directive `20260707_082006`,
étendu à ce chemin par la directive `20260708_200813`). `TRANSPARENT` toujours exclu.

```json
{
  "calendar_id": 12,
  "start": "2026-04-01 00:00:00",
  "end": "2026-04-30 23:59:59",
  "timezone": "America/Toronto",
  "busy": [
    { "start": "2026-04-07 09:00:00", "end": "2026-04-07 10:00:00", "summary": "Réunion" }
  ]
}
```

`summary` est masqué (`null`) si le calendrier est privé et l'appelant n'en est pas
propriétaire. Avec l'en-tête `Accept: text/calendar`, la réponse est un `VCALENDAR`/`VFREEBUSY`
(une propriété `FREEBUSY;FBTYPE=BUSY:` par occurrence).

---

## Rappels unifiés (v2.22.0, contrat #236)

Un rappel = un **canal** + un **délai** avant l'échéance. Même forme partout (événements,
tâches, tâches de projet, contacts, opportunités, défauts) :

```json
{ "type": "EMAIL", "minutes_before": 1440 }
```

`type` : `EMAIL` (courriel à l'adresse du compte) ou `DISPLAY` (push sur les appareils,
RFC 5545 `ACTION:DISPLAY`). En lecture, les formes héritées (`email`, `notification`,
`AUDIO`, clé `minutes`) sont normalisées.

### Trois niveaux

1. **Défaut par type** — `GET|PUT /notifications/defaults` : `event`, `recurring`,
   `task_due` (tâches et tâches de projet), `contact_followup` (relances et opportunités).
   Délais permis : `0, 5, 10, 15, 30, 60, 120, 1440, 2880`. Plage silencieuse et
   `show_entity_detail` du type valent pour les deux canaux.
2. **Liste par élément** — champ `notifications` des POST/PUT : remplace le défaut.
   Délai libre de `0` à `40320` (4 semaines), 10 rappels au plus.
3. **Appareil** — `GET|PUT|DELETE /notifications/devices[/{id}]` : types acceptés
   (`kinds`) et plage silencieuse propre. Filtre le push seulement.

`app_id` est obligatoire sur `/notifications/defaults` et `/notifications/devices`
(`422 APP_ID_REQUIRED`).

### Sémantique du champ `notifications`

| Valeur envoyée | Effet |
| - | - |
| absent | Création : défaut du type. Mise à jour : inchangé. |
| `null` | Revenir au défaut du type (stocké `NULL`). |
| `[]` | Aucun rappel pour cet élément. |
| `[...]` | Cette liste remplace le défaut du type. |

En lecture (détail, listing, expansion des occurrences) : `null` ou la liste normalisée.

| Code `422` | Cas | `field` |
| - | - | - |
| `REMINDER_CHANNEL_UNKNOWN` | `type` hors `EMAIL`/`DISPLAY` | `notifications.{i}.type` |
| `REMINDER_LEAD_INVALID` | délai non entier, hors `0..40320` (défauts : hors liste) | `notifications.{i}.minutes_before` |
| `REMINDER_DUPLICATE` | même `type` + délai deux fois | `notifications.{i}` |
| `REMINDER_TOO_MANY` | plus de 10 rappels | `notifications` |

`REMINDER_CHANNEL_UNSUPPORTED` (#440) est retiré : `DISPLAY` est accepté et envoyé.

### Envoi

Cron unifié `src/notifications/send_reminders.php` (les deux crontabs historiques
l'appellent, une par canal) :

- rappels effectifs = liste de l'élément, sinon défaut du type ;
- un rappel part à `échéance − minutes_before` ; s'il est passé depuis plus que la
  tolérance du type (60 min ; 7 jours pour `contact_followup`), il n'est pas envoyé ;
- `EMAIL` si `users.email_notifications_enabled` ; `DISPLAY` vers chaque appareil dont
  `kinds` contient le type, hors plages silencieuses (type et appareil) ;
- titre générique, sauf `show_entity_detail` du type et fiche non chiffrée ;
- idempotence : `reminder_log`, une ligne par (élément, occurrence, canal, délai, appareil) ;
- échéances date seule (tâche « toute la journée », tâche de projet, relance, clôture) :
  00:00 dans le fuseau de l'usager.

Le courriel part toujours à l'adresse du compte (`users.email`) : `notification_email`
est retiré depuis v2.26.0 (`PUT /users/me/notification-preferences` avec ce champ →
`422 FIELD_REMOVED`). La file `email_notification_queue` et ses routes
(`/notifications/email`, `/notifications/email/test`, `/notifications/email/{id}`,
`/notifications/send-email`) sont retirées depuis v2.26.0 (`404`).

---

## Endpoints — Notifications et RSVP

| Méthode | Endpoint | Description |
| --- | --- | --- |
| GET | `/notifications/defaults?app_id=` | Rappels par défaut par type (4 kind) |
| PUT | `/notifications/defaults` | Remplace les kind fournis |
| GET | `/notifications/devices?app_id=` | Appareils (abonnements push) |
| PUT | `/notifications/devices/{id}` | Types acceptés, plage silencieuse, libellé |
| DELETE | `/notifications/devices/{id}?app_id=` | Supprime l'abonnement (204) |
| POST | `/notifications/attendee-reply` | Réponse RSVP (iTIP) |

### POST /notifications/attendee-reply

```json
{
  "event_id": 45,
  "attendee_email": "bob@example.com",
  "partstat": "ACCEPTED"
}
```

Valeurs `partstat` : `ACCEPTED` | `DECLINED` | `TENTATIVE`.

---

## CalDAV

Configuration client (ex. macOS Calendrier, Thunderbird/Lightning) :

| Paramètre | Valeur |
| --- | --- |
| URL serveur | `https://api.example.com/caldav/` |
| URL calendrier | `https://api.example.com/caldav/calendars/{user_id}/{calendar_id}/` |
| Authentification | Basic (email + mot de passe) |
| Discovery | `OPTIONS /caldav/` |

| Méthode CalDAV | Endpoint | Description |
| --- | --- | --- |
| PROPFIND | `/caldav/` | Discovery ressources |
| GET | `/caldav/service-info` | Infos service |
| GET | `/caldav/mobile-config` | Config mobile |
| GET/PUT/DELETE | `/caldav/calendars/{uid}/{cid}/` | Opérations CalDAV |

---

## Import / Export ICS

### Export (authenticated)

```http
GET /calendars/{id}/ics
Authorization: Bearer <jwt>
```

### Export (public)

```http
GET /calendar/{share_token}.ics
```

### Import initial (nouveau calendrier)

```http
POST /calendars/import
Authorization: Bearer <jwt>
Content-Type: multipart/form-data

icsfile=@mon_calendrier.ics
```

### Import mise à jour (upsert)

```http
POST /calendars/{id}/ics/import
Authorization: Bearer <jwt>
Content-Type: multipart/form-data

icsfile=@mise_a_jour.ics
```

Règles de l'upsert :

- UID conforme UUID v4 → préservé
- UID absent ou non conforme → remplacé par nouveau UUID v4
- UID existant en base → mise à jour de l'événement
- UID absent en base → création

---

## Erreurs

| Code | Signification |
| --- | --- |
| 400 | Données manquantes ou format invalide (date, timezone, RRULE) |
| 401 | JWT absent ou invalide |
| 403 | Accès refusé (lecture seule, non membre) |
| 404 | Calendrier, événement ou ressource introuvable |
| 500 | Erreur serveur (parsage ICS, SMTP) |

---

## Migrations

| Fichier | Description |
| --- | --- |
| [migrations/](migrations/) | Migrations SQL du module ICS |
| [Proc_create_tables_ICS.sql](Proc_create_tables_ICS.sql) | Procédure de création des tables |
