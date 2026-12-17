# Guide — Plugin Puzzle (client mobile)

Version 2.0.0 · Base URL : `/v2/puzzle`

> Référence complète : [API_PUZZLE_ENDPOINTS.json](API_PUZZLE_ENDPOINTS.json)
> Guide admin images : [guide_image_manager.md](guide_image_manager.md)

## Table des matières

- [Vue d'ensemble](#vue-densemble)
- [Authentification](#authentification)
- [Démarrage rapide](#démarrage-rapide)
- [Accès gratuit et limites](#accès-gratuit-et-limites)
- [Pseudonyme](#pseudonyme)
- [Liaison à un compte cmem2](#liaison-à-un-compte-cmem2)
- [Carrousel d'images](#carrousel-dimages)
- [Thèmes](#thèmes)
- [Livraison des images](#livraison-des-images)
- [Sauvegarde en ligne](#sauvegarde-en-ligne)
- [Casse-têtes partagés](#casse-têtes-partagés)
- [Codes d'erreur](#codes-derreur)
- [Intégration client Flutter](#intégration-client-flutter)
- [Routes dépréciées](#routes-dépréciées)

---

## Vue d'ensemble

Le plugin Puzzle fournit une API REST pour une application mobile de puzzle (Flutter).
**Toutes les fonctions sont gratuites et aucun compte n'est requis**, sauf pour les parties
partagées et la récupération d'une sauvegarde par pseudonyme : l'authentification repose sur un token d'appareil opaque,
généré une fois à l'installation.

Depuis v2.7.0, l'enregistrement d'appareil et le pseudonyme sont gérés par les modules
transverses :

| Besoin | Module | Endpoints |
| --- | --- | --- |
| Enregistrer l'appareil | WebDevice | `POST /v2/devices/android/register` |
| Pseudonyme | WebDevice | `GET/POST/DELETE /v2/devices/android/pseudonym` |

Voir [../webdevice/GUIDE.md](../webdevice/GUIDE.md) pour le détail de ces endpoints.

Fonctionnalités du plugin :

- Carrousel de 30 images
- Banque d'images par thèmes
- Sauvegarde de la progression en ligne + récupération sur un autre appareil du même compte
- Casse-têtes partagés en temps réel entre deux comptes

---

## Authentification

### Token d'appareil

Toutes les routes `/v2/puzzle/*` exigent un `device_token` :

```txt
Authorization: Bearer {device_token}
```

| Propriété | Valeur |
| --- | --- |
| Type | Bearer opaque (64 chars hex) |
| Durée de vie | 365 jours |
| Obtention / renouvellement | `POST /v2/devices/android/register` avec le même `device_uuid` |
| Stockage client | `SharedPreferences` — clé `puzzle_device_token` |

### Modes d'accès

| Mode | Condition | Endpoints accessibles |
| --- | --- | --- |
| Public | Aucun | `POST /v2/devices/android/register` uniquement |
| Appareil | `device_token` valide, sans compte | Carrousel, thèmes, livraison images, sauvegarde |
| Compte | `device_token` lié à un compte non suspendu | Tout, y compris parties partagées et `backup/claim` |

Un compte **en attente d'approbation** (`pending`) suffit : lien d'appareil, pseudonyme puzzle
et parties partagées lui sont ouverts.

---

## Démarrage rapide

### 1 — Enregistrer l'appareil

```txt
POST /v2/devices/android/register
Content-Type: application/json

{
  "device_uuid": "550e8400-e29b-41d4-a716-446655440000"
}
```

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ success: true, data: { device_token: "abc...64chars", expires_at: "2027-04-07T..." } }` |
| 422 | `device_uuid` absent ou vide |

> Le `device_uuid` est un UUID v4 généré une fois à l'installation et stocké dans
> `SharedPreferences` (clé `puzzle_device_uuid`). Il ne change jamais. Si le token est expiré
> (401 sur un autre endpoint), rappeler cet endpoint avec le même `device_uuid` pour le renouveler.

### 2 — Charger le carrousel

```txt
GET /v2/puzzle/carousel
Authorization: Bearer {device_token}
Accept-Language: fr
```

Réponse :

```json
{
  "success": true,
  "message": "Carrousel chargé",
  "data": {
    "images": [
      {
        "uid": "img-uid-abc",
        "label": "Coucher de soleil",
        "thumb_url": "/v2/puzzle/thumb/img-uid-abc",
        "full_url": "/v2/puzzle/image/img-uid-abc",
        "themes": ["nature"],
        "created_at": "2026-01-15T10:00:00Z"
      }
    ],
    "total": 30
  }
}
```

---

## Accès gratuit et limites

Il n'y a plus de version complète : `403 SUBSCRIPTION_REQUIRED` n'est plus jamais renvoyé.
`GET /v2/access/status` reste servi, inchangé, pour les clients existants ; un nouveau client
n'en a pas besoin.

| Limite | Valeur par défaut | Réponse |
| --- | --- | --- |
| Taille d'une sauvegarde | 512 Ko | `413` |
| Sauvegardes par appareil (toutes IP) | 30 par heure | `429 RATE_LIMITED` |
| Nouveaux appareils anonymes par IP | 30 par heure | `429 RATE_LIMITED` |
| Sauvegarde d'un appareil sans compte, inactif | effacée après 180 jours | `404` à la lecture |

Les réponses `429 RATE_LIMITED` portent un en-tête `Retry-After` (secondes). La création
d'appareil n'est jamais limitée pour un `device_uuid` déjà connu ni pour un compte connecté.
Regrouper les sauvegardes côté client (ex. à la pause de l'app) plutôt qu'à chaque pièce.

---

## Pseudonyme

Le pseudonyme est **requis** avant de créer ou rejoindre un casse-tête partagé, et pour
récupérer une sauvegarde par pseudonyme. Il est unique sur tout le serveur.

Géré par le module WebDevice :

| Méthode | Route | Usage |
| --- | --- | --- |
| GET | `/v2/devices/android/pseudonym` | Lire le pseudonyme courant |
| POST | `/v2/devices/android/pseudonym` | Définir ou modifier |
| DELETE | `/v2/devices/android/pseudonym` | Supprimer |
| GET | `/v2/devices/android/pseudonym/check/{pseudo}` | Vérifier la disponibilité |

Erreur `409 PSEUDONYM_TAKEN` si déjà utilisé. Détails : [../webdevice/GUIDE.md](../webdevice/GUIDE.md).

---

## Liaison à un compte cmem2

Un appareil doit être lié à un compte cmem2 pour les parties partagées et pour récupérer
une sauvegarde par pseudonyme. Un compte en attente d'approbation convient.

```txt
POST /puzzle/auth/link-device
Authorization: Bearer {jwt_token}
Content-Type: application/json

{
  "device_token": "abc...64chars"
}
```

> Seule route `/puzzle/auth/*` encore active — authentifiée par **JWT cmem2**, pas par device_token.

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { device_id: 12 } }` — appareil lié au compte |
| 401 | JWT absent ou invalide |
| 403 | Compte suspendu — code `ACCOUNT_SUSPENDED` |
| 404 | Token d'appareil inconnu ou expiré — code `DEVICE_NOT_FOUND` |
| 422 | `device_token` manquant |

---

## Carrousel d'images

Le carrousel contient **30 images actives** triées par `sort_order`.
Les labels sont traduits selon le header `Accept-Language` (`fr` | `en` | `es`, repli sur `fr`).

### Charger le carrousel

```txt
GET /v2/puzzle/carousel
Authorization: Bearer {device_token}
Accept-Language: fr
```

### Remplacer une image complétée (gratuit)

Maximum **un remplacement par jour** par appareil.

```txt
POST /v2/puzzle/carousel/replace-one
Authorization: Bearer {device_token}
Content-Type: application/json

{
  "known_uids": ["uid-1", "uid-2", "uid-3"],
  "completed": [
    { "uid": "uid-1", "completed_at": "2026-04-06" }
  ]
}
```

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { replaces_uid: "uid-1", image: { uid, label, thumb_url, full_url, themes, created_at } } }` |
| 401 | Token d'appareil absent ou expiré |
| 404 | Aucune image de remplacement disponible — code `NO_REPLACEMENT_AVAILABLE` |
| 422 | `known_uids` ou `completed` absent ou invalide |
| 429 | Un remplacement a déjà eu lieu aujourd'hui — code `ALREADY_REPLACED_TODAY` |

### Remplacer toutes les images complétées

```txt
POST /v2/puzzle/carousel/replace-all
Authorization: Bearer {device_token}
Content-Type: application/json

{
  "known_uids": ["uid-1", "uid-2", "uid-3"],
  "replace_uids": ["uid-1", "uid-3"]
}
```

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { replacements: [ { replaces_uid, image: {...} } ], unavailable_count: 0 } }` |
| 401 | Token d'appareil absent ou expiré |
| 422 | `known_uids` ou `replace_uids` absent ou invalide |

---

## Thèmes

> Ouvert à tout appareil enregistré, sans compte.

### Lister les thèmes

```txt
GET /v2/puzzle/themes
Authorization: Bearer {device_token}
Accept-Language: fr
```

Réponse :

```json
{
  "success": true,
  "data": {
    "themes": [
      {
        "slug": "nature",
        "label": "Nature",
        "thumb_url": "/v2/puzzle/thumb/theme/nature",
        "image_count": 12
      }
    ]
  }
}
```

### Charger les images d'un thème

```txt
GET /v2/puzzle/themes/{slug}/images
Authorization: Bearer {device_token}
Accept-Language: fr
```

Paramètre URL : `slug` — identifiant du thème (ex. `nature`, `hiver`).

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { theme: { slug, label }, images: [...], total: 12 } }` |
| 401 | Token d'appareil absent ou expiré |
| 404 | Thème inexistant ou inactif — code `THEME_NOT_FOUND` |

---

## Livraison des images

Les fichiers images sont **protégés** — ils ne sont pas servis directement par Apache.
Toutes les URLs `thumb_url` et `full_url` retournées par l'API exigent le header `Authorization`.

| Route | Dimensions | Format |
| --- | --- | --- |
| `GET /v2/puzzle/thumb/{uid}` | 200 × 200 px | JPEG |
| `GET /v2/puzzle/image/{uid}` | max 1920 px (côté long) | JPEG qualité 85 |
| `GET /v2/puzzle/thumb/theme/{slug}` | miniature thème | JPEG |

> En Flutter : utiliser `Image.network(url, headers: {'Authorization': 'Bearer $deviceToken'})`.
> Le serveur envoie `Cache-Control: private, max-age=86400` — laisser Flutter/HTTP mettre en cache.

---

## Sauvegarde en ligne

> Ouverte à tout appareil enregistré, sans compte. Taille maximale : 512 Ko, 30 sauvegardes
> par heure et par appareil. Sans compte, la sauvegarde est effacée après 180 jours d'inactivité.

Le blob de sauvegarde est **opaque** : le serveur le stocke tel quel et le restitue à l'identique.
Il contient typiquement la progression, les exploits, les paramètres locaux de l'app.

### Sauvegarder

```txt
POST /v2/puzzle/backup
Authorization: Bearer {device_token}
Content-Type: application/json

{
  "backup": { "progress": {...}, "exploits": [...] }
}
```

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { saved_at: "2026-04-07T..." } }` |
| 401 | Token d'appareil absent ou expiré |
| 413 | Sauvegarde trop volumineuse (max 512 Ko) |
| 422 | Champ `backup` absent |
| 429 | Plus de 30 sauvegardes en une heure — code `RATE_LIMITED`, en-tête `Retry-After` |

### Restaurer

```txt
GET /v2/puzzle/backup
Authorization: Bearer {device_token}
```

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { backup: {...}, saved_at: "2026-04-07T..." } }` |
| 401 | Token d'appareil absent ou expiré |
| 404 | Aucune sauvegarde disponible |

### Récupérer la sauvegarde d'un autre appareil (claim)

Copie sur l'appareil courant la sauvegarde d'un autre appareil du **même compte**
(migration d'appareil, passage Android ↔ web). L'appareil appelant doit être lié au compte
propriétaire du pseudonyme : un pseudonyme est visible des partenaires de jeu et n'autorise
rien à lui seul. Le serveur cherche la sauvegarde la plus récente (appareils Android, puis web).

```txt
POST /v2/puzzle/backup/claim
Authorization: Bearer {device_token}
Content-Type: application/json

{
  "pseudonym": "JoueurDuDimanche"
}
```

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { pseudonym: "JoueurDuDimanche", backup: {...} } }` |
| 401 | Token d'appareil absent ou expiré |
| 403 | Appareil non lié au compte propriétaire — code `BACKUP_CLAIM_FORBIDDEN` (même réponse si le pseudonyme n'existe pas) |
| 403 | Compte suspendu — code `ACCOUNT_SUSPENDED` |
| 404 | Le compte n'a aucune sauvegarde — code `BACKUP_NOT_FOUND` |
| 422 | Champ `pseudonym` absent — code `PSEUDONYM_REQUIRED` |

---

## Casse-têtes partagés

> Réservé à un appareil lié à un compte (en attente ou approuvé), avec un pseudonyme défini.
> Appareil non lié : `401 AUTH_REQUIRED`. Synchronisation par polling (2–3 s).
> L'état des pièces est **autoritaire côté serveur** : chaque déplacement suit la séquence
> `pick` (prise, verrou exclusif) → `drop` (pose).

### Créer un casse-tête partagé

```txt
POST /v2/puzzle/shared
Authorization: Bearer {device_token}
Content-Type: application/json

{
  "image_uid": "img-uid-abc",
  "piece_count": 100,
  "partner_pseudo": "AutreJoueur"
}
```

Toutes les pièces commencent dans le bac (`tray`).

Réponses :

| Code | Signification |
| --- | --- |
| 201 | `{ data: { uid, image_uid, piece_count, creator_pseudo, partner_pseudo, completion, is_creator, partner_active, status } }` |
| 401 | Token d'appareil absent ou expiré |
| 403 | Compte suspendu — code `ACCOUNT_SUSPENDED` |
| 404 | Image inactive ou introuvable |
| 404 | Partenaire introuvable ou suspendu — code `PARTNER_NOT_FOUND` |
| 409 | Partie active déjà en cours avec ce partenaire — code `ALREADY_IN_GAME` |
| 422 | Champ requis manquant ou `piece_count` \< 2 |

### Lister ses casse-têtes partagés actifs

```txt
GET /v2/puzzle/shared
Authorization: Bearer {device_token}
```

Réponse :

```json
{
  "success": true,
  "data": {
    "games": [
      {
        "uid": "sh-uid-xyz",
        "image_uid": "img-uid-abc",
        "image_label": "Coucher de soleil",
        "thumb_url": "/v2/puzzle/thumb/img-uid-abc",
        "piece_count": 100,
        "completion": 42,
        "status": "active",
        "is_creator": true,
        "creator_pseudo": "JoueurDuDimanche",
        "partner_pseudo": "AutreJoueur",
        "partner_active": false,
        "last_activity_at": "2026-04-07T14:00:00Z"
      }
    ]
  }
}
```

### Charger l'état complet

À appeler à l'ouverture de l'écran de jeu. Retourne toutes les pièces + le `last_event_id`
à utiliser pour le polling incrémental.

```txt
GET /v2/puzzle/shared/{shared_uid}/state
Authorization: Bearer {device_token}
```

Réponse :

```json
{
  "data": {
    "shared_uid": "sh-uid-xyz",
    "image_uid": "img-uid-abc",
    "piece_count": 100,
    "seed": 42195,
    "completion": 42,
    "last_event_id": 318,
    "pieces": [
      { "piece_id": 0, "state": "floating", "x": 0.12, "y": 0.45, "rotation": 1, "held_by": null, "by": "AutreJoueur" }
    ]
  }
}
```

### Prendre une pièce (pick)

À appeler quand le joueur saisit une pièce. Pose un **verrou exclusif** : la pièce passe
à l'état `held` pour cet utilisateur. Refusé si la pièce est verrouillée (placée) ou
déjà tenue par le partenaire.

```txt
POST /v2/puzzle/shared/{shared_uid}/pick
Authorization: Bearer {device_token}
Content-Type: application/json

{
  "piece_id": 0
}
```

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { piece_id: 0, state: "held", held_by: "JoueurDuDimanche", event_id: 319 } }` |
| 401 | Token d'appareil absent ou expiré |
| 403 | Compte suspendu — code `ACCOUNT_SUSPENDED` |
| 404 | Casse-tête introuvable ou archivé — code `SHARED_NOT_FOUND` |
| 409 | Pièce déjà tenue par le partenaire |
| 422 | `piece_id` manquant |
| 423 | Pièce déjà placée définitivement — code `LOCKED` |

> Si 409 ou 423 : refuser la saisie localement.

### Poser une pièce (drop)

Pose une pièce précédemment prise via `/pick`. La pièce doit être tenue par l'appelant.

```txt
POST /v2/puzzle/shared/{shared_uid}/drop
Authorization: Bearer {device_token}
Content-Type: application/json

{
  "piece_id": 0,
  "x": 0.25,
  "y": 0.60,
  "rotation": 0,
  "locked": true
}
```

Champs du body :

| Champ | Type | Détail |
| --- | --- | --- |
| `piece_id` | integer, requis | Index de la pièce (0 à piece_count−1) |
| `x`, `y` | float, requis sauf si `to_tray=true` | Position sur le plateau |
| `rotation` | integer, optionnel (défaut 0) | 0 à 3, quarts de tour |
| `to_tray` | boolean, optionnel (défaut false) | `true` pour renvoyer la pièce dans le bac |
| `locked` | boolean, optionnel (défaut false) | `true` si pièce correctement placée |

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { piece_id: 0, state: "...", x, y, rotation, event_id: 320, completion: 43 } }` |
| 401 | Token d'appareil absent ou expiré |
| 403 | Compte suspendu — code `ACCOUNT_SUSPENDED` |
| 404 | Casse-tête introuvable ou archivé — code `SHARED_NOT_FOUND` |
| 409 | Pièce non tenue par l'appelant — refaire `/pick` |
| 422 | `piece_id` requis ; `x` et `y` requis sauf si `to_tray=true` |

> Séquence : `/pick` à la saisie, `/drop` au relâchement. Appliquer le mouvement localement
> **avant** d'attendre la réponse (fire-and-forget UI).

### Polling des événements du partenaire

```txt
GET /v2/puzzle/shared/{shared_uid}/events?after={last_event_id}
Authorization: Bearer {device_token}
```

Retourne les événements des **deux** joueurs ; `by` donne l'auteur. `partner_active = true` si le partenaire
a été vu il y a moins de 10 s.

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ data: { events: [...], last_event_id: 320, completion: 44, partner_active: true } }` |
| 200 | `{ data: { events: [], last_event_id: 318, completion: 42, partner_active: false } }` |
| 401 | Token d'appareil absent ou expiré |
| 403 | Compte suspendu — code `ACCOUNT_SUSPENDED` |
| 404 | Casse-tête introuvable ou archivé |

Flux de polling recommandé :

1. Appeler toutes les **2 500 ms**
2. Appliquer chaque `event` comme mouvement de pièce sur le plateau local
3. Stocker le `last_event_id` retourné pour le prochain appel
4. Afficher un indicateur de présence si `partner_active = true`
5. Arrêter le polling quand `completion = 100`, erreur 404, ou destruction du widget

### Quitter un casse-tête partagé

```txt
POST /v2/puzzle/shared/{shared_uid}/leave
Authorization: Bearer {device_token}
```

Archive le partagé pour **les deux participants**. Accessible au créateur comme au partenaire.

Réponses :

| Code | Signification |
| --- | --- |
| 200 | `{ message: "Vous avez quitté le casse-tête partagé" }` |
| 401 | Token d'appareil absent ou expiré |
| 403 | Compte suspendu — code `ACCOUNT_SUSPENDED` |
| 404 | Casse-tête introuvable ou déjà archivé |

### Supprimer définitivement un casse-tête partagé

```txt
DELETE /v2/puzzle/shared/{shared_uid}
Authorization: Bearer {device_token}
```

Supprime le partagé et tout son historique (cascade). **Réservé au créateur.**

Réponses :

| Code | Signification |
| --- | --- |
| 204 | Supprimé, sans corps |
| 401 | Token d'appareil absent ou expiré |
| 403 | Non-créateur ou compte suspendu — codes `NOT_CREATOR` / `ACCOUNT_SUSPENDED` |
| 404 | Casse-tête introuvable ou archivé |

---

## Codes d'erreur

| Code | HTTP | Description |
| --- | --- | --- |
| `DEVICE_NOT_FOUND` | 401 / 404 | Token d'appareil inconnu ou expiré |
| `AUTH_REQUIRED` | 401 | Parties partagées : appareil non lié à un compte |
| `ACCOUNT_SUSPENDED` | 403 | Compte lié suspendu |
| `RATE_LIMITED` | 429 | Trop de sauvegardes ou de nouveaux appareils, voir [Accès gratuit et limites](#accès-gratuit-et-limites) |
| `PSEUDONYM_TAKEN` | 409 | Pseudonyme déjà utilisé par un autre appareil |
| `BACKUP_CLAIM_FORBIDDEN` | 403 | Appareil non lié au compte propriétaire du pseudonyme (backup/claim) |
| `PSEUDONYM_REQUIRED` | 422 | Champ `pseudonym` absent (backup/claim) |
| `BACKUP_NOT_FOUND` | 404 | Aucune sauvegarde pour ce pseudonyme (backup/claim) |
| `NO_REPLACEMENT_AVAILABLE` | 404 | Aucune image de remplacement disponible |
| `ALREADY_REPLACED_TODAY` | 429 | Un remplacement a déjà eu lieu aujourd'hui |
| `THEME_NOT_FOUND` | 404 | Slug de thème inexistant ou inactif |
| `PARTNER_NOT_FOUND` | 404 | Pseudonyme partenaire introuvable ou compte suspendu |
| `ALREADY_IN_GAME` | 409 | Partie active déjà en cours avec ce partenaire |
| `SHARED_NOT_FOUND` | 404 | Casse-tête partagé introuvable ou archivé |
| `NOT_CREATOR` | 403 | Action réservée au créateur du partagé |
| `LOCKED` | 423 | Pièce déjà placée définitivement (pick) |

---

## Intégration client Flutter

### Stockage local (SharedPreferences)

| Clé | Contenu | Remarques |
| --- | --- | --- |
| `puzzle_device_uuid` | UUID v4 (string) | Généré une fois à l'installation, ne change jamais |
| `puzzle_device_token` | Token 64 chars hex | Remplacé à chaque renouvellement |
| `puzzle_pseudonym` | Pseudonyme (string) | Optionnel — requis pour le mode partagé et le claim |

### Renouvellement du token

```txt
Si 401 reçu sur n'importe quel endpoint :
  → POST /v2/devices/android/register { device_uuid }
  → Stocker le nouveau device_token
  → Relancer la requête originale
```

### Langue des labels

Envoyer `Accept-Language: fr` (ou `en` / `es`) dans toutes les requêtes pour obtenir
les labels traduits des images et des thèmes.

### Chargement des images protégées

```dart
Image.network(
  '$apiBase/v2/puzzle/thumb/$uid',
  headers: {'Authorization': 'Bearer $deviceToken'},
)
```

Le serveur retourne `Cache-Control: private, max-age=86400`.
Laisser le cache HTTP de Flutter gérer la mise en cache.

### Démarrage de l'app — flux complet

```txt
1. Lire puzzle_device_uuid depuis SharedPreferences
   Si absent : générer un UUID v4, le stocker
2. POST /v2/devices/android/register { device_uuid }
   → Stocker device_token et expires_at
3. GET /v2/puzzle/carousel → afficher les images
```

---

## Routes dépréciées

Migrées en v2.7.0 vers le module `/v2/devices/*`.

| Ancienne route | Remplacée par |
| --- | --- |
| `POST /puzzle/auth/register-device` | `POST /v2/devices/android/register` |
| `POST /puzzle/auth/pseudonym` | `POST /v2/devices/android/pseudonym` |
| `POST /puzzle/auth/verify-subscription` | Aucune — abonnements retirés |
| `POST /puzzle/shared/{uid}/move` | `POST /v2/puzzle/shared/{uid}/pick` + `/drop` |

> Les routes `/puzzle/*` (sans `/v2`) restent techniquement routées vers le même gestionnaire,
> mais les clients doivent utiliser exclusivement le préfixe `/v2/puzzle/*`.
> Seule exception : `POST /puzzle/auth/link-device` (JWT), voir
> [Liaison à un compte cmem2](#liaison-à-un-compte-cmem2).
