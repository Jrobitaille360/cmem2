# Release v2.33.0 — cmem2_API

## Résumé

Prépare la release `v2.33.0` de **cmem2_API** :

- Support commun (#743) : `POST /support` pour toutes les applications JdB (`app_id`, `kind`,
  5 demandes/heure, table `support_requests`) ; `POST /pomo/support` devient un alias déprécié.
- `pomo` (#744, #749) : liens cmemweb sur les tâches — `cmemProjectId`, `cmemTaskId`,
  `cmemCalendarId` — et filtres `?cmemProjectId=` / `?cmemCalendarId=`.
- **BREAKING (pomo 3.0.0, #701)** : `POST /pomo/engagement` retiré (`404`), table
  `pomo_engagements` supprimée.

Migrations intégrées dans `docs/v-2-33-0/build_DB-v-2.33.0.sql` et déplacées dans
`docs/v-2-33-0/`. Toutes appliquées en dev ; en prod, seule
`20261212_pomo_tasks_cmem_calendar.sql` reste à appliquer avant le déploiement.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.33.0] — 2026-12-12`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, endpoints support et Pomo, schéma courant
- [x] `docs/v-2-33-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-33-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4324/4324 sur dev (2026-12-12)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Migration `20261212_pomo_tasks_cmem_calendar.sql` appliquée en prod (voir `2.33.0_PRODUCTION.md`)
- [ ] Endpoint `/health` répond `version: 2.33.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.33.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
