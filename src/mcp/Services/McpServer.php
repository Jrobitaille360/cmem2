<?php

namespace Mcp\Services;

/**
 * Serveur JSON-RPC 2.0 du protocole MCP, sans état (décision C5 : écrit à la main).
 *
 * Méthodes : initialize, ping, tools/list, tools/call ; toute notification
 * (message sans id, dont notifications/initialized) et toute réponse du client → 202.
 * Pas de lot (retiré du protocole en 2025-06-18), pas de session, pas de SSE.
 */
class McpServer
{
    public const PARSE_ERROR      = -32700;
    public const INVALID_REQUEST  = -32600;
    public const METHOD_NOT_FOUND = -32601;
    public const INVALID_PARAMS   = -32602;

    /** @param string[] $scopes scopes accordés (filtrent tools/list et tools/call) */
    public function __construct(
        private readonly int $userId,
        private readonly array $scopes = McpConfig::READ_SCOPES,
        private readonly ?string $clientId = null
    )
    {
    }

    /**
     * Traite le corps brut d'un POST /mcp.
     * @return array{0: int, 1: ?array} [code HTTP, message JSON-RPC ou null (202 sans corps)]
     */
    public function handle(string $raw): array
    {
        $msg = json_decode($raw, true);
        if (!is_array($msg) && json_last_error() !== JSON_ERROR_NONE) {
            return [400, self::error(null, self::PARSE_ERROR, 'JSON invalide')];
        }
        if (!is_array($msg) || array_is_list($msg) || ($msg['jsonrpc'] ?? null) !== '2.0') {
            return [400, self::error(null, self::INVALID_REQUEST, 'Requête JSON-RPC 2.0 attendue (un seul message, sans lot)')];
        }

        $hasId = array_key_exists('id', $msg);
        // Réponse du client (result / error) ou notification : rien à renvoyer.
        if (!isset($msg['method'])) {
            return $hasId && (array_key_exists('result', $msg) || array_key_exists('error', $msg))
                ? [202, null]
                : [400, self::error($msg['id'] ?? null, self::INVALID_REQUEST, 'Champ method manquant')];
        }
        if (!$hasId) {
            return [202, null];
        }

        $id = $msg['id'];
        if (!is_string($id) && !is_int($id)) {
            return [400, self::error(null, self::INVALID_REQUEST, 'id doit être une chaîne ou un entier')];
        }
        $params = $msg['params'] ?? [];
        if (!is_array($params)) {
            return [200, self::error($id, self::INVALID_PARAMS, 'params doit être un objet')];
        }

        return match ($msg['method']) {
            'initialize' => [200, self::result($id, $this->initialize($params))],
            'ping'       => [200, self::result($id, new \stdClass())],
            'tools/list' => [200, self::result($id, ['tools' => McpTools::definitions($this->scopes)])],
            'tools/call' => [200, $this->callTool($id, $params)],
            default      => [200, self::error($id, self::METHOD_NOT_FOUND, "Méthode inconnue : {$msg['method']}")],
        };
    }

    private function initialize(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;
        $version   = in_array($requested, McpConfig::PROTOCOL_VERSIONS, true) ? $requested : McpConfig::PROTOCOL_VERSIONS[0];

        return [
            'protocolVersion' => $version,
            'capabilities'    => ['tools' => ['listChanged' => false]],
            'serverInfo'      => [
                'name'    => 'cmemweb',
                'title'   => 'Cmemweb',
                'version' => defined('APP_VERSION') ? (string) APP_VERSION : '0',
            ],
            'instructions'    => "Agenda, tâches et projets de l'usager dans Cmemweb"
                . (array_intersect($this->scopes, McpConfig::WRITE_SCOPES)
                    ? '. Avant de modifier ou de supprimer, retrouver l\'élément avec un outil de lecture et confirmer avec l\'usager. '
                    : ' (lecture seule). ')
                . "Les dates sont en heure locale de l'usager (fuseau rappelé dans chaque réponse), "
                . "au format YYYY-MM-DDTHH:MM ou YYYY-MM-DD. Les tâches chiffrées de bout en bout restent illisibles.",
        ];
    }

    private function callTool(int|string $id, array $params): array
    {
        $name = $params['name'] ?? null;
        if (!is_string($name) || !in_array($name, McpTools::names($this->scopes), true)) {
            return self::error($id, self::INVALID_PARAMS, 'Outil inconnu : ' . (is_string($name) ? $name : '(absent)'));
        }
        $args = $params['arguments'] ?? [];
        if (!is_array($args) || ($args !== [] && array_is_list($args))) {
            return self::error($id, self::INVALID_PARAMS, 'arguments doit être un objet');
        }

        $out = (new McpTools($this->userId, $this->clientId, null, $this->scopes))->execute($name, $args);
        if (isset($out['error'])) {
            return self::result($id, [
                'content' => [['type' => 'text', 'text' => $out['error']]],
                'isError' => true,
            ]);
        }
        return self::result($id, [
            'content'           => [['type' => 'text', 'text' => json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
            'structuredContent' => $out,
            'isError'           => false,
        ]);
    }

    public static function result(int|string $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    public static function error(int|string|null $id, int $code, string $message, ?array $data = null): array
    {
        $error = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $error['data'] = $data;
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error];
    }
}
