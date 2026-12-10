<?php

namespace Pomo\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Services\EmailService;
use AuthGroups\Services\LogService;
use AuthGroups\Utils\Response;
use PDO;

/**
 * SupportController — POST /pomo/support (Ph1B, directive pomodoro #690).
 *
 * JWT requis. Enregistre la demande, renvoie reference_id « SUP-AAAA-NNNNNN »,
 * courriel à l'équipe (ACCESS_ADMIN_NOTIFY_EMAIL ; vide = aucun envoi) et
 * confirmation au courriel fourni. Limite : 5 demandes / heure / compte (429).
 */
class SupportController
{
    private const MAX_MESSAGE   = 5000;
    private const MAX_INFOS     = 4096;
    private const MAX_PER_HOUR  = 5;

    private PDO $db;

    public function __construct()
    {
        require_once __DIR__ . '/../../auth_groups/database.php';
        $this->db = \Database::getInstance()->getConnection();
    }

    public function submit(array $user): void
    {
        LoggingMiddleware::logEntry();
        $userId  = (int) $user['user_id'];
        $input   = Response::getRequestParams();
        $email   = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        $message = is_string($input['message'] ?? null) ? trim($input['message']) : '';
        $infos   = $input['infos'] ?? null;

        $errors = [];
        if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = ['field' => 'email', 'code' => 'invalid_value', 'message' => 'email doit être un courriel valide'];
        }
        if ($message === '') {
            $errors[] = ['field' => 'message', 'code' => 'required', 'message' => 'message est requis'];
        } elseif (mb_strlen($message) > self::MAX_MESSAGE) {
            $errors[] = ['field' => 'message', 'code' => 'too_long', 'message' => 'message dépasse ' . self::MAX_MESSAGE . ' caractères'];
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
            'SELECT COUNT(*) FROM pomo_support_requests WHERE user_id = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR'
        );
        $st->execute([$userId]);
        if ((int) $st->fetchColumn() >= self::MAX_PER_HOUR) {
            Response::error('Trop de demandes de support, réessayez plus tard', null, 429);
        }

        $this->db->prepare(
            'INSERT INTO pomo_support_requests (user_id, email, message, infos, created_at)
             VALUES (?, ?, ?, ?, UTC_TIMESTAMP())'
        )->execute([$userId, $email, $message, $infosJson]);
        $id  = (int) $this->db->lastInsertId();
        $ref = sprintf('SUP-%s-%06d', gmdate('Y'), $id);
        $this->db->prepare('UPDATE pomo_support_requests SET reference_id = ? WHERE id = ?')->execute([$ref, $id]);

        $this->notify($ref, $userId, $email, $message, $infos);

        Response::success('Demande de support reçue', ['reference_id' => $ref], 201);
    }

    private function notify(string $ref, int $userId, string $email, string $message, mixed $infos): void
    {
        try {
            $mailer  = new EmailService();
            $safeMsg = nl2br(htmlspecialchars($message, ENT_QUOTES));
            $safeRef = htmlspecialchars($ref, ENT_QUOTES);

            $team = trim((string) ($_ENV['ACCESS_ADMIN_NOTIFY_EMAIL'] ?? ''));
            if ($team !== '') {
                $infosHtml = $infos !== null
                    ? '<pre>' . htmlspecialchars(json_encode($infos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) . '</pre>'
                    : '';
                $body = "<p>Demande de support Pomodoro <strong>{$safeRef}</strong></p>"
                      . '<ul><li>Compte : ' . $userId . '</li><li>Contact : ' . htmlspecialchars($email, ENT_QUOTES) . '</li></ul>'
                      . "<p>{$safeMsg}</p>{$infosHtml}";
                $mailer->sendEmail($team, "[Pomodoro] Support {$ref}", $body, true, $email);
            }

            $mailer->sendEmail($email, "Pomodoro — demande de support {$ref} reçue",
                "<p>Bonjour,</p><p>Nous avons bien reçu votre demande de support (référence "
                . "<strong>{$safeRef}</strong>). Nous vous répondrons dès que possible.</p>"
                . "<blockquote>{$safeMsg}</blockquote>", true);
        } catch (\Throwable $e) {
            LogService::error('Courriel support Pomodoro échoué', ['reference_id' => $ref, 'error' => $e->getMessage()]);
        }
    }
}
