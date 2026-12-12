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

- [x] Suite complète verte sur dev : 4402/4402 (2026-12-12 10:20).
- [ ] Essai MCP Inspector en local (manuel : `npx @modelcontextprotocol/inspector`, JWT de dev).
