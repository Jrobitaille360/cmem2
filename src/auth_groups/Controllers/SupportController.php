<?php

namespace AuthGroups\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Services\AppRegistry;
use AuthGroups\Services\EmailService;
use AuthGroups\Services\LogService;
use AuthGroups\Utils\Response;
use PDO;

/**
 * SupportController — POST /support, service de support commun aux applications JdB
 * (directive pomodoro #743). Reprend le contrat de POST /pomo/support (#690), qui devient
 * un alias (app_id forcé à « pomodoro »).
 *
 * JWT requis. Corps { app_id, email, message, kind?, infos? } ; app_id aussi en query ou
 * en-tête X-App-Id, et doit figurer dans AppRegistry. Réponse 201 { reference_id }
 * « SUP-AAAA-NNNNNN ». Courriel à l'équipe (ACCESS_ADMIN_NOTIFY_EMAIL ; vide = aucun envoi)
 * avec l'app_id dans le sujet, et confirmation au courriel fourni.
 * Limite : 5 demandes / heure / compte, toutes applications confondues (429).
 */
class SupportController
{
    public const KINDS = ['support', 'amelioration', 'bug'];

    private const MAX_MESSAGE  = 5000;
    private const MAX_INFOS    = 4096;
    private const MAX_PER_HOUR = 5;

    private const KIND_LABELS = [
        'support'      => 'Support',
        'amelioration' => 'Amélioration',
        'bug'          => 'Bogue',
    ];

    private PDO $db;

    public function __construct()
    {
        require_once __DIR__ . '/../database.php';
        $this->db = \Database::getInstance()->getConnection();
    }

    /** @param string|null $forcedAppId app_id imposé par un alias (ex. /pomo/support) */
    public function submit(array $user, ?string $forcedAppId = null): void
    {
        LoggingMiddleware::logEntry();
        $userId  = (int) $user['user_id'];
        $input   = Response::getRequestParams();
        if (!is_array($input)) {
            $input = [];
        }
        $email   = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        $message = is_string($input['message'] ?? null) ? trim($input['message']) : '';
        $kind    = $input['kind'] ?? 'support';
        $infos   = $input['infos'] ?? null;

        $errors = [];
        $appId  = $forcedAppId ?? AppRegistry::fromRequest(['app_id' => $input['app_id'] ?? ($_GET['app_id'] ?? null)]);
        if ($appId === null) {
            $errors[] = ['field' => 'app_id', 'code' => 'required', 'message' => 'app_id est requis (corps, query ou en-tête X-App-Id)'];
        } elseif (!AppRegistry::isKnown($appId)) {
            $errors[] = ['field' => 'app_id', 'code' => 'invalid_value', 'message' => 'app_id inconnu'];
        }
        if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = ['field' => 'email', 'code' => 'invalid_value', 'message' => 'email doit être un courriel valide'];
        }
        if ($message === '') {
            $errors[] = ['field' => 'message', 'code' => 'required', 'message' => 'message est requis'];
        } elseif (mb_strlen($message) > self::MAX_MESSAGE) {
            $errors[] = ['field' => 'message', 'code' => 'too_long', 'message' => 'message dépasse ' . self::MAX_MESSAGE . ' caractères'];
        }
        if (!is_string($kind) || !in_array($kind, self::KINDS, true)) {
            $errors[] = ['field' => 'kind', 'code' => 'invalid_value', 'message' => 'kind doit valoir ' . implode('|', self::KINDS)];
        }
        $infosJson = null;
        if ($infos !== null) {
            $infosJson = is_array($infos) ? json_encode($infos, JSON_UNESCAPED_UNICODE) : false;
            if ($infosJson === false || strlen($infosJson) > self::MAX_INFOS) {
                $errors[] = ['field' => 'infos', 'code' => 'invalid_value', 'message' => 'infos doit être un objet JSON ≤ 4 Kio'];
            }
        }
        if ($errors) {
            Response::error('Données invalides', $errors, 422);
        }

        $st = $this->db->prepare(
            'SELECT COUNT(*) FROM support_requests WHERE user_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR'
        );
        $st->execute([$userId]);
        if ((int) $st->fetchColumn() >= self::MAX_PER_HOUR) {
            Response::error('Trop de demandes de support, réessayez plus tard', null, 429);
        }

        $this->db->prepare(
            'INSERT INTO support_requests (app_id, kind, user_id, email, message, infos, created_at)
             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())'
        )->execute([$appId, $kind, $userId, $email, $message, $infosJson]);
        $id  = (int) $this->db->lastInsertId();
        $ref = sprintf('SUP-%s-%06d', gmdate('Y'), $id);
        $this->db->prepare('UPDATE support_requests SET reference_id = ? WHERE id = ?')->execute([$ref, $id]);

        $this->notify($ref, $appId, $kind, $userId, $email, $message, $infos);

        Response::success('Demande de support reçue', ['reference_id' => $ref], 201);
    }

    private function notify(string $ref, string $appId, string $kind, int $userId, string $email, string $message, mixed $infos): void
    {
        try {
            $mailer   = new EmailService();
            $safeMsg  = nl2br(htmlspecialchars($message, ENT_QUOTES));
            $safeRef  = htmlspecialchars($ref, ENT_QUOTES);
            $appLabel = ucfirst($appId);
            $kindLbl  = self::KIND_LABELS[$kind] ?? 'Support';

            $team = trim((string) ($_ENV['ACCESS_ADMIN_NOTIFY_EMAIL'] ?? ''));
            if ($team !== '') {
                $infosHtml = $infos !== null
                    ? '<pre>' . htmlspecialchars(json_encode($infos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) . '</pre>'
                    : '';
                $body = "<p>Demande {$kindLbl} <strong>{$safeRef}</strong></p>"
                      . '<ul><li>Application : ' . htmlspecialchars($appId, ENT_QUOTES) . '</li>'
                      . '<li>Compte : ' . $userId . '</li><li>Contact : ' . htmlspecialchars($email, ENT_QUOTES) . '</li></ul>'
                      . "<p>{$safeMsg}</p>{$infosHtml}";
                $mailer->sendEmail($team, "[{$appId}] {$kindLbl} {$ref}", $body, true, $email);
            }

            $mailer->sendEmail($email, "{$appLabel} — demande {$ref} reçue",
                "<p>Bonjour,</p><p>Nous avons bien reçu votre demande (référence "
                . "<strong>{$safeRef}</strong>). Nous vous répondrons dès que possible.</p>"
                . "<blockquote>{$safeMsg}</blockquote>", true);
        } catch (\Throwable $e) {
            LogService::error('Courriel support échoué', ['reference_id' => $ref, 'app_id' => $appId, 'error' => $e->getMessage()]);
        }
    }
}
