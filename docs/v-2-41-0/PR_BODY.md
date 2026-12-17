# Release v2.41.0 — cmem2_API

## Résumé

- Parties puzzle par lien, sans compte, jusqu'à 6 joueurs : invitation de 48 h, réglages de partie,
  blocs de pièces pris et posés d'un coup (directives puzzle #897 et #898).
- Admin puzzle : miniature de thème remplaçable, noms en allemand et en portugais, effacement d'un
  nom, contenus inactifs visibles (directive puzzle #899).
- `backup/claim` rend la sauvegarde la plus récente des autres appareils du compte.
- Correctif : dates puzzle décalées de 5 h.

Deux migrations, à appliquer avant le code : `20261217_puzzle_shared_players.sql` (à rejouer après le
déploiement) et `20261217_puzzle_translations_de_pt.sql`.

## Tests

- [x] Suite complète sur dev : 5249/5271 (2026-12-17). Les 22 échecs suivent un redémarrage de MariaDB
      pendant l'exécution ; les trois fichiers touchés, relancés, passent (78/78, 23/23, 25/25).

## Déploiement

Voir `docs/v-2-41-0/2.41.0_PRODUCTION.md`.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
