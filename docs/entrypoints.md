# Index des docs JSON d'endpoints

Chaque module expose sa documentation d'API au format JSON. Ces fichiers décrivent les routes réellement implémentées dans `src/` (audit docs ↔ code : 2026-07-06).

| Fichier | Routes | Description |
| - | - | - |
| [core/API_ENDPOINTS.json](docs-api/core/API_ENDPOINTS.json) | 94 | API cœur : auth JWT/OTP, users, groups (dont `/groups/{id}/modules` — plan équipe), files, tags, stats, métadonnées de clé e2e (`/users/me/e2e-key`), lien compte ↔ application (`/users/me/apps`, délier), export des données (`/users/me/export`), suppression de compte et restauration. Document de référence transmis aux clients. |
| [ics/API_ICS_ENDPOINTS.json](docs-api/ics/API_ICS_ENDPOINTS.json) | 52 | Calendriers ICS/CalDAV : préférence d'affichage par usager (`hidden`, `/calendars/{id}/preferences`), événements, occurrences, todos, journaux, partage, sessions de temps par tâche. Rappels unifiés (v2.22.0) : champ `notifications` EMAIL/DISPLAY par élément, `/notifications/defaults` (défauts par type), `/notifications/devices` (appareils), cron unifié courriel + push. `/notifications/email*` et `/notifications/send-email` retirés (v2.26.0, 404). |
| [contacts/API_CONTACTS_ENDPOINTS.json](docs-api/contacts/API_CONTACTS_ENDPOINTS.json) | 19 | Pilier Contacts : fiches personnes/organisations, vCard 4.0 import/export, cap `max_contacts`, chiffrement de bout en bout, CRM (interactions, `/opportunites`), corbeille (`/contacts/deleted` + restore). |
| [projets/API_PROJETS_ENDPOINTS.json](docs-api/projets/API_PROJETS_ENDPOINTS.json) | 18 | Gestion de projet : tâches, hiérarchie/dépendances (DAG), round-trip JSON, export `.ics` VEVENT, corbeille projets et tâches (`/deleted` + restore). |
| [links/API_LINKS_ENDPOINTS.json](docs-api/links/API_LINKS_ENDPOINTS.json) | 3 | Liens croisés bidirectionnels entre entités (event, task, journal, project, project_task, file, contact, interaction, opportunite) : création idempotente, liste enrichie du titre cible, suppression, cascade de purge. |
| [booking/API_BOOKING_ENDPOINTS.json](docs-api/booking/API_BOOKING_ENDPOINTS.json) | 7 | Réservation publique : page hôte (`/booking/page`, JWT), créneaux libres et réservation atomique par slug (public, rate-limité), annulation par token. |
| [carte_ouverte/API_CARTE_OUVERTE_ENDPOINTS.json](docs-api/carte_ouverte/API_CARTE_OUVERTE_ENDPOINTS.json) | 3 | Carte ouverte (public, rate-limité, coordonnées jamais journalisées) : provenance des couches (`/carte/couches`), croisement d'un point avec les limites administratives (section `territoire` : municipalité, MRC, région, CSS francophone et CS anglophone), les 5 couches « terrain », services à proximité pour tout le Québec — écoles, santé, épiceries à 50 km —, chantiers routiers à 500 m et projets du PQI de la municipalité (`/carte/fiche`) ; couche « Travaux » en GeoJSON brut (`/carte/travaux`). Import CLI par municipalité, `--services` et `--limites` ; ingestion planifiée des travaux et du PQI (`import_travaux.php`). |
| [app_words/API_APP_WORDS_ENDPOINTS.json](docs-api/app_words/API_APP_WORDS_ENDPOINTS.json) | 4 | Listes de mots validés partagées par application (Wondloop « Mot du jour ») : lecture publique avec `ETag` / `304`, ajout ouvert aux invités revérifié sur Wiktionary (rate-limité), modération admin (retrait bloquant, effacement). |
| [items/API_ITEMS_ENDPOINTS.json](docs-api/items/API_ITEMS_ENDPOINTS.json) | 13 | Gestionnaire d'items génériques — privé / public / partagé, catégories, permissions par utilisateur. |
| [quiz/API_QUIZ_ENDPOINTS_v1_0_0.json](docs-api/quiz/API_QUIZ_ENDPOINTS_v1_0_0.json) | 17 | Quiz temps réel : CRUD quiz/questions, sessions animateur (JWT) et participants (participant_token). |
| [jesaisquand/API_JESAISQUAND_ENDPOINTS.json](docs-api/jesaisquand/API_JESAISQUAND_ENDPOINTS.json) | 10 | « Je sais quand » : paquets de cartes chronologiques (solo), parties multijoueur au tour par tour arbitrées par le serveur (invités, jeton joueur, dates des mains jamais exposées, `304` sur `?depuis=`), import admin des paquets, illustration et crédit des cartes journalisés. |
| [puzzle/API_PUZZLE_ENDPOINTS.json](docs-api/puzzle/API_PUZZLE_ENDPOINTS.json) | 22 | Plugin puzzle : carrousel, thèmes, livraison d'images, backup en ligne, casse-têtes partagés par lien, jusqu'à 6 joueurs (pick/drop). Auth device_token, gratuit et sans compte sauf invitation par pseudonyme et `backup/claim`. |
| [puzzle/API_PUZZLE_ADMIN_MANAGER.json](docs-api/puzzle/API_PUZZLE_ADMIN_MANAGER.json) | 17 | Administration puzzle pour le SPA React : CRUD images et thèmes, tri, associations, livraison images admin. JWT ADMINISTRATEUR. |
| [webdevice/API_WEBDEVICE_ENDPOINTS.json](docs-api/webdevice/API_WEBDEVICE_ENDPOINTS.json) | 10 (+5 alias) | Devices Android (table `android_devices`), web et Windows (table `web_devices`) : register + pseudonyme. Routes `/v2/devices/windows/*` identiques en alias de web. |
| [access/API_ACCESS_ENDPOINTS.json](docs-api/access/API_ACCESS_ENDPOINTS.json) | 12 | `GET /v2/access/status` — statut d'accès dérivé de l'approbation du compte (source `approval`, modules cochés), toutes plateformes. Plus d'abonnement : `/v2/billing/*`, `/v2/subscriptions/*` et `/subscription/*` retirés (404). Accès sur approbation : `PUT /users/{id}/access-status`, `POST/GET/DELETE /invitations`, `GET/PUT /users/{id}/modules` (modules cochés), codes 403 `ACCOUNT_PENDING` / `ACCOUNT_SUSPENDED`. Caps de ressources à trois niveaux : `GET /caps/defaults`, `GET/PUT /users/{id}/caps`, `GET/PUT /groups/{id}/caps`. |
| [traque/API_TRAQUE_ENDPOINTS.json](docs-api/traque/API_TRAQUE_ENDPOINTS.json) | 33 | Jeu Traque : monstres géolocalisés (OSM), combat, personnage (création, repos, level-up), bestiaire, leaderboard, rôles de jeu, administration (joueurs, monstres, Maîtres de Jeu). |
| [pomo/API_POMO_ENDPOINTS_v4_0_0.json](docs-api/pomo/API_POMO_ENDPOINTS_v4_0_0.json) | 10 | Plugin Pomodoro v4.0.0 (PWA, `app_id=pomodoro`, directive #690) : synchro JWT « local d'abord » `GET/POST /pomo/sessions`, `PUT/DELETE /pomo/sessions/{id}`, idem `/pomo/tasks`, `GET/PUT /pomo/settings` — ids UUID v4 client, delta `?since=` (`items`, `deleted`, `serverTime`), tombstones, `If-Unmodified-Since` → 409. Sessions liées à une tâche cmemweb par `cmemTaskKey` (`project:<id>` / `todo:<id>`, directive #778). `POST /pomo/engagement` (Ph1A) retiré en 3.0.0 (directive #701), `POST /pomo/support` (Ph1B) retiré en 4.0.0 (directive #758, remplacé par `POST /support`). Pas de Stripe ni de `/pomo/stats`. |
| [push/API_PUSH_ENDPOINTS.json](docs-api/push/API_PUSH_ENDPOINTS.json) | 3 | Notifications push web (VAPID) : clé publique, subscriptions par appareil. `/push/preferences` retiré (v2.26.0, 404) : réglages via `/notifications/defaults` et `/notifications/devices`. |
| [modules/API_MODULES_ENDPOINTS.json](docs-api/modules/API_MODULES_ENDPOINTS.json) | 4 | Registre de modules activables : gating par plan (`available`), interrupteur usager (`enabled`), quota serveur. Plan équipe : `GET/PATCH /groups/{id}/modules[/{key}]`, fusionnés dans `GET /modules`. |
| [ai/API_AI_ENDPOINTS.json](docs-api/ai/API_AI_ENDPOINTS.json) | 2 | Proxy IA — `POST /ai/summarize` (résumé d'agenda), `GET /ai/usage`. Budget mensuel en dollars réservé avant l'appel modèle, clé Anthropic serveur seule, consigne fixe (pas de prompt libre). |
| [mcp/API_MCP_ENDPOINTS.json](docs-api/mcp/API_MCP_ENDPOINTS.json) | 12 | Serveur MCP pour Claude : `POST /mcp` JSON-RPC 2.0 sans état (`initialize`, `ping`, `tools/list`, `tools/call`), `GET`/`DELETE` → 405. Huit outils en lecture : calendriers possédés + partagés, événements (récurrences développées), recherche, disponibilités, tâches de calendrier et de projet, projets, liens croisés (`list_links`). Six outils en écriture (`create_event`, `update_event`, `delete_event` — série entière ou une occurrence par `occurrence_date`, `create_task`, `update_task`, `delete_task` — tâches de calendrier et de projet, avec hiérarchie et dépendances) sous `calendar.write` / `tasks.write`, accordés par une case à cocher du consentement, journalisés dans `mcp_audit`. Module `mcp` coché + activé, limite par usager, 401 avec `WWW-Authenticate` `resource_metadata`. Connexion OAuth 2.1 : `/.well-known/oauth-protected-resource[/mcp]`, `/.well-known/oauth-authorization-server`, `POST /oauth/register` (DCR) ou `client_id` en URL de document de métadonnées (CIMD), `/oauth/authorize` (page OTP + consentement servie par cmem2), `POST /oauth/token` (PKCE S256, rafraîchissement rotatif), `POST /oauth/revoke`, applications connectées `GET/DELETE /oauth/clients` (JWT). Scopes `calendar.read`, `tasks.read`, `calendar.write`, `tasks.write`, `offline_access`. JWT de dev en plus (lecture seule, `MCP_DEV_ALLOW_JWT`, ignoré en production). |
| [support/API_SUPPORT_ENDPOINTS.json](docs-api/support/API_SUPPORT_ENDPOINTS.json) | 1 | Support commun aux applications JdB (directive #743) : `POST /support` (JWT, `app_id` connu, `kind` support/amelioration/bug, `reference_id` SUP-AAAA-NNNNNN, 5 demandes/heure/compte toutes applications). `POST /pomo/support` retiré (#758). |
| [assistant/API_ASSISTANT_ENDPOINTS.json](docs-api/assistant/API_ASSISTANT_ENDPOINTS.json) | 18 | Module Assistant — `POST /assistant/chat` (JSON ou SSE), consentement Loi 25 (`/assistant/consent`), historique (`/assistant/conversations`), journal et confirmation des suppressions (`/assistant/actions`), `GET /assistant/usage`, SMTP personnel des rappels (`/assistant/smtp`, `POST /assistant/smtp/test`), résumé quotidien par courriel (`/assistant/daily-summary`). Outils sur les tâches et leurs rappels ; budget IA commun avec `/ai/summarize`. |

## Guides narratifs par module

Chaque guide complète le JSON avec les flux d'intégration, exemples et codes d'erreur
(audit guides ↔ JSON ↔ code : 2026-07-06).

| Guide | Contenu |
| - | - |
| [core/GUIDE.md](docs-api/core/GUIDE.md) | Auth JWT/OTP, device tokens, users, groupes, fichiers (accessibilité, SVG→PNG), tags, stats, abonnements. |
| [ics/GUIDE.md](docs-api/ics/GUIDE.md) | Calendriers, événements récurrents, occurrences, VTODO/VJOURNAL/VFREEBUSY, partage public, CalDAV, rappels unifiés (forme, sémantique, codes 422, envoi). |
| [contacts/GUIDE.md](docs-api/contacts/GUIDE.md) | Fiches contacts, champs répétables, vCard 4.0 et import, cap de plan, chiffrement de bout en bout, envoi de courriel, CRM (interactions, opportunités), GED, relance. |
| [support/GUIDE.md](docs-api/support/GUIDE.md) | `POST /support` : champs, résolution d'`app_id`, limite horaire, courriels. |
| [links/GUIDE.md](docs-api/links/GUIDE.md) | Modèle polymorphe des liens, règles (idempotence, sens inverse, scoping propriétaire), cascade de purge. |
| [booking/GUIDE.md](docs-api/booking/GUIDE.md) | Gating par plan, endpoints hôte et publics, génération des zones, cron, erreurs. |
| [carte_ouverte/GUIDE.md](docs-api/carte_ouverte/GUIDE.md) | Section « Territoire » (limites administratives, mise à jour mensuelle MEQ), fiche « terrain » par couche, services à proximité (50 km, haversine), travaux routiers (6 sources, normalisation, minimisation) et projets du PQI, couche `/carte/travaux`, vie privée, emprise municipale, import CLI et ingestion planifiée, erreurs. |
| [app_words/GUIDE.md](docs-api/app_words/GUIDE.md) | Normalisation des mots, revalidation `ETag`, vérification Wiktionary, limite de débit, codes d'erreur, modération. |
| [items/GUIDE.md](docs-api/items/GUIDE.md) | Items privés/publics/partagés, catégories, permissions par utilisateur. |
| [quiz/GUIDE.md](docs-api/quiz/GUIDE.md) | Flux animateur (JWT) et participant (participant_token), sessions, leaderboard. |
| [jesaisquand/GUIDE.md](docs-api/jesaisquand/GUIDE.md) | Flux salon → démarrage → interrogation `?depuis=` → coups, règles de pose, champs jamais exposés, import et édition admin des cartes. |
| [puzzle/GUIDE.md](docs-api/puzzle/GUIDE.md) | Client mobile Flutter : carrousel, thèmes, backup/claim, casse-têtes partagés (pick/drop). |
| [puzzle/guide_image_manager.md](docs-api/puzzle/guide_image_manager.md) | SPA React d'administration des images et thèmes. |
| [webdevice/GUIDE.md](docs-api/webdevice/GUIDE.md) | Devices Android, web, Windows (alias `/v2/devices/windows/*`), pseudonyme multi-plateforme. |
| [access/GUIDE.md](docs-api/access/GUIDE.md) | `GET /v2/access/status` — matrice d'accès premium par plateforme. Accès sur approbation (pending/approved/suspended), invitations admin. |
| [traque/GUIDE.md](docs-api/traque/GUIDE.md) | Personnage, monstres géolocalisés, combat, repos, bestiaire, leaderboard. |
| [pomo/GUIDE.md](docs-api/pomo/GUIDE.md) | Support et synchronisation de la PWA Pomodoro (ids client, delta `since`, tombstones, conflits) . |
| [push/GUIDE.md](docs-api/push/GUIDE.md) | Flux d'abonnement Web Push, préférences (dépréciées), sélection commune courriel + push, idempotence par appareil (`reminder_log`), purge 410 et 90 jours, cron unifié. |
| [modules/GUIDE.md](docs-api/modules/GUIDE.md) | Trois états (disponible / activé / quota), mapping plan→modules, rétro-fit des pans livrés, codes d'erreur du gating, plan équipe (fusion perso ∪ groupe). |
| [ai/GUIDE.md](docs-api/ai/GUIDE.md) | Contrat de confidentialité (métadonnées seulement, jamais de corps de journal), quota avant appel, consigne fixe côté serveur. |
| [mcp/GUIDE.md](docs-api/mcp/GUIDE.md) | Connexion OAuth 2.1 de Claude (découverte, DCR et CIMD, page de consentement, jetons, révocation, applications connectées, Loi 25), transport sans état, prérequis et codes HTTP, méthodes JSON-RPC, outils en lecture et paramètre `project` de `list_tasks`, outils en écriture (calendrier cible, horaires, rappels, tâches de projet avec `parent_id` / `depends_on`, refus chiffré, journal `mcp_audit`), ce que Claude voit (partages, chiffrement), configuration `.env`, essai avec MCP Inspector. |
| [assistant/GUIDE.md](docs-api/assistant/GUIDE.md) | Prérequis (module coché + activé, consentement), chat JSON et SSE, outils, confirmation des suppressions, budget IA, SMTP personnel, codes d'erreur, données envoyées. |

## Exploitation (cron)

| Document | Contenu |
| - | - |
| [cron/CRON_maintenance.md](docs-api/cron/CRON_maintenance.md) | Script `src/cron/maintenance.php` et commandes crontab de production (cPanel). |
| [cron/PLAN_backup_system.md](docs-api/cron/PLAN_backup_system.md) | Plan du système de sauvegarde par module (cron). |

## Conventions

- Format commun des entrées : `method`, `path`, `description`, `body`/`query_params`, `responses`.
- Routes legacy actives : section `deprecated_routes` avec `replaced_by`.
- Routes supprimées (404/410) : section `removed_routes`.
- Les routes `secret-admin` ne sont volontairement pas documentées.

## Enveloppe de réponse commune

Toutes les routes cmem2 (hors téléchargements de fichiers/ICS et couche GeoJSON brute
`GET /carte/travaux`) répondent en JSON avec
la même enveloppe, produite par `AuthGroups\Utils\Response` (`success()`, `error()`,
`paginated()`) :

```json
{
  "success": true,
  "message": "...",
  "timestamp": "2026-08-17 12:34:56",
  "data": {}
}
```

- `success` (bool) — toujours présent.
- `message` (string) — toujours présent.
- `timestamp` (string `Y-m-d H:i:s`, heure serveur) — toujours présent.
- `data` — présent sur succès quand une charge utile existe (absent sinon, jamais `null` à la racine).
- `errors` — présent sur échec quand des détails de validation existent (`success: false`).
- Pagination (`paginated()`) : mêmes clés + `pagination` (`current_page`, `per_page`, `total`, `total_pages`, `has_next`, `has_prev`).

Codes HTTP standards : 200, 201, 401, 403, 404, 409, 422, 429.

## Effacement d'un champ optionnel

Règle générale sur les `PUT` : **champ absent = inchangé, `null` = effacé**.

`PUT /calendars/{calendar_id}/events/{event_id}` applique ce contrat à `location`,
`description`, `color` et `recurrence_rule` : la chaîne vide est acceptée et normalisée
en `NULL` (compatibilité avec les clients existants), et aucun de ces champs ne produit
de `422` sur `null`.

`recurrence_rule: null` fait cesser la récurrence de l'événement. Les lignes d'exception
déjà posées dans `event_occurrences` sont **conservées** (jamais purgées) : elles
deviennent inertes tant que l'événement n'est pas récurrent, et redeviennent actives si
une `RRULE` est reposée plus tard.

Les **occurrences** suivent une sémantique distincte, car `NULL` y signifie déjà « pas de
surcharge » : sur `PUT /calendars/{cid}/events/{eid}/occurrences/{date}`, c'est la chaîne
vide qui efface.

| Valeur envoyée | Événement | Occurrence |
| - | - | - |
| champ absent | colonne inchangée | surcharge inchangée |
| `null` | colonne mise à `NULL` | normalisé en `''` → effacement |
| `""` | colonne mise à `NULL` | effacement (l'occurrence n'a pas de valeur) |

## Contenus chiffrés de bout en bout

Certains contenus sont chiffrés côté client et stockés par l'API comme des octets opaques.
Le serveur ne détient aucune clé et n'applique **aucune transformation** sur ces champs :
ni `strip_tags`, ni `htmlspecialchars`, ni purificateur HTML, ni normalisation d'espaces.
Un seul octet modifié rend le contenu définitivement indéchiffrable (AES-GCM échoue à
l'authentification, aucune récupération partielle). Aucun endpoint ne doit déchiffrer,
indexer ou résumer un contenu marqué comme chiffré.

| Entité | Champs marqueurs | Champs opaques | Référence |
| - | - | - | - |
| Journaux (VJOURNAL) | `enc_alg`, `enc_iv` | `summary`, `description` | [ics/GUIDE.md](docs-api/ics/GUIDE.md#chiffrement-de-bout-en-bout) |
| Tâches (VTODO) | `enc_alg`, `enc_iv` | `title`, `description` | [ics/GUIDE.md](docs-api/ics/GUIDE.md#chiffrement-de-bout-en-bout-des-tâches) |
| Contacts | `enc_alg`, `enc_iv` | `enc_payload` | [contacts/GUIDE.md](docs-api/contacts/GUIDE.md#chiffrement-de-bout-en-bout) |
| Items `carteouverte` | `json_item.enc_alg` | `json_item.ct` | [items/GUIDE.md](docs-api/items/GUIDE.md#contenu-chiffré-de-bout-en-bout) |

`enc_alg` et `enc_iv` valent `null` pour un contenu en clair, et sont acceptés en écriture
(`POST`, `PUT`, `PATCH`) comme restitués en lecture (`GET`) au même titre que les autres champs.

Les contacts font exception au modèle « champs chiffrés en place » : leurs données sensibles
sont structurées et validées (courriels, téléphones, adresses), donc un blob base64 n'y entre
pas. Le client place le JSON chiffré de ces champs dans `enc_payload` (`MEDIUMTEXT`, borne
16 000 000 caractères, dépassement → `400`) et laisse `prenom` / `nom` / `categories` en clair
pour préserver le tri, la pagination et la recherche serveur.

## Tâches de projet — contrat et import JSON

Référence : [projets/API_PROJETS_ENDPOINTS.json](docs-api/projets/API_PROJETS_ENDPOINTS.json).
Constat du 2026-11-08 (directives #234 et #235).

### Champs de tâche

`POST /projets/projects/{id}/tasks` (création) et `PATCH /projets/tasks/{id}` (champs partiels).
Le projet est porté par l'URL : aucun champ `project` dans le corps.

> **Casse (directive #776)** : la cible est le snake_case des VTODO (`percent_complete`,
> `is_all_day`, `completed`, `parent_id`, `depends_on[{task_id, type, lag_days}]`, etc.). Pendant
> la transition, les réponses portent les deux casses et les entrées acceptent les deux (le
> snake_case l'emporte) ; le camelCase du tableau ci-dessous est **déprécié**. `updatedAt`
> (jeton ISO UTC de `If-Unmodified-Since`) reste servi. Correspondance complète :
> `casse_des_champs` dans `API_PROJETS_ENDPOINTS.json`.

| Champ | Type / borne | Validation |
| - | - | - |
| `title` | string, `VARCHAR(2000)` | requis à la création, non vide en `PATCH` (`422`) |
| `description` | string markdown, `MEDIUMTEXT` (~16 Mo) | aucune borne applicative, stocké tel quel |
| `status` | `NEEDS-ACTION`, `IN-PROCESS`, `COMPLETED`, `CANCELLED` | enum SQL |
| `priority` | entier 0-9 (RFC 5545, 0 = indéfini, 1 = haute) | `0..9` à l'import JSON |
| `percentComplete` | entier 0-100 | `0..100` à l'import JSON |
| `estimated_minutes` | entier 0-16 777 215 ou `null`, temps prévu (alias `estimatedMinutes`) | `400` si négatif, non entier ou hors plafond ; `422` à l'import JSON (#810) |
| `actual_minutes` | entier 0-16 777 215 ou `null`, temps réel tenu par le client (alias `actualMinutes`) | `400` si négatif, non entier ou hors plafond ; `422` à l'import JSON (#810) |
| `estimatedPomodoros` | **déprécié** (#810) — entier 0-65 535 ou `null` (alias `estimated_pomodoros`) | `400` si négatif ou non entier ; `422` à l'import JSON (#774) |
| `completedPomodoros` | **déprécié** (#810) — entier 0-65 535 ou `null` (alias `completed_pomodoros`) | `400` si négatif ou non entier ; `422` à l'import JSON (#774) |
| `encAlg` / `encIv` | chaîne ≤ 32 ou `null` (alias `enc_alg` / `enc_iv`) | `400` sinon ; `null` = retour au clair ; `title` / `description` alors opaques, jamais transformés (#775) |
| `categories` | tableau de chaînes | stocké en JSON |
| `parentId` | id d'une tâche du **même projet** | `422` sinon, cycle → `422` |
| `dependsOn` | `[{taskId, type, lagDays}]`, `type` ∈ `FS`, `SS`, `FF`, `SF` | voir ci-dessous |

### Dépendances `dependsOn`

- Une tâche peut dépendre d'une tâche créée juste avant (l'id réel est connu) : passer
  `dependsOn` à la création, ou l'ajouter ensuite par `PATCH` (remplace la liste entière).
- `taskId` inexistant, tâche d'un autre utilisateur ou tâche d'un **autre projet** du même
  utilisateur → `422 dependsOn[].taskId inexistant ou hors-projet`.
- Cycle (dépendances ou hiérarchie) → `422`, transaction annulée, rien écrit.

### Import en lot `POST /projets/projects/{id}/import.json[/confirm]`

- Identité : un `id` existant dans le projet cible = **mise à jour** (aller-retour export →
  import). Tout autre `id` — texte (`tmp-1`, `API-01`) ou numérique absent du projet
  (`9101`) — est un id temporaire : la tâche est **créée**, jamais d'upsert par l'id du fichier.
- `parentId` et `dependsOn[].taskId` sont remappés vers les nouveaux id réels, que l'id
  temporaire soit numérique ou texte (`9101` et `"9101"` sont la même clé).
- `422` au dry-run comme au confirm : id en double dans le fichier, `dependsOn` non objet
  (`[9101]`), `type` hors `FS|SS|FF|SF`, `lagDays` non entier, référence ni dans le fichier
  ni dans le projet cible.
- Le dry-run expose `liens` (`[{de, vers, type}]`, `type: parent` pour la hiérarchie) et
  `doublonsTitre` (titres à créer déjà présents dans le projet — un réimport recrée les tâches).
- Le confirm est transactionnel (tout ou rien) ; les orphelines sont comptées, jamais supprimées.
