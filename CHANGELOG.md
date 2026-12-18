# Changelog

Toutes les modifications notables de ce projet sont documentées ici.

Format : [Keep a Changelog](https://keepachangelog.com/fr/1.0.0/)
Versioning : [Semantic Versioning](https://semver.org/lang/fr/)

---

## [Unreleased]

### Ajouté

- Traque, Maîtres de Jeu (directive traque #915) : `GET /traque/gm/me` et `PUT /traque/gm/sector` (rôle `gm`), `GET /traque/admin/gm/list` et `PUT /traque/admin/gm/{user_id}/status` (rôle `traque_admin`). Un MJ suspendu lit son profil mais ne modifie plus son secteur (`403 gm_suspended`).
- Migration `20261218_game_masters.sql` : table `game_masters`, à appliquer avant le déploiement.
- Traque, combat (directive traque #918) : les attaques spéciales agissent. Jet de sauvegarde, puis poison de 2 dégâts par tour pendant 3 tours, cumulable. Nouveaux champs `saving_throw`, `poison` et `player_hp_current` dans `attack` et `flee`, `player_dead` et `session_status` dans une fuite ratée.
- Traque : `POST /traque/admin/monsters` sans `biome` le détecte par Overpass OSM ; `503 biome_detection_failed` si le service ne répond pas (directive traque #920).
- Migration `20261218_traque_combat.sql` : PV du monstre et poisons par combat, bonus de classe des personnages existants, accents des succès. À appliquer en utf8mb4 avant le déploiement.

### Modifié

- Traque : bonus de classe ajoutés aux caractéristiques à la création, en plus du bonus de race ; personnages existants mis à niveau par la migration (#918).
- Traque : le monstre attaque avec `floor(niveau / 2)` au lieu de `floor((niveau - 10) / 2)`, donc touche plus souvent (#918).

### Corrigé

- Traque : les PV du monstre sont les mêmes entre `combat/start` et `combat/attack`, et propres à chaque combat (directive traque #923).
- Traque : le repos redevient disponible après 30 min ou 4 h ; un décalage de fuseau ajoutait 5 h (#923).
- Traque : une fuite ratée qui met le joueur à 0 PV est une défaite et clôt le combat (#923).
- Traque : un combat resté 30 minutes sans action ne bloque plus les suivants (#923).
- Traque : accents des succès (#923).
- Traque : un monstre tué réapparaît après 2 h, avec son biome. Rien ne le ranimait (#920).
- Traque : les requêtes à Overpass portent un `User-Agent` (elles étaient refusées, 406) et un échec est journalisé au lieu de donner le biome `urban` (#920).

---

## [2.42.0] — 2026-12-18

### Ajouté

- Traque : `GET /traque/roles/me` renvoie les rôles actifs de l'usager connecté (directive traque #915).
- Traque, rôle `traque_admin` : `GET /traque/admin/players` (pagination, recherche par nom ou courriel), `GET|PATCH /traque/admin/players/{user_id}` (`character_name`, `hp_current`, `xp`), `GET|POST /traque/admin/monsters` et `GET|PUT|DELETE /traque/admin/monsters/{id}`. Un monstre déjà combattu ne se supprime pas (`409 monster_in_use`) : le retirer avec `is_alive: false` (#915).

### Modifié

- **BREAKING** — Traque : `POST /traque/players/create` exige 16 ans, quel que soit le mode d'inscription (directive traque #916). Sans date de naissance au compte, le champ `birthdate` (`YYYY-MM-DD`) est requis, puis enregistré au compte. Codes 422 : `birthdate_required`, `invalid_birthdate`, `age_restriction`. Les personnages déjà créés ne sont pas recontrôlés.
- **BREAKING** — Traque : `POST /traque/monsters/{id}/respawn` est réservé au rôle `traque_admin` (403 sinon). Tout joueur connecté pouvait retirer un monstre de la carte sans combat (#919).
- `POST /users/register` refuse une `birthdate` inexistante (`2000-02-31`) ou future par « Format birthdate invalide » ; la première était reportée au mois suivant.
- Traque : `GET /traque/monsters/nearby` lit le niveau du personnage en base (1 sans personnage). L'en-tête `X-Player-Level` est ignoré : un client ne peut plus falsifier son niveau, et un navigateur n'a plus d'en-tête CORS à faire autoriser (directive traque #914).

---

## [2.41.1] — 2026-12-17

### Corrigé

- Puzzle, parties partagées : `image_label` suit `Accept-Language` (fr, en, es, de, pt, repli sur le français) dans `GET /v2/puzzle/shared` et `POST /v2/puzzle/shared/join` ; il était toujours en français (directive puzzle #902).
- Puzzle, parties partagées : `completion` est arrondi vers le bas et ne vaut 100 que lorsque toutes les pièces sont verrouillées ; 199 pièces sur 200 donnaient 100 (#902).

---

## [2.41.0] — 2026-12-17

### Ajouté

- Puzzle : parties partagées sans compte, par lien, jusqu'à 6 joueurs (#896).
  - `POST /v2/puzzle/shared` avec `display_name` et sans `partner_pseudo` crée une partie à rejoindre : la réponse contient `invite_code` (48 h) et `invite_expires_at`.
  - `POST /v2/puzzle/shared/join` (`code`, `display_name`) prend une place ; `POST /v2/puzzle/shared/{uid}/invite` (créateur) renouvelle le code et annule l'ancien.
  - `leave` libère la place sans fermer la partie ; si le créateur part, son rôle passe au plus ancien joueur restant.
  - Nouveaux codes d'erreur : `INVITE_INVALID` (404), `GAME_FULL`, `NAME_TAKEN`, `TOO_MANY_GAMES`, `NOT_LINK_GAME` (409), `RATE_LIMITED` (429, 20 codes erronés par heure et par IP).
  - Champs ajoutés : `max_players` et `players[]` (`seat`, `name`, `is_creator`, `is_you`, `active`) dans la liste et `state`, `players[]` dans `events`, `held_by_seat` et `by_seat` sur les pièces et les événements.
  - Variables `.env` : `PUZZLE_SHARED_MAX_PLAYERS`, `PUZZLE_SHARED_MAX_GAMES_PER_DEVICE`, `PUZZLE_SHARED_MAX_PIECES`, `PUZZLE_SHARED_INVITE_HOURS`, `PUZZLE_JOIN_MAX_FAILS_PER_IP_HOUR`.
  - Migration : `docs/v-2-41-0/20261217_puzzle_shared_players.sql`, à appliquer avant le code puis à rejouer après le déploiement.
- Parties par lien, réglages et blocs de pièces (directive puzzle #898).
  - `rows`, `cols` (requis, `rows` × `cols` = `piece_count`), `piece_type` (`jigsaw` ou `square`) et `rotation_enabled`, renvoyés par la création, `join`, la liste et `state`. Avec la rotation, le serveur tire l'orientation de départ et `state` contient aussi les pièces du bac.
  - `pick` accepte `piece_ids` et `drop` accepte `pieces`, tout ou rien, dans une seule transaction ; `errors.piece_id` nomme la pièce en cause.
  - Positions en double précision, rendues telles que reçues ; seul `locked: true` verrouille une pièce.
- Admin puzzle (directive puzzle #899) : `POST /puzzle/admin/themes/{slug}/thumb` remplace la miniature ; `label_de` et `label_pt` acceptés et servis aux joueurs (`Accept-Language`) ; un nom envoyé vide est effacé, sauf `label_fr` (`422`) ; les routes admin `thumb`, `image` et `thumb/theme` servent aussi les contenus inactifs. Migration `docs/v-2-41-0/20261217_puzzle_translations_de_pt.sql`, à appliquer avant le code.

### Modifié

- `/v2/puzzle/shared/*` accepte un appareil sans compte : `GET /v2/puzzle/shared` répond `200` avec une liste vide et les routes d'une partie où il ne joue pas répondent `404 SHARED_NOT_FOUND` (au lieu de `401 AUTH_REQUIRED`). Seule la création avec `partner_pseudo` exige encore un compte. Les parties par pseudonyme fonctionnent comme avant.
- `POST /v2/puzzle/shared` : 1 000 pièces au maximum, `422` au-delà. `pick` et `drop` répondent `422` pour un numéro de pièce hors de la partie.
- `POST /v2/puzzle/backup/claim` ignore l'appareil appelant et rend la sauvegarde la plus récente du compte, Android ou web (directive puzzle #897). `404 BACKUP_NOT_FOUND` si aucun autre appareil n'en a.
- `PUT /puzzle/admin/themes/{slug}` et `/images/{uid}` refusent un corps multipart (`415 JSON_REQUIRED`) : il était ignoré avec une réponse `200`.

### Corrigé

- Dates puzzle décalées de 5 h (heure UTC étiquetée `-05:00`) : `saved_at` de `GET /v2/puzzle/backup`, `last_activity_at` et `at` des parties partagées, `created_at` des images.
- `thumb_url` des thèmes dans l'admin pointait vers la route des joueurs, inaccessible avec un JWT.
- Parties partagées : un coup joué pendant la lecture de `state` pouvait être perdu par le polling.

---

## [2.40.0] — 2026-12-17

### Ajouté

- Puzzle gratuit pour tous (directive puzzle #893) : `GET /v2/puzzle/themes`, `GET /v2/puzzle/themes/{slug}/images`, `POST /v2/puzzle/carousel/replace-all` et `GET|POST /v2/puzzle/backup` répondent à tout `device_token` valide, sans compte. `403 SUBSCRIPTION_REQUIRED` n'est plus jamais renvoyé.
- Limites de débit, réponse `429` avec `errors.code = RATE_LIMITED` et en-tête `Retry-After` : `POST /v2/puzzle/backup`, 30 par heure et par appareil, toutes IP confondues (`PUZZLE_BACKUP_MAX_PER_DEVICE_HOUR`) ; `POST /v2/devices/{android|web|windows}/register` sans JWT, 30 nouveaux appareils par heure et par IP, toutes apps (`DEVICE_REGISTER_MAX_PER_IP_HOUR`). Un `device_uuid` déjà connu et un appel avec JWT ne sont jamais limités.
- Maintenance : la sauvegarde puzzle d'un appareil sans compte est effacée après 180 jours d'inactivité (`PUZZLE_ANON_BACKUP_PURGE_DAYS`, 0 = jamais). L'appareil est conservé.
- Compte en attente d'approbation : `POST /v2/puzzle/auth/link-device`, ainsi que `register` et `pseudonym` de `/v2/devices/*` pour `app_id=puzzle`, lui sont ouverts ; il peut créer une partie partagée et y être invité. Ses autres accès restent fermés.

### Modifié

- **BREAKING** `POST /v2/puzzle/backup/claim` exige un appareil lié au compte propriétaire du pseudonyme : sinon `403 BACKUP_CLAIM_FORBIDDEN`, même réponse si le pseudonyme n'existe pas. `404 PSEUDONYM_NOT_FOUND` n'est plus renvoyé.
- `/v2/puzzle/shared/*` : appareil non lié → `401 AUTH_REQUIRED` (au lieu de `403 SUBSCRIPTION_REQUIRED`) ; compte suspendu → `403 ACCOUNT_SUSPENDED`, et `404 PARTNER_NOT_FOUND` s'il est invité.

### Corrigé

- `GET /v2/puzzle/shared` répondait toujours `500` (colonne `ps.creator_id` inconnue dans une table dérivée).
- Doc puzzle : contrat des parties partagées aligné sur le code (`partner_pseudo`, `games`, `state`, rotation en quarts de tour, `204` à la suppression).

### Retiré

- Variable `PUZZLE_DEBUG_PREMIUM` (contournement de l'abonnement en développement), devenue sans objet.

### Sécurité

- `backup/claim` renvoyait la sauvegarde du propriétaire d'un pseudonyme sans vérifier le compte de l'appareil appelant.

---

## [2.39.0] — 2026-12-14

### Ajouté

- Temps prévu / réel des tâches en minutes (directive pomodoro #810) : colonnes `estimated_minutes` / `actual_minutes` (`MEDIUMINT UNSIGNED`, `NULL` par défaut) sur `calendar_todos`, migration `docs/20261214_calendar_todos_minutes.sql`. Acceptés sur `POST`/`PUT`/`PATCH` de `/calendars/{id}/todos` et `/projets/*` (snake_case prioritaire, alias camelCase `estimatedMinutes` / `actualMinutes` sur `/projets/*`), restitués par tous les `GET` (détail, liste, corbeille), `export.json` / `import.json` et l'export `.ics` du calendrier (`X-ESTIMATED-MINUTES` / `X-ACTUAL-MINUTES`). Omis = inchangés, `null` explicite = remis à `null`, `400` si négatif, non entier ou > 16 777 215 (`422` à l'import JSON). Toujours en clair, même avec `enc_alg` ; temps réel tenu par le client, aucune logique serveur sur `percent_complete`.

### Déprécié

- `estimated_pomodoros` / `completed_pomodoros` (et `estimatedPomodoros` / `completedPomodoros`) sur les tâches (#810), remplacés par `estimated_minutes` / `actual_minutes`. Toujours acceptés et restitués ; leur retrait sera un changement BREAKING annoncé avec sa version.

### Modifié

- Interne : `ICS\Utils\PomodoroCounters` renommé `ICS\Utils\TaskCounters` (plafond par champ), partagé par les deux familles de tâches.

### Retiré

- Code mort ICS (task #780) : `TodoController::exportTodosIcs()` et `IcsGenerator::generateTodosCalendar()`, jamais routés (`GET /calendars/{id}/todos.ics` n'a jamais existé). Aucun impact client : l'export VTODO passe par `GET /calendars/{id}/ics`. `test_ics_generator_uid_dtstamp.php` §3 teste désormais le VTODO via `generateCalendar()`, le chemin réellement servi.

---

## [2.38.0] — 2026-12-13

### Ajouté

- Pomo — lien session → tâche cmemweb (directive pomodoro #778) : champ `cmemTaskKey` sur `/pomo/sessions` (colonne `pomo_sessions.cmem_task_key VARCHAR(32) NULL`, migration `docs/20261213_pomo_sessions_cmem_task_key.sql`). Valeur `project:<id>` (tâche de projet) ou `todo:<id>` (VTODO), motif `^(project|todo):[1-9][0-9]*$` vérifié sur la valeur brute (aucun espace), ≤ 32 caractères, ou `null` (défaut) ; non vérifiée contre `/projets` ni `/calendars` (ordre de synchro libre) ; `422` sinon. Acceptée en `POST` et `PUT` (fusion partielle, `null` retire le lien), renvoyée dans les réponses, la liste et le delta `?since=`. `taskId` (UUID) inchangé pour les anciennes sessions. `SyncSchema` gagne une contrainte `pattern` sur les champs chaîne. Docs `API_POMO_ENDPOINTS_v4_0_0.json`, `docs/docs-api/pomo/GUIDE.md`, `docs/entrypoints.md`. Tests `test_pomo_sync.php` 4.40 à 4.54.

---

## [2.37.0] — 2026-12-13

### Ajouté

- Compteurs Pomodoro sur les tâches (directive pomodoro #774) : colonnes `estimated_pomodoros` / `completed_pomodoros` (`SMALLINT UNSIGNED`, `NULL` par défaut) sur `calendar_todos`, migration `docs/20261213_calendar_todos_pomodoros.sql`. Acceptés sur `POST`/`PUT`/`PATCH` et restitués par tous les `GET` (détail, liste, corbeille) de `/calendars/{id}/todos` (snake_case) et de `/projets/*` (`estimatedPomodoros` / `completedPomodoros`, alias snake_case acceptés en entrée). Omis = inchangés, `null` explicite = remis à `null`, `400` si négatif ou non entier. Toujours en clair, même quand `enc_alg` est renseigné ; aucune logique serveur sur `percent_complete`. Inclus dans l'export/import JSON de projet (`422` si invalide) et dans l'export `GET /calendars/{id}/ics` (`X-POMODORO-ESTIMATED` / `X-POMODORO-COMPLETED`). Helper partagé `ICS\Utils\PomodoroCounters`. Docs `API_PROJETS_ENDPOINTS.json` (1.1.0), `docs/docs-api/ics/GUIDE.md`, `API_ICS_ENDPOINTS.json`, `docs/entrypoints.md`. Test `test_pomodoro_counters.php` (72 assertions).
- Chiffrement de bout en bout des tâches de projet (directive pomodoro #775) : `enc_alg` / `enc_iv` sur `/projets/*`, même contrat que les VTODO. Acceptés en `POST /projets/projects/{id}/tasks` et `PATCH /projets/tasks/{id}` (alias camelCase `encAlg` / `encIv`, omis = inchangés, `null` explicite = retour au clair, `400` si non chaîne ou > 32 caractères) ; restitués en `encAlg` / `encIv` par tous les `GET` (détail, liste, corbeille) et par `export.json`, relus par `import.json` (`422` si invalide). `title` / `description` jamais transformés (aller-retour octet pour octet testé : 2 000 / 200 000 caractères). `export.ics` de projet : libellé générique « Tâche chiffrée », sans description. Assistant, MCP, rappels et résumé quotidien couvraient déjà toute ligne `calendar_todos` chiffrée. Docs `API_PROJETS_ENDPOINTS.json` (1.2.0, section `chiffrement_e2e`), `docs/docs-api/ics/GUIDE.md`, `docs/entrypoints.md`. Test `test_projets_e2e.php` (47 assertions).
- Casse des champs de tâche uniformisée (directive pomodoro #776) : `/projets/*` adopte le snake_case et les noms des VTODO de `/calendars/{id}/todos`. Toute tâche renvoyée (POST, PATCH, GET détail / liste / corbeille, `export.json`) porte en plus `percent_complete`, `estimated_pomodoros`, `completed_pomodoros`, `enc_alg`, `enc_iv`, `is_all_day`, `completed`, `created_at`, `updated_at`, `parent_id`, `depends_on[{task_id, type, lag_days}]` ; ces champs sont acceptés en entrée (POST, PATCH, `import.json`), la clé snake_case l'emportant sur sa jumelle camelCase. `updatedAt` (jeton ISO UTC de `If-Unmodified-Since`, commun à toute l'API) reste servi. Docs `API_PROJETS_ENDPOINTS.json` (1.3.0, section `casse_des_champs`), `docs/entrypoints.md`, `docs/docs-api/ics/GUIDE.md`. Test `test_projets_casing.php` (47 assertions) ; `test_pomodoro_counters.php` 14.2 adapté (export double casse).

### Déprécié

- `/projets/*` : champs de tâche en camelCase (`percentComplete`, `estimatedPomodoros`, `completedPomodoros`, `encAlg`, `encIv`, `allDay`, `completedAt`, `createdAt`, `parentId`, `dependsOn` et ses `taskId` / `lagDays`), en entrée comme en sortie (directive #776). Encore servis et acceptés pendant au moins une version mineure ; le retrait (BREAKING) sera annoncé par directives à cmem_web et pomodoro avant livraison. `updatedAt` n'est pas concerné.

---

## [2.36.0] — 2026-12-12

### Retiré

- **BREAKING** — `POST /pomo/support` retiré (directive pomodoro #758) : la route répond `404`, avec ou sans JWT. La PWA Pomodoro appelle `POST /support` avec `app_id=pomodoro` depuis le 2026-12-12 (contrat et limite horaire inchangés). Contrôleur `Pomo\Controllers\SupportController` supprimé ; `AuthGroups\Controllers\SupportController::submit()` perd son paramètre `$forcedAppId`. Plugin pomo 4.0.0 (`API_POMO_ENDPOINTS_v4_0_0.json`, ex-`v3_0_0`).
- Table `pomo_support_requests` supprimée (directive pomodoro #758) : migration `docs/20261212_drop_pomo_support_requests.sql` (`DROP TABLE IF EXISTS`). Plus écrite depuis v2.33.0, elle était vide en prod (vérifié le 2026-12-12). Retirée de l'export du compte (`GET /users/me/export`, section `pomo_support_requests`) et de `backup_pomo.php`. Docs `docs/docs-api/pomo/`, `docs/docs-api/support/`, `docs/entrypoints.md`, README. Tests `test_support.php`, `test_pomo_sync.php`, `test_user_export.php`.

### Corrigé

- OAuth CIMD : le document de métadonnées de Claude (`https://claude.ai/oauth/mcp-oauth-client-metadata`) était refusé (« grant_type non pris en charge ») parce qu'il déclare aussi `urn:ietf:params:oauth:grant-type:jwt-bearer` ; la connexion de Claude échouait en prod depuis v2.35.0. Les types en trop sont maintenant ignorés : `grant_types` doit contenir `authorization_code` et `response_types` doit contenir `code` (quand ces champs sont présents). Tests `test_mcp_cimd.php` (1.23 à 1.25).

---

## [2.35.0] — 2026-12-12

### Ajouté

- Serveur MCP, phase 4 — écriture des tâches de projet (tâche cmem #734) : `create_task` accepte `project_id` (projet possédé, exclusif de `calendar_id`) avec `parent_id` et `depends_on` (tâches du même projet, lien fin → début) ; `update_task` et `delete_task` acceptent les tâches des projets de l'usager, avec `parent_id` (`null` = retirer), `depends_on` (remplace la liste) et `percent_complete` (aussi pour les tâches de calendrier). Écriture en transaction validée par `GraphValidator` : une boucle de hiérarchie ou de dépendances est refusée sans rien écrire. Échéances des tâches de projet stockées en UTC comme `POST /projets/projects/{id}/tasks`. `mcp_audit` journalise `project_id`. Page de consentement : `tasks.write` couvre les tâches de projet. Docs `docs/docs-api/mcp/` (GUIDE + JSON 1.3.0). Tests `test_mcp_write.php` (section 6).
- MCP `update_task` : un `percent_complete` fourni sans `status` ajuste le statut — 100 % passe la tâche à « Terminée » (avec date de complétion), 1 à 99 % passe une tâche « À faire » à « En cours » ; un `status` explicite reste prioritaire, une tâche annulée n'est pas rouverte sous 100 %. Tâches de calendrier et de projet. Tests `test_mcp_write.php` (section 7).
- Serveur MCP, phase 4 — CIMD en plus de la DCR (tâche cmem #735) : un client peut utiliser comme `client_id` l'URL https de son document de métadonnées (`client_id_metadata_document_supported: true` dans `/.well-known/oauth-authorization-server`). `/oauth/authorize` lit le document (IP publiques seulement, requête épinglée sur l'IP vérifiée, sans redirection, 5 s, 5 Ko, limite par IP), exige `client_id` identique à l'URL, des `redirect_uris` de la liste fermée et un client public (`none`), puis range le client sous un identifiant interne `cmd_…` (aucune migration) ; `/oauth/token` et `/oauth/revoke` acceptent l'URL. Nouvelle variable `MCP_CIMD_ENABLED` (défaut `true`). Document de test `GET /oauth/dev-client-metadata` hors production. Tests `test_mcp_cimd.php` (40).
- Serveur MCP, phase 4 — une occurrence d'un événement récurrent (tâche cmem #736) : `update_event` et `delete_event` acceptent `occurrence_date` (date d'origine donnée par `list_events`). Seule cette occurrence est modifiée (titre, horaire, description, lieu — horaire saisi en heure de l'usager, rangé dans le fuseau de l'événement, durée conservée) ou annulée, sans toucher à la série. Exception rangée dans `event_occurrences` comme `PUT/DELETE …/occurrences` (`only_this`, clé date). `recurrence_rule` / `notifications` refusés avec `occurrence_date`. `mcp_audit` journalise `occurrence_date`. Tests `test_mcp_write.php` (section 8).
- Serveur MCP, phase 4 — liens croisés (tâche cmem #737) : nouvel outil en lecture `list_links` (`type` event/task/project, `id`), visible avec `calendar.read` ou `tasks.read`. Liens `/links` de Cmemweb (app `cmemweb`, portée owner-strict), entrants et sortants, vers événements, tâches (avec `project_id`) et projets ; titre des tâches chiffrées masqué ; liens vers contacts, fichiers, journaux et autres éléments hors du consentement seulement comptés (`hidden_count`). `McpTools` reçoit les scopes du jeton ; `TOOL_SCOPES` accepte une liste « l'un ou l'autre ». Tests `test_mcp.php` (section 11) ; nombres d'outils de `test_mcp_write` / `test_mcp_oauth` ajustés (14 / 8 / 6).

### Corrigé

- Récurrence avec `COUNT` : l'expansion à la demande (`/events/occurrences/expand`, `/occurrences/expand` par événement, disponibilités, outils MCP) appliquait `COUNT` à partir du début de la plage demandée au lieu du début de la série — une série `FREQ=WEEKLY;COUNT=4` réapparaissait sur toute plage postérieure à sa fin. Les occurrences d'avant la plage sont maintenant comptées quand la règle porte un `COUNT` (`RecurrenceService::expandInRangeTzAware`). Tests `test_ics_occurrences_expand.php` (section 9).
- `PUT /calendars/{id}/events/{eventId}/occurrences` (`scope=only_this`) : déplacer une occurrence vers un autre jour (`start_datetime` + `end_datetime` d'une autre date) réécrivait sa clé `occurrence_date` (RECURRENCE-ID) avec la nouvelle date ; l'exception n'était plus retrouvée à l'expansion et l'occurrence revenait à sa date et à son contenu d'origine. La clé reste maintenant la date d'origine dans la série. Tests `test_ics_occurrences_exceptions_by_date.php` (section 9).
- MCP `list_tasks` : l'échéance des tâches de projet (stockée en UTC) est convertie en heure locale de l'usager au lieu d'être affichée telle quelle.

---

## [2.34.0] — 2026-12-12

### Ajouté

- Calendriers — visibilité par usager stockée côté serveur (directive pomodoro #755) : `GET /calendars` renvoie `hidden` (booléen, `false` par défaut) pour chaque calendrier, propre à l'usager courant ; un calendrier masqué reste listé, le client filtre. Nouvelle route `PUT|PATCH /calendars/{id}/preferences` `{ "hidden": bool }` → `200 { calendar_id, hidden }`, ouverte au propriétaire, aux partages `read`/`write` et aux calendriers publics, sans effet sur le calendrier ni sur les autres usagers ; `400` si `hidden` absent ou non booléen, `404` si inaccessible. Migration `docs/20261212_calendar_user_prefs.sql` (table `calendar_user_prefs`, clé (`calendar_id`, `user_id`), FK en cascade) ; table ajoutée à `backup_ics.php`. Docs `docs/docs-api/ics/` (GUIDE + JSON), index `docs/entrypoints.md`. Tests `test_calendar_hidden.php`.
- Serveur MCP, phase 3 — écriture (tâche cmem #727) : outils `create_event`, `update_event`, `delete_event` (scope `calendar.write`) et `create_task`, `update_task`, `delete_task` (scope `tasks.write`), dans les calendriers possédés ou partagés en écriture ; heure locale de l'usager, RRULE validée, rappels `notifications`, quota `max_tasks`, suppressions douces (corbeille). Refus : tâches de projet (phase 4), tâches chiffrées, calendriers en lecture seule. Les scopes d'écriture ne sont accordés que si l'usager coche la case « Modifications » de la page de consentement (`grant_write=1`) ; sans `scope` demandé, l'accès reste en lecture. Chaque appel d'écriture est journalisé dans `mcp_audit` (identifiants touchés, `DONE` / `FAILED`, sans contenu). Le JWT de dev reste en lecture seule. `list_tasks` renvoie aussi `notifications` et reconnaît les tâches « journée entière » créées par l'API. Docs `docs/docs-api/mcp/` (GUIDE + JSON). Tests `test_mcp_write.php`.
- Serveur MCP, phase 2 — connexion de Claude par OAuth 2.1 (tâche cmem #718) : métadonnées `GET /.well-known/oauth-protected-resource` (aussi au chemin suffixé `/mcp`, RFC 9728) et `GET /.well-known/oauth-authorization-server` (RFC 8414) ; `POST /oauth/register` (DCR RFC 7591, URL de retour limitées à Claude et au loopback) ; `GET|POST /oauth/authorize` (page HTML servie par cmem2 : code OTP par courriel puis consentement Loi 25 ; l'accord active le module `mcp`) ; `POST /oauth/token` (PKCE S256 obligatoire, code à usage unique de 10 min, jeton d'accès 1 h, rafraîchissement 30 jours rotatif, réutilisation → famille révoquée) ; `POST /oauth/revoke` (RFC 7009) ; `GET /oauth/clients` et `DELETE /oauth/clients/{client_id}` (JWT, applications connectées). Scopes de lecture seulement (`calendar.read`, `tasks.read`, `offline_access`) : `/mcp` filtre `tools/list` et refuse les outils hors scope (`-32602`). Jetons opaques, empreinte SHA-256 seule stockée. Export du compte : sections `oauth_tokens` et `mcp_audit` ; purge quotidienne dans `src/cron/cleanup.php`. Migration `docs/20261212_mcp_oauth.sql` (tables `oauth_clients`, `oauth_auth_codes`, `oauth_tokens`, `mcp_audit`). Nouvelles variables `.env` : `MCP_OAUTH_REDIRECT_URIS`, `MCP_OAUTH_REGISTER_PER_HOUR`, `MCP_OAUTH_TOKEN_PER_MINUTE`, `MCP_AUDIT_RETENTION_DAYS`. Docs `docs/docs-api/mcp/` (GUIDE + JSON), index `docs/entrypoints.md`. Tests `test_mcp_oauth.php`.
- Serveur MCP pour Claude, phase 1 (tâche cmem #711, plan `docs/PLAN_mcp_cmemweb.md`) : nouveau plugin `src/mcp/` (`Mcp\`), `POST /mcp` en JSON-RPC 2.0 sans état (`initialize`, `ping`, `tools/list`, `tools/call` ; notifications → `202` ; `GET`/`DELETE` → `405` ; aucun `Mcp-Session-Id`). Sept outils en lecture : `list_calendars`, `list_events` (récurrences développées, 62 jours et 50 événements au plus), `get_event`, `search_events`, `get_freebusy` (événements transparents exclus), `list_tasks` (calendriers possédés + partagés ; tâches de projet avec `project=all` ou un id de projet) et `list_projects`. Dates en heure locale de l'usager, tâches chiffrées masquées, descriptions tronquées à 2 000 caractères. Sans jeton valide : `401` + `WWW-Authenticate: Bearer resource_metadata=…`. Accès : module `mcp` coché et activé (`403 MODULE_NOT_AVAILABLE`), limite de 120 requêtes/min par usager (`429`). Phase 1 : JWT cmem2 accepté seulement avec `MCP_DEV_ALLOW_JWT=true` hors production ; OAuth en phase 2. Nouvelles variables `.env` : `MCP_ENABLED`, `MCP_DEV_ALLOW_JWT`, `MCP_RATE_LIMIT_PER_MINUTE`, `MCP_ALLOWED_ORIGINS`. Docs `docs/docs-api/mcp/` (GUIDE + JSON), index `docs/entrypoints.md`. Tests `test_mcp.php`.
- Clé de module `mcp` (`CmemModules::KEYS`, ENUM `module_key` de `tenant_modules` et `user_module_grants`) : migration `docs/20261212_module_mcp.sql`. Docs modules, access et core à jour.

### Modifié

- Module Assistant : la journalisation des outils passe par l'interface `Assistant\Services\ActionLogger` (implémentée par `AssistantStore`), pour que le serveur MCP puisse réutiliser `AssistantTools` avec son propre journal en phase 3. Aucun changement de comportement.

---

## [2.33.0] — 2026-12-12

### Ajouté

- Support commun à toutes les applications JdB (directive pomodoro #743) : `POST /support` (JWT seulement), corps `{ app_id, email, message, kind?, infos? }`. `app_id` lu dans le corps, la query ou l'en-tête `X-App-Id`, et doit être une application connue (`AppRegistry`). `kind` vaut `support` (défaut), `amelioration` ou `bug`. Réponse `201 { reference_id }` (`SUP-AAAA-NNNNNN`) ; `422` si invalide, `429` au-delà de 5 demandes par heure et par compte, toutes applications confondues. Courriel à l'équipe avec l'`app_id` dans le sujet, confirmation à l'usager. Table commune `support_requests` (migration `docs/v-2-33-0/20261211_support_requests.sql`, reprise des lignes de `pomo_support_requests` avec les mêmes id et références). Export du compte : section `support_requests` ; sauvegarde `backup_core.php`. Docs `docs/docs-api/support/` (GUIDE + JSON), index `docs/entrypoints.md`. Tests `test_support.php`.
- Pomo — lien vers un calendrier cmemweb ordinaire (directive pomodoro #749) : champ `cmemCalendarId` sur les tâches, même contrat que `cmemProjectId` (entier ≥ 1 ou `null`, défaut `null`, non vérifié contre `/calendars`, `422` si invalide, fusion partielle en `PUT`, renvoyé dans les listes et le delta). Couplé à `cmemTaskId`, il désigne un VTODO hors projet lisible par `GET /calendars/{id}/todos/{todoId}`. Filtre `GET /pomo/tasks?cmemCalendarId=N` (mêmes règles que `?cmemProjectId=`). Aucune exclusivité imposée avec `cmemProjectId`. Migration `docs/v-2-33-0/20261212_pomo_tasks_cmem_calendar.sql` (`ALTER TABLE pomo_tasks ADD cmem_calendar_id`, sans FK). Docs `GUIDE.md` et `API_POMO_ENDPOINTS_v3_0_0.json`, tests `test_pomo_sync.php` (5.40 à 5.62).
- Pomo — liens cmemweb sur les tâches (directive pomodoro #744) : champs `cmemTaskId` et `cmemProjectId` (entier ≥ 1 ou `null`, défaut `null`, indépendants) acceptés en `POST /pomo/tasks` et `PUT /pomo/tasks/{id}` (fusion partielle, `null` retire le lien), renvoyés dans les listes et le delta `?since=`. Non vérifiés contre `/projets` (le client gère le `404`) ; non entier ou ≤ 0 → `422`. `cmemProjectId` permet de rattacher une tâche Pomo à un projet entier, avec ou sans tâche précise. Filtre `GET /pomo/tasks?cmemProjectId=N` (combinable avec `?since=`, égalité sur la valeur courante, tombstones du projet incluses dans le delta ; entier ≥ 1 sinon `422`, `422 invalid_filter` sur `/pomo/sessions`). Migration `docs/v-2-33-0/20261211_pomo_tasks_cmem_links.sql` (`ALTER TABLE pomo_tasks` : `cmem_project_id`, `cmem_task_id`, sans FK). Docs `GUIDE.md` et `API_POMO_ENDPOINTS_v3_0_0.json`, tests `test_pomo_sync.php` (5.15 à 5.39).

### Déprécié

- `POST /pomo/support` devient un alias de `POST /support` avec `app_id=pomodoro` (directive pomodoro #743). Son contrat ne change pas ; il écrit maintenant dans `support_requests` et partage la limite horaire. Il sera retiré quand la PWA Pomodoro aura basculé sur `POST /support`, en même temps que la table `pomo_support_requests` (plus écrite).

### Retiré

- **BREAKING (pomo 3.0.0)** — Ph1A retirée (directive pomodoro #701) : `POST /pomo/engagement` (waitlist / sondage public) répond désormais 404. Aucune donnée de l'ancienne API pomo-api n'est transférée (décision du 2026-12-10 : la PWA v2 repart sans reprise, l'app Flutter v1.2.1 n'appelle pas cmem2_API). Code retiré : `EngagementController`, modèle `Engagement`, `EngagementValidator` ; le middleware pomo résout désormais le JWT sur toutes les routes. `Pomo\Services\MaintenanceService` ne compte plus `pomo_engagements`, `AccountPurgeService` ne la purge plus.
- Migration `docs/v-2-33-0/20261211_drop_pomo_engagements.sql` : `DROP TABLE IF EXISTS pomo_engagements` (à appliquer après déploiement du code).
- Docs : `API_POMO_ENDPOINTS_v2_0_0.json` → `API_POMO_ENDPOINTS_v3_0_0.json`, `GUIDE.md`, `docs/entrypoints.md`, README, `plugin.json` (3.0.0, `public_routes` vide).

### Corrigé

- `src/cron/backup/backup_pomo.php` sauvegarde les tables réelles du plugin (`pomo_support_requests`, `pomo_sessions`, `pomo_tasks`, `pomo_settings`) au lieu de la seule `pomo_engagements` et de noms prévisionnels qui n'existent pas.

### Sécurité

- `docs/docs-api/core/migrations/create_proc_reset_auth_groups.sql` : retrait des deux `INSERT` d'amorçage (`users` : hashes bcrypt de l'admin et de `user@cmem2.com` ; `api_keys` : hashes des clés « Bootstrap API Key ») publiés dans le dépôt public (task #702). Aucun compte dev ou prod n'utilise ces hashes et les clés API n'existent plus depuis v2.0.0 : aucune rotation requise. L'historique git conserve l'ancien contenu.

## [2.32.0] — 2026-12-10

### Ajouté

- `pomo` v2.0.0 — backend de la PWA Pomodoro (directive pomodoro #690). `app_id` `pomodoro` ajouté à la liste officielle (`verify-code` / `login` créent le lien compte ↔ application) ; origine CORS `https://pomodoro.journauxdebord.com` ajoutée (dev et prod ; `http://localhost:5173` reste dev seulement). Ph1B `POST /pomo/support` (JWT) : enregistrement, `reference_id` `SUP-AAAA-NNNNNN`, courriel équipe (`ACCESS_ADMIN_NOTIFY_EMAIL`) et confirmation, 5 demandes/heure/compte (429). Ph2 synchro « local d'abord » (JWT, par utilisateur) : `GET/POST /pomo/sessions`, `PUT/DELETE /pomo/sessions/{id}`, idem `/pomo/tasks`, `GET/PUT /pomo/settings` (document JSON opaque ≤ 64 Kio) — ids UUID v4 générés par le client (rejeu de `POST` → 200 sans effet, id d'un autre compte → 409), suppressions en tombstones, delta `?since=` → `{items, deleted, serverTime}` (comparaison inclusive), `updatedAt` serveur et `If-Unmodified-Since` → 409 avec `data.current`, fusion partielle sur `PUT`. Pas de `/pomo/stats` ni de Stripe (Ph3 abandonnée). Export du compte (`GET /users/me/export`, complet) : sections `pomo_sessions`, `pomo_tasks`, `pomo_settings`, `pomo_support_requests`. `POST /pomo/engagement` (Ph1A) conservé en attendant le transfert des données de `pomo-api`. Migration `docs/20261210_pomo_sync_support.sql` (4 tables, FK `users.id` en cascade), appliquée sur dev et prod (2026-12-10) ; déployé en prod le 2026-12-10, retour pomodoro. Doc `API_POMO_ENDPOINTS_v2_0_0.json` (renommé depuis v1_0_0) et `GUIDE.md` réécrits. Test `test_pomo_sync.php` (90 contrôles).
- `quiz` — temps restant calculé par le serveur (directive kestyon #676). `GET /quiz/session/{sid}` (racine) et `GET /quiz/sessions/{sid}/results` (objet `session`) renvoient `question_remaining_sec` (`time_limit_sec` − écoulé depuis le début de la question courante, borné à 0, `null` si `time_mode = unlimited`) et `total_remaining_sec` (`total_time_sec` − écoulé depuis `started_at`, borné à 0, `null` sauf `time_mode = total`) ; les deux `null` hors session `active`. Écoulé calculé par l'horloge de la base (`TIMESTAMPDIFF`). Corrige le mode « total » relancé à chaque question et la minuterie remise à zéro après rechargement côté client. Aucun refus de réponse tardive ni fin automatique. Migration `docs/20261208_quiz_question_started_at.sql` (`quiz_sessions.question_started_at`, posé à chaque `next`), appliquée sur dev et prod (2026-12-08) ; déployé en prod le 2026-12-08, retour kestyon #678. Test `test_quiz_timer.php` (58 contrôles).

## [2.31.0] — 2026-12-07

### Ajouté

- `carte_ouverte` — phase 9, travaux routiers et projets du PQI (directive carte_ouverte #670). Nouvelle CLI `import_travaux.php` (`--source=<id>[,…]`, `--toutes`, `--fichier`, `--surveiller`) : ingestion de 6 sources de chantiers (MTMD, Montréal, Québec WZDx, Laval, Saguenay, Trois-Rivières) et du tableau de bord du PQI (CSV le plus récent par CKAN), toutes CC-BY 4.0 ; normalisation au modèle commun (dates UTC, géométries simplifiées à ~5 m), remplacement par source en transaction, purge des chantiers terminés, source en échec conservée avec erreur notée. Minimisation : Montréal `organizationname`/`submittercategory`, Laval `RESPONSABLE` et Trois-Rivières `DESCRIPTION` (noms de personnes) jamais stockés. `GET /carte/fiche` : `couches.travaux` (500 m, 20 au plus, triés par distance, `couverture_municipale` pour 66023/23027/65005/94068/37067, directions WZDx fusionnées) et `couches.projets_pqi` (par nom de municipalité SDA, lieux multiples éclatés, alias Jonquière/Chicoutimi/La Baie… → Saguenay, « En service » exclu, 30 au plus). Nouvelle route `GET /carte/travaux` : GeoJSON brut `application/geo+json` sans enveloppe, `max-age=3600`, gzip (≈ 700 → 100 Ko). `GET /carte/couches` : 7 entrées de provenance. `--surveiller` : alerte journalisée (exit 3) au-delà de 48 h (PQI : 8 j). Migration `docs/20261207_carte_travaux.sql` (4 tables), appliquée sur dev et prod (2026-12-07) ; première ingestion prod 8,4 s (1 858 chantiers, 562 projets PQI). Cron installé sur dev et prod (`docs/cron.md`). Test `test_carte_travaux.php` (100 contrôles).
- `app_id` `kestyon` ajouté à la liste officielle des applications (directive kestyon #668) : `verify-code` / `login` avec `app_id=kestyon` (champ ou en-tête `X-App-Id`) crée le lien compte ↔ application (`GET /users/me/apps`, export, déliaison, `items.app_id`). Test `test_app_links.php` § 11c.
- `carte_ouverte` — section « Territoire » de la fiche (directive carte_ouverte #652) : `GET /carte/fiche` renvoie en tête `couches.territoire` = `{ statut, municipalite, mrc, region, css_fr, css_en }`, chacun `{ code, nom }` ou `null` hors de tout territoire (`indisponible` tant qu'un des 5 découpages manque). Sources CC-BY 4.0 : SDA 1/20 000 (MRNF) pour les municipalités, MRC et régions ; territoires scolaires du MEQ (version SDA), les 3 commissions à statut particulier (crie, Kativik, Littoral) dans `css_fr` et `css_en`. `GET /carte/couches` liste la provenance de `regions`, `mrc`, `municipalites`, `css_fr`, `css_en` (`municipalites: []`). Nouvelle table `carte_limites` (migration `docs/20261206_carte_limites.sql` : un polygone par ligne, rectangle englobant indexé + index spatial, test point-dans-polygone en PHP sur le WKB). Nouvelle option CLI `import_couches.php --limites --dir=<dossier>` (copies carte_ouverte `code`/`nom` ou fichiers officiels SDA/MEQ, lecture ligne à ligne des gros GeoJSON, tout ou rien) et `--telecharger-meq` (rafraîchit les 3 fichiers MEQ et leur provenance : mise à jour mensuelle). L'import municipal ignore désormais les entrées de limites de `couches.json`. Test `test_carte_ouverte.php` § T1–T9.
- `carte_ouverte` — cron mensuel des territoires scolaires (directive #652) : le 5 du mois, `--limites --telecharger-meq` sur dev (04:15) puis prod (04:45), journaux `~/logs/carte_limites_{dev,prod}.log` ; `docs/cron.md` réaligné sur le crontab réel (lignes Stripe / Play Store retirées, push et booking ajoutés).
- `carte_ouverte` — vague Lanaudière (directive carte_ouverte #635) : 69 municipalités importées en dev et prod (2026-12-04) depuis `lanaudiere.zip` (SHA-256 `1ab8faea57659686…`, données hors web dans `~/carte_donnees/vagues/lanaudiere/`), dont Mascouche réimportée (6 points de référence inchangés). Prod : 69/69 en 40,7 s, pic mémoire 500 Mo (62906 : 11,1 s). `GET /carte/couches` liste les 69 codes sur les 5 couches « terrain » ; Joliette `ok` sur les 5 couches. Nouvelle option CLI `import_couches.php --vague=<dossier>` (`municipalites.json` + un dossier `<code>/` par municipalité, temps et mémoire par municipalité, un échec n'arrête pas les suivantes, sortie 1) ; `memory_limit` relevé à 1 536 Mo pour la CLI. Test `test_carte_ouverte.php` § V1–V5.
- `carte_ouverte` — vague Laval (directive carte_ouverte #638) : Laval (65005) importée en dev et prod (2026-12-04) par `--vague` depuis `laval.zip` (SHA-256 `8f33bf88…`, données dans `~/carte_donnees/vagues/laval/`), 2,6 s, pic 184 Mo (69 001 points Internet, 2 997 milieux humides). `GET /carte/couches` liste 70 codes ; Chomedey `ok` sur les 5 couches ; fiches de Lanaudière inchangées. Import seul, sans changement de code.
- `carte_ouverte` — vague Montréal (directive carte_ouverte #640/#641) : 16 municipalités de l'agglomération (Montréal 66023 et les 15 villes reconstituées) importées en dev et prod (2026-12-04) par `--vague` depuis `montreal.zip` (SHA-256 `bcf810df…`, données dans `~/carte_donnees/vagues/montreal/`). Prod : 16/16 en 24,4 s, pic 294 Mo (66023 : 12,9 s, 110 019 points Internet) ; dev 7,2 s. Totaux : 166 469 points Internet, 7 579 milieux humides, 39 zones agricoles, 33 zones inondables, 29 surfaces de feux. `GET /carte/couches` liste 86 codes ; Montréal (boul. René-Lévesque O.), Westmount et Dorval `ok` sur les 5 couches ; fiches de Lanaudière et Laval inchangées. Import seul, sans changement de code.
- `carte_ouverte` — 14 dernières vagues régionales (directive carte_ouverte #644) : 1 172 municipalités (Bas-Saint-Laurent, Saguenay–Lac-Saint-Jean, Capitale-Nationale, Mauricie, Estrie, Outaouais, Abitibi-Témiscamingue, Côte-Nord, Nord-du-Québec, Gaspésie–Îles-de-la-Madeleine, Chaudière-Appalaches, Laurentides, Montérégie, Centre-du-Québec) importées en dev et prod (2026-12-05) par `--vague` ; 14 archives vérifiées (SHA-256), données dans `~/carte_donnees/vagues/<région>/` (7,3 Go décompressés). Dev : 850 s, prod : 861 s, pic mémoire 671 Mo (89040 Senneterre ; 88902 : 639 Mo, 20,6 s). Base : `carte_objets` ≈ 5 Go par cible (dev 414 → 4 975 Mo, prod 381 → 5 031 Mo). `GET /carte/couches` liste 1 258 codes sur les 5 couches « terrain » (les 17 régions) ; 14 villes-centres, Québec, Saguenay, Sept-Îles, Chibougamau et le TNO 99060 `ok` sur les 5 couches ; Kitcisakik (89802) et Kawawachikamach (99065) : Internet `ok` sans point proche ; fiches de Lanaudière, Laval et Montréal inchangées. Incident prod : redémarrage de MariaDB (erreur 2006) pendant Saguenay–Lac-Saint-Jean, transaction de 91042 annulée sans données partielles, reprise de la région puis des suivantes avec pause entre régions. Import seul, sans changement de code.

### Modifié

- `GET /carte/fiche` : `Cache-Control: max-age` réduit de 86400 à 3600 s (la fiche porte désormais des données vivantes, #670).
- Tests `test_carte_ouverte.php` C5.1, C6 et S4.1 : points « hors municipalité importée » remplacés (Ottawa ; municipalité synthétique 99999 déplacée en Ontario), périmés depuis l'import du Québec complet (#644).
- `carte_ouverte` : préfiltre des objets par rectangle englobant indexé au lieu de l'index spatial (point 4 de #601) — colonnes `carte_objets.min_lon/min_lat/max_lon/max_lat` remplies à l'import, index `idx_carte_objets_bbox` (remplace `idx_carte_objets_couche_mun`). Supprime l'erreur InnoDB 1207 intermittente sur `carte_objets`. Migration `docs/20261204_carte_objets_bbox.sql` (objets existants complétés), appliquée sur dev et prod (2026-12-04).
- `carte_ouverte` : l'import garde les objets encodés (JSON + rectangle) au lieu des tableaux décodés et libère chaque fichier après lecture ; insertions groupées plafonnées à 8 Mo.
- `carte_ouverte` : la fiche lit les polygones candidats en WKB et fait le test point-dans-polygone anneau par anneau (même lancer de rayon). Corrige un `500` en prod dans les territoires non organisés (62906 : 5 polygones de feux de 24 Mo, 330 Mo une fois décodés en GeoJSON, au-delà des 128 Mo du PHP web) ; pic 46 Mo, fiche 62906 en ~210 ms. Test `test_carte_ouverte.php` § V4 (WKB = GeoJSON sur 11 440 points) et V5 (mémoire < 64 Mo) ; C5.2 reformulé (le point hors de Mascouche tombe désormais dans 60037).

## [2.30.0] — 2026-12-04

### Ajouté

- `carte_ouverte` : champ facultatif `sources_liees` dans `GET /carte/couches` (directive carte_ouverte #625) — jeux de données complémentaires à attribuer (CC-BY / Licence du gouvernement ouvert – Canada), tableau `[{ titre, producteur, licence, licence_url, lien_officiel }]` repris de `couches.json` à l'import ; présent pour `internet` (pseudo-logements PHH 2021, ISDE) et `sante` (relevé des urgences, MSSS), absent pour les autres couches. Migration `docs/20261204_carte_sources_liees.sql` (colonne JSON `carte_couches.sources_liees`), appliquée sur dev et prod (2026-12-04) ; code déployé en prod (`1342539`) ; 64015 et services réimportés sur dev et prod (`couches.json` de `~/carte_donnees` complétés, copies `.bak-20261204`). Docs `docs/docs-api/carte_ouverte/` (GUIDE + JSON). Test `test_carte_ouverte.php` § L1–L2.

- `carte_ouverte` phase 5 — services à proximité (directive carte_ouverte #613) : `GET /carte/fiche` renvoie 3 nouvelles couches `ecoles`, `sante` (`urgence`, `clsc`) et `epiceries`, chacune `{ statut, proches: [{ cat, langue (écoles), nom, adresse, distance_m }] }` : l'établissement le plus proche par couple (`cat`, `langue`) à 50 km au plus, haversine en PHP après un rectangle englobant. Ces couches couvrent tout le Québec, indépendamment des municipalités importées (un point à Gaspé les reçoit, couches « terrain » `indisponible`) ; couche non importée ou en erreur → `indisponible` sans bloquer les autres. `GET /carte/couches` les liste avec leur provenance (`municipalites: []` ; épiceries OSM sous ODbL 1.0). Import CLI `import_couches.php --services --dir=` (remplacement complet par couche, transaction) ; l'import municipal ignore désormais ces couches (sinon leur emprise couvrait tout le Québec). Migration `docs/20261203_carte_services.sql` (table `carte_services`), appliquée sur dev et prod (2026-12-03) ; code déployé en prod (`0f15abb`) ; services importés sur dev et prod (données hors web dans `~/carte_donnees/services`). Docs `docs/docs-api/carte_ouverte/` (GUIDE + JSON), index. Test `test_carte_ouverte.php` § S1–S7 (3 points de référence à ±2 m, Gaspé, aucun service à 50 km, couche absente).

- Application `carteouverte` (directive carte_ouverte #615, favoris chiffrés de bout en bout) : ajoutée à `AppRegistry::APP_IDS`. Elle est donc acceptée à la connexion (`verify-code`, `login` → lien compte ↔ application), dans `items.app_id` (`POST /items`, filtre `GET /items?app_id=`), dans `GET|DELETE /users/me/apps` et dans l'export. `json_item` est déjà stocké tel quel (aucune normalisation, colonne `LONGTEXT`) ; il est désormais documenté comme contenu chiffré possible (`json_item.enc_alg` marqueur, `json_item.ct` opaque) dans `docs/docs-api/items/GUIDE.md` et dans le tableau des contenus chiffrés de `docs/entrypoints.md`. Docs `core` et `items` (JSON + GUIDE) : listes de valeurs à jour. Tests : `test_items.php` § 11c (aller-retour d'un `ct` de 12 ko), `test_app_links.php` § 11b.

- Plugin `app_words` (directive XMGame #600, Wondloop « Mot du jour ») : liste de mots validés partagée par application et par langue (`xmgame` : `fr`, `en`). `GET /apps/{app}/words?lang=` public, `ETag` / `If-None-Match` → `304`, `Cache-Control: public, no-cache`. `POST /apps/{app}/words` ouvert aux invités (`device_id` UUID, JWT facultatif) : mot normalisé (NFD sans diacritiques, majuscules, œ → OE), `^[A-Z]{5,7}$` sinon `422 INVALID_WORD` / `INVALID_LANG`, revérifié côté serveur sur Wiktionary (opensearch + catégories, même méthode que le client) → `201`, `200` si déjà présent (sans appel), `422 WORD_NOT_FOUND`, `503 DICTIONARY_UNAVAILABLE` ; limite 20 vérifications / h par appareil + IP et 100 / h par IP (`429 RATE_LIMITED`). Auteur (`device_id`, `user_id`) et date conservés.
- Modération : `GET /apps/{app}/admin/words?lang=` (lignes avec auteur et dates) et `DELETE /apps/{app}/admin/words/{lang}/{word}` (retrait bloquant, `422 WORD_REMOVED` à un nouvel ajout ; `?purge=1` efface), JWT ADMINISTRATEUR / SUPERADMINISTRATEUR.
- CORS : `If-None-Match` toujours autorisé (comme `X-App-Id`).
- Migration `docs/20261202_app_words.sql` : table `app_words`. Appliquée sur dev et prod (2026-12-02) ; code déployé en prod (`d890ebc`).
- Docs : `docs/docs-api/app_words/` (GUIDE + JSON), index `docs/entrypoints.md`. Tests : `test_app_words.php` (66 assertions, vrai Wiktionary).

- Plugin `carte_ouverte` (directive carte_ouverte #595, phase 4) : routes publiques sans JWT, rate-limitées par IP (60/min) — `GET /carte/couches` (provenance CC-BY de chaque couche + municipalités couvertes, `Cache-Control` 1 h) et `GET /carte/fiche?lon=&lat=` (croisement d'un point avec `zone_agricole`, `zones_inondables`, `milieux_humides`, `feux_foret`, `internet` ; `statut` `ok`/`indisponible` par couche ; `422` hors Québec ; `Cache-Control` 24 h). Préfiltre par index spatial MariaDB, point-dans-polygone et haversine en PHP comme `carte_ouverte/src/lib/geo.ts` ; repli sans index spatial sur l'erreur InnoDB 1207. Import CLI `src/carte_ouverte/cli/import_couches.php --municipalite= --dir=` (transactionnel, ré-exécutable) et `--supprimer=`. Migration `docs/20261202_carte_ouverte.sql` (4 tables `carte_*`), appliquée sur dev et prod ; Mascouche (64015) importée sur dev et prod (données hors web dans `~/carte_donnees/64015`). Docs `docs/docs-api/carte_ouverte/` (GUIDE + JSON). Test `test_carte_ouverte.php` (6 points de référence).
- `carte_ouverte` : Mascouche (64015) réimportée sur dev et prod avec sa limite municipale officielle `limite_64015.geojson` (SDA, MRNF, V2026-11, CC-BY 4.0 ; directive carte_ouverte #602) au lieu du rectangle englobant : un point hors de la limite donne désormais 5 couches `indisponible` (ex. `-73.54, 45.82`), les 6 points de référence sont inchangés. Test `test_carte_ouverte.php` : C1.4 et C5.2.
- Journaux : pour `/carte/*`, la query string et l'IP sont remplacées par `[NOT_LOGGED]` (`LoggingMiddleware`, `LogService::logEntry`).

- Résumé quotidien par courriel du module Assistant (API-09, task #259, directive cmem_web #589) : `GET|PUT /assistant/daily-summary` `{ enabled, send_time "HH:MM" }` (défaut `{ false, "07:00" }`, `422` si format invalide). Le cron des rappels (`send_reminders.php`, canal courriel) envoie le résumé une fois par jour local du compte, entre `send_time` et `send_time` + 60 min : tâches non terminées dues ce jour-là, puis section « En retard » (20 au plus) ; rien si aucune tâche, titres des tâches chiffrées masqués, SMTP personnel puis repli système. Aucun envoi si le module est retiré ou éteint, ou si `email_notifications_enabled` est faux. Aucun appel au modèle. Aucune nouvelle ligne de crontab : le cron courriel existant (chaque minute) suffit.
- `users.timezone_mode` (`auto` par défaut | `fixed`), exposé par `GET /users/me` et modifiable par `PUT /users/me` (`422` si autre valeur) : indicateur lu par les clients pour garder un fuseau saisi à la main, sans effet côté serveur (directive cmem_web #589). Inclus dans l'export des données.
- Migration `docs/20261201_daily_summary_timezone_mode.sql` : `users.timezone_mode`, table `assistant_daily_summary`. Appliquée sur dev et prod (2026-12-02).
- Docs : `docs/docs-api/assistant/` (GUIDE + JSON), `docs/docs-api/core/` (GUIDE + JSON). Tests : `test_assistant_daily_summary.php`, `test_user_timezone.php` (§ 9b).

### Corrigé

- `POST /users/avatar` effaçait `users.timezone` (champ non repris dans la mise à jour du profil) ; le fuseau et `timezone_mode` sont maintenant conservés.

## [2.29.0] — 2026-12-01

### Ajouté

- Défi CAPTCHA Cloudflare Turnstile sur `POST /users/register` (plan login-bot-defense, phase 5, task #550) : en mode `RISK_MODE=enforce`, au-delà de `SIGNUP_CHALLENGE_PER_IP_HOUR` (défaut 3) inscriptions par IP ou `SIGNUP_CHALLENGE_GLOBAL_HOUR` (défaut 30) au total sur 1 h glissante, la requête reçoit `429 CHALLENGE_REQUIRED` avec `errors.site_key` et aucun compte n'est créé ; la même requête renvoyée avec un `captcha_token` valide passe (Turnstile injoignable : échec ouvert). Les limites dures `SIGNUP_MAX_*` donnent toujours `429 RATE_LIMIT_EXCEEDED`, jeton ou non. En mode `observe`, le défi est seulement journalisé.
  - `SignupGuardService::verdictSignup()` (`allow` / `challenge` / `drop`), `finalVerdict()` et `checkSignup()` ; `/auth/send-code` inchangé (refus silencieux, pour ne pas révéler qu'un courriel est inconnu).
  - Docs : `docs/docs-api/core/GUIDE.md` et `API_ENDPOINTS.json` (`captcha_token` sur register). Tests : `test_signup_captcha.php`.

## [2.28.0] — 2026-11-30

### Ajouté

- Défi CAPTCHA Cloudflare Turnstile (plan login-bot-defense, phase 3, task #541) : en mode `RISK_MODE=enforce`, une requête au-delà du seuil de défi sur `/auth/login`, `/auth/send-code`, `/auth/restore-account`, `/users/request-password-reset` ou `/users/resend-verification-email` reçoit `429 CHALLENGE_REQUIRED` avec `errors.site_key` ; la même requête renvoyée avec un `captcha_token` valide passe.
  - `CaptchaService` vérifie le jeton par `siteverify`, seulement sur un verdict « challenge » : aucun appel réseau pour les requêtes ordinaires. Cloudflare injoignable ou secret absent : échec ouvert, la requête passe et un avertissement est journalisé. Un jeton valide ne lève jamais un `drop` (`RATE_LIMIT_EXCEEDED`).
  - Nouvelles variables : `TURNSTILE_SECRET`, `TURNSTILE_SITE_KEY`, `CAPTCHA_SIMULATION` (développement seulement : jeton factice `XXXX.DUMMY.TOKEN.XXXX` accepté, aucun appel Cloudflare).
  - dev-cmem2 passe en `RISK_MODE=enforce` avec simulation. La production passe en `enforce` après le déploiement de cette version : cmem_web gère le défi depuis sa v1.27.0 (directives #572, #577). Directives #578 à #581 vers puzzle, kestyon, jesaisquand et XMGame pour gérer `CHALLENGE_REQUIRED` à leur tour.
  - Docs : `docs/docs-api/core/GUIDE.md` (§ Anti-brute-force) et `API_ENDPOINTS.json` (`captcha_token` sur les 5 endpoints). Tests : `test_captcha.php` (42) ; `test_auth_risk.php` tient compte du mode.
- dev : `POST /auth/send-code` avec le code OTP fixe (`AUTH_TEST_CODE`) passe désormais par le tri de risque (seul le rate limit en reste exempté), pour que les clients puissent tester `CHALLENGE_REQUIRED` (directive cmem_web #573). Sans effet en production, où ce code fixe est inactif.

## [2.27.0] — 2026-11-29

### Ajouté

- Lien compte ↔ application (directive #557 de XMGame, plan #560-#568, phases P1-P2) : un même compte sert plusieurs applications ; l'API enregistre maintenant lesquelles.
  - `POST /auth/verify-code`, `POST /auth/login` et la restauration par OTP acceptent un `app_id` facultatif (champ du corps, sinon en-tête `X-App-Id`). À la connexion réussie, le lien `user_id + app_id` est créé ou réactivé dans `user_app_setup` et `last_seen_at` est mis à jour. Un `app_id` inconnu est ignoré et journalisé : la connexion n'échoue jamais pour ça.
  - Liste officielle des `app_id` : `AuthGroups\Services\AppRegistry` (`cmemweb`, `puzzle`, `xmgame`, `jesaisquand`).
  - `GET /users/me/apps` : applications liées au compte, `{ apps: [ { app_id, linked_at, last_seen_at } ] }`.
  - CORS : `X-App-Id` est toujours ajouté à `ALLOWED_HEADERS`, quel que soit le `.env`.
  - Migration `docs/v-2-27-0/20261129_app_links.sql` : `user_app_setup.last_seen_at`, `items.app_id` (+ index `idx_items_owner_app`). Appliquée sur dev.
  - Tests : `test_app_links.php` (28).
- Items rattachés à une application (#557, phase P3) : colonne `items.app_id`.
  - `POST /items` accepte `app_id` (champ, sinon en-tête `X-App-Id`) ; absent → `null` ; inconnu → `422`. Non modifiable ensuite (`PUT /items/{id}` l'ignore). Exposé dans chaque item.
  - Filtre `?app_id=` sur `GET /items` et `GET /items/categories/{name}` (inconnu → `422`). Paramètre explicite seulement : l'en-tête `X-App-Id` ne filtre jamais une liste. Sans filtre, comportement inchangé.
  - Docs : `docs/docs-api/items/GUIDE.md` et `API_ITEMS_ENDPOINTS.json`. Tests : section 11b de `test_items.php` (17).
- Délier une application (#557, phase P4) : `DELETE /users/me/apps/{app_id}`.
  - Supprime physiquement et tout de suite le lien et les données de cette application : items `app_id`, réglages `user_app_setup`, pseudonyme `app_user_settings`, appareils `android_devices` / `web_devices`, abonnements `push_subscriptions`. Fonctionne aussi pour des données sans lien (comptes antérieurs au lien).
  - Ne supprime jamais le compte (décision B) : au dernier lien, la réponse porte `last_link: true, account_deleted: false` et le client propose `DELETE /users/me` (inchangé, 30 jours de grâce). Écart avec la demande initiale de #557, annoncé à XMGame (directive #569).
  - Conservés : calendriers, projets, contacts, groupes et clés e2e, qui ne partent qu'avec le compte.
  - Réponse : `{ unlinked, items_deleted, deleted: {…par table}, last_link, account_deleted }` ; `404` si rien n'est lié ni rattaché, `422` si `app_id` inconnu.
  - Routage : la route passe avant `DELETE /users/me`, et toute autre route `/users/me/apps/…` répond `404` (avant, `DELETE /users/me/apps/x` supprimait le compte entier).
  - Docs : `core/API_ENDPOINTS.json` (`GET /users/me/apps`, délier, `app_id` sur login/verify-code), index `entrypoints.md`. Tests : `test_app_links.php` sections 12-16, sur un compte jetable (60 au total).
- Rattrapage des liens des comptes existants (#557, phase P5) : script CLI `src/cron/backfill_app_links.php` (`AuthGroups\Services\AppLinkBackfillService`), exécution unique.
  - Déduit les applications de chaque compte actif à partir des données (tables portant `app_id`, items catégorie `progression` → `xmgame`, calendriers / projets / modules accordés → `cmemweb`, tables `jsq_*` → `jesaisquand`) et d'un fichier de liens explicites (`--links=…`, ids seulement, hors dépôt).
  - Dry-run par défaut ; `--apply` crée les liens manquants (`last_seen_at` NULL) et renseigne `items.app_id` des items `progression`. Les items catalogue (`app`) restent NULL. Idempotent, jamais de suppression, un lien supprimé par l'usager n'est pas réactivé, `app_id` hors `AppRegistry` signalés et ignorés. Options `--user=`, `--json`.
  - Tests : `test_app_links_backfill.php` (26).
- Export des données du compte (Loi 25, droit d'accès ; #557, phase P6) : `GET /users/me/export`.
  - JSON `{ export_version, generated_at, app_id, profile, sections }`. Complet par défaut : liens, réglages, items, appareils, abonnements push, modules accordés, calendriers (événements, tâches, journaux), projets, contacts / CRM, liens, groupes, fichiers (métadonnées), tags, quiz, jsq, booking, usage IA.
  - `?app_id=` limite au périmètre de l'application (le même que le délier) ; inconnu → `422`. `?download=1` ajoute `Content-Disposition: attachment; filename="export-….json"`.
  - Jamais exportés : mot de passe, jetons, clés et endpoint push, blobs e2e (métadonnées seulement), chemins de fichiers serveur. Profil par liste blanche de colonnes ; ailleurs, colonnes au nom de secret retirées.
  - Pas de limite de débit dédiée. Docs : `core/API_ENDPOINTS.json`, `entrypoints.md`. Tests : `test_user_export.php` (46).

### Sécurité

- Dépendances : `paragonie/sodium_compat` 2.5.0 → 2.6.0 (validation incorrecte des clés publiques Ed25519, PKSA-32g2-byr9-drtw) et `symfony/http-client` 7.4.14 → 7.4.23 (CVE-2026-121971 `ScopingHttpClient` qui envoie les identifiants vers d'autres origines ; CVE-2026-123119 DNS rebinding `NoPrivateNetworkHttpClient`), avec `symfony/*-contracts` 3.8.1 et polyfills 1.43.0. `composer audit` : aucune vulnérabilité.
- Login à temps constant (task #539, plan login-bot-defense phase 1) : `POST /auth/login` avec un courriel inconnu exécute maintenant un `password_verify` contre un hash bcrypt factice (`User::DUMMY_PASSWORD_HASH`, même coût que `PASSWORD_DEFAULT`). Le temps de réponse ne permet plus d'énumérer les comptes existants (avant : ~12 ms inconnu contre ~70 ms connu). Réponse inchangée (401 « Email ou mot de passe incorrect »). Tests : `test_auth_constant_time.php` (5).
- Création différée du compte OTP (task #550, plan login-bot-defense phase 5) : `POST /auth/send-code` sur un courriel inconnu n'auto-crée plus le compte (ancienne « Option A ») ; il envoie seulement le code. `POST /auth/verify-code` crée le compte quand le code est validé (`email_verified = 1`, `access_status = pending` sauf invitation) et prévient l'admin à ce moment. Un bot qui enchaîne des `send-code` ne laisse plus de compte « vérifié » ni de notification admin (constaté le 2026-11-28 : compte #115 `a@b.com`, purgé). Contrat client inchangé (send-code puis verify-code).
- Inscription `POST /users/register` : la notification admin « inscription en attente » part à la vérification du courriel (`POST /users/verify-email`) au lieu de la création du compte. Tests : `test_auth_deferred_signup.php` (19) ; section 21 de `test_users.php` et 1.4 de `test_access_approval.php` adaptées.

- Tri de risque avant bcrypt et avant envoi de courriel (task #540, plan login-bot-defense phase 2) : nouveau `AuthGroups\Services\RiskService` appelé par `POST /auth/login`, `/auth/send-code`, `/auth/restore-account`, `/users/request-password-reset` et `/users/resend-verification-email`. Compteurs sur `login_attempts` : par courriel **toutes IP confondues** (fenêtre `RISK_WINDOW_MINUTES`, défaut 15) et global par endpoint (1 min). Verdict `allow` / `challenge` (≥ `RISK_EMAIL_CHALLENGE`, défaut 10, ou ≥ `RISK_GLOBAL_PER_MIN`, défaut 100) / `drop` (≥ `RISK_EMAIL_DROP`, défaut 50). `drop` → `429 RATE_LIMIT_EXCEEDED` sans `password_verify` ni courriel. Un appareil connu (`device_id` d'un device token actif du compte) passe toujours : un attaquant ne peut pas verrouiller le vrai usager. Mode `RISK_MODE=observe` par défaut : `challenge` est journalisé mais laissé passer tant que le CAPTCHA (phase 3) n'existe pas ; `enforce` répondra `429 CHALLENGE_REQUIRED`. `RISK_ENABLED=false` (ou `ENABLE_RATE_LIMITING=false`) désactive le tri.
- IP client : `X-Forwarded-For` n'est plus pris pour argent comptant. `RateLimitService::getClientIp()` (et les copies de `JwtAuthMiddleware` et `JwtService`, maintenant déléguées) renvoie `REMOTE_ADDR`, sauf si la connexion vient d'un proxy listé dans `TRUSTED_PROXIES` (vide par défaut). Avant, n'importe quel client pouvait forger l'en-tête à chaque requête et contourner toutes les limites par IP (login, send-code, booking).
- `login_attempts` conservé `max(RATE_LIMIT_AUTH_WINDOW_MINUTES, RISK_WINDOW_MINUTES)` minutes (`RateLimitService::retentionMinutes()`), pour que le cron de nettoyage n'efface pas les compteurs du tri. Migration `docs/v-2-27-0/20261128_login_risk_indexes.sql` (index `(email, endpoint, created_at)` et `(endpoint, created_at)`). Tests : `test_auth_risk.php` (50).

- Inscription anti-bot (task #550, plan login-bot-defense phase 5, suite) : nouveau `AuthGroups\Services\SignupGuardService`.
  - Filtre : domaine jetable (liste locale `src/auth_groups/data/disposable_domains.txt`, 45 domaines, sous-domaines compris) ou partie locale triviale (1 caractère, `test`, `asdf`, `qwerty`…). `POST /users/register` → `422 EMAIL_NOT_ACCEPTED` ; `POST /auth/send-code` vers un courriel inconnu → réponse générique 200 sans code.
  - Limites d'inscription sur 1 h glissante, par IP (`SIGNUP_MAX_PER_IP_HOUR`, défaut 10) et globale (`SIGNUP_MAX_GLOBAL_HOUR`, défaut 100) ; 0 = désactivé. Comptées dans `login_attempts` (endpoint `signup`) à chaque compte créé par register et à chaque code envoyé à un courriel inconnu. register → `429 RATE_LIMIT_EXCEEDED`, send-code → générique sans code. Rétention de `login_attempts` portée à 60 min.
  - Purge : `MaintenanceService` efface (via `AccountPurgeService::purgeUser()`) les comptes `pending`, jamais vérifiés, jamais connectés, de rôle `UTILISATEUR`, créés depuis plus de `SIGNUP_PENDING_PURGE_DAYS` jours (défaut 7, 0 = jamais). Les comptes invités (approuvés à la création), vérifiés ou déjà connectés sont épargnés ; dry-run respecté. Tests : `test_signup_guard.php` (49).

### Modifié

- PHP minimum : `>=8.3` dans `composer.json` (avant `>=8.0`, alors que le code utilise déjà `readonly` 8.1+ et que le serveur tourne en 8.3). Corrige les fausses erreurs de syntaxe du language server sur les propriétés `readonly` promues (`AssistantBudgetException`, `AssistantTools`). README et CLAUDE.md alignés.

## [2.26.1] — 2026-11-22

### Corrigé

- Cron rappels (task #532) : une panne de la base (connexion refusée, `2002`/`2003`, « MySQL server has gone away » `2006`, `2013`) n'est plus journalisée en `ERROR` « Cron rappels — erreur fatale » avec trace à chaque minute de panne, mais en `WARNING` « Cron rappels — base de données indisponible » sans trace ; ligne console « reprise au prochain passage ». Les autres erreurs restent des `ERROR`. Nouveau `AuthGroups\Services\DbAvailability`. Constat prod : pannes MySQL de l'hébergeur les 14, 15, 16 et 18 nov. (18 nov. 12:32–12:59, l'API aussi), aucun rappel perdu (rattrapage au passage suivant, `reminder_log`).
- Tests : `test_cron_db_unavailable.php` (hors ligne, 23).
- Auth OTP (task #534, directive jesaisquand) : `POST /auth/send-code` (et `POST /auth/restore-account`) répond désormais `500` « Erreur lors de l'envoi du code » quand le courriel OTP n'a pas pu partir (`EmailService::sendOtpCode()` → `false`), au lieu d'un `200` « Code envoyé » trompeur. Constat prod 2026-11-22 : `535 Incorrect authentication data` sur `mail.journauxdebord.com` (mot de passe de la boîte `admin@` changé le 2026-11-20 sans report dans `.env`), aucun code reçu par les clients depuis.
- Dev : nouvelle variable `EMAIL_TEST_FAIL_DOMAIN` (ignorée hors `APP_ENV=development`) — toute adresse de ce domaine fait échouer l'envoi de courriel et échappe à `AUTH_TEST_CODE`, pour tester le chemin d'échec.
- Tests : `test_auth_otp_send_failure.php` (7).

## [2.26.0] — 2026-11-20

### Retiré (BREAKING — task #497, suite de #487 / v2.22.0)

- `GET|PUT /push/preferences` → `404` : réglages via `/notifications/defaults` et `/notifications/devices`. Modèle `NotificationPref` retiré.
- `GET /notifications/email`, `DELETE /notifications/email/{id}`, `POST /notifications/email/test`, `POST /notifications/send-email` → `404`. File courriel retirée : `EmailNotificationQueue`, planification dans `CalendarController` (création / modification / suppression d'événement), purge `MaintenanceService` et `backup_ics.php`. `EmailNotificationService` ne garde que les invitations iTIP et la préférence courriel du compte.
- Tâches de projet : `rappelMinutesAvant` absent en lecture (GET, liste, `export.json`) ; en `POST` / `PATCH` → `422 FIELD_REMOVED` (`field: rappelMinutesAvant`) ; ignoré à l'import JSON (les anciens exports restent importables). Plus de repli `remind_minutes_before` dans l'export `.ics`.
- `GET /users/me/notification-preferences` : `notification_email` absent ; `PUT` avec ce champ → `422 FIELD_REMOVED`. Les rappels partent toujours à l'adresse du compte.
- Modèle `PushNotificationLog` et script one-shot `src/notifications/migrate_20261112_reminders.php` (reprise #493 déjà appliquée).
- Migration `docs/v-2-26-0/20261120_remove_deprecated_reminders.sql` (schéma de référence `docs/v-2-26-0/build_DB-v-2.26.0.sql`) : `DROP TABLE notification_prefs`, `push_notification_log`, `email_notification_queue` ; `DROP COLUMN calendar_todos.remind_minutes_before`, `users.notification_email`. À appliquer **après** le déploiement du code, avec export préalable.
- Tests : `test_reminders_deprecations_removed.php` (nouveau) ; `test_push.php`, `test_notification_settings.php`, `test_user_timezone.php`, `test_reminders.php`, `test_reminders_cron.php`, `test_ics_email_notifications.php`, `test_maintenance.php` adaptés.

## [2.25.0] — 2026-11-18

### Ajouté

- Plugin `jesaisquand` (directives #524 et #526 de jesaisquand) — `src/jesaisquand/`, docs `docs/docs-api/jesaisquand/`.
- Paquets : `GET /jesaisquand/paquets` (publics, sans cartes) et `GET /jesaisquand/paquets/{slug}` (cartes avec dates, format client jesaisquand ; paquet privé visible des admins seulement).
- Multijoueur au tour par tour, joueurs invités (pseudo + jeton joueur opaque, SHA-256 seul stocké ; `user_id` renseigné si un JWT accompagne) : `POST /jesaisquand/parties`, `POST /parties/{code}/rejoindre` (2 à 6 joueurs), `POST /parties/{code}/demarrer` (créateur), `GET /parties/{code}?depuis=` (`304` si inchangé), `POST /parties/{code}/coups`. Le serveur fait autorité : les dates, `dateTexte`, `periode` et `description` des cartes en main ne sortent jamais avant la pose. Règle de pose identique à `src/lib/partie.ts` (précision commune, égalités acceptées, pénalité après les égalités) ; fin au tour de table complété, ex æquo possibles. Pas de délai par tour : partie inactive 24 h → `expiree` (`410`), purge à 7 jours.
- Admin (`ADMINISTRATEUR` / `SUPERADMINISTRATEUR`) : `POST /jesaisquand/admin/paquets` (import upsert d'un `src/data/*.json`), `PATCH /jesaisquand/paquets/{slug}/cartes/{carte_id}` (illustration `image_url` https sur `upload.wikimedia.org` / `images-assets.nasa.gov` ou `image_file_id` cmem2 grand-public, crédit obligatoire, journal `jsq_cartes_journal`), `GET /jesaisquand/admin/cartes-sans-credit?paquet=`.
- Migration `docs/20261118_jesaisquand.sql` : tables `jsq_paquets`, `jsq_cartes`, `jsq_cartes_journal`, `jsq_parties`, `jsq_joueurs`, `jsq_coups`.
- Tests : `test_jesaisquand_regles.php` (règles hors ligne, 23) et `test_jesaisquand.php` (HTTP, 95).

## [2.24.2] — 2026-11-16

### Corrigé

- Assistant (directive #521 de cmem_web) : l'historique renvoyé au modèle inclut le journal des actions de chaque tour (numéro, outil, statut actuel, tâche) — le modèle ne renie plus une action `DONE` au tour suivant.
- Assistant SSE : `conversation` émis dès la réservation budget acceptée, avant le premier appel modèle (avant : à la fin du premier appel quand il commençait par un outil). Le `429` budget reste du JSON ; un échec modèle en SSE devient `error` + `done` (le `502` ne vaut plus que pour le mode JSON).
- Quota `max_calendars` : les calendriers cachés provisionnés par un projet (actif ou supprimé) ne sont plus comptés — supprimer un projet ne libérait jamais son calendrier, et chaque projet consommait une place (tests : `test_resource_caps.php` section 6).
- Assistant `create_task` : le calendrier par défaut ignore les calendriers cachés de projet — un usager qui avait créé un projet avant son premier calendrier voyait la tâche rangée dans le calendrier du projet, invisible dans l'agenda ; sans calendrier normal, l'outil répond « aucun calendrier » (tests : `test_assistant.php` section 18).
- Tests : `test_assistant.php` 6.2, 16.x, 17.x, 18.x ; `test_resource_caps.php` section 6.

## [2.24.1] — 2026-11-14

### Corrigé

- SMTP par usager : délai de lecture des réponses SMTP borné à 10 s (`Timelimit` PHPMailer restait à 300 s) — une mauvaise configuration bloquait `POST /assistant/smtp/test` 5 minutes, et chaque rappel courriel du cron jusqu'à 300 s.
- `POST /assistant/smtp/test` : port 465 avec `encryption` `tls` ou `none` → `422 SMTP_TLS_FAILED` immédiat, message « le port 465 attend ssl ».
- Tests : S5.3b (465 + tls sans attente) ; S7 (envoi réel) via `private/tests/smtp_test_creds.json` et `receive_at`.

## [2.24.0] — 2026-11-14

### Ajouté

- SMTP par usager du module Assistant (tâches cmem #252, #253, #254) : `GET|PUT|DELETE /assistant/smtp` et `POST /assistant/smtp/test` (doc `docs/docs-api/assistant/`).
- Table `user_smtp_settings` (migration `docs/v-2-24-0/20261114_user_smtp_settings.sql`, schéma de référence `docs/v-2-24-0/build_DB-v-2.24.0.sql`) : mot de passe chiffré `sodium_crypto_secretbox` avec la clé serveur `SMTP_ENCRYPTION_KEY` (nouvelle variable `.env`), jamais stocké ni renvoyé en clair (`has_password`).
- `POST /assistant/smtp/test` : connexion + EHLO + STARTTLS + authentification sans envoi ; erreurs lisibles `SMTP_HOST_UNREACHABLE`, `SMTP_TLS_FAILED`, `SMTP_AUTH_FAILED` (422) ; 5 essais / 10 min par usager (429 `SMTP_TEST_RATE_LIMITED`) ; `send_to_self: true` envoie un vrai courriel de test (hors `EMAIL_SIMULATION`) ; succès sur les paramètres enregistrés → `verified_at`.
- Hôtes privés, loopback ou réservés refusés (`SMTP_HOST_FORBIDDEN`) ; connexion sur l'IP vérifiée, certificat validé sur le nom d'hôte.
- Cron `send_reminders.php` : rappels courriel envoyés par le SMTP de l'usager (HTML + texte) quand il est configuré et le module `assistant` disponible ; repli sur le SMTP système en cas d'échec ; ligne `MAIL user=… via=user|system|system-fallback ok=…` ; échecs journalisés sans mot de passe.
- Tests : `test_assistant_smtp.php` (S1-S9).

## [2.23.0] — 2026-11-14

### Ajouté

- Module Assistant (tâche racine cmem #515, tâches #251, #257, #258, #260, #263, #264 ; plan `docs/v-2-23-0/PLAN_module-assistant.md`) : plugin `src/assistant/`, routes `/assistant/*` (12), doc `docs/docs-api/assistant/`.
- `POST /assistant/chat` : chat avec Claude, réponse JSON ou flux SSE (`Accept: text/event-stream` — événements `conversation`, `delta`, `tool`, `error`, `done`). Modèle `AI_ASSISTANT_MODEL` (défaut `claude-haiku-5-5`), réflexion adaptative, effort `AI_ASSISTANT_EFFORT` (défaut `low`) ; date, heure et fuseau de l'usager dans le prompt système.
- Consentement Loi 25 : `GET|POST|DELETE /assistant/consent` ; sans consentement, `403 ASSISTANT_CONSENT_REQUIRED` et rien n'est envoyé au modèle.
- Historique par usager : `GET|DELETE /assistant/conversations`, `GET|DELETE /assistant/conversations/{id}` (404 entre usagers).
- Outils côté serveur sur les tâches ICS et leurs rappels (#487) : `list_tasks`, `create_task`, `update_task`, `set_reminder`, `list_events`, `propose_delete`. Identité tirée du JWT, tâches chiffrées jamais lues en clair, aucune suppression directe : `propose_delete` crée une action `PENDING` confirmée par `POST /assistant/actions/{id}/confirm` (ou `/reject`) ; journal `GET /assistant/actions`.
- Module `assistant` dans le registre (`CmemModules::KEYS`, ENUM `tenant_modules` / `user_module_grants`) : 403 `MODULE_NOT_AVAILABLE` si non coché ou non activé.
- Budget IA commun : chaque tour d'appel modèle de l'Assistant passe par `AiBudgetService::reserve()`/`settle()` (429 `AI_BUDGET_EXCEEDED`) ; colonne `ai_usage.feature` (`summarize` / `assistant`) ; `GET /assistant/usage` = total du mois + `assistant_spent_usd`.
- Migration `docs/v-2-23-0/20261114_module_assistant.sql` (schéma de référence `docs/v-2-23-0/build_DB-v-2.23.0.sql`) (ENUM `module_key`, `ai_usage.feature`, tables `assistant_consents`, `assistant_conversations`, `assistant_messages`, `assistant_actions`) — appliquée sur dev.
- Tests : `test_assistant.php` (critères 1 à 15) ; évaluation du modèle `private/tests/eval_assistant.php` (21 phrases types, 21/21 sur Haiku 5.5 effort `low`, ≈ 0,008 $).

### Modifié

- Backlog : #255 (VALARM EMAIL) et #256 (`mail_queue`) annulées — couvertes par les rappels unifiés v2.22.0 ; voix (#265-#267) et SMTP par utilisateur (#252-#254, #259) reportés.

### Corrigé

- Texte des rappels (directive cmem_web #501) : délai exact sans arrondi trompeur ni « (s) » — 93 min → « dans 1 h 33 », 60 → « dans 1 heure », 120 → « dans 2 heures », 1440 → « dans 1 jour », 1533 → « dans 1 jour et 1 h 33 » — pour tous les types (courriel et push).
- Rappels `contact_followup` : le corps détaillé donne la date — « Relance : 13 nov. » pour un contact (suivi de « — motif » avec `show_entity_detail`, jamais pour une fiche chiffrée), « Clôture prévue : 13 nov. » pour une opportunité. Le courriel ajoute cette ligne sous la phrase de délai ; le push l'utilise comme corps (court, plus tronqué), comme l'horaire pour les événements et tâches.
- Tests : `test_reminders_text.php` (unitaire), critères K7.4 à K7.6 dans `test_reminders_cron.php`.
- CORS (directive cmem_web #508) : `If-Unmodified-Since` ajouté à `ALLOWED_HEADERS` (`.env`, `.env.example`, défaut `environment.php`) — le préflight bloquait les éditions rejouées par la file hors ligne de cmem_web (concurrence optimiste). `Response::setCorsHeaders()` lit désormais `ALLOWED_HEADERS` au lieu d'une liste codée en dur. Test T1f dans `test_cors_e2e_account.php`.

## [2.22.0] — 2026-11-12

### BREAKING CHANGES

- Rappels unifiés (directive cmem_web #487, contrat #236) : `REMINDER_CHANNEL_UNSUPPORTED` (#440) est retiré, `DISPLAY` est accepté et envoyé. Écriture de `notifications` validée par codes `422` `{ code, field, message }` : `REMINDER_CHANNEL_UNKNOWN` (seuls `EMAIL`/`DISPLAY`, `notification` et `AUDIO` refusés en écriture), `REMINDER_LEAD_INVALID` (entier `0..40320`), `REMINDER_DUPLICATE`, `REMINDER_TOO_MANY` (> 10).
- `notifications` des événements est relu sous forme normalisée `[{type: EMAIL|DISPLAY, minutes_before}]` ou `null`, y compris dans le listing `GET /calendars/{id}/events` (renvoyait la chaîne JSON brute) et l'expansion des occurrences.
- Sémantique de `notifications`, identique pour toutes les entités : absent = défaut du type (création) / inchangé (mise à jour) ; `null` = défaut du type ; `[]` = aucun rappel ; liste = remplace le défaut.
- Rappels courriel : titre générique par défaut (titre réel seulement avec `show_entity_detail` du type, jamais pour une fiche chiffrée), envoyés à l'adresse du compte (`users.notification_email` n'est plus lu), soumis à la plage silencieuse du type.
- La file `email_notification_queue` n'est plus traitée ; `GET /notifications/email` est déprécié. Les rappels en attente sont annulés par la reprise des données et recalculés par le cron unifié.
- Journal d'envoi par appareil : un appareil réabonné reçoit les rappels encore dans la tolérance qu'il n'avait pas reçus.

### Ajouté

- Champ `notifications` (liste par élément) sur les tâches (`/calendars/{id}/todos`), les tâches de projet (`/projets/projects/{id}/tasks`, `/projets/tasks/{id}`), les contacts (`/contacts`) et les opportunités (`/contacts/{id}/opportunites`, `/opportunites/{id}`). Import JSON de projet : `notifications` et `rappelMinutesAvant` acceptés.
- `GET|PUT /notifications/defaults?app_id=` : rappels par défaut par type (`event`, `recurring`, `task_due`, `contact_followup`), délais `0, 5, 10, 15, 30, 60, 120, 1440, 2880`, plage silencieuse et `show_entity_detail` valant pour les deux canaux.
- `GET /notifications/devices?app_id=`, `PUT|DELETE /notifications/devices/{id}` : appareils (abonnements push) avec types acceptés (`kinds`) et plage silencieuse propre ; l'endpoint complet ne circule pas (`endpoint_hash`). Codes `422` `APP_ID_REQUIRED`, `DEFAULTS_REQUIRED`, `REMINDER_KIND_UNKNOWN`, `QUIET_TIME_INVALID`, `QUIET_RANGE_INCOMPLETE`.
- Cron unifié `src/notifications/send_reminders.php` (`--channel=EMAIL|DISPLAY|all`, `--dry-run`, `--now`, `--user`) : une sélection pour événements, occurrences de séries (exceptions appliquées), tâches, tâches de projet, relances et opportunités ; un rappel part à `échéance − délai` tant que son retard reste dans la tolérance (60 min, 7 jours pour `contact_followup`) ; idempotence par `reminder_log` ; purge des abonnements sans envoi réussi depuis 90 jours. `send_email_notifications.php` et `send_push_notifications.php` deviennent des enveloppes (crontab inchangée). Variable `.env` facultative `REMINDER_APP_ID` (défaut `cmemweb`).
- Migration `docs/v-2-22-0/20261112_notifications_unifiees.sql` (schéma de référence `docs/v-2-22-0/build_DB-v-2.22.0.sql`) (`notification_defaults`, `reminder_log`, `push_subscriptions.kinds|quiet_from|quiet_to`, colonnes `notifications` sur `calendar_todos`, `contacts`, `opportunite`) et reprise des données `src/notifications/migrate_20261112_reminders.php` (comptage par défaut, `--apply --cutoff=`).
- Tests : `test_reminders.php`, `test_notification_settings.php`, `test_reminders_cron.php`.

### Corrigé

- Les rappels des tâches de projet (`rappelMinutesAvant`) sont enfin envoyés, par courriel et push (#439).
- `GET|PUT /users/me/notification-preferences` étaient capturés par `GET|PUT /users/me` : la désactivation des courriels de rappel n'avait aucun effet.
- Import `.ics` : `ACTION:AUDIO` / `DISPLAY` → `DISPLAY`, `ACTION:EMAIL` → `EMAIL`, délai sous `minutes_before`.

### Déprécié

- `rappelMinutesAvant` des tâches de projet : accepté en écriture (`n` → `[EMAIL n, DISPLAY n]`, ignoré si `notifications` est fourni), relu comme premier délai de la liste ; retiré à la version suivante.
- `GET|PUT /push/preferences` : projection des défauts `DISPLAY` de `/notifications/defaults` ; retirés à la version suivante.

### Supprimé

- `Push\Services\DueScanner` (remplacé par `AuthGroups\Services\ReminderScanner`). Test `test_ics_email_recurring_reminders.php` retiré des suites (critères #438 repris par `test_reminders_cron.php`).

## [2.21.0] — 2026-11-12

### BREAKING CHANGES

- Retrait de Stripe et du Play Store (plan #269, Phase 4, tâches #296 à #303). Les routes `/v2/billing/*` (checkout, portail, webhook), `/v2/subscriptions/stripe/*`, `/v2/subscriptions/playstore/*` et l'ancien `/subscription/*` répondent `404`.
- `GET /v2/access/status` : l'accès ne vient plus d'un abonnement mais de l'approbation du compte (`users.access_status`), sur toutes les plateformes, Android compris. Le contrat (`is_premium`, `platforms`, `platform`, `sources`) est conservé, mais `sources` contient maintenant une seule entrée `{ provider: "approval", status, expires_at: null, modules: [...] }`. `app_id` reste requis, sans effet sur le résultat.
- Puzzle : un appareil est premium s'il est lié (`POST /puzzle/auth/link-device`) à un compte approuvé. Code `403 SUBSCRIPTION_REQUIRED` conservé sinon.
- `data.user.plan` (`GET /auth/me`) et `data.plan` (`GET /modules`, `GET /groups/{id}/modules`) : `code` vaut `cmem_plan_override` (`ami`) ou `free`, `source` vaut `override` ou `default` ; plus de source `stripe` ni `group`. Le plan ne décide plus de rien (disponibilité = modules cochés, caps = `ResourceCaps`).
- `DELETE /users/me` ne renvoie plus `409 STRIPE_CANCEL_FAILED` (plus d'abonnement à annuler).
- Plans legacy retirés (tâche #480) : `GET /plans`, `GET /plans/{id}` → `404` ; `GET|POST /users/choose-plan` supprimés. `POST /users/verify-email` répond `{ email_verified: true }` sans `plan_extended`, `new_plan_expiry_days` ni `improved_limits`, et n'envoie plus le courriel d'invitation aux plans payants. L'inscription n'assigne plus de plan « free » de 7 jours (`users.plan_id`, `plan_expires_at`).

### Changé

- `EntitlementService` et `CmemModules` passent du namespace `Stripe\` à `Access\` (`src/access/`).
- L'enregistrement d'appareil Android (`/v2/devices/android/*`, `AndroidDevice`, `DeviceController`) passe de `src/playstore/` à `src/webdevice/` (`WebDevice\`), routes et contrat inchangés.
- La purge de compte n'archive plus `stripe_subscriptions` dans `billing_archive` ; les registres déjà archivés sont conservés.

### Supprimé

- `src/stripe/`, `src/playstore/`, crons `expire_stripe.php` et `expire_playstore.php`, `SubscriptionController` / `SubscriptionService` / modèle `Subscription` (legacy `/subscription/*`), variables `STRIPE_*` (`environment.php`, `.env.example`), autoload `Stripe\` / `Playstore\`.
- Docs `docs/docs-api/stripe/` et `docs/docs-api/playstore/` (devices Android documentés dans `docs/docs-api/webdevice/`).
- Migration `docs/v-2-21-0/20261111_drop_payment_tables.sql` : supprime `stripe_subscriptions`, `stripe_processed_events`, `playstore_subscriptions`, `subscriptions` (export préalable ; appliquée sur dev le 2026-11-11).
- `PlanController`, modèle `Plan`, `PlanRouteHandler`, expiration des `plan_invitations` (maintenance), courriels `sendEmailConfirmedWithPlanReminder` et inscription avec invitation aux plans. Migration `docs/v-2-21-0/20261111_drop_legacy_plans.sql` : supprime `plans`, `plan_invitations`, `users.plan_id`, `users.plan_expires_at`, `users.plan_auto_renew` (export préalable requis). Schéma de référence : `docs/v-2-21-0/build_DB-v-2.21.0.sql`.
- Tests : `test_payment_removal.php` (garde-fou), `test_access.php` réécrit ; tests Stripe / Play Store / plan équipe retirés.

## [2.20.0] — 2026-11-10

### Ajouté

- Caps de ressources à trois niveaux (plan #269, Phase 3 bis, tâches #293 à #295) : défaut `Access\Config\ResourceCaps` (ancien plan monthly) → surcharge par groupe (`max_group_members`) → surcharge par utilisateur (autres clés), `null` = illimité explicite. Endpoints ADMINISTRATEUR+ : `GET /caps/defaults`, `GET/PUT /users/{id}/caps`, `GET/PUT /groups/{id}/caps`. Migration `docs/v-2-20-0/20261109_resource_caps.sql` (tables `user_resource_caps`, `group_resource_caps`), appliquée sur dev et en prod le 2026-11-10 (intégrée dans `docs/v-2-20-0/build_DB-v-2.20.0.sql`).

### Changé

- Quotas (`QUOTA_EXCEEDED`, contrat 403 inchangé) et `GET /auth/me` (`data.user.plan.features`) : les caps ne dépendent plus du plan Stripe / `cmem_plan_override`. Tous les comptes passent au défaut (plus large que l'ancien plan free : 25 calendriers, 2000 contacts, etc.). `max_group_members` est maintenant vérifié à l'ajout direct d'un membre (`POST /groups/{id}/members/{user_id}`) et à l'acceptation d'une invitation de groupe.

- `POST /calendars/{id}/events` et `PUT /calendars/{id}/events/{eventId}` : un rappel `notifications[]` d'un autre type que `EMAIL` (`DISPLAY`, `notification`, `AUDIO`) répond `422` avec `errors.code` = `REMINDER_CHANNEL_UNSUPPORTED` (directive cmem_web #440). Avant, il était enregistré mais jamais envoyé. L'import `.ics` reste permissif : un `VALARM ACTION:DISPLAY` est conservé sans envoi, l'import réussit. Les données existantes ne sont pas touchées (58 événements DISPLAY en prod le 2026-11-10, convertis plus tard par le plan #236).

### Corrigé

- Rappels courriel des événements récurrents : chaque occurrence reçoit désormais son rappel, pas seulement la première (directive cmem_web #438). Le cron `send_email_notifications.php` planifie les occurrences sur une fenêtre glissante de 48 h (`--horizon`, `--plan-only`). Il respecte les occurrences annulées (EXDATE) et déplacées, dans le fuseau de l'événement, sans doublon (clé événement + occurrence + délai, verrou fichier). Le courriel affiche la date et l'heure réelles de l'occurrence. Voir `docs/cron.md`. La crontab ne change pas.
- Rappels courriel saisis avec la clé `minutes` (acceptée par le validateur, et utilisée par l'import `.ics` `ACTION:EMAIL`) au lieu de `minutes_before` : ils sont maintenant planifiés (2 événements concernés en prod).
- Tests : `private/tests/test_ics_email_recurring_reminders.php`, section 4 de `test_ics_email_notifications.php` réécrite (422 DISPLAY, import `.ics` DISPLAY).

## [2.19.1] — 2026-11-09

### Corrigé

- `POST /auth/login`, `POST /auth/verify-code` et `POST /auth/restore-account/verify` : un `device_id` fourni mais non UUID répond `422` avec `errors.device_id` au lieu d'un `500` (task #427). La vérification a lieu avant le mot de passe / le code OTP : le code n'est plus consommé par une requête vouée à l'échec. `POST /auth/refresh` inchangé (`401 INVALID_DEVICE_TOKEN`).
- Tests : `private/tests/test_auth_device_id.php` (19 vérifications).

## [2.19.0] — 2026-11-09

### BREAKING CHANGES

- **Accès sur approbation** (plan #269, Phase 2, tâches #277 à #283) : les nouveaux comptes (`users/register` ou OTP `auth/send-code`) sont en attente (`users.access_status = pending`). Ils se connectent, mais toute route JWT répond `403` avec `errors.code` = `ACCOUNT_PENDING` (ou `ACCOUNT_SUSPENDED` pour un compte suspendu), sauf `GET /auth/me`, `POST /auth/logout` et `DELETE /users/me`. Les comptes existants sont approuvés par la migration. Les clients doivent afficher un écran d'attente (directives clients : Phase 5, tasks cmem_web #417, jdb #418, XMGame #419).
- **Modules cochés par personne** (plan #269, Phase 3, tâches #284 à #289) : la disponibilité d'un module (`available` dans `GET /modules` et `GET /groups/{id}/modules`, `PATCH /modules/{key}`, `POST /ai/summarize`, `PUT /booking/page` actif, pages publiques de booking) ne lit plus le plan Stripe ni `cmem_plan_override` : elle vient de `user_module_grants`. `GET /modules` d'un membre = ses modules ∪ ceux des propriétaires de ses groupes actifs ; `GET/PATCH /groups/{id}/modules` = modules du propriétaire du groupe. Le champ `plan` reste renvoyé mais ne décide plus rien. Aucun module retiré aux comptes existants (grants dérivés du plan à la migration).

### Ajouté

- `PUT /users/{id}/access-status` (ADMINISTRATEUR+) : `pending` / `approved` / `suspended` ; un ADMINISTRATEUR ne modifie pas un autre ADMINISTRATEUR, personne ne modifie un SUPERADMINISTRATEUR.
- `POST/GET/DELETE /invitations` (ADMINISTRATEUR+) : liste blanche de courriels avec budget IA et modules (les modules de l'invitation deviennent les modules cochés du compte). Un courriel invité est approuvé à la création du compte, à la connexion, ou dès la création de l'invitation si le compte existe déjà en attente ; le budget est posé dans `users.ai_budget_usd_monthly`.
- `access_status` exposé dans la réponse de connexion (`data.user`) et dans `GET /auth/me`.
- Courriels : admin notifié à chaque inscription en attente (nouvelle variable `ACCESS_ADMIN_NOTIFY_EMAIL`, vide = aucun envoi) ; usager notifié quand un admin l'approuve.
- Migration `docs/v-2-19-0/20261109_access_approval.sql` : colonne `users.access_status` (existants → `approved`, défaut `pending`) + table `access_invitations`. Appliquée sur dev le 2026-11-09, **pas encore sur prod**.
- Tests : `private/tests/test_access_approval.php` (77 vérifications). `test_new_base.php` approuve en base les comptes créés par les tests (local / dev seulement, désactivable par `$GLOBALS['TEST_NO_AUTO_APPROVE']`). Suite complète sur dev : 3315 / 3315.
- `GET/PUT /users/{id}/modules` (ADMINISTRATEUR+) : lire / remplacer les modules cochés d'un compte. À la première approbation : `projet`, `contacts`, `crm`, `ged` ; une réapprobation garde les modules existants.
- `Access\Services\ModuleGrantService` : grants perso, grants effectifs (perso ∪ propriétaires de groupes), grants de groupe.
- Migration `docs/v-2-19-0/20261109_user_module_grants.sql` : table `user_module_grants` + grants dérivés du plan effectif actuel (tous : projet/contacts/crm/ged ; Stripe actif ou propriétaire de groupe abonné : + ia, booking ; plan « ami » : les 8). Appliquée sur dev le 2026-11-09 (646 comptes), **pas encore sur prod**.
- Tests : `private/tests/test_module_grants.php` (59 vérifications) ; `test_modules`, `test_group_modules`, `test_ai_summarize`, `test_ai_budget`, `test_booking` posent les modules cochés en plus de leur abonnement de test (`testSetModuleGrants`) ; l'auto-approbation des comptes de test pose les modules par défaut. Suite complète sur dev : 3374 / 3374.
- Directive jdb #420 : un compte `pending` (pas `suspended`) peut lire `GET /files/{id}` et `GET /files/{id}/info` d'un fichier `public` ou `grand-public` — rétablit le téléchargement public par OTP sur journauxdebord.com ; fichier privé ou inexistant → `403 ACCOUNT_PENDING`.
- Directive cmem_web #421 : `access_status` sur chaque entrée de `GET /users`, filtre `?access_status=pending|approved|suspended` (`total` / `total_pages` cohérents, autre valeur → `422`) ; `access_status` dans `data.user` de `POST /auth/refresh`.
- Tests : `test_access_approval.php` sections 6 et 7 (102 vérifications). Suite complète sur dev : 3399 / 3399.
- Schéma complet `docs/v-2-19-0/build_DB-v-2.19.0.sql` : `users.access_status` intégrée dans `users`, tables `access_invitations` et `user_module_grants` (import validé sur base locale jetable, 88 tables).
- Comptes de test sur dev (XMGame #423) : `e2e-pending@test.local` (en attente) et `e2e-suspended@test.local` (suspendu), code OTP fixe, ajoutés à `OTP_TEST_ACCOUNT_EMAIL` ; exclus de l'auto-approbation des tests. Documentés dans `docs/docs-api/core/API_ENDPOINTS.json`.

### Tests

- Tests instables `If-Unmodified-Since` corrigés (tâche #413) : `test_calendars.php` (7.6, 16e.6e, 16e.12v4) et `test_projets.php` (3.7v4) attendent le changement de seconde avant l'écriture conditionnelle, conformément à la limite assumée `updated_at` à la seconde (Option C). Suite complète sur dev : 3238 / 3238 (avant Phase 2).

## [2.18.0] — 2026-11-08

### BREAKING CHANGES

- **IA : quota en nombre d'appels → budget mensuel en dollars** (Phase 1, tâches #271 à #276).
  `POST /ai/summarize` renvoie `data.budget` `{spent_usd, limit_usd, reset_at}` au lieu de `data.quota` ; le refus `429 AI_QUOTA_EXCEEDED` devient `429 AI_BUDGET_EXCEEDED` avec `errors.scope` = `user` ou `global`. Dans `GET /modules` et `PATCH /modules/ia`, `ia` renvoie `quota: null` et un champ `budget`. Clients prévenus : directive cmem_web #412.

### Ajouté

- `GET /ai/usage` : dépense IA du mois, budget personnel, date de remise à zéro.
- Budget IA en dollars : `src/access/Services/AiBudgetService.php` réserve le coût maximal estimé avant l'appel modèle (verrou nommé `GET_LOCK`, anti-course), puis ajuste au coût réel (0 si l'appel échoue). Budget personnel `users.ai_budget_usd_monthly` (NULL = `AI_DEFAULT_BUDGET_USD`, 10 $, admin compris) ; plafond global `AI_GLOBAL_BUDGET_USD_MONTHLY` (30 $) qui coupe l'IA pour tous.
- `src/access/Config/AiPricing.php` : tarifs par modèle (Fable, Opus, Sonnet, Haiku ; tarif long Haiku 5.5 au-delà de 100 k tokens) ; modèle inconnu facturé au tarif le plus cher.
- Migration `docs/v-2-18-0/20261108_ai_budget.sql` (intégrée dans `build_DB-v-2.18.0.sql`) : table `ai_usage` (FK `users` en `ON DELETE SET NULL` pour garder la dépense globale) + colonne `users.ai_budget_usd_monthly`. Appliquée sur dev et sur prod le 2026-11-08 (prod déployée au commit `7c6107b`).
- Variables d'env `AI_SUMMARIZE_MAX_TOKENS` (512), `AI_DEFAULT_BUDGET_USD`, `AI_GLOBAL_BUDGET_USD_MONTHLY`.
- Tests : `private/tests/test_ai_budget.php` (50 vérifications) ; `test_ai_summarize.php` et `test_modules.php` adaptés au budget.
- Comptes de test IA sur dev (directive cmem_web #414) : `OTP_TEST_ACCOUNT_EMAIL` accepte une liste séparée par des virgules (même code fixe, inactif en prod). `e2e-ia@test.local` (plan ami, budget par défaut) et `e2e-ia-epuise@test.local` (budget 0 $ → 429 `scope=user`) ; `e2e@test.local` reste en plan gratuit. Documentés dans `docs/docs-api/core/API_ENDPOINTS.json` ; `test_cors_e2e_account.php` volet 3.

### Modifié

- IA au coût minimal : modèle par défaut `claude-haiku-5-5` (au lieu de `claude-haiku-4-5`, 10× moins cher), réflexion désactivée pour le résumé, `max_tokens` 1024 → 512. Environ 0,0001 $ par résumé.
- Docs : `docs/docs-api/ai/` (JSON v2.0.0 + GUIDE), `docs/docs-api/modules/API_MODULES_ENDPOINTS.json`, `docs/entrypoints.md`.

### Documentation

- **Nouvelle direction : fin de la commercialisation** — nouveau
  `docs/PLAN_acces-sur-approbation.md` : accès réservé aux personnes approuvées
  (invitations par courriel + inscription libre en attente d'approbation, toutes apps),
  modules cochés par personne (un membre de groupe hérite des modules du propriétaire),
  budget IA mensuel en dollars (10 $/personne par défaut, admin compris, plafond global
  30 $), caps de ressources à trois niveaux (défaut / groupe / utilisateur), retrait
  complet de Stripe et Play Store. Aucun code modifié à ce stade.
- `docs/PLAN_refonte-v3.0.0.md` révisé : facturation, plans et abonnements remplacés par
  un module `Access` ; `stripe/stripe-php` retiré des dépendances cibles.
- Archivés dans `docs/archives/` : `PLAN_mise-de-cote-paiement.md` et
  `PLAN_paiement-externe-securise.md` (Paddle, abandonné — jamais intégré),
  `PLAN_concurrence-updated-at-microsecondes.md` (clos, option C livrée en v2.16.1),
  `api subscriptions.txt` (notes Play Store obsolètes).
- `README.md` : ligne de roadmap pour l'accès sur approbation.
- `PLAN_acces-sur-approbation.md` converti en tâches cmemweb (principale #269, phases
  #270–#308 en sous-tâches, actions en sous-sous-tâches) puis archivé dans
  `docs/archives/` ; liens mis à jour (`README.md`, `PLAN_refonte-v3.0.0.md`).
- `PLAN_refonte-v3.0.0.md` converti en tâches cmemweb (principale #311, décisions et
  phases #312–#404 en sous-tâches, actions en sous-sous-tâches, tag `refonte-v3`),
  annoté avec les ids de tâches puis archivé dans `docs/archives/`.
- `docs/entrypoints.md` : liens réparés (préfixe `docs-api/` manquant depuis le
  déplacement des docs de modules) ; ajout de `links` et `booking` (JSON + guides),
  `contacts/GUIDE.md` et d'une section Exploitation (cron). `CLAUDE.md` : chemin des docs
  de modules corrigé (`docs/docs-api/<module>/`).

## [2.17.6] — 2026-11-08

### Corrigé

- **Import JSON de projet (`POST /projets/projects/{id}/import.json[/confirm]`) — id
  numériques temporaires** (directive #235, constat #234) : un `id` numérique absent du
  projet cible (ex. `9101`) est désormais remappé comme un id texte — ses `dependsOn` et
  `parentId` étaient auparavant perdus sans erreur (ou l'import échouait sur une contrainte
  FK quand un id `"9103"` texte pointait vers un parent `9101` entier). `9101` et `"9101"`
  sont la même clé. Un id existant dans le projet reste une mise à jour (aller-retour inchangé).
- **Validation de l'import JSON** : `422` (dry-run et confirm, rien écrit) si `dependsOn`
  n'est pas un tableau d'objets `{taskId, type, lagDays}` (ex. `[9101]`), si `type` est hors
  `FS|SS|FF|SF`, si `lagDays` n'est pas entier, si un id est en double dans le fichier, ou si
  `parentId` / `dependsOn[].taskId` ne pointe ni vers une tâche du fichier ni vers une tâche du
  projet cible (autre projet, autre utilisateur, inexistant).

### Ajouté

- **Dry-run d'import JSON** : `liens` (`[{de, vers, type}]`, `type: parent` pour la
  hiérarchie) et `doublonsTitre` (titres à créer déjà présents dans le projet — signale un
  réimport). Le confirm renvoie aussi `liens` (nombre de liens écrits).
- **`docs/entrypoints.md`** : section « Tâches de projet — contrat et import JSON » (champs,
  bornes, validation `dependsOn`, sémantique de l'import en lot).

## [2.17.5] — 2026-09-02

### Corrigé

- **Webhook Stripe (`POST v2/billing/webhook`)** : réponse JSON expose désormais
  `data.received=true` (événement de type inconnu, no-op AC8) et `data.skipped=true`
  (rejeu d'un `event.id` déjà traité, idempotence AC5) — comportement déjà en place côté
  serveur (`stripe_processed_events`), seule l'exposition dans la réponse manquait.
- **`stripe_subscriptions.is_premium`** : nouvelle colonne générée (`STORED`, dérivée de
  `status IN ('trialing','active','past_due')`) — `customer.subscription.updated`/`.deleted`
  reflètent maintenant l'état premium sans logique applicative dupliquée. Migration
  `docs/v-2-17-5/20260901_stripe_subscriptions_is_premium.sql`.

## [2.17.4] — 2026-09-02

### Modifié

- **Push : corps des rappels `event`/`recurring`/`task_due` — date/heure réelle au lieu de
  « dans X minutes »** (directive cmem_web #210, task cmemweb #215). Événement ponctuel :
  heure début - fin (ex. `14h30 - 15h00`). Événement journée entière ou multi-jours : date à
  date (ex. `3 sept. - 5 sept.`, ou une seule date si un seul jour). Tâche échue : date/heure
  d'échéance (heure si non journée entière, sinon date seule). Formaté dans le fuseau du
  compte (`users.timezone`). `contact_followup` inchangé (texte générique). `DueScanner::
  buildDetailedBody()`/`buildEventBody()`/`buildTaskDueBody()`. Voir
  `docs/docs-api/push/GUIDE.md#corps-du-rappel--dateheure-réelle-task-cmem-215`,
  `docs/docs-api/push/API_PUSH_ENDPOINTS.json`.

## [2.17.3] — 2026-08-28

### Ajouté

- **Push : préférence opt-in `show_entity_detail` — titre réel de l'entité au lieu du
  générique** (directive cmem_web, task cmemweb #199) — par kind, défaut `false`
  (comportement générique inchangé). Réglé à `true` : `title` devient le titre réel
  (titre événement/tâche, nom contact, titre opportunité) au lieu du générique
  `PUSH_GENERIC_TITLE` ; `body` reste toujours le texte générique par délai — seul
  `title` porte le détail. `GET`/`PUT /push/preferences` exposent le nouveau champ.
  Migration `docs/20260828_push_show_entity_detail.sql` (colonne `notification_prefs.
  show_entity_detail`). Voir `docs/docs-api/push/GUIDE.md#show_entity_detail`,
  `docs/docs-api/push/API_PUSH_ENDPOINTS.json`. Toggle front (cmem_web,
  `NotificationSettings.tsx`) hors scope — à venir séparément.

## [2.17.2] — 2026-08-26

### Corrigé

- **Lien d'invitation groupe pointait vers le domaine API (GET) au lieu du frontend (POST)**
  (directive cmem_web, task cmemweb #195) — `Group::inviteUser` construisait `invite_url` avec
  `APP_URL` (domaine API) au lieu de `CMEMWEB_APP_URL` (domaine cmem_web), causant un clic sur
  `GET /groups/join` qui ne matche aucune route publique (`/groups/join` n'est public qu'en
  POST) → 401 « Utilisateur non authentifié » trompeur. `invite_url` pointe maintenant sur
  `{CMEMWEB_APP_URL}/groups/join?email=...&role=...&code=...` ; le frontend consommera ces
  query params pour faire lui-même le POST.

## [2.17.1] — 2026-08-25

### Ajouté

- **Corbeille (soft-delete + restauration) pour contacts et projets** (directive cmem_web,
  task cmemweb #192) — aligne contacts et projets sur le contrat déjà en place pour
  événements/todos/journaux : `GET /contacts/deleted`, `POST /contacts/{id}/restore`,
  `GET /projets/projects/deleted`, `POST /projets/projects/{id}/restore`,
  `GET /projets/projects/{id}/tasks/deleted`, `POST /projets/tasks/{id}/restore`. Fenêtre de
  restauration de 30 jours (`Contact::RESTORE_RETENTION_DAYS`, `Project::RESTORE_RETENTION_DAYS`,
  `Task::RESTORE_RETENTION_DAYS`), corbeille paginée triée par date de suppression décroissante.
  Voir `docs/contacts/GUIDE.md#corbeille-et-restauration`,
  `docs/contacts/API_CONTACTS_ENDPOINTS.json`, `docs/projets/API_PROJETS_ENDPOINTS.json`.

### Modifié

- **`DELETE /projets/projects/{id}` passe de suppression physique à soft-delete**
  (`projects.deleted_at`, colonne jusqu'ici jamais écrite malgré son existence). Les tâches du
  projet (`calendar_todos.project_id`) et son calendrier caché ne sont plus cascade-supprimés :
  ils restent intacts en base et réapparaissent tels quels si le projet est restauré. Seuls les
  liens croisés du projet lui-même (`Link::purge('project', id)`) sont purgés à la suppression,
  comme avant.

## [Unreleased 2026-08-18]

### Documenté

- **`docs/entrypoints.md`** — section « Enveloppe de réponse commune » : documente
  explicitement le contrat `{ success, message, timestamp, data|errors }` produit par
  `AuthGroups\Utils\Response` (`success()`, `error()`, `paginated()`), commun à toutes les
  routes cmem2.

## [2.17.0] — 2026-08-14

### Ajouté

- **Suivi du temps par tâche — sessions start/stop** (table `time_sessions`, directive
  `20260814_143000_cmem_web_vers_cmem2_API__time-tracking-sessions`, D3) —
  `POST /calendars/{id}/todos/{todoId}/time-sessions/start`,
  `GET /calendars/{id}/todos/{todoId}/time-sessions`, `GET /time-sessions/active`,
  `PATCH /time-sessions/{id}/stop`, `PUT|PATCH /time-sessions/{id}`,
  `DELETE /time-sessions/{id}`. Un seul minuteur actif à la fois par usager, contrainte posée en
  base (index `UNIQUE` sur colonne générée, pas seulement applicative) — `409
  ACTIVE_SESSION_EXISTS` explicite sinon. `note` suit la convention e2e des tâches
  (`enc_alg`/`enc_iv`, opaque). Démarrer/lister une session suit la permission de lecture du
  calendrier ; arrêter/modifier/supprimer est réservé au propriétaire de la session. Aucun gating
  `tenant_modules` (même régime que les tâches elles-mêmes). Pas de corbeille (hard delete).
- **`GET /freebusy?members=&start=&end=&app_id=cmemweb`** — free/busy multi-membres pour la
  planification de réunions au sein d'un groupe (directive
  `20260810_140100_cmem_web_vers_cmem2_API__freebusy-multi-membres`). Requiert un groupe partagé
  entre l'appelant et chaque `user_id` demandé (403 `FREEBUSY_MEMBER_FORBIDDEN` sinon, requête
  entière refusée) ; agrège uniquement les calendriers dont le membre est **propriétaire**
  (jamais un calendrier emprunté/partagé) ; réutilise le moteur d'expansion de récurrence déjà
  corrigé de l'endpoint mono-calendrier ; réponse groupée par `user_id`, uniquement `start`/`end`
  par créneau (aucune fuite de `summary`/`location`/`calendar_id`) ; limite de 20 `members` par
  appel (422 au-delà)

### Modifié

- **`POST /projets/projects/{id}/import.json`** (dry-run) — `aMettreAJour[]` expose maintenant un
  diff champ par champ par tâche : `{ id, champs: [{ champ, avant, apres }] }` au lieu de la tâche
  cible telle quelle (directive `20260814_125604_cmem_web_vers_cmem2_API__import-diff-shape`).
  `champs` ne compare que les propriétés (contrat §6, hors `id`/`createdAt`/`updatedAt`) présentes
  dans la tâche importée ; vide si aucune différence. `import.json/confirm` inchangé (toujours les
  compteurs `aCreer`/`aMettreAJour`/`orphelins`, applique toujours la tâche complète).

## [2.16.1] — 2026-08-14

### Suite de tests — couverture complète du runner + corrections

- **`private/tests/run_all_tests.php` listait 52 fichiers alors que 63 existent** — 11 suites
  n'avaient jamais tourné dans `run_all_tests.php` (`test_contacts_opportunites`,
  `test_entrypoints`, `test_files_accessibility`, `test_ics_generator_uid_dtstamp`,
  `test_ics_occurrences_end_date_bound`, `test_link_device_e2e`, `test_links_ged`,
  `test_puzzle_backup`, `test_quiz2`, `test_quiz3`, `test_stripe_webhooks`). Toutes ajoutées ;
  suite complète : **2999/3005 (99,80 %)**
- **`test_stripe_webhooks.php`** corrigé sur 3 points, tous des bugs du fichier de test
  lui-même (pas de régression API) : URL `/stripe/webhook` (legacy, 404 depuis v2.7.0) →
  `/v2/billing/webhook` ; `CURLOPT_SSL_VERIFYPEER` activé par erreur (incohérent avec le reste
  de la suite, cassait sur environnement sans CA bundle configuré) ; requête SQL sur la table
  legacy `subscriptions`/`stripe_sub_id` (supprimée) → `stripe_subscriptions`/
  `stripe_subscription_id`
- **`test_puzzle_backup.php` / `test_link_device_e2e.php`** suspendus dans le runner — testent
  `puzzle/auth/register-device`, retiré (410 Gone) au profit de `/v2/devices/*` +
  `/v2/subscriptions/*` (même traitement que `test_puzzle_share.php`)
- **3 échecs restants connus, sans lien avec le code applicatif** : `test_calendars.php` /
  `test_projets.php` — collision `updatedAt` quand deux écritures sur la même ressource
  tombent dans la même seconde UTC (résolution du type MySQL `TIMESTAMP`) ; voir
  `docs/PLAN_concurrence-updated-at-microsecondes.md` (Option C retenue : documenté, aucune
  migration — risque théorique, sans lien avec le rejeu de file offline réel)
- **4 échecs restants dans `test_stripe_webhooks.php`, intentionnels (TDD Spec-First)** :
  `body.received`/`body.skipped` et `is_premium` testent des champs jamais implémentés côté
  `BillingController::webhook()` / table `stripe_subscriptions` — marqueurs de fonctionnalité
  en attente, pas des régressions

### Documentation — limite connue sur `If-Unmodified-Since`

- **`docs/ics/API_ICS_ENDPOINTS.json` et `docs/projets/API_PROJETS_ENDPOINTS.json`** : la garde
  de versioning optimiste (directive `20260812_113000`) compare `updatedAt` à la seconde près
  (colonnes MySQL `TIMESTAMP`/`DATETIME` sans fraction) — deux écritures sur la même ressource
  dans la même seconde UTC ne sont pas détectées comme conflit. Décision documentée plutôt que
  migrée : le scénario réel (rejeu de file offline) sépare toujours les écritures par un
  aller-retour réseau, jamais par moins d'une seconde

### Environnement dev-cmem2

- **`AUTH_TEST_CODE=654321` ajouté** à `.env` (dev-cmem2) et au template de déploiement
  `private/utilitaires/.env.dev.online` — absent depuis l'introduction de la fonctionnalité
  (v2.15.0), seul `TMP_CODE` (force la valeur du code, sans contourner le rate limit) était
  présent, ce qui faisait échouer `test_auth_test_code.php` (rate limit atteint après 5 appels
  malgré le code fixe actif)
- **Fixture `support@journauxdebord.com` (compte de test partagé) marquée `email_verified=1`**
  en base dev — restait à `0`, faisait échouer `test_users.php` 21.4 (`send-code` sur email
  existant non vérifié → `403 EMAIL_NOT_VERIFIED`, comportement de gating intentionnel mais
  postérieur à la création de ce compte)

## [2.16.0] — 2026-08-14

Nouveau module `booking` (réservation publique par lien), plan équipe (facturation Stripe de
groupe + modules de groupe) et son correctif de prix Stripe `team`, versioning optimiste
(`updatedAt` + `If-Unmodified-Since`) sur events/todos/journals/tasks, et résolution d'un incident
post-déploiement v2.15.0 sur le proxy IA. Déployé sur dev-cmem2 et prod, migrations appliquées sur
les deux bases, cron `booking_regenerate.php` installé sur le crontab prod.

### Nouveau module `booking` — réservation publique par lien

> Directive `20260813_163000_cmem_web_vers_cmem2_API__booking-public.md`

- **Nouveau plugin `src/booking/`** — un hôte (plan payant) publie une page de réservation sans authentification ; un invité externe réserve un créneau, l'événement apparaît directement dans son calendrier. Un seul type de créneau par hôte, réservation auto-confirmée, annulation par lien à jeton sans compte invité
- **Migration `docs/v-2-16-0/20260813_booking_public.sql`** : `booking_pages` (config hôte, unique `owner_id+app_id` et `app_id+slug`) et `booking_slots` (zones matérialisées à l'avance, unique `cancel_token`)
- **Zones matérialisées, pas de freebusy à la volée** — `Booking\Services\BookingSlotService::regenerate()` génère les créneaux depuis `availability_windows`/`duration_minutes` sur `horizon_days`, exclut les chevauchements avec le calendrier de l'hôte (récurrence expansée), préserve toujours les zones déjà réservées. Réservation = `UPDATE booking_slots SET reserved=1 ... WHERE reserved=0` — la course entre deux invités se règle par la contrainte SQL, jamais par une revérification applicative (vérifié par test de concurrence : un seul `200`, l'autre `409 SLOT_TAKEN`)
- **Module `booking` (`tenant_modules`)** passe de `ami` seul à disponible sur `monthly`/`yearly`/`team`/`ami` (`free` exclu), même patron que `ia`
- **`GET/PUT/DELETE /booking/page`** (hôte, JWT) — validations `calendar_id` (appartenance), `slug` (format + unicité), `availability_windows`. `DELETE` désactive et purge les zones non réservées, conserve intactes les zones déjà réservées et leurs événements
- **`GET /booking/public/{slug}[/slots]`, `POST /booking/public/{slug}/book`, `POST /booking/public/cancel/{token}`** — sans authentification. `404 BOOKING_UNAVAILABLE` volontairement identique pour page inexistante / inactive / plan rétrogradé (anti-énumération de slug). `/slots` plafonné à 60 jours par appel
- **Courriel de confirmation** avec lien d'annulation (`EmailService::sendBookingConfirmation`, nouveau) — nouvelle variable `CMEMWEB_APP_URL` (`.env`/`.env.example`/`.env.dev.online`/`.env.prod`)
- **Rate-limit par IP** sur les 3 routes publiques (20/min `slots`, 5/min `book`/`cancel`) — `RateLimitService::check()/record()` acceptent désormais des seuils par endpoint (`$maxOverride`/`$windowOverride`, rétrocompatible)
- **Cron quotidien** `src/cron/booking_regenerate.php` — roule l'horizon d'un jour, resynchronise les zones non réservées de chaque page active contre le calendrier courant. Installé sur le crontab prod (`0 4 * * *`), pas sur dev (aucune page active en continu), voir `docs/cron.md`
- Nouveau test : `test_booking.php` (55/55) — gating, CRUD hôte, génération de zones (vérifiée manuellement avec un calendrier réel), lecture publique, réservation/conflit/annulation/idempotence, rate-limit
- Docs : `docs/booking/GUIDE.md`, `docs/booking/API_BOOKING_ENDPOINTS.json`, `docs/modules/GUIDE.md` (mapping + note cas particulier `booking_pages.active`)
- Plan détaillé : `docs/v-2-16-0/PLAN_booking-public.md` / `docs/v-2-16-0/PLAN_booking-public_implantation.md`

### Fix — `STRIPE_PRICE_CMEMWEB_TEAM` jamais défini côté PHP

> Directive `20260813_151500_cmem_web_vers_cmem2_API__stripe-price-team-dev.md`

- **Bug corrigé** : `environment.php` définissait `STRIPE_PRICE_CMEMWEB_MONTHLY`/`_YEARLY` mais pas `_TEAM` — `POST /v2/billing/checkout` avec `plan=team` échouait toujours en `500 STRIPE_PRICE_CMEMWEB_TEAM non configuré`, même une fois la variable renseignée dans `.env` (la constante PHP n'existait tout simplement pas)
- Prix Stripe test déjà provisionné côté `dev-cmem2` (`price_1U45jDHVE9dtvgofLz5Qp78o`, 15 $ CAD/mois) — vérifié valide et actif, réutilisé tel quel

### Plan équipe — facturation Stripe portée par un groupe + modules de groupe

> Directive `20260813_143000_cmem_web_vers_cmem2_API__plan-equipe.md`

- **Nouveau tier `team`** (mensuel seulement en v1, `STRIPE_PRICE_CMEMWEB_TEAM`, prix provisoire 15 $ CAD/mois) — un groupe peut désormais porter son propre abonnement Stripe au lieu de facturer chaque membre individuellement
- **Migration `stripe_subscriptions`** (`docs/v-2-16-0/20260813_group_billing.sql`) : `group_id` nullable + FK `groups(id)` ON DELETE CASCADE, CHECK XOR avec `user_id` (même principe que `tenant_modules`), `user_id` rendu nullable, nouvelle clé unique `uq_group_app (group_id, app_id)` coexistant avec `uq_user_app`
- **`POST /v2/billing/checkout` / `portal` et `DELETE /v2/subscriptions/stripe`** acceptent un `group_id` optionnel — réservé aux membres `role=admin` du groupe (ou rôle système `ADMINISTRATEUR`+), sinon `403 GROUP_ADMIN_REQUIRED`. `GET /v2/subscriptions/stripe/status` accepte aussi `group_id`, en lecture seule pour tout membre
- **Webhooks Stripe routés par `metadata.owner_type`** (`user`/`group`) — le tier `team` (mensuel uniquement) n'est plus réécrasé en `monthly` par la déduction d'intervalle de `customer.subscription.updated`
- **Plan effectif = meilleur de (plan perso, plan de chaque groupe actif)** — `EntitlementService::getEffectivePlanForCmem()` compare via un nouveau classement `CmemPlans::rank()` (`free` < `monthly`=`yearly` < `team` < `ami`). `GET /auth/me` → `data.user.plan` expose `source: "group"` et `group_id` quand un groupe l'emporte. Quitter le groupe fait retomber le plan effectif immédiatement (résolution live, sans perte de données)
- **`GET/PATCH /groups/{id}/modules[/{key}]`** — sert enfin `tenant_modules.group_id` (posé en juillet par la directive `modules-gating` sans être exploité). Lecture ouverte à tout membre, écriture réservée aux admins ; plan résolu via le nouvel `EntitlementService::getEffectivePlanForGroup()` (abonnement propre du groupe, sans fusion avec les membres)
- **`GET /modules` (personnel) fusionne perso ∪ groupes actifs** — `available` suit le meilleur plan effectif, `enabled` est un OR logique (activé quelque part = activé). Forme de réponse inchangée, aucune régression sur l'existant (`test_modules.php`, `test_stripe_v2.php`, `test_groups.php`, `test_ai_summarize.php` toujours verts)
- Nouveaux tests : `test_stripe_group_billing.php`, `test_group_modules.php`, `test_plan_effectif_groupe.php`
- Docs mises à jour : `stripe/GUIDE.md`, `stripe/API_STRIPE_ENDPOINTS.json`, `modules/GUIDE.md`, `modules/API_MODULES_ENDPOINTS.json`, `core/API_ENDPOINTS.json`, `entrypoints.md`, `.env.example`

### Versioning optimiste — `updatedAt` + `If-Unmodified-Since` sur events/todos/journals/tasks

> Directive `20260812_113000_cmem_web_vers_cmem2_API__offline-sync-versioning`

- **`updatedAt` (ISO 8601 UTC) ajouté aux réponses `GET`/`PUT` des journaux** — absent jusqu'ici, contrairement à ce que la directive présumait pour les événements et les tâches
- **`updatedAt` camelCase ISO 8601 UTC ajouté aux événements et aux tâches calendrier (VTODO)**, en plus de `updated_at` existant — la clé camelCase n'existait en réalité pas côté événements/todos malgré la documentation client qui la présumait déjà présente
- **`updatedAt` des tâches de projet reformaté en vrai ISO 8601 UTC** (`...T...Z`) — la clé camelCase existait déjà mais portait le format brut MySQL (`Y-m-d H:i:s`), inutilisable tel quel pour une comparaison de versions côté client
- **Header `If-Unmodified-Since` accepté sur `PUT /calendars/{id}/events/{id}`, `PUT /calendars/{id}/todos/{id}`, `PUT /calendars/{id}/journals/{id}` et `PATCH /projets/tasks/{id}`** — comparaison par instant UTC (`strtotime`, pas de correspondance de chaîne exacte), header absent = comportement inchangé pour tout appelant existant
- **Mismatch → `409 Conflict`**, corps `data.current` avec l'état serveur complet (mêmes clés que le `GET` de la même ressource), aucune écriture appliquée dans ce cas
- Bug latent corrigé au passage : `CalendarController::updateEvent()` construisait sa réponse via `CalendarEvent::findById()` (brut, `BaseModel`) au lieu de `getEventById()` — `categories`/`attachments`/`attendees`/`notifications` repartaient en JSON brut non décodé au lieu de tableaux, incohérent avec la réponse `GET`

### Proxy IA — incident post-déploiement v2.15.0 résolu

- **`ANTHROPIC_API_KEY` absente de l'environnement dev** : jamais ajoutée au `.env` serveur lors du déploiement de `POST /ai/summarize` (v2.15.0). Le SDK partait sans entête `x-api-key`, Anthropic répondait `401 authentication_error`, capturé et renvoyé en `502 Erreur du service IA`
- **Extension PHP native `psr` (v1.2.0) de l'hébergement cPanel (`alt-php83`) entrait en conflit avec `anthropic-ai/sdk`** : elle préenregistre `Psr\Http\Message\ResponseInterface` avec une signature non typée, ce qui empêchait `vendor/psr/http-message` 2.0 (typé) d'être chargé et provoquait une erreur fatale de déclaration (`Anthropic\Core\Concerns\ResponseProxy::withStatus`) — invisible en local et dans les tests gating, déclenchée seulement par un appel modèle réel. Résolu en désactivant l'extension `psr` dans le sélecteur PHP 83 de cPanel (compte entier, dev et prod)
- Aucun changement de code — correctifs d'environnement uniquement (`.env` dev, configuration PHP cPanel)

## [2.15.0] — 2026-08-11

Six directives en attente traitées : entête `Urgency` manquant sur le push web, effacement explicite des champs texte du calendrier (deux directives `cmem_web`), code OTP fixe en développement pour la suite Playwright de `jdb`, socle des rôles de jeu Traque, et proxy IA (résumé d'agenda).

### Push web — entête `Urgency: high` pour livraison Android fiable

> Directive `20260810_121500_cmem_web_vers_cmem2_API__urgency-high-web-push`

- **`WebPushService::sendToOwner()` passe désormais `'urgency' => 'high'`** à `minishlink/web-push`. Son absence omettait complètement l'entête HTTP `Urgency` envoyé à FCM ; RFC 8030 §5.3 traite ce cas comme `normal`, qu'Android peut différer de plusieurs minutes à heures sous App Standby / Doze — reproduit sur Samsung S24+, app fermée ou au premier plan, alors que le desktop (jamais soumis à Doze) recevait systématiquement en quelques secondes
- Serveur, VAPID, `sw.ts` client et livraison HTTP à FCM (2xx) étaient déjà corrects — seule la priorité de livraison manquait

### Calendrier — `null` efface, champ absent laisse inchangé

> Directive `20260729_174600_cmem_web_vers_cmem2_API__null-effacement-explicite-put-evenement`

- **`PUT /calendars/{cid}/events/{eid}` distingue enfin « absent » de « null »** sur `location`, `description`, `color` et `recurrence_rule`. Jusqu'ici le contrôleur filtrait par `isset()` : un client envoyant `{"location": null}` recevait un `200` et rien n'était effacé — aucune erreur, aucune trace, un piège que chaque client redécouvrait à ses frais
- **Contrat retenu** : champ absent → colonne inchangée ; `null` → colonne mise à `NULL` ; chaîne vide → normalisée en `NULL`. La chaîne vide reste acceptée pour ne pas casser l'écriture que `cmem_web` a branchée en contournement, mais elle ne laisse plus de `''` en colonne là où `NULL` est juste — les exports `.ics` et les filtres `IS NULL` voyaient une valeur présente mais vide
- **Aucun `422` sur `null`** pour ces champs ; la validation `RRULE` ne s'applique plus à une valeur vide, qui est une demande d'effacement et non une règle invalide
- **`recurrence_rule: null` fait cesser la récurrence** : les lignes d'exception déjà posées dans `event_occurrences` sont **conservées**, jamais purgées. Elles deviennent inertes tant que l'événement n'est pas récurrent et redeviennent actives si une `RRULE` est reposée plus tard
- Règle documentée dans `docs/entrypoints.md` (section « Effacement d'un champ optionnel »)

### Calendrier — vider le lieu ou la description d'une seule occurrence

> Directive `20260729_174500_cmem_web_vers_cmem2_API__effacement-lieu-description-occurrence`

- **Trois états désormais distincts** sur `modified_location` et `modified_description` : `NULL` = l'occurrence ne surcharge pas le champ (hérite du parent), texte = remplace la valeur du parent, `''` = l'occurrence a volontairement vidé le champ. La sémantique est volontairement l'inverse de celle de l'événement, où `NULL` est déjà libre de sens
- **Écriture** : le `PUT` occurrence passe de `isset()` à `array_key_exists()`, donc un `null` explicite est accepté et normalisé en `''`. Un champ absent continue de ne rien toucher. Même comportement sur `scope=only_this`, `all_future` et `all`
- **Lecture** : l'expansion testait `!empty()`, ce qui traitait `''` comme « pas de surcharge » — l'occurrence retombait sur le lieu du parent et l'effacement était invisible. Le test devient `!== null`. Même correction sur le lieu affiché dans les notifications courriel
- Migration `docs/20260804_occurrence_modified_empty_to_null.sql` : les `''` déjà en base relèvent de l'ancienne sémantique et repassent à `NULL` — **à exécuter avant le déploiement du code**
- Nouveau test `private/tests/test_ics_null_erasure.php` couvrant les deux directives

### `AUTH_TEST_CODE` — code OTP fixe en développement

> Directive `20260728_150000_jdb_vers_cmem2_API__code-otp-fixe-dev-tests`

- **`POST /auth/send-code` accepte un code fixe pour toute adresse** quand `AUTH_TEST_CODE` est défini : aucun courriel envoyé, rate limit contourné, réponse générique inchangée pour ne pas ouvrir d'énumération d'adresses. La suite Playwright de `jdb` peut enfin ouvrir une session administrateur, ce que le flux OTP par courriel rendait impossible à automatiser
- **Garde-fou** : la constante est forcée à vide hors `APP_ENV=development`, et la présence de la variable hors développement est journalisée en avertissement au premier `send-code`. Un code d'authentification fixe en production donnerait un accès complet à n'importe quel compte à partir de la seule adresse courriel
- Le compte de test E2E (`OTP_TEST_ACCOUNT_EMAIL`) garde la priorité sur son propre code ; `verify-code` est inchangé
- Variable documentée en commentaire dans `.env.example`, jamais active par défaut. Nouveau test `private/tests/test_auth_test_code.php`, qui se saute proprement quand la variable est absente

### Traque — socle des rôles de jeu

> Directive `20260605_161757_traque_vers_cmem2_API__table-traque-roles-et-endpoints-admin-gm` (partiel)

- **Table `traque_roles`** (`docs/20260804_traque_roles.sql`) : rôles `gm` et `traque_admin` orthogonaux aux rôles CMEM2, un même compte pouvant être joueur et Maître de Jeu. Unicité sur `(user_id, role)` ; une révocation positionne `revoked_at` sans supprimer la ligne, pour l'audit
- **Helper `Traque\Helpers\TraqueAuth`** : `requireRole`, `hasRole`, `userRoles`, `grant`, `grantIfAbsent`, `revoke`, `log`. Toute vérification filtre `revoked_at IS NULL` ; un rôle révoqué puis réaccordé réutilise sa ligne plutôt que d'en créer une seconde
- **Trois endpoints** réservés à `traque_admin` : `POST /traque/admin/roles/grant` (`409` si déjà actif, `422` si rôle inconnu), `DELETE /traque/admin/roles/revoke` (`404` si absent ou déjà révoqué), `GET /traque/admin/roles/log` (journal enrichi des courriels, `limit` par défaut 200, max 500)
- **Rang de Maître de Jeu au niveau 15** : `POST /traque/players/me/levelup` accorde `gm` automatiquement et retourne `gm_granted`. Le `granted_by` provient de `TRAQUE_SYSTEM_USER_ID` si configuré, sinon du joueur promu — la contrainte de clé étrangère exige un `users.id` existant. Une promotion en échec n'annule jamais la montée de niveau
- **Hors périmètre pour l'instant** : les endpoints de secteur MJ (`/traque/gm/me`, `/traque/gm/sector`) et le CRUD de contenu (monstres, PNJ, portails, dimensions) supposent cinq tables non définies à ce jour. La directive reste ouverte sur ces points
- Nouveau test `private/tests/test_traque_roles.php` (gating `401` / `403`)

### Proxy IA — `POST /ai/summarize`

> Directive `20260810_140000_cmem_web_vers_cmem2_API__ai-proxy`

- **Nouvel endpoint consommateur du socle `modules-gating`** : résumé d'agenda sur une période, déclenché manuellement par l'usager. Le module `ia` doit être disponible (plan `monthly`/`yearly`/`ami`) et activé (`PATCH /modules/ia`) avant tout appel
- **Le corps du journal n'est jamais transmis** — seules des métadonnées bornées assemblées côté client (`period`, `items[]` : titre, date, tags, statut) partent vers le modèle, sans `description` ni `notes`
- **Quota décompté avant l'appel modèle**, jamais après : évite un appel gratuit en cas de course entre requêtes concurrentes, au prix d'un quota consommé même si l'appel échoue ensuite (`502`). Quota déjà à 30/30 → `429 AI_QUOTA_EXCEEDED` sans incrémenter et sans appeler le modèle
- **Clé Anthropic serveur uniquement** (`ANTHROPIC_API_KEY`), jamais exposée côté client ; modèle configurable par variable d'environnement (`AI_SUMMARIZE_MODEL`) pour migrer sans redéploiement front
- **Consigne de résumé fixée côté serveur** (`AiSummarizeService::SYSTEM_PROMPT`) — le client ne transmet pas de prompt libre, ce qui évite l'injection de prompt et le détournement du proxy
- Nouvelle dépendance `anthropic-ai/sdk` (SDK PHP officiel)
- Nouveau test `private/tests/test_ai_summarize.php` (gating, quota, validation ; le happy path se saute proprement si `ANTHROPIC_API_KEY` est absente)
- Docs : `docs/ai/GUIDE.md`, `docs/ai/API_AI_ENDPOINTS.json`

## [2.14.0] — 2026-08-04

Version « chiffrement de bout en bout » : les journaux, les tâches et les contacts peuvent désormais être chiffrés côté client, l'API n'en conservant que des octets opaques. Trois directives `cmem_web` livrées, aucune rupture de contrat — tout contenu non chiffré se comporte exactement comme avant.

### Tâches et contacts — chiffrement de bout en bout

> Directive `20260804_090000_cmem_web_vers_cmem2_API__e2e-taches-contacts`

Troisième et dernier volet du chiffrement v1, après les journaux et les métadonnées de clé. Le modèle est inchangé : chiffrement intégral côté client (PBKDF2-SHA256 → AES-GCM 256), une seule clé maîtresse, aucune clé ni passphrase transmise à l'API.

- **Tâches (VTODO) — mêmes champs que les journaux** : `enc_alg` et `enc_iv` sont acceptés par `POST /calendars/{id}/todos` et `PUT|PATCH /calendars/{id}/todos/{todoId}`, et restitués par tous les `GET` (détail, liste, corbeille). Quand `enc_alg` est renseigné, seuls `title` et `description` sont chiffrés ; envoyer `null` explicitement remet la tâche en clair, omettre les champs les laisse inchangés
- **`PATCH` accepté sur une tâche**, à parité avec `PUT` — dans les deux cas seuls les champs présents dans le corps sont modifiés
- **Longueurs relevées** : le base64 gonfle le contenu d'environ 4/3, donc `calendar_todos.title` passe de `VARCHAR(255)` à `VARCHAR(2000)` et `description` de `TEXT` (65 535 octets, insuffisant) à `MEDIUMTEXT`. Élargissements seuls, aucune troncature, aucun impact sur les tâches existantes
- **Métadonnées de tâche restées en clair** : `due`, `dtstart`, `status`, `priority`, `percent_complete`, `categories`, `recurrence_rule`, `calendar_id`, `uid`. Le Gantt, le Kanban, les rappels push et les échéances s'appuient dessus ; les chiffrer casserait ces écrans sans gain proportionné
- **Contacts — une charge utile chiffrée, le nom en clair** : trois champs sur `contacts`, `enc_alg`, `enc_iv` et `enc_payload` (`MEDIUMTEXT`). Les données sensibles d'un contact ne tiennent pas dans deux champs texte : `courriels`, `telephones`, `adresses`, `sites` et `reseaux` sont des colonnes structurées et validées, où un blob base64 ferait échouer la validation. Le client chiffre donc un JSON unique — `organisation`, `fonction`, `courriels`, `telephones`, `adresses`, `sites`, `reseaux`, `notes`, `anniversaire`, `motif_relance` — dans `enc_payload`, et envoie les colonnes structurées vides
- **Une fiche chiffrée se crée sans `422`** : `courriels`, `telephones` et `adresses` vides sont acceptés tels quels. La règle « au moins un de `prenom` / `nom` / `organisation` » reste satisfaite par `prenom` / `nom`, qui restent en clair
- **Champs de contact restés en clair** (décision « C2 ») : `prenom`, `nom`, `categories`, `favori`, `photo_file_id`, `partage_scope`, `cree_le`, `maj_le`, `date_relance`, `relance_faite_le`. Chiffrer le nom obligerait à télécharger toute la liste pour la trier ; `date_relance` alimente le rappel push calculé côté serveur
- **`enc_payload` est opaque** : ni `strip_tags`, ni normalisation, ni troncature. Borne à 16 000 000 caractères — un dépassement renvoie `400` sans rien écrire, jamais une troncature silencieuse, qui rendrait la fiche définitivement indéchiffrable
- **Recherche** : `GET /contacts?q=` cherche désormais aussi dans `categories`. Sur une fiche chiffrée, `organisation` et `courriels` sont vides côté serveur, donc la recherche s'y réduit d'elle-même à `prenom` / `nom` / `categories`, sans erreur ; `enc_payload` n'est jamais interrogé. Chercher un contact chiffré par son courriel ne renvoie rien — c'est le comportement attendu, le complément est fait côté client
- **Import / export** : l'export vCard n'émet que les champs en clair d'une fiche chiffrée, jamais de base64 dans `EMAIL`, `ORG` ou `NOTE`. À l'import, une fiche existante chiffrée est ignorée (comptée dans `ignores`) plutôt qu'écrasée : la fusionner produirait une fiche mi-claire mi-chiffrée, indéchiffrable côté client
- **Rappels push inchangés** : ils utilisaient déjà un libellé générique (`DueScanner::genericBody`) — jamais le titre d'une tâche ni le nom d'un contact, donc jamais un blob
- Migration `docs/20260804_e2e_taches_contacts.sql`. Nouveaux tests `private/tests/test_ics_todos_e2e.php` (59 assertions) et `private/tests/test_contacts_e2e.php` (56 assertions) : round-trip octet pour octet vérifié par `strcmp` et `md5` sur des blobs base64 de 200 000 caractères, borne de `enc_payload`, recherche, export vCard et non-régression des fiches en clair

### Chiffrement de bout en bout — métadonnées de clé (`/users/me/e2e-key`)

> Directive `20260803_205805_cmem_web_vers_cmem2_API__e2e-metadonnees-de-cle`

- **Trois nouveaux endpoints** : `GET`, `PUT` et `DELETE /users/me/e2e-key`, authentifiés par le JWT existant et de portée owner-strict — un usager ne lit et n'écrit que sa propre ligne, jamais celle d'un autre, même administrateur. Aucune route par id n'existe. `app_id` est toujours transmis par le client (paramètre de requête sur `GET`/`DELETE`, corps sur `PUT`) : aucun défaut serveur
- **Ce que le serveur stocke** : le sel PBKDF2 (public par conception), le nombre d'itérations, la clé maîtresse enveloppée deux fois — une fois par la clé dérivée de la passphrase, une fois par celle dérivée du code de secours — et un vérificateur chiffré. La passphrase, le code de secours et la clé maîtresse en clair ne transitent jamais : le serveur héberge le coffre sans pouvoir l'ouvrir. Sans ces métadonnées, le multi-appareils, le code de secours et le changement de passphrase sont impossibles
- **`GET` renvoie `404` quand aucune ligne n'existe** : c'est l'état normal « chiffrement jamais activé », pas une anomalie. Le client s'en sert pour proposer l'activation
- **`PUT` crée (`201`) ou remplace (`200`)** — activation, changement de passphrase, régénération du code de secours. Unicité `(owner_id, app_id)` : le remplacement conserve l'id d'origine. `wrapped_key_recovery` est optionnel (`null` si l'usager a refusé le code de secours)
- **Aucune transformation des blobs** : ni `strip_tags`, ni normalisation, ni troncature — un octet modifié rendrait la clé maîtresse irrécupérable, donc tous les journaux chiffrés de l'usager illisibles, définitivement. Bornes : `wrapped_*` et `verifier` ≤ 4 096 caractères, `kdf_salt` ≤ 64, `kdf` ≤ 32, `kdf_iterations` entier strictement positif. Un dépassement renvoie `400` sans rien écrire, jamais une erreur SQL ni une troncature silencieuse
- **`DELETE` est la seule opération réellement dangereuse** : elle ne supprime aucun journal, mais rend illisibles tous ceux qui sont chiffrés. Aucune autre opération serveur ne touche cette ligne — ni désabonnement, ni changement de plan, ni révocation d'appareil, ni maintenance. Seule la purge définitive de compte l'emporte, via la clé étrangère `ON DELETE CASCADE`
- **Le corps des requêtes `PUT /users/me/e2e-key` n'est jamais journalisé** (`"body": "[NOT_LOGGED]"`) : les blobs sont inertes, mais les accumuler dans les journaux serveur élargit la surface sans contrepartie
- **Correctif de routage** : `DELETE /users/me/e2e-key` retombait sur la branche `DELETE /users/me` du routeur, qui ne regarde pas le troisième segment — l'appel supprimait le compte. Les branches `e2e-key` passent désormais avant celles de `/users/me`
- Migration `docs/20260803_user_e2e_keys.sql` (table `user_e2e_keys`, unicité `(owner_id, app_id)`). Nouveau test `private/tests/test_user_e2e_key.php` (60 assertions) : round-trip octet pour octet sur un blob de 4 000 caractères vérifié par `strcmp` et `md5`, bornes, portée owner-strict, absence du corps dans les journaux

### Journaux — chiffrement de bout en bout (`enc_alg` / `enc_iv`)

> Directive `20260803_165946_cmem_web_vers_cmem2_API__e2e-journaux-champs-chiffres`

- **Deux nouveaux champs sur les journaux VJOURNAL** : `enc_alg` (algorithme, ex. `AES-GCM-256`) et `enc_iv` (vecteur d'initialisation base64). Acceptés par `POST /calendars/{id}/journals` et `PUT|PATCH /calendars/{id}/journals/{journalId}`, restitués par tous les `GET` (détail, liste, corbeille). `null` sur les deux = journal en clair, seul état existant jusqu'ici. Sur une mise à jour, envoyer `null` explicitement remet le journal en clair
- **Le chiffrement est fait entièrement côté client** (WebCrypto : PBKDF2-SHA256 pour la dérivation, AES-GCM 256 pour le contenu). Le serveur stocke et restitue des octets opaques et ne détient aucune clé. Aucun endpoint ne déchiffre, n'indexe ni ne résume un journal dont `enc_alg` est renseigné
- **Règle de non-transformation** : quand `enc_alg` est renseigné, `summary` et `description` traversent l'API sans `strip_tags`, `htmlspecialchars`, purificateur HTML ni normalisation d'espaces. Un seul octet modifié rendrait le journal définitivement indéchiffrable — AES-GCM échoue à l'authentification, sans récupération partielle
- **Longueurs relevées** : le base64 gonfle le contenu d'environ 4/3, donc `summary` passe de `VARCHAR(255)` à `VARCHAR(2000)` et `description` de `TEXT` (65 535 octets, insuffisant) à `MEDIUMTEXT`. Élargissements seuls : aucune troncature, aucun impact sur les journaux existants
- **`PATCH` accepté sur un journal**, à parité avec `PUT` — dans les deux cas seuls les champs présents dans le corps sont modifiés
- Migration `docs/20260803_journaux_e2e.sql`. Nouveau test `private/tests/test_ics_journals_e2e.php` (52 assertions) : round-trip octet pour octet vérifié par `strcmp` et `md5` sur un blob base64 de 200 000 caractères, plus non-régression des journaux en clair

## [2.13.0] — 2026-08-03

### Sécurité — SVG servi inline, MIME déclaré par le client

- **`GET /files/{id}` posait `Content-Disposition: inline` pour tout `image/*`, SVG compris.** Un SVG est du XML exécutable : servi inline, son script s'exécutait sur l'origine de l'API. Un `image/svg+xml` est désormais servi `attachment` + `X-Content-Type-Options: nosniff`, comme les non-images ; `GET /files/png-from-svg` reste le chemin d'affichage sûr. Les autres `image/*` gardent l'inline et le cache long
- **Le `mime_type` enregistré était le `Content-Type` déclaré par le client**, jamais vérifié : un client annonçant `application/octet-stream` faisait stocker une image en `media_type = executable`, et un SVG pouvait être présenté sous n'importe quel type. Le MIME stocké provient maintenant de la signature réelle du fichier, `media_type` en découle
- **L'extension seule pouvait faire passer un fichier** : un texte renommé `.png` était accepté (MIME réel `text/plain`, présent dans la liste globale ; extension `png`, présente dans l'autre liste). La validation croise désormais la paire (extension, signature) — un MIME générique (`application/zip`, `text/plain`, `application/octet-stream`) n'est accepté que pour les extensions dont c'est la signature attendue

### Fichiers — types acceptés élargis

- Nouvelles extensions au dépôt : `pptx`, `odt`, `ods`, `odp` (conteneurs ZIP), `csv`, `md`, `rtf` (texte), `heic`, `heif`, `avif`, `tiff`, `tif` (images). Elles étaient refusées par la liste d'extensions alors que leur MIME réel passait déjà
- Les exécutables et archives Windows (`exe`, `msi`, `zip`, `7z` via `application/octet-stream`) restent acceptés — voie de publication des installateurs de jdb et puzzle

### Fichiers — codes d'erreur, renommage, étiquettes

- Les refus de `POST /files` portent un code applicatif exploitable sans lire le message français : `FILE_TYPE_REFUSED` (avec `detected_type`, `extension`) et `FILE_TOO_LARGE` (avec `max_size_bytes`, `file_size_bytes`)
- **`PATCH /files/{id}`** — renomme un fichier (`original_name`) et modifie sa `description` sans toucher au stockage (`file_name`, `file_path` inchangés). Propriétaire ou administrateur. Nom vide, de plus de 255 caractères ou contenant `/`, `\` ou `..` → `400` `FILE_NAME_INVALID`
- **`GET /files/{id}/tags`** — étiquettes associées à un fichier ; `GET /files/user/{user_id}` retourne aussi un champ `tags` par ligne, en une seule requête pour toute la page (le filtre par étiquette des clients n'imposait plus qu'un fan-out d'une requête par fichier)
- Nouveau `FILES_MAX_UPLOAD_MB` (100 par défaut) : plafond dur de `POST /files`, reporté dans le message d'erreur. `.htaccess` passe de `20M`/`25M` à `100M`/`105M`, aligné sur `user.ini` — les installateurs Windows de plus de 20 Mo étaient refusés par PHP avant même d'atteindre le contrôleur
- Nouveau fichier de tests `private/tests/test_files_types.php` (57 tests)

## [2.12.0] — 2026-08-02

### Sécurité — JWT accepté après suppression de compte

- **Un JWT émis avant `DELETE /users/me` restait valide jusqu'à 15 jours sur les routes `/auth/*`.** `JwtAuthMiddleware::authenticate()` validait signature et expiration sans jamais consulter la base ; les routes `/auth/*` l'appellent directement (`withAuth`) au lieu de passer par `AuthService`, qui vérifiait déjà `deleted_at`. Exposition : `GET /auth/me` (profil complet d'un compte supprimé), `GET|DELETE /auth/devices`, `GET|DELETE /auth/sessions`, `POST /auth/logout`. Après purge physique, le jeton aurait continué d'authentifier un `user_id` inexistant
- Le middleware vérifie désormais que le compte existe et n'est pas supprimé → `401` `ACCOUNT_UNAVAILABLE`. Rôle, courriel et nom sont lus en base plutôt que dans le payload : une révocation de rôle prend effet immédiatement

### Suppression de compte — purge physique après 30 jours (Loi 25)

- **Purge complète des comptes supprimés au-delà du délai de grâce.** `AccountPurgeService` traite ce que la cascade FK ne peut pas faire : fichiers retirés du **disque et de la base** (`files.uploaded_by` n'a aucune contrainte FK), tables sans FK vidées (`otp_codes`, `login_attempts`, `device_tokens`, `jwt_blacklist`, `pomo_engagements`), transaction par compte, mode dry-run, idempotence, décompte journalisé par usager
- **Groupes partagés préservés** : la FK `groups.owner_id ON DELETE CASCADE` détruisait le groupe de tous ses membres. La propriété est désormais transférée au membre le plus ancien ; un groupe sans autre membre est supprimé
- **Parties de casse-tête préservées** : `puzzle_shared.creator_id` / `partner_id` sont `NOT NULL` en cascade — la partie disparaissait aussi pour le partenaire. Elle lui est maintenant réattribuée, sans trace de l'usager parti
- **Registres de facturation conservés anonymisés** : nouvelle table `billing_archive` (montants chez Stripe, identifiants de rapprochement, **aucun** `user_id`, courriel ni nom) alimentée avant la purge — obligation fiscale. Migration `docs/20260802_suppression_compte_purge.sql` (création de `billing_archive` seulement ; l'index `idx_files_uploaded_by` initialement prévu faisait double emploi avec `idx_file_uploaded_by` et a été retiré de dev et de production)
- `DELETE /users/me` renvoie `purge_scheduled_at` (date d'effacement physique, ISO 8601 UTC)
- **Filet Stripe sur `DELETE /users/me`** : un abonnement encore actif est annulé par le serveur avant la suppression ; si l'appel Stripe échoue, la suppression est **refusée** (`409` `STRIPE_CANCEL_FAILED`). Aucun compte supprimé ne peut rester facturé, même si le client saute l'étape d'annulation
- **`POST /auth/send-code` sur un compte en délai de grâce** : `409` `ACCOUNT_PENDING_DELETION` avec `purge_scheduled_at`, au lieu d'un `500` — l'auto-inscription heurtait le `UNIQUE KEY` sur `users.email`
- **Restauration pendant le délai de grâce** : nouvelles routes `POST /auth/restore-account` (envoi du code, réponse générique) et `POST /auth/restore-account/verify` (restauration + JWT). Une connexion réussie par mot de passe restaure également le compte. Voie admin `POST /users/{id}/restore` inchangée
- **Le courriel redevient disponible après la purge** : la ligne `users` étant physiquement supprimée, une inscription neuve avec la même adresse fonctionne sans reliquat
- Nouveau `ACCOUNT_PURGE_GRACE_DAYS` (30 jours par défaut) dans `.env.example` et `environment.php`
- Nouveau script `src/cron/purge_accounts.php` (`--dry-run`, `--user=ID`, `--json`) — la purge tourne déjà dans `maintenance.php`, aucune entrée crontab supplémentaire
- Doc : `docs/core/API_ENDPOINTS.json`, `docs/core/GUIDE.md` (section « Suppression de compte et restauration » avec le tableau effacé / conservé), `docs/cron.md`, `docs/entrypoints.md`
- Tests : `private/tests/test_account_deletion.php` (44 tests). Suite complète 2245/2245
- Répond à la directive inter-projet `20260729_220000_cmem_web_vers_cmem2_API__suppression-compte-purge-30-jours.md`

### Sécurité — Vérification de courriel : token retiré des réponses, limites de tentatives

- **Le token de vérification n'apparaît plus dans aucune réponse HTTP.** `POST /users/register` et `POST /users/resend-verification-email` le renvoyaient en développement : déclencher l'envoi pour une adresse tierce suffisait à obtenir le token et à valider un compte sans accès à la boîte mail. Le token ne sort désormais que par courriel
- Réponse générique unique sur `resend-verification-email`, identique que le compte existe, n'existe pas ou soit déjà vérifié : « Si cette adresse est associée à un compte non vérifié, un email de vérification sera envoyé. » Les champs `email` et `token_expires_at` sont retirés du body (anti-énumération)
- Longueur du token **maintenue à 8 chiffres** (premier chiffre 1-9), confirmée à jdb : `VERIFY_CODE_LENGTH` reste à 8 côté client, aucune coordination requise. Génération par `random_int()` au lieu de `mt_rand()`
- Un seul token actif par usager : les tokens précédents sont supprimés à chaque émission, avec régénération en cas de collision sur la contrainte `UNIQUE`. Validité portée par `EMAIL_VERIFICATION_EXPIRY_HOURS` (24 h par défaut, comportement historique conservé)
- Rate limit **5 tentatives / 10 min** sur `verify-email` (par IP, et par email si le champ facultatif `email` est fourni) → `429` `RATE_LIMIT_EXCEEDED`. Compteur par token : nouvelles colonnes `attempts` / `max_attempts` sur `email_verifications` (`docs/20260729_email_verifications_attempts.sql`) ; au-delà de `max_attempts` (5), le token est supprimé et l'API répond `429` `TOO_MANY_ATTEMPTS`
- Rate limit **5 demandes / 10 min par couple (email + IP)** sur `resend-verification-email` → `429` (bombing de courriels)
- Message d'erreur générique sur token refusé : « Token invalide ou expiré » (`404`), sans distinction entre token inconnu, expiré et usager introuvable
- Token fixe de développement `EMAIL_VERIFICATION_TEST_CODE` : aucun courriel envoyé, token fixe, exempt du rate limit. Actif seulement si `APP_ENV !== 'production'` ; en production la variable est ignorée et journalisée en `warning`. Volontairement **non configuré** sur `dev-cmem2` (un token fixe partagé casserait les inscriptions parallèles — contrainte `UNIQUE`)
- Doc : `docs/core/API_ENDPOINTS.json` (les trois routes, erreurs `429`, retrait du champ `verification_token`), `docs/core/GUIDE.md`, `.env.example`
- Tests : `private/tests/test_email_verification.php` (28 tests) ; nouveaux helpers `getVerificationTokenFromDB()` / `getVerificationTokenFromRegister()` dans `test_new_base.php` — les 16 fichiers de test qui lisaient `data.verification_token` lisent maintenant le token en base. Suite complète 2173/2173
- Migration `docs/20260729_email_verifications_attempts.sql` appliquée sur **dev-cmem2** et en **production** ; code déployé sur les deux cibles avec `-LocalComposerInstall`
- Répond à la directive inter-projet `20260728_211346_jdb_vers_cmem2_API__verification-courriel-token-securite.md` ; suites client à ajuster via la directive retour `20260729_073000_cmem2_API_vers_jdb__verification-courriel-securisee.md`

### Correction — Déploiement : `APP_COMMIT` collé à la variable précédente

- `private/deploy.ps1` — l'injection de traçabilité ajoutait `APP_COMMIT` avec `echo >> .env` sans garantir de saut de ligne final. Sur un `.env` qui n'en avait pas, la clé se collait à la dernière variable (`PUSH_TTL_SECONDS=86400APP_COMMIT=abc123`) : `APP_COMMIT` n'était pas lu et la variable précédente était corrompue. Constaté en production. Un saut de ligne est désormais garanti avant tout ajout
- Gabarit `private/utilitaires/.env.prod` : saut de ligne final ajouté (cause racine)
- Déploiements refaits avec `-LocalComposerInstall` (composer absent des serveurs cPanel) : `vendor/` bâti localement puis transféré, `APP_COMMIT` / `APP_DEPLOYED_AT` correctement injectés sur dev et prod

### BREAKING — Politique de mot de passe unique et invalidation de tous les mots de passe existants

- **Règle unique** (`Validator::passwordErrors()`, nouvelle règle de validation `password`) : minimum **8 caractères**, au moins une **minuscule**, une **majuscule**, un **chiffre** et un **caractère spécial**. Les exigences non satisfaites sont renvoyées en `400` sous forme de tableau de messages prêts à afficher
- Appliquée à **tous** les points d'entrée acceptant un mot de passe : `POST /users/register` (était `min:6`), `POST /users/reset-password`, `PUT /users/{id}/password` (était `min:6`) — l'incohérence du changement authentifié est corrigée
- **`password_policy` n'a plus d'effet** : une seule politique existe. Seule la valeur `strong` reste tolérée par compatibilité (JdB l'envoie en dur) ; `any` et toute autre valeur renvoient `400`. La journalisation de dépréciation est retirée, sans objet
- **Tous les `password_hash` ont été invalidés** sur dev-cmem2 (307 comptes) et en production (4 comptes) le 2026-07-28 : chaque hash est remplacé par celui d'un secret aléatoire de 32 octets jamais conservé. Aucun mot de passe antérieur n'authentifie plus — chaque usager doit passer par « mot de passe oublié » (code par courriel) ou par connexion OTP, qui n'est pas affectée. Les hash d'origine sont sauvegardés hors dépôt côté serveur (`~/backup_password_hashes_20260728_{env}.json`, mode 600). Script : `private/utilitaires/invalidate_passwords.php` (option `--dry-run`)
- Tests : mots de passe des jeux d'essai rendus conformes ; nouveau helper `injectPassword()` dans `private/tests/test_new_base.php` pour reposer un mot de passe connu sur les comptes fixes (dev/local seulement). Suite complète 2177/2177
- Clients notifiés par les directives `20260728_203000_cmem2_API_vers_{jdb,cmem_web,kestyon}__politique-mot-de-passe-unique-et-invalidation.md`

### Sécurité — Réinitialisation de mot de passe par code : code retiré de la réponse, 6 chiffres, limites de tentatives

- **`POST /users/request-password-reset` ne renvoie plus le code** dans le body (`data.token` supprimé). Auparavant, connaître une adresse courriel suffisait à obtenir le code sans accès à la boîte mail — prise de compte triviale. Le code part désormais uniquement par courriel
- Réponse générique unique, identique que le courriel existe ou non : « Si ce courriel existe, un code de réinitialisation a été envoyé. » (anti-énumération de comptes)
- Code ramené de **8 à 6 chiffres** (premier chiffre 1-9), aligné sur l'OTP de `/auth/send-code` ; gabarit courriel `EmailService::buildPasswordResetTemplate()` mis à jour. Un seul code actif par usager : les codes précédents sont supprimés à chaque demande, avec régénération en cas de collision sur la contrainte `UNIQUE`
- Validité du code portée par `PASSWORD_RESET_EXPIRY_MINUTES` (60 min par défaut, comportement historique conservé)
- Rate limit **5 demandes / 10 min par couple (email + IP)** sur `request-password-reset` → `429` `RATE_LIMIT_EXCEEDED` (même politique que `/auth/send-code`)
- Rate limit **5 tentatives / 10 min** sur `reset-password` (par IP, et par email si le champ facultatif `email` est fourni) → `429`. Compteur par code : nouvelles colonnes `attempts` / `max_attempts` sur `password_resets` (`docs/20260728_password_resets_attempts.sql`) ; au-delà de `max_attempts`, le code est supprimé et l'API répond `429` `TOO_MANY_ATTEMPTS`
- Le code est consommé à l'usage : suppression définitive de la ligne après changement du mot de passe (plus de soft delete)
- **Nouveau champ `password_policy`** sur `POST /users/reset-password` : **défaut `strong` (min 8 caractères)** — l'omission du champ ne vaut pas dérogation, le plancher est imposé par le serveur. `any` (min 6 caractères) reste accepté comme dérogation **explicite et dépréciée** pour les clients legacy : chaque usage est journalisé en `warning` (`endpoint`, `user_id`, `user_agent`) afin d'identifier les clients à migrer avant retrait de l'option. Valeur hors liste → `400`
- Code fixe de développement `PASSWORD_RESET_TEST_CODE` : aucun courriel envoyé, code fixe, exempt du rate limit. Actif seulement si `APP_ENV !== 'production'` ; en production la variable est ignorée et journalisée en `warning`. Documenté dans `.env.example`, configuré sur `dev-cmem2` (`654321`)
- Doc : `docs/core/API_ENDPOINTS.json` (les deux routes, erreurs `429`, retrait du champ `token`), `docs/core/GUIDE.md`
- Tests : `private/tests/test_password_reset.php` (28 tests) ; suite complète 2167/2167
- Répond aux directives inter-projet `20260728_142154_jdb_vers_cmem2_API__reset-password-code-6-chiffres-securite.md` et `20260728_181216_jdb_vers_cmem2_API__password-policy-defaut-strong.md`

### Ajout — Registre de modules activables : `GET /modules`, `PATCH /modules/{key}`

- Nouvelle table `tenant_modules` (`docs/20260727_tenant_modules.sql`) : `app_id`, `owner_id`/`group_id`, `module_key`, `enabled`, `quota_used`, `quota_reset_at` — unicité sur `(owner_id, module_key)` et `(group_id, module_key)`, CHECK `owner_id` XOR `group_id`
- Énumération `module_key` figée dès la v1 : `projet | contacts | crm | ged | ia | caldav | booking | push_avance`
- Trois états séparés : **disponible** (décidé par le plan Stripe, `src/stripe/Config/CmemModules.php`), **activé** (choix de l'usager, `tenant_modules.enabled`), **quota** (serveur, `quota_used`/`quota_reset_at`). Un module peut être disponible mais éteint — aucun appel, aucun coût
- `GET /modules` renvoie les 8 modules avec `available` / `enabled` / `quota`, plus le code du plan effectif. N'écrit aucune ligne : l'absence de ligne vaut état par défaut
- `PATCH /modules/{key}` allume ou éteint un module (UPSERT, jamais de doublon). `403` `MODULE_NOT_AVAILABLE` si le plan n'y donne pas droit, `422` `UNKNOWN_MODULE_KEY` sur clé inconnue, `422` `VALIDATION_ERROR` si `enabled` absent ou non booléen
- Rétro-fit sans perte d'accès : `projet`, `contacts`, `crm` et `ged` restent disponibles sur **tous** les plans (Gratuit inclus) et sont allumés par défaut — pas de clause grand-père, pas de backfill de données. Le plan `ami` ouvre les 8 modules
- `ia` : non disponible sur Gratuit, éteint par défaut sur les plans payants, quota de 30 appels/mois décompté côté serveur (`TenantModule::incrementQuota`) pour la future directive `ai-proxy`
- Quota de stockage `ged` reporté (`quota: null`) ; `group_id` présent en base mais non servi en v1 (prépare le plan équipe)
- Désactiver un module coupe l'accès, jamais le contenu : réactiver rend les données telles quelles
- Doc : `docs/modules/GUIDE.md`, `docs/modules/API_MODULES_ENDPOINTS.json`, `docs/entrypoints.md`
- Tests : `private/tests/test_modules.php` (54 tests) ; suite complète 2139/2139
- Répond à la directive inter-projet `20260727_144926_cmem_web_vers_cmem2_API__modules-gating.md`

### Ajout — Corbeille des fichiers : `GET /files/user/{user_id}?deleted=`

- Nouveau paramètre `deleted` sur `GET /files/user/{user_id}` : `exclude` (défaut, comportement historique), `include` (actifs + supprimés), `only` (corbeille). Valeur hors liste → `422`
- Chaque ligne de la liste expose désormais `deleted_at` (`null` si le fichier est actif) et `accessibility` (jusqu'ici documenté mais absent de la réponse)
- `pagination` et `statistics` suivent le même filtre que la liste
- Sans le paramètre, la réponse reste strictement celle d'avant (hors champs ajoutés) — la vue `/documents` de cmem_web n'est pas impactée
- Un fichier soft-deleted redevient récupérable depuis l'UI : lister en `deleted=only` puis `POST /files/{id}/restore`
- Doc : `docs/core/GUIDE.md` (section « Corbeille »), `docs/core/API_ENDPOINTS.json`
- Tests : `private/tests/test_files.php` section 6b ; suite complète 2085/2085
- Répond à la directive inter-projet `20260727_130000_cmem_web_vers_cmem2_API__files-lister-supprimes.md`

## [2.11.0] — 2026-07-26

### Ajout — Relance de contact : 2e source de `contact_followup` (Phase G-F)

- Trois colonnes sur `contacts` : `date_relance` (DATE), `motif_relance` (VARCHAR(255)), `relance_faite_le` (DATETIME) — modèle **A1** tranché par cmem_web : la relance est portée par la fiche, pas par l'interaction ; une seule relance en cours par contact
- `POST /contacts` et `PUT /contacts/{id}` acceptent les trois champs ; `GET /contacts` et `GET /contacts/{id}` les exposent. Une fiche est « à relancer » quand `date_relance IS NOT NULL AND relance_faite_le IS NULL`
- `relance_faite_le: true` horodate côté serveur, `null` annule la marque — l'historique est conservé, la relance n'est jamais effacée par l'API
- Poser une `date_relance` différente de l'existante remet `relance_faite_le` à `null` (une nouvelle échéance rouvre le suivi), sauf si le client fournit `relance_faite_le` dans la même requête
- Date mal formée (`2026-13-40`, `demain`) → `422` sans écriture ; validation par `checkdate()`, pas par simple motif
- **Aucune pose automatique** : l'API n'écrit jamais de relance à la création d'une interaction — un « rappeler dans 7 jours » reste un préréglage client
- Cron push : `contact_followup` balaie désormais **deux** sources (relances de fiche + échéances d'opportunité) sans 5e `kind`, donc sans migration d'`ENUM` sur `notification_prefs` / `push_notification_log` ; le payload `data` porte `entity` (`contact` | `opportunite`) pour router le clic
- `occurrence_key` des relances préfixée `relance:` : la clé d'idempotence est unique sur `(owner_id, kind, entity_id, occurrence_key)` — sans préfixe, un contact et une opportunité de même id échéant le même jour se seraient annulés mutuellement
- Corps de notification inchangé et générique : ni le nom du contact ni le motif n'y figurent
- Ligne `DUE` du cron enrichie d'`entity_type=<contact|opportunite|->`
- Migration pendante `docs/20260726_contacts_relance.sql` ; plan de travail `docs/PLAN_relance-contact.md`
- Doc : `docs/contacts/GUIDE.md` (section « Relance de contact »), `docs/contacts/API_CONTACTS_ENDPOINTS.json`, `docs/push/GUIDE.md`
- Suites `private/tests/test_contacts.php` (137/137) et `private/tests/test_push.php` (98/98) vertes
- Répond au volet A de la directive inter-projet `20260726_161400_cmem2_API_vers_cmem_web__relance-contact-et-timezone-usager.md`

### Ajout — Fuseau horaire de l'usager (`users.timezone`)

- Nouvelle colonne `users.timezone` (VARCHAR(50), **nullable**) : identifiant IANA posé par le client. `NULL` = jamais renseigné, le repli reste actif — choix délibéré contre un `NOT NULL DEFAULT` qui aurait basculé en heure de Montréal les comptes disposant déjà d'un calendrier dans un autre fuseau
- `GET /users/me` (et `GET /users/{id}`) exposent `timezone` ; `PUT /users/me` l'accepte en écriture — identifiant hors base IANA du serveur → `422`, champ absent du corps → valeur conservée, `null` explicite → retour au repli
- `DueScanner::userTimezone()` applique désormais l'ordre `users.timezone` → fuseau du premier calendrier → `America/Montreal` ; un identifiant inconnu du serveur est ignoré au profit du repli suivant plutôt que passé à `DateTimeZone`
- Corrige le cas d'un usager hors Québec sans calendrier : sa plage « ne pas déranger » et ses échéances sans heure étaient évaluées en heure de Montréal (un réglage `22:00 → 07:00` produisait un silence de 04:00 à 13:00 à Paris, et des notifications en pleine nuit)
- Migration pendante `docs/20260726_users_timezone.sql` ; plan de travail `docs/PLAN_timezone-usager.md`
- Doc : `docs/core/GUIDE.md` (section « Fuseau horaire du compte »), `docs/core/API_ENDPOINTS.json`, `docs/push/GUIDE.md`
- Suite `private/tests/test_user_timezone.php` : 38/38 tests verts (priorité du fuseau du compte sur celui du calendrier, prouvée par la plage silencieuse évaluée à Paris et non à Montréal)

### Ajout — Notifications push web (VAPID) : subscriptions, préférences et cron d'envoi

- Nouveau module `src/push/` (plugin `Push`) exposant cinq routes authentifiées par JWT : `GET /push/vapid-public-key`, `POST`/`DELETE /push/subscribe`, `GET`/`PUT /push/preferences`
- `POST /push/subscribe` crée (`201`) ou met à jour (`200`) la subscription de l'appareil — unicité `(owner_id, endpoint)`, aucun doublon sur ré-abonnement ; `DELETE` renvoie `204`, `404` si l'endpoint est inconnu ou appartient à un tiers
- **Préférences par compte** (réponse au point laissé à trancher par la directive) : `notification_prefs` unique sur `(owner_id, app_id, kind)`, quatre `kind` dès la première migration — `event`, `task_due`, `recurring`, `contact_followup` ; `lead_minutes` limité à 5/15/60/1440, plage « ne pas déranger » par paire `quiet_from`/`quiet_to`, push **opt-in** (`enabled = false` par défaut)
- Cron `src/push/send_push_notifications.php` (toutes les 5 minutes, options `--dry-run`, `--verbose`, `--batch=`, `--user=`, `--now=`) : sélection des échéances d'événements, occurrences récurrentes, tâches et suivis d'opportunités dans la fenêtre `]maintenant − grâce ; maintenant + lead_minutes]`
- Idempotence stricte : réservation de l'échéance dans `push_notification_log` avant envoi — une échéance = une ligne = un envoi logique, quel que soit le nombre d'appareils
- Purge automatique des subscriptions rejetées en `404`/`410` par le service de push — seule maintenance du module
- Confidentialité : corps de notification générique (`PUSH_GENERIC_TITLE` + libellé par `kind`) ; le payload ne transporte que `data.type` et `data.id` pour router le clic, jamais le titre d'une entité
- Fuseaux respectés sans `NOW()` SQL : datetimes convertis en UTC depuis le fuseau de l'entité ; échéances sans heure fixées à 00:00 dans le fuseau de l'usager (premier calendrier, à défaut `America/Montreal`)
- Dépendance `minishlink/web-push ^9` ; nouvelles variables `.env` : `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT`, `PUSH_GENERIC_TITLE`, `PUSH_TTL_SECONDS` — génération par `php src/push/generate_vapid.php`
- Migration pendante `docs/20260726_web_push.sql` : `push_subscriptions`, `notification_prefs`, `push_notification_log`
- Doc : `docs/push/API_PUSH_ENDPOINTS.json`, `docs/push/GUIDE.md`, index `docs/entrypoints.md`
- Suite `private/tests/test_push.php` : 77/77 tests verts (le cron y est lancé par SSH sur dev — OpenSSL de XAMPP ne peut pas chiffrer en `aes128gcm`)

### Correctif — LOG_DIR absolu ignoré : logs applicatifs écrits hors du dossier attendu

- `LOG_DIR` accepte désormais un **chemin absolu** (POSIX ou Windows) autant qu'un chemin relatif à la racine du projet — auparavant la valeur était toujours concaténée à la racine, transformant `/home/<user>/logs/` en `<racine-projet>/home/<user>/logs/`
- Conséquence en production depuis le 22 juin 2026 : `LogService` créait silencieusement ce dossier imbriqué (`mkdir` récursif) et y écrivait tous les `app-YYYY-MM-DD.log`, laissant le dossier `logs/` attendu figé — aucune erreur remontée
- `src/cron/backup/cleanup_logs.php` corrigé de la même façon : la purge visait elle aussi le mauvais dossier
- `LogService::writeToFile()` n'échoue plus en silence : un `fopen` refusé (chemin invalide, permissions, quota) est signalé via `error_log()`
- `.env.prod` : `LOG_DIR` repassé en relatif (`logs/`) ; déployé sur prod et dev, historique du 22 juin au 26 juillet rapatrié dans `logs/` et dossier imbriqué supprimé
- `README.md` : tableau des variables par cible corrigé (`LOG_DIR=logs/` partout) + note sur le support relatif/absolu

### Ajout — GED : liens croisés étendus aux fichiers et contacts (Phase G-E)

- `/links` accepte quatre nouveaux types d'entité : **`file`** (`files`), **`contact`** (`contacts`), **`interaction`** et **`opportunite`** — un document rattaché est un lien `{ src_type:'file', src_id, dst_type:<entité>, dst_id }`, sans nouvelle mécanique de liaison
- Le contrat `/links` s'applique tel quel aux nouveaux types : dédup idempotente bidirectionnelle, owner-strict (`404` sur une extrémité d'autrui), `403`/`404` inchangés
- `GET /links?type=file|contact&id=` renvoie `other_title` sans requête supplémentaire : nom du fichier (`files.original_name`), « prénom nom » du contact (à défaut `organisation`), `resume` d'une interaction (à défaut `sujet`), `titre` d'une opportunité
- Résolution des extrémités par colonnes propriétaire/suppression déclarées par type (`uploaded_by`, `supprime_le`) — les piliers en colonnes françaises sont pris en charge
- Cascade de purge : la suppression d'un **fichier** ou d'un **contact** purge les liens le référençant ; la suppression d'un contact purge aussi ceux de ses interactions et opportunités — zéro orphelin
- Migration pendante `docs/20260724_links_ged.sql` : `links.src_type`/`dst_type` += `file`, `contact`, `interaction`, `opportunite`
- Doc : `docs/links/API_LINKS_ENDPOINTS.json` (v1.1.0) et `docs/links/GUIDE.md` (table des types, points d'ancrage de purge)
- Suite `private/tests/test_links_ged.php` : 54/54 tests verts (types acceptés, owner-strict, `other_title`, purges)
- Suite à la directive inter-projet `20260724_154619_cmem_web_vers_cmem2_API__ged-liens-fichiers.md`

### Ajout — CRM : pipeline d'opportunités (pilier Contacts, Phase G-D)

- Nouvelle table `opportunite` : opportunités commerciales rattachées à un contact (owner-strict, multi-tenant `app_id`, devise par défaut **CAD**, soft-delete `supprime_le`)
- Nouvel endpoint `GET /contacts/{id}/opportunites` : opportunités actives d'une fiche, plus récentes d'abord
- Nouvel endpoint `POST /contacts/{id}/opportunites` : `{ titre, etape?, montant?, devise?, date_cloture_prevue?, notes? }` ; défauts `etape='prospect'` et `devise='CAD'` ; `422` si `titre` vide, `etape` hors `prospect|qualifie|proposition|gagne|perdu`, `montant` non numérique, `devise` non ISO 4217 ou date hors format `Y-m-d`
- Nouvel endpoint `GET /opportunites?etape=&limit=&offset=` : **board Kanban global** du propriétaire, toutes fiches confondues, réponse `{ opportunites, total }` ; les opportunités des contacts supprimés sont exclues
- Nouveaux endpoints `PUT`/`PATCH /opportunites/{opId}` (mise à jour partielle, notamment le changement d'étape au glisser-déposer) et `DELETE /opportunites/{opId}` (soft-delete + purge des liens croisés)
- Cascade : le soft-delete d'un contact masque ses opportunités
- Migration pendante `docs/20260724_opportunite.sql` (table `opportunite`, FK `contact_id` → `contacts` ON DELETE CASCADE)
- Doc : `docs/contacts/API_CONTACTS_ENDPOINTS.json` (groupe `opportunites`, modèle `Opportunite`) et `docs/contacts/GUIDE.md` (sections pipeline et GED)
- Suite `private/tests/test_contacts_opportunites.php` : 65/65 tests verts (sécurité, validation, board et filtre, Kanban, soft-delete, cascade)
- Suite à la directive inter-projet `20260724_154618_cmem_web_vers_cmem2_API__crm-pipeline.md`

### Correction — suite de tests : login des comptes partagés par OTP

- Les 22 fichiers de tests qui se connectaient au compte partagé `support@…` par mot de passe basculent sur le nouvel helper `loginUserOtp()` (code OTP fixe sur dev, cache JWT inter-processus par courriel) — le mot de passe n'était plus exploitable et entraînait 205 échecs en cascade (`401`)
- Suite complète : **1892/1892** tests verts

### Ajout — CRM : historique d'interactions par contact (pilier Contacts, Phase G-C)

- Nouvel endpoint `GET /contacts/{id}/interactions` : historique **unifié** de toutes les interactions de la fiche (courriels de `/messages` inclus), plus récentes d'abord, owner-strict, filtres `?type=&limit=&offset=` ; interactions soft-supprimées exclues
- Nouvel endpoint `POST /contacts/{id}/interactions` : **saisie manuelle** (`type` ∈ `appel|note|rdv|sms`, `direction` défaut `sortant`, `date` défaut = maintenant, `resume` requis, `piece_jointe_file_id` optionnel) ; `type='email'` **refusé** (réservé à `/messages`) ; `422` si `resume` vide, `type` invalide, ou `date` mal formée
- Nouvel endpoint `DELETE /contacts/{id}/interactions/{interactionId}` : soft-delete owner-strict (`interaction.supprime_le`) ; l'interaction disparaît ensuite du `GET`
- **Réutilise** la table `interaction` (pas de nouvelle table) : contrat de sortie unifié `{ id, contact_id, type, direction, date, resume, statut, piece_jointe_file_id }` ; pour un courriel, `date`←`envoye_le` et `resume`←`sujet` (mapping à l'hydratation)
- Cascade : le soft-delete d'un contact masque ses interactions via la vérification de propriété de la fiche (`404`)
- Migration pendante `docs/20260724_interactions_crm.sql` : `interaction.type` += `rdv`, `statut` nullable, colonnes `resume`/`date_interaction`/`piece_jointe_file_id`/`maj_le`/`supprime_le`, FK `piece_jointe_file_id` → `files`
- Doc : `docs/contacts/API_CONTACTS_ENDPOINTS.json` (groupe `interactions`) et `docs/contacts/GUIDE.md` (section CRM)
- Suite `private/tests/test_contacts_interactions.php` : 46/46 tests verts (sécurité, validation, historique unifié, filtre type, soft-delete, cascade)
- Suite à la directive inter-projet `20260724_143353_cmem_web_vers_cmem2_API__crm-interactions.md`

### Ajout — envoi de courriel depuis une fiche contact (pilier Contacts, Phase G-B)

- Nouvel endpoint `POST /contacts/{id}/messages` (canal `email`) : envoie un courriel au contact via l'infra mail serveur (SPF/DKIM), **au nom de l'usager courant** (`From` = serveur, `Reply-To` = courriel de l'usager) et journalise l'envoi — owner-strict (`403`/`404`)
- Résolution du destinataire : si `destinataire` absent, courriel principal du contact (type `pro` prioritaire, sinon 1er de `courriels[]`) ; `422` si aucun courriel et aucun `destinataire` ; `422` si `destinataire` fourni mais invalide, si `canal` ≠ `email`, ou si `sujet`/`corps` vide
- Historique `GET /contacts/{id}/messages` (canal email, owner-strict, `?limit=&offset=`)
- Journalisation dans une nouvelle table **générique** `interaction` (`type='email'`, `direction='sortant'`, `statut='envoye'|'echec'`) anticipant la directive `crm-interactions` (Phase C — historique unifié) pour éviter un doublon
- Rate-limit anti-abus (`429`) via `RateLimitService` (endpoint `contact-message`, clé courriel usager + IP)
- CASL/RGPD : v1 = courriel transactionnel/personnel manuel ; colonne `contacts.optout_courriel` **réservée** (non bloquante), prévue pour un futur usage commercial
- `EmailService::sendEmail()` accepte un `Reply-To` optionnel (rétro-compatible)
- Migration pendante `docs/20260724_interactions.sql` (table `interaction` + colonne `contacts.optout_courriel`)
- Doc : `docs/contacts/API_CONTACTS_ENDPOINTS.json` (groupe `messages`) et `docs/contacts/GUIDE.md` (section Communication)
- Suite `private/tests/test_contacts_messages.php` : 43/43 tests verts (sécurité, validation, résolution destinataire, journalisation, historique, rate-limit)
- Suite à la directive inter-projet `20260724_090048_cmem_web_vers_cmem2_API__contacts-email-envoi.md`

## [2.10.0] — 2026-07-24

### Ajout — plugin `contacts` (pilier Contacts, socle backend)

- Nouveau plugin `src/contacts/` (`Contacts\`) : fiches personnes/organisations appartenant à un propriétaire (`user_id`) — un contact n'est pas un compte de l'app
- Endpoints JWT : `GET/POST /contacts`, `GET/PUT/PATCH/DELETE /contacts/{id}` (suppression = soft-delete `supprime_le`, purge par le cron RGPD existant)
- Filtres de liste : `?q=` (prenom/nom/organisation/courriels), `?categorie=`, `?favori=`, pagination `?limit=&offset=` avec `total`
- vCard 4.0 (RFC 6350) sérialisée côté serveur : export `GET /contacts/{id}.vcf` (`text/vcard`), import `POST /contacts/import` en vCard **ou** CSV (body `content` ou multipart `file`) → rapport `{ crees, maj, ignores, erreurs[] }`, upsert par courriel puis par prenom+nom, entrée invalide sans abort
- Nouveau cap de plan `max_contacts` (free 50, monthly/yearly/ami 2000), appliqué serveur à la création et à l'import, exposé dans `GET /auth/me` → `plan.features`; dépassement → `403` + payload `QUOTA_EXCEEDED`
- Schéma : tables `contacts` et `contact_shares` (réservée au partage P1, aucune route ne l'exploite) — migration pendante `docs/20260723_contacts.sql`
- Multi-tenant `app_id` (défaut serveur `'puzzle'`, `'cmemweb'` pour cmem_web) : à transmettre en création **et** en lecture de liste, comme pour `/links`
- Doc de contrat : `docs/contacts/API_CONTACTS_ENDPOINTS.json` et `docs/contacts/GUIDE.md`
- Suite `private/tests/test_contacts.php` : 98/98 tests verts (sécurité, CRUD + scoping 403/404, filtres, pagination, vCard, import, cap)
- Renommages assumés vs directive : `contacts_max` → `max_contacts`, quota `429` → `403 QUOTA_EXCEEDED`, tables `contact`/`contact_partage` → `contacts`/`contact_shares` (conventions du dépôt) ; colonnes et clés JSON conservées en français
- Suite à la directive inter-projet `20260723_084409_cmem_web_vers_cmem2_API__contacts-table-crud.md`

### Ajout — liens croisés polymorphes `/links`

- Nouvelle table `links` + endpoints `POST /links`, `GET /links?type=&id=`, `DELETE /links/{id}` dans le module core `auth_groups` (toujours chargé)
- Entités liables : `event`, `task`, `journal`, `project`, `project_task` — `task` vs `project_task` distingués par `calendar_todos.project_id` (NULL vs NOT NULL)
- Lien logiquement bidirectionnel : une seule ligne `src → dst` ; `GET` renvoie les liens entrants **et** sortants avec `direction` et `other_title` (évite N requêtes de résolution côté client)
- Dédup à la création : doublon exact **et** sens inverse renvoient le lien existant en `200` (idempotent), direction d'origine conservée
- Portée owner-strict : une extrémité non visible par l'usager courant renvoie `404` — aucune divulgation d'entité d'autrui
- Cascade de purge branchée dans `CalendarEvent::softDelete`, `CalendarTodo::softDeleteById`, `CalendarJournal::softDeleteById`, `Projets\Task::softDeleteTask`, `Projets\Project::deleteProject` — zéro lien orphelin
- Migration pendante `docs/20260722_links.sql` ; doc `docs/links/GUIDE.md` + `docs/links/API_LINKS_ENDPOINTS.json`
- Suite `private/tests/test_links.php` : 66/66 tests verts
- Limite connue : restaurer une entité soft-deleted ne restaure pas ses liens (purgés à la suppression)
- Suite à la directive inter-projet `20260722_141845_cmem_web_vers_cmem2_API__links-inter-entites.md`

### Changement — tenant Stripe `cmemweb`

- Le tenant cmem couvre désormais les `app_id` `'cmemweb'` (primaire) et `'cmem'` (alias legacy) : `EntitlementService::CMEM_APP_IDS`
- `StripeSubscription::findByUserAndApps()` remplace `findByUserAndApp()` pour la résolution du plan — priorité au statut actif, puis au plus récent
- Nouvelles variables d'environnement `STRIPE_PRICE_CMEMWEB_MONTHLY` / `STRIPE_PRICE_CMEMWEB_YEARLY` (mêmes price IDs que CMEM)
- Doc : `docs/stripe/TENANT_CMEMWEB.md`

### Dépréciation — chemin d'occurrences matérialisées du module calendrier (ICS)

- **BREAKING** — `GET /calendars/{id}/events/occurrences` et `GET /calendars/{id}/events/{eventId}/occurrences` (chemin matérialisé) retirés → répondent `410 Gone`, pointant vers `.../occurrences/expand`
- `GET /calendars/{id}/events?expand_recurrence=true` : ne développe plus les récurrences en occurrences (renvoie les événements parents) ; l'expansion passe exclusivement par `GET .../occurrences/expand`
- Matérialisation arrêtée : plus d'écriture bulk dans `event_occurrences` à la création/mise à jour d'un événement récurrent ; `OccurrenceMaintenanceService::performMaintenance()` est un no-op (CRON `maintenance_occurrences.php` déprécié — retirer l'entrée crontab serveur)
- Limite de matérialisation `2099-12-31` levée : l'expansion à la volée (`RecurrenceService::expandInRangeTzAware`) honore n'importe quelle plage, y compris > 2099 (`countConstraintFailures=false` + `virtualLimit` généreux)
- **RDATE** désormais expansé à la volée (colonne `event.rdate`) au lieu d'être matérialisé — recalculable, donc purgeable sans perte
- Conservés inchangés : `GET .../occurrences/expand` (calendrier + par événement) et les endpoints d'exception `PUT`/`DELETE .../occurrences` (EXDATE / RECURRENCE-ID par clé date, materialize-on-demand) ; les lignes d'exception (`is_cancelled=1`, `is_modified=1`, `modified_*`) restent la source de vérité
- Tests (private) : `test_ics_occurrences_expand` 39/39, `test_calendars` 248/248, `test_ics_occurrences_exceptions_by_date` 66/66, `test_ics_occurrences_end_date_bound` 12/12, `test_ics_freebusy_recurrence` 26/26, `test_ics_tags` 37/37, `test_ics_email_notifications` 16/16
- Purge des lignes recalculables de `event_occurrences` = étape production distincte (backup + confirmation) — voir `docs/PLAN_depreciation_occurrences_materialisees.md`
- Suite à la directive inter-projet `20260721_202158_cmem_web_vers_cmem2_API__depreciation-ancien-chemin-occurrences.md`

### Fix — exclure calendriers/tâches de projet des endpoints génériques `/calendars`

- `Calendar::getUserCalendars()` : exclut les calendriers cachés provisionnés par un projet (`projects.calendar_id`) — n'apparaissent plus dans `GET /calendars`
- `CalendarTodo::getByCalendarId()` : exclut les tâches liées à un projet (`project_id IS NOT NULL`) — `GET /calendars/{id}/todos` ne renvoie plus les tâches de projet même en accès direct au calendrier caché
- `GET /projets/projects/{id}/tasks` et `.../export.ics` inchangés (déjà scopés par `project_id`)
- Tests : nouvelle section 6b dans `private/tests/test_projets.php` (66/66 verts)
- Suite à la directive inter-projet `20260721_120000_cmem_web_vers_cmem2_API__exclure-calendriers-projet-de-todos.md`

### Ajout — plugin `projets` (gestion de projet + iCalendar, backend)

- Nouveau plugin `src/projets/` (`Projets\`) : projets → tâches, hiérarchie (`parentId`), dépendances (`dependsOn[]` FS/SS/FF/SF), export/import JSON round-trip, export `.ics` VEVENT
- Schéma : table `projects` (calendrier caché 1:1 provisionné automatiquement) + extension `calendar_todos` (`project_id`, `parent_id`, `all_day`, `assignee`, `remind_minutes_before`) + table `task_dependencies` — migration pendante `docs/20260721_projets_taches.sql`
- Endpoints JWT : CRUD `/projets/projects`, CRUD `/projets/tasks/{id}`, `GET .../export.json`, `POST .../import.json` (diff dry-run) + `POST .../import.json/confirm` (écriture transactionnelle avec résolution des ids temporaires `tmp-*`), `GET .../export.ics`
- `GraphValidator` : rejet des cycles hiérarchie (arbre) et dépendances (DAG) avant tout commit, y compris à l'import round-trip
- Tâches orphelines (absentes du fichier importé) jamais supprimées, seulement signalées dans le diff
- Suite `private/tests/test_projets.php` : 59/59 tests verts (CRUD, cycles, round-trip JSON, export .ics)
- Suite à `docs/PLAN_gestion_projet_icalendar.md` — Phases API 0/1/3/4 uniquement (frontend cmem-web, Cas B et interop MSPDI/.gan hors scope, autre projet / stand-by / rebaissé)

### Ajout — POST /files accepte les fichiers .gpx

- Types MIME acceptés : `application/gpx+xml`, `text/xml`, `application/xml` + extension `.gpx`
- `media_type` retourné : `document`
- Taille max : alignée sur documents (10 MB)
- `docs/core/API_ENDPOINTS.json` mis à jour ; tests ajoutés dans `private/tests/test_files.php` (section 17)
- Suite à la directive inter-projet `20260720_210000_cmem_web_vers_cmem2_API__mime-gpx-upload.md`

### Docs — plan gestion de projet + iCalendar (JSON round-trip, Gantt, interop MSPDI/.gan)

- `docs/PLAN_gestion_projet_icalendar.md` : plan pilote backend cmem2_API ↔ frontend cmem-web pour un module de gestion de projet (projets → tâches, hiérarchie `parentId`, dépendances `dependsOn[]` FS/SS/FF/SF, progression)
- Format d'échange principal = **JSON natif** (identité par `id` cmem2, round-trip sans mapping) ; `.ics` VEVENT = vue calendrier secondaire ; CSV optionnel
- Schéma = extension des tables iCal existantes + table `task_dependencies` ; validation arbre/DAG
- Détail des phases séparé backend (§12) et frontend (§13) ; ajout d'une **vue Gantt** (WEB-Phase 2b : barres, hiérarchie, dépendances, zoom, marqueur « aujourd'hui »)
- Interop desktop MSPDI (`.xml`) + GanttProject (`.gan`) en round-trip (annexes E-H), **rebaissé au rang 🔮** — pas de client réel, risque round-trip (préservation `CmemId`) documenté avec repli « nouveau projet » (§14.5)
- Bonifications cmem-web intégrées : dates journée entière **flottantes** (§9.5, anti-décalage de fuseau iCal) + correctif code Annexe B (`dateFlottante`/`jourSuivant`, arithmétique de date pure) ; plafonnement DoS import ; risques mineurs `task_dependencies` PK / `GraphValidator` O(n²) consignés
- Aucun code applicatif modifié — document de planification uniquement

### Sécurité — désactivation Google Play/AdMob pour app_id=puzzle

- `POST /v2/subscriptions/playstore/verify`, `GET /v2/subscriptions/playstore/status`, `DELETE /v2/subscriptions/playstore` → `410 PROVIDER_DISABLED` pour `app_id=puzzle` (Stripe désormais unique fournisseur)
- `POST /subscription/verify` (legacy) refuse `provider=google_play` pour `app_id=puzzle` (410)
- Sync Google Play désactivée dans `GET /subscription/status` pour `app_id=puzzle`
- Aucun impact sur les autres apps (`cmem`, `kestyon`, `traque`) ni sur les endpoints Stripe
- Suite complète 1555/1555
- Suite à la directive inter-projet `20260719_195216_puzzle_vers_cmem2_API__fin-playstore-admob-stripe-seul.md`

---

## [2.9.0] — 2026-07-19

### Ajout — partage de calendrier avec un groupe

- Migration `calendar_shares.shared_with_group_id` (FK `groups(id) ON DELETE CASCADE`, nullable) — appliquée sur dev-cmem et prod (`docs/20260718_calendar_shares_group_id.sql`)
- `POST /calendars/{id}/share` accepte `group_id` en plus de `user_id`/`email` (un seul des trois requis) — tous les membres du groupe héritent de la permission
- `getUserPermissionForCalendar` et `getUserCalendars` élargis pour inclure les partages via appartenance à un groupe (lecture et écriture)
- `GET /calendars/{id}/share` distingue partage utilisateur/email vs groupe (`shared_with_group_id` + `group_name`)
- `DELETE /calendars/{id}/share` accepte `group_id` — retrait réservé au propriétaire du calendrier
- Tests ajoutés dans `private/tests/test_calendars.php` (section 13bis) ; suite complète 1556/1556
- Docs mises à jour : `docs/ics/API_ICS_ENDPOINTS.json`, `docs/ics/GUIDE.md`
- Suite à la directive inter-projet `20260718_200825_cmem_web_vers_cmem2_API__partage-calendrier-groupe.md`

---

### Docs — lecture d'avatar clarifiée (GUIDE + API_ENDPOINTS.json)

- Aucune route `GET` avatar n'existe : `POST /users/avatar` retourne `avatar_url` (`/uploads/avatars/<fichier>`) et le profil expose `profile_image` — fichier statique servi directement par Apache (`.htaccess` route vers `index.php` seulement si le fichier n'existe pas), sans JWT
- Note ajoutée dans `docs/core/GUIDE.md` (section Utilisateurs) et `docs/core/API_ENDPOINTS.json` (route `POST /users/avatar`)

---

### Docs — `docs/core/GUIDE.md` réaligné sur le code (audit vs `API_ENDPOINTS.json`)

- `PUT /users/{id}/plan-override` : rôle corrigé `ADMINISTRATEUR` → `SUPERADMINISTRATEUR` (resserré le 2026-07-16, GUIDE oublié)
- Table des rôles : retrait de `MODERATEUR` (inexistant dans le code), ajout de `SUPERADMINISTRATEUR`, hiérarchie et matrice d'autorité (promotion/révocation)
- Table Utilisateurs complétée : `GET /users` (+`include_deleted`), `PUT`/`DELETE /users/{id}`, `restore`, `{id}/sessions`, `session-status`, `password`, `{id}/avatar`, `{id}/password`, `choose-plan`, `app*`, `notification-preferences`
- `API_ENDPOINTS.json` vérifié à jour (93 routes = handlers core) — aucun changement requis

---

### Feat — `GET /entrypoints` et `GET /entrypoints/{module}` — documentation d'endpoints publique

- **`GET /entrypoints`** (public, sans auth) — liste les modules dont un fichier `docs/<module>/API_*ENDPOINTS*.json` existe (`access`, `core`, `ics`, `items`, `playstore`, `pomo`, `puzzle`, `quiz`, `stripe`, `traque`, `webdevice`) avec noms de fichiers et URL de détail
- **`GET /entrypoints/{module}`** (public, sans auth) — retourne le contenu JSON décodé des fichiers d'entrypoints du module ; module inconnu ou slug invalide → 404. `secret-admin` jamais exposé (aucun JSON d'entrypoints, whitelist par scan du disque)
- `PublicRouteHandler` — nouvelles méthodes `entrypointFiles()`, `listEntrypoints()`, `showEntrypoint()` ; `/help` mentionne les deux routes
- **`private/deploy.ps1`** — nouvelle étape de transfert : seuls les `API_*ENDPOINTS*.json` de `docs/<module>/` sont copiés vers `docs/` distant (staging temporaire — plans, SQL et guides restent hors serveur)
- Tests : nouveau `private/tests/test_entrypoints.php` — 21/21 (liste, contenu, 404, traversal, casse, méthodes non supportées) ; régression `test_public.php` 34/34
- Doc : `docs/core/API_ENDPOINTS.json` mis à jour (section `public`)

---

### Fix — Checkout Stripe : `stripe_subscriptions` jamais créée après paiement réussi (directive `20260717_122030_cmem_web_vers_cmem2_API`)

- **`StripeService::createCheckoutSession()`** (`src/stripe/Services/StripeService.php`) — la session Stripe créée n'avait de `metadata` (`user_id`, `app_id`) que sous `subscription_data.metadata` (copiée sur l'objet subscription), jamais au niveau racine de la session. `handleCheckoutCompleted()` lit `$session['metadata']['app_id']`, trouvait `null`, journalisait une erreur et retournait sans écrire en base — aucune exception levée, donc l'événement webhook restait marqué "processed" côté Stripe malgré l'échec silencieux
- Ajout de `metadata` au niveau racine des paramètres de session (`'metadata' => ['user_id' => ..., 'app_id' => ...]`), en plus de `subscription_data.metadata` déjà utilisé par `handleSubscriptionUpdated()`
- Tests : `test_stripe_v2.php` 42/42 (pas de régression — le test ne couvrait pas la lecture de `metadata` côté webhook)

---

### Feat — `GET /users?include_deleted=1` — retrouver les comptes soft-deleted (directive `20260716_150000_cmem_web_vers_cmem2_API`)

- **`GET /users`** accepte désormais `include_deleted` (bool, optionnel) — inclut les comptes `deleted_at` non nul dans la liste/recherche par email, réservé `ADMINISTRATEUR`/`SUPERADMINISTRATEUR` (même rôle que `POST /users/{id}/restore`). Sans le paramètre, comportement inchangé (comptes soft-deleted exclus)
- `User::getAll()`/`User::countFiltered()` — nouveau paramètre `$includeDeleted`, colonne `deleted_at` désormais renvoyée pour que le client distingue visuellement et propose la restauration
- Corrige un compte soft-deleted inatteignable en pratique : `POST /users/{id}/restore` était fonctionnel mais sans moyen de retrouver l'`id` côté client
- Tests : `test_users.php` 10.4/10.5 — compte supprimé présent avec `deleted_at` renseigné quand `include_deleted=1`, absent par défaut
- Doc : `docs/core/API_ENDPOINTS.json` mis à jour

---

### Feat — Rôle `SUPERADMINISTRATEUR`, matrice d'autorité admin/superadmin (directive `20260716_113000_cmem_web_vers_cmem2_API`)

- **`RoleHelper::isAtLeast()`** (`src/auth_groups/Utils/RoleHelper.php`, nouveau) — point de vérité unique pour la hiérarchie `UTILISATEUR(10) < ADMINISTRATEUR(20) < SUPERADMINISTRATEUR(30)` (valeurs espacées pour insertion future d'un rôle intermédiaire). Remplace les 25 vérifications `role === 'ADMINISTRATEUR'` dupliquées dans `auth_groups`, `items`, `puzzle` — toute route déjà gardée par `ADMINISTRATEUR` reste accessible à `SUPERADMINISTRATEUR` sans changement de logique
- **`PUT /users/{id}`** — accepte désormais `role` dans le body (auparavant ignoré). Matrice : `ADMINISTRATEUR` peut seulement promouvoir `UTILISATEUR → ADMINISTRATEUR`, jamais toucher un pair `ADMINISTRATEUR`/`SUPERADMINISTRATEUR` ; `SUPERADMINISTRATEUR` peut toute transition `UTILISATEUR ↔ ADMINISTRATEUR` ; personne ne peut attribuer `SUPERADMINISTRATEUR` via l'API (posé manuellement en DB uniquement)
- **`DELETE /users/{id}`** — `ADMINISTRATEUR` révoque un `UTILISATEUR` seulement ; `SUPERADMINISTRATEUR` révoque `UTILISATEUR` ou `ADMINISTRATEUR` ; personne ne révoque un `SUPERADMINISTRATEUR` via l'API
- **`PUT /users/{id}/plan-override`** resserré de `ADMINISTRATEUR` à `SUPERADMINISTRATEUR` seul (décision de facturation, pas de modération courante) — durcit la directive `20260716_090000`
- **Risque cross-app tranché** : toutes les vérifications de rôle `ADMINISTRATEUR` trouvées vivent dans ce repo (`auth_groups`, `items`, `puzzle`) — pas de repo externe consommant ce rôle, donc pas de directive retour nécessaire
- **STOP migration DB non exécutée** — `docs/20260716_add_superadmin_role.sql` (pendante) ajoute `SUPERADMINISTRATEUR` à l'enum `users.role` ; à exécuter (dev puis prod) après confirmation explicite, puis assigner manuellement au moins un compte de test
- Tests : `test_users.php` section 9C (matrice complète promotion/rétrogradation/révocation) + section 9B réécrite pour `plan-override`. Les cas nécessitant un compte `SUPERADMINISTRATEUR` (`CMEM2_TEST_SUPERADMIN_EMAIL`/`PASSWORD`) sont `SKIP` tant que la migration + le compte de test ne sont pas posés

---

### Feat — Endpoint admin assignation manuelle du plan Ami (`cmem_plan_override`) (phase 7b, directive `20260716_090000_cmem_web_vers_cmem2_API`)

- **`PUT /users/{id}/plan-override`** (nouveau, `ADMINISTRATEUR` seul) — pose/retire `users.cmem_plan_override` (`'ami'` ou `null`), 422 sur valeur inconnue, 403 pour tout rôle non-admin, 404 si utilisateur introuvable. Réponse renvoie l'utilisateur à jour pour rafraîchir l'UI admin sans appel supplémentaire
- **`CmemPlans::overridableCodes()`** — liste des valeurs assignables manuellement (aujourd'hui `['ami']`), distincte de `codes()` qui inclut aussi `monthly`/`yearly` (résolus via Stripe, jamais assignés à la main)
- `GET /users/{id}` reflétait déjà `cmem_plan_override` (colonne posée phase 7a, `SELECT *` existant dans `User::findById()`) — aucun changement nécessaire côté lecture
- Testé sur dev-cmem2 : `test_users` section 9B (6 cas : pose, lecture, retrait, 403 rôle non-admin, 422 valeur inconnue, 404 utilisateur inexistant), suite complète 114/116 (2 échecs pré-existants sans lien, rate-limit OTP)

---

### Fix — Webhook Stripe `app_id` manquant expose fallback silencieux vers `puzzle` (phase 7a, directive `20260715_140000_cmem_web_vers_cmem2_API`)

- **`StripeService::handleCheckoutCompleted`/`handleSubscriptionUpdated`** — `metadata.app_id` absent défaultait silencieusement à `'puzzle'`, risquant de poser une ligne `stripe_subscriptions` avec le mauvais `app_id`. `app_id` étant obligatoire côté `BillingController::checkout()` depuis la phase 1, ce chemin ne devrait plus jamais se déclencher — rendu explicite (log `error`/`warning` + skip de l'upsert) plutôt que silencieux
- Testé E2E sur dev-cmem2 : webhook `checkout.session.completed` avec `metadata.app_id=cmem` → ligne `stripe_subscriptions.app_id='cmem'` correcte ; même événement sans metadata → aucune ligne créée (avant : aurait posé `app_id='puzzle'`). `test_stripe_v2` 42/42 non-régression

---

### Feat — CRON purge RGPD (hard delete comptes soft-deleted >30j) (phase 7a, directive `20260715_140000_cmem_web_vers_cmem2_API`)

- **`MaintenanceService::purgeDeletedUsers()`** — hard delete `users` où `deleted_at < NOW() - 30j`, ajouté au `run()` existant (`src/cron/maintenance.php`, orchestrateur déjà en place pour les autres modules)
- **Trouvaille** : `calendar_journals`/`calendar_todos` n'avaient aucune FK sur `calendar_id`/`user_id` (gap pré-existant, 9 lignes orphelines trouvées en dev). `docs/20260715_calendar_journals_todos_fk.sql` — aligne les types (`INT(11)` signé) et ajoute les FK `ON DELETE CASCADE`. Appliquée dev + prod. Toutes les FK sur `users.id` sont désormais CASCADE/SET NULL
- Testé en dev : compte soft-deleted 31j → purgé, 29j → conservé (vérifié manuellement, boundary exacte). Dry-run et run réel sans erreur
- **Crontab serveur non modifié** — pas d'activation en prod sans confirmation explicite

---

### Feat — Enforcement des caps cmem sur 6 ressources (phase 7a, directive `20260715_140000_cmem_web_vers_cmem2_API`)

- **`403 QUOTA_EXCEEDED`** avant création sur : calendriers (`CalendarController::createCalendar`), journaux (`JournalController::createJournal`), tâches tous calendriers confondus (`TodoController::createTodo`), appareils web `app_id=cmem` (`WebDeviceController::register`), groupes possédés (`GroupManagerController::create`)
- **`max_group_members`** plafonné à la création du groupe selon le cap du plan du possédant (pas seulement à l'acceptation d'invitation, déjà en place) — empêche de contourner en demandant `max_members=1000` sur un compte Gratuit
- **`EntitlementService::checkQuota()`/`getFeaturesForUser()`** — factorisation de la résolution plan → caps, réutilisée par tous les points d'enforcement
- **Cap stockage (`max_storage_mb`) non enforcé** — point ouvert non résolu (`files` sans colonne `app_id`, risque de compter du stockage hors-cmem contre le quota cmem)
- **`users.cmem_plan_override='ami'`** posé (dev + prod) sur les comptes admin/test (`jrobitaille04@pm.me`, `m-jprovost@outlook.com`) pour éviter que les caps gratuits ne bloquent les comptes internes
- Testé sur dev-cmem2 : `test_calendars` 233/233, `test_groups` 67/67, `test_users` 107/107, suites ICS (freebusy/occurrences/tags) 100% — vérification manuelle E2E (compte gratuit frais : 3 calendriers acceptés, 4e → 403)

---

### Feat — Plan effectif cmem exposé dans `GET /auth/me` (phase 7a, directive `20260715_140000_cmem_web_vers_cmem2_API`)

- **`src/stripe/Services/EntitlementService.php`** — nouveau : résolution `stripe_subscriptions` actif (`app_id='cmem'`) > `users.cmem_plan_override` > `free`
- **`AuthController::me()`** — ajoute `user.plan {code, source, status, features}`, évite au client d'agréger 3 appels
- Documenté dans `docs/stripe/GUIDE.md` (section « Plan effectif cmem »)
- Testé sur dev-cmem2 : `test_auth_otp.php` 25/25 (non-régression), champ `plan` vérifié manuellement (free/default par défaut)

---

### Fix — `DELETE /users/me` bloqué pour comptes OTP (phase 7a, directive `20260715_140000_cmem_web_vers_cmem2_API`)

- **`UserManagerController::delete`** — l'auto-register OTP fixe `password_hash` à une valeur aléatoire jamais connue de l'utilisateur ; l'exigence `password` requis bloquait toute suppression de compte OTP. Retirée pour le chemin self-delete (`currentUserId === userId`) — JWT déjà validé par le middleware d'auth. `force_delete=false` inchangé (soft delete uniquement)
- Suite `test_users.php` étendue (22.1) : suppression d'un compte auto-créé par OTP sans `password` dans le body → 200. 107/107 sur dev-cmem2

---

### Feat — Stripe cmem (price_id CAD test) + config caps cmem (phase 7a, partiel) (directive `20260715_140000_cmem_web_vers_cmem2_API`)

- **Produit + prix Stripe CAD (mode test)** créés (`prod_UtQMrxaTyklffA`) : `STRIPE_PRICE_CMEM_MONTHLY` (5$/30j), `STRIPE_PRICE_CMEM_YEARLY` (50$/365j) — ajoutés à `.env`, `.env.example`, `private/utilitaires/.env.dev.online`, `environment.php`
- **`StripeService::createCheckoutSession`** — le `price_id` était hardcodé `puzzle` ; routage générique par `app_id` (`STRIPE_PRICE_{APP}_{PLAN}`), aucun changement de comportement pour puzzle
- **`src/stripe/Config/CmemPlans.php`** — nouveau : caps cmem par plan (config PHP statique, pas de table DB), valeurs actées avec `cmem_web` le 2026-07-15 — règle verrouillée `max_journals = max_tasks / 2`
- **`docs/20260715_users_cmem_plan_override.sql`** — migration `users.cmem_plan_override` (override manuel plan "Ami"), appliquée en dev
- Déployé sur `dev-cmem2.journauxdebord.com` (commit `ddf6108`), suite `test_stripe_v2.php` 42/42 (non-régression puzzle), checkout `app_id=cmem` monthly/yearly validé manuellement (session Stripe test 200)
- Reste de la phase 7a (enforcement caps, purge RGPD, `DELETE /users/me` sans mot de passe, `/auth/me` plan effectif) — voir `docs/PLAN_monetisation-stripe-caps-phase7a.md`

---

### Fix — `UID`/`DTSTAMP` dupliqués dans export ICS VEVENT/VTODO/VJOURNAL (directive `20260715_194122_cmem_web_vers_cmem2_API`)

- **`src/ics/Utils/IcsGenerator.php::buildVEvent/buildVTodo/buildVJournal`** — sabre/vobject pose déjà un `UID` (`sabre-vobject-...`) et un `DTSTAMP` par défaut à la création du composant (`VEvent::getDefaults()`/`VTodo::getDefaults()`/`VJournal::getDefaults()`) ; le générateur les ajoutait une deuxième fois via `->add()`, produisant deux propriétés `UID` et deux `DTSTAMP` par composant (invalide RFC 5545 §3.6.1-3, occurrence max 1) — parsers stricts (Google Calendar, Outlook) pouvaient rejeter l'import ou choisir arbitrairement le mauvais UID
- Corrigé : `->add('UID'/'DTSTAMP', ...)` → `->UID = ...` / `->DTSTAMP = ...` (magic setter sabre = `remove()` puis `add()`, une seule occurrence garantie). `VFREEBUSY` non affecté (pas de `getDefaults()` sur ce composant)
- **`private/tests/test_ics_generator_uid_dtstamp.php`** — nouveau test unitaire (sans serveur HTTP, instancie `IcsGenerator` directement) : 9/9 — assert 1 seule occurrence `UID`/`DTSTAMP` par composant + UID = valeur applicative (pas celle de sabre) sur VEVENT/VTODO/VJOURNAL
- Suites ICS existantes ré-exécutées, toujours 100% vertes (`test_ics_freebusy_recurrence` 26/26, `test_ics_occurrences_expand` 33/33, `test_ics_occurrences_exceptions_by_date` 66/66, `test_ics_email_notifications`, `test_ics_tags` 37/37)

---

### Feat — étiquettes (tags) scopées par calendrier, partagées, cascade (directive `20260715_090000_cmem_web_vers_cmem2_API`)

- **`GET/POST /calendars/{id}/tags`, `PUT/DELETE /calendars/{id}/tags/{tagId}`** — nouvelle entité `calendar_tags` (réservoir de noms d'étiquettes par calendrier, visible/modifiable par tout membre partagé, pas seulement le créateur) distincte de l'entité `/tags` existante (scopée utilisateur)
- Autorisation alignée sur le modèle `Calendar::getUserPermissionForCalendar`/`canUserWrite` déjà utilisé par events/todos/journals : lecture = tout membre avec accès, écriture (create/rename/delete) = tout membre en écriture
- 409 `TAG_ALREADY_EXISTS` sur nom dupliqué (case-insensitive, porté par la collation `utf8mb4_unicode_ci` de la colonne)
- `PUT`/`DELETE` propagent (transaction serveur) le renommage/la suppression dans le tableau `categories[]` de tous les events/todos/journals du calendrier concernés — le client n'a plus à boucler un `PUT` par enregistrement
- **`src/ics/Models/CalendarTag.php`, `src/ics/Controllers/TagController.php`** — nouveaux ; **`src/ics/Routing/RouteHandlers/CalendarRouteHandler.php`** — 4 routes ajoutées
- **`docs/20260715_calendar_tags.sql`** — migration en attente (table `calendar_tags`), à intégrer au prochain `build_DB-v-x-x-x.sql`
- **`docs/ics/API_ICS_ENDPOINTS.json`** — section `tags` documentée
- **`private/tests/test_ics_tags.php`** — 37 tests (create/rename+cascade/delete+cascade, doublon, autorisation propriétaire/membre-écriture/membre-lecture/non-membre) — 37/37 en local (code local + DB dev-cmem2)

---

### Feat — corbeille récupérable events/todos/journals (directive `20260714_120000_cmem_web_vers_cmem2_API`)

- **`GET /calendars/{id}/events|todos|journals/deleted`** — liste les éléments soft-deleted d'un calendrier, triés `deleted_at DESC`, paginés (`page`/`limit`, pattern `Response::getPaginationParams()`), limités aux 30 derniers jours (fenêtre de restauration, cf. ci-dessous)
- **`POST /calendars/{id}/events|todos|journals/{itemId}/restore`** — restaure un élément soft-deleted (`deleted_at = NULL` via `SoftDeleteTrait::restore()`), réplique du pattern `POST /tags/{id}/restore` ; répond `{ <type>_id }` ; 404 si non trouvé, pas supprimé, ou fenêtre de 30 jours dépassée ; autorisation alignée sur les routes `DELETE` existantes (`canUserWrite` pour events, propriétaire pour todos/journals)
- **`src/ics/Models/CalendarEvent.php`, `CalendarTodo.php`, `CalendarJournal.php`** — constante `RESTORE_RETENTION_DAYS = 30` + `getDeletedByCalendarId()` ; `restore()`/`findById($id, true)` déjà fournis par `BaseModel`/`SoftDeleteTrait` (aucune nouvelle méthode de restauration à écrire)
- **Rétention/purge** : la purge physique définitive reste sur le cron existant `ICS\Services\MaintenanceService` (90 jours) — aucune migration ni nouveau cron. La fenêtre RGPD 30 jours du plan de rewrite client est appliquée au niveau applicatif (liste + restore filtrent `deleted_at >= NOW() - 30 DAY`), pas au niveau de la purge physique (marge de sécurité serveur inchangée)
- **`docs/ics/API_ICS_ENDPOINTS.json`** — 6 routes documentées (events/todos/journals × deleted + restore)
- **`private/tests/test_calendars.php`** — 14 tests ajoutés (16e.17–30 : corbeille + restore + doublon 404 + inexistant 404, sur les 3 types) ; suite complète 466/466 en local (code local + DB dev-cmem2)

### Fix — `PUT .../occurrences` rejetait `occurrence_id` entier (bug pré-existant, détecté en régression)

- **`src/ics/Controllers/CalendarController.php::updateEventOccurrence`** — validateur exigeait `occurrence_id` de type `string` alors que la clé (id de `event_occurrences`) est un entier ; incohérent avec `deleteEventOccurrence` qui valide déjà `optional|integer` sur le même champ. Corrigé : `'occurrence_id' => 'optional|integer'`
- Détecté via `test_ics_occurrences_expand.php` (test 3.3, 4 échecs sur 250) en régression du diff corbeille ci-dessus — aucun lien fonctionnel avec la corbeille, mais corrigé au passage. Suite ré-exécutée : 250/250

---

### Feat — `related_to` exposé sur VJOURNAL create/update (directive `20260713_161125_cmem_web_vers_cmem2_API`)

- **`src/ics/Controllers/JournalController.php`** — `createJournal()` et `updateJournal()` acceptaient déjà `related_to` au niveau modèle/ICS mais ne le validaient/assignaient pas ; ajouté `'related_to' => 'optional|string|max:255'` aux règles et assignation explicite (hors boucle générique, comme `categories`/`dtstart`)
- **`src/ics/Models/CalendarJournal.php::update()`** — `related_to` géré via `isset()` ne permettait pas la remise à `null` (retrait du lien) ; ajout du flag `clearRelatedTo` pour forcer `related_to = NULL` en SQL quand le client envoie explicitement `null`
- **`docs/ics/API_ICS_ENDPOINTS.json`** — `related_to` documenté sur les routes `POST`/`PUT` journals
- **`private/tests/test_calendars.php`** — 5 tests ajoutés (16e.12b–e : création avec `related_to`, validation max 255, mise à jour, remise à `null`) ; suite complète 213/213 en local

---

### Fix — queue notifications email jamais alimentée (directive `20260713_084317_cmem_web_vers_cmem2_API`)

- **`src/ics/Services/EmailNotificationService.php::scheduleEmailsForEvent`** — lisait `$notif['minutes']` (clé `minutes_before` documentée/envoyée par le client) et comparait `$notif['type'] !== 'email'` (client envoie `'EMAIL'`) ; skip silencieux, aucune ligne insérée dans `email_notification_queue`, aucun log d'erreur
- Corrigé : `strtoupper($notif['type'] ?? '') !== 'EMAIL'` + `(int)($notif['minutes_before'] ?? 0)` — conforme au contrat `docs/ics/API_ICS_ENDPOINTS.json` (déjà correct, aucun changement de doc requis)
- `rescheduleEmailsForEvent()` corrigé du même coup (même chemin de code)
- `IcsGenerator.php` et `EventValidator.php` acceptaient déjà les deux clés — non affectés
- **`private/tests/test_ics_email_notifications.php`** — nouveau : 12 tests (queue alimentée avec `minutes_before`/status corrects sur événement `EMAIL`, non-régression `DISPLAY` seul → aucune ligne email) ; vérifié en direct sur dev-cmem2 ; ajouté à `run_all_tests.php` et `CLAUDE.md`

---

### Fix — freebusy : récurrence non expansée + troncature borne `end` (directive `20260708_200813_cmem_web_vers_cmem2_API`)

- **`GET /calendars/{id}/freebusy`** — un événement OPAQUE récurrent ne produisait qu'un seul créneau busy (la ligne parent), les autres occurrences absentes ; borne `end` date-seule tronquée à minuit (`strtotime('2026-08-31')` = `00:00:00`), excluant tout événement du dernier jour commençant après minuit
- **`src/ics/Models/EventOccurrence.php`** — nouvelle méthode `getExpandedOpaqueByCalendarId()` : réutilise le moteur d'expansion RRULE TZID-aware de `/occurrences/expand` (`expandEventInRange`), filtré en amont sur `status != 'cancelled'` et `transp IS NULL OR transp = 'OPAQUE'` ; un événement récurrent produit désormais un créneau busy par occurrence réelle, exceptions `is_cancelled`/`is_modified` appliquées
- **`src/ics/Controllers/CalendarController.php::getFreeBusy`** — `end` passé par `EventOccurrence::endOfDayIfDateOnly()` avant `strtotime` (même correctif que la directive `20260707_082006`, étendu à ce chemin) ; appel remplacé par `getExpandedOpaqueByCalendarId()`
- **`src/ics/Models/CalendarEvent.php`** — `getOpaqueEventsForFreeBusy()` (devenue morte, plus aucun appelant) supprimée
- **`private/tests/test_ics_freebusy_recurrence.php`** — nouveau : 26 tests (expansion récurrence 4/6 puis 3/6 occ. après annulation, occurrence modifiée reflétée, dernier-jour inclus, TRANSPARENT exclu, réponse ICS `VFREEBUSY` alignée) ; ajouté à `run_all_tests.php` et `CLAUDE.md`
- **`docs/ics/API_ICS_ENDPOINTS.json`** / **`docs/ics/GUIDE.md`** — contrat corrigé (réponse réelle `{ busy: [...] }` au lieu de l'ancien `{ freebusy: [...] }` documenté mais jamais implémenté ; comportement récurrence + borne `end` documenté)
- Non bloquant pour cmem_web (contournait déjà via `/occurrences/expand` côté client) ; utile aux autres consommateurs (CalDAV free-busy-query, export ICS `VFREEBUSY`)
- Suite complète : 1457/1457 tests verts (aucune régression) ; déployé sur dev et prod

---

### Exceptions d'occurrence par date — double clé `occurrence_date` (directive `20260708_105308_cmem_web_vers_cmem2_API`)

- **`PUT` / `DELETE /calendars/{id}/events/{eventId}/occurrences`** — acceptent désormais `occurrence_date` (clé naturelle RECURRENCE-ID, RFC 5545 §3.8.4.4) comme alternative à `occurrence_id` : exactement une des deux clés requise (les deux ou aucune → `400` explicite) ; formats `YYYY-MM-DD` ou `YYYY-MM-DD HH:MM:SS` (désambiguïsation), interprétés dans le `TZID` de l'événement ; ligne matérialisée existante réutilisée (pas de doublon), sinon date validée contre la grille RRULE (même moteur TZID-aware que `/expand`) puis ligne d'exception **matérialisée à la demande** ; date hors grille → `404`, jamais de `500` ; chemin `occurrence_id` strictement inchangé (client Flutter) ; réponses des deux endpoints enrichies de `occurrence_date`
- **`scope=all_future` par date** — opère sur `occurrence_date >= date` (au lieu de `id >=`) : occurrences antérieures et leurs exceptions intactes ; occurrences futures non matérialisées matérialisées sur un horizon de 2 ans pour que le résultat soit visible via `/expand`
- **`src/ics/Controllers/CalendarController.php`** — helper `extractOccurrenceKey()` (XOR + validation de format) ; branchement double clé dans `deleteEventOccurrence()` / `updateEventOccurrence()`
- **`src/ics/Models/EventOccurrence.php`** — nouvelles méthodes `resolveOrMaterializeByDate()`, `cancelFromDate()`, `modifyFromDate()`, `materializeMissingInRange()` (privée) ; méthodes par id inchangées
- **`docs/ics/API_ICS_ENDPOINTS.json`** / **`docs/ics/GUIDE.md`** — contrat double clé documenté ; divergence doc/code du `PUT` corrigée (le JSON documentait `occurrence_date` alors que le code exigeait `occurrence_id`)
- **`private/tests/test_ics_occurrences_exceptions_by_date.php`** — nouveau : 66 tests (XOR des clés, DELETE/PUT par date matérialisée et non matérialisée, réutilisation de ligne, format datetime TZ, hors grille → 404, `all_future` par date avec exceptions antérieures intactes, non-régression chemin `occurrence_id`) ; ajouté à `run_all_tests.php` et `CLAUDE.md`
- Suite complète : 1365/1365 tests verts (aucune régression) ; déployé sur dev (prod attendue avant la fin de la phase 4 cmem_web)

---

### Nouvel endpoint — expansion d'occurrences RRULE à la demande (directive `20260707_082007_cmem_web_vers_cmem2_API`)

- **`GET /calendars/{id}/events/occurrences/expand`** et **`GET /calendars/{id}/events/{eventId}/occurrences/expand`** (nouveau, additif) — expanse les RRULE à la volée sur la seule plage `[start, end]` demandée, dans le `TZID` de l'événement (DST-safe), sans dépendre de la table pré-calculée `event_occurrences` ni du CRON ; `start`/`end` requis, date-seule acceptée (fin de journée inclusive pour `end`) ; occurrences annulées absentes, occurrences modifiées retournées avec leurs `modified_*` appliqués ; RRULE non supportée par `simshaun/recurr` → `422` explicite (jamais `500`) ; ancien chemin (`/events/occurrences` sans `/expand`), CRON et table `event_occurrences` strictement inchangés (client Flutter non affecté)
- **`src/ics/Services/RecurrenceService.php`** — nouvelle méthode `expandInRangeTzAware()` (Rule construite avec le `TZID` de l'événement + `BetweenConstraint` de `simshaun/recurr`, isolée de `calculateOccurrences()` existant)
- **`src/ics/Models/EventOccurrence.php`** — nouvelles méthodes `getExpandedByCalendarId()` / `getExpandedByEventId()` (lecture seule : `calendar_events` + exceptions `event_occurrences`) ; `endOfDayIfDateOnly()` et `applyModifications()` rendues `public` pour réutilisation
- **`src/ics/Routing/RouteHandlers/CalendarRouteHandler.php`** — 2 routes additives, insérées avant les routes `.../occurrences` existantes (garde `!isset($segments[5])` ajoutée aux anciennes routes pour éviter toute ambiguïté de matching)
- **`docs/ics/API_ICS_ENDPOINTS.json`** / **`docs/ics/GUIDE.md`** — contrat documenté (paramètres, réponse, codes d'erreur, sous-ensemble RRULE supporté)
- **`private/tests/test_ics_occurrences_expand.php`** — nouveau : 33 tests (DST mars + novembre America/Toronto, exceptions annulée/modifiée, bornes inclusives + plage vide, RRULE invalide, non-régression ancien chemin) ; ajouté à `run_all_tests.php`
- Suite complète : 1365/1365 tests verts (aucune régression) ; déployé sur dev uniquement (prod hors scope — le client React n'est pas encore en phase 4)

---

### Fix — frontière `end_date` date-seule sur les occurrences (directive `20260707_082006_cmem_web_vers_cmem2_API`)

- **`src/ics/Models/EventOccurrence.php`** — `end_date` date-seule (`YYYY-MM-DD`) était comparé par MySQL à `00:00:00`, écartant toute occurrence horaire du dernier jour de la fenêtre demandée ; nouveau helper `endOfDayIfDateOnly()` normalise en `YYYY-MM-DD 23:59:59`, appliqué en tête de `getByCalendarId`, `getByEventId`, `getByEventIds` ; `start_date` inchangé (déjà inclusif) ; bascule de génération à la volée `> 2099-12-31` préservée ; bornes déjà horodatées non affectées
- **`private/tests/test_calendars.php`** — section 9bis (4 tests) : occurrence horaire dernier jour incluse (calendrier + événement récurrent), borne horodatée inchangée, bascule 2099 non altérée
- Suite complète : 1332/1332 tests verts (aucune régression)

---

### CORS pour la SPA cmem-web + compte de test OTP à code fixe (dev) — directive `20260707_064207_cmem_web_vers_cmem2_API`

- **`index.php`** — CORS : écho de l'origin exact quand `Origin` figure dans `ALLOWED_ORIGINS` (+ `Vary: Origin`), fallback `*` sinon (compat clients existants) ; préflight `OPTIONS` répond désormais `204` (au lieu de 200) sans authentification ; bloc CORS dupliqué retiré (il écrasait `Allow-Methods`/`Allow-Headers` sans PATCH ni X-API-Key)
- **`environment.php`** — défaut `ALLOWED_METHODS` inclut `PATCH` ; nouvelles constantes `OTP_TEST_ACCOUNT_EMAIL` / `OTP_TEST_ACCOUNT_CODE` (vides par défaut)
- **`AuthController::sendCode()`** — compte de test E2E (dev seulement, activé par les deux vars d'env) : code OTP fixe stocké, **aucun email envoyé**, exempt du rate limit anti-brute-force ; `verify-code` émet JWT + device token normaux ; inactif en prod (vars absentes)
- **`.env` / `.env.dev.online` / `.env.dev.local`** — `ALLOWED_ORIGINS` += `https://cmem-web.journauxdebord.com`, `http://localhost:5173` ; `OTP_TEST_ACCOUNT_EMAIL=e2e@test.local`, `OTP_TEST_ACCOUNT_CODE=000000`
- **`.env.prod`** — `ALLOWED_ORIGINS` += `https://cmem-web.journauxdebord.com` seulement (pas de compte de test)
- **`.env.example`** — vars `OTP_TEST_ACCOUNT_*` documentées (commentées, dev seulement)
- **`docs/core/GUIDE.md`** — sections « CORS » et « Compte de test E2E (dev seulement) » ajoutées
- **`docs/core/API_ENDPOINTS.json`** — bloc `api.cors` (préflight 204, écho origin whitelist + Vary, fallback `*`, headers/méthodes) ; note compte de test E2E sur `/auth/send-code` ; date regénérée
- **`private/tests/test_cors_e2e_account.php`** — nouveau : 18 tests (préflight OPTIONS, écho origin, Vary, fallback `*`, origin non listé, code fixe, exemption rate limit ×7, JWT/device token, `GET /auth/me` cross-origin) ; ajouté à `run_all_tests.php` et `CLAUDE.md`
- Audit `email_verified=0` (prod) : **0 compte** concerné (`deleted_at IS NULL`) — aucune migration nécessaire en phase 8

---

### Docs — alignement des GUIDE.md sur les JSON et le code + 3 nouveaux guides (audit complet)

- **`docs/puzzle/GUIDE.md`** — réécriture v2.0.0 (était resté pré-v2.7.0) : chemins migrés vers `/v2/puzzle/*` ; routes fictives retirées (`POST /puzzle/auth/pseudonym`, `POST /puzzle/auth/verify-subscription`, `POST .../shared/{uid}/move`) ; documentation des vraies routes `pick`/`drop` (verrou exclusif, 409/423, `to_tray`), `POST /v2/puzzle/backup/claim` et `POST /puzzle/auth/link-device` (JWT) ; auth/pseudonyme/abonnement renvoient vers les modules playstore et access ; section « Routes dépréciées » ajoutée
- **`docs/core/GUIDE.md`** — section Webhooks retirée (aucune route `/webhooks/*` dans le code) ; `POST /subscription/checkout` et `POST /subscription/portal` marqués dépréciés 410 Gone (v2.7.0) avec renvoi vers `/v2/billing/*` ; table Statistiques alignée sur le code (`/stats/users/{id}` au lieu de `/stats/user/{id}`, ajout build/platform/groups/users/my-stats/cleanup-sessions) ; table `is_trial`/`trial_end` réparée (ligne vide qui cassait le tableau)
- **`docs/pomo/GUIDE.md`** — Ph1B support marqué « À venir — non implémenté » (était annoncé actif alors que la route répond 404) ; avertissements 404 explicites sur les sections Ph1B/Ph2/Ph3 (contrat prévisionnel) ; table d'erreurs corrigée (404 au lieu de 503/401)
- **`docs/ics/GUIDE.md`** — routes manquantes ajoutées : `DELETE /calendars/{id}/events/{eventId}/hard` et `GET /calendars/{id}/events/occurrences` (occurrences globales du calendrier)
- **`docs/puzzle/API_PUZZLE_ENDPOINTS.json`** — reliquat `POST /move` corrigé en `pick`/`drop` dans `client_integration.shared_polling.move_flow`
- **`docs/access/GUIDE.md`** — nouveau guide : `GET /v2/access/status` (matrice d'accès premium par plateforme, sources Stripe, filtre `platform`)
- **`docs/webdevice/GUIDE.md`** — nouveau guide : `/v2/devices/web/*` et alias `/v2/devices/windows/*` (register JWT-optionnel, pseudonyme unique par app_id partagé entre plateformes)
- **`docs/traque/GUIDE.md`** — nouveau guide : création de personnage (classes/races/stats), monstres géolocalisés (biomes OSM, scaling `X-Player-Level`), combat (start/attack/flee, contre-attaque serveur), repos, journal/achievements/bestiaire, leaderboard
- Vérifié conformes sans changement : `docs/items/GUIDE.md`, `docs/playstore/GUIDE.md`, `docs/stripe/GUIDE.md`, `docs/quiz/GUIDE.md` (export CSV clairement sous Roadmap)
- **`docs/entrypoints.md`** — nouvelle section « Guides narratifs par module » : table des 12 guides avec lien et résumé du contenu

---

### Docs — alignement des JSON d'endpoints sur le code réel (audit complet docs ↔ src)

- **`docs/core/API_ENDPOINTS.json`** — version 2.2.4 → 2.8.0, date regénérée ; section `secret-admin` retirée (le handler exige que ces routes ne soient pas documentées publiquement) ; ajout `GET/PUT /users/me/notification-preferences` (fournies par le plugin ICS, 503 si absent)
- **`docs/stripe/API_STRIPE_ENDPOINTS.json`** — `deprecated_routes` corrigé : `GET /subscription/status`, `POST /subscription/verify`, `DELETE /subscription/cancel` documentées (actives, jamais documentées auparavant) ; nouvelle section `removed_routes` : `POST /subscription/checkout` et `POST /subscription/portal` répondent 410 Gone depuis v2.7.0, `POST /stripe/webhook` répond 404
- **`docs/puzzle/API_PUZZLE_ENDPOINTS.json`** — route fictive `POST /v2/puzzle/shared/{uid}/move` remplacée par les vraies routes `POST .../pick` (verrou exclusif, 409/423) et `POST .../drop` (pose, `to_tray`, 409) ; ajout `POST /v2/puzzle/backup/claim` (récupération de sauvegarde par pseudonyme) et `POST /puzzle/auth/link-device` (liaison device ↔ compte JWT)
- **`docs/puzzle/API_PUZZLE_ADMIN_MANAGER.json`** — v1.0.5 : ajout `GET /puzzle/admin/themes/{slug}`, `POST/DELETE /puzzle/admin/themes/{slug}/images/{uid}`, section `image_delivery` (`GET /puzzle/admin/thumb/{uid}`, `GET /puzzle/admin/thumb/theme/{slug}`, `GET /puzzle/admin/image/{uid}`)
- **`docs/traque/API_TRAQUE_ENDPOINTS.json`** — ajout `POST /traque/players/me/rest` (soin 50 % ou full, cooldown 30 min/4 h) et `GET /traque/players/check-name` (disponibilité d'un nom de personnage)
- **`docs/pomo/API_POMO_ENDPOINTS_v1_0_0.json`** — v1.0.1 : routes non implémentées retirées (support, sync/*, stripe/webhook — phases 1B/2/3) ; seul `POST /pomo/engagement` existe ; en-tête et notes clarifiés, `db_tables` conservées comme schéma prévisionnel
- **`docs/webdevice/API_WEBDEVICE_ENDPOINTS.json`** — nouveau fichier : documente `/v2/devices/web/*` et `/v2/devices/windows/*` (register JWT-optionnel + pseudonym GET/POST/DELETE/check), jusqu'ici sans doc JSON
- **`docs/entrypoints.md`** — nouveau fichier : index des 12 docs JSON d'endpoints avec lien, nombre de routes et description par module

---

### Ajout — `show_question_to_player` dans les quiz (directive kestyon)

- **`docs/20260630_show_question_to_player.sql`** — migration : `ALTER TABLE quiz_quizzes ADD COLUMN show_question_to_player TINYINT(1) NOT NULL DEFAULT 1 AFTER show_leaderboard`
- **`src/quiz/Models/Quiz.php`** — propriété `$show_question_to_player` ajoutée ; `createFromData()` : colonne insérée (défaut 1) ; `updateFromData()` : champ mis à jour si présent dans le body
- **`src/quiz/Controllers/ParticipantController.php`** — `getSession()` : `show_question_to_player` ajouté dans `quiz_settings` (GET `/quiz/session/{sid}`) ; défaut `true` pour quiz existants sans la colonne
- `GET /quiz/{id}` retourne automatiquement `show_question_to_player` via `SELECT *`

---

### Ajout — `GET /files/png-from-svg` : conversion SVG→PNG à la demande (directive kestyon)

- **`src/auth_groups/Controllers/FileController.php`** — nouveau endpoint `svgToPng()` : détecte le convertisseur disponible (`rsvg-convert` > `inkscape` > `convert`) via `detectSvgConverter()`, exécute la commande via `runSvgConversion()` avec `proc_open` (tableau d'args, zéro interpolation shell) ; paramètres : `id` (requis), `width` (1–4096 px), `height` (1–4096 px), `dpi` (1–600, défaut 96), `bg` (hex sans `#`, regex validée), `scale` (0.01–10, défaut 1.0) ; réponse `image/png` avec `Cache-Control: public, max-age=86400` ; erreurs 400/404/422/500 en JSON ; contrôle d'accès identique à `download()` (grand-public sans JWT, public avec JWT, private propriétaire/admin)
- **`src/auth_groups/Controllers/FileController.php`** — `image/svg+xml` ajouté aux types MIME autorisés ; `svg` ajouté aux extensions autorisées dans `validateFile()`
- **`src/auth_groups/Routing/RouteHandlers/FileRouteHandler.php`** — middleware : `isOptionalAuth` étendu à `action === 'png-from-svg'` (JWT optionnel comme pour `GET /files/{id}`) ; route `GET /files/png-from-svg` ajoutée au match

---

### Refactor — limites d'upload par type extraites vers `.env` / `environment.php`

- **`src/auth_groups/Controllers/FileController.php`** — `$maxFileSizes` tableau hardcodé remplacé par les constantes `MAX_IMAGE_SIZE`, `MAX_DOCUMENT_SIZE`, `MAX_AUDIO_SIZE`, `MAX_VIDEO_SIZE`, `MAX_EXECUTABLE_SIZE` ; même remplacement sur la limite 200 MB inline des exécutables/archives
- **`src/auth_groups/environment.php`** — `MAX_IMAGE_SIZE` défaut 5 MB → **10 MB** ; `MAX_AUDIO_SIZE` défaut 10 MB → **20 MB** ; ajout `MAX_EXECUTABLE_SIZE` 200 MB ; suppression de `MAX_FILE_SIZE` (constante morte)
- **`src/auth_groups/Utils/FileValidator.php`** — `getMaxSizeForType()` étendu aux cinq catégories (`image`, `document`, `audio`, `video`, `default`) avec les constantes typées ; référence à `MAX_FILE_SIZE` supprimée
- **Tous les fichiers `.env`** (`.env`, `.env.example`, `private/.env`, `private/utilitaires/.env*`) — `MAX_FILE_SIZE` retiré ; `MAX_IMAGE_SIZE`, `MAX_DOCUMENT_SIZE`, `MAX_AUDIO_SIZE`, `MAX_VIDEO_SIZE`, `MAX_EXECUTABLE_SIZE` ajoutés

---

### Fix — `strip_tags(null)` dans `File.php` brisait le JSON de réponse (directive kestyon)

- **`src/auth_groups/Models/File.php`** — `strip_tags($var)` → `strip_tags($var ?? '')` sur `original_name`, `file_name` et `description` : PHP 8.1+ déprécie `strip_tags(null)`, ce qui émettait un warning HTML en préfixe du JSON et causait une `FormatException` côté Flutter

### Fix — `MAIL_FROM` → `MAIL_FROM_ADDRESS` dans `InvitationService`

- **`src/auth_groups/Services/InvitationService.php`** — `$_ENV['MAIL_FROM']` → `$_ENV['MAIL_FROM_ADDRESS']` avec fallback `no_reply@journauxdebord.com`

### Fix — biome vide pour `young_dragon` (`traque`)

- **`docs/20260626_fix_dragon_biome.sql`** — `UPDATE monsters SET biome = 'peak' WHERE asset_key = 'young_dragon' AND (biome IS NULL OR biome = '')`

### Docs — `CLAUDE.md` complet

- Liste de tests complète et triée alphabétiquement (13 fichiers ajoutés)
- Table des modules : `access`, `stripe`, `playstore`, `traque`, `webdevice`, `notifications`, `cron` ajoutés
- Chemin DB init : `docs/build_cmem2_DB.sql` → `docs/v-2-8-0/build_DB-v-2.8.0.sql`

---

## [2.8.0] — 2026-06-22

### Ajout — Tags pour `quiz_questions` (directive kestyon)

- **`docs/20260622_tags-quiz-questions.sql`** — migration : `ALTER TABLE tags MODIFY table_associate ENUM(…,'quiz_questions')` ; `CREATE TABLE quiz_question_tag_relations (quiz_question_id, tag_id, created_at, updated_at, deleted_at)` avec FK CASCADE vers `quiz_questions` et `tags`
- **`src/auth_groups/Models/Tag.php`** — `getRelationTable()` : case `quiz_questions` → `quiz_question_tag_relations` ; `getItemColumnName()` : case `quiz_questions` → `quiz_question_id` ; nouvelle méthode `findTagsByQuestionIds(array $ids): array` (batch, keyed by question_id)
- **`src/auth_groups/Controllers/TagController.php`** — `quiz_questions` ajouté aux validators `in:` de `create()`, `update()`, `getOrCreate()`, `associateOrDissociate()` et à `$validTables` de `getMostUsed()`
- **`src/auth_groups/Routing/RouteHandlers/TagRouteHandler.php`** — `quiz_questions` ajouté à la liste `handleByTableRoute()`
- **`src/quiz/Controllers/QuizController.php`** — `attachQuestionsWithChoices()` charge les tags via `findTagsByQuestionIds()` et les expose sous `tags: [{id, name, color}]` par question dans `GET /quiz/{id}`

### Ajout — Upload grand-public dossier `kestyon` + `download_url` (directive kestyon)

- **`src/auth_groups/Controllers/FileController.php`** — exception à la restriction `grand-public` : un utilisateur authentifié (non-admin) peut uploader dans le dossier `kestyon` avec `accessibility: grand-public` ; champ `download_url` ajouté à la réponse d'upload au format `{APP_URL}/files/{id}`

### Fix — `quiz_question_tag_relations` : colonne `updated_at` manquante

- **`docs/v-2-8-0/20260622_tags-quiz-questions.sql`** — `updated_at timestamp … ON UPDATE current_timestamp()` ajouté au `CREATE TABLE` (aligné sur `file_tag_relations` / `group_tag_relations`)

### Fix — auth : comparaison de date de naissance

- **`src/auth_groups/`** — correction de la comparaison de date de naissance à minuit pour éviter les décalages de fuseau horaire (4 commits)

### Ajout — Phase 2 : attaques spéciales et jets de sauvegarde (`traque`)

- **`docs/20260616_traque_special_attack.sql`** — migration : `ALTER TABLE monsters ADD COLUMN special_attack ENUM('none','poison','spell')`, `save_dc TINYINT UNSIGNED`, `save_stat ENUM('con','sag')` ; seeds Naga (poison DC 12 CON), Ratman (poison DC 10 CON), Liche (spell DC 14 SAG)
- **`src/traque/Routing/TraqueRouteHandler.php`** — `GET /traque/monsters/nearby` expose `special_attack`, `save_dc`, `save_stat` sur chaque monstre ; défaut `'none' / 0 / 'con'` si colonnes absentes (rétrocompat)
- **`docs/traque/API_TRAQUE_ENDPOINTS.json`** — exemple `response_200` de `/traque/monsters/nearby` complété avec les 3 nouveaux champs
- **`private/tests/test_traque.php`** — section 3.4 : vérif présence et validité de `special_attack` / `save_dc` / `save_stat` sur chaque monstre retourné ; assertions spécifiques Naga/Ratman/Liche

### Ajout — Phase 2.1 : détection biome OSM pour monstres (`traque`)

- **`src/traque/Services/OverpassService.php`** (nouveau) — `detect(lat, lng)` : interroge l'API Overpass dans un rayon de 100 m, applique les priorités OSM (`landuse=forest/cemetery/industrial`, `natural=wood/peak/cliff/water`, `waterway=river`, `amenity=place_of_worship`) et retourne l'un des 7 biomes Flutter (`forest|peak|water|cemetery|worship|industrial|urban`). Échec réseau → `urban` (défaut)
- **`src/traque/Models/Monster.php`** — `respawn()` appelle `OverpassService::detect()` et met à jour `biome` en DB ; `biomeMultiplier` : `'mountain'` renommé `'peak'` (×1,2) pour aligner sur l'enum Flutter
- **`docs/20260615_traque_biome_osm.sql`** — migration : `ALTER TABLE monsters MODIFY biome ENUM('forest','peak','water','cemetery','worship','industrial','urban')` ; `UPDATE` `mountain` → `peak` (ordre UPDATE avant ALTER pour éviter troncation MySQL)
- **`docs/traque/API_TRAQUE_ENDPOINTS.json`** — note biome ajoutée sur `GET /traque/monsters/nearby` : valeurs et source OSM documentées
- **`private/tests/test_traque.php`** — section 3.4 : vérification que chaque biome retourné appartient à l'enum Flutter (régression `mountain` détectée et corrigée)

### Ajout — Phase 1.4 : repos hors combat + régénération passive (`traque`)

- **`src/traque/Models/Player.php`** — `rest(playerId, type)` : repos actif (50 % HP manquants, cooldown 30 min) ou complet (100 % HP, cooldown 4 h) ; `applyPassiveRegen(playerId)` : 1 HP / 5 min depuis `last_combat_at` (calcul SQL timezone-safe) ; `updateLastCombatAt(playerId)`
- **`src/traque/Routing/TraqueRouteHandler.php`** — route `POST /traque/players/me/rest?type=active|full` ; `playerMe()` applique la régén passive avant retour ; `formatPlayer()` expose `rest_available_at` (ISO 8601 UTC, nullable)
- **`src/traque/Services/CombatService.php`** — `last_combat_at` mis à jour après victoire (`attack`) et fuite réussie (`flee`)
- **`docs/20260612_traque_rest.sql`** — migration `ALTER TABLE traque_players ADD COLUMN rest_available_at DATETIME NULL, ADD COLUMN last_combat_at DATETIME NULL`

### Ajout — `character_name` unique dans `traque`

- **`src/traque/Models/Player.php`** — méthode `isCharacterNameTaken(string $name): bool`
- **`src/traque/Routing/TraqueRouteHandler.php`** — `playerCreate()` retourne 422 `character_name_taken` si nom pris ; nouvelle route `GET /traque/players/check-name?name=X` → `{ "available": true/false }`
- **`docs/20260607_traque_character_name_unique.sql`** — migration `ALTER TABLE traque_players ADD CONSTRAINT uq_traque_players_character_name UNIQUE (character_name)` (appliquée sur dev)

### Fix — leaderboard `traque` : `character_name` au lieu du courriel

- **`src/traque/Models/Player.php`** — `getLeaderboard` : `display_name` utilise désormais `tp.character_name` dans les 3 requêtes (`class`, `biome`, `global`) ; JOIN `users` retiré des requêtes `biome` et `global` où il était inutile

### Ajout — `character_name` dans le module `traque`

- **`src/traque/Models/Player.php`** — colonne `character_name` ajoutée dans `INSERT` de `create()`
- **`src/traque/Routing/TraqueRouteHandler.php`** — validation `character_name` (requis, max 50 chars, 422 `character_name_required`) dans `playerCreate()` ; retourné dans `formatPlayer()`
- **`docs/20260607_traque_character_name.sql`** — migration `ALTER TABLE traque_players ADD character_name VARCHAR(50) NOT NULL DEFAULT ''`
- **`docs/traque/API_TRAQUE_ENDPOINTS.json`** — `character_name` ajouté dans requête et réponse de `POST /traque/players/create` et `GET /traque/players/me`

### Ajout — Module `traque` (gamification géolocalisée)

Nouveau plugin `src/traque/` : monstres, joueurs, sessions de combat et achievements.

- **`src/traque/TraquePlugin.php`** — entrypoint plugin ; enregistre les routes via `TraqueRouteHandler`
- **`src/traque/Routing/TraqueRouteHandler.php`** — définition des routes du module
- **`src/traque/Models/Monster.php`** — modèle monstre (positions géographiques)
- **`src/traque/Models/Player.php`** — modèle joueur
- **`src/traque/Models/CombatSession.php`** — sessions de combat
- **`src/traque/Services/CombatService.php`** — logique de résolution des combats
- **`src/traque/Services/AchievementService.php`** — gestion des achievements joueur
- **`docs/20260605_traque_init.sql`** — migration SQL initiale (tables `traque_*`)
- **`composer.json`** — ajout dépendance `mjaschen/phpgeo ^4.1` (calculs géodésiques) + namespace `Traque\`

### Fix — Validation GDPR âge ≥ 16 à la création d'utilisateur

- **`src/auth_groups/Controllers/UserManagerController.php`** — validation du champ `birthdate` (format `YYYY-MM-DD`) lors de `createUser` ; retourne HTTP 422 + `age_restriction` si âge < 16 ; mappe `birthdate` → `date_of_birth` si ce dernier est absent

### Docs — Plan refonte v3.0.0 — section OpenAPI 3.2.0

- **`docs/PLAN_refonte-v3.0.0.md`** — section 3.10 mise à jour : cible OAS 3.2.0, validation via Spectral, exposition `GET /v3/openapi.yaml`, webhooks Stripe documentés sous `webhooks:` top-level, suppression `nullable` (migré vers array de types JSON Schema 2020-12)

---

## [2.7.0] — 2026-05-29

### Refactor — Consolidation Stripe Phase 4 : suppression code legacy auth_groups

Webhook prod migré vers `/v2/billing/webhook` (Stripe Dashboard). Fichiers legacy désormais orphelins supprimés.

- **`src/auth_groups/Controllers/StripeController.php`** — supprimé
- **`src/auth_groups/Routing/RouteHandlers/StripeRouteHandler.php`** — supprimé
- **`src/auth_groups/Services/StripeService.php`** — supprimé
- **`src/auth_groups/Routing/Router.php`** — import `StripeRouteHandler` retiré, entrée `'stripe'` retirée du map de routes (route `/stripe/webhook` → 404)

---

### Refactor — Phase 5 v2.7.0 : destruction code mort + migration backup + nouveaux crons

#### Suppression fichiers legacy

- **`src/puzzle/Controllers/AuthController.php`** — supprimé ; routes `/puzzle/auth/*` (register-device, verify-subscription, subscription-status, pseudonym, check-pseudonym) retournent désormais 410
- **`src/puzzle/Models/PuzzleDevice.php`** — supprimé ; table `puzzle_devices` abandonnée
- **`src/puzzle/Services/GooglePlayService.php`** — supprimé ; dupliqué de `src/playstore/Services/GooglePlayService.php`
- **`src/cron/expire_subscriptions.php`** — supprimé ; remplacé par `expire_playstore.php` + `expire_stripe.php`

#### Migration backup → android_devices / web_devices

- **`docs/20260529_backup_json_devices.sql`** — migration SQL : ajout `backup_json MEDIUMTEXT NULL` et `backup_saved_at DATETIME NULL` sur `android_devices` et `web_devices`
- **`src/playstore/Models/AndroidDevice.php`** — méthodes `setUserId`, `saveBackup`, `findLatestWithBackupByUser` ajoutées
- **`src/webdevice/Models/WebDevice.php`** — mêmes méthodes ajoutées
- **`src/puzzle/Controllers/SyncController.php`** — réécrit sans `PuzzleDevice` ; `saveBackup`/`getBackup` via `_device_type` ; `claimBackup` via `AppUserSettings::findUserByPseudonym` → device le plus récent avec backup

#### Routage + link-device

- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — bloc `/puzzle/auth/*` réduit à `link-device` uniquement (autres : 410) ; `handleLinkDevice` inline sans `PuzzleDevice`

#### Maintenance + backup

- **`src/puzzle/Services/MaintenanceService.php`** — `deleteExpiredDevices` et `deleteInactiveDevices` ciblent `android_devices` + `web_devices` (plus `puzzle_devices`)
- **`src/cron/backup/backup_puzzle.php`** — 9 → 11 tables : `puzzle_devices` retiré, `android_devices` + `web_devices` + `app_user_settings` ajoutés
- **`src/cron/backup/backup_core.php`** — 23 → 25 tables : `subscriptions` retiré, `playstore_subscriptions` + `stripe_subscriptions` + `stripe_processed_events` ajoutés

#### Nouveaux crons

- **`src/cron/expire_playstore.php`** — expire `playstore_subscriptions` actifs dont `expires_at < NOW()`
- **`src/cron/expire_stripe.php`** — expire `stripe_subscriptions` actifs/trialing/past_due dont `expires_at < NOW()` (fallback webhook Stripe)

---

### Fix — Play Store upgrade/downgrade : gestion `linked_purchase_token`

- **`src/playstore/Models/PlaystoreSubscription.php`** — nouvelle méthode `expireByToken(purchaseToken, appId)` : expire la ligne active identifiée par token (retourne bool)
- **`src/playstore/Services/PlaystoreSubscriptionService.php`** — `verify()` accepte paramètre optionnel `$linkedPurchaseToken` ; si présent et token Google valide, expire l'ancien token avant l'upsert du nouveau ; si absent en base, log warning et continue sans erreur
- **`src/playstore/Controllers/SubscriptionController.php`** — extrait `linked_purchase_token` du body et le transmet au service
- **`private/tests/test_subscriptions.php`** — test 3.6 : payload avec `linked_purchase_token` fictif accepté, Google rejette le nouveau token → 422 attendu

Note : critère "linked non trouvé → warning" non testable automatiquement (requiert token Google Play réel). Couvert par log `WARNING linked_purchase_token not found in DB`.

---

### 2026-05-28

### Refactor — Dépréciation routes legacy `/subscription/checkout` et `/subscription/portal`

- **`src/auth_groups/Controllers/SubscriptionController.php`** — `checkout()` et `portal()` retournent désormais HTTP 410 avec message de redirection vers `POST /v2/billing/checkout` et `POST /v2/billing/portal` ; import `StripeService` retiré (plus utilisé dans ce contrôleur)
- **`src/auth_groups/Services/StripeService.php`** — `success_url` et `cancel_url` Stripe Checkout dynamiques via `$appId` (était hardcodé sur `puzzle`) : `https://journauxdebord.com/{app_id}/subscription/success` et `/cancel`

### Docs — Stripe endpoints v1.1.0

- **`docs/stripe/API_STRIPE_ENDPOINTS.json`** — v1.0.0 → v1.1.0 ; détail `checkout.session.completed` (status=trialing, is_trial=1) ; `customer.subscription.updated` inclut `is_trial`, `trial_end`, `plan` ; `invoice.payment_succeeded` passe `is_trial=0` ; réponse `/v2/subscriptions/stripe/status` enrichie : champs `is_trial`, `trial_end`, `provider` ; table `status_values` ; note URL retour portail ; table d'événements idempotente renommée `stripe_processed_events`
- **`docs/stripe/GUIDE.md`** — mise à jour URLs success/cancel/return, section trial, idempotence, prérequis webhook prod
- **`docs/PLAN_refonte-device-subscription-v2.7.0.md`** — note blocage suppression `StripeController`/`StripeRouteHandler`/`StripeService` legacy (webhook prod pointe encore sur `/stripe/webhook`) ; référence `docs/PLAN_consolidation-stripe.md` Phase 3

---

### 2026-05-24

### Refactor — Abonnements Play Store : `device_uuid` remplace `user_id`

Android étant entièrement anonyme (pas d'email, pas de JWT), les abonnements Play Store sont
maintenant liés à `device_uuid` plutôt qu'à `user_id`. Le `device_uuid` sert également de
`obfuscatedExternalAccountId` côté Google Play, ce qui permet la restauration d'abonnement
sur un nouvel appareil.

#### Migration SQL

- **`docs/20260524_playstore_subscriptions_device_uuid.sql`** — migration appliquée :
  suppression `user_id` + FK, ajout `device_uuid VARCHAR(64)`,
  nouvelle clé unique `(device_uuid, app_id)`, index `purchase_token`

#### Modèle

- **`src/playstore/Models/PlaystoreSubscription.php`** — propriété `user_id` → `device_uuid` ;
  `upsertSubscription(string $deviceUuid, ...)` ; `findActive(string $deviceUuid, string $appId)` ;
  `markCancelled` et `expireStale` acceptent `string $deviceUuid`

#### Services

- **`src/playstore/Services/GooglePlayService.php`** — `obfuscatedExternalAccountId` retourné
  comme `string $deviceUuid` (plus de cast `int`)
- **`src/playstore/Services/PlaystoreSubscriptionService.php`** — `verify()` accepte
  `string $callerDeviceUuid` ; restauration cross-device via `$result['device_uuid'] ?? $callerDeviceUuid`

#### Contrôleurs et routage

- **`src/playstore/Controllers/SubscriptionController.php`** — tous les endpoints acceptent
  `array $device` (au lieu de `array $user`) et utilisent `$device['device_uuid']`
- **`src/playstore/Routing/PlaystoreRouteHandler.php`** — `/v2/subscriptions/playstore/*`
  authentifié via `X-Device-Token` (plus de JWT) ; validation par `AndroidDevice::findByValidToken()`

#### Module Access

- **`src/access/Services/AccessService.php`** — suppression du lookup Play Store (impossible
  sans `user_id`) ; `GET /v2/access/status` (JWT) couvre désormais Stripe uniquement ;
  Android consulte son statut via `GET /v2/subscriptions/playstore/status` (device_token)

#### Tests

- **`private/tests/test_new_base.php`** — ajout `callApiWithDeviceToken()` et
  `callTestWithDeviceToken()` (envoie `X-Device-Token` au lieu de JWT)
- **`private/tests/test_subscriptions.php`** — réécriture complète ; teste les nouveaux
  endpoints plugin (playstore + stripe) au lieu des anciens `/subscription/*` supprimés
- **`private/tests/test_playstore.php`** — sections 4-6 utilisent désormais
  `callTestWithDeviceToken($deviceToken, ...)` pour les routes Play Store
- **`private/tests/test_access.php`** — section 5 : enregistrement device + `callTestWithDeviceToken`
  pour le setup Play Store ; section 5.0 corrigée (accepte 422 local)

---

### 2026-05-22

### Feat — Enregistrement device anonyme + routage v2/puzzle

- **`src/auth_groups/Routing/RouteHandlers/V2RouteHandler.php`** — câblage `PuzzleRouteHandler` pour les routes `/v2/puzzle/*` (manquait dans le router v2)
- **`src/playstore/Routing/PlaystoreRouteHandler.php`** — JWT désormais optionnel pour `POST /v2/devices/android/register` et `POST /v2/devices/web/register` (anonyme si absent) ; autres routes android gardent JWT obligatoire ; section `/v2/devices/web/*` ajoutée
- **`src/playstore/Controllers/DeviceController.php`** — `register()` accepte `?array $user` (nullable) ; `AppUserSettings::get()` ignoré si `user_id` null
- **`src/playstore/Models/AndroidDevice.php`** — `upsertDevice()` accepte `?int $userId` ; ON DUPLICATE KEY UPDATE utilise `COALESCE(VALUES(user_id), user_id)` pour préserver le `user_id` existant ; ajout `findByValidToken()` et `touchLastSeen()`

### Feat — Mode simulation email (`EMAIL_SIMULATION`)

- **`src/auth_groups/environment.php`** — constante `EMAIL_SIMULATION` (défaut `false`)
- **`src/auth_groups/Services/EmailService.php`** — `$simulationMode` actif si `isDevMode && EMAIL_SIMULATION` ; log "simulation" distinctement de "development" ; `testSMTPConnection()` et `canSendEmails()` honorent le mode simulation
- **`.env.example`** — variable `EMAIL_SIMULATION=false` documentée

---

### 2026-05-21

### Fix — Endpoints thumb/image accessibles avec device_token anonyme Android

- **`composer.json`** — ajout namespace `WebDevice\\` au PSR-4 ; sans cela, `new WebDevice()` levait une `Error` non catchée (HTTP 200 avec body d'erreur PHP) pour tout device_token inconnu d'`android_devices`
- **`src/puzzle/Models/PuzzleImage.php`** — `formatImage()` génère désormais `/v2/puzzle/thumb/{uid}` et `/v2/puzzle/image/{uid}` (était `/puzzle/thumb/`, non-v2)
- **`src/puzzle/Controllers/ImageDeliveryController.php`** — `serveThumb()` et `serveImage()` acceptent maintenant un paramètre `$device` (transmis par le router pour usage futur)
- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — passe `$device` aux appels `serveThumb()` et `serveImage()`
- **`private/tests/test_playstore.php`** — section 1b : tests device anonyme (register sans JWT, carousel, thumb, image, token invalide) ; test 1.1 mis à jour (attendu 200 au lieu de 401)

**Déploiement requis :** `composer dump-autoload` sur le serveur après push.

---

### 2026-05-19 Phase 6

### Docs — Nouveaux modules v2.7.0

- **`docs/playstore/GUIDE.md`** — guide complet : register-device, pseudonyme, vérification/statut/annulation Play Store
- **`docs/playstore/API_PLAYSTORE_ENDPOINTS.json`** — référence JSON tous les endpoints `/v2/devices/android/*` et `/v2/subscriptions/playstore/*`
- **`docs/stripe/GUIDE.md`** — guide complet : checkout, portail, webhook, statut/annulation Stripe
- **`docs/stripe/API_STRIPE_ENDPOINTS.json`** — référence JSON tous les endpoints `/v2/billing/*` et `/v2/subscriptions/stripe/*`
- **`docs/access/API_ACCESS_ENDPOINTS.json`** — référence JSON `GET /v2/access/status` avec matrice d'accès et exemples

### Docs — Mise à jour docs existants

- **`docs/puzzle/API_PUZZLE_ENDPOINTS.json`** — v1.2.0 → v2.0.0 : routes `/puzzle/*` → `/v2/puzzle/*`, suppression section `auth` (register-device, verify-subscription, pseudonym — désormais dans module playstore), mise à jour `client_integration` (référence `/v2/devices/android/register` et `/v2/access/status`)
- **`docs/core/API_ENDPOINTS.json`** — suppression section `subscription` complète (`/subscription/status`, `/subscription/verify`, `/subscription/checkout`, `/subscription/portal`, `/subscription/cancel`); retrait champ `subscriptions` de la réponse `POST /auth/login` et `POST /auth/verify-code`

### BREAKING CHANGE — Champ `subscriptions` retiré de POST /auth/login

Le champ `subscriptions` n'est plus retourné dans la réponse de `POST /auth/login` ni de
`POST /auth/verify-code`. **Aucun client local connu ne lit ce champ** (audit Phase 0 confirmé).
Pour connaître l'état premium, utiliser `GET /v2/access/status?app_id={app_id}`.

### Directives inter-projets

- **`directives_inter_projet/20260519_120000_cmem2_API_vers_puzzle__migration-v2.7.0-android.md`** — directive Puzzle Android : migration device, Play Store, accès unifié, routes `/v2/puzzle/*`
- **`directives_inter_projet/20260519_120100_cmem2_API_vers_puzzle__migration-v2.7.0-web-windows.md`** — directive Puzzle Web/Windows : migration Stripe, accès unifié, routes `/v2/puzzle/*`, retrait champ `subscriptions` du login

---

### 2026-05-20

### Tests — OTP dev sans injection DB directe (21.6)

- **`OtpService::generateAndStore()`** — paramètre optionnel `?string $forceCode = null` : si fourni, utilisé à la place du code aléatoire
- **`AuthController::sendCode()`** — en `APP_ENV=development`, passe `TMP_CODE` (défini dans `.env.dev.*`) à `generateAndStore()` pour rendre le code OTP prévisible dans les tests
- **`environment.php`** — `define('TMP_CODE', $_ENV['TMP_CODE'] ?? '')` ; valeur `654321` dans `.env.dev.local` et `.env.dev.online` uniquement
- **`test_users.php` 21.6** — remplace l'injection PDO directe (`injectOtpCode`) par un appel HTTP `POST /auth/send-code` suivi de `POST /auth/verify-code` avec `654321` ; SKIP propre si env non-dev

---

### 2026-05-19 23:00

### v2 API — Modules Playstore, Stripe, Access (feat — b88cbfa)

- **`src/playstore/`** — nouveau module : enregistrement device Android (`POST /v2/devices/android/register`), gestion pseudonyme par `(user_id, app_id)` (`GET|POST|DELETE /v2/devices/android/pseudonym`, `GET .../check/{pseudo}`), vérification/statut/annulation abonnement Google Play (`/v2/subscriptions/playstore/*`)
- **`src/stripe/`** — nouveau module : checkout Stripe (`POST /v2/billing/checkout`), portail client (`POST /v2/billing/portal`), webhook signé (`POST /v2/billing/webhook`), statut/annulation abonnement Stripe (`/v2/subscriptions/stripe/*`)
- **`src/access/`** — nouveau module : endpoint unifié statut accès multi-plateforme (`GET /v2/access/status?app_id=&platform=`)
- **`src/auth_groups/Routing/RouteHandlers/V2RouteHandler.php`** — dispatch centralisé `/v2/*`
- **`src/auth_groups/Routing/Router.php`** — enregistrement route v2

### Auth — Retrait subscriptions des réponses auth/user

- **`AuthController`** — suppression de `SubscriptionService::getAllStatuses` dans la réponse login; l'état d'abonnement est désormais fourni par `/v2/access/status`
- **`UserListController`** — idem pour `GET /users/{id}`; champ `subscriptions` retiré

### Maintenance — Retrait expireSubscriptions

- **`MaintenanceService`** — suppression méthode `expireSubscriptions` et de son appel dans `run()`; l'expiration est gérée côté modules playstore/stripe

### Playstore — Fix pseudonyme : vérification disponibilité pré-écriture

- **`DeviceController::setPseudonym()`** — ajout check `AppUserSettings::isAvailable()` avant `set()` → HTTP 409 si pseudonyme déjà pris par un autre utilisateur
- **`AppUserSettings::set()`** — remplacement `INSERT ON DUPLICATE KEY UPDATE` par UPDATE + INSERT séparé (nécessaire pour que `rowCount()` détecte les conflits réels)

### Fix — Upload fichiers exécutables/archives

- **`File::getFileCategory()`** — correction : retournait `'default'` (valeur hors enum) pour les types `application/zip`, `application/x-dosexec`, etc. → retourne désormais `'executable'`; élimine `SQLSTATE[01000]: Data truncated for column 'media_type'`

### Fix — VTODO : types entiers priority et percent_complete

- **`CalendarTodo::decode()`** — cast `(int)` ajouté pour `priority` et `percent_complete`; PDO retournait ces valeurs en string, causant des échecs de comparaison stricte (`=== 1`, `=== 100`) dans les tests

### Environnement

- **`environment.php`** — guard `!defined('TMP_ASSETS_DIR')` pour éviter redéfinition lors du chargement multi-contexte
- **`.env.example`** — commentaire ajouté : `BASE_PATH` vide si API à la racine du vhost
- **`.env`** — nettoyage variables mortes, structure multi-environnement documentée (7a7ea07)

### SQL — Migration 20260514_device_subscription_refonte.sql

- `TRUNCATE` remplacé par `DELETE` sur `puzzle_shared_events/pieces/shared` (contrainte FK empêchait TRUNCATE)
- **`build_DB-v-2.6.5.sql`** — suppression `DEFINER=\`root\`@\`localhost\`` des vues (portabilité multi-serveur)

---

## [2.6.5] — 2026-05-14

### Déploiement — Traçabilité version déployée

- **`private/deploy.ps1`** (étape 4/4) — injecte `APP_COMMIT` (hash git court) et `APP_DEPLOYED_AT` (timestamp ISO) dans le `.env` distant à chaque déploiement
- **`.env.example`** — nouvelles variables `APP_COMMIT` et `APP_DEPLOYED_AT` documentées

### Puzzle — Sync statut abonnement Google Play (fix annulation PlayStore)

- **`GET /puzzle/auth/subscription-status`** (device_token) — nouvel endpoint; interroge l'API Google Play Developer et retourne `is_premium` + `stale`; met à jour `subscriptions` et `puzzle_devices` en base; fail-safe : état DB conservé si Google Play inaccessible (`stale: true`); résout le bug où l'app restait en mode abonnement après annulation PlayStore
- **`AuthController::getSubscriptionStatus()`** — handler du nouvel endpoint
- **`AuthController::verifySubscription()`** — appelle désormais `PuzzleDevice::updateSubscription()` après activation; stocke `purchase_token`, `product_id` et `premium_expires_at` dans `puzzle_devices` (prérequis pour le lookup dans `requireDeviceToken` et `subscription-status`)
- **`docs/puzzle/API_PUZZLE_ENDPOINTS.json`** — v1.1.0 → v1.2.0; nouveau endpoint documenté; `client_notes` de `verify-subscription` mis à jour

### Puzzle — Sync statut Google Play sur GET /subscription/status

- **`SubscriptionController::getStatus()`** — re-vérifie l'état d'un abonnement `google_play` auprès de l'API Google Play Developer à chaque appel `GET /subscription/status?app_id=puzzle`; met à jour `is_premium` et `expires_at` en base de données; fail-safe : valeur DB conservée si Google Play est inaccessible
- **`SubscriptionController::syncGooglePlayStatus()`** — méthode privée encapsulant la logique de sync (appel `GooglePlayService::validateSubscription`, mise à jour via `Subscription::renewByPurchaseToken`, logging)
- **`purchase_token` et `product_id`** jamais exposés dans la réponse de l'endpoint

### Maintenance — Rapport courriel conditionnel

- **`MaintenanceReport::send()`** — courriel envoyé uniquement si des erreurs sont détectées; en l'absence d'erreur, seul le log fichier est écrit
- **`CRON_maintenance.md`** — documentation mise à jour pour refléter le nouveau comportement

---

## [2.6.0] — 2026-05-10

### Puzzle — Fix premium Windows/Web (link-device)

- **`POST /puzzle/auth/link-device`** — nouvel endpoint JWT : lie un `device_token` Puzzle au `user_id` cmem2 de l'utilisateur connecté; résout le bug premium Windows/Web (root cause : `puzzle_devices.user_id` jamais rempli → subscription Stripe jamais trouvée)
- **`PuzzleDevice::setUserId(int $id, int $userId)`** — nouvelle méthode
- **`AuthController::linkDevice(array $user)`** — nouveau handler
- **`PuzzleRouteHandler::requireAnyJwt()`** — nouvelle méthode JWT sans vérification de rôle
- **Tests** — Section 5 dans `test_puzzle_admin.php` (5 assertions : 401/422/404/200)

### Composer — nettoyage

- Retiré `"version"` du `composer.json` racine (champ déconseillé pour un projet root, causait résolution incorrecte des sous-dépendances sabre/\*)
- `composer update` : sabre/uri 3.1.0, sabre/xml 4.1.0, doctrine/collections 2.6.0 restaurés

### Documentation — état 2026-05-10

- `docs/PLAN_state_20260510.md` — plan consolidé unique (remplace les 5 plans fragmentés)
- `docs/ROOTCAUSE_premium-windows-android.md` — analyse root cause premium Windows/Web
- `docs/PLAN_auth-subscription-googleplay.md` — diagnostic auth flows
- `docs/PLAN_subscription-hardening.md` — hardening Phases A/B/C

### Logs — nettoyage des traces d'initialisation

- **Logs d'init supprimés** — retiré les `safeLog('info', "Plugin X initialisé")` dans `PluginManager`, `CalendarPlugin`, `ItemsPlugin`, `PomoPlugin`, `PuzzlePlugin`, `QuizPlugin`; retiré `LogService::info('Cron notifications email terminé')` dans `send_email_notifications.php`

### Puzzle — Google Play : durcissement configuration

- **`puzzle_config.php`** — `PUZZLE_GOOGLE_PLAY_PACKAGE` hardcodé à `com.journauxdebord.puzzle` (plus de surcharge .env); `PUZZLE_GOOGLE_SERVICE_ACCOUNT_JSON` résout un chemin relatif depuis la racine du projet
- **`GooglePlayService`** — appels `LogService::error()` sur les échecs réseau OAuth et API (étaient silencieux)
- **`.env.example`** — variable `PUZZLE_GOOGLE_SERVICE_ACCOUNT_JSON` documentée avec instructions de stockage hors web root
- **`.gitignore`** — `src/puzzle/google-service-account.json` ignoré

### CLAUDE.md — gouvernance

- Ajout sections : Cross-Project Directives & Plans, Personal Data & Memory, Git & Release Discipline, Windows / File Editing, Changelog Workflow
- `docs/PLAN_simplification-subscriptions.md` — conditions de complétion Phase 1 cochées (121/121 tests, 110/110 tests)

### Stripe webhook — signature verification + idempotency

- **Idempotency** — `stripe_processed_events` table (new migration `docs/20260508_stripe_idempotency.sql`); duplicate `event.id` returns `{"received":true,"skipped":true}` without re-processing
- **`StripeService::isEventProcessed()` / `markEventProcessed()`** — `INSERT IGNORE` deduplication via primary key on `event_id`
- **`handleSubscriptionUpdated` upsert** — now upserts when `user_id` + `app_id` available in metadata, instead of UPDATE-only (fixes new subscriptions delivered via webhook without prior checkout row)
- **Tests** — `private/tests/test_stripe_webhooks.php` (13 assertions, 0 failures): covers AC1–AC8 (signature validation, idempotency, subscription.updated upsert, subscription.deleted cancel)

### Puzzle — Simplification abonnements Phase 1

- **`subscriptions` source unique de vérité** — `POST /puzzle/auth/verify-subscription` écrit dans
  `subscriptions` via `SubscriptionService::activatePremium()` au lieu de `PuzzleDevice::updateSubscription()`
- **Upgrade/downgrade Google Play** — `linked_purchase_token` reçu de Google expire l'ancien
  abonnement via `Subscription::expireByPurchaseToken()` avant activation du nouveau
- **Device anonyme** — `PuzzleRouteHandler::requireDeviceToken()` consulte `subscriptions`
  par `purchase_token` pour les appareils sans `user_id` (en plus du lookup existant par `user_id`)
- **`GooglePlayService::validateSubscription()`** — retourne `linked_purchase_token`
  (`linkedPurchaseToken` de l'API Google)
- **`Subscription::findActiveByPurchaseToken(string $purchaseToken, string $appId): ?array`** — nouvelle méthode
- **`Subscription::expireByPurchaseToken(string $purchaseToken): void`** — nouvelle méthode
- **`SubscriptionService::activatePremium(?int $userId, ...)`** — accepte `null` pour les devices anonymes
- **Migration SQL** — `docs/20260505_subscriptions_purchase_token_unique.sql` :
  contrainte `uq_purchase_token_app (purchase_token, app_id)` +
  `INSERT IGNORE` des devices Google Play existants vers `subscriptions`
- **Documentation** — `docs/puzzle/API_PUZZLE_ENDPOINTS.json` v1.1.0, `docs/puzzle/GUIDE.md` v1.1.0,
  `docs/puzzle/API_PUZZLE_ADMIN_MANAGER.json` v1.0.4, `docs/core/API_ENDPOINTS.json`,
  `docs/core/GUIDE.md` mis à jour

### Cron — backup uploads

- **`src/cron/backup_uploads.php`** — remplacé `PharData` (indisponible sur certains serveurs) par `exec('tar ...')` pour la création d'archives

### Tests — infrastructure

- **`test_auth_otp.php`** — cleanup Z.1 migré de API key hardcodée (invalide) vers login JWT admin; ajout Z.0 (login admin pour cleanup)
- **`private/tests/check_google_play_config.php`** — nouveau script diagnostic standalone : vérifie SA JSON, clé RSA, échange OAuth2 avant tests sandbox

### ICS — configuration

- **`src/ics/config/.env.ics`** — `ICS_BASE_URL` commentée (valeur localhost
  désactivée; l'URL de base principale est utilisée par défaut)
- PLAN files déplacés dans `docs/v-2-5-0/` (ancrage v2.5.0)
- `docs/v-2-5-0/PR_BODY.md` — checklist de déploiement complétée (composer,
  migration SQL, endpoint `/health`)

---

## [2.5.0] — 2026-05-02

### Portail de facturation Stripe

#### Nouvel endpoint

- **`POST /subscription/portal`** — crée une session Stripe Billing Portal pour un utilisateur
  ayant un `stripe_customer` en base pour l'`app_id` fourni; retourne `{ portal_url }`
- JWT obligatoire; `401` si absent, `404 NO_SUBSCRIPTION` si aucun customer Stripe trouvé,
  `500 STRIPE_ERROR` en cas d'erreur Stripe

#### Modèle `Subscription`

- **`findStripeCustomerByUserAndApp(userId, appId)`** — nouvelle méthode ciblant
  le couple `(user_id, app_id)` avec `stripe_customer IS NOT NULL`
- **`upsert()`** — fix : `stripe_customer = COALESCE(VALUES(stripe_customer), stripe_customer)` —
  la valeur existante est préservée si l'appelant (ex. `POST /subscription/verify`) ne fournit
  pas de customer Stripe, évitant un écrasement silencieux

#### Service `StripeService`

- **`createPortalSession(customerId, appId)`** — appel HTTP natif vers
  `/v1/billing_portal/sessions`; retourne `{ portal_url }`

#### Tests `test_subscriptions.php`

- **Section 14** — `POST /subscription/portal` : 401 (sans JWT), 422 (sans `app_id`),
  404 `NO_SUBSCRIPTION`, 200 avec `portal_url` valide

#### Documentation

- **`docs/core/API_ENDPOINTS.json`** — ajout `POST /subscription/portal`,
  `POST /subscription/checkout` (manquant), champs `is_trial`/`trial_end` dans
  la réponse `/subscription/status`
- **`docs/core/GUIDE.md`** — idem + sections exemples pour `checkout` et `portal`

---

### Fichiers — niveau d'accessibilité `grand-public` (sans JWT)

#### Migration DB

- **`docs/v-2-4-1/20260430_files_accessibility.sql`** — ENUM étendu à `('public','private','grand-public')`; correction du commentaire (défaut `private`, non `public`)

#### Modèle `File`

- Whitelist `['public','private','grand-public']` appliquée dans `create()`, `update()` et `updateAccessibility()`

#### Contrôleur `FileController`

- **`upload(int $userId, string $role)`** — nouveau paramètre `$role`; valeur `grand-public` réservée aux administrateurs (retourne 403 sinon)
- **`download()`** — logique à trois branches : `grand-public` → accès libre sans JWT; `public` → JWT requis; `private` → propriétaire ou administrateur
- **`getFileInfo()`** — même logique à trois branches que `download()`
- **`updateAccessibility()`** — valeur `grand-public` réservée aux administrateurs (retourne 403 sinon)
- Messages d'erreur mis à jour : `valeurs acceptées : public, private, grand-public`

#### Routage `FileRouteHandler`

- **`getMiddlewares()`** surchargée — JWT optionnel pour `GET /files/{id}` et `GET /files/{id}/info` : si le token est absent ou invalide, un utilisateur `guest` (`user_id=null, role='guest'`) est injecté; toutes les autres routes conservent l'auth obligatoire
- Appel `upload()` mis à jour : passe `$user['role']` en second argument

#### Tests `test_files.php`

- **E0** — upload `grand-public` par non-admin → 403
- **E1–E6** — upload admin, download sans JWT → 200, `/info` sans JWT → 200, PATCH `private`, vérification re-lock
- **D6** — PATCH `grand-public` par propriétaire non-admin → 403
- **D7** — PATCH `grand-public` par admin → 200

#### Documentation

- **`docs/core/GUIDE.md`** — tableau d'accessibilité mis à jour avec colonne JWT et ligne `grand-public`; note sur l'absence d'en-tête `Authorization` pour les routes concernées
- **`docs/core/API_ENDPOINTS.json`** — ENUM mis à jour (`public|private|grand-public`) dans tous les payloads; notes d'accessibilité enrichies pour `GET /files/{id}` et `GET /files/{id}/info`

---

## [2.4.1] — 2026-04-30

### Fichiers — champ `accessibility` (public / private)

#### Migration DB

- **`docs/20260430_files_accessibility.sql`** — `ALTER TABLE files ADD COLUMN accessibility ENUM('public','private') NOT NULL DEFAULT 'private' AFTER uploaded_by`

#### Modèle `File`

- Nouvelle propriété `$accessibility`
- **`create()`** — insère la colonne `accessibility`; validation en whitelist avant `bindParam`
- **`update()`** — persiste `accessibility` avec `original_name` et `description`
- **`getByUserId()`** — sélectionne désormais `accessibility` dans la liste `SELECT`
- **`updateAccessibility($fileId, $accessibility)`** — nouvelle méthode dédiée `UPDATE … SET accessibility = :accessibility`

#### Contrôleur `FileController`

- **`upload()`** — accepte le champ FormData `accessibility` (`private` par défaut); retourne 422 si valeur invalide; inclut `accessibility` dans la réponse 201
- **`download()`** — applique la règle d'accès : `public` → tout utilisateur JWT valide; `private` → propriétaire ou administrateur uniquement (retourne 403 sinon)
- **`getFileInfo()`** — même règle d'accessibilité que le téléchargement
- **`updateAccessibility(int $fileId, int $userId, string $role)`** — nouveau handler `PATCH /files/{id}/accessibility`; vérifie propriétaire ou admin; retourne `{file_id, accessibility}`

#### Routage `FileRouteHandler`

- Nouvelle entrée `PATCH /files/{id}/accessibility` → `controller->updateAccessibility()`

#### Documentation

- **`docs/core/API_ENDPOINTS.json`** — champ `accessibility` ajouté aux payloads POST /files, GET /files/{id}/info, GET /files/user/{user_id}; nouvelle entrée PATCH /files/{id}/accessibility avec codes HTTP 200/401/403/404/422
- **`docs/core/GUIDE.md`** — PATCH /files/{id}/accessibility ajouté au tableau des routes; sections explicatives sur `accessibility` et la règle d'accès

---

### 2026-04-27 11:00

### Stripe — chargement des constantes depuis `.env`

- **`src/auth_groups/environment.php`** — bloc `STRIPE_*` ajouté : `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_PUZZLE_MONTHLY`, `STRIPE_PRICE_PUZZLE_YEARLY` définis avec `if (!defined(...))` depuis `$_ENV`; valeur par défaut `APP_VERSION` corrigée de `2.0.0` à `2.4.0`
- **`.env.example`** — nouvelle section commentée `STRIPE — Paiements et abonnements (v2.4.0+)` avec instructions de configuration ; `APP_VERSION` mis à jour à `2.4.0`

### Public — version dynamique et chemins uploads/logs

- **`src/auth_groups/Routing/RouteHandlers/PublicRouteHandler.php`** — version hardcodée `2.0.0` remplacée par `defined('APP_VERSION') ? APP_VERSION : '2.4.0'` dans `/info`, `/help` et `/health`; chemins uploads/logs corrigés via `dirname(__DIR__, 4)` (résolvait un faux négatif sur le health check en production)

---

## [2.4.0] — 2026-04-27

### Abonnements — Stripe, essai, champs étendus (auth_groups)

#### Migration DB

- **`docs/20260426_subscriptions_trial.sql`** — nouvelles colonnes : `device_token`, `stripe_customer`, `is_premium`, `show_ads`, `is_trial`, `trial_end` ; `user_id` rendu nullable ; contraintes `UNIQUE` hybrides `uq_user_app` / `uq_device_app` en remplacement de `uq_user_app_provider`

#### Modèle `Subscription`

- **`upsert()`** — intègre les 6 nouveaux champs ; `ON DUPLICATE KEY UPDATE` sur `uq_user_app`
- **`updateByStripeSubId()`** — mise à jour ciblée par `stripe_sub_id` (whitelist de colonnes)
- **`findStripeCustomerByUserId()`** — retrouve le `stripe_customer_id` d'un user existant
- **`markExpired()`** — positionne aussi `is_premium=0`, `show_ads=1`, `is_trial=0`

#### Service `SubscriptionService`

- **`activatePremium()`** — fusionne les valeurs par défaut `is_premium=1 / show_ads=0 / is_trial=0 / trial_end=null` avec les données de l'appelant
- **`getStatus()` / `getAllStatuses()`** — retournent désormais `is_trial` et `trial_end`

#### Contrôleur `SubscriptionController`

- **`verify()`** — transmet `is_trial` et `trial_end` du body vers `activatePremium()`
- **`checkout()`** — nouvel endpoint `POST /subscription/checkout` : requiert JWT, valide `app_id` et `plan` (monthly|yearly → 422), délègue à `StripeService::createCheckoutSession()`, retourne `{checkout_url, session_id}`

#### Nouveau — `StripeService`

- **`createCheckoutSession()`** — crée une Stripe Checkout Session (HTTP brut, sans SDK) ; `client_reference_id = user_id`
- **`getOrCreateCustomer()`** — recherche le `stripe_customer_id` en base ou le crée via l'API Stripe
- **`verifyWebhookSignature()`** — HMAC-SHA256 sur format `t=timestamp,v1=hash` ; rejet si signature absente, invalide ou timestamp > 300 s
- Handlers : `handleCheckoutCompleted`, `handleSubscriptionUpdated`, `handlePaymentSucceeded`, `handlePaymentFailed`, `handleSubscriptionDeleted`

#### Nouveau — `StripeController` + `StripeRouteHandler`

- **`POST /stripe/webhook`** — lit `php://input` + `HTTP_STRIPE_SIGNATURE`, vérifie la signature, dispatche les événements Stripe
- Pas de JWT requis ; route enregistrée dans `Router`

#### Variables `.env` requises

```
STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET
STRIPE_PRICE_PUZZLE_MONTHLY, STRIPE_PRICE_PUZZLE_YEARLY
```

---

### Auth — Option A : auto-register silencieux dans `send-code`

- **`AuthController::sendCode()`** — si l'email est inconnu, le compte est créé silencieusement avant l'envoi du code OTP (`email_verified=1`, `password_hash` = bcrypt d'un token aléatoire 32 octets pour respecter la contrainte `NOT NULL`) ; les comptes supprimés reçoivent une réponse générique sans recréation

---

### Google Play — Migration vers API subscriptionsv2

- **`GooglePlayService`** — migré de `subscriptions/{productId}/tokens/{token}` vers `subscriptionsv2/tokens/{token}` (v3)
  - `subscriptionState` → `is_premium` : `ACTIVE / IN_GRACE_PERIOD / CANCELED` = 1, `EXPIRED / ON_HOLD` = 0
  - `lineItems[0].expiryTime` (RFC 3339) remplace `expiryTimeMillis`
  - Détection essai via `lineItems[0].offerDetails.offerTags` contenant `"free-trial"`
  - `externalAccountIdentifiers.obfuscatedExternalAccountId` → `user_id`
  - Retourne : `{is_premium, show_ads, is_trial, trial_end, product_id, purchase_token, expires_at, user_id}`

---

### Cron — Maintenance centralisée

- **`src/Core/Maintenance/MaintenanceTaskInterface.php`** — interface `run(\PDO): array` avec rapport structuré
- **`src/Core/Maintenance/MaintenanceOrchestrator.php`** — exécute les `MaintenanceTaskInterface` de chaque module, agrège les rapports
- **`src/Core/Maintenance/MaintenanceReport.php`** — formatage du rapport (console + email)
- **`src/auth_groups/Services/MaintenanceService.php`** — purge : notifications, stats, invitations groupe/plan, `login_attempts`, `otp_codes`, `jwt_blacklist`, device tokens, vérifications email, reset mot de passe, sessions, abonnements expirés
- **`src/ics/Services/MaintenanceService.php`** — purge des données ICS périmées
- **`src/items/Services/MaintenanceService.php`** — purge des items soft-deleted anciens
- **`src/pomo/Services/MaintenanceService.php`** — purge des engagements Pomo anciens
- **`src/puzzle/Services/MaintenanceService.php`** — purge des parties puzzle expirées, tokens révoqués
- **`src/quiz/Services/MaintenanceService.php`** — purge des sessions quiz terminées anciennes
- **`src/cron/maintenance.php`** — script CRON unique, lock file (exécution simultanée bloquée), mode `--dry-run`, crontab recommandée `0 3 * * *`

---

### Cron — Correctif sauvegarde

- **`src/cron/backup/backup_uploads.php`** — suppression de l'archive `.tar.gz` existante avant conversion `PharData::compress` (évite l'erreur "phar exists and must be unlinked prior to conversion") ; nettoyage des fichiers partiels `.tar` / `.tar.gz` dans le bloc `catch`

---

### Convention — Migrations SQL entre versions

- **`CLAUDE.md`** (global + projet) — règle documentée : les migrations en attente se placent dans `docs/` (`YYYYMMDD_description.sql`) ; les `build_DB-v-x-x-x.sql` des versions fixées ne sont jamais modifiés ; la prochaine version intègre les migrations dans son `build_DB`

---

### Tests

- **`private/tests/test_users.php`** — section 21 : `POST /auth/send-code` Option A (email inconnu → 200 + compte créé, 2e appel → 200, email existant → 200, format invalide → 400, injection OTP + verify-code)
- **`private/tests/test_subscriptions.php`** — `callStripeWebhook()` helper ; assertions `is_trial` / `trial_end` dans sections 3, 5, 6, 7 ; section 5b (activation essai) ; section 12 (`POST /subscription/checkout` — 401/422/200) ; section 13 (`POST /stripe/webhook` — signatures absente/invalide/expirée → 400)

---

## [2.3.1] — 2026-04-23

### Module Files — sous-dossiers, exécutables et archives (auth_groups)

#### Nouveaux endpoints

- **`GET /files?folder=<slug>`** — liste les fichiers d'un sous-dossier `uploads/<folder>/` ; réservé aux ADMINISTRATEURS ; retourne tableau vide si le dossier n'a aucun fichier

#### Modifications

- **`POST /files`** — paramètre FormData `folder` optionnel : dépose le fichier dans `uploads/<folder>/` si fourni (slug `a-z 0-9 - _`, max 80 car.) ; défaut `uploads/files/`
- **`FileController`** — support des exécutables et archives (`exe`, `msi`, `zip`, `7z`) ; taille max 200 MB ; types MIME : `application/x-msdownload`, `application/x-msi`, `application/zip`, `application/x-zip-compressed`, `application/x-7z-compressed`, `application/octet-stream`
- **`FileController`** — fix chemin `$filePath` dans download (`GET /files/{id}`) et delete (`DELETE /files/{id}`) : `__DIR__ . '/../../..'` au lieu de `__DIR__ . '/../..'`
- **`File::getByFolder()`** — nouvelle méthode : liste les fichiers par pattern `file_path LIKE '/uploads/<folder>/%'`
- **`File::getFileCategory()`** — retourne `'executable'` pour les MIME archives/exécutables
- **`docs/core/API_ENDPOINTS.json`** — `GET /files` et `POST /files` mis à jour
- **`docs/core/GUIDE.md`** — section Files reécrite (tableau types MIME/tailles, doc `folder`, doc `GET /files?folder`)

#### Migration DB

```sql
ALTER TABLE files MODIFY COLUMN media_type
  ENUM('text','audio','video','image','gpx','summary','event','todo','document','executable')
  DEFAULT NULL;
```

---

### Plugin Quiz — GET /quiz/session/{id} accessible après fin de session

- **`QuizRouteHandler::requireParticipantToken()`** — ajout du paramètre `$allowEnded` (défaut `false`) ; le check `status === 'ended'` est sauté quand `true`
- **`QuizRouteHandler`** — `GET /quiz/session/{id}` passe `$allowEnded = true` ; les autres routes participant (`/answer`, `/leaderboard`) conservent le comportement 403 sur session terminée
- **`test_quiz.php`** — test `3.14b` : vérifie que `GET /quiz/session/{sid}` retourne 200 avec `status: ended`, `current_question: null`, `session_id` entier et `quiz_settings` complet
- **`docs/quiz/API_QUIZ_ENDPOINTS_v1_0_0.json`** — description et réponses de l'endpoint mises à jour ; `quiz_settings` ajouté à la réponse 200 ; `403` ne mentionne plus « session terminée » pour cet endpoint ; `error_handling.403_joueur` mis à jour
- **`docs/quiz/GUIDE.md`** — section `GET /quiz/session/{id}` : note d'accessibilité après `ended`, exemple de réponse avec `quiz_settings`, `current_question: null` documenté pour `ended` ; tableau des erreurs mis à jour

---

### Correctif — répertoire d'upload des fichiers

- **`FileController`** — corrigé le chemin `$uploadDir` : `__DIR__ . '/../../uploads/files/'` remplacé par `'/../../../uploads/files/'` ; les fichiers téléversés via `POST /files` sont désormais sauvegardés dans `uploads/files/` à la racine du projet et non dans `src/uploads/files/`

---

### Plugin Items — endpoints publics sans JWT

#### Nouveaux endpoints

- **`GET /items/publics`** — liste tous les items `access=public` non supprimés sans JWT ; filtres `category`, `category_match`, `limit`, `offset` ; même format de réponse que `GET /items`

#### Changements antérieurs (même session)

- **`GET /items/{id}`** — accessible sans JWT si l'item a `access=public` ; `private` et `share` retournent 403 sans JWT valide

#### Code modifié

- **`Item::findPublic()`** — nouvelle méthode : `WHERE access='public' AND deleted_at IS NULL` + filtres catégories/pagination
- **`ItemController::listPublic()`** — nouvel endpoint sans paramètre `$user`
- **`ItemRouteHandler`** — route `GET /items/publics` ajoutée (avant le bloc catégories) ; auth optionnelle (`requiresAuth = false`) ; `requireAuth()` interne pour les routes protégées
- **`ItemController::show()`** — signature `?array $user`
- **`ItemAccessService::canRead()`** — signature `?array $user` ; `public` court-circuite sans inspecter le user

#### Documentation

- **`docs/items/GUIDE.md`** — section « Endpoint public sans JWT » avec tableau d'exemples d'usage
- **`docs/items/API_ITEMS_ENDPOINTS.json`** — `GET /items/publics` ajouté ; `GET /items/{id}` : `auth_required: false`

---

## [2.3.0] — 2026-04-15

### Nouveau plugin — Items Manager

#### Base de données

- **`docs/items/migrations/001_items_base.sql`** — deux nouvelles tables :
  - `items` — item générique avec `owner_user_id`, `access` (private/public/share), `categories` (JSON), `json_item` (LONGTEXT), soft-delete `deleted_at`
  - `item_user_access` — liste de partage par item : `user_id`, `can_update` (0=lecture, 1=écriture) ; cascade DELETE sur l'item parent

#### Plugin `src/items/`

- **`ItemsPlugin`** — entry point ; enregistre le route handler `items` dans le `PluginManager`
- **`Item`** (Model) — `createItem`, `findItemById`, `findAccessibleByUser` (filtres access/owner/categories OR/AND/pagination), `updateItem`, `softDeleteItem`, `findDistinctCategories`, `decodeRow`
- **`ItemUserAccess`** (Model) — `findByItem`, `findByItemAndUser`, `upsert` (ON DUPLICATE KEY), `deleteRelation`
- **`ItemAccessService`** — `canRead`, `canUpdate`, `canDelete`, `canManageShares` ; règles centralisées private/public/share × owner/admin/invité
- **`ItemController`** — `list`, `create`, `show`, `update`, `delete`, `listCategories`, `byCategory`
- **`ItemShareController`** — `changeAccess`, `listShares`, `addShare`, `updateShare`, `removeShare`
- **`ItemRouteHandler`** — dispatch URI ; priorité `categories` avant `{id}` numérique pour éviter toute collision

#### Endpoints

| Méthode | Route | Description |
| - | - | - |
| GET | `/items` | Liste (filtres : owner, access, category OR/AND, limit, offset) |
| POST | `/items` | Créer un item |
| GET | `/items/categories` | Catégories distinctes accessibles, triées |
| GET | `/items/categories/{name}` | Items d'une catégorie |
| GET | `/items/{id}` | Lire un item |
| PUT | `/items/{id}` | Mettre à jour categories / json_item |
| DELETE | `/items/{id}` | Soft-delete (owner/admin) |
| PUT | `/items/{id}/access` | Changer private/public/share (owner/admin) |
| GET | `/items/{id}/shares` | Lister les invités |
| POST | `/items/{id}/shares` | Ajouter un invité |
| PUT | `/items/{id}/shares/{user_id}` | Modifier can_update d'un invité |
| DELETE | `/items/{id}/shares/{user_id}` | Retirer un invité |

#### Tests

- **`private/tests_mine/test_items.php`** — 84 assertions couvrant sécurité, CRUD, partages, catégories, filtres OR/AND, pagination, contrôle d'accès complet ; ajouté à `run_all_tests.php`

#### Documentation

- **`docs/items/GUIDE.md`** — guide client complet
- **`docs/items/API_ITEMS_ENDPOINTS.json`** — référence JSON des endpoints

---

## [2.3.0 2026-04-14 11h]

### Sécurité — Refresh token rotatif, détection replay attack, sessions globales (auth_groups)

#### Migration DB

- **`docs/core/migrations/20260413_device_token_family.sql`** — migration non destructive :
  - `device_tokens` : ajout colonne `family_id VARCHAR(36)` (UUID partagé par tous les tokens d'une même chaîne de rotation) ; index `idx_device_family` pour révocation rapide

#### Service `DeviceTokenService`

- **`generate()`** — nouveau paramètre `$familyId` : conserve le `family_id` existant lors d'une rotation, en crée un nouveau pour le premier token ; validation UUID du `device_id` (rejet si format invalide)
- **`validate()`** — refactorisé : requête sans filtre `revoked_at` pour détecter les replay attacks ; si un token révoqué est présenté à nouveau → log `CRITICAL` + appel `revokeFamily()` ; distinction token expiré vs révoqué vs introuvable dans les logs
- **`revokeFamily(string $familyId)`** — nouveau : révoque en bloc tous les tokens d'une famille (réponse à un replay attack détecté)
- **`isValidDeviceId()`** / **`generateUuid()`** — helpers privés ajoutés

#### Service `JwtService`

- **`validate()`** — vérification de l'algorithme déclaré dans le header JWT avant contrôle de la signature (défense en profondeur contre l'attaque `alg:none`) ; logs enrichis avec contexte IP/route via `getRequestContext()`

#### Middleware `JwtAuthMiddleware`

- Log `warning` émis dès la détection d'un token absent (IP, méthode, route) — renforce la traçabilité des tentatives d'accès non autorisées
- **`getClientIp()`** — nouveau helper : résout l'IP cliente avec support `X-Forwarded-For`

#### Contrôleur `AuthController`

- **`refreshToken()`** — rate limiting par `device_id` avant validation (429 `RATE_LIMIT_EXCEEDED` si quota dépassé) ; transmission du `family_id` lors de la rotation ; `RateLimitService::clear()` après refresh réussi
- **`listSessions(int $userId)`** — nouvel endpoint `GET /auth/sessions` : retourne la vue unifiée des sessions JWT actives et des appareils de confiance (`sessions`, `sessions_count`, `devices`, `devices_count`)
- **`revokeAllSessions()`** — nouvel endpoint `DELETE /auth/sessions` : blackliste le JWT courant, termine toutes les sessions JWT actives, révoque tous les device tokens — déconnexion globale tous appareils

#### Routeur `AuthRouteHandler`

- `GET /auth/sessions` → `listSessions()`
- `DELETE /auth/sessions` → `revokeAllSessions()` (transmet `jti` et `exp` du JWT courant)

#### `PublicRouteHandler`

- `GET /auth/sessions` et `DELETE /auth/sessions` déclarés dans la liste publique des endpoints disponibles

#### Correctif `UserManagerController`

- `$pdo` déplacé avant la condition `if ($freePlan)` (évite une variable non définie si le plan est absent)

#### Documentation

- **`docs/core/API_ENDPOINTS.json`** — `POST /auth/refresh` : ajout champ `rotation`, `rate_limiting`, erreur 429 ; nouveaux blocs `GET /auth/sessions` et `DELETE /auth/sessions`
- **`docs/core/GUIDE.md`** — description du refresh rotatif avec `family_id` et replay attack ; documentation des endpoints `/auth/sessions`

---

## [2.3.0 2026-04-13 17h]

### Refonte — SharedPuzzle v2 (plugin Puzzle)

#### Migration DB

- **`docs/puzzle/migrations/002_puzzle_pieces_state.sql`** — migration non destructive :
  - `puzzle_shared.status` : ajout valeur `'complete'` à l'enum
  - `puzzle_shared_pieces` : ajout colonnes `state ENUM('tray','floating','locked','held') DEFAULT 'tray'`, `held_by_id INT UNSIGNED NULL`, `prev_state ENUM('tray','floating') DEFAULT 'tray'`, `held_at DATETIME NULL`, `by_id INT UNSIGNED NULL` ; `x`/`y` rendus `NULL`-ables ; `rotation` migré de `TINYINT` à `SMALLINT UNSIGNED` (évite overflow avec valeurs legacy 90/180/270°) ; suppression colonne `locked`
  - `puzzle_shared_events` : mêmes ajouts (`state`, `held_by_id`, `by_id`) ; `x`/`y` `NULL`-ables ; `rotation` → `SMALLINT UNSIGNED` ; suppression colonne `locked`

#### Modèle `SharedPuzzle`

- **`activeGameExists(int $creatorId, int $partnerId)`** — vérifie si une partie active existe déjà entre deux devices (dans les deux sens de la relation)
- **`insertPieces(int $sharedId, int $pieceCount)`** — signature revue : insère `$pieceCount` lignes avec `state = 'tray'` (au lieu d'accepter un tableau de positions)
- **`getPieces()`** — retourne uniquement les pièces dont `state ≠ 'tray'` ; ajout champs `state`, `held_by`, `by` ; `x`/`y` nullable
- **`pickPiece()`** — transition `tray|floating → held` ; vérifie `locked` (→ `LOCKED`) et `held` par autre joueur (→ `HELD_BY_OTHER`) ; sauvegarde `prev_state`, `held_by_id`, `held_at`
- **`dropPiece()`** — transition `held → tray|floating|locked` ; logique snap côté serveur (tolérance `PUZZLE_SNAP_TOLERANCE`, grille carrée `sqrt(piece_count)`) ; recalcul `completion` ; retour état final
- **`movePiece()`** — supprimé (remplacé par `pick` + `drop`)
- **`insertEvent()`** — signature revue : accepte `state`, `x?`, `y?` au lieu de `locked` ; dérive `held_by_id` / `by_id` automatiquement selon l'état
- **`getPartnerEvents()`** — retourne désormais tous les événements (les deux joueurs, pour réconciliation client) ; format mis à jour : `state`, `held_by`, `by`, `x`/`y` nullable
- **`expireHeldPieces()`** — TTL opportuniste : expire les pièces `held` depuis plus de `$ttlSeconds`, les remet à `prev_state`, insère un événement TTL
- **`releaseHeldPieces()`** — relâche toutes les pièces tenues par un device (utilisé au `leave`)
- **`listActiveForDevice()`** — renommage `partner_pseudonym` → `partner_pseudo` ; ajout `creator_pseudo`, `status`, `is_creator`
- **`createFromData()`** — `seed` rendu optionnel (`?? null`)

#### Contrôleur `SharedController`

- **`createShared()`** — lit `partner_pseudo` (était `partner_pseudonym`) ; vérifie `activeGameExists()` → 409 `ALREADY_IN_GAME` ; réponse enrichie : `uid`, `creator_pseudo`, `partner_pseudo`, `is_creator`, `status`
- **`pick()`** — nouvel endpoint : `POST /puzzle/shared/{uid}/pick` — 200/422/409/423
- **`drop()`** — nouvel endpoint : `POST /puzzle/shared/{uid}/drop` — 200/422/409
- **`move()`** — supprimé
- **`getEvents()`** — appel opportuniste `expireHeldPieces()` avant le poll
- **`leave()`** — appelle `releaseHeldPieces()` avant `archive()`
- **`deleteShared()`** — retourne `204` (corps vide) au lieu de `200`

#### Routeur

- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — `POST /pick` et `POST /drop` ajoutés ; `POST /move` retiré

#### Configuration

- **`src/puzzle/config/puzzle_config.php`** — ajout `PUZZLE_SNAP_TOLERANCE` (défaut `0.15`) et `PUZZLE_HELD_TTL_SECONDS` (défaut `30`)

#### Tests

- **`private/tests_mine/test_puzzle_share.php`** — suite entièrement reécrite : **110/110** — sections 0–12 couvrant création (validation, `ALREADY_IN_GAME`, champs v2), liste (`games`, `partner_pseudo`, `creator_pseudo`, `status`), state (pièces tray filtrées), pick/drop (held/floating/locked/snap/423/409), events (format `state`, TTL), leave, DELETE 204

---

## [2.3.0 2026-04-12 22h]

### Correctif — POST /puzzle/backup/claim (plugin Puzzle)

- **`src/puzzle/Controllers/SyncController.php`** — ajout `claimBackup()` : retrouve le device propriétaire par pseudonyme (insensible à la casse), copie son `backup_json` sur le device courant, transfère l'ownership du pseudonyme, retourne le backup
- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — `POST /puzzle/backup/claim` dispatché vers `claimBackup()` avant le `match` ; corrige le bug où la route tombait sur `saveBackup()` (qui exigeait un champ `backup` côté client)
- **`private/tests_mine/test_pseudo.php`** — suite de tests pseudonyme : 85/85 (enregistrement device, 401, GET/check/POST/DELETE, unicité insensible à la casse, idempotence, libération et réattribution)

## [2.3.0 2026-04-12 21h]

### Nouveau — Endpoints pseudonyme complétés (plugin Puzzle)

- **`src/puzzle/Controllers/AuthController.php`** — ajout `getPseudonym()`, `checkPseudonym()`, `deletePseudonym()` ; validation centralisée `isValidPseudonym()` (3–20 chars, regex Unicode, pas d'espaces) ; `setPseudonym()` migré vers recherche insensible à la casse
- **`src/puzzle/Models/PuzzleDevice.php`** — ajout `findByPseudonymCI()` (recherche `LOWER()` pour unicité insensible à la casse) ; ajout `clearPseudonym()` (met `pseudonym = NULL`)
- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — branchement des routes `GET /puzzle/auth/pseudonym`, `GET /puzzle/auth/check-pseudonym/{pseudonym}`, `DELETE /puzzle/auth/pseudonym`

## [2.2.5] — 2026-04-11

### Maintenance

- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — `requirePremium()` : bypass debug via constante `PUZZLE_DEBUG_PREMIUM` (désactivé en production)
- **`src/puzzle/config/puzzle_config.php`** — ajout constante `PUZZLE_DEBUG_PREMIUM` lue depuis `$_ENV`
- **`src/puzzle/Controllers/ThemeController.php`** — suppression import mort `LogService` et ligne de log commentée

### Nouveau — Système de backup modulaire

- **`src/cron/backup/run_all.php`** — orchestrateur : exécute tous les scripts de backup dans l'ordre
- **`src/cron/backup/_bootstrap.php`** — initialisation partagée (connexion DB, config, helpers)
- **`src/cron/backup/_export.php`** — utilitaire export SQL/JSON partagé par tous les modules
- **`src/cron/backup/backup_core.php`** — backup module auth_groups (users, groups, tokens…)
- **`src/cron/backup/backup_puzzle.php`** — backup module Puzzle (devices, images, thèmes, shared)
- **`src/cron/backup/backup_ics.php`** — backup module ICS (calendriers, événements)
- **`src/cron/backup/backup_pomo.php`** — backup module Pomodoro / Journal
- **`src/cron/backup/backup_quiz.php`** — backup module Quiz
- **`src/cron/backup/backup_uploads.php`** — archivage des fichiers uploadés
- **`src/cron/backup/cleanup_backups.php`** — nettoyage des backups expirés
- **`src/cron/backup/cleanup_logs.php`** — nettoyage des logs expirés
- Suppression des anciens scripts monolithiques : `src/backup_data.php`, `src/backup_to_json.php`, `src/restore_data.php`

### Documentation

- **`docs/cron/PLAN_backup_system.md`** — plan complet du système de backup : stratégie, modules, planification CRON, rétention
- **`docs/v 2.2.5/2.2.5_CLIENT.md`** — guide migration client v2.2.4 → v2.2.5
- **`docs/v 2.2.5/2.2.5_PRODUCTION.md`** — checklist déploiement production v2.2.5

---

## [2.2.4] — 2026-04-10

### Maintenance

- **`docs/build_cmem2_DB.sql`** — renommé en **`docs/v 2.2.4/build_DB-v-2.2.4.sql`** pour respecter la convention de nommage `CLAUDE.md`
- **`docs/pour claude.md`** — supprimé ; contenu migré dans `~/.claude/CLAUDE.md` (instructions globales Claude Code)

---

## [2.2.4] — 2026-04-09

### Correctif

- **`src/auth_groups/Controllers/SubscriptionController.php`** — `getStatus()` : lecture du query param `app_id` via `$_GET` au lieu de `$request['query']` (non peuplé par `Router::parseRequest()`)

### Tests

- **`private/tests_mine/test_subscriptions.php`** — suite complète 79/79 : auth 401, `GET /subscription/status` (all + par app), `POST /subscription/verify` (validations 400 + activation monthly/yearly), `DELETE /subscription/cancel`, vérification `subscriptions{}` dans `/auth/login` et `/users/me`

### Nouveau — Gestion des abonnements Premium (par application)

#### Base de données

- **`docs/core/migrations/20260409_subscriptions.sql`** — nouvelle table `subscriptions` avec colonne `app_id` ; contrainte `UNIQUE (user_id, app_id, provider)` ; index sur `expires_at` + `status` ; `users` non modifiée

#### Modèles

- **`src/auth_groups/Models/Subscription.php`** — `upsert()` (INSERT … ON DUPLICATE KEY UPDATE), `findActive()`, `findAllActive()`, `findExpired()`, `markExpired()`, `cancel()`, `setStripeSubId()`

#### Services

- **`src/auth_groups/Services/SubscriptionService.php`** — `activatePremium()`, `deactivatePremium()`, `getStatus()`, `getAllStatuses()`, `checkAndExpireSubscriptions()` (CRON)

#### Contrôleurs

- **`src/auth_groups/Controllers/SubscriptionController.php`** — `getStatus()`, `verify()`, `cancel()`

#### Routing

- **`src/auth_groups/Routing/RouteHandlers/SubscriptionRouteHandler.php`** — routes `/subscription/status`, `/subscription/verify`, `/subscription/cancel` (JWT requis)
- **`src/auth_groups/Routing/Router.php`** — enregistrement de la route `subscription`

#### Intégration

- **`src/auth_groups/Controllers/AuthController.php`** — `issueToken()` : ajout de `subscriptions{}` dans la réponse `/auth/login`
- **`src/auth_groups/Controllers/UserListController.php`** — ajout de `subscriptions{}` dans la réponse `GET /users/me`

#### CRON

- **`src/cron/expire_subscriptions.php`** — expiration automatique des abonnements dépassés + notification email ; à planifier à 03:00 (`0 3 * * *`)

#### Documentation

- **`docs/core/pub_web_windows.md`** — réécriture complète : modèle économique, guides Web/Windows, plan d'implantation en 5 phases

---

### Documentation

- **`docs/core/pub_web_windows.md`** — réécriture complète : modèle économique (gratuit avec publicité / Premium mensuel ou annuel), guides d'installation Web et Windows, flux utilisateur, plan d'implantation dans l'API CMEM2
  - Modèle Premium **par application** : statut stocké dans une table `subscriptions` avec colonne `app_id` (pas de modification de la table `users`)
  - Plan d'implantation en 5 phases : migration SQL, `SubscriptionService`, endpoints `/subscription/*`, intégration dans `/auth/login` et `/users/me`, CRON d'expiration
  - Providers supportés : Stripe (Web/Windows), Google Play, Apple App Store, Microsoft Store

---

## [2.2.3] — 2026-04-06

### Nouveau plugin — Puzzle (Phases 1–4)

Plugin puzzle sans compte : carrousel d'images, remplacement quotidien, thèmes premium, sauvegarde en ligne et casse-têtes partagés en temps réel. Authentification par token d'appareil opaque, abonnement Google Play. Endpoint prefix `/puzzle`.

#### Infrastructure

- **`src/puzzle/plugin.json`** — déclaration du plugin (namespace `Puzzle`, main_class `Puzzle\PuzzlePlugin`, 9 tables, migrations)
- **`src/puzzle/autoloader.php`** — chargeur PSR-4 pour le namespace `Puzzle\`
- **`composer.json`** — ajout `"Puzzle\\": "src/puzzle/"` dans l'autoload PSR-4
- **`src/puzzle/PuzzlePlugin.php`** — hérite `AbstractPlugin`, enregistre `puzzle` → `PuzzleRouteHandler`
- **`uploads/puzzle/.htaccess`** — `Deny from all` : images servies uniquement via PHP

#### Routing

- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — handler unique `/puzzle/*`, `requiresAuth=false`,
  auth via `requireDeviceToken()` (Bearer 64-char hex) et `requirePremium()` (is_premium + premium_expires_at)

#### Modèles

- **`src/puzzle/Models/PuzzleDevice.php`** — upsert appareil, `findByValidToken()`, upgrade abonnement, sauvegarde blob, `touchLastSeen()`, `setLastReplacedAt()`
- **`src/puzzle/Models/PuzzleImage.php`** — carrousel (30 images), remplacement aléatoire, images par thème, chemins thumb/full, traductions i18n COALESCE fr/en/es
- **`src/puzzle/Models/PuzzleTheme.php`** — thèmes actifs avec image_count, chemin thumbnail
- **`src/puzzle/Models/SharedPuzzle.php`** — création, état pièces, `movePiece()` transactionnel + recalcul completion, événements polling, purge auto

#### Services

- **`src/puzzle/Services/DeviceTokenService.php`** — `generateToken()` = `bin2hex(random_bytes(32))`, `expiresAt()` = NOW + 365 j
- **`src/puzzle/Services/GooglePlayService.php`** — OAuth2 service-account JWT → `androidpublisher.googleapis.com` ; vérifie `expiryTimeMillis`
- **`src/puzzle/Services/SharedPuzzleService.php`** — `generateSeed()`, UUID v4, `generatePiecesFromSeed()` (LCG reproductible)

#### Controllers

- **`src/puzzle/Controllers/AuthController.php`** — `registerDevice` (public), `verifySubscription` (Google Play), `setPseudonym` (unicité 409)
- **`src/puzzle/Controllers/CarouselController.php`** — `getCarousel`, `replaceOne` (limite 1/jour, 429 ALREADY_REPLACED_TODAY), `replaceAll` (premium)
- **`src/puzzle/Controllers/ThemeController.php`** — `getThemes`, `getThemeImages` — Accept-Language → fr/en/es
- **`src/puzzle/Controllers/ImageDeliveryController.php`** — `serveThumb`, `serveImage`, `serveThemeThumb` via `readfile()` — protection path traversal `realpath()`
- **`src/puzzle/Controllers/SyncController.php`** — `saveBackup` (max 512 Ko), `getBackup`
- **`src/puzzle/Controllers/SharedController.php`** — cycle de vie complet partagé : créer, lister, état, mouvement, polling, quitter, supprimer

#### Migration DB

- **`docs/puzzle/migrations/001_puzzle_base.sql`** — 9 tables : `puzzle_devices`, `puzzle_images`, `puzzle_image_translations`, `puzzle_themes`, `puzzle_theme_translations`, `puzzle_image_themes`, `puzzle_shared`, `puzzle_shared_pieces`, `puzzle_shared_events`

#### Routes créées

| Méthode | Route | Auth |
| --- | --- | --- |
| POST | `/puzzle/auth/register-device` | aucune |
| POST | `/puzzle/auth/verify-subscription` | device_token |
| POST | `/puzzle/auth/pseudonym` | device_token |
| GET | `/puzzle/carousel` | device_token |
| POST | `/puzzle/carousel/replace-one` | device_token |
| POST | `/puzzle/carousel/replace-all` | device_token + premium |
| GET | `/puzzle/themes` | device_token + premium |
| GET | `/puzzle/themes/{slug}/images` | device_token + premium |
| GET | `/puzzle/thumb/{uid}` | device_token |
| GET | `/puzzle/image/{uid}` | device_token |
| GET | `/puzzle/thumb/theme/{slug}` | device_token |
| POST | `/puzzle/backup` | device_token + premium |
| GET | `/puzzle/backup` | device_token + premium |
| POST | `/puzzle/shared` | device_token + premium |
| GET | `/puzzle/shared` | device_token + premium |
| GET | `/puzzle/shared/{shared_uid}/state` | device_token + premium |
| POST | `/puzzle/shared/{shared_uid}/move` | device_token + premium |
| GET | `/puzzle/shared/{shared_uid}/events` | device_token + premium |
| POST | `/puzzle/shared/{shared_uid}/leave` | device_token + premium |
| DELETE | `/puzzle/shared/{shared_uid}` | device_token + premium (créateur) |

### Endpoints Admin — Plugin Puzzle (puzzle_images_manager)

Interface d'administration REST destinée au SPA React **puzzle_images_manager**. Toutes les routes requièrent un JWT cmem2 avec rôle `ADMINISTRATEUR`. Upload GD : JPEG/PNG → JPEG (pleine résolution ≤ 2000 px + miniature 400 px).

#### Fichiers créés / modifiés

- **`src/puzzle/Controllers/AdminController.php`** — CRUD complet images et thèmes (list, create, update, delete, reorder, setThemeImages) avec guard 409 sur sessions actives
- **`src/puzzle/Services/AdminImageService.php`** — pipeline GD : validation MIME/taille, flatten alpha PNG, resize pleine résolution, génération miniature
- **`src/puzzle/Routing/PuzzleRouteHandler.php`** — ajout du bloc admin (`$s1 === 'admin'`), méthode `handleAdminRoute()`, méthode `requireAdminJwt()` (JWT + rôle `ADMINISTRATEUR`)
- **`.env.example`** — `ALLOWED_ORIGINS` étendu : ajout `http://localhost:5173` et `https://images_manager.journauxdebord.com`

#### Routes créées

| Méthode | Route | Auth |
| --- | --- | --- |
| GET | `/puzzle/admin/images` | JWT + ADMINISTRATEUR |
| POST | `/puzzle/admin/images` | JWT + ADMINISTRATEUR |
| PUT | `/puzzle/admin/images/reorder` | JWT + ADMINISTRATEUR |
| PUT | `/puzzle/admin/images/{uid}` | JWT + ADMINISTRATEUR |
| DELETE | `/puzzle/admin/images/{uid}` | JWT + ADMINISTRATEUR |
| GET | `/puzzle/admin/themes` | JWT + ADMINISTRATEUR |
| POST | `/puzzle/admin/themes` | JWT + ADMINISTRATEUR |
| PUT | `/puzzle/admin/themes/{slug}` | JWT + ADMINISTRATEUR |
| DELETE | `/puzzle/admin/themes/{slug}` | JWT + ADMINISTRATEUR |
| PUT | `/puzzle/admin/themes/{slug}/images` | JWT + ADMINISTRATEUR |

---

## [2.2.2] — 2026-04-05

### Nouveau plugin — Quiz Phase 0 (prérequis)

Phase 0 déjà satisfaite par les prérequis Pomo (voir [2.2.2]) :
`AbstractPlugin`, `PluginManager`, `CalendarPlugin` conformes — aucun fichier créé.

### Nouveau plugin — Quiz Phase 1 (MVP REST)

Plugin de quiz interactifs en temps réel (type Kahoot). Endpoint prefix `/quiz`.

#### Infrastructure

- **`src/quiz/plugin.json`** — déclaration du plugin (namespace `Quiz`, main_class `Quiz\QuizPlugin`, tables, migrations)
- **`src/quiz/autoloader.php`** — chargeur PSR-4 pour le namespace `Quiz\`
- **`composer.json`** — ajout `"Quiz\\": "src/quiz/"` dans l'autoload PSR-4
- **`src/quiz/QuizPlugin.php`** — hérite `AbstractPlugin`, enregistre `quiz` → `QuizRouteHandler`

#### Routing

- **`src/quiz/Routing/QuizRouteHandler.php`** — handler unique `/quiz/*`, `requiresAuth=false`,
  auth conditionnelle : JWT pour routes hôte, `participant_token` (Bearer HMAC-SHA256) pour routes participant

#### Modèles

- **`src/quiz/Models/Quiz.php`** — CRUD table `quiz_quizzes`
- **`src/quiz/Models/Question.php`** — CRUD table `quiz_questions` (auto-position)
- **`src/quiz/Models/Choice.php`** — CRUD table `quiz_choices` + `findByQuestionIds()` batch
- **`src/quiz/Models/Session.php`** — table `quiz_sessions` — `advanceQuestion()`, `end()`, `listByHost()`
- **`src/quiz/Models/Participant.php`** — table `quiz_participants` — `addScore()`, `updateRanks()`, `updateToken()`, `getLeaderboard()`
- **`src/quiz/Models/ParticipantAnswer.php`** — table `quiz_participant_answers` — contrainte unicité `(participant_id, question_id)`, agrégations résultats

#### Services & Validators

- **`src/quiz/Services/SessionService.php`** — génération `session_code` 6 chars (alphabet sans ambiguïté, `random_int`), `participant_token` HMAC-SHA256(`session_id|participant_id|device_id`, `JWT_SECRET`), scoring décroissant `floor(points * max(0, 1 - elapsed_ms / (time_limit_sec * 1000)))`
- **`src/quiz/Validators/QuizValidator.php`** — validation CRUD quiz et questions/choix
- **`src/quiz/Validators/SessionValidator.php`** — validation `join` et `answer`

#### Controllers

- **`src/quiz/Controllers/QuizController.php`** — CRUD quiz, CRUD questions/choix, historique sessions
- **`src/quiz/Controllers/SessionController.php`** — `createSession`, `nextQuestion`, `endSession`, `getResults`
- **`src/quiz/Controllers/ParticipantController.php`** — `join` (reconnexion device supportée), `getSession` (question courante sans `is_correct`), `submitAnswer` (vérif question courante + unicité), `getLeaderboard`

#### Migration DB

- **`src/quiz/migrations/001_quiz_base.sql`** — 6 tables : `quiz_quizzes`, `quiz_questions`, `quiz_choices`, `quiz_sessions`, `quiz_participants`, `quiz_participant_answers` avec FK CASCADE et index

#### Routes créées

| Méthode | Route | Auth |
| --- | --- | --- |
| POST | `/quiz/join` | `device_id` + body |
| GET | `/quiz/session/{id}` | `participant_token` |
| POST | `/quiz/session/{id}/answer` | `participant_token` |
| GET | `/quiz/session/{id}/leaderboard` | `participant_token` |
| GET | `/quiz` | JWT |
| POST | `/quiz` | JWT |
| GET | `/quiz/{id}` | JWT |
| PUT | `/quiz/{id}` | JWT |
| DELETE | `/quiz/{id}` | JWT |
| POST | `/quiz/{id}/questions` | JWT |
| PUT | `/quiz/{id}/questions/{q_id}` | JWT |
| DELETE | `/quiz/{id}/questions/{q_id}` | JWT |
| POST | `/quiz/{id}/sessions` | JWT |
| POST | `/quiz/sessions/{sid}/next` | JWT |
| POST | `/quiz/sessions/{sid}/end` | JWT |
| GET | `/quiz/sessions/{sid}/results` | JWT |
| GET | `/quiz/history` | JWT |

---

## [2.2.3] — 2026-04-03

### Plugin ICS — VTODO : support RRULE (RFC 5545 §3.8.5.4)

- **`docs/build_cmem2_DB.sql`** — colonne `recurrence_rule VARCHAR(255)` ajoutée à `calendar_todos`
- **`src/ics/Models/CalendarTodo.php`** — propriété `$recurrenceRule`, INSERT et UPDATE mapping
- **`src/ics/Controllers/TodoController.php`** — validation `optional|string|max:255` + `isValidRecurrenceRule()` dans `createTodo` et `updateTodo`
- **`src/ics/Utils/IcsGenerator.php`** — propriété `RRULE` émise dans `buildVTodo()` si présente
- **`src/ics/Utils/IcsParser.php`** — `recurrence_rule` parsé dans `normalizeVTodo()` lors de l'import ICS
- **`docs/docs_ICS/API_ICS_ENDPOINTS_v1_0_0.json`** — champ `recurrence_rule` documenté sur `POST` et `PUT /calendars/{id}/todos`

#### Migration DB

```sql
ALTER TABLE calendar_todos
  ADD COLUMN recurrence_rule VARCHAR(255) DEFAULT NULL
  COMMENT 'RRULE RFC 5545 §3.8.5.4'
  AFTER related_to;
```

---

## [2.2.2] — 2026-04-02

### Nouveau plugin — Pomo Phase 0 (prérequis système)

- **`src/Core/AbstractPlugin.php`** — classe de base pour tous les plugins
  - Centralise `safeLog()` (supprimé de `PluginManager` et `CalendarPlugin`)
  - Defaults : `deactivate(): void {}`, `getDependencies(): array { return []; }`
  - Hook `runMigrations(string $path): void` (vide — à surcharger)
- **`src/ics/CalendarPlugin.php`** — hérite désormais de `AbstractPlugin`
- **`src/Core/PluginManager.php`** — `scanPluginDirectories()` utilise uniquement la présence de `plugin.json` comme critère

### Nouveau plugin — Pomo Phase 1A (engagement MVP)

Endpoint public `POST /pomo/engagement` — waitlist (courriel) et sondage (5 questions).

- **`src/pomo/plugin.json`** — déclaration du plugin (namespace `Pomo`, main_class `Pomo\PomoPlugin`)
- **`src/pomo/autoloader.php`** — chargeur PSR-4 pour le namespace `Pomo\`
- **`composer.json`** — ajout `"Pomo\\": "src/pomo/"` dans l'autoload PSR-4
- **`src/pomo/PomoPlugin.php`** — hérite `AbstractPlugin`, enregistre `pomo` → `PomoRouteHandler`
- **`src/pomo/Routing/PomoRouteHandler.php`** — handler unique `/pomo/*`, auth conditionnelle par sous-route
- **`src/pomo/Controllers/EngagementController.php`** — dispatch interne par `type` (waitlist / survey)
- **`src/pomo/Models/Engagement.php`** — accès table `pomo_engagements` (emailExists, createWaitlist, createSurvey)
- **`src/pomo/Validators/EngagementValidator.php`** — validation courriel (waitlist) + 5 réponses yes|no|maybe (survey)
- **`src/pomo/migrations/001_pomo_engagement.sql`** — table `pomo_engagements`

#### Comportement

| Cas | HTTP |
| --- | ---- |
| `type=waitlist` — succès | 201 `{success: true, data: {reference_id}}` |
| `type=waitlist` — doublon courriel | 409 |
| `type=survey` — succès | 201 `{success: true, data: {reference_id}}` |
| Validation échouée | 422 `{success: false, errors: [{field, code, message}]}` |
| `GET /health` | 200 (non impacté — core) |

### Documentation

- **`docs/pomo/API_POMO_ENDPOINTS_v1_0_0.json`** — documentation complète des endpoints Pomo (Ph1A–Ph3)

---

## [2.2.1] — 2026-04-01

### Plugin ICS — Phase 2 (Propriétés VEVENT enrichies)

- **[2.1]** `CATEGORIES` — tableau de chaînes, sérialisé `CATEGORIES:Travail,Réunion` dans l'ICS
- **[2.2]** `PRIORITY` — entier 0–9 (0 = non défini, 1 = haute, 9 = basse), propriété RFC 5545 `PRIORITY`
- **[2.3]** `CLASS` — `PUBLIC` | `PRIVATE` | `CONFIDENTIAL`, propriété `CLASS`
- **[2.4]** `TRANSP` — `OPAQUE` | `TRANSPARENT`, propriété `TRANSP`
- **[2.5]** `GEO` — latitude/longitude WGS84 (`geo_lat`, `geo_lng`), propriété `GEO:lat;lng`
  - Les deux champs doivent être fournis ensemble — fournir l'un sans l'autre retourne `400`
- **[2.6]** `ATTACH` — tableau d'objets `{url}` ou `{data_base64}` avec `mime_type` optionnel,
  propriété `ATTACH;FMTTYPE=…:…` pour URL, `ATTACH;ENCODING=BASE64;…` pour données inline

Tous ces champs sont optionnels, rétrocompatibles, et disponibles sur :
`POST /calendars/{id}/events`, `PUT /calendars/{id}/events/{eventId}`,
`GET /calendars/{id}/events/{eventId}`, `GET /calendars/{id}/ics`, import ICS

### Plugin ICS — Phase 3 (ATTENDEE, ORGANIZER, iTIP)

- **[3.1]** `ATTENDEE` complet — champs `email`, `name`, `role`, `partstat`, `rsvp`, `cutype`
  - Export : `ATTENDEE;CN=…;ROLE=…;PARTSTAT=…;RSVP=…:mailto:…`
  - Import sabre/vobject
- **[3.2]** `ORGANIZER` — colonnes `organizer_email` / `organizer_name`
  - Export : `ORGANIZER;CN=Nom:mailto:email@ex.com`
- **[3.3]** iTIP — `METHOD:REQUEST` à la création, `METHOD:CANCEL` pour annulations
  - Endpoint `POST /notifications/attendee-reply` (PARTSTAT : ACCEPTED / DECLINED / TENTATIVE)
- **[3.4]** Email d'invitation avec pièce jointe `.ics` (PHPMailer multipart/mixed, `Content-Type: text/calendar; method=REQUEST`)

### Plugin ICS — Phase 4 (Récurrence avancée & VALARM)

- **[4.1]** `EXDATE` — exceptions de récurrence dérivées de `event_occurrences.is_cancelled = 1`
  - Export : `EXDATE;TZID=…:datetime,datetime`
  - Import : crée des occurrences annulées correspondantes
- **[4.2]** `RDATE` — dates additionnelles (colonne `rdate TEXT`, CSV de datetimes locales)
  - Export / import ; génère des `event_occurrences` supplémentaires
- **[4.3]** `RELATED-TO` — colonne `related_to VARCHAR(255)` (UID parent)
  - Export : `RELATED-TO;RELTYPE=PARENT:<uid>`
- **[4.4]** `VALARM` — export automatique depuis le champ `notifications` existant
  - `ACTION:DISPLAY` / `ACTION:EMAIL`, `TRIGGER:-PT{n}M`, `DESCRIPTION:Rappel`
  - Aucune colonne supplémentaire requise
- **[4.5]** `DURATION` vs `DTEND` — colonne `duration VARCHAR(20)` format ISO 8601 (ex. `PT1H30M`)
  - Si `duration` défini → export `DURATION:…` (sans `DTEND`)
  - Import : calcule `end_datetime` depuis `DTSTART + DURATION`
  - `duration` et `end_datetime` sont mutuellement exclusifs (retourne `400` si les deux sont fournis)

### Plugin ICS — Phase 5 (Composants CalDAV additionnels)

- **[5.1]** `VTODO` — nouvelle table `calendar_todos`
  - CRUD : `POST/GET/PUT/DELETE /calendars/{id}/todos[/{todoId}]`
  - Champs : `title`, `description`, `due`, `dtstart`, `status`, `priority`, `percent_complete`,
    `location`, `categories`, `url`, `timezone`
  - Export dans `GET /calendars/{id}/ics` comme composant `BEGIN:VTODO`
- **[5.2]** `VJOURNAL` — nouvelle table `calendar_journals`
  - CRUD : `POST/GET/PUT/DELETE /calendars/{id}/journals[/{journalId}]`
  - Champs : `summary`, `description`, `dtstart`, `status` (DRAFT/FINAL/CANCELLED), `categories`, `url`
  - Export dans `GET /calendars/{id}/ics` comme composant `BEGIN:VJOURNAL`
- **[5.3]** `VFREEBUSY` — endpoint `GET /calendars/{id}/freebusy?start=…&end=…`
  - Agrège les événements `TRANSP=OPAQUE` → retourne les plages occupées
  - Exposé également via `REPORT` CalDAV
  - Nécessite Phase 2.4 (`TRANSP`) complété

### Migrations DB

Exécuter dans l'ordre :

1. `docs/docs_ICS/migrations/20260331_ph2_vevent_props.sql` (Ph2 — 7 colonnes `calendar_events`)
2. `docs/docs_ICS/migrations/20260401_ph3_organizer.sql` (Ph3 — 2 colonnes `calendar_events`)
3. `docs/docs_ICS/migrations/20260401_ph4_recurrence.sql` (Ph4 — colonnes `rdate`, `related_to`, `duration`)
4. `docs/docs_ICS/migrations/20260401_ph5_components.sql` (Ph5 — tables `calendar_todos`, `calendar_journals`)

### Documentation

- `docs/2.2.1_CLIENT.md` — guide migration client (aucun changement cassant)
- `docs/2.2.1_PRODUCTION.md` — procédure déploiement production
- `docs/core/API_ENDPOINTS_v2_0_0.json` — mis à jour (Ph2–Ph5 : nouveaux champs + VTODO/VJOURNAL/VFREEBUSY)
- `docs/docs_ICS/API_ICS_ENDPOINTS_v1_0_0.json` — mis à jour (Ph3–Ph5 complets)

---

## [2.2.0] — 2026-03-30

### Sécurité

- **Anti-énumération** — `POST /auth/resend-verification` et `POST /users/password-change`
  retournent désormais `200` avec message générique quelle que soit l'existence ou l'état du compte
  (protège contre l'énumération d'adresses email)

### Nouvelles routes

- `GET /plans/{id}` — détails d'un plan spécifique (public, non authentifié)
- `GET /stats/my-stats` — statistiques de l'utilisateur connecté (tout rôle authentifié)
  → route existante, maintenant câblée sur une méthode dédiée (séparée de `GET /stats/users/{id}`)
- `GET /secret-admin/plugins` — liste des plugins chargés, maintenant sécurisée avec `admin_secret`
  (refactorisé : retiré de `PluginController` isolé, intégré dans `SecretAdminController`)

### Normalisation des réponses

- **Fichiers** — `POST /files` : réponse enveloppée dans `{ file: { id, name, … } }` (champ `file_id` → `id`)
  `GET /files/{id}/info` : clé `data` → `file`
  `GET /files/user/{id}` : champ `file_id` → `id` dans la liste
- **Utilisateurs** — `GET /users/me` et `GET /users/{id}` : clé `data` → `user`
  `DELETE /users/me`, `DELETE /users/{id}` : réponse `{ deleted: true }` (était message texte)
  `POST /users/{id}/restore` : réponse `{ restored: true }`
- **Groupes** — `PUT /groups/{id}`, `DELETE /groups/{id}`, `POST /groups/{id}/restore`,
  `POST /groups/{id}/leave` : réponses incluent maintenant `{ group_id }`
  `PUT /groups/{id}/members/{user_id}` : réponse inclut `{ group_id, user_id }`
- **Tags** — `DELETE /tags/{id}`, `POST /tags/{id}/restore` : réponses incluent `{ tag_id }`
  `PUT /tags/{tag_id}/{item_id}` : body `action` supprimé, paramètre renommé `table_associate` (était `table`)
- **Apps** — `DELETE /users/app/{app_id}` : réponse `{ deleted: true }`
- **Plans** — `GET /plans` : supporte maintenant pagination (`page`, `limit`) et filtre `active`

### Correctifs

- `GET /stats/users/{id}` — accès restreint aux administrateurs uniquement
  (auparavant, un utilisateur pouvait consulter ses propres stats via cette route — désormais via `my-stats`)
- `CalendarController` — `updateCalendar()` et `deleteCalendar()` retournent `404` si le calendrier n'existe pas,
  avant même la vérification des permissions (ordre corrigé)
- `CalendarController::hardDeleteCalendar()` — utilise `isOwner($id, $userId, includingDeleted: true)`
  pour distinguer correctement `404` (inexistant) de `403` (pas propriétaire), y compris sur soft-deleted
- `Calendar::create()` — le champ `title` est maintenant inclus dans la réponse de création

### Refactorisation

- `Calendar::isOwner()` — paramètre optionnel `$includingDeleted = false` remplace la méthode
  `isOwnerIncludingDeleted()` séparée (rétrocompatible)
- `StatsController::getMyStats()` — requête SQL simplifiée (`ORDER BY generated_at DESC LIMIT 1`
  remplace la sous-requête corélée avec double bind)
- `.gitignore` — remplace les multiples entrées `.env.*` par `private/` (répertoire de données privées)

### Documentation

- `docs/core/API_ENDPOINTS_v2_0_0.json` — mise à jour complète :
  réponses détaillées (schemas JSON), codes HTTP, contraintes de validation,
  champs `query` / `body` / `params` enrichis pour tous les modules

---

## [2.1.1] — 2026-03-27

### Plugin ICS — Phase 1 (Fondations iCal)

- **[1.1]** Intégration `sabre/vobject` — remplacement des parseurs iCal manuels
  - Wrappers centralisés autour de `Sabre\VObject\Component\VCalendar`
  - Génération et parsing d'événements via la librairie de référence PHP CalDAV
  - Prérequis de toutes les phases ICS suivantes

- **[1.3]** UID stable RFC-conforme (UUID v4)
  - `uid` généré une seule fois à la création, jamais modifié lors des mises à jour
  - Garantit la fiabilité de la synchronisation CalDAV avec les clients externes

- **[1.4]** `DTSTART` avec paramètre `TZID`
  - Format `DTSTART;TZID=America/Montreal:20260101T090000` conforme RFC 5545
  - Les événements exportés incluent le fuseau horaire explicitement

- **[1.2]** Line folding RFC 5545 §3.1
  - `sabre/vobject` gère automatiquement le repliement à 75 octets/ligne
  - Vérifié compatible avec Google Calendar et Apple Calendar

### Nettoyage — Retrait du système de clés API

> Le système de clés API (`api_keys`) est entièrement retiré. L'authentification
> est désormais exclusivement par JWT (`POST /auth/login`, `POST /auth/verify-code`).

#### Fichiers supprimés

- `src/auth_groups/Middleware/ApiKeyAuthMiddleware.php`
- `src/auth_groups/Controllers/SecretApiKeyController.php`
- `src/auth_groups/Models/ApiKey.php`

#### Code retiré

- `UserManagerController::authenticate()` — login par API key (mort depuis v2.0.0)
- `UserController::authenticate()` et `UserController::logout()` — délégations orphelines
- `POST /users/logout` — route supprimée depuis v2.0.0 mais encore présente dans `UserRouteHandler`
- `UserSessionService::updateActivity()` — méthode morte (jamais appelée)
- `UserSessionService::endSession(?int $apiKeyId)` — paramètre `api_key_id` retiré

#### Base de données (`build_cmem2_DB.sql`)

- Table `api_keys` supprimée
- Colonne `api_key_id` retirée de `user_sessions`
- Vue `active_user_sessions` reconstruite sans JOIN `api_keys`
- Procédure `cleanup_expired_api_keys` retirée
- Contraintes FK `fk_api_keys_*` retirées

#### Divers

- `index.php` — `X-API-Key` retiré de `Access-Control-Allow-Headers`
- `restore_data.php` — `api_keys`, `login_codes`, `user_plan_history` retirés de la liste de restauration
- `GET /help` — section `api-keys` retirée

### Intégration routes — Sessions utilisateur et plugins

- `GET /users/{id}/sessions` — sessions actives d'un utilisateur (self ou admin)
- `DELETE /users/{id}/sessions` — terminer toutes les sessions (self ou admin)
- `GET /users/{id}/session-status` — vérifier si session active (self ou admin)
- `GET /stats/online` — statistiques sessions actives (admin)
- `POST /stats/cleanup-sessions` — purge des sessions expirées (admin)
- `GET /secret-admin/plugins` — liste des plugins chargés (admin)

> Ces routes existaient dans `UserSessionController` et `PluginController`
> mais n'étaient pas câblées dans les route handlers. Intégrées dans
> `UserRouteHandler`, `StatsRouteHandler` et `SecretAdminRouteHandler`.

### Migration DB (production existante)

```sql
-- Supprimer la colonne api_key_id de user_sessions
ALTER TABLE `user_sessions`
  DROP FOREIGN KEY `fk_user_sessions_api_key`,
  DROP KEY `idx_api_key_id`,
  DROP COLUMN `api_key_id`;

-- Supprimer la table api_keys
DROP TABLE IF EXISTS `api_keys`;
```

---

## [2.1.0] — 2026-03-26

> Plan complet : `docs/cmem2_Plan_Complet_Ph0-5.md`

### Sécurité

- **[A4]** Fix CORS — `Response::setCorsHeaders()` mis à jour
  - `Access-Control-Allow-Methods` : ajout de `PATCH` et `HEAD`
  - `Access-Control-Allow-Headers` : ajout de `X-API-Key`

- **[A3]** Rotation du device token à chaque `POST /auth/refresh` réussi
  - L'ancien token est révoqué, un nouveau est généré et retourné dans la réponse
  - Le client doit remplacer son `device_token` par la nouvelle valeur retournée
  - Intégration dans `AuthController::refresh()`

- **[A2]** Rate limiting — `POST /auth/login` et `POST /auth/send-code`
  - 5 tentatives max / 10 min par couple email+IP → `429 Too Many Requests`
  - Nouvelle table `login_attempts` — migration : `src/auth_groups/docs/20260325_A2_login_attempts.sql`
  - Nouveau service `RateLimitService` : `check()`, `record()`, `clear()`, `deleteExpired()`
  - Login réussi efface le compteur ; send-code enregistre chaque appel (anti-bombing)
  - Configurable : `RATE_LIMIT_AUTH_MAX_ATTEMPTS` (défaut 5), `RATE_LIMIT_AUTH_WINDOW_MINUTES` (défaut 10)

- **[A1]** Blacklist JWT — ajout du claim `jti` (UUID v4) dans chaque token généré
  - Nouvelle table `jwt_blacklist` — migration : `src/auth_groups/docs/20260325_A1_jwt_blacklist.sql`
  - `POST /auth/logout` révoque maintenant le token côté serveur (plus seulement côté client)
  - `JwtService::validate()` vérifie la blacklist à chaque requête authentifiée
  - Nouveau modèle `JwtBlacklist` : `add()`, `isBlacklisted()`, `deleteExpired()`

### Correctifs

- **[C1]** Fix contamination `self::$errors` entre appels dans `Validator`
  - Propriété statique `$errors` supprimée — variable locale `$errors` passée par référence
  - Chaque appel à `validate()` est désormais entièrement isolé
  - `applyRule()` et `addError()` reçoivent `array &$errors` en paramètre

- **[C2]** Fix règle `required` — remplace `empty()` par `!isset($value) || $value === ''`
  - `0`, `'0'`, `false` sont maintenant acceptés comme valeurs valides
  - Seuls `null` et `''` (chaîne vide) déclenchent l'erreur

- **[C3]** Fix `Response::error(array, 429)` dans `ApiKeyAuthMiddleware::authenticate()`
  - Premier argument corrigé : `array` → `string` (message)
  - Détails déplacés en second argument, `429` en troisième

### Refactoring

- **[B1]** `static $db` → propriété d'instance dans `BaseModel`
  - Supprime le slot statique partagé entre sous-classes
  - `__construct()` assigne directement `$this->db` via le singleton
  - `getDb()` retourne `$this->db` sans condition

- **[B2]** Refactor `User::findById()` / `findByEmail()` via `mapFromArray()`
  - 26 lignes d'affectation manuelle remplacées par `$this->mapFromArray($data)`

- **[B3]** Fusion `Group::create()` + `create2()` en transaction unique
  - `create()` intègre maintenant `beginTransaction()` / `commit()` / `rollBack()`
  - `create2()` assigne les propriétés depuis l'input et délègue à `create()`

- **[B4]** Retrait de `htmlspecialchars` des modèles `User` et `Group`
  - PDO prepared statements protègent déjà contre l'injection
  - Supprimé de `User::create()`, `User::update()`, `Group::create()`, `Group::update()`, `Group::updateGroup()`

- **[C4]** `countFiltered()` + pagination enrichie
  - `User::countFiltered(?string $email)` — total exact selon le filtre actif
  - `Group::countByUserId(int $userId)` et `Group::countPublic(string $search)`
  - Réponses paginées enrichies : `total`, `page`, `per_page`, `total_pages`
  - Contrôleurs mis à jour : `UserListController`, `GroupListController`

- **[E1]** Endpoint `GET /auth/me` — profil utilisateur (JWT requis)
  - `AuthController::me(int $userId)` — retourne le profil sans `password_hash`
  - Route ajoutée dans `AuthRouteHandler`

- **[E2]** Cron nettoyage — `src/cron/cleanup.php`
  - Purge : `otp_codes` (expirés/utilisés), `jwt_blacklist` (expirés), `login_attempts` (périmés)
  - CLI uniquement (`php_sapi_name() !== 'cli'` → 403)
  - Rapport horodaté sur stdout — compatible `crontab >> cron.log`

- **[D1]** Lazy-load des handlers (factory closures) dans `Router`
  - `routeHandlers` contient des `fn() => new XxxHandler()` au lieu d'instances
  - Le handler n'est instancié qu'à la réception d'une requête sur sa route

- **[D2]** `BASE_PATH` externalisé dans `environment.php`
  - Défaut `/cmem2_API`, surchargeable via `$_ENV['BASE_PATH']`
  - `Router::parseRequest()` utilise `BASE_PATH` au lieu de la chaîne littérale

- **[D3]** Suppression du fallback `$GLOBALS['pending_route_handlers']`
  - `loadPluginRouteHandlers()` ne supporte plus que `$GLOBALS['plugin_manager']`
  - Les factories de plugins sont aussi enveloppées en closures lazy

- **[D4]** Pipeline middleware dans `BaseRouteHandler`
  - `getMiddlewares()` : liste de callables surchargeable par les sous-classes
  - `runMiddleware()` : exécution séquentielle ; retourne `false` si interrompue
  - `handle()` délègue au pipeline puis à `handleRoute()`

### Infrastructure / maintenance

- Réorganisation `docs/` — migration de tous les documents dans `/docs/`
  - `cmem2_Plan_Complet_Ph0-5.md`, `2.1.0_PRODUCTION.md`, `2.1.0_CLIENT.md`
  - Sous-dossier `docs/docs_ICS/` pour la documentation du plugin ICS

- Fix chemin migrations ICS dans `CalendarPlugin::runMigrations()`
  - Chemin corrigé : `__DIR__ . '/docs_ICS/migrations/'` → `__DIR__ . '/../../docs/docs_ICS/migrations/'`

- Renommage `.env.auth_groups` → `.env` (fichier de configuration unifié)
  - `.env.example` mis à jour en conséquence
  - `environment.php` et `JwtService.php` mis à jour (`ADMIN_ENDPOINT` → `SECRET_ADMIN_ENDPOINT`)

- Séparation `docs/build_cmem2_DB.sql` — DDL pur uniquement
  - Suppression des vues inutilisées : `active_api_keys`, `api_keys_stats_by_user`,
    `group_statistics`, `v_active_users`, `v_group_dashboard`
  - Suppression des tables orphelines : `user_plan_history`, `login_codes`
  - Extraction des `INSERT users` sensibles dans `docs/seed_users.sql` (ignoré par git)
  - Purge de l'historique git (données sensibles) via `filter-branch`

---

## [2.0.0] — 2026-03-22

> Migration complète de l'authentification par API Key vers JWT Bearer.

### BREAKING CHANGES (depuis v1.x)

- `X-API-Key` supprimé — remplacé par `Authorization: Bearer {jwt}`
- `POST /users/login` supprimé — remplacé par `POST /auth/login`
- `POST /users/logout` supprimé — remplacé par `POST /auth/logout`
- La réponse de `POST /users/register` ne retourne plus `api_key`
- Les API keys ne sont plus créées à l'inscription

### Ajouté

- **Auth JWT** — `POST /auth/login` (email + password → JWT 15 jours)
- **Auth OTP** — `POST /auth/send-code` + `POST /auth/verify-code` (code 6 chiffres par email)
- **Device tokens** — `POST /auth/refresh` pour renouveler un JWT sans re-login
- **Gestion appareils** — `GET /auth/devices`, `DELETE /auth/devices/{device_id}`
- **Notifications email** — `POST /notifications/send-email`
- **Cron logs** — rotation quotidienne, 2 jours de rétention
- Table `otp_codes` — codes OTP hashés (bcrypt), 15 min, 5 tentatives max
- Table `device_tokens` — tokens longue durée associés à un appareil

### Modifié

- `user_sessions.api_key_id` rendu nullable (sessions JWT sans clé associée)
- Algorithme JWT : HS256 (HMAC-SHA256), implémentation pure PHP sans dépendance externe

### Migration DB

Exécuter : `src/auth_groups/docs/MIGRATION_JWT.sql`

---

## [1.x] — Historique

Voir les commits git antérieurs au `2024-06-17`.
