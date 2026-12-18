# Guide — Plugin Traque

Version 1.0.0 · Base URL : `/traque`

> Référence complète : [API_TRAQUE_ENDPOINTS.json](API_TRAQUE_ENDPOINTS.json)

## Table des matières

- [Vue d'ensemble](#vue-densemble)
- [Authentification](#authentification)
- [Création du personnage](#création-du-personnage)
- [Monstres](#monstres)
- [Combat](#combat)
- [Joueur — profil et actions](#joueur--profil-et-actions)
- [Journal, achievements, bestiaire](#journal-achievements-bestiaire)
- [Leaderboard](#leaderboard)
- [Rôles de jeu](#rôles-de-jeu)
- [Codes d'erreur](#codes-derreur)

---

## Vue d'ensemble

Le plugin Traque est un jeu de chasse aux monstres géolocalisé (type D&D) :
combat au tour par tour, monstres avec respawn, biomes détectés via Overpass OSM,
achievements, bestiaire et classements.

| Domaine | Endpoints |
| --- | --- |
| Monstres | `GET /traque/monsters/nearby`, `POST /traque/monsters/{id}/respawn` |
| Combat | `POST /traque/combat/start`, `/attack`, `/flee` |
| Joueur | `POST /traque/players/create`, `GET /traque/players/check-name`, `GET /traque/players/me`, `POST .../me/levelup`, `POST .../me/rest`, `PUT .../me/settings`, `POST .../me/push-token` |
| Progression | `GET /traque/players/me/journal`, `.../achievements`, `.../bestiary` |
| Classement | `GET /traque/leaderboard` |

### Format d'erreur

Toutes les erreurs retournent le code machine dans `errors.error` :

```json
{ "success": false, "message": "Consentement GPS requis", "errors": { "error": "gps_consent_required" } }
```

---

## Authentification

**JWT Bearer obligatoire sur tous les endpoints** `/traque/*` :

```http
Authorization: Bearer {jwt_token}
```

L'inscription passe par le core : `POST /users/register` avec le champ `birthdate`
(`YYYY-MM-DD`) — optionnel en général, mais **obligatoire pour jouer à Traque**
(16 ans ou plus, sinon `422 age_restriction`).

---

## Création du personnage

### POST /traque/players/create

Crée le personnage du joueur connecté (**une seule fois** — `409 character_exists` ensuite).

```json
{
  "character_name": "Thorin le Sombre",
  "class": "ranger",
  "race": "elf",
  "gps_consent": true,
  "stat_distribution": {
    "stat_for": 10, "stat_dex": 14, "stat_con": 11,
    "stat_int": 10, "stat_sag": 11, "stat_cha": 10
  }
}
```

| Champ | Contraintes |
| --- | --- |
| `character_name` | requis, max 50 chars |
| `class` | `warrior` \| `mage` \| `ranger` \| `cleric` \| `rogue` |
| `race` | `human` \| `elf` \| `dwarf` \| `half_orc` |
| `gps_consent` | doit être `true` — sinon `422 gps_consent_required` |
| `birthdate` | `YYYY-MM-DD` — requis seulement si le compte n'a pas de date de naissance |
| `stat_distribution` | somme des deltas depuis 10 = exactement 6 ; chaque stat 10–18 |

**Âge minimum : 16 ans**, quel que soit le mode d'inscription. Le contrôle vient après les autres
validations. La date de naissance du compte (`date_of_birth`) prime : `birthdate` est alors ignoré.
Sinon, `birthdate` est exigé, puis enregistré au compte si l'âge suffit. Une date refusée n'est pas
enregistrée. Les personnages créés avant cette règle ne sont pas recontrôlés.

Bonus de classe et de race appliqués côté serveur, en plus des six points libres. Ne pas les
inclure dans `stat_distribution`. Les PV initiaux utilisent la CON bonifiée.

| Classe | Bonus |
| - | - |
| `warrior` | `stat_for` +2, `stat_con` +2 |
| `mage` | `stat_int` +2, `stat_sag` +2 |
| `ranger` | `stat_dex` +2, `stat_sag` +1, `stat_for` +1 |
| `cleric` | `stat_sag` +2, `stat_cha` +2 |
| `rogue` | `stat_dex` +3, `stat_cha` +1 |

| Race | Bonus |
| --- | --- |
| `elf` | `stat_dex` +1 |
| `dwarf` | `stat_con` +1 |
| `half_orc` | `stat_for` +1 |
| `human` | +1 point de compétence au niveau 1 |

Réponse `201` : objet joueur complet (`player_id`, stats, `hp_max`, `gems`,
`location_visibility`, `pvp_enabled`…).

### GET /traque/players/check-name

Vérifie la disponibilité d'un nom avant création : `?name=Thorin` → `{ available: true }`.

---

## Monstres

### GET /traque/monsters/nearby

Retourne les monstres vivants dans un rayon donné, avec scaling de niveau.

```http
GET /traque/monsters/nearby?lat=45.5123&lng=-73.6123&radius=500
Authorization: Bearer {jwt_token}
```

| Paramètre | Détail |
| --- | --- |
| `lat`, `lng` | float, requis |
| `radius` | int, optionnel — défaut 500 m, max 2000 m |

Notes :

- Les monstres `is_alive=0` sont exclus.
- Scaling : niveau du personnage lu en base (1 sans personnage), ± 2 au hasard, × 1,2 ou 1,3
  selon le biome, borné à 1–20. Un boss garde son niveau de base.
- L'en-tête `X-Player-Level` est ignoré : ne plus l'envoyer.
- Un monstre tué réapparaît 2 h plus tard, au même endroit et avec le même biome.
- `biome` choisi à la création du monstre, ou détecté via Overpass OSM s'il est omis :
  `forest` \| `peak` \| `water` \| `cemetery` \| `worship` \| `industrial` \| `urban` (défaut).

Réponse `200` : tableau de monstres (`id`, `name`, `asset_key`, `level`, `lat`, `lng`,
`hp_max`, `hp_current`, `ac`, `damage_dice`, `xp_reward`, `behavior_type`, `biome`,
`is_boss`, `special_attack`, `save_dc`, `save_stat`).

### POST /traque/monsters/{id}/respawn

Rôle `traque_admin` requis (`403` sinon). Marque le monstre comme mort et fixe
`respawn_at = NOW() + 2 h`. Une victoire en combat le fait déjà côté serveur.
Réponse `200` : `{ id, is_alive: false, respawn_at }`. `404` si monstre introuvable.

---

## Combat

Le client lance ses dés localement ; le serveur **valide, applique les dégâts et
calcule la contre-attaque**.

### POST /traque/combat/start

```json
{ "monster_id": 2 }
```

Réponse `201` : `{ session_id, monster: {...}, player: {...} }`.

| Erreur | Signification |
| --- | --- |
| 404 `player_not_found` | Personnage pas encore créé |
| 409 `monster_dead` | Attendre le respawn |
| 409 `session_already_active` | Session déjà ouverte — `data.session_id` retourné pour reconnexion |

Un combat resté 30 minutes sans action est clos (`fled`, sans entrée au journal) au `start` suivant.

### POST /traque/combat/attack

```json
{
  "session_id": 99,
  "attack_roll": 17,
  "damage_roll": 9,
  "stat_mod": 2
}
```

Réponse `200` :

```json
{
  "hit": true,
  "damage_dealt": 9,
  "monster_hp_current": 75,
  "monster_dead": false,
  "counter_attack": { "hit": true, "attack_roll": 14, "damage_dealt": 8, "player_hp_current": 22 },
  "saving_throw": { "roll": 6, "modifier": 1, "total": 7, "dc": 12, "success": false },
  "poison": { "damage": 2, "turns_left": 3 },
  "player_hp_current": 22,
  "player_dead": false,
  "log": [ { "actor": "player", "action": "attack", "roll": 17, "result": 9, "text": "..." } ],
  "xp_earned": 0,
  "new_achievements": null,
  "new_level": null
}
```

- `monster_hp_current` part des PV annoncés par `start` et suit ce combat seulement.
- Le monstre attaque avec `1d20 + floor(niveau / 2)` contre la CA du joueur.
- `saving_throw` : `null` sauf si le monstre touche, que le joueur survit et que `special_attack`
  n'est pas `none`. Jet `1d20` + modificateur de `save_stat` contre `save_dc`.
- `poison` : `null` sans poison. Un jet raté pose 2 dégâts par tour pendant 3 tours ; les poisons se
  cumulent. `damage` est subi au début de cette attaque, avant le jet du joueur ; `turns_left` est
  la durée restante du plus long.

Cas particuliers :

- **Mort par poison** : `player_dead=true`, `hit=false`, `counter_attack=null`. L'attaque du joueur
  n'a pas lieu.
- **Victoire** (`monster_dead=true`) : `counter_attack=null`, `xp_earned > 0`,
  `new_achievements` tableau ou null, `new_level` int ou null.
- **Défaite** (`player_dead=true`) : PV restaurés à 30 % de `hp_max`, session `status=defeat`.

| Erreur | Signification |
| --- | --- |
| 400 | `session_id`, `attack_roll` ou `damage_roll` manquant |
| 404 | Session introuvable ou appartient à un autre joueur |
| 409 | Session déjà terminée |
| 422 | `attack_roll` hors [1,20] ou `damage_roll` \< 0 |

### POST /traque/combat/flee

```json
{ "session_id": 99, "dex_roll": 14, "stat_dex": 12 }
```

Succès si `dex_roll + floor((stat_dex − 10) / 2) >= 10`.
Échec : `fled=false`, avec `counter_attack`, `saving_throw`, `poison`, `player_hp_current`,
`player_dead` et `session_status` (`active`, ou `defeat` si le joueur tombe à 0 PV). Les poisons en
cours n'agissent pas lors d'une fuite.

---

## Joueur — profil et actions

### GET /traque/players/me

Profil complet : identité, classe/race, niveau, XP (`xp_next_level`), PV, stats,
`skill_points_available`, `gems`, préférences. `404` si personnage pas encore créé.

### POST /traque/players/me/levelup

Monte de niveau si XP suffisant (appelé automatiquement après victoire, ou manuellement).
Réponse : `{ new_level, hp_max, hp_gained, skill_points_available, new_achievements }`
ou `{ already_max: true }` si XP insuffisant ou niveau 20 atteint.

### POST /traque/players/me/rest

Repos du personnage — soigne et déclenche un cooldown.

| `?type=` | Effet | Cooldown |
| --- | --- | --- |
| `active` (défaut) | Soigne 50 % des PV manquants (min 1) | 30 min |
| `full` | PV au maximum | 4 h |

Retourne le profil complet mis à jour avec `rest_available_at` (ISO 8601 UTC).
`409 rest_cooldown` si le repos n'est pas encore disponible.

### PUT /traque/players/me/settings

```json
{ "location_visibility": "group", "pvp_enabled": true }
```

`location_visibility` : `all` \| `group` \| `friends`. Retourne le profil complet mis à jour.

### POST /traque/players/me/push-token

Enregistre le token FCM pour notifications push :
`{ "fcm_token": "...", "device_id": "..." }` → `{ registered: true }`.

---

## Journal, achievements, bestiaire

| Endpoint | Contenu |
| --- | --- |
| `GET /traque/players/me/journal` | 50 dernières entrées : `{ monster_name, monster_level, outcome: victory\|defeat\|fled, xp_earned, occurred_at }` |
| `GET /traque/players/me/achievements` | Tous les achievements : `{ slug, title_fr, description_fr, icon_key, unlocked, unlocked_at }` |
| `GET /traque/players/me/bestiary` | Monstres vaincus (kills ≥ 1) avec lore : `{ monster_id, name, asset_key, lore, kills, first_kill_at }` |

---

## Leaderboard

### GET /traque/leaderboard

```http
GET /traque/leaderboard?type=class&value=ranger&limit=20
```

| Paramètre | Détail |
| --- | --- |
| `type` | requis — `global` \| `biome` \| `class` |
| `value` | requis si `type=biome` ou `class` (ex. `forest`, `ranger`) |
| `limit` | optionnel — défaut 20, max 100 |

Réponse `200` : `[ { rank, player_id, display_name, level, xp, class } ]`.

---

## Rôles de jeu

Les rôles Traque (`gm`, `traque_admin`) vivent dans `traque_roles`, indépendamment des rôles
CMEM2 (`ADMINISTRATEUR` / `UTILISATEUR`). Un même compte peut être joueur et Maître de Jeu.
Un rôle est actif tant que `revoked_at IS NULL` ; une révocation conserve la ligne pour l'audit.

Le rang de Maître de Jeu (`gm`) est accordé automatiquement à l'atteinte du **niveau 15** :
la réponse de `POST /traque/players/me/levelup` porte alors `gm_granted: true`.

### GET /traque/roles/me

Tout usager connecté. Réponse `200 { "roles": ["traque_admin"] }`, liste vide sans rôle.

### POST /traque/admin/roles/grant

Rôle `traque_admin` requis. Corps : `{ "user_id": 42, "role": "gm" }`.
Réponse `201` avec la ligne créée. `409` si le rôle est déjà actif, `422` si le rôle est inconnu.
Un rôle révoqué puis réaccordé réutilise sa ligne (contrainte unique sur `user_id` + `role`).

### DELETE /traque/admin/roles/revoke

Rôle `traque_admin` requis. Corps : `{ "user_id": 42, "role": "gm" }`.
Positionne `revoked_at` et répond `200 { revoked_at }`. `404` si le rôle est absent ou déjà révoqué.

### GET /traque/admin/roles/log

Rôle `traque_admin` requis. Journal complet, révocations comprises, du plus récent au plus ancien.
Paramètre `limit` optionnel (défaut 200, max 500). Chaque ligne porte `user_email` et
`granted_by_email`.

---

## Administration

Rôle `traque_admin` requis partout : `403` sinon. Les listes acceptent `q`, `page` (défaut 1) et
`per_page` (défaut 50, max 100), et renvoient `total`, `page` et `per_page`.

### Joueurs

| Route | Effet |
| - | - |
| `GET /traque/admin/players` | Liste `players` ; `q` cherche dans le nom du personnage et le courriel |
| `GET /traque/admin/players/{user_id}` | Personnage complet, avec `user_id`, `roles`, `combat_count`, `created_at` |
| `PATCH /traque/admin/players/{user_id}` | Corrige `character_name`, `hp_current` (0 à `hp_max`) ou `xp` ; renvoie le détail |

Corriger `xp` ne change pas le niveau : le joueur passe toujours par `levelup`. Tout autre champ
est refusé (`422 invalid_field`).

### Monstres

| Route | Effet |
| - | - |
| `GET /traque/admin/monsters` | Liste `monsters`, morts compris ; `q` cherche dans le nom |
| `POST /traque/admin/monsters` | Crée un monstre (`201`) |
| `GET /traque/admin/monsters/{id}` | Détail, valeurs de base sans scaling |
| `PUT /traque/admin/monsters/{id}` | Modifie les seuls champs envoyés |
| `DELETE /traque/admin/monsters/{id}` | Supprime ; `409 monster_in_use` s'il figure dans un combat ou un bestiaire |

| Champ | Contraintes |
| - | - |
| `name`, `asset_key` | requis, max 100 et 80 caractères |
| `level_base` | requis, 1 à 20 |
| `lat`, `lng` | requis, nombres |
| `hp_max` | requis, 1 à 65535 |
| `lore` | texte ou `null` |
| `ac`, `save_dc` | 0 à 50, 0 à 30 |
| `damage_dice` | `1d6`, `2d8+3` |
| `xp_reward`, `move_radius_m` | 0 à 65535 |
| `behavior_type` | `static` \| `patrol` \| `roam` \| `elusive` |
| `biome` | `forest` \| `peak` \| `water` \| `cemetery` \| `worship` \| `industrial` \| `urban` |
| `special_attack`, `save_stat` | `none` \| `poison` \| `spell`, `con` \| `sag` |
| `spawn_hour_start`, `spawn_hour_end` | heures UTC 0 à 23, ensemble ou `null` toutes les deux |
| `is_boss`, `is_alive` | booléens |

À la création, un `biome` omis est détecté par Overpass OSM. Si le service ne répond pas :
`503 biome_detection_failed`, à réessayer ou à créer en donnant `biome`.

Pour retirer un monstre déjà combattu : `PUT { "is_alive": false }`. `is_alive: true` le remet en
jeu avec tous ses points de vie. `hp_current` et `respawn_at` sont en lecture seule.

---

## Maîtres de Jeu

Le rôle `gm` s'accorde et se révoque par `/traque/admin/roles/*`. Le profil porte en plus un
statut : un MJ `suspended` garde son rôle et lit son profil, mais ne peut plus agir. La suspension
survit à une révocation suivie d'un nouvel accord.

| Route | Rôle | Effet |
| - | - | - |
| `GET /traque/gm/me` | `gm` | Profil : `user_id`, `status`, `sector_name`, `sector_lore`, `sector_polygon`, `sector_biome` |
| `PUT /traque/gm/sector` | `gm` | Modifie les seuls champs `sector_*` envoyés, `null` efface ; renvoie le profil |
| `GET /traque/admin/gm/list` | `traque_admin` | Liste `gms` paginée ; `q` cherche dans le courriel, le personnage et le secteur |
| `PUT /traque/admin/gm/{user_id}/status` | `traque_admin` | `{ "status": "active" }` ou `"suspended"` ; `404` si le compte n'est pas MJ |

Un MJ qui n'a rien renseigné est `active`, avec des champs `sector_*` à `null`.

- `sector_polygon` : GeoJSON `Polygon`, positions `[lng, lat]`, anneaux fermés d'au moins 4 points,
  1000 points au plus.
- `sector_biome` : mêmes valeurs que le `biome` d'un monstre. `sector_name` : 100 caractères max.

Le secteur est déclaratif : il ne donne aucun droit sur les monstres, réservés à `traque_admin`.

---

## Codes d'erreur

| Code machine | HTTP | Contexte |
| --- | --- | --- |
| `age_restriction` | 422 | Inscription ou création de personnage — moins de 16 ans |
| `birthdate_required` | 422 | Création de personnage — date de naissance inconnue |
| `invalid_birthdate` | 422 | Création de personnage — date mal formée, inexistante ou future |
| `invalid_field` | 422 | Administration et secteur MJ — champ inconnu, absent ou hors bornes |
| `gm_suspended` | 403 | Maître de Jeu suspendu qui modifie son secteur |
| `biome_detection_failed` | 503 | Création d'un monstre sans `biome`, Overpass indisponible |
| `monster_in_use` | 409 | Suppression d'un monstre déjà combattu |
| `gps_consent_required` | 422 | Création personnage sans consentement GPS |
| `invalid_stat_distribution` | 422 | Somme des deltas ≠ 6 ou stat hors 10–18 |
| `character_name_required` | 422 | Nom de personnage manquant |
| `character_exists` | 409 | Personnage déjà créé |
| `player_not_found` | 404 | Personnage pas encore créé |
| `monster_dead` | 409 | Combat contre un monstre mort |
| `session_already_active` | 409 | Session de combat déjà ouverte |
| `rest_cooldown` | 409 | Repos pas encore disponible (`rest_available_at`) |
