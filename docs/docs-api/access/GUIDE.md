# Guide — Module Access

Version 2.0.0 · Base URL : `/v2/access` (accès sur approbation : `/users/{id}/access-status`, `/invitations`)

> Référence complète : [API_ACCESS_ENDPOINTS.json](API_ACCESS_ENDPOINTS.json)

## Table des matières

- [Vue d'ensemble](#vue-densemble)
- [Authentification](#authentification)
- [GET /v2/access/status](#get-v2accessstatus)
- [Matrice d'accès](#matrice-daccès)
- [Erreurs](#erreurs)
- [Accès sur approbation](#accès-sur-approbation)

---

## Vue d'ensemble

Le module Access fournit un **endpoint d'accès unifié** : la matrice d'accès premium par
plateforme, dérivée de l'**approbation du compte** (`users.access_status`) et des modules
cochés. Introduit en v2.7.0.

> **BREAKING (retrait Stripe / Play Store, #299-#300)** : il n'existe plus d'abonnement.
> `GET /v2/access/status` vaut pour **toutes** les plateformes, Android compris ; les routes
> `/v2/subscriptions/*` et `/v2/billing/*` répondent `404`.

---

## Authentification

```http
Authorization: Bearer {jwt_token}
```

JWT obtenu via `POST /auth/login` (voir [../core/GUIDE.md](../core/GUIDE.md)).

---

## GET /v2/access/status

Retourne le statut d'accès de l'utilisateur authentifié, optionnellement pour une
plateforme. Source unique : l'approbation du compte.

```http
GET /v2/access/status?app_id=puzzle
Authorization: Bearer {jwt_token}
```

| Paramètre query | Type | Description |
| --- | --- | --- |
| `app_id` | string, requis | Identifiant de l'application (conservé pour le contrat, sans effet sur le résultat) |
| `platform` | string, optionnel | `android` \| `web` \| `windows` — filtre la réponse |

### Réponse sans filtre `platform` — matrice complète

```json
{
  "success": true,
  "data": {
    "is_premium": true,
    "platforms": {
      "android": true,
      "web": true,
      "windows": true
    },
    "sources": [
      {
        "provider": "approval",
        "status": "approved",
        "expires_at": null,
        "modules": ["contacts", "crm", "ged", "projet"]
      }
    ]
  }
}
```

### Réponse avec filtre `platform`

```json
{
  "success": true,
  "data": {
    "is_premium": true,
    "platform": "web",
    "sources": [
      { "provider": "approval", "status": "approved", "expires_at": null, "modules": ["contacts", "crm", "ged", "projet"] }
    ]
  }
}
```

### Tableau `sources`

Une seule entrée :

| Champ | Type | Valeurs |
| --- | --- | --- |
| `provider` | string | `approval` |
| `status` | string | `approved` \| `pending` \| `suspended` (`users.access_status`) |
| `expires_at` | null | L'approbation n'expire pas |
| `modules` | string[] | Modules disponibles (grants effectifs, groupes inclus), triés ; `[]` si non approuvé |

---

## Matrice d'accès

| Statut du compte | android | web | windows |
| --- | --- | --- | --- |
| `approved` | true | true | true |
| `pending` / `suspended` | false | false | false |

> En pratique, un compte `pending` ou `suspended` reçoit `403` (garde centrale) avant
> d'atteindre la matrice — voir [Accès sur approbation](#accès-sur-approbation).

---

## Erreurs

| Code | Signification |
| --- | --- |
| 401 | JWT absent ou invalide |
| 403 | Compte `pending` ou `suspended` — `ACCOUNT_PENDING` / `ACCOUNT_SUSPENDED` |
| 422 | `app_id` manquant, ou `platform` invalide (valeurs : `android`, `web`, `windows`) |

---

## Accès sur approbation

Depuis le plan accès sur approbation (Phase 2, après v2.18.0), tout compte a un
statut `users.access_status` :

| Statut | Effet |
| - | - |
| `pending` | Défaut des nouveaux comptes (`users/register`, OTP `auth/send-code`). Connexion permise, routes métier refusées. |
| `approved` | Accès normal. Comptes existants à la migration. |
| `suspended` | Connexion permise, routes métier refusées. |

Un compte `pending` ou `suspended` obtient son JWT (`data.user.access_status`
dans la réponse de connexion, de `POST /auth/refresh` et dans `GET /auth/me`),
mais toute route JWT répond `403`, sauf :

| Route | Ouverte à |
| - | - |
| `GET /auth/me` | `pending`, `suspended` |
| `POST /auth/logout` | `pending`, `suspended` |
| `DELETE /users/me` | `pending`, `suspended` |
| `GET /files/{id}`, `GET /files/{id}/info` (fichier `public` ou `grand-public`) | `pending` seulement |
| `POST /v2/puzzle/auth/link-device` | `pending` seulement |
| `/v2/devices/{android\|web\|windows}/register`, `/pseudonym`, `/pseudonym/check/{x}` avec `app_id=puzzle` | `pending` seulement |

L'exception fichiers permet le téléchargement public par OTP (jdb, directive #420) ;
un fichier `private` ou inexistant reste refusé (`ACCOUNT_PENDING`). Les exceptions puzzle
permettent de jouer à deux sans attendre l'approbation (directive puzzle #893).

Réponse de refus :

```json
{
  "success": false,
  "message": "Compte en attente d'approbation",
  "errors": { "code": "ACCOUNT_PENDING", "message": "..." }
}
```

`errors.code` vaut `ACCOUNT_PENDING` ou `ACCOUNT_SUSPENDED`. Le client affiche
un écran d'attente et propose la déconnexion.

### Endpoints admin (ADMINISTRATEUR ou plus)

| Méthode | Route | Description |
| - | - | - |
| PUT | `/users/{id}/access-status` | `{"status": "pending" \| "approved" \| "suspended"}` |
| POST | `/invitations` | `{"email", "modules"?, "ai_budget_usd"?, "expires_in_days"?}` → 201 |
| GET | `/invitations` | Liste, `status` = `pending` / `accepted` / `expired` |
| DELETE | `/invitations/{id}` | Supprime une invitation |
| GET | `/users/{id}/modules` | Modules cochés du compte |
| GET | `/users?access_status=pending` | Liste filtrée par statut (`access_status` sur chaque entrée) |
| PUT | `/users/{id}/modules` | `{"modules": [...]}` remplace les modules cochés |

Un ADMINISTRATEUR ne peut pas modifier le statut d'un autre ADMINISTRATEUR
(SUPERADMINISTRATEUR requis) ; personne ne modifie un SUPERADMINISTRATEUR.

À la première approbation, le compte reçoit les modules cochés par défaut `projet`,
`contacts`, `crm`, `ged`. Voir [modules/GUIDE.md](../modules/GUIDE.md) § « Modules cochés
par personne ».

### Invitations

Une invitation non expirée et non acceptée approuve le compte du même courriel :
à la création du compte, à la connexion, ou tout de suite si le compte existe
déjà en attente. Le budget `ai_budget_usd` est posé dans
`users.ai_budget_usd_monthly`. Les `modules` de l'invitation deviennent les
modules cochés du compte (sinon le défaut d'approbation).

Erreurs : `409` invitation active déjà existante, `422` courriel, module,
budget ou durée invalide.

### Courriels

- Admin : à chaque inscription en attente, vers `ACCESS_ADMIN_NOTIFY_EMAIL`
  (`.env`, vide = aucun envoi).
- Usager : quand un admin le fait passer de `pending` à `approved`.
