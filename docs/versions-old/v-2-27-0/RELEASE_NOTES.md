# RELEASE NOTES — cmem2_API v2.27.0

## Description courte

Un même compte peut maintenant quitter une application sans perdre les autres (lien compte ↔
application, délier, export des données), et le login comme l'inscription résistent mieux aux
robots.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- Les applications s'identifient à la connexion (`app_id` ou en-tête `X-App-Id`) ; l'API
  retient les applications liées à chaque compte (`GET /users/me/apps`).
- Délier une application (`DELETE /users/me/apps/{app_id}`) efface ses données sans toucher
  au compte ni aux autres applications.
- Export des données du compte, complet ou par application (`GET /users/me/export`), pour le
  droit d'accès de la Loi 25.
- Les items peuvent être rattachés à une application et filtrés par application.
- Filtre et limites d'inscription contre les robots ; purge des comptes jamais vérifiés.

### Modifié

- La connexion par mot de passe répond dans le même temps que le courriel existe ou non.
- Un code envoyé à un courriel inconnu ne crée plus le compte : il est créé à la
  validation du code.
- Tri de risque avant toute vérification de mot de passe et tout envoi de courriel.

### Corrigé

- `DELETE /users/me/apps/…` ne peut plus tomber sur la suppression du compte entier.
- L'en-tête `X-Forwarded-For` n'est plus cru sans proxy de confiance.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : l'API est déployée directement sur le serveur (`private/deploy.ps1 -Target prod`).

## Instructions de déploiement rapides

```bash
# 1. Migrations (docs/v-2-27-0/), avant le code
# 2. .\private\deploy.ps1 -Target prod
# 3. php src/cron/backfill_app_links.php            (dry-run, relire)
#    php src/cron/backfill_app_links.php --apply --links=<fichier>

git tag -a v2.27.0 -m "Release v2.27.0"
git push origin v2.27.0
```
