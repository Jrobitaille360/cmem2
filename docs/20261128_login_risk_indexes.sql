-- ============================================================
-- Migration 2026-11-28 — index du tri de risque (login-bot-defense phase 2, task #540)
-- ============================================================
-- RiskService::counts() lit login_attempts :
--   - par courriel, toutes IP confondues  : WHERE email = ? AND endpoint = ? AND created_at > ?
--   - global, par endpoint (1 min)        : WHERE endpoint = ? AND created_at > ?
-- L'index existant idx_rate_limit (email, ip_address, endpoint, created_at) ne sert
-- la première requête que par le préfixe `email`, et pas du tout la seconde.
-- Aucune donnée modifiée. Non idempotent (MySQL n'a pas de IF NOT EXISTS
-- sur ADD INDEX) : appliquer une seule fois.

ALTER TABLE `login_attempts`
    ADD INDEX `idx_risk_email`  (`email`, `endpoint`, `created_at`),
    ADD INDEX `idx_risk_global` (`endpoint`, `created_at`);
