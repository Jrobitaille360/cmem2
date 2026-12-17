<?php

namespace Puzzle\Controllers;

use AuthGroups\Middleware\LoggingMiddleware;
use AuthGroups\Models\AppUserSettings;
use AuthGroups\Services\RateLimitService;
use AuthGroups\Utils\Response;
use Puzzle\Models\PuzzleImage;
use Puzzle\Models\SharedPlayer;
use Puzzle\Models\SharedPuzzle;
use Puzzle\Services\SharedPuzzleService;
use Access\Services\AccessService;

/**
 * SharedController — casse-têtes partagés.
 *
 * Deux façons de jouer :
 *  - par lien (#896) : jusqu'à PUZZLE_SHARED_MAX_PLAYERS joueurs, sans compte, nom choisi par partie ;
 *  - par pseudonyme : deux comptes, créateur et partenaire (creator_id / partner_id remplis).
 */
class SharedController
{
    private int $pollActiveWindow;
    private int $eventRetentionHours;

    public function __construct()
    {
        $this->pollActiveWindow    = (int) (defined('PUZZLE_POLL_ACTIVE_WINDOW_SECONDS') ? \PUZZLE_POLL_ACTIVE_WINDOW_SECONDS : 10);
        $this->eventRetentionHours = (int) (defined('PUZZLE_EVENT_RETENTION_HOURS')      ? \PUZZLE_EVENT_RETENTION_HOURS      : 24);
    }

    // -----------------------------------------------------------------------
    // POST /puzzle/shared  (device_token)
    // -----------------------------------------------------------------------

    public function createShared(array $device): void
    {
        LoggingMiddleware::logEntry();

        if (!$this->requireUsableDevice($device)) return;
        $appId = $device['app_id'] ?? 'puzzle';

        $input = Response::getRequestParams();

        if (empty($input['partner_pseudo']) && array_key_exists('display_name', $input)) {
            $this->createByLink($device, $input);
            return;
        }

        $imageUid      = trim($input['image_uid']     ?? '');
        $pieceCount    = (int) ($input['piece_count'] ?? 0);
        $partnerPseudo = trim($input['partner_pseudo'] ?? '');

        if ($imageUid === '' || $pieceCount < 2 || $partnerPseudo === '') {
            LoggingMiddleware::logExit(422);
            Response::error('image_uid, piece_count (≥2) et partner_pseudo ou display_name requis', null, 422);
            return;
        }
        if (!$this->checkPieceCount($pieceCount)) return;

        $userId = $this->requireAuthenticatedUser($device);
        if ($userId === null) return;

        $image = (new PuzzleImage())->findActiveByUid($imageUid);
        if ($image === null) {
            LoggingMiddleware::logExit(404);
            Response::error('Image introuvable', null, 404);
            return;
        }

        $partnerUserId = (new AppUserSettings())->findUserByPseudonym($appId, $partnerPseudo);
        if (!$partnerUserId || !AccessService::isUsableAccount((int) $partnerUserId)) {
            LoggingMiddleware::logExit(404);
            Response::error('Partenaire introuvable', ['code' => 'PARTNER_NOT_FOUND'], 404);
            return;
        }

        $sharedModel = new SharedPuzzle();
        if ($sharedModel->activeGameExists($userId, $partnerUserId)) {
            LoggingMiddleware::logExit(409);
            Response::error('Une partie active existe déjà avec ce partenaire', ['code' => 'ALREADY_IN_GAME'], 409);
            return;
        }

        $sharedUid = (new SharedPuzzleService())->generateUuid();
        $imageId   = $this->getImageIdByUid($imageUid);

        $sharedId = $sharedModel->createFromData([
            'shared_uid'  => $sharedUid,
            'image_id'    => $imageId,
            'piece_count' => $pieceCount,
            'creator_id'  => $userId,
            'partner_id'  => $partnerUserId,
        ]);

        $players = new SharedPlayer();
        $players->add($sharedId, 1, true, null, $userId, null);
        if ((int) $partnerUserId !== $userId) {
            $players->add($sharedId, 2, false, null, (int) $partnerUserId, null);
        }

        $sharedModel->insertPieces($sharedId, $pieceCount);

        $creatorPseudo = (new AppUserSettings())->get($userId, $appId) ?? '';

        LoggingMiddleware::logExit(201);
        Response::success('Casse-tête partagé créé', [
            'uid'            => $sharedUid,
            'image_uid'      => $imageUid,
            'piece_count'    => $pieceCount,
            'creator_pseudo' => $creatorPseudo,
            'partner_pseudo' => $partnerPseudo,
            'completion'     => 0,
            'is_creator'     => true,
            'partner_active' => false,
            'status'         => 'active',
        ], 201);
    }

