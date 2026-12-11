# Support — guide d'intégration

> Référence complète : [API_SUPPORT_ENDPOINTS.json](API_SUPPORT_ENDPOINTS.json)

Service de support commun à toutes les applications JdB (directive pomodoro #743). Une
application envoie les demandes de support, d'amélioration ou de bogue de ses usagers ;
l'équipe reçoit un courriel avec l'application dans le sujet et l'usager reçoit une
confirmation avec la référence.

## Envoyer une demande

```http
POST /support
Authorization: Bearer <jwt>
Content-Type: application/json

{
  "app_id": "pomodoro",
  "email": "usager@example.com",
  "kind": "amelioration",
  "message": "Pouvoir lier une tâche à cmemweb",
  "infos": { "platform": "web", "appVersion": "2.1.0", "language": "fr" }
}
```

```json
{ "success": true, "message": "Demande de support reçue", "data": { "reference_id": "SUP-2026-000123" } }
```

| Champ | Requis | Contraintes |
| - | - | - |
| `app_id` | Oui | Application connue : `cmemweb`, `puzzle`, `xmgame`, `jesaisquand`, `carteouverte`, `kestyon`, `pomodoro` |
| `email` | Oui | Courriel valide, ≤ 254 caractères |
| `message` | Oui | 1 à 5000 caractères |
| `kind` | Non | `support` (défaut), `amelioration` ou `bug` |
| `infos` | Non | Objet JSON libre ≤ 4 Kio (plateforme, version, langue, userAgent…) |

`app_id` se lit dans cet ordre : champ du corps, puis `?app_id=` en query, puis en-tête
`X-App-Id`. Il est normalisé (espaces retirés, minuscules).

## Règles

- **JWT obligatoire** : pas d'envoi anonyme.
- **Limite** : 5 demandes par heure et par compte, toutes applications confondues
  (l'alias `/pomo/support` compte aussi).
- **Courriels** : l'équipe reçoit `[app_id] Type SUP-AAAA-NNNNNN` avec le contexte ;
  l'usager reçoit une confirmation. Un échec d'envoi est journalisé, la demande reste
  enregistrée et le `201` est renvoyé.
- **Données** : table `support_requests`, incluse dans l'export du compte
  (`GET /users/me/export`, section `support_requests`) et supprimée avec le compte.

## Codes d'erreur

| Code | Cas |
| - | - |
| 401 | JWT absent ou invalide |
| 404 | Sous-chemin inconnu (`/support/…`) |
| 405 | Méthode autre que `POST` |
| 422 | `app_id` absent ou inconnu, `email`, `message`, `kind` ou `infos` invalides |
| 429 | Plus de 5 demandes dans l'heure |

## Alias déprécié

`POST /pomo/support` garde son contrat (`{ email, message, infos }` → `201 { reference_id }`)
avec `app_id` forcé à `pomodoro`. Il écrit dans `support_requests` et partage la limite
horaire. Il sera retiré une fois la PWA Pomodoro basculée sur `POST /support`.
