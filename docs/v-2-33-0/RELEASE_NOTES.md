# RELEASE NOTES — cmem2_API v2.33.0

## Description courte

Support commun à toutes les applications JdB, tâches Pomodoro liées à cmemweb (projet, tâche
ou calendrier), retrait de l'ancienne inscription Pomodoro (Ph1A).

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- `POST /support` : demandes de support, d'amélioration et de bogue pour toutes les
  applications (`app_id`), référence `SUP-AAAA-NNNNNN`, courriel à l'équipe, 5 par heure.
- Tâches Pomo : liens `cmemProjectId`, `cmemTaskId`, `cmemCalendarId` et filtres de liste
  `?cmemProjectId=` / `?cmemCalendarId=`.

### Déprécié

- `POST /pomo/support` : alias de `POST /support`, retiré quand la PWA Pomodoro aura basculé.

### Retiré

- **BREAKING** — `POST /pomo/engagement` (waitlist et sondage Pomo Ph1A) → `404`.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-33-0/2.33.0_PRODUCTION.md` pour la checklist complète.
