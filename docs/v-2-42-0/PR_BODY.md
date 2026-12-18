# Release v2.42.0 — cmem2_API

## Changements cassants

Ils ne touchent que Traque.

- `POST /traque/players/create` exige 16 ans, quel que soit le mode d'inscription (#916). Si le
  compte n'a pas de date de naissance, le champ `birthdate` (`YYYY-MM-DD`) est requis, puis
  enregistré au compte. Codes 422 : `birthdate_required`, `invalid_birthdate`, `age_restriction`.
  Les personnages déjà créés ne sont pas recontrôlés.
- `POST /traque/monsters/{id}/respawn` est réservé au rôle `traque_admin`, 403 sinon (#919).

## Ajouté

- `GET /traque/roles/me` : rôles Traque actifs de l'usager connecté (#915).
- Rôle `traque_admin` : `/traque/admin/players` (liste, recherche, détail, correction) et
  `/traque/admin/monsters` (création, lecture, modification, suppression) (#915).

## Modifié

- `GET /traque/monsters/nearby` lit le niveau du personnage en base. `X-Player-Level` est ignoré :
  ne plus l'envoyer (#914).
- `POST /users/register` refuse une `birthdate` inexistante (`2000-02-31`) ou future.

Aucune migration. Le code est déjà sur `main` (`c1ea11c`) et en prod depuis le 2026-12-18 14:21 :
cette PR porte le numéro de version et les documents de release.

## Tests

- [x] Suite complète sur dev : 103 fichiers, 0 échec (2026-12-18), avant le verrou de `respawn`.
- [x] Après ce verrou, suites Traque sur dev : 387/387.

## Déploiement

Voir `docs/v-2-42-0/2.42.0_PRODUCTION.md`.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
