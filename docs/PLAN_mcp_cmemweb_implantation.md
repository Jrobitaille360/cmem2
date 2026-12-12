# Implantation — serveur MCP pour Cmemweb

Suivi de réalisation de [PLAN_mcp_cmemweb.md](PLAN_mcp_cmemweb.md). Heures en heure de l'Est (America/Montreal). Projet cmem #7, tâche parente #703.

## Phase 0 — Décisions (#704)

- **Début :** 2026-12-12 08:53
- **Fin :** 2026-12-12 09:08
- **Résultat :** C1 à C6 tranchés, C7 ajouté (tâches de projet), notés dans le plan (§ « Choix à trancher ») et dans les tâches #705 à #710 et #754. Plan mis à jour : B3, B4, table des outils (13), phases 1 à 4. Commit `5f04475`.

## Phase 1 — Squelette et lecture (#711)

### 1.1 Critères d'acceptation et tests en échec

- **Début :** 2026-12-12 09:10
- **Fin :** 2026-12-12 09:40
- **Résultat :** 14 critères, `private/tests/test_mcp.php` (78 vérifications). Premier passage local : 56 échecs pour les bonnes raisons (`/mcp` en 404, clé `mcp` inconnue, ENUM `module_key` sans `mcp`).

### 1.2 Migration `docs/20261212_module_mcp.sql`

- **Début :** 2026-12-12 09:41
- **Fin :** 2026-12-12 09:43
- **Résultat :** clé `mcp` dans les ENUM `module_key` (`tenant_modules`, `user_module_grants`). Appliquée sur la base **dev** seulement, après confirmation. Prod : à la release.

### 1.3 Code

