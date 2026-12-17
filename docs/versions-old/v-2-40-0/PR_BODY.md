# Release v2.40.0 — cmem2_API

## Résumé

- Puzzle gratuit pour tous (directive puzzle #893) : thèmes, remplacement complet et sauvegarde
  ouverts à tout appareil enregistré, sans compte.
- Sécurité : `backup/claim` réservé au compte propriétaire du pseudonyme (**BREAKING**).
- Limites de débit : 30 sauvegardes par heure et par appareil, 30 nouveaux appareils anonymes
  par heure et par IP. Purge des sauvegardes sans compte après 180 jours d'inactivité.
- Comptes en attente : lien d'appareil, pseudonyme puzzle et parties partagées.
- Correctif : `GET /v2/puzzle/shared` répondait toujours `500`.

Aucune migration de base de données.

## Tests

- [x] Suite complète : 5159/5159 sur dev (2026-12-17)

## Déploiement

Voir `docs/v-2-40-0/2.40.0_PRODUCTION.md`.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
