# RELEASE NOTES — cmem2_API v2.38.0

## Description courte

Les sessions de minuteur Pomodoro peuvent référencer une tâche cmemweb (`cmemTaskKey`).

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- `cmemTaskKey` (`project:<id>` / `todo:<id>`) sur `/pomo/sessions` (#778).

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-38-0/2.38.0_PRODUCTION.md` pour la checklist complète.
