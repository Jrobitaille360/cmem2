# RELEASE NOTES — cmem2_API v2.39.0

## Description courte

Les tâches s'estiment et se mesurent en minutes (`estimated_minutes` / `actual_minutes`) ;
les compteurs pomodoros sont dépréciés.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- `estimated_minutes` / `actual_minutes` sur les tâches de calendrier et de projet,
  export/import JSON et export `.ics` (#810).

### Déprécié

- `estimated_pomodoros` / `completed_pomodoros` (#810) — toujours servis.

### Retiré

- Code mort ICS jamais routé (#780), sans impact client.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-39-0/2.39.0_PRODUCTION.md` pour la checklist complète.
