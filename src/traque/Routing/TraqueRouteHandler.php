<?php

namespace Traque\Routing;

use AuthGroups\Routing\BaseRouteHandler;
use AuthGroups\Services\LogService;
use AuthGroups\Utils\MinimumAge;
use AuthGroups\Utils\Response;
use Traque\Models\Monster;
use Traque\Models\CombatSession;
use Traque\Models\Player;
use Traque\Services\CombatService;
use Traque\Services\AchievementService;
use Traque\Services\AdminService;
use Traque\Services\GmService;
use Traque\Services\OverpassService;
use Traque\Helpers\TraqueAuth;

/**
 * TraqueRouteHandler — toutes les routes /traque/*
 *
 * Authentification JWT obligatoire sur toutes les routes.
 *
 * Segments :
 *   [0] traque
 *   [1] monsters | combat | players | leaderboard | roles | gm | admin
 *   [2] nearby | {id} | start | attack | flee | me | create | ''
 *   [3] respawn | journal | achievements | levelup | settings | push-token | bestiary
 */
class TraqueRouteHandler extends BaseRouteHandler
{
    protected bool $requiresAuth = true;

    protected function getSupportedControllers(): array
    {
        return ['traque'];
    }

    protected function handleRoute(array $request): void
    {
        $method   = $request['method'];
        $segments = $request['segments'];
        $user     = $request['user'];

        $s1 = $segments[1] ?? '';
        $s2 = $segments[2] ?? '';
        $s3 = $segments[3] ?? '';

        match (true) {

            // ---------------------------------------------------------------
            // MONSTERS
            // ---------------------------------------------------------------

            // GET /traque/monsters/nearby
            ($s1 === 'monsters' && $s2 === 'nearby' && $method === 'GET') =>
                $this->monstersNearby($user),

            // POST /traque/monsters/{id}/respawn
            ($s1 === 'monsters' && $s3 === 'respawn' && $method === 'POST') =>
                $this->monsterRespawn((int) $s2, $user),

            // ---------------------------------------------------------------
            // COMBAT
            // ---------------------------------------------------------------

            // POST /traque/combat/start
            ($s1 === 'combat' && $s2 === 'start' && $method === 'POST') =>
                $this->combatStart($user),

            // POST /traque/combat/attack
            ($s1 === 'combat' && $s2 === 'attack' && $method === 'POST') =>
                $this->combatAttack($user),

            // POST /traque/combat/flee
            ($s1 === 'combat' && $s2 === 'flee' && $method === 'POST') =>
                $this->combatFlee($user),

            // ---------------------------------------------------------------
            // PLAYERS — journal & achievements (me sub-resources)
            // ---------------------------------------------------------------

            // GET /traque/players/me/journal
            ($s1 === 'players' && $s2 === 'me' && $s3 === 'journal' && $method === 'GET') =>
                $this->playerJournal($user),

            // GET /traque/players/me/achievements
            ($s1 === 'players' && $s2 === 'me' && $s3 === 'achievements' && $method === 'GET') =>
                $this->playerAchievements($user),

            // POST /traque/players/me/rest
            ($s1 === 'players' && $s2 === 'me' && $s3 === 'rest' && $method === 'POST') =>
                $this->playerRest($user),

            // POST /traque/players/me/levelup
            ($s1 === 'players' && $s2 === 'me' && $s3 === 'levelup' && $method === 'POST') =>
                $this->playerLevelUp($user),

            // PUT /traque/players/me/settings
            ($s1 === 'players' && $s2 === 'me' && $s3 === 'settings' && $method === 'PUT') =>
                $this->playerSettings($user),

            // POST /traque/players/me/push-token
            ($s1 === 'players' && $s2 === 'me' && $s3 === 'push-token' && $method === 'POST') =>
                $this->playerPushToken($user),

            // GET /traque/players/me/bestiary
            ($s1 === 'players' && $s2 === 'me' && $s3 === 'bestiary' && $method === 'GET') =>
                $this->playerBestiary($user),

            // GET /traque/players/check-name
            ($s1 === 'players' && $s2 === 'check-name' && $method === 'GET') =>
                $this->playerCheckName($user),

            // POST /traque/players/create
            ($s1 === 'players' && $s2 === 'create' && $method === 'POST') =>
                $this->playerCreate($user),

            // GET /traque/players/me
            ($s1 === 'players' && $s2 === 'me' && $s3 === '' && $method === 'GET') =>
                $this->playerMe($user),

            // ---------------------------------------------------------------
            // ADMIN — rôles de jeu (traque_admin requis)
            // ---------------------------------------------------------------

            // POST /traque/admin/roles/grant
            ($s1 === 'admin' && $s2 === 'roles' && $s3 === 'grant' && $method === 'POST') =>
                $this->rolesGrant($user),

            // DELETE /traque/admin/roles/revoke
            ($s1 === 'admin' && $s2 === 'roles' && $s3 === 'revoke' && $method === 'DELETE') =>
                $this->rolesRevoke($user),

            // GET /traque/admin/roles/log
            ($s1 === 'admin' && $s2 === 'roles' && $s3 === 'log' && $method === 'GET') =>
                $this->rolesLog($user),

            // /traque/admin/players[/{user_id}]
            ($s1 === 'admin' && $s2 === 'players' && !isset($segments[4])) =>
                $this->adminPlayers($user, $method, $s3),

            // /traque/admin/monsters[/{id}]
            ($s1 === 'admin' && $s2 === 'monsters' && !isset($segments[4])) =>
                $this->adminMonsters($user, $method, $s3),

            // GET /traque/admin/gm/list
            ($s1 === 'admin' && $s2 === 'gm' && $s3 === 'list' && !isset($segments[4]) && $method === 'GET') =>
                $this->adminGmList($user),

            // PUT /traque/admin/gm/{user_id}/status
            ($s1 === 'admin' && $s2 === 'gm' && ($segments[4] ?? '') === 'status' && $method === 'PUT') =>
                $this->adminGmStatus($user, $s3),

            // ---------------------------------------------------------------
            // MAÎTRE DE JEU (gm requis)
            // ---------------------------------------------------------------

            // GET /traque/gm/me
            ($s1 === 'gm' && $s2 === 'me' && $s3 === '' && $method === 'GET') =>
                $this->gmMe($user),

            // PUT /traque/gm/sector
            ($s1 === 'gm' && $s2 === 'sector' && $s3 === '' && $method === 'PUT') =>
                $this->gmSector($user),

            // GET /traque/roles/me
            ($s1 === 'roles' && $s2 === 'me' && $s3 === '' && $method === 'GET') =>
                Response::success('my_roles', ['roles' => TraqueAuth::userRoles((int) $user['user_id'])]),

            // ---------------------------------------------------------------
            // LEADERBOARD
            // ---------------------------------------------------------------

            // GET /traque/leaderboard
            ($s1 === 'leaderboard' && $method === 'GET') =>
                $this->leaderboard($user),

            default => Response::error('Route traque non trouvée', null, 404)
        };
    }