- **Début :** 2026-12-12 09:43
- **Fin :** 2026-12-12 09:47
- **Résultat :**
  - `CmemModules::KEYS` + `mcp` (#716) ;
  - interface `Assistant\Services\ActionLogger`, implémentée par `AssistantStore`, injectée dans `AssistantTools` (B1, #714) ;
  - plugin `src/mcp/` (#712) : `McpPlugin`, `McpRouteHandler` (gardes 404 / 405 / Origin / 401 + `WWW-Authenticate` / 403 module / 429 par usager / 400 version), `McpServer` (JSON-RPC, #713), `McpTools` (7 outils en lecture, #715), `McpSchema::fromStrict()` (B5, #714), `McpConfig` ;
  - `.env.example`, `.env` local, `.env.dev.online` (MCP activé, JWT de dev) et `.env.prod` (MCP désactivé).
- **Écart au plan :** le garde-fou « `MCP_DEV_ALLOW_JWT` en production » ignore la variable et journalise une erreur au lieu d'empêcher le démarrage de toute l'API (une erreur de configuration MCP ne doit pas couper les autres modules).

### 1.4 Boucle de tests

- **Début :** 2026-12-12 09:47
- **Fin :** 2026-12-12 09:51
- **Résultat :** itération 1 : `test_mcp.php` 78/78 en local. Non-régression locale : `test_assistant` 101/101, `test_modules` 55/55, `test_group_modules` 39/39, `test_module_grants` 59/59. Déploiement **dev**, `test_mcp.php` 78/78 sur dev.

### 1.5 Documentation (#717)

- **Début :** 2026-12-12 09:47
- **Fin :** 2026-12-12 09:50
- **Résultat :** `docs/docs-api/mcp/GUIDE.md` et `API_MCP_ENDPOINTS.json`, index `docs/entrypoints.md`, clé `mcp` dans les docs modules / access / core, `CLAUDE.md` (module, test), `run_all_tests.php`, `CHANGELOG.md` (Unreleased).

### 1.6 Reste à faire pour clore la phase

- [x] Suite complète verte sur dev : 4402/4402 (2026-12-12 10:00).
- [ ] Essai MCP Inspector en local (manuel : `npx @modelcontextprotocol/inspector`, JWT de dev).

## Phase 2 — OAuth 2.1 (#718)

### 2.1 Critères, migration, tests en échec

- **Début :** 2026-12-12 09:57
- **Fin :** 2026-12-12 10:02
- **Résultat :** 10 critères, `private/tests/test_mcp_oauth.php` (69 vérifications), échecs pour la bonne raison (404). Migration `docs/20261212_mcp_oauth.sql` (4 tables, `user_id` en `int(11)` signé — B13 corrigé dans le plan) appliquée sur la base **dev** après confirmation (#719).

### 2.2 Code

- **Début :** 2026-12-12 10:02
- **Fin :** 2026-12-12 10:06
- **Résultat :** `Mcp\Models\OAuthStore`, `Mcp\Controllers\OAuthController`, `Mcp\Views\AuthorizePage` (script statique autorisé par empreinte CSP), `Mcp\Routing\OAuthRouteHandler` ; `/mcp` accepte les jetons `cmo_at_…` et filtre les outils par scope ; export du compte et purge `cleanup.php` (#720 à #725).
- **Écarts au plan :** URL de retour loopback admises sur tout chemin (l'Inspector MCP utilise `/oauth/callback`) ; `https://claude.com/api/mcp/auth_callback` admise en plus de claude.ai ; l'accord sur la page de consentement active le module `mcp` (le grant reste décidé par l'admin).

### 2.3 Boucle de tests

- **Début :** 2026-12-12 10:06
- **Fin :** 2026-12-12 10:10
- **Résultat :** itération 1 : `test_mcp_oauth.php` 69/69 en local, empreinte CSP vérifiée contre la page servie. Déploiement dev : découverte servie sous cPanel sans interception du dossier `.well-known` (B10), `test_mcp_oauth` 69/69, `test_mcp` 78/78, `test_account_deletion` 43/43, `test_user_export` 46/46.

### 2.4 Reste à faire pour clore la phase

- [x] Suite complète verte sur dev (4471/4471), commit `d5f7d46`.
- [ ] Essai Claude Duet sur `https://dev-cmem2.journauxdebord.com/mcp` (manuel, #726) : « Qu'est-ce que j'ai demain ? ».
- [ ] Prod (release) : migrations `20261212_module_mcp.sql` + `20261212_mcp_oauth.sql`, `MCP_ENABLED=true` dans `.env.prod`, vérification de connexion seulement (B12).

## Phase 3 — Écriture (#727)

### 3.1 Critères et tests

- **Début :** 2026-12-12 10:15
- **Fin :** 2026-12-12 10:22
- **Résultat :** critères : scopes `calendar.write` / `tasks.write` publiés mais jamais accordés par défaut ; case « Modifications » décochée sur la page de consentement (`grant_write=1`, C2) ; 6 outils annotés (`destructiveHint` sur les suppressions) ; calendrier possédé ou partagé en `write` (C3), jamais un calendrier de projet ; tâches de projet (phase 4) et chiffrées refusées ; suppressions douces ; une ligne `mcp_audit` par appel d'écriture, sans contenu ; JWT de dev en lecture seule. `private/tests/test_mcp_write.php` (53 vérifications).
- **Écart au protocole :** le test a été écrit avant le code mais pas exécuté en échec avant l'implantation.

### 3.2 Code

- **Début :** 2026-12-12 10:22
- **Fin :** 2026-12-12 10:27
- **Résultat :** `McpConfig::WRITE_SCOPES` et `defaultScopes()` ; `OAuthController::authorizePost` retire les scopes d'écriture sans `grant_write=1` ; `AuthorizePage` affiche la case ; `McpTools` : `create_event`, `update_event`, `delete_event`, `create_task`, `update_task`, `delete_task`, journal `audit()` ; `client_id` transmis par `McpRouteHandler` → `McpServer` → `McpTools`. `list_tasks` renvoie `notifications` et lit `is_all_day` (colonne écrite par l'API) en plus de `all_day`.

### 3.3 Boucle de tests

- **Début :** 2026-12-12 10:27
- **Fin :** 2026-12-12 10:30
- **Résultat :** itération 1 en local : `test_mcp_write` 53/53, `test_mcp_oauth` 69/69 (vérifications 1.10 et 3.6 ajustées aux scopes d'écriture), `test_mcp` 78/78, `test_assistant` 101/101.

### 3.4 Reste à faire

- [x] Déploiement dev et suite complète (4557/4557, 2026-12-12 13:10), commit `0f9ee2f`.
- [x] Directive vers cmem_web pour la page « Applications connectées » (#731 → #760).
- [ ] Essai Claude Duet avec écriture sur dev (manuel, #732).
- [x] Mise en production avec la release v2.34.0 (2026-12-12 13:20, migrations prod 13:19).

## Phase 4 — Extensions (#733)

### 4.1 Écriture des tâches de projet (#734) — critères et tests

- **Début :** 2026-12-12 13:22
- **Fin :** 2026-12-12 13:25
- **Résultat :** critères : `create_task` accepte `project_id` (projet possédé, exclusif de `calendar_id`), `parent_id` et `depends_on` (même projet, lien FS) ; `update_task` et `delete_task` acceptent les tâches des projets possédés, avec `parent_id` (`null` = retirer), `depends_on` (remplace la liste) et `percent_complete` ; une boucle de hiérarchie ou de dépendances est refusée sans rien écrire (transaction + `GraphValidator`) ; échéance stockée en UTC (contrat `projets`) et renvoyée en heure locale, y compris par `list_tasks` ; projet d'un autre usager → refus ; `project_id` journalisé dans `mcp_audit`. Section 6 de `private/tests/test_mcp_write.php` (20 vérifications) et 4.12 inversée. Exécution en échec avant le code : 14 échecs, tous pour la bonne raison (paramètres ignorés, tâche créée hors projet).

### 4.2 Écriture des tâches de projet — code

- **Début :** 2026-12-12 13:25
- **Fin :** 2026-12-12 13:27
- **Résultat :** `McpTools` : `createProjectTask`, `updateProjectTask`, `projectLinks`, `inProjectTransaction`, `projectTaskOut`, `projectDue` ; modèle `Projets\Models\Task` chargé à la demande ; `todoSummary` devient une méthode d'instance (UTC → heure locale pour les tâches de projet) ; schémas `create_task` / `update_task` / `delete_task` élargis ; libellé `tasks.write` de la page de consentement.

### 4.3 Écriture des tâches de projet — boucle de tests

- **Début :** 2026-12-12 13:27
- **Fin :** 2026-12-12 13:30
- **Résultat :** itération 1 : 72/73, l'échec 6.12 venait du test (`?? 'x'` masquait un `null` attendu). Itération 2 : `test_mcp_write` 73/73, `test_mcp` 78/78, `test_mcp_oauth` 69/69.

### 4.4 Reste à faire

- [x] Déploiement dev et suite complète (4577/4577, 2026-12-12 13:55).
- [x] Essais Claude Duet sur dev, lecture puis écriture (#726, #732), 2026-12-12 15:20.
- [x] Statut déduit de `percent_complete` dans `update_task` (retour de l'essai Duet), commit `ceaa2d7`.
- [x] #735 CIMD (voir 4.5).
- [x] #736 occurrence d'un événement récurrent (voir 4.6), #737 liens croisés (voir 4.7).

### 4.5 CIMD en plus de DCR (#735)

- **Début :** 2026-12-12 17:05
- **Fin :** 2026-12-12 17:28
- **Résultat :** critères : `client_id_metadata_document_supported` annoncé (`MCP_CIMD_ENABLED`, défaut `true`) ; URL https avec chemin, sans fragment, identifiants ni segments `.`/`..` ; IP publiques seulement, requête épinglée, sans redirection, 5 s, 5 Ko ; document : `client_id` identique à l'URL, `redirect_uris` de la liste fermée, client public seulement ; identifiant interne `cmd_` + SHA-256 (`varchar(64)`, aucune migration) ; `/oauth/token` et `/oauth/revoke` acceptent l'URL. Classe `Mcp\Services\ClientMetadataDocument`, document de test `GET /oauth/dev-client-metadata` hors production. Tests `private/tests/test_mcp_cimd.php` : en échec d'abord (classe absente), puis 22/22 en local (validation) et 40/40 sur dev (bout en bout) après correction de deux erreurs du test lui-même.

### 4.6 Une occurrence d'un événement récurrent (#736)

- **Début :** 2026-12-12 17:28
- **Fin :** 2026-12-12 17:40
- **Résultat :** critères : `update_event` / `delete_event` acceptent `occurrence_date` (date d'origine de `list_events`, RECURRENCE-ID conservé) ; seule l'occurrence est modifiée (titre, horaire, description, lieu) ou annulée ; horaire saisi en heure de l'usager, rangé dans le fuseau de l'événement, durée conservée ; refus : événement non récurrent, date hors série, format, `recurrence_rule` / `notifications` ; `occurrence_date` dans `mcp_audit`. Réutilise `EventOccurrence::resolveOrMaterializeByDate`, `modify`, `cancel`. Section 8 de `test_mcp_write.php` (20 vérifications) : 9 échecs d'abord (série entière modifiée), puis 99/101 — les deux derniers révélaient un bogue préexistant de `RecurrenceService::expandInRangeTzAware` : `COUNT` compté depuis le début de la plage demandée (`countConstraintFailures = false`), une série finie réapparaissait après sa fin dans `/expand`, les disponibilités et les outils MCP. Test HTTP ajouté (`test_ics_occurrences_expand.php` section 9, rouge d'abord) puis correction : occurrences hors plage comptées quand la règle porte `COUNT`. `test_mcp_write` 101/101, suites de récurrence ICS vertes.

### 4.7 Liens croisés (#737)

- **Début :** 2026-12-12 17:37
- **Fin :** 2026-12-12 17:45
- **Résultat :** critères : outil en lecture `list_links` (`type` event/task/project, `id`), visible avec `calendar.read` ou `tasks.read` ; liens `cmemweb` entrants et sortants de l'élément de l'usager ; types montrés limités à ceux du consentement (événements, tâches, projets) et filtrés par scope ; autres types comptés (`hidden_count`) ; tâches chiffrées masquées ; élément d'un autre usager → refus. `McpTools` reçoit les scopes du jeton, `TOOL_SCOPES` accepte une liste. Section 11 de `test_mcp.php` (14 vérifications) : 14 échecs d'abord (outil absent), puis 92/92 ; nombres d'outils ajustés dans `test_mcp_write` et `test_mcp_oauth`.
