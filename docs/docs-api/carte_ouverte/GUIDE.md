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
`municipalites` : codes géographiques MAMH couverts (`[]` pour `ecoles`, `sante`,
`epiceries` et les limites administratives `regions`, `mrc`, `municipalites`, `css_fr`,
`css_en`, qui couvrent tout le Québec). `Cache-Control: public, max-age=3600`.

Champ facultatif `sources_liees` : jeux de données complémentaires à attribuer aussi
(CC-BY, Licence du gouvernement ouvert – Canada), tableau d'objets
`{ titre, producteur, licence, licence_url, lien_officiel }`. Présent seulement pour les
couches qui en ont (`internet` : pseudo-logements PHH 2021 ; `sante` : relevé des urgences
du MSSS), absent ailleurs ; repris tel quel de `couches.json` à l'import.

## `GET /carte/fiche?lon={lon}&lat={lat}`

| Couche | Méthode | Résultat |
| - | - | - |
| `territoire` | point dans polygone, tout le Québec | `municipalite`, `mrc`, `region`, `css_fr`, `css_en` : `{code, nom}` ou `null` |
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
      "territoire": {
        "statut": "ok",
        "municipalite": { "code": "64015", "nom": "Mascouche" },
        "mrc": { "code": "64", "nom": "Les Moulins" },
        "region": { "code": "14", "nom": "Lanaudière" },
        "css_fr": { "code": "841000", "nom": "CSS des Affluents" },
        "css_en": { "code": "885000", "nom": "CS Sir-Wilfrid-Laurier" }
      },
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

### Territoire (`territoire`)

Directive carte_ouverte #652. Section affichée en tête de la fiche ; première clé de `couches`.
Couvre **tout le Québec**, indépendamment des municipalités importées.

| Clé | Découpage (couche de `/carte/couches`) | Code |
| - | - | - |
| `municipalite` | `municipalites` — SDA 1/20 000 (MRNF) | `MUS_CO_GEO` (ex. `64015`) |
| `mrc` | `mrc` — MRC et territoires équivalents (SDA) | `MRS_CO_MRC` (ex. `64`) |
| `region` | `regions` — régions administratives (SDA) | `RES_CO_REG` (ex. `14`) |
| `css_fr` | `css_fr` — centres de services scolaires francophones (MEQ, version SDA) | `CD_CS_FRA` |
| `css_en` | `css_en` — commissions scolaires anglophones (MEQ, version SDA) | `CD_CS_ANG` |

- Chaque clé vaut `{ code, nom }` (codes et noms officiels, tels quels), ou `null` si le point
  n'est dans aucun territoire de ce découpage (plan d'eau, Ontario dans l'emprise du Québec…).
- Les 3 commissions à statut particulier (crie, Kativik, Littoral, code `CD_CS_STA`) desservent
  tous les élèves de leur territoire : elles apparaissent à la fois dans `css_fr` et `css_en`.
- `statut: indisponible` (sans autre clé) tant qu'un des 5 découpages n'est pas importé, ou en
  cas d'erreur : un `null` serait alors trompeur.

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

### Municipalités couvertes

