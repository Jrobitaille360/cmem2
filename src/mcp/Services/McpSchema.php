<?php

namespace Mcp\Services;

/**
 * Conversion des schémas d'outils « strict » de l'assistant vers des schémas MCP (constat B5).
 *
 * Les schémas strict de l'API Claude listent tous les champs dans `required` et rendent
 * les optionnels nullables. Pour MCP, un champ nullable devient optionnel : il sort de
 * `required` et perd son `null`, pour que Claude n'ait pas à envoyer des null partout.
 */
final class McpSchema
{
    /** Définition d'outil strict (AssistantTools::definitions()) → définition MCP. */
    public static function fromStrict(array $definition): array
    {
        unset($definition['strict']);
        $definition['inputSchema'] = self::schema($definition['inputSchema'] ?? ['type' => 'object']);
        return $definition;
    }

    public static function schema(array $schema): array
    {
        $props    = $schema['properties'] ?? [];
        $required = $schema['required'] ?? [];
        $keep     = [];

        foreach ($props as $name => $prop) {
            $nullable = self::isNullable($prop);
            if ($nullable) {
                $props[$name] = self::stripNull($prop);
            }
            if (in_array($name, $required, true) && !$nullable) {
                $keep[] = $name;
            }
        }

        $schema['properties'] = $props ?: new \stdClass();
        if ($keep) {
            $schema['required'] = $keep;
        } else {
            unset($schema['required']);
        }
        return $schema;
    }

    private static function isNullable(array $prop): bool
    {
        if (is_array($prop['type'] ?? null) && in_array('null', $prop['type'], true)) {
            return true;
        }
        foreach ($prop['anyOf'] ?? [] as $branch) {
            if (($branch['type'] ?? null) === 'null') {
                return true;
            }
        }
        return false;
    }

    private static function stripNull(array $prop): array
    {
        if (is_array($prop['type'] ?? null)) {
            $types        = array_values(array_diff($prop['type'], ['null']));
            $prop['type'] = count($types) === 1 ? $types[0] : $types;
            return $prop;
        }
        if (isset($prop['anyOf'])) {
            $branches = array_values(array_filter($prop['anyOf'], fn($b) => ($b['type'] ?? null) !== 'null'));
            unset($prop['anyOf']);
            if (count($branches) === 1) {
                return array_merge($branches[0], $prop);
            }
            $prop['anyOf'] = $branches;
        }
        return $prop;
    }
}
