# RELEASE NOTES — cmem2_API v2.41.1

Correctif des parties puzzle partagées.

## Corrigé

- Puzzle, parties partagées : `image_label` suit `Accept-Language` (fr, en, es, de, pt, repli sur
  le français) dans `GET /v2/puzzle/shared` et `POST /v2/puzzle/shared/join` (directive puzzle #902).
- `completion` ne vaut 100 que lorsque toutes les pièces sont verrouillées : arrondi vers le bas,
  199 pièces sur 200 donnent 99 (#902).

Aucune migration. Aucun binaire : déploiement serveur de l'API.

Détails complets : `CHANGELOG.md`.
