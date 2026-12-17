# Release v2.39.0 — cmem2_API

## Résumé

Prépare la release `v2.39.0` de **cmem2_API** :

- Temps prévu / réel des tâches en minutes : `estimated_minutes` / `actual_minutes`
  (`MEDIUMINT UNSIGNED NULL`) sur `/calendars/{id}/todos` et `/projets/*`, export/import JSON,
  export `.ics` (`X-ESTIMATED-MINUTES` / `X-ACTUAL-MINUTES`) (directive pomodoro #810).
- Compteurs `estimated_pomodoros` / `completed_pomodoros` dépréciés (toujours servis).
- Code mort ICS retiré (task #780).

Migration `20261214_calendar_todos_minutes.sql` (deux colonnes nullables) intégrée dans
`docs/v-2-39-0/build_DB-v-2.39.0.sql` et déplacée dans `docs/v-2-39-0/`. Appliquée en dev ;
en prod, à appliquer **avant** le déploiement du code.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.39.0] — 2026-12-14`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, feuille de route, schéma courant
- [x] `docs/v-2-39-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-39-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4956/4956 sur dev (2026-12-14)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] Migration `20261214_calendar_todos_minutes.sql` appliquée en prod **avant** le code
      (voir `2.39.0_PRODUCTION.md`)
- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Endpoint `/health` répond `version: 2.39.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.39.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
