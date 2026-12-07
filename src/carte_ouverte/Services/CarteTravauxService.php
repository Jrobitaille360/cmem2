<?php

namespace CarteOuverte\Services;

use AuthGroups\Services\LogService;
use PDO;

/**
 * Travaux routiers et projets du PQI (directive carte_ouverte #670, phase 9).
 *
 * Ingestion (CLI import_travaux.php, cron) : chaque source est téléchargée, normalisée
 * (TravauxNormaliseur) puis remplacée en entier dans une transaction ; les chantiers terminés
 * de toutes les sources sont purgés à chaque ingestion. Une source en échec garde ses
 * dernières données et sa date ; l'erreur est notée dans carte_travaux_sources.
 *
 * Lecture : chantiers à 500 m d'un point et projets PQI d'une municipalité (fiche),
 * FeatureCollection de tous les chantiers en cours ou à venir (couche de la carte).
 */
class CarteTravauxService
{
    public const RAYON_M          = 500;
    public const MAX_CHANTIERS    = 20;
    public const MAX_PROJETS      = 30;
    public const SEUIL_RETARD_H   = 48;
    public const SEUIL_RETARD_PQI_H = 8 * 24; // ingestion hebdomadaire

    /** Codes géographiques des municipalités qui publient leurs travaux. */
    public const MUNICIPALITES_COUVERTES = [
        '66023' => 'montreal',
        '23027' => 'quebec',
        '65005' => 'laval',
        '94068' => 'saguenay',
        '37067' => 'trois_rivieres',
    ];

    private const LICENCE     = 'CC-BY 4.0';
    private const LICENCE_URL = 'https://creativecommons.org/licenses/by/4.0/deed.fr';
    private const DQ          = 'https://www.donneesquebec.ca/recherche/dataset/';
    private const CKAN_PQI    = 'https://www.donneesquebec.ca/recherche/api/3/action/package_show?id=tableau-de-bord-des-projets-d-infrastructures';

    /** Sources : couche de provenance, téléchargement, titre, producteur, page Données Québec. */
    public const SOURCES = [
        'mtmd' => [
            'couche' => 'travaux_mtmd', 'ordre' => 201,
            'url' => 'https://ws.mapserver.transports.gouv.qc.ca/swtq?service=wfs&version=2.0.0&request=getfeature&typename=ms:chantiers_mtmdet&srsname=EPSG:4326&outputformat=geojson',
            'titre' => 'Travaux routiers (chantiers du réseau du ministère)',
            'producteur' => 'Ministère des Transports et de la Mobilité durable',
            'lien' => self::DQ . 'travaux-routiers',
        ],
        'montreal' => [
            'couche' => 'travaux_montreal', 'ordre' => 202,
            'url' => 'https://donnees.montreal.ca/dataset/667342f7-f667-4c3c-9837-65e81312cd8d/resource/cc41b532-f12d-40fb-9f55-eb58c9a2b12b/download/entraves-travaux-en-cours.csv',
            'titre' => 'Entraves et travaux en cours',
            'producteur' => 'Ville de Montréal',
            'lien' => self::DQ . 'vmtl-info-travaux',
        ],
        'quebec' => [
            'couche' => 'travaux_quebec', 'ordre' => 203,
            'url' => 'https://quebec.gewi.com/wzdx4waze/pull',
            'titre' => 'Entraves à la circulation en temps réel',
            'producteur' => 'Ville de Québec',
            'lien' => self::DQ . 'entraves-a-la-circulation-en-temps-reel-de-la-ville-de-quebec',
        ],
        'laval' => [
            'couche' => 'travaux_laval', 'ordre' => 204,
            'url' => 'https://www.donneesquebec.ca/recherche/dataset/d41f625c-1bd3-4202-a8c1-50b573b3ade4/resource/3272909c-7469-4d87-acd2-4831a33d50f4/download/permis-obstruction.geojson',
            'titre' => 'Chantiers routiers',
            'producteur' => 'Ville de Laval',
            'lien' => self::DQ . 'chantiers-routiers',
        ],
        'saguenay' => [
            'couche' => 'travaux_saguenay', 'ordre' => 205,
            'url' => 'https://www.donneesquebec.ca/recherche/dataset/221d146e-f285-4eb4-9f47-09b4b36cc429/resource/6df36e69-fdfd-43ea-bcea-ec41525b6c86/download/sag_chantiers511.geojson',
            'titre' => 'Chantiers - 511',
            'producteur' => 'Ville de Saguenay',
            'lien' => self::DQ . 'sag_entrave_a_la_circulation',
        ],
        'trois_rivieres' => [
            'couche' => 'travaux_trois_rivieres', 'ordre' => 206,
            'url' => 'https://www.donneesquebec.ca/recherche/dataset/bf40546c-0f04-45be-b039-c6eaa51d3ab5/resource/7e3ffb7a-93bb-44d1-80f2-b74b9d051b3a/download/avis-grands-travaux-v3r.json',
            'titre' => 'Avis de grands travaux',
            'producteur' => 'Ville de Trois-Rivières',
            'lien' => self::DQ . 'avis-grands-travaux-v3r',
        ],
        'pqi' => [
            'couche' => 'projets_pqi', 'ordre' => 207,
            'url' => self::CKAN_PQI,
            'titre' => 'Tableau de bord des projets d\'infrastructures (PQI, 20 M$ et plus)',
            'producteur' => 'Secrétariat du Conseil du trésor',
            'lien' => self::DQ . 'tableau-de-bord-des-projets-d-infrastructures',
        ],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null, private $out = null)
    {
        $this->db = $db ?? \Database::getInstance()->getConnection();
    }