    // -----------------------------------------------------------------------
    // GET /puzzle/shared  (device_token)
    // -----------------------------------------------------------------------

    public function listShared(array $device): void
    {
        LoggingMiddleware::logEntry();

        if (!$this->requireUsableDevice($device)) return;
        $appId = $device['app_id'] ?? 'puzzle';

        $list = (new SharedPuzzle())->listActiveForDevice(
            $device,
            $appId,
            $this->pollActiveWindow
        );

        LoggingMiddleware::logExit(200);
        Response::success('Casse-tête partagés chargés', ['games' => $list]);
    }

    // -----------------------------------------------------------------------
    // GET /puzzle/shared/{shared_uid}/state  (device_token)
    // -----------------------------------------------------------------------

    public function getState(string $sharedUid, array $device): void
    {
        LoggingMiddleware::logEntry();

        if (!$this->requireUsableDevice($device)) return;
        $appId = $device['app_id'] ?? 'puzzle';

        $shared = $this->resolveShared($sharedUid, $device);
        if ($shared === null) return;

        // last_event_id d'abord : un coup joué entre les deux lectures sera relu par /events, pas perdu
        $sharedModel    = new SharedPuzzle();
        $lastEventIdRow = $this->getLastEventId((int) $shared['id']);
        $pieces         = $sharedModel->getPieces((int) $shared['id'], $appId, (bool) $shared['rotation_enabled']);

        LoggingMiddleware::logExit(200);
        Response::success('État chargé', [
            'shared_uid'    => $shared['shared_uid'],
            'image_uid'     => $this->getImageUidById((int) $shared['image_id']),
            'piece_count'   => (int) $shared['piece_count'],
            ...SharedPuzzle::settings($shared),
            'seed'          => $shared['seed'] !== null ? (int) $shared['seed'] : null,
            'completion'    => (int) $shared['completion'],
            'last_event_id' => $lastEventIdRow,
            'pieces'        => $pieces,
            'max_players'   => (int) $shared['max_players'],
            'players'       => SharedPlayer::publicList($this->players($shared, $device)),
        ]);
    }

    // -----------------------------------------------------------------------
    // POST /puzzle/shared/{shared_uid}/pick  (device_token)
    // -----------------------------------------------------------------------

    public function pick(string $sharedUid, array $device): void
    {
        LoggingMiddleware::logEntry();
        $input = Response::getRequestParams();

        if (!$this->requireUsableDevice($device)) return;
        $appId = $device['app_id'] ?? 'puzzle';

        $shared = $this->resolveShared($sharedUid, $device);
        if ($shared === null) return;

        $several  = array_key_exists('piece_ids', $input);
        $pieceIds = $this->readPieceIds($several ? $input['piece_ids'] : [$input['piece_id'] ?? null], $shared);
        if ($pieceIds === null) {
            LoggingMiddleware::logExit(422);
            Response::error('piece_id ou piece_ids requis : numéros de pièces de la partie, sans doublon', null, 422);
            return;
        }

        $playerId = (int) $shared['player_id'];
        $result   = (new SharedPuzzle())->pickPieces($shared, $pieceIds, $playerId, $this->playerUserId($shared));

        if (!$result['ok']) {
            $httpCode = ($result['code'] === 'LOCKED') ? 423 : 409;
            LoggingMiddleware::logExit($httpCode);
            Response::error(
                $several ? 'Impossible de prendre ces pièces' : 'Impossible de prendre cette pièce',
                ['code' => $result['code'], 'piece_id' => $result['piece_id']],
                $httpCode
            );
            return;
        }

        LoggingMiddleware::logExit(200);
        Response::success($several ? 'Pièces prises' : 'Pièce prise', [
            ...($several ? ['piece_ids' => $pieceIds] : ['piece_id' => $pieceIds[0]]),
            'state'    => 'held',
            'held_by'  => array_column($this->players($shared, $device), 'name', '_id')[$playerId] ?? null,
            'held_by_seat' => (int) $shared['player_seat'],
            'event_id' => $result['event_id'],
        ]);
    }

