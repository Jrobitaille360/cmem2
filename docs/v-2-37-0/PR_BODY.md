# Release v2.37.0 — cmem2_API

## Résumé

Prépare la release `v2.37.0` de **cmem2_API** (directives pomodoro #774, #775, #776) :

- Compteurs `estimated_pomodoros` / `completed_pomodoros` sur les tâches de calendrier et de
  projet (en clair, `400` si invalides, export `.ics` en `X-POMODORO-*`).
- Chiffrement e2e des tâches de projet : `enc_alg` / `enc_iv` sur `/projets/*`, même contrat
  que les VTODO ; `export.ics` de projet avec libellé générique.
- Casse snake_case sur `/projets/*`, alignée sur les VTODO ; double casse pendant la
  transition, camelCase déprécié (retrait annoncé par directives #783 et #784).

Migration `20261213_calendar_todos_pomodoros.sql` (ajout de deux colonnes nullables)
intégrée dans `docs/v-2-37-0/build_DB-v-2.37.0.sql` et déplacée dans `docs/v-2-37-0/`.
Appliquée en dev ; en prod, à appliquer **avant** le déploiement du code.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.37.0] — 2026-12-13`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, feuille de route, schéma courant
- [x] `docs/v-2-37-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-37-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4847/4847 sur dev (2026-12-13)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] Migration `20261213_calendar_todos_pomodoros.sql` appliquée en prod **avant** le code
      (voir `2.37.0_PRODUCTION.md`)
- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Endpoint `/health` répond `version: 2.37.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.37.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
