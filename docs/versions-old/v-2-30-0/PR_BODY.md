# Release v2.30.0 — cmem2_API

## Résumé

Prépare la release `v2.30.0` de **cmem2_API**. Fixe l'état livré en continu depuis la v2.29.0 :

- Plugin `carte_ouverte` : `GET /carte/couches` et `GET /carte/fiche` publics (#595), limite
  officielle de Mascouche (#602), services à proximité écoles / santé / épiceries (#613),
  `sources_liees` dans la provenance (#625).
- Plugin `app_words` : listes de mots validés par application, ajouts invités revérifiés sur
  Wiktionary, modération admin (#600).
- Application `carteouverte` reconnue (favoris chiffrés de bout en bout, #615).
- Résumé quotidien par courriel de l'Assistant et `users.timezone_mode` (#589).
- Correctif : `POST /users/avatar` n'efface plus le fuseau.

Migrations (déjà appliquées sur dev et prod) intégrées dans
`docs/v-2-30-0/build_DB-v-2.30.0.sql` et déplacées dans `docs/v-2-30-0/`.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.30.0] — 2026-12-04`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, modules carte ouverte / app words / assistant, schéma courant
- [x] `docs/v-2-30-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-30-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] `PLAN_*.md` associés : `PLAN_login-bot-defense*.md` restent dans `docs/` (phase 4 encore
      ouverte)
- [x] Tests : suite complète 4010/4010 sur dev (2026-12-04)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [x] Migrations SQL appliquées : 5, sur dev et prod (voir `2.30.0_PRODUCTION.md`)
- [ ] Endpoint `/health` répond `version: 2.30.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`, fonctionnalités)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.30.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