    // -----------------------------------------------------------------------
    // POST /puzzle/shared/{shared_uid}/drop  (device_token)
    // -----------------------------------------------------------------------

    public function drop(string $sharedUid, array $device): void
    {
        LoggingMiddleware::logEntry();
        $input = Response::getRequestParams();

        if (!$this->requireUsableDevice($device)) return;
        $appId = $device['app_id'] ?? 'puzzle';

        $shared = $this->resolveShared($sharedUid, $device);
        if ($shared === null) return;

        $several = array_key_exists('pieces', $input);
        $drops   = $this->readDrops($several ? $input['pieces'] : [$input], $shared);
        if ($drops === null) {
            LoggingMiddleware::logExit(422);
            Response::error(
                $several
                    ? 'pieces invalide : piece_id sans doublon, x et y requis sauf si to_tray=true, rotation de 0 à 3'
                    : 'piece_id requis ; x et y requis sauf si to_tray=true',
                null,
                422
            );
            return;
        }

        $sharedModel = new SharedPuzzle();
        $result      = $sharedModel->dropPieces($shared, $drops, (int) $shared['player_id'], $this->playerUserId($shared));

        if (!$result['ok']) {
            LoggingMiddleware::logExit(409);
            Response::error('Cette pièce n\'est pas tenue par vous', ['code' => $result['code'], 'piece_id' => $result['piece_id']], 409);
            return;
        }

        $sharedModel->purgeOldEvents($this->eventRetentionHours);

        LoggingMiddleware::logExit(200);
        Response::success($several ? 'Pièces posées' : 'Pièce posée', [
            ...($several ? [] : $result['pieces'][0]),
            'completion' => $result['completion'],
            'event_id'   => $result['event_id'],
        ]);
    }

    // -----------------------------------------------------------------------
    // GET /puzzle/shared/{shared_uid}/events?after={last_event_id}
    // -----------------------------------------------------------------------

    public function getEvents(string $sharedUid, array $device): void
    {
        LoggingMiddleware::logEntry();

        if (!$this->requireUsableDevice($device)) return;
        $appId = $device['app_id'] ?? 'puzzle';

        $shared = $this->resolveShared($sharedUid, $device);
        if ($shared === null) return;

        $afterEventId = (int) ($_GET['after'] ?? 0);
        $ttlSeconds   = (int) (defined('PUZZLE_HELD_TTL_SECONDS') ? \PUZZLE_HELD_TTL_SECONDS : 30);

        $sharedModel = new SharedPuzzle();

        $sharedModel->expireHeldPieces($shared, $ttlSeconds);

        $events  = $sharedModel->getEvents((int) $shared['id'], $afterEventId, $appId);
        $players = $this->players($shared, $device);

        $lastEventId = empty($events) ? $afterEventId : (int) end($events)['event_id'];

        LoggingMiddleware::logExit(200);
        Response::success(
            empty($events) ? 'Aucun événement' : 'Événements disponibles',
            [
                'events'         => $events,
                'last_event_id'  => $lastEventId,
                'completion'     => (int) $shared['completion'],
                'partner_active' => $sharedModel->isPartnerActive($shared, $players, $appId, $this->pollActiveWindow),
                'players'        => SharedPlayer::publicList($players),
            ]
        );
    }

    // -----------------------------------------------------------------------
    // POST /puzzle/shared/{shared_uid}/leave  (device_token)
    // -----------------------------------------------------------------------

    public function leave(string $sharedUid, array $device): void
    {
        LoggingMiddleware::logEntry();

        if (!$this->requireUsableDevice($device)) return;

        $shared = $this->resolveShared($sharedUid, $device);
        if ($shared === null) return;

        $sharedModel = new SharedPuzzle();
        $sharedModel->releaseHeldPieces($shared, (int) $shared['player_id']);

        // Par lien : seule la place du joueur se libère, les autres continuent.
        // Par pseudonyme : partie archivée pour les deux, comme l'attendent les clients existants.
        $left = 0;
        if ($shared['creator_id'] === null) {
            $left = (new SharedPlayer())->remove((int) $shared['id'], (int) $shared['player_id']);
        }
        if ($left === 0) {
            $sharedModel->archive((int) $shared['id']);
        }

        LoggingMiddleware::logExit(200);
        Response::success('Vous avez quitté le casse-tête partagé');
    }

    // -----------------------------------------------------------------------
    // DELETE /puzzle/shared/{shared_uid}  (créateur uniquement)
    // -----------------------------------------------------------------------

