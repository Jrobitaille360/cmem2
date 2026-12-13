# Release v2.36.0 — cmem2_API

## Résumé

Prépare la release `v2.36.0` de **cmem2_API** :

- **BREAKING** — retrait de l'alias `POST /pomo/support` (404) et de la table vide
  `pomo_support_requests` (directive pomodoro #758). La PWA Pomodoro utilise `POST /support`.
  Plugin pomo 4.0.0.
- Correction : le document de métadonnées CIMD de Claude est accepté (grant types en trop
  ignorés). La connexion de Claude échouait en prod depuis v2.35.0.

Migration `20261212_drop_pomo_support_requests.sql` intégrée dans
`docs/v-2-36-0/build_DB-v-2.36.0.sql` et déplacée dans `docs/v-2-36-0/`. Appliquée en dev ;
en prod, à appliquer juste après le déploiement du code.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.36.0] — 2026-12-12`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, feuille de route, schéma courant
- [x] `docs/v-2-36-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-36-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4681/4681 sur dev (2026-12-12)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Migration `20261212_drop_pomo_support_requests.sql` appliquée en prod
      (voir `2.36.0_PRODUCTION.md`)
- [ ] Endpoint `/health` répond `version: 2.36.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.36.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
