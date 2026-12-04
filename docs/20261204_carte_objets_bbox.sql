-- ============================================================
-- carte_ouverte — rectangles englobants indexés (directive carte_ouverte #635, point 4 de #601)
-- ============================================================
-- La fiche filtrait carte_objets par l'index spatial (MBRContains / MBRIntersects). Sur
-- MariaDB 10.11 (WHC), une recherche R-tree lève de façon intermittente l'erreur 1207 ;
-- le repli sans index lisait alors tous les objets de la couche et de la municipalité.
-- Avant les vagues régionales (Lanaudière : 268 550 objets), le préfiltre passe par quatre
-- colonnes de rectangle englobant et un index B-tree ; l'index spatial n'est plus lu.
--
-- Les colonnes sont remplies par CarteImportService à l'import ; les objets déjà importés
-- sont complétés ci-dessous (points : le point ; autres : coins de ST_Envelope).
-- idx_carte_objets_bbox commence par (couche_id, municipalite) : il remplace
-- idx_carte_objets_couche_mun, y compris pour la clé étrangère fk_carte_objets_couche.
-- ============================================================

ALTER TABLE `carte_objets`
  ADD COLUMN `min_lon` double DEFAULT NULL COMMENT 'Rectangle englobant de geom (WGS84)' AFTER `geom`,
  ADD COLUMN `min_lat` double DEFAULT NULL AFTER `min_lon`,
  ADD COLUMN `max_lon` double DEFAULT NULL AFTER `min_lat`,
  ADD COLUMN `max_lat` double DEFAULT NULL AFTER `max_lon`,
  ADD KEY `idx_carte_objets_bbox` (`couche_id`, `municipalite`, `min_lat`, `max_lat`, `min_lon`, `max_lon`);

ALTER TABLE `carte_objets` DROP KEY `idx_carte_objets_couche_mun`;

UPDATE `carte_objets`
   SET `min_lon` = ST_X(`geom`), `max_lon` = ST_X(`geom`), `min_lat` = ST_Y(`geom`), `max_lat` = ST_Y(`geom`)
 WHERE ST_GeometryType(`geom`) = 'POINT';

UPDATE `carte_objets`
   SET `min_lon` = ST_X(ST_PointN(ST_ExteriorRing(ST_Envelope(`geom`)), 1)),
       `min_lat` = ST_Y(ST_PointN(ST_ExteriorRing(ST_Envelope(`geom`)), 1)),
       `max_lon` = ST_X(ST_PointN(ST_ExteriorRing(ST_Envelope(`geom`)), 3)),
       `max_lat` = ST_Y(ST_PointN(ST_ExteriorRing(ST_Envelope(`geom`)), 3))
 WHERE ST_GeometryType(`geom`) <> 'POINT';

-- Contrôle : doit renvoyer 0.
-- SELECT COUNT(*) FROM carte_objets WHERE min_lon IS NULL OR min_lat IS NULL OR max_lon IS NULL OR max_lat IS NULL;