    public function deleteShared(string $sharedUid, array $device): void
    {
        LoggingMiddleware::logEntry();

        if (!$this->requireUsableDevice($device)) return;

        $shared = $this->resolveShared($sharedUid, $device);
        if ($shared === null) return;

        if (!$shared['player_is_creator']) {
            LoggingMiddleware::logExit(403);
            Response::error('Seul le créateur peut supprimer ce casse-tête', ['code' => 'NOT_CREATOR'], 403);
            return;
        }

        (new SharedPuzzle())->deleteById((int) $shared['id']);

        LoggingMiddleware::logExit(204);
        http_response_code(204);
    }

    // -----------------------------------------------------------------------
    // Helpers privés
    // -----------------------------------------------------------------------

    /** Crée une partie à rejoindre par lien, sans compte (#896). */
    private function createByLink(array $device, array $input): void
    {
        $imageUid   = is_string($input['image_uid'] ?? null) ? trim($input['image_uid']) : '';
        $pieceCount = (int) ($input['piece_count'] ?? 0);
        if ($imageUid === '' || $pieceCount < 2) {
            LoggingMiddleware::logExit(422);
            Response::error('image_uid et piece_count (≥2) requis', null, 422);
            return;
        }
        if (!$this->checkPieceCount($pieceCount)) return;
        $settings = $this->readSettings($input, $pieceCount);
        if ($settings === null) return;
        $name = $this->requireDisplayName($input);
        if ($name === null) return;

        if ((new PuzzleImage())->findActiveByUid($imageUid) === null) {
            LoggingMiddleware::logExit(404);
            Response::error('Image introuvable', null, 404);
            return;
        }

        $players = new SharedPlayer();
        if ($players->countActiveGames($device) >= \PUZZLE_SHARED_MAX_GAMES_PER_DEVICE) {
            $this->joinError('TOO_MANY_GAMES');
            return;
        }

        $sharedModel = new SharedPuzzle();
        $sharedUid   = (new SharedPuzzleService())->generateUuid();
        $sharedId    = $sharedModel->createFromData([
            'shared_uid'  => $sharedUid,
            'image_id'    => $this->getImageIdByUid($imageUid),
            'piece_count' => $pieceCount,
            'max_players' => \PUZZLE_SHARED_MAX_PLAYERS,
        ] + $settings);
        $players->add($sharedId, 1, true, $device, SharedPlayer::meParams($device)[2], $name);
        $sharedModel->insertPieces($sharedId, $pieceCount, $settings['rotation_enabled']);
        $invite = $this->newInvite($sharedId);
        $game   = $sharedModel->listActiveForDevice($device, $device['app_id'] ?? 'puzzle', $this->pollActiveWindow, $sharedId);

        LoggingMiddleware::logExit(201);
        Response::success('Casse-tête partagé créé', ($game[0] ?? []) + $invite, 201);
    }

    // -----------------------------------------------------------------------
    // POST /puzzle/shared/join  { code, display_name }  (device_token)
    // -----------------------------------------------------------------------

    public function join(array $device): void
    {
        LoggingMiddleware::logEntry();
        if (!$this->requireUsableDevice($device)) return;
        $appId = $device['app_id'] ?? 'puzzle';
        $input = Response::getRequestParams();
        $code  = is_string($input['code'] ?? null) ? trim($input['code']) : '';

        if ($code === '') {
            LoggingMiddleware::logExit(422);
            Response::error('code requis', ['field' => 'code'], 422);
            return;
        }
        $name = $this->requireDisplayName($input);
        if ($name === null) return;

        $maxFails = \PUZZLE_JOIN_MAX_FAILS_PER_IP_HOUR;
        if ($maxFails > 0 && !RateLimitService::check('*', 'puzzle_join', $maxFails, 60)) {
            LoggingMiddleware::logExit(429);
            header('Retry-After: 3600');
            Response::error('Trop d\'essais, réessayez plus tard.', ['code' => 'RATE_LIMITED'], 429);
            return;
        }

        $sharedModel = new SharedPuzzle();
        $sharedId    = $sharedModel->findIdByInvite($code);
        if ($sharedId === null) {
            RateLimitService::record('*', 'puzzle_join');
            $this->joinError('INVITE_INVALID');
            return;
        }

        $error = $sharedModel->join($sharedId, $device, $name, $appId, \PUZZLE_SHARED_MAX_GAMES_PER_DEVICE);
        if ($error !== null) {
            $this->joinError($error);
            return;
        }

        $game = $sharedModel->listActiveForDevice($device, $appId, $this->pollActiveWindow, $sharedId);
        LoggingMiddleware::logExit(200);
        Response::success('Partie rejointe', $game[0] ?? []);
    }

