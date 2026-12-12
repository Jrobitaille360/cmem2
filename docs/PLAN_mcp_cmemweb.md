# Plan — serveur MCP pour Cmemweb (Claude Duet)

Rédigé le 2026-12-10 · bonifié le 2026-12-10 après lecture du code (v2.32.0) · décisions C1-C7 le 2026-12-12 · suivi : projet cmem #7, tâche parente #703 (phases #704, #711, #718, #727, #733), tag `mcp`

## Recommandation

Construire le serveur MCP comme un nouveau plugin cmem2 (`src/mcp/`, espace de noms `Mcp\`), servi sur le même hôte que l'API à l'adresse `/mcp`, en HTTP « streamable » sans état. cmem2 devient aussi son propre serveur d'autorisation OAuth 2.1 (PKCE S256 + enregistrement dynamique des clients), parce que c'est ce que Claude attend d'un connecteur personnalisé.

- **Pourquoi un plugin :** les outils de l'assistant (`AssistantTools`) font déjà le travail sur les tâches et l'agenda, avec les bonnes règles (identité tirée du jeton, propriété vérifiée, tâches chiffrées jamais lues). Le serveur MCP les réutilise au lieu de rappeler l'API par HTTP.
- **Pourquoi sans état :** cmem2 tourne sous Apache/PHP (hébergement cPanel). Des réponses JSON simples, sans SSE ni session, fonctionnent bien dans ce modèle.
- **Ordre :** lecture d'abord (agenda, tâches, disponibilités), OAuth ensuite, écriture en dernier. Claude Duet peut se brancher en lecture seule dès la fin de la phase 2.
- **Ce que ça ne couvre pas :** les tâches et journaux chiffrés de bout en bout restent illisibles pour Claude, par conception. Le courriel Proton reste hors de portée.

## Sources consultées

- **Dépôt cmem2 (v2.32.0, 2026-12-10) :** `CLAUDE.md`, `docs/entrypoints.md`, doc ICS (`docs/docs-api/ics/`), guide de l'assistant, `src/assistant/Services/AssistantTools.php`, `src/assistant/Models/AssistantStore.php`, `src/access/Config/CmemModules.php`, middleware JWT et `.htaccess`.
- **Doc Anthropic sur l'authentification des connecteurs :** exigences OAuth, découverte, URL de retour, jetons ([source](https://claude.com/docs/connectors/building/authentication)).
- **SDK PHP officiel de MCP :** paquet `mcp/sdk`, PHP 8.2+, encore expérimental avant la 1.0 ([source](https://php.sdk.modelcontextprotocol.io/)).
- **Adresses :** prod `https://cmem2.journauxdebord.com/mcp`, dev `https://dev-cmem2.journauxdebord.com/mcp` (HTTPS public, sert aux essais Claude Duet).

## Bonifications après lecture du code

Constats qui modifient le plan initial ; chacun est repris dans les phases.

| # | Constat dans le code | Conséquence pour le plan |
| - | - | - |
| B1 | `AssistantTools` exige un `conversationId` et journalise ses écritures dans `assistant_actions` via `AssistantStore::logAction()`. | Phase 1 : extraire un petit contrat de journalisation (`ActionLogger`) ; l'assistant garde `AssistantStore`, MCP écrit dans `mcp_audit`. Non-régression `test_assistant.php`. |
| B2 | La suppression de tâche passe par `propose_delete` (action `PENDING` confirmée dans l'UI de l'assistant). | MCP n'a pas cette UI : `delete_task` appelle directement la suppression douce ; la confirmation est déléguée à Claude via `destructiveHint`. |
| B3 | `AssistantTools::listEvents()` ne lit que les calendriers **possédés** et **n'expanse pas les récurrences** (« seule la série est listée »). | `list_events` doit utiliser l'expansion d'occurrences ICS (`/events/occurrences/expand`) dès la phase 1, sinon « Qu'est-ce que j'ai demain ? » rate les événements récurrents. Calendriers possédés **et partagés** (C3). |
| B4 | `listTasks()` exclut les tâches du module Projets (`project_id IS NULL`) et ne lit que les calendriers possédés. Les deux sortes de tâches vivent dans `calendar_todos` ; celles d'un projet sont dans son calendrier caché (`projects.calendar_id`), projets possédés seulement. | Décision C7 : **lecture** des tâches de projet dès la phase 1 (`list_projects` + filtre `project` de `list_tasks`) ; tâches de calendrier lues dans les calendriers possédés et partagés (C3) ; écriture des tâches de projet (hiérarchie, dépendances, `GraphValidator`) en phase 4. |
| B5 | Schémas `strict` : les champs optionnels sont nullables **et** listés dans `required`. | Ajouter un convertisseur `toMcpSchema()` (retire `strict`, sort des `required` les champs nullables) pour que Claude n'ait pas à envoyer des `null` partout. |
| B6 | Accès par approbation + grants de modules (`CmemModules::KEYS`). | Nouvelle clé de module `mcp` : `/oauth/authorize` et `/mcp` exigent le grant, en plus du statut de compte. |
| B7 | Limite de débit générale de 60 req/min. | Tout le trafic Claude sort de `160.79.104.0/21` : une limite par IP mettrait tous les usagers dans le même seau. Limiter `/mcp` par jeton/usager. |
| B8 | Suppression de compte et export usager (Loi 25) existent déjà (`test_account_deletion`, `test_user_export`). | `oauth_clients` (liés à l'usager), `oauth_tokens`, `oauth_auth_codes`, `mcp_audit` : cascade à la suppression, inclus dans l'export. |
| B9 | Pas de purge prévue pour les codes et jetons expirés. | Cron de purge (codes > 10 min, jetons expirés/révoqués, audit au-delà de la rétention choisie). |
| B10 | RFC 9728 : un client essaie d'abord `/.well-known/oauth-protected-resource/mcp` (suffixe du chemin). | Servir les deux chemins ; vérifier sur dev que le dossier cPanel `.well-known/` (AutoSSL) n'intercepte pas la réécriture. |
| B11 | La page « Applications connectées » vit dans le dépôt `cmem_web`. | Endpoints `GET /oauth/clients` et `DELETE /oauth/clients/{id}` ici ; page côté client via **directive** vers `cmem_web` (projet #8). |
| B12 | Règle « pas de tests contre la prod ». | Essais Claude Duet sur `dev-cmem2` ; en prod seulement une vérification de connexion après déploiement. |
| B13 | Migrations : piège FK signed/unsigned (errno 150). | `user_id` des tables OAuth en `int(11)` **signé**, aligné sur `users.id` (vérifié dans le build v2.33.0). |

## Architecture

Le serveur MCP vit dans cmem2, comme plugin, et appelle les modèles et services existants en mémoire. Un service séparé (Node ou PHP) qui appellerait l'API par HTTP doublerait l'authentification et les vérifications de droits sans rien apporter.

```text
Claude Duet ──(1) OAuth : register / authorize / token──▶ cmem2 /oauth/*
     │
     └──(2) POST /mcp + Bearer ──▶ plugin src/mcp/ ──▶ AssistantTools, ICS\Models\*, Access
```

| Option | Pour | Contre |
| - | - | - |
| Plugin cmem2 `src/mcp/` (retenue) | Réutilise `AssistantTools`, les modèles ICS, le fuseau de l'usager, la limite de débit et les journaux. Un seul déploiement. | PHP sans état : pas de notifications poussées vers Claude (inutile ici). |
| Service séparé qui appelle l'API | SDK TypeScript mature, sessions SSE possibles. | Deux serveurs à héberger, un JWT cmem2 à stocker côté service, droits vérifiés deux fois. |

Contenu du plugin, sur le modèle des autres modules :

- `McpPlugin.php` + `plugin.json` : enregistre les routes `/mcp`, `/oauth/*` et `/.well-known/*`.
- `Routing/McpRouteHandler.php` : `POST /mcp` (JSON-RPC), `GET /mcp` et `DELETE /mcp` répondent `405` puisqu'il n'y a ni flux SSE ni session.
- `Services/McpServer.php` : traite `initialize`, `notifications/initialized`, `ping`, `tools/list` et `tools/call`. Écrites à la main (cinq méthodes), sauf décision contraire (C5).
- `Services/McpTools.php` : définitions des outils (via `toMcpSchema()`) et appels vers `AssistantTools` et les modèles `ICS\Models\*`.
- `Services/OAuthServer.php`, `Controllers/OAuthController.php` : serveur d'autorisation.
- `Models/OAuthStore.php` : clients, codes, jetons et journal des appels.

Transport : répondre `Content-Type: application/json` à chaque `POST`, valider l'en-tête `Origin` s'il est présent, ne jamais renvoyer `Mcp-Session-Id`, accepter l'en-tête `MCP-Protocol-Version`. Le `.htaccess` transmet déjà `Authorization` à PHP.

## Authentification OAuth

Claude Duet branche un connecteur personnalisé par OAuth : chaque usager se connecte avec son propre compte Cmemweb, et Claude reçoit un jeton limité à MCP. Le JWT de 15 jours de cmem2 n'est jamais remis à Claude.

Points imposés par Claude ([source](https://claude.com/docs/connectors/building/authentication)) :

- **401 obligatoire :** sans jeton valide, `POST /mcp` répond `401` avec `WWW-Authenticate: Bearer resource_metadata="https://cmem2.journauxdebord.com/.well-known/oauth-protected-resource"`. Claude ignore cet en-tête sur un `200`.
- **Métadonnées de ressource (RFC 9728) :** `resource` égal à l'URL exacte saisie dans Claude (`https://cmem2.journauxdebord.com/mcp`), `authorization_servers` avec cmem2 en premier, `scopes_supported`. Servi aussi au chemin suffixé `/mcp` (B10). Les URL sont construites depuis `APP_URL` pour que dev et prod répondent chacun pour eux-mêmes.
- **Métadonnées du serveur d'autorisation (RFC 8414)** à `/.well-known/oauth-authorization-server` : `authorization_endpoint`, `token_endpoint`, `registration_endpoint`, `revocation_endpoint`, `code_challenge_methods_supported: ["S256"]`, `scopes_supported` avec `offline_access`.
- **Enregistrement des clients :** DCR (RFC 7591) à `POST /oauth/register`, corps JSON, limité en débit par IP. CIMD reste pour la phase 4.
- **URL de retour :** accepter exactement `https://claude.ai/api/mcp/auth_callback`, plus `http://localhost` et `http://127.0.0.1` sur n'importe quel port et chemin (Claude Code : `/callback` ; MCP Inspector : `/oauth/callback`). Refuser toute autre adresse à l'enregistrement.
- **Jeton :** `POST /oauth/token` lit `application/x-www-form-urlencoded`, vérifie le PKCE S256, fait tourner le jeton de rafraîchissement à chaque usage (réutilisation d'un ancien = révocation de toute la famille) et répond `invalid_grant` quand il n'est plus valide.
- **Délais :** 10 secondes pour la découverte, l'enregistrement et le jeton ; 30 secondes pour un rafraîchissement.

Déroulement de la connexion :

1. Claude appelle `POST /mcp` sans jeton et reçoit le `401`.
2. Claude lit les deux documents de métadonnées, puis s'enregistre par `POST /oauth/register`.
3. Claude ouvre `GET /oauth/authorize` dans le navigateur de l'usager.
4. La page de connexion réutilise le code OTP par courriel (`/auth/send-code`, `/auth/verify-code`) — mot de passe selon C1 — puis affiche un écran de consentement : application qui demande l'accès, droits demandés, et le fait que les données lues seront envoyées à Claude (Anthropic). Statut de compte et grant `mcp` vérifiés ici (B6).
5. cmem2 redirige vers l'URL de retour avec un code à usage unique (10 minutes) et le `state` reçu.
6. Claude échange le code contre un jeton d'accès (1 heure) et un jeton de rafraîchissement (30 jours, rotatif).
7. Chaque `POST /mcp` porte `Authorization: Bearer <jeton>` ; le plugin retrouve l'usager et ses droits.

Jetons : chaînes aléatoires opaques, stockées hachées (SHA-256), liées au client, à l'usager, aux droits et à l'URL de la ressource. Droits : `calendar.read`, `calendar.write`, `tasks.read`, `tasks.write`, `offline_access`.

Nouvelles tables dans `docs/20261212_mcp_oauth.sql` : `oauth_clients`, `oauth_auth_codes`, `oauth_tokens`, `mcp_audit` (B13 pour les types de FK). La vérification du statut du compte (`ACCOUNT_PENDING`, `ACCOUNT_SUSPENDED`) et du grant `mcp` s'applique à `/oauth/authorize` et à chaque appel `/mcp`.

## Outils MCP

Treize outils couvrent l'agenda, les tâches de calendrier et les tâches de projet : sept en lecture, six en écriture. Chaque outil porte les annotations MCP `readOnlyHint` ou `destructiveHint`.

| Outil | Entrées principales | Équivalent cmem2 | Type | Phase |
| - | - | - | - | - |
| `list_calendars` | aucune | `GET /calendars` | Lecture | 1 |
| `list_events` | `start`, `end`, `calendar_id?` | expansion d'occurrences ICS (B3), pas `AssistantTools::listEvents` | Lecture | 1 |
| `get_event` | `calendar_id`, `event_id` | `GET /calendars/{id}/events/{eventId}` | Lecture | 1 |
| `search_events` | `query`, `start?`, `end?` | nouveau : `LIKE` sur titre et lieu dans `calendar_events` | Lecture | 1 |
| `get_freebusy` | `start`, `end` | `GET /calendars/{id}/freebusy` | Lecture | 1 |
| `list_projects` | aucune | `GET /projets/projects` (projets possédés, C7) | Lecture | 1 |
| `list_tasks` | `status?`, `due_after?`, `due_before?`, `search?`, `calendar_id?`, `project?` (`none` par défaut, id de projet ou `all`) | requête dérivée d'`AssistantTools` `list_tasks`, élargie aux calendriers partagés (C3) et aux tâches de projet (C7) | Lecture | 1 |
| `create_event` | `title`, `start`, `end` ou `duration`, `all_day?`, `location?`, `description?`, `recurrence_rule?`, `calendar_id?` | `POST /calendars/{id}/events` | Écriture | 3 |
| `update_event` | `calendar_id`, `event_id`, champs modifiés | `PUT /calendars/{id}/events/{eventId}` | Écriture | 3 |
| `delete_event` | `calendar_id`, `event_id` | `DELETE /calendars/{id}/events/{eventId}` (corbeille 30 jours) | Écriture, destructif | 3 |
| `create_task` | `title`, `due?`, `priority?`, `reminders?`, `calendar_id?` | `AssistantTools` `create_task` ; calendrier partagé seulement avec permission d'écriture ; jamais dans un calendrier de projet (phase 4) | Écriture | 3 |
| `update_task` | `task_id`, champs modifiés, `reminders?` | `AssistantTools` `update_task` et `set_reminder` | Écriture | 3 |
| `delete_task` | `task_id` | suppression douce directe (B2), corbeille 30 jours | Écriture, destructif | 3 |

Règles communes :

- **Dates :** heure locale de l'usager (`AssistantTools::userTimezone()`), format `YYYY-MM-DDTHH:MM` ou `YYYY-MM-DD`. Chaque réponse rappelle le fuseau utilisé.
- **Schémas :** dérivés d'`AssistantTools::definitions()` par `toMcpSchema()` (B5).
- **Volume :** au plus 50 éléments par réponse, intervalle de 62 jours au plus pour `list_events`.
- **Réponse :** texte court lisible plus `structuredContent` (JSON) avec les identifiants.
- **Laissés de côté au début :** participants (`attendees`), suppression définitive (`/hard`), modification d'une seule occurrence récurrente, journaux, écriture des tâches de projet (phase 4).

## Sécurité

La règle de base vient d'`AssistantTools` : l'identité vient toujours du jeton, jamais des paramètres envoyés par Claude.

- **Droits par outil :** un jeton sans `calendar.write` ne voit pas les outils d'écriture dans `tools/list` et reçoit une erreur s'il les appelle.
- **Propriété :** chaque `calendar_id`, `event_id`, `task_id` ou `project_id` passe par la même vérification que l'API (propriétaire ou partage avec droit suffisant). Sinon, réponse « introuvable ».
- **Chiffrement de bout en bout :** une tâche ou un journal avec `enc_alg` n'est jamais renvoyé en clair, jamais réécrit, jamais cherché.
- **Suppressions douces seulement :** corbeille de 30 jours ; aucune route `/hard` exposée.
- **Texte écrit par d'autres :** descriptions d'agendas partagés ou importés renvoyées comme données, tronquées (2 000 caractères).
- **Journal d'audit :** `mcp_audit` garde l'usager, le client, l'outil, les identifiants touchés et l'heure, sans le contenu.
- **Révocation :** `POST /oauth/revoke` (RFC 7009) + `GET/DELETE /oauth/clients` pour la page « Applications connectées » de `cmem_web` (B11).
- **Loi 25 :** consentement explicite (modèle `/assistant/consent`), cascade à la suppression de compte et export (B8).
- **Réseau :** limite de débit par jeton sur `/mcp` (B7), par IP sur `/oauth/register` et `/oauth/token`. Restriction optionnelle de `/mcp` à `160.79.104.0/21`.
- **Pas de JWT cmem2 côté Claude :** en dev seulement, `MCP_DEV_ALLOW_JWT=true` accepte un JWT ; avec `APP_ENV=production` la variable est ignorée (seuls les jetons OAuth passent) et le plugin journalise une erreur au chargement.

## Phases

Chaque phase = une version mineure cmem2 avec entrée au `CHANGELOG.md`, doc `docs/docs-api/mcp/` (`GUIDE.md`, `API_MCP_ENDPOINTS.json`), ligne dans `docs/entrypoints.md`, et mise à jour de `CLAUDE.md` (table des modules, liste des tests).

### Phase 0 — Décisions (bloquante)

- **Actions :** trancher C1 à C6 (section « Choix »).
- **Enjeux :** C3 et C6 changent le modèle de données et le partage avec `cmem_web`.
- **Tests :** aucun.
- **Terminée quand :** chaque choix est noté dans ce plan et dans sa tâche cmem.

### Phase 1 — Squelette et lecture

- **Actions :** plugin `src/mcp/` + `plugin.json` + `.env.example` (`MCP_ENABLED`, `MCP_DEV_ALLOW_JWT`) ; `POST /mcp` JSON-RPC (5 méthodes), `GET`/`DELETE` → 405 ; `ActionLogger` extrait d'`AssistantTools` (B1) ; `toMcpSchema()` (B5) ; sept outils en lecture avec expansion des récurrences (B3), calendriers possédés et partagés (C3), tâches de projet en lecture (C7) ; clé de module `mcp` (B6) ; limite de débit par usager (B7) ; accès dev par JWT avec garde-fou prod.
- **Enjeux :** ne rien casser dans l'assistant (refactor B1) ; récurrences correctes dans le fuseau de l'usager.
- **Tests :** `private/tests/test_mcp.php` (initialize, tools/list, chaque outil lecture, 401 + en-tête, tâche chiffrée masquée, calendrier d'un autre usager refusé, calendrier partagé lu, tâche d'un calendrier partagé listée, tâche de projet listée avec `project=all` et absente par défaut, projet d'un autre usager refusé, événement récurrent présent, grant absent → refus) ; `test_assistant.php` vert ; MCP Inspector en local.
- **Terminée quand :** suite complète verte sur dev et Inspector lit l'agenda en local.

### Phase 2 — OAuth

- **Actions :** migration `docs/AAAAMMJJ_mcp_oauth.sql` (STOP : confirmation avant application) ; `/.well-known/*` (deux chemins, B10) ; `/oauth/register`, `/oauth/authorize` (OTP + consentement), `/oauth/token` (code + rafraîchissement rotatif ; scopes de lecture seulement, C2), `/oauth/revoke`, `GET/DELETE /oauth/clients` ; cascade suppression compte + export (B8) ; cron de purge (B9).
- **Enjeux :** conformité exacte aux exigences Claude (sinon « Couldn't reach the MCP server ») ; aucun JWT cmem2 exposé.
- **Tests :** PKCE refusé avec mauvais `code_verifier`, URL de retour hors liste refusée, rotation + réutilisation d'un ancien jeton → famille révoquée, code réutilisé refusé, scopes respectés, compte suspendu refusé ; `test_account_deletion` et `test_user_export` étendus ; parcours OAuth de l'Inspector ; Claude Duet branché sur `dev-cmem2` (B12).
- **Terminée quand :** Claude Duet connecté à dev répond « Qu'est-ce que j'ai demain ? », puis connexion vérifiée en prod après déploiement.

### Phase 3 — Écriture

- **Actions :** six outils en écriture, droits `*.write` demandés par une seconde autorisation (C2), `mcp_audit` alimenté, `delete_task` direct en suppression douce (B2) ; directive vers `cmem_web` pour la page « Applications connectées » (B11).
- **Enjeux :** pas d'écriture sur tâche chiffrée ; confirmation laissée à Claude via `destructiveHint`.
- **Tests :** chaque outil écriture, refus sans `*.write`, audit sans contenu, suppression → corbeille.
- **Terminée quand :** un événement créé par Claude apparaît dans Cmemweb et sa suppression le met à la corbeille.

### Phase 4 — Extensions

- Écriture des tâches de projet (création, hiérarchie, dépendances via `GraphValidator`) — B4, priorité de la phase ; la lecture est livrée en phase 1 (C7).
- CIMD en plus de DCR.
- Modification d'une occurrence d'un événement récurrent.
- Liens croisés (`/links`).

## Maintenances à prévoir

- Suivre l'évolution de la spec MCP (`MCP-Protocol-Version`) et des exigences connecteurs Claude.
- Rétention et purge de `mcp_audit` et des jetons (cron B9).
- Garder `toMcpSchema()` en phase avec `AssistantTools::definitions()`.
- Doc `docs/docs-api/mcp/` et `docs/entrypoints.md` à chaque nouvel outil.

## Tests

1. **Tests cmem2 :** `private/tests/test_mcp.php` (et `test_mcp_oauth.php` en phase 2) sur le modèle `callNewApi`, ajoutés à `run_all_tests.php` et à `CLAUDE.md`.
2. **MCP Inspector en local :** `composer serve`, puis `npx @modelcontextprotocol/inspector`, transport Streamable HTTP, `http://localhost:8080/mcp`. Phase 1 : JWT de dev ; phase 2 : parcours OAuth de l'Inspector.
3. **Claude Duet :** sur `https://dev-cmem2.journauxdebord.com/mcp` (Paramètres > Connecteurs > Ajouter un connecteur personnalisé), se connecter, demander « Qu'est-ce que j'ai cette semaine ? ». En cas d'échec, vérifier d'abord le `401` et son `resource_metadata` ([dépannage](https://claude.com/docs/connectors/building/troubleshooting)).

## Choix à trancher

- [x] **C1 — Connexion sur la page OAuth :** **OTP par courriel seulement** (décidé 2026-12-12).
- [x] **C2 — Écriture dès la première connexion :** **non** — la phase 2 n'offre que les scopes de lecture ; `*.write` est demandé par une seconde autorisation après la phase 3 (décidé 2026-12-12).
- [x] **C3 — Calendriers visibles :** **possédés + partagés**, pour les événements comme pour les tâches de calendrier ; écriture dans un calendrier partagé seulement avec permission d'écriture du partage. Le consentement mentionne que des données partagées par d'autres seront envoyées à Claude (décidé 2026-12-12).
- [x] **C4 — Adresse du serveur :** **`/mcp` sur l'hôte de l'API** (décidé 2026-12-12).
- [x] **C5 — SDK :** **JSON-RPC écrit à la main**, sans dépendance (décidé 2026-12-12).
- [x] **C6 — Rendu des pages authorize/consentement :** **HTML servi par cmem2**, autonome dans `src/mcp/` (décidé 2026-12-12).
- [x] **C7 — Tâches de projet :** **lecture dès la phase 1** (`list_projects`, filtre `project` de `list_tasks`) ; écriture en phase 4 (décidé 2026-12-12).
