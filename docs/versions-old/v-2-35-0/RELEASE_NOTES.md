# RELEASE NOTES — cmem2_API v2.35.0

## Description courte

Serveur MCP pour Claude, phase 4 : écriture des tâches de projet, statut déduit de
l'avancement, modification d'une seule occurrence, liens croisés, clients CIMD. Deux
corrections de récurrence.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- MCP : `create_task` / `update_task` / `delete_task` sur les tâches de projet
  (`project_id`, `parent_id`, `depends_on`).
- MCP : `percent_complete` ajuste le statut quand `status` est absent.
- MCP : `occurrence_date` sur `update_event` / `delete_event` (une seule occurrence).
- MCP : outil `list_links` (liens croisés).
- OAuth : CIMD (`client_id` = URL du document de métadonnées).

### Corrigé

- Occurrence déplacée vers un autre jour (`PUT …/occurrences`) : déplacement conservé.
- Séries `COUNT` : plus d'occurrences après la fin de la série à l'expansion.
- MCP `list_tasks` : échéance des tâches de projet en heure locale.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-35-0/2.35.0_PRODUCTION.md` pour la checklist complète.
