# RELEASE NOTES — cmem2_API v2.37.0

## Description courte

Tâches cmemweb comme source unique de la PWA Pomodoro : compteurs Pomodoro sur les tâches,
chiffrement e2e des tâches de projet, casse snake_case sur `/projets/*` (camelCase déprécié).

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- `estimated_pomodoros` / `completed_pomodoros` sur les tâches de calendrier et de projet (#774).
- `enc_alg` / `enc_iv` sur les tâches de projet, même contrat que les VTODO (#775).
- Champs de tâche snake_case sur `/projets/*`, alignés sur les VTODO (#776).

### Déprécié

- Champs de tâche camelCase de `/projets/*` : encore servis et acceptés ; retrait annoncé
  (pas avant v2.38.0).

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-37-0/2.37.0_PRODUCTION.md` pour la checklist complète.