    private function dire(string $l): void
    {
        if (is_callable($this->out)) {
            ($this->out)($l);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Ingestion
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Ingère une source (téléchargement, ou $fichier local). Renvoie le nombre d'éléments gardés.
     * En cas d'échec : erreur notée, données et date conservées, exception relancée.
     */
    public function ingerer(string $source, ?string $fichier = null): int
    {
        if (!isset(self::SOURCES[$source])) {
            throw new \InvalidArgumentException("Source inconnue : {$source}");
        }
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        try {
            if ($source === 'pqi') {
                [$csv, $url, $date] = $this->lirePqi($fichier, $maintenant);
                $n = $this->enregistrerPqi(TravauxNormaliseur::pqi($csv), $maintenant, $date, $url);
            } else {
                $brut = $fichier !== null ? self::lireFichier($fichier) : self::telecharger(self::SOURCES[$source]['url']);
                $chantiers = TravauxNormaliseur::chantiers($source, $brut, $maintenant);
                unset($brut);
                $n = $this->enregistrerChantiers($source, $chantiers, $maintenant);
            }
            return $n;
        } catch (\Throwable $e) {
            $this->db->prepare(
                'INSERT INTO carte_travaux_sources (source, derniere_tentative, derniere_erreur) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE derniere_tentative = VALUES(derniere_tentative), derniere_erreur = VALUES(derniere_erreur)'
            )->execute([$source, $maintenant->format('Y-m-d H:i:s'), mb_substr($e->getMessage(), 0, 500)]);
            LogService::error('carte_ouverte : ingestion des travaux en échec', ['source' => $source, 'erreur' => $e->getMessage()]);
            throw $e;
        }
    }

    private function enregistrerChantiers(string $source, array $chantiers, \DateTimeImmutable $maintenant): int
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM carte_chantiers WHERE source = ?')->execute([$source]);
            $vus = [];
            foreach (array_chunk($chantiers, 200) as $lot) {
                $valeurs = [];
                $params  = [];
                foreach ($lot as $c) {
                    if (isset($vus[$c['id']])) {
                        continue; // identifiant en double chez le producteur : premier gardé
                    }
                    $vus[$c['id']] = true;
                    [$x1, $y1, $x2, $y2] = TravauxNormaliseur::rectangle($c['geometrie']);
                    $valeurs[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                    array_push($params, $source, $c['id'], $c['nature'], $c['entrave'], $c['localisation'],
                        self::versSql($c['debut']), self::versSql($c['fin']), self::versSql($c['maj']),
                        json_encode($c['geometrie'], JSON_UNESCAPED_SLASHES), $x1, $y1, $x2, $y2);
                }
                if ($valeurs) {
                    $this->db->prepare(
                        'INSERT INTO carte_chantiers (source, source_id, nature, entrave, localisation, debut, fin, maj,
                                                      geometrie, min_lon, min_lat, max_lon, max_lat) VALUES ' . implode(',', $valeurs)
                    )->execute($params);
                }
            }
            $purges = $this->db->exec('DELETE FROM carte_chantiers WHERE fin IS NOT NULL AND fin <= UTC_TIMESTAMP()');
            $n = count($vus);
            $this->succes($source, $maintenant, $maintenant->format('Y-m-d'), $n, self::SOURCES[$source]['url']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        $this->dire("  {$source} : {$n} chantier(s) en cours ou à venir" . ($purges ? ", {$purges} terminé(s) purgé(s)" : ''));
        return $n;
    }

    private function enregistrerPqi(array $projets, \DateTimeImmutable $maintenant, string $date, string $url): int
    {
        $this->db->beginTransaction();
        try {
            $this->db->exec('DELETE FROM carte_pqi_projets'); // lieux : ON DELETE CASCADE
            $insP = $this->db->prepare(
                'INSERT INTO carte_pqi_projets (no, nom, etat, secteur, nature, cout_total_m, mise_en_service, organisme, localisation)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insL = $this->db->prepare('INSERT IGNORE INTO carte_pqi_lieux (no, lieu) VALUES (?, ?)');
            $vus = [];
            foreach ($projets as $p) {
                if (isset($vus[$p['no']])) {
                    continue;
                }
                $vus[$p['no']] = true;
                $insP->execute([$p['no'], $p['nom'], $p['etat'], $p['secteur'], $p['nature'], $p['cout_total_m'],
                                $p['mise_en_service'], $p['organisme'], $p['localisation']]);
                foreach ($p['lieux'] as $lieu) {
                    $insL->execute([$p['no'], mb_substr($lieu, 0, 255)]);
                }
            }
            $n = count($vus);
            $this->succes('pqi', $maintenant, $date, $n, $url);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        $this->dire("  pqi : {$n} projet(s) (tableau de bord du {$date})");
        return $n;
    }

    /** État de la source et provenance (carte_couches), dans la transaction de l'ingestion. */
    private function succes(string $source, \DateTimeImmutable $maintenant, string $dateDonnee, int $n, string $url): void
    {
        $ts = $maintenant->format('Y-m-d H:i:s');
        $this->db->prepare(
            'INSERT INTO carte_travaux_sources (source, derniere_reussite, derniere_tentative, derniere_erreur, date_donnee, nb)
             VALUES (?, ?, ?, NULL, ?, ?)
             ON DUPLICATE KEY UPDATE derniere_reussite = VALUES(derniere_reussite), derniere_tentative = VALUES(derniere_tentative),
                derniere_erreur = NULL, date_donnee = VALUES(date_donnee), nb = VALUES(nb)'
        )->execute([$source, $ts, $ts, $dateDonnee, $n]);

        $s = self::SOURCES[$source];
        $this->db->prepare(
            'INSERT INTO carte_couches (id, titre, producteur, source, licence, licence_url, millesime, date_donnee, date_ingestion, lien_officiel, ordre)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE titre = VALUES(titre), producteur = VALUES(producteur), source = VALUES(source),
                licence = VALUES(licence), licence_url = VALUES(licence_url), millesime = VALUES(millesime),
                date_donnee = VALUES(date_donnee), date_ingestion = VALUES(date_ingestion),
                lien_officiel = VALUES(lien_officiel), ordre = VALUES(ordre)'
        )->execute([
            $s['couche'], $s['titre'], $s['producteur'], mb_substr($url, 0, 255), self::LICENCE, self::LICENCE_URL,
            (int) substr($dateDonnee, 0, 4), $dateDonnee, $maintenant->format('Y-m-d'), $s['lien'], $s['ordre'],
        ]);
    }

    /** CSV PQI : fichier local, ou ressource CSV la plus récente du jeu (CKAN). [csv, url, date AAAA-MM-JJ]. */
    private function lirePqi(?string $fichier, \DateTimeImmutable $maintenant): array
    {
        if ($fichier !== null) {
            $csv = self::lireFichier($fichier);
            $url = self::SOURCES['pqi']['lien'];
            $ref = basename($fichier);
            $repli = $maintenant->format('Y-m-d');
        } else {
            $pkg = json_decode(self::telecharger(self::CKAN_PQI), true);
            $csvs = array_values(array_filter((array) ($pkg['result']['resources'] ?? []),
                fn ($r) => strtoupper((string) ($r['format'] ?? '')) === 'CSV' && !empty($r['url'])));
            if ($csvs === []) {
                throw new \RuntimeException('pqi : aucune ressource CSV dans le jeu de données');
            }
            usort($csvs, fn ($a, $b) => strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? '')));
            $url = (string) $csvs[0]['url'];
            $csv = self::telecharger($url);
            $ref = $url;
            $repli = substr((string) ($csvs[0]['created'] ?? ''), 0, 10) ?: $maintenant->format('Y-m-d');
        }
        $date = preg_match('/tb_(\d{4})(\d{2})(\d{2})/', $ref, $m) ? "{$m[1]}-{$m[2]}-{$m[3]}" : $repli;
        return [$csv, $url, $date];
    }

    private static function lireFichier(string $chemin): string
    {
        $s = @file_get_contents($chemin);
        if ($s === false) {
            throw new \RuntimeException("Fichier illisible : {$chemin}");
        }
        return $s;
    }

    private static function telecharger(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_USERAGENT      => 'cmem2-api carte_ouverte', // requis par donnees.montreal.ca (« RBAC: access denied »)
            CURLOPT_ENCODING       => '',
        ]);
        $corps = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        curl_close($ch);
        if (!is_string($corps) || $code !== 200) {
            throw new \RuntimeException("Téléchargement en échec ({$code})" . ($err ? " : {$err}" : ''));
        }
        return $corps;
    }

