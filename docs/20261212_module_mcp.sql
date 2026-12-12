-- =====================================================================
-- Serveur MCP — phase 1 (tâche cmem #711, plan docs/PLAN_mcp_cmemweb.md, constat B6)
--
-- Clé `mcp` dans les ENUM module_key (tenant_modules, user_module_grants),
-- alignée sur Access\Config\CmemModules::KEYS. Accès à POST /mcp = module `mcp`
-- coché (grant) ET activé par l'usager, en plus du statut de compte.
--
-- Rejouable sans effet. Aucune table créée en phase 1 (les tables OAuth et
-- mcp_audit viennent en phase 2, migration séparée).
-- =====================================================================

ALTER TABLE `tenant_modules`
  MODIFY `module_key` ENUM('projet','contacts','crm','ged','ia','caldav','booking','push_avance','assistant','mcp') NOT NULL;

ALTER TABLE `user_module_grants`
  MODIFY `module_key` ENUM('projet','contacts','crm','ged','ia','caldav','booking','push_avance','assistant','mcp') NOT NULL;
