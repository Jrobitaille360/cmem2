# Guide — Serveur MCP (Claude)

Serveur [Model Context Protocol](https://modelcontextprotocol.io) de cmem2 : il permet à Claude de lire l'agenda, les tâches et les projets d'un usager Cmemweb. Plan : `docs/PLAN_mcp_cmemweb.md` (tâche racine cmem #703).

> **État : lecture et écriture.** Claude se connecte par OAuth 2.1 (phase 2). L'écriture des événements et des tâches (phase 3), y compris les tâches de projet (phase 4), n'est accordée que si l'usager coche la case « Modifications » de la page de consentement. En dev, un JWT cmem2 est aussi accepté, en lecture seule (`MCP_DEV_ALLOW_JWT=true`, ignoré en production).

## Adresse et transport

- `POST /mcp` sur l'hôte de l'API (dev : `https://dev-cmem2.journauxdebord.com/mcp`).
- HTTP « streamable » **sans état** : chaque `POST` porte un seul message JSON-RPC 2.0 et reçoit une réponse `application/json`. Pas de flux SSE, pas d'en-tête `Mcp-Session-Id`, pas de lot.
- `GET /mcp` et `DELETE /mcp` → `405` (`Allow: POST`).
- Versions du protocole : `2025-11-25`, `2025-06-18`, `2025-03-26`. `initialize` renvoie la version demandée si elle est prise en charge, sinon la plus récente. Un en-tête `MCP-Protocol-Version` inconnu → `400`.
- Notification (message sans `id`, dont `notifications/initialized`) ou réponse du client → `202` sans corps.

## Prérequis

| Condition | Sinon |
| - | - |
| `MCP_ENABLED=true` sur le serveur | `404` |
| `Authorization: Bearer <jeton>` valide : jeton d'accès OAuth (`cmo_at_…`) actif et émis pour cette ressource, ou JWT de dev | `401` + `WWW-Authenticate: Bearer resource_metadata=".../.well-known/oauth-protected-resource"` |
| Compte approuvé | `403` `ACCOUNT_PENDING` / `ACCOUNT_SUSPENDED` |
| Module `mcp` coché (`user_module_grants`) **et** activé (`PATCH /modules/mcp {"app_id": "cmemweb", "enabled": true}`) | `403`, `error.data.code` = `MODULE_NOT_AVAILABLE` |
| 120 requêtes par minute et par usager au plus (`MCP_RATE_LIMIT_PER_MINUTE`) | `429` + `Retry-After: 60`, `error.data.code` = `RATE_LIMITED` |
| En-tête `Origin` absent, ou dans `ALLOWED_ORIGINS` / `MCP_ALLOWED_ORIGINS` | `403` |

La limite de débit est comptée par usager, pas par IP : tout le trafic de Claude sort des mêmes adresses.

## Méthodes JSON-RPC

| Méthode | Résultat |
| - | - |
| `initialize` | `protocolVersion`, `capabilities.tools`, `serverInfo` (`cmemweb`), `instructions` |
| `ping` | `{}` |
| `tools/list` | Les outils permis par les scopes du jeton (sept avec `calendar.read` + `tasks.read`), avec `inputSchema` et `annotations` (`readOnlyHint: true`) |
| `tools/call` | `content` (texte : le JSON du résultat), `structuredContent` (objet), `isError` |

Erreurs JSON-RPC : `-32700` JSON invalide, `-32600` requête invalide (sans `jsonrpc: "2.0"`, lot, `id` invalide), `-32601` méthode inconnue, `-32602` outil inconnu, hors des scopes du jeton, ou `arguments` qui n'est pas un objet. Une erreur pendant l'exécution d'un outil (date invalide, élément introuvable) revient en résultat `isError: true` avec un message en français, pour que Claude puisse corriger son appel.

## Outils (lecture)

Dates : heure locale de l'usager (`users.timezone`), format `YYYY-MM-DDTHH:MM`, ou `YYYY-MM-DD` pour une journée entière. Chaque réponse rappelle le fuseau (`timezone`). Une date de fin seule (`YYYY-MM-DD`) couvre toute la journée.

| Outil | Arguments | Renvoie |
| - | - | - |
| `list_calendars` | aucun | Calendriers possédés et partagés : `id`, `title`, `description`, `color`, `timezone`, `access` (`owner`, `shared_read`, `shared_write`) |
| `list_events` | `start`, `end`, `calendar_id?` | Occurrences (récurrences développées) : `event_id`, `calendar_id`, `title`, `start`, `end`, `all_day`, `location`, `recurring`, `occurrence_date`. 62 jours et 50 événements au plus (`truncated` sinon) |
| `get_event` | `calendar_id`, `event_id` | Détail : `description` (tronquée à 2 000 caractères), `location`, `meeting_link`, `recurrence_rule`, `status`, `event_timezone` |
| `search_events` | `query` (2 caractères au moins), `start?`, `end?` | Séries dont le titre ou le lieu contient le texte (50 au plus) |
| `get_freebusy` | `start`, `end` | Plages occupées (`start`, `end`, `all_day`, `calendar_id`), événements transparents exclus, 62 jours au plus |
| `list_tasks` | `status?`, `due_after?`, `due_before?`, `search?`, `calendar_id?`, `project?` | Tâches (50 au plus) : `id`, `title`, `description`, `encrypted`, `due`, `status`, `priority`, `percent_complete`, `calendar_id`, `project_id`, `parent_id` |
| `list_projects` | aucun | Projets possédés : `id`, `name`, `open_tasks` |
| `list_links` | `type` (`event`, `task`, `project`), `id` | Liens croisés de Cmemweb (`/links`, app `cmemweb`), entrants et sortants : `source` (`type`, `id`, `title`), `links[]` (`link_id`, `type` `event`/`task`/`project`, `id`, `title`, `direction`, `project_id` pour une tâche, `encrypted` + titre masqué pour une tâche chiffrée), `count`, `hidden_count` (liens vers contacts, fichiers, journaux… comptés mais jamais montrés) et `note`. Élément de l'usager seulement (portée owner-strict de `/links`) ; chaque type est filtré par le scope de lecture correspondant |

`list_tasks` — paramètre `project` :

- `none` (défaut) : tâches des calendriers visibles, sans les tâches de projet ;
- `all` : ajoute les tâches de tous les projets de l'usager ;
- identifiant numérique : seulement les tâches de ce projet (projet d'un autre usager → `isError`).

Sans `status`, les tâches `COMPLETED` et `CANCELLED` sont exclues.

## Outils (écriture)

Visibles seulement avec le scope correspondant (`calendar.write`, `tasks.write`). Annotations MCP : `readOnlyHint: false`, `destructiveHint: true` sur les suppressions.

| Outil | Arguments | Renvoie |
| - | - | - |
| `create_event` | `title`, `start`, `end?`, `duration_minutes?` (60 par défaut), `all_day?`, `calendar_id?`, `description?`, `location?`, `recurrence_rule?`, `notifications?` | `event` (même forme que `get_event`) |
| `update_event` | `calendar_id`, `event_id`, `title?`, `start?`, `end?`, `description?`, `location?`, `recurrence_rule?`, `notifications?`, `occurrence_date?` | `event` mis à jour ; avec `occurrence_date` : `event_id`, `calendar_id`, `occurrence` (`occurrence_date`, `title`, `start`, `end`, `all_day`, `location`, `description`) |
| `delete_event` | `calendar_id`, `event_id`, `occurrence_date?` | `deleted`, `event_id`, `calendar_id` ; avec `occurrence_date` : aussi `occurrence_date` et `note` |
| `create_task` | `title`, `due?`, `description?`, `priority?` (0 à 9), `notifications?`, et `calendar_id?` ou `project_id?` (+ `parent_id?`, `depends_on?`) | `task` (même forme que `list_tasks`, plus `notifications` ; tâche de projet : `depends_on`) |
| `update_task` | `task_id`, `title?`, `due?`, `status?`, `priority?`, `percent_complete?` (0 à 100 ; sans `status`, 100 → `COMPLETED`, 1 à 99 sur une tâche `NEEDS-ACTION` → `IN-PROCESS`), `description?`, `notifications?` ; tâche de projet : `parent_id?` (`null` = retirer), `depends_on?` | `task` mise à jour |
| `delete_task` | `task_id` | `deleted`, `task_id`, `calendar_id` (ou `project_id`) |

Règles :

- **Calendrier cible :** `calendar_id` doit être possédé ou partagé avec la permission `write` (`access` = `owner` ou `shared_write` dans `list_calendars`). Sans `calendar_id` : premier calendrier possédé. Jamais un calendrier caché de projet.
- **Horaires :** heure locale de l'usager ; l'événement est enregistré dans son fuseau. Une date seule = journée entière (fin = dernier jour inclus). Fin avant le début → `isError`. `update_event` sans `end` conserve la durée.
- **Récurrence :** `recurrence_rule` validée (RRULE RFC 5545). `update_event` et `delete_event` portent sur toute la série, sauf avec `occurrence_date` (date d'origine `YYYY-MM-DD` donnée par `list_events`, le RECURRENCE-ID) : seule cette occurrence est modifiée (`title`, `start`, `end`, `description`, `location` ; horaire saisi en heure de l'usager, rangé dans le fuseau de l'événement, durée conservée si seul `start` change) ou annulée (la série reste, pas de corbeille). L'occurrence garde sa date d'origine même déplacée. `recurrence_rule` et `notifications` avec `occurrence_date`, événement non récurrent, date hors de la série ou occurrence déjà annulée → `isError`. `mcp_audit` journalise `occurrence_date`.
- **Rappels (`notifications`) :** liste `[{type: EMAIL|DISPLAY, minutes_before}]`, mêmes règles que l'API ; `[]` = aucun rappel.
- **Effacer un champ :** chaîne vide pour `description`, `location`, `recurrence_rule` (`update_event`).
- **Tâches de projet (phase 4) :** projets possédés seulement (`list_projects`) ; `project_id` et `calendar_id` s'excluent. `parent_id` et `depends_on` (identifiants du même projet, lien fin → début ; la liste remplace l'ancienne, `[]` = aucune) sont réservés aux tâches de projet. Une écriture qui créerait une boucle (hiérarchie ou dépendances) est refusée et rien n'est écrit. Échéance stockée en UTC (contrat `projets`), toujours lue et écrite en heure locale par Claude.
- **Tâches refusées :** tâches chiffrées (`enc_alg`, toute écriture, suppression comprise), calendrier partagé en lecture, projet d'un autre usager.
- **Quota :** `create_task` respecte `max_tasks` (tâches de calendrier ; comme `POST /projets/projects/{id}/tasks`, pas de quota sur les tâches de projet).
- **Suppression :** douce, l'élément va à la corbeille (restaurable 30 jours dans Cmemweb).
- **Journal :** chaque appel d'outil d'écriture ajoute une ligne `mcp_audit` (`user_id`, `client_id`, `tool`, `target_ids` = identifiants touchés (`event_id` ou `task_id`, `calendar_id`, `project_id`), `status` `DONE` / `FAILED`) — jamais de titre, de lieu ni de description. Les lectures ne sont pas journalisées.

## Connexion OAuth 2.1 (Claude)

Dans Claude : Paramètres > Connecteurs > Ajouter un connecteur personnalisé, URL `https://cmem2.journauxdebord.com/mcp` (dev : `https://dev-cmem2.journauxdebord.com/mcp`). Claude fait le reste :

1. `POST /mcp` sans jeton → `401` et l'adresse des métadonnées.
2. `GET /.well-known/oauth-protected-resource` (aussi servi à `…/oauth-protected-resource/mcp`, RFC 9728) puis `GET /.well-known/oauth-authorization-server` (RFC 8414).
3. `POST /oauth/register` (DCR, RFC 7591) — ou, si le client publie un document de métadonnées, rien : son `client_id` est l'URL https de ce document (CIMD).
4. `GET /oauth/authorize` dans le navigateur de l'usager : connexion par code courriel (OTP), puis écran de consentement.
5. `POST /oauth/token` : code + `code_verifier` (PKCE S256) → jeton d'accès (1 h) et jeton de rafraîchissement (30 jours).
6. Chaque `POST /mcp` porte `Authorization: Bearer <jeton d'accès>`.

| Endpoint | Rôle |
| - | - |
| `GET /.well-known/oauth-protected-resource[/mcp]` | `resource` (URL de `/mcp`), `authorization_servers`, `scopes_supported` |
| `GET /.well-known/oauth-authorization-server` | `issuer`, endpoints, `code_challenge_methods_supported: ["S256"]`, grants, méthodes d'authentification du client |
| `POST /oauth/register` | Corps JSON. `redirect_uris` limitées à `https://claude.ai/api/mcp/auth_callback`, `https://claude.com/api/mcp/auth_callback` (`MCP_OAUTH_REDIRECT_URIS`) et `http://localhost` / `http://127.0.0.1` sur tout port et tout chemin (Claude Code, MCP Inspector). `token_endpoint_auth_method` : `none` (défaut), `client_secret_post` ou `client_secret_basic` (secret renvoyé une seule fois). `201` ; `400 invalid_redirect_uri` / `invalid_client_metadata` ; `429` au-delà de `MCP_OAUTH_REGISTER_PER_HOUR` par IP |
| CIMD (`client_id` = URL https) | Annoncé par `client_id_metadata_document_supported: true` (`MCP_CIMD_ENABLED`). À chaque `GET`/`POST /oauth/authorize`, cmem2 lit le document à l'URL du `client_id` : https avec chemin, sans fragment ni identifiants ; hôte résolu vers des IP publiques seulement (requête épinglée sur l'IP vérifiée, sans redirection, 5 s, 5 Ko). Le document doit porter `client_id` identique à son URL, `redirect_uris` (1 à 10, même liste fermée que la DCR), `token_endpoint_auth_method` `none` (client public, aucun secret). Le client est rangé sous un identifiant interne `cmd_…` (affiché dans `/oauth/clients`, nom suivi de l'hôte, ex. « Claude (claude.ai) ») ; `/oauth/token` et `/oauth/revoke` acceptent l'URL comme `client_id`. Document refusé ou inaccessible → page d'erreur `400`. Lectures limitées par IP comme la DCR |
| `GET /oauth/authorize` | Page HTML servie par cmem2. Client ou `redirect_uri` invalide : page d'erreur `400`, sans redirection. Autres erreurs : redirection avec `error` (`unsupported_response_type`, `invalid_request` si PKCE S256 absent, `invalid_scope`, `invalid_target` si `resource` n'est pas l'URL de `/mcp`) et `state` |
| `POST /oauth/authorize` | Formulaire de la page : paramètres de la demande, `session_token` (JWT obtenu par `/auth/verify-code`), `decision` (`allow` / `deny`), `grant_write=1` si la case « Modifications » est cochée. Refus → `error=access_denied`. Compte non approuvé ou module `mcp` non coché → page `403`, aucun code. Accord → active le module `mcp` et redirige avec `code`, `state` et `iss` (RFC 9207) |
| `POST /oauth/token` | `application/x-www-form-urlencoded`. `authorization_code` : `code`, `redirect_uri`, `code_verifier`, `client_id` (ou authentification du client). `refresh_token` : rotation à chaque usage. Réponse `access_token`, `token_type: Bearer`, `expires_in: 3600`, `refresh_token`, `scope`, `Cache-Control: no-store`. Erreurs `invalid_grant`, `invalid_client` (`401`), `unsupported_grant_type`, `invalid_scope`, `invalid_target` |
| `POST /oauth/revoke` | RFC 7009 : `token`, `token_type_hint`, client. Toujours `200`. Un jeton de rafraîchissement révoque toute sa famille |
| `GET /oauth/clients` | JWT de l'usager. Applications connectées : `client_id`, `client_name`, `scopes`, `connected_at`, `last_used_at` |
| `DELETE /oauth/clients/{client_id}` | JWT de l'usager. Révoque tous ses jetons pour ce client ; `404` si aucun jeton actif |

Scopes : `calendar.read` (5 outils d'agenda), `tasks.read` (`list_tasks`, `list_projects`), l'un ou l'autre pour `list_links`, `calendar.write` (`create_event`, `update_event`, `delete_event`), `tasks.write` (`create_task`, `update_task`, `delete_task`), `offline_access`. Sans `scope` : lecture + `offline_access`, jamais l'écriture. Un scope d'écriture demandé s'affiche sur la page de consentement comme une case « Modifications » décochée par défaut (décision C2) : non cochée, le jeton est émis sans les scopes d'écriture (le champ `scope` de la réponse de `/oauth/token` le dit). Au moins un scope de lecture est exigé.

Sécurité des jetons :

- jetons opaques ; seule leur empreinte SHA-256 est stockée ;
- code d'autorisation : usage unique, 10 minutes ; le rejouer révoque les jetons déjà émis avec lui ;
- rafraîchissement rotatif : réutiliser un ancien jeton révoque toute la famille (vol présumé) ;
- compte supprimé, suspendu ou sans module `mcp` : jetons refusés au prochain appel ou rafraîchissement ;
- le JWT de 15 jours de cmem2 n'est jamais remis à Claude : il sert seulement à la page de consentement, dans le navigateur de l'usager.

Données (Loi 25) : l'export du compte (`GET /users/me/export`) contient les sections `oauth_tokens` (sans empreintes) et `mcp_audit`. La suppression du compte efface codes, jetons et journal (cascade). Le cron `src/cron/cleanup.php` purge chaque jour les codes et jetons expirés ou révoqués depuis plus d'un jour, les clients inutilisés depuis 30 jours et le journal au-delà de `MCP_AUDIT_RETENTION_DAYS`.

## Ce que Claude voit

- **Calendriers :** ceux de l'usager et ceux partagés avec lui (directement ou par un groupe). Jamais les calendriers publics d'autres usagers, ni les calendriers cachés des projets.
- **Tâches de projet :** projets possédés seulement.
- **Tâches chiffrées de bout en bout** (`enc_alg`) : titre remplacé par un texte fixe, description absente, jamais cherchées.
- **Texte écrit par d'autres** (descriptions de calendriers et d'événements partagés) : renvoyé comme donnée, tronqué à 2 000 caractères.

## Configuration (.env)

| Variable | Défaut | Rôle |
| - | - | - |
| `MCP_ENABLED` | `false` | Sert `/mcp` (sinon `404`) |
| `MCP_DEV_ALLOW_JWT` | `false` | Accepte un JWT cmem2 sur `/mcp`. Ignoré quand `APP_ENV=production` |
| `MCP_RATE_LIMIT_PER_MINUTE` | `120` | Requêtes par usager et par minute |
| `MCP_ALLOWED_ORIGINS` | `https://claude.ai,https://claude.com` | Origines navigateur admises en plus de `ALLOWED_ORIGINS` |
| `MCP_OAUTH_REDIRECT_URIS` | `https://claude.ai/api/mcp/auth_callback,https://claude.com/api/mcp/auth_callback` | URL de retour exactes admises à l'enregistrement (en plus du loopback `http://localhost` / `127.0.0.1`) |
| `MCP_OAUTH_REGISTER_PER_HOUR` | `100` | Enregistrements DCR, et lectures de documents CIMD, par IP et par heure |
| `MCP_CIMD_ENABLED` | `true` | Accepte un `client_id` en URL de document de métadonnées (CIMD) |
| `MCP_OAUTH_TOKEN_PER_MINUTE` | `300` | Appels `/oauth/token` par IP et par minute |
| `MCP_AUDIT_RETENTION_DAYS` | `365` | Rétention du journal `mcp_audit` |

## Essai local

```bash
composer serve
npx @modelcontextprotocol/inspector
```

Dans l'Inspector : transport « Streamable HTTP », URL `http://localhost:8080/mcp`. Soit en-tête `Authorization: Bearer <JWT de dev>`, soit le parcours OAuth de l'Inspector (bouton « Open Auth Settings »).

Exemple brut :

```bash
curl -s http://localhost:8080/mcp \
  -H "Authorization: Bearer $JWT" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"list_events","arguments":{"start":"2026-12-14","end":"2026-12-20"}}}'
```
