<?php

namespace Puzzle\Services;

/** Langues des noms d'images et de thèmes (ENUM `lang` des tables puzzle_*_translations). */
class Lang
{
    /** Le français est obligatoire et sert de repli. */
    public const ALL = ['fr', 'en', 'es', 'de', 'pt'];

    /** Langue demandée par Accept-Language (« pt-BR » → « pt »), français par défaut. */
    public static function fromRequest(): string
    {
        $lang = strtolower(substr(trim($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
        return in_array($lang, self::ALL, true) ? $lang : 'fr';
    }
}
