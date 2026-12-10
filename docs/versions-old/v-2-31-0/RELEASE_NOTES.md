# RELEASE NOTES — cmem2_API v2.31.0

## Description courte

Carte ouverte pour tout le Québec : territoire administratif, travaux routiers à proximité et
projets du Plan québécois des infrastructures. Application `kestyon` reconnue.

## Formats publiés

- [ ] Android (Play Store — AAB)
- [ ] Web
- [ ] Windows (installateur)
- [x] API

## Changements principaux

### Ajouté

- Fiche d'un point : section « Territoire » (municipalité, MRC, région, centres de services
  scolaires).
- Couverture « terrain » de 1 258 municipalités (les 17 régions).
- Travaux routiers à 500 m (MTMD, Montréal, Québec, Laval, Saguenay, Trois-Rivières) et projets
  du PQI de la municipalité dans la fiche ; route `GET /carte/travaux` (GeoJSON, gzip) ;
  ingestion automatique par cron.
- Application `kestyon` reconnue à la connexion.

### Modifié

- La fiche se met en cache 1 h (au lieu de 24 h).
- Préfiltre des objets par rectangle englobant indexé.

### Corrigé

- Erreur 1207 intermittente de l'index spatial ; `500` de la fiche dans les territoires non
  organisés (gros polygones).

> Détails complets : voir `CHANGELOG.md`.

## Distribution des artefacts

Aucun binaire : déploiement serveur de l'API (`private/deploy.ps1 -Target prod`).

| Format | Canal de distribution |
| - | - |
| API | Déploiement serveur direct (`cmem2.journauxdebord.com`) |

Voir `docs/v-2-31-0/2.31.0_PRODUCTION.md` pour la checklist complète.
