# RELEASE NOTES — cmem2_API v2.42.0

Traque web : âge minimum, administration, niveau du joueur lu par le serveur.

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

## Reporté

Le camelCase de `/projets/*` **fonctionne toujours**. Son retrait, annoncé pour v2.40.0 puis
v2.42.0, est reporté à v2.43.0.

Aucune migration. Aucun binaire : déploiement serveur de l'API.

Détails complets : `CHANGELOG.md`.
