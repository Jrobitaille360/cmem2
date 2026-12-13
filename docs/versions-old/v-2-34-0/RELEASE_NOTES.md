# RELEASE NOTES — cmem2_API v2.34.0

## Description courte

Serveur MCP pour Claude : connexion OAuth 2.1, lecture des calendriers, événements, tâches et
projets, écriture des événements et tâches de calendrier sur consentement. Visibilité des
calendriers par usager.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- `POST /mcp` : serveur MCP JSON-RPC 2.0 sans état, 7 outils en lecture et 6 en écriture
  (scopes `calendar.write` / `tasks.write`, cochés par l'usager), journal `mcp_audit`.
- OAuth 2.1 : métadonnées `/.well-known/*`, `/oauth/register` (DCR), `/oauth/authorize`
  (code OTP + consentement), `/oauth/token` (PKCE S256), `/oauth/revoke`,
  `GET|DELETE /oauth/clients` (applications connectées).
- Clé de module `mcp`.
- `GET /calendars` renvoie `hidden` par usager ; `PUT|PATCH /calendars/{id}/preferences`.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-34-0/2.34.0_PRODUCTION.md` pour la checklist complète.