Les couches « terrain » arrivent par vagues régionales. Depuis le 2026-12-04 : **Lanaudière**,
69 municipalités dont Mascouche (directive carte_ouverte #635), **Laval** (65005, #638) et
**Montréal** (16 municipalités de l'agglomération, #641). Depuis le 2026-12-05, les 14 autres
régions (1 172 municipalités, #644) : les 17 régions administratives sont couvertes (1 258 codes).
Territoires de plus de 2 000 km² : couches limitées aux abords des unités du rôle (750 m).
La liste à jour est le champ
`municipalites` de chaque couche dans `GET /carte/couches`.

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

Vague régionale (directive carte_ouverte #635) :

```bash
php src/carte_ouverte/cli/import_couches.php --vague=/chemin/donnees/vagues/lanaudiere
```

Le dossier contient `municipalites.json` (`[{ code, nom, designation }]`) et un dossier
`<code>/` par municipalité, au format ci-dessus. Chaque municipalité est importée comme avec
`--municipalite` (sa propre transaction) ; le temps et la mémoire maximale sont affichés pour
chacune. Une municipalité en échec (dossier absent, fichier invalide) est signalée sans arrêter
les suivantes ; la commande sort alors avec le code `1`. La CLI relève `memory_limit` à 1 536 Mo :
le plus gros GeoJSON de Lanaudière (42,8 Mo) occupe environ 500 Mo à la lecture. Lanaudière :
69 municipalités en 41 s.

Services (tout le Québec) :

```bash
php src/carte_ouverte/cli/import_couches.php --services --dir=/chemin/donnees/services
```

Le dossier contient `couches.json` (entrées `ecoles`, `sante`, `epiceries`) et
`services_ecoles.geojson`, `services_sante.geojson`, `services_epiceries.geojson`
(points WGS84, propriétés `id`, `cat`, `nom`, `adresse`, `langue` pour les écoles).
Chaque couche présente est **remplacée** en entier (transaction) ; un fichier absent laisse la
couche inchangée.

Limites administratives (tout le Québec, directive carte_ouverte #652) :

```bash
php src/carte_ouverte/cli/import_couches.php --limites --dir=/chemin/donnees/limites
php src/carte_ouverte/cli/import_couches.php --limites --dir=/chemin/donnees/limites --telecharger-meq
```

| Fichier | Découpage |
| - | - |
| `couches.json` | provenance des 5 découpages (entrées `regions`, `mrc`, `municipalites`, `css_fr`, `css_en`) |
| `regions.geojson`, `mrc.geojson`, `municipalites.geojson` | SDA, copies `carte_ouverte/data/limites/` (propriétés `code`, `nom`) |
| `cs_fra_sda.geojson`, `cs_ang_sda.geojson`, `cs_sta_sda.geojson` | fichiers officiels du MEQ ; `cs_sta` ajouté aux deux |
| `css_fr.geojson`, `css_en.geojson` | à défaut des fichiers MEQ : copies carte_ouverte (`code`, `nom`) |

Les propriétés natives du SDA et du MEQ sont aussi reconnues. Les fichiers au format ogr2ogr
(un objet par ligne) sont lus ligne à ligne : la copie des municipalités pèse 115 Mo. Tous les
fichiers sont validés avant d'écrire, puis chaque découpage présent est **remplacé** en entier,
dans une seule transaction (tout ou rien) ; un fichier absent laisse le découpage inchangé.

`--telecharger-meq` télécharge d'abord les 3 fichiers du MEQ (données Québec) dans le dossier et
met à jour `date_donnee`, `millesime` et `date_ingestion` de `css_fr` / `css_en` dans son
`couches.json` : le MEQ met ces territoires à jour chaque mois. Planifié le 5 de chaque mois sur dev
puis prod (voir `docs/cron.md`). Le SDA se met à jour en
remplaçant les 3 copies carte_ouverte puis en relançant `--limites`.

Aucun traitement géo lourd côté serveur (reprojection, découpage, simplification et
lecture de raster faits en amont par carte_ouverte).

## Stockage et calcul

- Tables `carte_couches`, `carte_municipalites`, `carte_couche_municipalite`, `carte_objets`
  (migration `20261202_carte_ouverte.sql`) ; `carte_services` pour les services
  (migration `20261203_carte_services.sql`, longitude et latitude en colonnes, sans index
  spatial : rectangle englobant sur `(couche_id, lat)` puis haversine en PHP).
- Préfiltre des objets par leur rectangle englobant : colonnes `min_lon`, `min_lat`, `max_lon`,
  `max_lat` de `carte_objets`, remplies à l'import, index B-tree
  `(couche_id, municipalite, min_lat, max_lat, min_lon, max_lon)` (migration
  `20261204_carte_objets_bbox.sql`, #635). L'index spatial de `carte_objets` n'est plus lu.
- Test exact point-dans-polygone et distance haversine en PHP, à l'identique de
  `carte_ouverte/src/lib/geo.ts`. Les polygones candidats sont lus en WKB et testés anneau par
  anneau : un seul polygone de feux de forêt peut peser 6,9 Mo, et les tableaux GeoJSON décodés
  dépassaient la limite mémoire web. `ST_Contains` côté MariaDB est écarté (21 s sur ces polygones).
- Limites administratives : table `carte_limites` (migration `20261206_carte_limites.sql`),
  une ligne par polygone (les MultiPolygon sont éclatés à l'import, même code sur plusieurs
  lignes), rectangle englobant indexé `(couche_id, min_lat, max_lat, min_lon, max_lon)` et
  index spatial. Les candidats sont lus sans géométrie, plus petits rectangles d'abord, puis le
  WKB de chacun un à un (jusqu'à 10 Mo pour un territoire non organisé) jusqu'au premier qui
  contient le point.
- Municipalités : préfiltre par l'index spatial de `carte_municipalites`. MariaDB 10.11 lève
  parfois l'erreur 1207 sur une recherche R-tree : la requête est alors rejouée sans cet index.

## Codes d'erreur

| Code | Cas |
| - | - |
| `422` | `errors.lon` / `errors.lat` (absent, non numérique) ou `errors.point` (hors Québec) |
| `429` | `RATE_LIMITED` — plus de 60 requêtes par minute depuis la même IP |
