# Release v2.27.0 — cmem2_API

## Résumé

Prépare la release `v2.27.0` de **cmem2_API**. Cette PR fige l'état du dépôt pour
produire les artefacts de publication et poursuivre le développement ensuite.

Contenu principal :

- Lien compte ↔ application (directive cmem #557 de XMGame) : `app_id` à la connexion,
  `GET /users/me/apps`, délier `DELETE /users/me/apps/{app_id}` (ne supprime jamais le
  compte), `items.app_id`, export `GET /users/me/export`, script de rattrapage.
- Défense anti-bot du login et de l'inscription (tasks #539, #540, #550) : login à temps
  constant, tri de risque, création différée du compte OTP, filtre et limites d'inscription.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.27.0] — 2026-11-29`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION=2.27.0` dans `.env.example` ; `.env` serveur via
      `private/utilitaires/`)
- [x] `CHANGELOG.md` mis à jour
- [x] `docs/v-2-27-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-27-0/RELEASE_NOTES.md` rempli et sauvegardé
- [ ] `PLAN_*.md` associés déplacés dans `docs/v-2-27-0/` — non : `PLAN_login-bot-defense*.md`
      reste dans `docs/` (phase 3 CAPTCHA non faite) ; le plan #557 vit dans cmemweb
      (#560-#568)
- [x] Suite complète : dev 0 échec ; local = échecs connus de l'environnement local seulement
- [ ] Reviewer assigné

---

## Checklist API PHP

- [ ] Migrations SQL appliquées (`docs/v-2-27-0/20261128_login_risk_indexes.sql`,
      `20261129_app_links.sql`) — avant le code
- [ ] `composer install --no-dev --optimize-autoloader` exécuté sur le serveur (`deploy.ps1`)
- [ ] Endpoint `/health` répond `version: 2.27.0`
- [ ] Rattrapage des liens : dry-run relu, puis `--apply`

Détail : `docs/v-2-27-0/2.27.0_PRODUCTION.md`.

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, tagger le commit :
  `git tag -a v2.27.0 -m "Release v2.27.0"` puis `git push origin v2.27.0`.
- Pour un **hotfix** : utiliser `git cherry-pick` vers `main` plutôt qu'un
  merge direct (voir `C:\code\PRIVATE-DATA\ancrage_versions\version_anchor.md` §4).