    // -----------------------------------------------------------------------
    // POST /puzzle/shared/{shared_uid}/invite  (créateur d'une partie par lien)
    // -----------------------------------------------------------------------

    public function invite(string $sharedUid, array $device): void
    {
        LoggingMiddleware::logEntry();
        if (!$this->requireUsableDevice($device)) return;

        $shared = $this->resolveShared($sharedUid, $device);
        if ($shared === null) return;

        if (!$shared['player_is_creator']) {
            LoggingMiddleware::logExit(403);
            Response::error('Seul le créateur peut inviter', ['code' => 'NOT_CREATOR'], 403);
            return;
        }
        if ($shared['creator_id'] !== null) {
            LoggingMiddleware::logExit(409);
            Response::error('Partie créée par pseudonyme : pas de lien d\'invitation', ['code' => 'NOT_LINK_GAME'], 409);
            return;
        }

        $invite = $this->newInvite((int) $shared['id']);
        LoggingMiddleware::logExit(200);
        Response::success('Invitation renouvelée', $invite);
    }

    /** Génère le code (128 bits) ; il n'est renvoyé qu'une fois, seul son hachage est stocké. */
    private function newInvite(int $sharedId): array
    {
        $code  = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        $hours = \PUZZLE_SHARED_INVITE_HOURS;
        (new SharedPuzzle())->setInvite($sharedId, $code, $hours);
        return ['invite_code' => $code, 'invite_expires_at' => date('c', time() + $hours * 3600)];
    }

    private function joinError(string $code): void
    {
        [$http, $message] = match ($code) {
            'GAME_FULL'      => [409, 'La partie est complète'],
            'NAME_TAKEN'     => [409, 'Ce nom est déjà pris dans cette partie'],
            'TOO_MANY_GAMES' => [409, 'Trop de parties en cours : quittez-en une d\'abord'],
            default          => [404, 'Invitation invalide ou expirée'],
        };
        LoggingMiddleware::logExit($http);
        Response::error($message, ['code' => $code], $http);
    }

    /** Nom affiché dans la partie : 1 à 30 lettres, chiffres, espaces ou _ . - ' */
    private function requireDisplayName(array $input): ?string
    {
        $name = is_string($input['display_name'] ?? null)
            ? trim(preg_replace('/\s+/u', ' ', $input['display_name']) ?? '')
            : '';
        if (!preg_match('/^[\p{L}\p{M}\p{N} _.\-\'’]{1,30}$/u', $name)) {
            LoggingMiddleware::logExit(422);
            Response::error('display_name requis : 1 à 30 lettres, chiffres, espaces ou _ . - \'', ['field' => 'display_name'], 422);
            return null;
        }
        return $name;
    }

