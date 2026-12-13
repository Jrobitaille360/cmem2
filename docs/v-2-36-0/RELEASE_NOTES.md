# RELEASE NOTES — cmem2_API v2.36.0

## Description courte

Retrait de l'alias `POST /pomo/support` et de la table `pomo_support_requests` (BREAKING) ;
correction de la connexion de Claude au serveur MCP (CIMD).

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Retiré

- **BREAKING** — `POST /pomo/support` (404) : utiliser `POST /support` avec `app_id=pomodoro`.
- Table `pomo_support_requests` (vide), section correspondante de l'export du compte.

### Corrigé

- OAuth CIMD : le document de métadonnées de Claude est accepté (grant types en trop ignorés).

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-36-0/2.36.0_PRODUCTION.md` pour la checklist complète.
