# Guide — module app_words

Listes de mots validés partagées par tous les joueurs d'une application, par langue
(directive XMGame #600, jeu Wondloop « Mot du jour »). Référence des routes :
[API_APP_WORDS_ENDPOINTS.json](API_APP_WORDS_ENDPOINTS.json).

## Principes

- Application dotée d'une liste : `xmgame`, langues `fr` et `en`. Toute autre `app_id` → `404`.
- **Lecture publique**, revalidée par `ETag`.
- **Ajout ouvert aux invités**, toujours **revérifié sur Wiktionary côté serveur** : le
  serveur ne fait jamais confiance au client.
- **Traçabilité** : chaque ajout garde `device_id`, `user_id` (si JWT) et la date.
- **Modération** : un admin retire (bloque) ou efface un mot.

## Forme d'un mot

Normalisation : décomposition NFD, retrait des diacritiques, majuscules ; en plus,
`œ` → `OE` et `æ` → `AE`. Forme acceptée : `^[A-Z]{5,7}$` (`école` → `ECOLE`).

## `GET /apps/xmgame/words?lang=fr`

```json
{ "success": true, "message": "OK",
  "data": { "lang": "fr", "words": ["ECOLE", "LAPIN"], "updated_at": "2026-12-02T22:10:00Z" } }
```

- En-têtes : `ETag`, `Cache-Control: public, no-cache`, `Access-Control-Expose-Headers: ETag`.
- `If-None-Match: <ETag>` → `304` sans corps si la liste n'a pas changé. Dans un navigateur,
  un `fetch` ordinaire suffit : le cache HTTP envoie lui-même `If-None-Match` et rend la copie
  en cache sur `304`.
- L'ETag change à chaque ajout ou retrait.

## `POST /apps/xmgame/words`

```http
POST /apps/xmgame/words
X-App-Id: xmgame
Content-Type: application/json

{ "lang": "fr", "word": "Lapin", "device_id": "3f2b9c1e-8a4d-4e7f-9b21-6c0d5e4a7f10" }
```

| Cas | Code | `errors.error` |
| - | - | - |
| Mot ajouté | `201` | — |
| Déjà présent (sans appel à Wiktionary) | `200` | — |
| Langue absente ou hors `fr` / `en` | `422` | `INVALID_LANG` |
| Mot absent ou hors `^[A-Z]{5,7}$` | `422` | `INVALID_WORD` |
| `device_id` fourni mais non-UUID | `422` | (`errors.device_id`) |
| Pas un mot de la langue selon Wiktionary | `422` | `WORD_NOT_FOUND` |
| Mot retiré par un admin | `422` | `WORD_REMOVED` |
| Limite de débit atteinte (`Retry-After: 3600`) | `429` | `RATE_LIMITED` |
| Wiktionary injoignable, en 429 ou en erreur (`Retry-After: 60`) | `503` | `DICTIONARY_UNAVAILABLE` |

Corps de succès : `{ "lang": "fr", "word": "LAPIN" }`.

- `device_id` : UUID de l'appareil, la même valeur que pour `/auth/send-code`. Facultatif,
  mais sans lui tous les invités d'une même IP partagent la même limite.
- JWT facultatif : s'il est fourni, il doit être valide (sinon `401`) ; l'ajout est rattaché
  au compte.

### Vérification Wiktionary

Même méthode que le client (`src/games/motdujour/dictionary.ts`) :

1. `opensearch` sur `https://{lang}.wiktionary.org/w/api.php` avec le mot en minuscules ;
   seuls les titres entièrement en minuscules (pas de nom propre), d'un seul mot, et dont la
   forme normalisée égale le mot proposé sont retenus.
2. `query&prop=categories` sur ces titres : accepté si l'un porte une des catégories
   - `fr` : `Catégorie:Lemmes en français`, `Catégorie:Formes de verbes en français`,
     `Catégorie:Formes de noms communs en français`, `Catégorie:Formes d’adjectifs en français` ;
   - `en` : `Category:English lemmas`, `Category:English non-lemma forms`.

Les requêtes portent un `User-Agent` identifiant l'API (règle Wikimedia), délai de 5 s.

### Limite de débit

Seules les nouvelles vérifications comptent (mot absent de la liste, accepté ou non) :

- 20 par heure par `device_id` + IP ;
- 100 par heure par IP, tous appareils confondus.

## Modération (JWT `ADMINISTRATEUR` / `SUPERADMINISTRATEUR`)

- `GET /apps/xmgame/admin/words?lang=fr` : toutes les lignes, actives et retirées, avec
  `added_by_device_id`, `added_by_user_id`, `created_at`, `removed_at`, `removed_by_user_id`.
- `DELETE /apps/xmgame/admin/words/fr/LAPIN` : retire le mot de la liste publique et le
  **bloque** (un nouvel ajout répond `422 WORD_REMOVED`).
- `DELETE /apps/xmgame/admin/words/fr/LAPIN?purge=1` : efface la ligne ; le mot pourra être
  proposé de nouveau.
- Mot absent de la liste : `404 WORD_NOT_IN_LIST`.

## Environnement de test

`https://dev-cmem2.journauxdebord.com` : base distincte de la production, la liste y est donc
propre à dev.
