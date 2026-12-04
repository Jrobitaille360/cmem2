# RELEASE NOTES — cmem2_API v2.30.0

## Description courte

Carte ouverte (fiche publique d'un point et services à proximité), listes de mots par
application et résumé quotidien par courriel de l'Assistant.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- Carte ouverte : `GET /carte/couches` (provenance des sources, dont `sources_liees`) et
  `GET /carte/fiche` (zone agricole, zones inondables, milieux humides, feux de forêt, internet,
  écoles, santé, épiceries à proximité), publics et sans journalisation des coordonnées.
- Listes de mots validés par application (`/apps/{app}/words`), ajouts invités revérifiés sur
  Wiktionary, modération admin.
- Application `carteouverte` reconnue (favoris chiffrés de bout en bout).
- Résumé quotidien des tâches par courriel (`/assistant/daily-summary`) et `users.timezone_mode`.

### Modifié

- Aucun.

### Corrigé

- La mise à jour de l'avatar n'efface plus le fuseau horaire du compte.

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-30-0/2.30.0_PRODUCTION.md` pour la checklist complète.
