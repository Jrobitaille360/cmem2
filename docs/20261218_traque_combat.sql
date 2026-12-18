-- ============================================================
-- 20261218_traque_combat.sql — combat, bonus de classe et accents Traque
-- Directives traque #918 et #923
--
-- À exécuter en utf8mb4 (mysql --default-character-set=utf8mb4). Rejouable.
-- ============================================================

-- État du combat conservé entre les requêtes
ALTER TABLE `traque_combat_sessions`
  ADD COLUMN IF NOT EXISTS `monster_hp_current` SMALLINT UNSIGNED NULL
    COMMENT 'PV restants du monstre dans ce combat ; NULL = monster_hp_start' AFTER `monster_hp_start`,
  ADD COLUMN IF NOT EXISTS `poisons` TEXT NULL
    COMMENT 'JSON : tours restants de chaque poison actif, ex. [3,2]' AFTER `monster_level`;

-- Bonus de classe pour les personnages créés sans lui. À la création, la somme des
-- caractéristiques vaut 66 (+1 de race, sauf humain) sans bonus et 70 (+1) avec : la condition
-- empêche une double application. PV maximum : +1 par niveau quand le modificateur de CON monte.
UPDATE `traque_players`
   SET `hp_max`     = `hp_max` + IF(`class` = 'warrior', `level`, 0),
       `hp_current` = `hp_current` + IF(`class` = 'warrior', `level`, 0),
       `stat_for`   = `stat_for` + CASE `class` WHEN 'warrior' THEN 2 WHEN 'ranger' THEN 1 ELSE 0 END,
       `stat_dex`   = `stat_dex` + CASE `class` WHEN 'ranger' THEN 2 WHEN 'rogue' THEN 3 ELSE 0 END,
       `stat_con`   = `stat_con` + CASE `class` WHEN 'warrior' THEN 2 ELSE 0 END,
       `stat_int`   = `stat_int` + CASE `class` WHEN 'mage' THEN 2 ELSE 0 END,
       `stat_sag`   = `stat_sag` + CASE `class` WHEN 'mage' THEN 2 WHEN 'ranger' THEN 1 WHEN 'cleric' THEN 2 ELSE 0 END,
       `stat_cha`   = `stat_cha` + CASE `class` WHEN 'cleric' THEN 2 WHEN 'rogue' THEN 1 ELSE 0 END
 WHERE `stat_for` + `stat_dex` + `stat_con` + `stat_int` + `stat_sag` + `stat_cha`
       = 66 + IF(`race` = 'human', 0, 1);

-- Accents corrompus par un import hors utf8mb4
UPDATE `traque_achievements` SET `description_fr` = 'Vaincre 5 monstres dans la forêt.' WHERE `slug` = 'forest_hunter';
UPDATE `traque_achievements` SET `title_fr` = 'Rôdeur nocturne' WHERE `slug` = 'night_stalker';
UPDATE `traque_achievements` SET `description_fr` = 'Vaincre un monstre élusif.' WHERE `slug` = 'shadow_tracker';
UPDATE `traque_achievements` SET `title_fr` = 'Héros' WHERE `slug` = 'level_10';
