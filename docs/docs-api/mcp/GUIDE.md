# Guide — Serveur MCP (Claude)

Serveur [Model Context Protocol](https://modelcontextprotocol.io) de cmem2 : il permet à Claude de lire l'agenda, les tâches et les projets d'un usager Cmemweb. Plan : `docs/PLAN_mcp_cmemweb.md` (tâche racine cmem #703).

> **Phase 1 (lecture, JWT de dev).** Le serveur n'accepte pour l'instant qu'un JWT cmem2, et seulement hors production (`MCP_DEV_ALLOW_JWT=true`). La connexion de Claude par OAuth 2.1 arrive en phase 2 ; l'écriture en phase 3.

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
| `Authorization: Bearer <jeton>` valide | `401` + `WWW-Authenticate: Bearer resource_metadata=".../.well-known/oauth-protected-resource"` |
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
| `tools/list` | Les sept outils ci-dessous, avec `inputSchema` et `annotations` (`readOnlyHint: true`) |
| `tools/call` | `content` (texte : le JSON du résultat), `structuredContent` (objet), `isError` |

Erreurs JSON-RPC : `-32700` JSON invalide, `-32600` requête invalide (sans `jsonrpc: "2.0"`, lot, `id` invalide), `-32601` méthode inconnue, `-32602` outil inconnu ou `arguments` qui n'est pas un objet. Une erreur pendant l'exécution d'un outil (date invalide, élément introuvable) revient en résultat `isError: true` avec un message en français, pour que Claude puisse corriger son appel.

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

`list_tasks` — paramètre `project` :

- `none` (défaut) : tâches des calendriers visibles, sans les tâches de projet ;
- `all` : ajoute les tâches de tous les projets de l'usager ;
- identifiant numérique : seulement les tâches de ce projet (projet d'un autre usager → `isError`).

Sans `status`, les tâches `COMPLETED` et `CANCELLED` sont exclues.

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

## Essai local

```bash
composer serve
npx @modelcontextprotocol/inspector
```

Dans l'Inspector : transport « Streamable HTTP », URL `http://localhost:8080/mcp`, en-tête `Authorization: Bearer <JWT de dev>`.

Exemple brut :

```bash
curl -s http://localhost:8080/mcp \
  -H "Authorization: Bearer $JWT" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"list_events","arguments":{"start":"2026-12-14","end":"2026-12-20"}}}'
```
