# Release v2.41.1 — cmem2_API

## Résumé

- Puzzle, parties partagées : `image_label` suit `Accept-Language` (fr, en, es, de, pt, repli sur
  le français) dans `GET /v2/puzzle/shared` et `POST /v2/puzzle/shared/join` (directive puzzle #902).
- `completion` ne vaut 100 que lorsque toutes les pièces sont verrouillées : arrondi vers le bas,
  199 pièces sur 200 donnent 99 (#902).

Aucune migration.

## Tests

- [x] `test_puzzle_shared_blocks.php` sur dev : 91/91, dont 13 nouveaux (écrits avant le correctif,
      en échec avant lui).
- [x] `test_puzzle_shared_link`, `share`, `free_access`, `admin` sur dev : aucun échec.
- [x] Suite complète sur dev : 5369/5369, 0 échec (2026-12-17).

## Déploiement

Voir `docs/v-2-41-1/2.41.1_PRODUCTION.md`.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
