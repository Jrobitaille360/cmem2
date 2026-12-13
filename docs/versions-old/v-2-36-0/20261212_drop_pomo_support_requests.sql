-- ============================================================
-- 2026-12-12 — Suppression de pomo_support_requests
-- Directive #758 (from-pomodoro) : l'alias POST /pomo/support est retiré,
-- la PWA Pomodoro utilise POST /support (table support_requests).
-- La table n'est plus écrite depuis v2.33.0 ; ses lignes ont été reprises
-- dans support_requests par 20261211_support_requests.sql.
-- Vérifié avant suppression : 0 ligne en prod le 2026-12-12.
--
-- Contrôle préalable (doit renvoyer 0) :
--   SELECT COUNT(*) FROM pomo_support_requests p
--   LEFT JOIN support_requests s ON s.reference_id = p.reference_id
--   WHERE s.id IS NULL;
--
-- Retour arrière : recréer la table avec
-- docs/versions-old/v-2-32-0/20261210_pomo_sync_support.sql (sans données).
-- ============================================================

DROP TABLE IF EXISTS `pomo_support_requests`;
