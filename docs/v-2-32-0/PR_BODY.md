# Release v2.32.0 — cmem2_API

## Résumé

Prépare la release `v2.32.0` de **cmem2_API** :

- `pomo` v2.0.0 (#690) : backend de la PWA Pomodoro — `app_id` `pomodoro`, CORS,
  `POST /pomo/support`, synchronisation « local d'abord » des sessions, tâches et paramètres
  (ids client, delta `?since=`, tombstones, `If-Unmodified-Since`), export Loi 25.
- `quiz` (#676) : temps restant calculé par le serveur.

Migrations intégrées dans `docs/v-2-32-0/build_DB-v-2.32.0.sql` et déplacées dans
`docs/v-2-32-0/` ; toutes deux déjà appliquées en dev et en prod.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.32.0] — 2026-12-10`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, endpoints Pomo, schéma courant
- [x] `docs/v-2-32-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-32-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4232/4234 sur dev (2026-12-10 ; 2 échecs hors périmètre : réponse LLM de l'assistant, données travaux de la carte)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [x] Migrations appliquées en prod (voir `2.32.0_PRODUCTION.md`)
- [ ] Endpoint `/health` répond `version: 2.32.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.32.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