    /** Réglages d'une partie par lien, ou null + réponse 422. */
    private function readSettings(array $input, int $pieceCount): ?array
    {
        $rows     = filter_var($input['rows'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $cols     = filter_var($input['cols'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $type     = $input['piece_type'] ?? 'jigsaw';
        $rotation = filter_var($input['rotation_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        [$field, $message] = match (true) {
            $rows === false || $cols === false || $rows * $cols !== $pieceCount
                => ['rows', 'rows et cols requis, avec rows × cols = piece_count'],
            !in_array($type, ['jigsaw', 'square'], true) => ['piece_type', 'piece_type : jigsaw ou square'],
            $rotation === null                           => ['rotation_enabled', 'rotation_enabled : booléen'],
            default                                      => [null, null],
        };
        if ($field !== null) {
            LoggingMiddleware::logExit(422);
            Response::error($message, ['field' => $field], 422);
            return null;
        }
        return ['rows' => $rows, 'cols' => $cols, 'piece_type' => $type, 'rotation_enabled' => $rotation];
    }

    /** Numéros de pièces valides et distincts, ou null. */
    private function readPieceIds(mixed $ids, array $shared): ?array
    {
        if (!is_array($ids) || !$ids) {
            return null;
        }
        $max   = (int) $shared['piece_count'] - 1;
        $valid = array_map(
            fn($id) => filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]),
            array_values($ids)
        );
        return in_array(false, $valid, true) || count(array_unique($valid)) !== count($valid) ? null : $valid;
    }

    /** Pièces à poser, normalisées pour dropPieces(), ou null si l'une est invalide. */
    private function readDrops(mixed $pieces, array $shared): ?array
    {
        if (!is_array($pieces) || !$pieces || array_filter($pieces, fn($p) => !is_array($p))) {
            return null;
        }
        $pieces = array_values($pieces);
        $ids    = $this->readPieceIds(array_map(fn($p) => $p['piece_id'] ?? null, $pieces), $shared);
        if ($ids === null) {
            return null;
        }
        $number = fn($v) => is_numeric($v) && abs((float) $v) <= 1e6 ? (float) $v : null;
        $drops  = [];
        foreach ($pieces as $i => $p) {
            $drop = [
                'piece_id' => $ids[$i],
                'x'        => $number($p['x'] ?? null),
                'y'        => $number($p['y'] ?? null),
                'rotation' => isset($p['rotation']) ? (int) $p['rotation'] : null,
                'to_tray'  => (bool) ($p['to_tray'] ?? false),
                'locked'   => (bool) ($p['locked'] ?? false),
            ];
            if (!$drop['to_tray'] && ($drop['x'] === null || $drop['y'] === null)) {
                return null;
            }
            // Les parties par pseudonyme ne contrôlaient pas la rotation : inchangé
            if ($shared['grid_rows'] !== null && $drop['rotation'] !== null && ($drop['rotation'] < 0 || $drop['rotation'] > 3)) {
                return null;
            }
            $drops[] = $drop;
        }
        return $drops;
    }

    private function playerUserId(array $shared): ?int
    {
        return $shared['player_user_id'] !== null ? (int) $shared['player_user_id'] : null;
    }

    private function checkPieceCount(int $pieceCount): bool
    {
        if ($pieceCount <= \PUZZLE_SHARED_MAX_PIECES) {
            return true;
        }
        LoggingMiddleware::logExit(422);
        Response::error('Trop de pièces (max ' . \PUZZLE_SHARED_MAX_PIECES . ')', ['field' => 'piece_count'], 422);
        return false;
    }

    private function players(array $shared, array $device): array
    {
        $id = (int) $shared['id'];
        return (new SharedPlayer())->byGames([$id], $device, $device['app_id'] ?? 'puzzle', $this->pollActiveWindow)[$id] ?? [];
    }

    /** Un appareil anonyme est accepté ; un appareil lié à un compte suspendu est refusé. */
    private function requireUsableDevice(array $device): bool
    {
        if (empty($device['user_id']) || AccessService::isUsableAccount((int) $device['user_id'])) {
            return true;
        }
        LoggingMiddleware::logExit(403);
        Response::error('Compte suspendu', ['code' => 'ACCOUNT_SUSPENDED'], 403);
        return false;
    }

    /** Invitation par pseudonyme : exige un appareil lié à un compte. Retourne user_id ou null + réponse 401. */
    private function requireAuthenticatedUser(array $device): ?int
    {
        if (empty($device['user_id'])) {
            LoggingMiddleware::logExit(401);
            Response::error('Authentification requise pour inviter par pseudonyme', ['code' => 'AUTH_REQUIRED'], 401);
            return null;
        }
        return (int) $device['user_id'];
    }

    /** Résout le partagé ou envoie une réponse d'erreur et retourne null. */
    private function resolveShared(string $sharedUid, array $device): ?array
    {
        $players = new SharedPlayer();
        $shared  = $players->findGame($sharedUid, $device);
        if (!$shared) {
            LoggingMiddleware::logExit(404);
            Response::error('Casse-tête partagé introuvable ou archivé', ['code' => 'SHARED_NOT_FOUND'], 404);
            return null;
        }
        $players->touch((int) $shared['player_id']);
        return $shared;
    }

    /** Retourne l'ID interne d'une image par son UID. */
    private function getImageIdByUid(string $uid): int
    {
        return (new PuzzleImage())->getIdByUid($uid) ?? 0;
    }

    /** Retourne l'UID d'une image par son ID interne. */
    private function getImageUidById(int $id): string
    {
        return (new PuzzleImage())->getUidById($id) ?? '';
    }

    /** Retourne le dernier event_id d'un partagé. */
    private function getLastEventId(int $sharedId): int
    {
        return (new SharedPuzzle())->getLastEventId($sharedId);
    }
}
