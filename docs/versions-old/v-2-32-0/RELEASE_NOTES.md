# RELEASE NOTES — cmem2_API v2.32.0

## Description courte

Backend de la PWA Pomodoro : support et synchronisation hors ligne des sessions, tâches et
paramètres. Temps restant du quiz calculé par le serveur.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- Plugin Pomo v2.0.0 : `POST /pomo/support`, synchronisation `/pomo/sessions`, `/pomo/tasks`,
  `/pomo/settings` (ids générés par le client, delta `?since=`, suppressions en tombstones,
  conflits `If-Unmodified-Since` → 409).
- Application `pomodoro` reconnue à la connexion ; origine CORS
  `https://pomodoro.journauxdebord.com`.
- Export du compte : données Pomodoro incluses.
- Quiz : `question_remaining_sec` et `total_remaining_sec` dans l'état de session.

### Modifié

- Documentation Pomo réécrite (`API_POMO_ENDPOINTS_v2_0_0.json`, `GUIDE.md`).

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-32-0/2.32.0_PRODUCTION.md` pour la checklist complète.
