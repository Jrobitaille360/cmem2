# RELEASE NOTES — cmem2_API v2.29.0

## Description courte

Les inscriptions en rafale (robots) déclenchent maintenant une vérification CAPTCHA
(Cloudflare Turnstile) au lieu de passer ou d'être refusées d'emblée.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- Défi CAPTCHA Cloudflare Turnstile sur l'inscription (`POST /users/register`) au-delà de
  3 inscriptions par IP ou 30 au total en 1 h (`429 CHALLENGE_REQUIRED`, champ `captcha_token`).
- Au-delà de 10 par IP ou 100 au total, l'inscription reste refusée (`429 RATE_LIMIT_EXCEEDED`).

### Modifié

- Aucun.

### Corrigé

- Aucun.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-29-0/2.29.0_PRODUCTION.md` pour la checklist complète.
