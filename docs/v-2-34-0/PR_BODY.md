# Release v2.34.0 — cmem2_API

## Résumé

Prépare la release `v2.34.0` de **cmem2_API** :

- Serveur MCP pour Claude (#703), phases 1 à 3 : `POST /mcp` (lecture des calendriers,
  événements, tâches et projets ; écriture des événements et tâches de calendrier),
  OAuth 2.1 complet (DCR, PKCE, consentement OTP, rafraîchissement rotatif, révocation,
  applications connectées), journal `mcp_audit`, clé de module `mcp`.
- Calendriers (#755) : `hidden` par usager dans `GET /calendars`,
  `PUT|PATCH /calendars/{id}/preferences`.

Migrations intégrées dans `docs/v-2-34-0/build_DB-v-2.34.0.sql` et déplacées dans
`docs/v-2-34-0/`. Appliquées en dev ; en prod, à appliquer avant le déploiement du code.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.34.0] — 2026-12-12`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, endpoints MCP et préférences de calendrier, schéma courant
- [x] `docs/v-2-34-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-34-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4557/4557 sur dev (2026-12-12)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Migrations `20261212_module_mcp.sql`, `20261212_mcp_oauth.sql`,
      `20261212_calendar_user_prefs.sql` appliquées en prod (voir `2.34.0_PRODUCTION.md`)
- [ ] `MCP_ENABLED=true` dans `.env.prod`
- [ ] Endpoint `/health` répond `version: 2.34.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.34.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
