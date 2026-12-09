<?php

namespace Quiz\Services;

use Quiz\Models\Session;
use Quiz\Models\Participant;

/**
 * SessionService — logique de session : session_code, participant_token, scoring, ranking
 */
class SessionService
{
    private const CODE_CHARS   = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sans I, O, 0, 1 (ambiguïté)
    private const CODE_LENGTH  = 6;
    private const MAX_ATTEMPTS = 20;

    /**
     * Génère un session_code à 6 caractères alphanumériques unique en DB.
     *
     * @throws \RuntimeException si aucun code unique n'est généré après MAX_ATTEMPTS
     */
    public function generateSessionCode(): string
    {
        $model = new Session();

        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $code = $this->randomCode();
            if (!$model->codeExists($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('Impossible de générer un session_code unique');
    }

    /**
     * Génère le participant_token :
     * HMAC-SHA256(session_id|participant_id|device_id, JWT_SECRET)
     */
    public function generateParticipantToken(int $sessionId, int $participantId, string $deviceId): string
    {
        $secret  = defined('JWT_SECRET') ? JWT_SECRET : '';
        $payload = "{$sessionId}|{$participantId}|{$deviceId}";
        return hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Temps restant calculé par le serveur (directive kestyon #676).
     *
     * - question_remaining_sec : time_limit_sec − écoulé depuis question_started_at, borné à 0 ;
     *   null si time_mode = unlimited.
     * - total_remaining_sec : total_time_sec − écoulé depuis started_at, borné à 0 ;
     *   null sauf si time_mode = total.
     * Les deux sont null hors session active.
     *
     * @return array{question_remaining_sec: ?int, total_remaining_sec: ?int}
     */
    public function remainingTimes(array $session, ?array $quiz, ?int $timeLimitSec): array
    {
        $out = ['question_remaining_sec' => null, 'total_remaining_sec' => null];
        if (($session['status'] ?? '') !== 'active') {
            return $out;
        }

        $mode    = $quiz['time_mode'] ?? 'per_question';
        $elapsed = (new Session())->elapsedSeconds((int) $session['id']);

        if ($mode !== 'unlimited' && $timeLimitSec !== null && $elapsed['question'] !== null) {
            $out['question_remaining_sec'] = max(0, $timeLimitSec - $elapsed['question']);
        }
        if ($mode === 'total' && isset($quiz['total_time_sec']) && $elapsed['total'] !== null) {
            $out['total_remaining_sec'] = max(0, (int) $quiz['total_time_sec'] - $elapsed['total']);
        }
        return $out;
    }

    /**
     * Calcule les points gagnés selon la formule :
     * floor(points * max(0, 1 - elapsed_ms / (time_limit_sec * 1000)))
     */
    public function calculatePoints(int $basePoints, int $elapsedMs, int $timeLimitSec): int
    {
        $timeWindow = $timeLimitSec * 1000;
        if ($timeWindow <= 0) {
            return $basePoints;
        }
        $ratio = max(0.0, 1.0 - ($elapsedMs / $timeWindow));
        return (int) floor($basePoints * $ratio);
    }

    /**
     * Met à jour les rangs de tous les participants d'une session.
     */
    public function updateRankings(int $sessionId): void
    {
        (new Participant())->updateRanks($sessionId);
    }

    // -----------------------------------------------------------------------
    private function randomCode(): string
    {
        $chars  = self::CODE_CHARS;
        $max    = strlen($chars) - 1;
        $result = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $result .= $chars[random_int(0, $max)];
        }
        return $result;
    }
}
