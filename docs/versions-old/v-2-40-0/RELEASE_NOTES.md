# RELEASE NOTES — cmem2_API v2.40.0

Puzzle devient entièrement gratuit et sans compte ; la récupération d'une sauvegarde par
pseudonyme est réservée à son propriétaire.

## Changements principaux

- **BREAKING** `POST /v2/puzzle/backup/claim` : appareil lié au compte propriétaire exigé,
  sinon `403 BACKUP_CLAIM_FORBIDDEN`.
- Thèmes, remplacement complet et sauvegarde ouverts à tout appareil enregistré.
- Parties partagées ouvertes aux comptes en attente d'approbation.
- Limites de débit sur les sauvegardes et les nouveaux appareils anonymes.
- Correctif : `GET /v2/puzzle/shared` répondait `500`.

Aucune migration de base de données. Aucun binaire : déploiement serveur de l'API.

Détails complets : `CHANGELOG.md`.
