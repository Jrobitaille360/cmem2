-- 20261217 — Noms d'images et de thèmes puzzle en allemand et en portugais (directive puzzle #899)
--
-- À appliquer AVANT le déploiement du code. Valeurs ajoutées à la fin de l'ENUM : compatible avec
-- le code 2.40.0, rejouable, aucune ligne modifiée.

ALTER TABLE `puzzle_image_translations`
    MODIFY `lang` ENUM('fr','en','es','de','pt') NOT NULL;

ALTER TABLE `puzzle_theme_translations`
    MODIFY `lang` ENUM('fr','en','es','de','pt') NOT NULL;