    private static function versSql(?string $iso): ?string
    {
        return $iso === null ? null : str_replace(['T', 'Z'], [' ', ''], $iso);
    }

    private static function versIso(?string $sql): ?string
    {
        return $sql === null ? null : str_replace(' ', 'T', $sql) . 'Z';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Surveillance
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Sources sans ingestion réussie depuis plus de 48 h (PQI : 8 jours), alertes journalisées.
     *
     * @return list<array{source:string, derniere_reussite:?string, derniere_erreur:?string}>
     */
    public function surveiller(): array
    {
        $etat = $this->db->query('SELECT source, derniere_reussite, derniere_erreur,
                                         TIMESTAMPDIFF(MINUTE, derniere_reussite, UTC_TIMESTAMP()) AS age_min
                                    FROM carte_travaux_sources')->fetchAll(PDO::FETCH_UNIQUE);
        $retard = [];
        foreach (array_keys(self::SOURCES) as $source) {
            $e = $etat[$source] ?? null;
            $seuil = ($source === 'pqi' ? self::SEUIL_RETARD_PQI_H : self::SEUIL_RETARD_H) * 60;
            if ($e === null || $e['derniere_reussite'] === null || (int) $e['age_min'] > $seuil) {
                $r = ['source' => $source, 'derniere_reussite' => $e['derniere_reussite'] ?? null, 'derniere_erreur' => $e['derniere_erreur'] ?? null];
                LogService::warning('carte_ouverte : source de travaux non mise à jour', $r);
                $retard[] = $r;
            }
        }
        return $retard;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Lecture
    // ─────────────────────────────────────────────────────────────────────────

    /** Au moins une source de chantiers ingérée avec succès. */
    public function chantiersDisponibles(): bool
    {
        return (bool) $this->db->query("SELECT 1 FROM carte_travaux_sources WHERE source <> 'pqi' AND derniere_reussite IS NOT NULL LIMIT 1")->fetchColumn();
    }

    public function pqiDisponible(): bool
    {
        return (bool) $this->db->query("SELECT 1 FROM carte_travaux_sources WHERE source = 'pqi' AND derniere_reussite IS NOT NULL")->fetchColumn();
    }

    /**
     * Chantiers en cours ou à venir à RAYON_M au plus (point le plus proche de la géométrie),
     * triés par distance, MAX_CHANTIERS au plus. Un même chantier publié par direction
     * (même source, nature, localisation et dates) n'apparaît qu'une fois.
     */
    public function chantiersProches(float $lon, float $lat): array
    {
        $dLat = rad2deg(self::RAYON_M / 6371008.8) * 1.01;
        $dLon = $dLat / max(cos(deg2rad($lat)), 1e-6);
        $st = $this->db->prepare(
            'SELECT source, source_id, nature, entrave, localisation, debut, fin, geometrie FROM carte_chantiers
              WHERE (fin IS NULL OR fin > UTC_TIMESTAMP())
                AND min_lat <= ? AND max_lat >= ? AND min_lon <= ? AND max_lon >= ?'
        );
        $st->execute([$lat + $dLat, $lat - $dLat, $lon + $dLon, $lon - $dLon]);

        $proches = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $d = TravauxNormaliseur::distanceM($lon, $lat, json_decode($r['geometrie'], true) ?? []);
            if ($d > self::RAYON_M) {
                continue;
            }
            $cle = implode('|', [$r['source'], $r['nature'], $r['localisation'], $r['debut'], $r['fin']]);
            if (!isset($proches[$cle]) || $d < $proches[$cle]['d']) {
                $proches[$cle] = ['d' => $d, 'r' => $r];
            }
        }
        usort($proches, fn ($a, $b) => [$a['d'], $a['r']['source'], $a['r']['source_id']] <=> [$b['d'], $b['r']['source'], $b['r']['source_id']]);

        return array_map(fn ($p) => [
            'source'       => $p['r']['source'],
            'id'           => $p['r']['source_id'],
            'nature'       => $p['r']['nature'],
            'entrave'      => $p['r']['entrave'],
            'localisation' => $p['r']['localisation'],
            'debut'        => self::versIso($p['r']['debut']),
            'fin'          => self::versIso($p['r']['fin']),
            'distance_m'   => (int) round($p['d']),
        ], array_slice($proches, 0, self::MAX_CHANTIERS));
    }

    /** Projets PQI d'une municipalité (nom SDA), hors « En service », par état puis coût décroissant. */
    public function projetsPqi(string $municipalite): array
    {
        $n = TravauxNormaliseur::normaliserNom($municipalite);
        $lieu = TravauxNormaliseur::ALIAS_LIEUX[$n] ?? $n;
        $st = $this->db->prepare(
            "SELECT p.no, p.nom, p.etat, p.secteur, p.nature, p.cout_total_m, p.mise_en_service, p.organisme
               FROM carte_pqi_projets p JOIN carte_pqi_lieux l ON l.no = p.no
              WHERE l.lieu = ? AND p.etat <> ?
              ORDER BY CASE p.etat WHEN 'En réalisation' THEN 0 WHEN 'En planification' THEN 1 WHEN 'À l''étude' THEN 2 ELSE 3 END,
                       p.cout_total_m IS NULL, p.cout_total_m DESC, p.no
              LIMIT " . self::MAX_PROJETS
        );
        $st->execute([$lieu, TravauxNormaliseur::PQI_ETAT_EXCLU]);
        return array_map(function (array $r): array {
            $r['cout_total_m'] = $r['cout_total_m'] !== null ? (float) $r['cout_total_m'] : null;
            return $r;
        }, $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** GeoJSON (texte) de tous les chantiers en cours ou à venir, géométries déjà simplifiées. */
    public function featureCollection(): string
    {
        $st = $this->db->query(
            'SELECT source, source_id, nature, entrave, localisation, debut, fin, geometrie FROM carte_chantiers
              WHERE fin IS NULL OR fin > UTC_TIMESTAMP() ORDER BY source, source_id'
        );
        $features = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $features[] = '{"type":"Feature","properties":' . json_encode([
                'source'       => $r['source'],
                'id'           => $r['source_id'],
                'nature'       => $r['nature'],
                'entrave'      => $r['entrave'],
                'localisation' => $r['localisation'],
                'debut'        => self::versIso($r['debut']),
                'fin'          => self::versIso($r['fin']),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ',"geometry":' . $r['geometrie'] . '}';
        }
        return '{"type":"FeatureCollection","features":[' . implode(',', $features) . ']}';
    }
}
