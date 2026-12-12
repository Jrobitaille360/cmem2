<?php

namespace Assistant\Services;

/**
 * Journal des actions d'outils (constat B1, plan docs/PLAN_mcp_cmemweb.md).
 *
 * AssistantTools journalise ses écritures sans dépendre du stockage : l'assistant écrit
 * dans assistant_actions (AssistantStore), le serveur MCP écrira dans mcp_audit (phase 3).
 */
interface ActionLogger
{
    /** Journalise une action d'outil ; retourne l'identifiant de la ligne créée. */
    public function logAction(int $userId, ?int $conversationId, string $tool, array $input, ?array $result, string $status): int;
}
