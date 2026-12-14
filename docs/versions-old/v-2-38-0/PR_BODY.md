# Release v2.38.0 — cmem2_API

## Résumé

Prépare la release `v2.38.0` de **cmem2_API** :

- Sessions Pomo liées à une tâche cmemweb : champ `cmemTaskKey` (`project:<id>` /
  `todo:<id>`, nullable, motif vérifié sur la valeur brute, `422` sinon) sur `/pomo/sessions`
  (directive pomodoro #778).

Migration `20261213_pomo_sessions_cmem_task_key.sql` (ajout d'une colonne nullable)
intégrée dans `docs/v-2-38-0/build_DB-v-2.38.0.sql` et déplacée dans `docs/v-2-38-0/`.
Appliquée en dev ; en prod, à appliquer **avant** le déploiement du code.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.38.0] — 2026-12-13`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, feuille de route, schéma courant
- [x] `docs/v-2-38-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-38-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4871/4871 sur dev (2026-12-13)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] Migration `20261213_pomo_sessions_cmem_task_key.sql` appliquée en prod **avant** le code
      (voir `2.38.0_PRODUCTION.md`)
- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Endpoint `/health` répond `version: 2.38.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.38.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
