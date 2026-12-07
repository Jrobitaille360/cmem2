-- ============================================================================
-- 2026-12-04 — carte_ouverte : sources liées d'une couche (directive carte_ouverte #625)
--
-- Une couche peut reposer sur plusieurs jeux de données (internet : DNLB +
-- pseudo-logements PHH 2021 ; sante : M02 + relevé des urgences). CC-BY 4.0 et
-- la Licence du gouvernement ouvert – Canada exigent d'attribuer chacun.
-- Tableau JSON facultatif d'objets { titre, producteur, licence, licence_url,
-- lien_officiel }, repris tel quel de couches.json à l'import et servi par
-- GET /carte/couches (absent de la réponse quand NULL).
-- ============================================================================

ALTER TABLE `carte_couches`
  ADD COLUMN IF NOT EXISTS `sources_liees` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL
    CHECK (json_valid(`sources_liees`)) AFTER `lien_officiel`;
