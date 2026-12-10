# Release v2.31.0 — cmem2_API

## Résumé

Prépare la release `v2.31.0` de **cmem2_API** :

- `carte_ouverte` : section « Territoire » de la fiche et import des limites administratives
  (#652), vagues régionales jusqu'au Québec complet (#635–#644), préfiltre par rectangle
  englobant indexé (fin de l'erreur 1207), fiche en WKB (correctif `500` en prod).
- `carte_ouverte` phase 9 (#670) : travaux routiers de 6 sources et projets du PQI, ingestion
  par cron, `couches.travaux` / `couches.projets_pqi` dans la fiche, nouvelle route
  `GET /carte/travaux` (GeoJSON brut, gzip).
- `app_id` `kestyon` reconnu (#668).

Migrations intégrées dans `docs/v-2-31-0/build_DB-v-2.31.0.sql` et déplacées dans
`docs/v-2-31-0/` ; `20261207_carte_travaux.sql` reste à appliquer en prod.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.31.0] — 2026-12-07`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, carte ouverte, schéma courant
- [x] `docs/v-2-31-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-31-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4144/4144 sur dev (2026-12-07)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Migration `20261207_carte_travaux.sql` appliquée en prod (voir `2.31.0_PRODUCTION.md`)
- [ ] Endpoint `/health` répond `version: 2.31.0`
- [ ] Cron `import_travaux.php` installé sur dev et prod

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`, fonctionnalités)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.31.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