    // =========================================================================
    // ADMIN — rôles de jeu
    // =========================================================================

    /** POST /traque/admin/roles/grant — { user_id, role } */
    private function rolesGrant(array $user): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }

        $input  = Response::getRequestParams();
        $userId = isset($input['user_id']) ? (int) $input['user_id'] : 0;
        $role   = (string) ($input['role'] ?? '');

        if ($userId <= 0) {
            Response::error('user_id requis', null, 422);
            return;
        }
        if (!TraqueAuth::isValidRole($role)) {
            Response::error('Rôle inconnu : ' . $role, null, 422);
            return;
        }

        $result = TraqueAuth::grant($userId, $role, (int) $user['user_id']);

        if ($result['status'] === 'already_active') {
            Response::error('Rôle déjà actif pour cet utilisateur', null, 409);
            return;
        }

        Response::success('role_granted', $result['row'], 201);
    }

    /** DELETE /traque/admin/roles/revoke — { user_id, role } */
    private function rolesRevoke(array $user): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }

        $input  = Response::getRequestParams();
        $userId = isset($input['user_id']) ? (int) $input['user_id'] : 0;
        $role   = (string) ($input['role'] ?? '');

        if ($userId <= 0 || !TraqueAuth::isValidRole($role)) {
            Response::error('user_id et role valides requis', null, 422);
            return;
        }

        $row = TraqueAuth::revoke($userId, $role);

        if ($row === null) {
            Response::error('Rôle non trouvé ou déjà révoqué', null, 404);
            return;
        }

        Response::success('role_revoked', ['revoked_at' => $row['revoked_at']]);
    }

    /** GET /traque/admin/roles/log */
    private function rolesLog(array $user): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }

        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 200;

        Response::success('roles_log', TraqueAuth::log($limit));
    }

    // =========================================================================
    // ADMIN — joueurs et monstres
    // =========================================================================

    /** GET /traque/admin/players — GET|PATCH /traque/admin/players/{user_id} */
    private function adminPlayers(array $user, string $method, string $id): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }
        $service = new AdminService();

        if ($id === '' && $method === 'GET') {
            Response::success('admin_players', $service->listPlayers(...$this->listParams()));
            return;
        }

        $player = ctype_digit($id) ? $service->findPlayer((int) $id) : null;
        if (!$player || !in_array($method, ['GET', 'PATCH'], true)) {
            Response::error('Joueur ou route introuvable', null, 404);
            return;
        }

        if ($method === 'PATCH') {
            $input = Response::getRequestParams();
            $error = $service->updatePlayer($player, $input);
            if ($error) {
                Response::error($error['message'], ['error' => $error['error']], 422);
                return;
            }
            LogService::info('Traque : personnage corrigé', [
                'by' => (int) $user['user_id'], 'player_id' => (int) $id, 'fields' => array_keys($input),
            ]);
            $player = $service->findPlayer((int) $id);
        }

        Response::success('admin_player', $service->playerExtras($player) + $this->formatPlayer($player, $player['email']));
    }

    /** GET|POST /traque/admin/monsters — GET|PUT|DELETE /traque/admin/monsters/{id} */
    private function adminMonsters(array $user, string $method, string $id): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }
        $service = new AdminService();
        $model   = new Monster();

        if ($id === '' && $method === 'GET') {
            Response::success('admin_monsters', $service->listMonsters(...$this->listParams()));
            return;
        }

        $creating = $id === '' && $method === 'POST';
        $monster  = ctype_digit($id) ? $model->findById((int) $id) : null;
        if (!$creating && (!$monster || !in_array($method, ['GET', 'PUT', 'DELETE'], true))) {
            Response::error('Monstre ou route introuvable', null, 404);
            return;
        }

        if ($method === 'DELETE') {
            if (!$service->deleteMonster((int) $id)) {
                Response::error('Monstre lié à un combat ou à un bestiaire : le retirer avec is_alive=false', ['error' => 'monster_in_use'], 409);
                return;
            }
            LogService::info('Traque : monstre supprimé', ['by' => (int) $user['user_id'], 'monster_id' => (int) $id]);
            Response::success('monster_deleted', ['id' => (int) $id]);
            return;
        }

        if ($method !== 'GET') {
            $valid = $service->validateMonster(Response::getRequestParams(), $monster);
            if (isset($valid['error'])) {
                Response::error($valid['error']['message'], ['error' => $valid['error']['error']], 422);
                return;
            }
            if ($creating && !isset($valid['fields']['biome'])) {
                $biome = OverpassService::detect((float) $valid['fields']['lat'], (float) $valid['fields']['lng']);
                if ($biome === null) {
                    Response::error('Biome indétectable pour le moment : réessayer ou fournir biome', ['error' => 'biome_detection_failed'], 503);
                    return;
                }
                $valid['fields']['biome'] = $biome;
            }
            if ($creating) {
                $id = $service->createMonster($valid['fields']);
            } else {
                $service->updateMonster($monster, $valid['fields']);
            }
            LogService::info('Traque : monstre ' . ($creating ? 'créé' : 'modifié'), [
                'by' => (int) $user['user_id'], 'monster_id' => (int) $id, 'fields' => array_keys($valid['fields']),
            ]);
            $monster = $model->findById((int) $id);
        }

        Response::success('admin_monster', AdminService::formatMonster($monster), $creating ? 201 : 200);
    }

    /** GET /traque/admin/gm/list */
    private function adminGmList(array $user): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }
        Response::success('admin_gms', (new AdminService())->listGms(...$this->listParams()));
    }

    /** PUT /traque/admin/gm/{user_id}/status — { status: active | suspended } */
    private function adminGmStatus(array $user, string $id): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }
        if (!ctype_digit($id) || !TraqueAuth::hasRole((int) $id, 'gm')) {
            Response::error('Maître de Jeu introuvable', null, 404);
            return;
        }
        $status = Response::getRequestParams()['status'] ?? null;
        if (!in_array($status, GmService::STATUSES, true)) {
            Response::error('status : active ou suspended', ['error' => 'invalid_field'], 422);
            return;
        }

        $service = new GmService();
        $service->setStatus((int) $id, $status);
        LogService::info('Traque : statut MJ modifié', ['by' => (int) $user['user_id'], 'gm' => (int) $id, 'status' => $status]);
        Response::success('gm_status', $service->profile((int) $id));
    }

    // =========================================================================
    // MAÎTRE DE JEU
    // =========================================================================

    /** GET /traque/gm/me — lisible même suspendu */
    private function gmMe(array $user): void
    {
        $userId = (int) $user['user_id'];
        if (TraqueAuth::requireRole($userId, 'gm')) {
            Response::success('gm_profile', (new GmService())->profile($userId));
        }
    }

    /** PUT /traque/gm/sector */
    private function gmSector(array $user): void
    {
        $userId = (int) $user['user_id'];
        if (!TraqueAuth::requireRole($userId, 'gm')) {
            return;
        }
        $service = new GmService();
        if ($service->profile($userId)['status'] === 'suspended') {
            Response::error('Maître de Jeu suspendu', ['error' => 'gm_suspended'], 403);
            return;
        }
        $error = $service->updateSector($userId, Response::getRequestParams());
        if ($error !== null) {
            Response::error($error, ['error' => 'invalid_field'], 422);
            return;
        }
        Response::success('gm_profile', $service->profile($userId));
    }

    /** @return array{0: string, 1: int, 2: int} q, page, per_page (50 par défaut, 100 au plus) */
    private function listParams(): array
    {
        return [
            is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
            min(1000000, max(1, (int) ($_GET['page'] ?? 1))),
            min(100, max(1, (int) ($_GET['per_page'] ?? 50))),
        ];
    }

    // =========================================================================
    // MONSTERS
    // =========================================================================

    private function monstersNearby(array $user): void
    {
        $lat    = isset($_GET['lat'])    ? (float) $_GET['lat']    : null;
        $lng    = isset($_GET['lng'])    ? (float) $_GET['lng']    : null;
        $radius = isset($_GET['radius']) ? (int)   $_GET['radius'] : 500;

        if ($lat === null || $lng === null) {
            Response::error('Paramètres lat et lng requis', null, 400);
            return;
        }
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            Response::error('Coordonnées invalides', null, 400);
            return;
        }
        if ($radius < 1 || $radius > 2000) {
            Response::error('radius doit être entre 1 et 2000 mètres', null, 422);
            return;
        }

        // Niveau lu en base, jamais fourni par le client ; 1 sans personnage
        $player      = (new Player())->findById((int) $user['user_id']);
        $playerLevel = (int) ($player['level'] ?? 1);

        $hourUtc = (int) gmdate('G');

        $model    = new Monster();
        $model->reviveDue();
        $monsters = $model->findNearby($lat, $lng, $radius, $hourUtc);

        $result = [];
        foreach ($monsters as $m) {
            $scaled   = Monster::applyScaling($m, $playerLevel);
            $result[] = [
                'id'            => (int) $m['id'],
                'name'          => $m['name'],
                'asset_key'     => $m['asset_key'],
                'level'         => $scaled['level'],
                'lat'           => (float) $m['lat'],
                'lng'           => (float) $m['lng'],
                'hp_max'        => $scaled['hp_max'],
                'hp_current'    => $scaled['hp_current'],
                'ac'            => $scaled['ac'],
                'damage_dice'    => $m['damage_dice'],
                'xp_reward'      => $scaled['xp_reward'],
                'behavior_type'  => $m['behavior_type'],
                'biome'          => $m['biome'],
                'is_boss'        => (bool) $m['is_boss'],
                'special_attack' => $m['special_attack'] ?? 'none',
                'save_dc'        => (int) ($m['save_dc'] ?? 0),
                'save_stat'      => $m['save_stat'] ?? 'con',
            ];
        }

        Response::success('nearby_monsters', $result);
    }

    private function monsterRespawn(int $monsterId, array $user): void
    {
        if (!TraqueAuth::requireRole((int) $user['user_id'], 'traque_admin')) {
            return;
        }

        $model   = new Monster();
        $monster = $model->findById($monsterId);

        if (!$monster) {
            Response::error('Monstre introuvable', null, 404);
            return;
        }

        $model->markDead($monsterId);

        // Recalcule respawn_at depuis la DB
        $updated = $model->findById($monsterId);
        Response::success('monster_respawn', [
            'id'         => $monsterId,
            'is_alive'   => false,
            'respawn_at' => $updated['respawn_at'],
        ]);
    }

    // =========================================================================
    // COMBAT
    // =========================================================================

    private function combatStart(array $user): void
    {
        $input = Response::getRequestParams();
        $monsterId = isset($input['monster_id']) ? (int) $input['monster_id'] : 0;

        if (!$monsterId) {
            Response::error('monster_id requis', null, 400);
            return;
        }

        $service = new CombatService();
        $result  = $service->start((int) $user['user_id'], $monsterId);

        if (isset($result['error'])) {
            $extra = isset($result['session_id']) ? ['session_id' => $result['session_id']] : null;
            Response::error($result['error'], $extra, $result['code']);
            return;
        }

        Response::success('combat_started', $result, 201);
    }

    private function combatAttack(array $user): void
    {
        $input = Response::getRequestParams();

        $sessionId  = isset($input['session_id'])  ? (int) $input['session_id']  : 0;
        $attackRoll = isset($input['attack_roll'])  ? (int) $input['attack_roll'] : null;
        $damageRoll = isset($input['damage_roll'])  ? (int) $input['damage_roll'] : null;
        $statMod    = isset($input['stat_mod'])     ? (int) $input['stat_mod']    : 0;

        if (!$sessionId || $attackRoll === null || $damageRoll === null) {
            Response::error('session_id, attack_roll et damage_roll requis', null, 400);
            return;
        }
        if ($attackRoll < 1 || $attackRoll > 20) {
            Response::error('attack_roll doit être entre 1 et 20', null, 422);
            return;
        }
        if ($damageRoll < 0) {
            Response::error('damage_roll ne peut pas être négatif', null, 422);
            return;
        }

        $service = new CombatService();
        $result  = $service->attack((int) $user['user_id'], $sessionId, $attackRoll, $damageRoll, $statMod);

        if (isset($result['error'])) {
            Response::error($result['error'], null, $result['code']);
            return;
        }

        Response::success('combat_attack', $result);
    }

    private function combatFlee(array $user): void
    {
        $input = Response::getRequestParams();

        $sessionId = isset($input['session_id']) ? (int) $input['session_id'] : 0;
        $dexRoll   = isset($input['dex_roll'])   ? (int) $input['dex_roll']   : null;
        $statDex   = isset($input['stat_dex'])   ? (int) $input['stat_dex']   : 10;

        if (!$sessionId || $dexRoll === null) {
            Response::error('session_id et dex_roll requis', null, 400);
            return;
        }

        $service = new CombatService();
        $result  = $service->flee((int) $user['user_id'], $sessionId, $dexRoll, $statDex);

        if (isset($result['error'])) {
            Response::error($result['error'], null, $result['code']);
            return;
        }

        Response::success('combat_flee', $result);
    }

    // =========================================================================
    // PLAYERS
    // =========================================================================

    private function playerCreate(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $model    = new Player();

        $input = Response::getRequestParams();

        $characterName = trim($input['character_name'] ?? '');
        $class         = $input['class'] ?? '';
        $race          = $input['race']  ?? '';
        $gpsConsent    = $input['gps_consent'] ?? false;
        $dist          = $input['stat_distribution'] ?? [];

        if ($characterName === '') {
            Response::error('character_name requis', ['error' => 'character_name_required'], 422);
            return;
        }
        if (mb_strlen($characterName) > 50) {
            Response::error('character_name doit faire 50 caractères max', ['error' => 'character_name_required'], 422);
            return;
        }

        $validClasses = ['warrior','mage','ranger','cleric','rogue'];
        $validRaces   = ['human','elf','dwarf','half_orc'];

        if (!in_array($class, $validClasses, true)) {
            Response::error('Classe invalide', null, 422);
            return;
        }
        if (!in_array($race, $validRaces, true)) {
            Response::error('Race invalide', null, 422);
            return;
        }
        if (!$gpsConsent) {
            Response::error('Consentement GPS requis', ['error' => 'gps_consent_required'], 422);
            return;
        }

        // Validation distribution stats
        $statKeys = ['stat_for','stat_dex','stat_con','stat_int','stat_sag','stat_cha'];
        $delta    = 0;
        foreach ($statKeys as $k) {
            $v     = isset($dist[$k]) ? (int) $dist[$k] : 10;
            $delta += ($v - 10);
            if ($v < 10 || $v > 18) {
                Response::error("Stat $k hors bornes (10–18)", ['error' => 'invalid_stat_distribution'], 422);
                return;
            }
            $dist[$k] = $v;
        }
        if ($delta !== 6) {
            Response::error('La somme des bonus de stats doit être 6', ['error' => 'invalid_stat_distribution', 'expected_delta' => 6], 422);
            return;
        }

        if ($model->findById($playerId)) {
            Response::error('Personnage déjà existant', ['error' => 'character_exists'], 409);
            return;
        }

        if ($model->isCharacterNameTaken($characterName)) {
            Response::error('Nom de personnage déjà utilisé.', ['error' => 'character_name_taken'], 422);
            return;
        }

        if (!$this->checkMinimumAge($playerId, $input['birthdate'] ?? null)) {
            return;
        }

        // Bonus race
        if ($race === 'elf')      $dist['stat_dex'] += 1;
        if ($race === 'dwarf')    $dist['stat_con'] += 1;
        if ($race === 'half_orc') $dist['stat_for'] += 1;

        foreach (Player::CLASS_BONUSES[$class] as $stat => $bonus) {
            $dist[$stat] += $bonus;
        }

        $skillPoints = ($race === 'human') ? 1 : 0;
        $hpMax       = Player::rollInitialHp($class, $dist['stat_con']);

        $data = array_merge($dist, [
            'player_id'              => $playerId,
            'character_name'         => $characterName,
            'class'                  => $class,
            'race'                   => $race,
            'hp_max'                 => $hpMax,
            'skill_points_available' => $skillPoints,
            'gps_consent'            => true,
        ]);

        if (!$model->create($data)) {
            Response::error('Erreur lors de la création du personnage', null, 500);
            return;
        }

        $player = $model->findById($playerId);
        Response::success('player_created', $this->formatPlayer($player, null), 201);
    }

    /**
     * Âge minimum, quel que soit le mode d'inscription. La date du compte prime ;
     * si elle est inconnue, celle du corps est exigée puis enregistrée au compte.
     * Répond 422 et retourne false en cas de refus.
     */
    private function checkMinimumAge(int $userId, mixed $input): bool
    {
        $db   = \Database::getInstance()->getConnection();
        $stmt = $db->prepare('SELECT date_of_birth FROM users WHERE id = :id');
        $stmt->execute([':id' => $userId]);
        $stored = $stmt->fetchColumn() ?: null;

        if ($stored === null && $input === null) {
            Response::error('Date de naissance requise', ['error' => 'birthdate_required'], 422);
            return false;
        }
        $birthdate = MinimumAge::parse($stored ?? $input);
        if (!$birthdate) {
            Response::error('Date de naissance invalide (YYYY-MM-DD)', ['error' => 'invalid_birthdate'], 422);
            return false;
        }
        if (!MinimumAge::isReached($birthdate)) {
            Response::error('Vous devez avoir ' . MinimumAge::YEARS . ' ans ou plus.', ['error' => 'age_restriction'], 422);
            return false;
        }
        if ($stored === null) {
            $db->prepare('UPDATE users SET date_of_birth = :dob WHERE id = :id')
                ->execute([':dob' => $birthdate->format('Y-m-d'), ':id' => $userId]);
        }

        return true;
    }

    private function playerMe(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $model    = new Player();

        $model->applyPassiveRegen($playerId);

        $player = $model->findById($playerId);

        if (!$player) {
            Response::error('Personnage introuvable', null, 404);
            return;
        }

        $userStmt = \Database::getInstance()->getConnection()->prepare('SELECT email FROM users WHERE id = :id');
        $userStmt->execute([':id' => $playerId]);
        $userData = $userStmt->fetch(\PDO::FETCH_ASSOC);

        Response::success('player_profile', $this->formatPlayer($player, $userData['email'] ?? null));
    }

    private function playerRest(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $type     = $_GET['type'] ?? 'active';
        $model    = new Player();

        if (!$model->findById($playerId)) {
            Response::error('Personnage introuvable', null, 404);
            return;
        }

        $result = $model->rest($playerId, $type);

        if (isset($result['error'])) {
            if ($result['error'] === 'rest_cooldown') {
                Response::error(
                    "Repos en cooldown jusqu'à {$result['rest_available_at']}",
                    ['error' => 'rest_cooldown'],
                    409
                );
                return;
            }
            Response::error($result['error'], null, $result['code']);
            return;
        }

        Response::success('rest_applied', $this->formatPlayer($result['player'], null));
    }

    private function playerLevelUp(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $model    = new Player();

        if (!$model->findById($playerId)) {
            Response::error('Personnage introuvable', null, 404);
            return;
        }

        $result = $model->levelUp($playerId);

        if (isset($result['already_max'])) {
            Response::success('level_up', ['already_max' => true]);
            return;
        }

        // Check level achievements
        $achService      = new AchievementService();
        $newAchievements = $achService->checkAfterVictory($playerId, 0, $result['new_level']);
        $result['new_achievements'] = $newAchievements ?: null;

        // Rang de Maître de Jeu au niveau 15 — attribution unique, jamais retirée ici.
        // granted_by : TRAQUE_SYSTEM_USER_ID si configuré, sinon le joueur lui-même
        // (la contrainte FK exige un users.id existant).
        $result['gm_granted'] = false;
        if ((int) ($result['new_level'] ?? 0) === 15) {
            $systemUserId = (int) ($_ENV['TRAQUE_SYSTEM_USER_ID'] ?? 0);
            $grantedBy    = $systemUserId > 0 ? $systemUserId : $playerId;

            try {
                $result['gm_granted'] = TraqueAuth::grantIfAbsent($playerId, 'gm', $grantedBy);
            } catch (\Throwable $e) {
                // Une promotion ratée ne doit pas annuler la montée de niveau
                $result['gm_granted'] = false;
            }
        }

        Response::success('level_up', $result);
    }

    private function playerSettings(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $input    = Response::getRequestParams();
        $model    = new Player();

        $allowed = [];
        if (isset($input['location_visibility'])) {
            $valid = ['all','group','friends'];
            if (!in_array($input['location_visibility'], $valid, true)) {
                Response::error('location_visibility invalide', null, 422);
                return;
            }
            $allowed['location_visibility'] = $input['location_visibility'];
        }
        if (isset($input['pvp_enabled'])) {
            $allowed['pvp_enabled'] = $input['pvp_enabled'] ? 1 : 0;
        }

        if (empty($allowed)) {
            Response::error('Aucun champ modifiable fourni', null, 400);
            return;
        }

        $model->updateSettings($playerId, $allowed);
        $player = $model->findById($playerId);
        if (!$player) {
            Response::error('Personnage introuvable', null, 404);
            return;
        }
        Response::success('settings_updated', $this->formatPlayer($player, null));
    }

    private function playerPushToken(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $input    = Response::getRequestParams();
        $fcmToken = $input['fcm_token'] ?? '';
        $deviceId = $input['device_id'] ?? null;

        if (!$fcmToken) {
            Response::error('fcm_token requis', null, 400);
            return;
        }

        $model = new Player();
        $model->upsertPushToken($playerId, $fcmToken, $deviceId);
        Response::success('push_token_registered', ['registered' => true]);
    }

    private function playerJournal(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $model    = new CombatSession();
        $journal  = $model->getJournal($playerId, 50);
        Response::success('player_journal', $journal);
    }

    private function playerAchievements(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $service  = new AchievementService();
        Response::success('player_achievements', $service->getAllWithStatus($playerId));
    }

    private function playerBestiary(array $user): void
    {
        $playerId = (int) $user['user_id'];
        $model    = new Player();
        $entries  = $model->getBestiary($playerId);

        $result = array_map(fn($e) => [
            'monster_id'   => (int) $e['monster_id'],
            'name'         => $e['name'],
            'asset_key'    => $e['asset_key'],
            'lore'         => $e['lore'],
            'kills'        => (int) $e['kills'],
            'first_kill_at' => $e['first_kill_at'],
        ], $entries);

        Response::success('player_bestiary', $result);
    }

    // =========================================================================
    // LEADERBOARD
    // =========================================================================

    private function leaderboard(array $user): void
    {
        $type  = $_GET['type']  ?? 'global';
        $value = $_GET['value'] ?? null;
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;

        $validTypes = ['global','biome','class'];
        if (!in_array($type, $validTypes, true)) {
            Response::error('type invalide (global, biome, class)', null, 422);
            return;
        }

        $model  = new Player();
        $rows   = $model->getLeaderboard($type, $value, $limit);
        $result = array_map(fn($r) => [
            'rank'         => (int) $r['rank'],
            'player_id'    => (int) $r['player_id'],
            'display_name' => $r['display_name'],
            'level'        => (int) $r['level'],
            'xp'           => (int) $r['xp'],
            'class'        => $r['class'],
        ], $rows);

        Response::success('leaderboard', $result);
    }

    private function playerCheckName(array $user): void
    {
        $name = trim($_GET['name'] ?? '');
        if ($name === '') {
            Response::error('Paramètre name requis', null, 400);
            return;
        }
        $model = new Player();
        Response::success('check_name', ['available' => !$model->isCharacterNameTaken($name)]);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function formatPlayer(array $p, ?string $email): array
    {
        $level      = (int) $p['level'];
        $xp         = (int) $p['xp'];
        $xpNext     = Player::xpNextLevel($level);

        $restAt = !empty($p['rest_available_at'])
            ? gmdate('Y-m-d\TH:i:s\Z', Player::timestamp($p['rest_available_at']))
            : null;

        return [
            'player_id'               => (int) $p['player_id'],
            'character_name'          => $p['character_name'],
            'email'                   => $email,
            'class'                   => $p['class'],
            'race'                    => $p['race'],
            'level'                   => $level,
            'xp'                      => $xp,
            'xp_next_level'           => $xpNext,
            'hp_current'              => (int) $p['hp_current'],
            'hp_max'                  => (int) $p['hp_max'],
            'stat_for'                => (int) $p['stat_for'],
            'stat_dex'                => (int) $p['stat_dex'],
            'stat_con'                => (int) $p['stat_con'],
            'stat_int'                => (int) $p['stat_int'],
            'stat_sag'                => (int) $p['stat_sag'],
            'stat_cha'                => (int) $p['stat_cha'],
            'skill_points_available'  => (int) $p['skill_points_available'],
            'gems'                    => (int) $p['gems'],
            'location_visibility'     => $p['location_visibility'],
            'pvp_enabled'             => (bool) $p['pvp_enabled'],
            'rest_available_at'       => $restAt,
        ];
    }
}
