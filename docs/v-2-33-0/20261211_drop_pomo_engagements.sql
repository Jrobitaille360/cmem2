-- Migration 2026-12-11 : retrait de la table pomo_engagements (Pomo Ph1A)
-- Directive pomodoro #701 : POST /pomo/engagement retiré, aucune donnée pomo-api transférée.
-- Prérequis : code v2.33.0+ déployé (plus aucune lecture/écriture de la table).
-- Retour arrière : docs/docs-api/pomo/migrations/001_pomo_engagement.sql (table vide).

DROP TABLE IF EXISTS pomo_engagements;
