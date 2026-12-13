# Release v2.35.0 — cmem2_API

## Résumé

Prépare la release `v2.35.0` de **cmem2_API** :

- Serveur MCP pour Claude, phase 4 (#733, #734) : écriture des tâches de projet
  (`project_id`, `parent_id`, `depends_on`), statut déduit de `percent_complete`,
  modification ou annulation d'une seule occurrence (`occurrence_date`), outil `list_links`
  (liens croisés), clients CIMD (`client_id` = URL du document de métadonnées).
- Corrections de récurrence : occurrence déplacée vers un autre jour par
  `PUT …/occurrences` (déplacement perdu) ; séries `COUNT` qui réapparaissaient après leur fin
  à l'expansion.

Aucune migration : `docs/v-2-35-0/build_DB-v-2.35.0.sql` est identique à v2.34.0.

## Formats publiés dans cette release

- [ ] Android — AAB (Play Store)
- [ ] Web — Flutter / Next.js / PHP
- [ ] Windows — Installateur Inno Setup
- [x] API — Déploiement serveur

## Changelog (résumé)

Voir `CHANGELOG.md` — section `## [2.35.0] — 2026-12-12`.

---

## Checklist commune

- [x] Version mise à jour (`APP_VERSION` dans `.env.example`, `.env.prod`, `.env.dev.online`)
- [x] `CHANGELOG.md` mis à jour
- [x] `README.md` : badge, feuille de route, schéma courant
- [x] `docs/v-2-35-0/PR_BODY.md` rempli et sauvegardé
- [x] `docs/v-2-35-0/RELEASE_NOTES.md` rempli et sauvegardé
- [x] Tests : suite complète 4679/4679 sur dev (2026-12-12)
- [ ] Reviewer assigné

## Checklist API PHP

- [ ] `composer install --no-dev` exécuté sur le serveur (par `deploy.ps1`)
- [ ] Requête de vérification des occurrences déplacées (voir `2.35.0_PRODUCTION.md`)
- [ ] Endpoint `/health` répond `version: 2.35.0`

## Checklist journauxdebord.com

- [ ] Fiche `cmem2-api` (item 25) mise à jour (`version`)

---

## Notes pour le release manager

- Après merge, créer le tag annoté `v2.35.0` sur `main` et le pousser.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
