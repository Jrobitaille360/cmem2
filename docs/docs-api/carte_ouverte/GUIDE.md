# Guide — module carte_ouverte

Back-end de la carte `carte_ouverte` (phase 4, directive #595) : croisement d'un point avec
les couches de données ouvertes du Québec, côté serveur, à la place du croisement fait dans le
navigateur en phase 3. Référence des routes : [API_CARTE_OUVERTE_ENDPOINTS.json](API_CARTE_OUVERTE_ENDPOINTS.json).

## Principes

- Routes **publiques**, sans JWT, rate-limitées par IP (60 requêtes par minute et par route,
  `429 RATE_LIMITED`).
- **Vie privée** : pour `/carte/*`, ni la query string (coordonnées) ni l'IP ne sont écrites
  dans les journaux de l'API (`[NOT_LOGGED]`). L'IP ne sert qu'au rate-limit.
- **Unité d'évaluation, jamais le lot cadastral** ; aucune donnée nominative.
- **Résultats bruts** : les libellés, avertissements et textes restent côté front.
- **Provenance** de chaque couche exposée par `GET /carte/couches` (exigence CC-BY).

## `GET /carte/couches`

Liste des couches dans l'ordre de `couches.json` (sans le champ `fichier`), avec
`municipalites` : codes géographiques MAMH couverts (`[]` pour `ecoles`, `sante` et
`epiceries`, qui couvrent tout le Québec). `Cache-Control: public, max-age=3600`.

Champ facultatif `sources_liees` : jeux de données complémentaires à attribuer aussi
(CC-BY, Licence du gouvernement ouvert – Canada), tableau d'objets
`{ titre, producteur, licence, licence_url, lien_officiel }`. Présent seulement pour les
couches qui en ont (`internet` : pseudo-logements PHH 2021 ; `sante` : relevé des urgences
du MSSS), absent ailleurs ; repris tel quel de `couches.json` à l'import.

## `GET /carte/fiche?lon={lon}&lat={lat}`

| Couche | Méthode | Résultat |
| - | - | - |
| `zone_agricole` | point dans polygone | `dedans` |
| `zones_inondables` | point dans polygone | `dedans`, `zones` dédoublonnées (grand courant d'abord) |
| `milieux_humides` | point dans polygone | `dedans`, `milieux` dédoublonnés `{classe, confiance}` |
| `feux_foret` | point dans polygone | `classe` maximale (1 à 5) ou `null` |
| `internet` | pseudo-logement le plus proche, 500 m au plus | `proche` `{c, f, s, m, distance_m}` ou `null` |
| `ecoles` | le plus proche par (`cat`, `langue`), 50 km au plus | `proches` `[{cat, langue, nom, adresse, distance_m}]` |
| `sante` | le plus proche par `cat` (`urgence`, `clsc`), 50 km au plus | `proches` `[{cat, nom, adresse, distance_m}]` |
| `epiceries` | le plus proche (`cat` = `epicerie`), 50 km au plus | `proches` `[{cat, nom, adresse, distance_m}]` |

- Chaque couche porte `statut` : `ok`, ou `indisponible` si sa donnée manque pour la
  municipalité ou est en erreur. Une couche indisponible n'empêche pas les autres.
- Point hors de toute municipalité importée : `200`, les 5 couches « terrain » `indisponible` ;
  les 3 couches de services restent calculées (voir ci-dessous).
- `lon`/`lat` absents, non numériques ou hors de l'emprise du Québec : `422`.
- `Cache-Control: public, max-age=86400`.

Exemple :

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "point": { "lon": -73.5911448, "lat": 45.7810854 },
    "couches": {
      "zone_agricole": { "statut": "ok", "dedans": true },
      "zones_inondables": {
        "statut": "ok",
        "dedans": true,
        "zones": [
          {
            "description": "Zone de grand courant",
            "no_rapport": "PDCC 14-008",
            "nm_rapport": "Rivière Mascouche, Ville de Mascouche",
            "date_rapport": "2010-03-01"
          }
        ]
      },
      "milieux_humides": { "statut": "ok", "dedans": true, "milieux": [{ "classe": "Marécage", "confiance": "Excellent" }] },
      "feux_foret": { "statut": "ok", "classe": 1 },
      "internet": { "statut": "ok", "proche": { "c": "50_10", "f": "50_10", "s": "50_10", "m": 1, "distance_m": 118 } },
      "ecoles": {
        "statut": "ok",
        "proches": [
          { "cat": "primaire", "langue": "fr", "nom": "École des Hauts-Bois", "adresse": "99, rue Napoléon, Mascouche", "distance_m": 945 }
        ]
      },
      "sante": {
        "statut": "ok",
        "proches": [
          { "cat": "urgence", "nom": "HÔPITAL PIERRE-LE GARDEUR", "adresse": "911, montée des Pionniers, Terrebonne", "distance_m": 11970 }
        ]
      },
      "epiceries": {
        "statut": "ok",
        "proches": [{ "cat": "epicerie", "nom": "Maxi", "adresse": "2260 Chemin Gascon, Terrebonne", "distance_m": 1029 }]
      }
    }
  }
}
```

### Services à proximité (`ecoles`, `sante`, `epiceries`)

Phase 5 (directive #613). Couches couvrant **tout le Québec**, indépendantes des municipalités
importées : un point n'importe où dans l'emprise du Québec reçoit des résultats.

- `proches` : pour chaque couple (`cat`, `langue`), l'établissement **le plus proche** dans un
  rayon de **50 km**, distance à vol d'oiseau (haversine, rayon 6 371 008,8 m), `distance_m`
  entier. Écoles : `primaire` / `secondaire` × `fr` / `en` (4 couples au plus). Santé :
  `urgence`, `clsc`. Épiceries : `epicerie`.
- Couple sans établissement à 50 km : absent de `proches`. Aucun établissement : `proches: []`.
- `langue` n'est présent que pour les écoles ; `adresse` peut être `null`. Ordre non garanti
  (le front trie).
- Couche jamais importée ou en erreur : `{ "statut": "indisponible" }`.
- Licences : écoles (MEQ) et santé (MSSS) CC-BY 4.0 ; épiceries OpenStreetMap **ODbL 1.0**
  (base dérivée, attribution « © contributeurs OpenStreetMap » affichée par le front).

### Emprise d'une municipalité

Sans fichier `limite_{code}.geojson` à l'import, l'emprise est le **rectangle englobant** des
objets importés. Un point voisin de la municipalité mais hors de ses limites peut alors recevoir
`statut: ok` avec `dedans: false` au lieu de `indisponible`. Fournir la limite officielle
lève l'ambiguïté.

Mascouche (`64015`) est importée avec sa limite officielle (Découpages administratifs SDA,
MRNF, V2026-11, CC-BY 4.0) depuis le 2026-12-02 : hors de cette limite, les 5 couches sont
`indisponible`.

## Import des données

Les fichiers arrivent par SFTP, hors dépôt, puis :

```bash
php src/carte_ouverte/cli/import_couches.php --municipalite=64015 --dir=/chemin/donnees/64015
php src/carte_ouverte/cli/import_couches.php --supprimer=64015
```

Contenu du dossier :

| Fichier | Rôle |
| - | - |
| `couches.json` | provenance ; champ `fichier` par couche |
| `{couche}_{code}.geojson` | FeatureCollection WGS84 (RFC 7946) ; absent = couche indisponible |
| `limite_{code}.geojson` | facultatif : limite officielle de la municipalité |

L'import se fait en transaction et remplace toute la municipalité : il peut être relancé sans
doublon. Les couches de services listées dans `couches.json` n'y sont pas importées (provenance
mise à jour seulement).

Services (tout le Québec) :

```bash
php src/carte_ouverte/cli/import_couches.php --services --dir=/chemin/donnees/services
```

Le dossier contient `couches.json` (entrées `ecoles`, `sante`, `epiceries`) et
`services_ecoles.geojson`, `services_sante.geojson`, `services_epiceries.geojson`
(points WGS84, propriétés `id`, `cat`, `nom`, `adresse`, `langue` pour les écoles).
Chaque couche présente est **remplacée** en entier (transaction) ; un fichier absent laisse la
couche inchangée. Aucun traitement géo lourd côté serveur (reprojection, découpage, simplification et
lecture de raster faits en amont par carte_ouverte).

## Stockage et calcul

- Tables `carte_couches`, `carte_municipalites`, `carte_couche_municipalite`, `carte_objets`
  (migration `20261202_carte_ouverte.sql`) ; `carte_services` pour les services
  (migration `20261203_carte_services.sql`, longitude et latitude en colonnes, sans index
  spatial : rectangle englobant sur `(couche_id, lat)` puis haversine en PHP).
- Préfiltre par index spatial MariaDB (`MBRContains` / `MBRIntersects`), test exact
  point-dans-polygone et distance haversine en PHP, à l'identique de `carte_ouverte/src/lib/geo.ts`.
- MariaDB 10.11 lève parfois l'erreur 1207 sur une recherche R-tree : la requête est alors
  rejouée sans l'index spatial (filtre par `(couche_id, municipalite)`).

## Codes d'erreur

| Code | Cas |
| - | - |
| `422` | `errors.lon` / `errors.lat` (absent, non numérique) ou `errors.point` (hors Québec) |
| `429` | `RATE_LIMITED` — plus de 60 requêtes par minute depuis la même IP |
