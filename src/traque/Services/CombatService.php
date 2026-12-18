<?php

namespace Traque\Services;

use Traque\Models\Monster;
use Traque\Models\CombatSession;
use Traque\Models\Player;

class CombatService
{
    /** Poison posé par une attaque spéciale quand le jet de sauvegarde échoue */
    private const POISON_DAMAGE = 2;
    private const POISON_TURNS  = 3;

    private Monster       $monsterModel;
    private CombatSession $sessionModel;
    private Player        $playerModel;
    private AchievementService $achievementService;

    public function __construct()
    {
        $this->monsterModel       = new Monster();
        $this->sessionModel       = new CombatSession();
        $this->playerModel        = new Player();
        $this->achievementService = new AchievementService();
    }

    // -------------------------------------------------------------------------
    // start
    // -------------------------------------------------------------------------

    public function start(int $playerId, int $monsterId): array
    {
        $this->monsterModel->reviveDue();
        $this->sessionModel->expireStale($playerId);

        $monster = $this->monsterModel->findById($monsterId);
        if (!$monster) {
            return ['error' => 'not_found', 'code' => 404];
        }
        if (!$monster['is_alive']) {
            return ['error' => 'monster_dead', 'code' => 409];
        }

        $active = $this->sessionModel->findActiveByPlayer($playerId);
        if ($active) {
            return ['error' => 'session_already_active', 'code' => 409, 'session_id' => (int) $active['id']];
        }

        $player = $this->playerModel->findById($playerId);
        if (!$player) {
            return ['error' => 'player_not_found', 'code' => 404];
        }

        $scaled     = Monster::applyScaling($monster, (int) $player['level']);
        $sessionId  = $this->sessionModel->create(
            $playerId, $monsterId,
            (int) $player['hp_current'],
            (int) $scaled['hp_max'],
            (int) $scaled['level']
        );

        return [
            'session_id' => $sessionId,
            'monster'    => [
                'id'          => (int) $monster['id'],
                'name'        => $monster['name'],
                'level'       => $scaled['level'],
                'hp_current'  => $scaled['hp_current'],
                'hp_max'      => $scaled['hp_max'],
                'ac'          => $scaled['ac'],
                'damage_dice' => $monster['damage_dice'],
            ],
            'player' => [
                'hp_current' => (int) $player['hp_current'],
                'hp_max'     => (int) $player['hp_max'],
                'ac'         => $this->playerAc($player),
                'stat_for'   => (int) $player['stat_for'],
                'stat_dex'   => (int) $player['stat_dex'],
                'stat_con'   => (int) $player['stat_con'],
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // attack
    // -------------------------------------------------------------------------

    public function attack(int $playerId, int $sessionId, int $attackRoll, int $damageRoll, int $statMod): array
    {
        $session = $this->sessionModel->findById($sessionId);
        if (!$session || (int) $session['player_id'] !== $playerId) {
            return ['error' => 'session_not_found', 'code' => 404];
        }
        if ($session['status'] !== 'active') {
            return ['error' => 'session_ended', 'code' => 409];
        }

        $monster = $this->monsterModel->findById((int) $session['monster_id']);
        $player  = $this->playerModel->findById($playerId);

        $turn          = (int) $session['turn'];
        $monsterLevel  = (int) $session['monster_level'];
        $log           = [];
        $monsterHp     = (int) ($session['monster_hp_current'] ?? $session['monster_hp_start']);

        // --- Poison, avant le jet du joueur ---
        $poisons      = json_decode($session['poisons'] ?? '[]', true) ?: [];
        $poisonDamage = count($poisons) * self::POISON_DAMAGE;
        if ($poisons) {
            $poisons = array_values(array_filter(array_map(fn($left) => $left - 1, $poisons)));
            $player['hp_current'] = max(0, (int) $player['hp_current'] - $poisonDamage);
            $this->sessionModel->updateState($sessionId, $monsterHp, $poisons);
            $log[] = $this->log($sessionId, $turn, 'monster', 'damage', null, null, $poisonDamage, "Le poison vous inflige {$poisonDamage} dégâts.");

            if ($player['hp_current'] === 0) {
                $restoredHp = $this->defeat($player, $session, $monster);
                $log[] = $this->log($sessionId, $turn, 'monster', 'defeat', null, null, null, 'Vous succombez au poison !');

                return [
                    'hit'                => false,
                    'damage_dealt'       => 0,
                    'monster_hp_current' => $monsterHp,
                    'monster_dead'       => false,
                    'counter_attack'     => null,
                    'saving_throw'       => null,
                    'poison'             => ['damage' => $poisonDamage, 'turns_left' => 0],
                    'player_hp_current'  => $restoredHp,
                    'player_dead'        => true,
                    'log'                => $log,
                    'xp_earned'          => 0,
                    'new_achievements'   => null,
                    'new_level'          => null,
                ];
            }
            $this->playerModel->updateHp($playerId, $player['hp_current']);
        }

        // --- Player attacks monster ---
        $monsterAc  = $this->scaledAc($monster, $monsterLevel);
        $totalAttack = $attackRoll + $statMod;
        $hit         = ($totalAttack >= $monsterAc);
        $damageDealt = $hit ? max(0, $damageRoll) : 0;

        $monsterHpCurrent = max(0, $monsterHp - $damageDealt);

        $log[] = $this->log($sessionId, $turn, 'player', $hit ? 'attack' : 'miss', $attackRoll, $statMod, $damageDealt, $hit
            ? "Vous touchez {$monster['name']} pour {$damageDealt} dégâts."
            : "Vous ratez {$monster['name']}.");

        $monsterDead      = ($monsterHpCurrent <= 0);
        $counterAttack    = null;
        $savingThrow      = null;
        $playerDead       = false;
        $playerHpCurrent  = (int) $player['hp_current'];
        $xpEarned         = 0;
        $newAchievements  = [];
        $newLevel         = null;

        if ($monsterDead) {
            $this->monsterModel->markDead((int) $monster['id']);
            $this->sessionModel->updateStatus($sessionId, 'victory');

            // XP
            $xpEarned = $this->scaledXp($monster, $monsterLevel);
            $updatedPlayer = $this->playerModel->addXp($playerId, $xpEarned);

            // Journal + bestiaire
            $this->sessionModel->addJournalEntry(
                $playerId, $sessionId, (int) $monster['id'],
                $monster['name'], $monsterLevel, 'victory', $xpEarned
            );
            $this->playerModel->upsertBestiary($playerId, (int) $monster['id']);

            // Régén passive — marquer fin de combat
            $this->playerModel->updateLastCombatAt($playerId);

            // Achievements
            $newAchievements = $this->achievementService->checkAfterVictory($playerId, (int) $monster['id'], (int) $updatedPlayer['level']);

            // Level-up auto
            $lvResult = $this->playerModel->levelUp($playerId);
            if (isset($lvResult['new_level'])) {
                $newLevel = $lvResult['new_level'];
                $playerHpCurrent += $lvResult['hp_gained'];
                $newAchievements = array_merge(
                    $newAchievements,
                    $this->achievementService->checkAfterVictory($playerId, (int) $monster['id'], $newLevel)
                );
            }

            $this->sessionModel->addLog($sessionId, $turn, 'monster', 'victory', null, null, null, "{$monster['name']} est vaincu !");
        } else {
            $result          = $this->monsterAttack($player, $session, $monster, $log);
            $counterAttack   = $result['counter_attack'];
            $savingThrow     = $result['saving_throw'];
            $playerDead      = $result['player_dead'];
            $playerHpCurrent = $counterAttack['player_hp_current'];
            if ($result['poisoned']) {
                $poisons[] = self::POISON_TURNS;
            }
        }

        if ($monsterDead || $playerDead) {
            $poisons = [];
        }
        $this->sessionModel->updateState($sessionId, $monsterHpCurrent, $poisons);
        $this->sessionModel->incrementTurn($sessionId);

        return [
            'hit'               => $hit,
            'damage_dealt'      => $damageDealt,
            'monster_hp_current' => $monsterHpCurrent,
            'monster_dead'      => $monsterDead,
            'counter_attack'    => $counterAttack,
            'saving_throw'      => $savingThrow,
            'poison'            => $this->poisonState($poisonDamage, $poisons),
            'player_hp_current' => $playerHpCurrent,
            'player_dead'       => $playerDead,
            'log'               => $log,
            'xp_earned'         => $xpEarned,
            'new_achievements'  => $newAchievements ?: null,
            'new_level'         => $newLevel,
        ];
    }

    // -------------------------------------------------------------------------
    // flee
    // -------------------------------------------------------------------------

    public function flee(int $playerId, int $sessionId, int $dexRoll, int $statDex): array
    {
        $session = $this->sessionModel->findById($sessionId);
        if (!$session || (int) $session['player_id'] !== $playerId) {
            return ['error' => 'session_not_found', 'code' => 404];
        }
        if ($session['status'] !== 'active') {
            return ['error' => 'session_ended', 'code' => 409];
        }

        $monster  = $this->monsterModel->findById((int) $session['monster_id']);
        $player   = $this->playerModel->findById($playerId);
        $turn     = (int) $session['turn'];
        $dexMod   = (int) floor(($statDex - 10) / 2);
        $fleeScore = $dexRoll + $dexMod;
        $fleeSeuil = 10;
        $fled      = ($fleeScore >= $fleeSeuil);

        if ($fled) {
            $this->sessionModel->updateStatus($sessionId, 'fled');
            $this->sessionModel->addJournalEntry(
                $playerId, $sessionId, (int) $monster['id'],
                $monster['name'], (int) $session['monster_level'], 'fled', 0
            );
            $this->sessionModel->addLog($sessionId, $turn, 'player', 'flee', $dexRoll, $dexMod, null, 'Vous prenez la fuite avec succès.');
            $this->playerModel->updateLastCombatAt($playerId);
            return ['fled' => true, 'session_status' => 'fled', 'log' => 'Vous prenez la fuite avec succès.'];
        }

        // Fuite échouée — monstre contre-attaque. Le poison en cours n'agit pas, mais un nouveau peut s'ajouter.
        $this->log($sessionId, $turn, 'player', 'flee', $dexRoll, $dexMod, null, 'La fuite échoue.');
        $entries = [];
        $result  = $this->monsterAttack($player, $session, $monster, $entries);
        $poisons = json_decode($session['poisons'] ?? '[]', true) ?: [];
        if ($result['poisoned']) {
            $poisons[] = self::POISON_TURNS;
        }
        $this->sessionModel->updateState(
            $sessionId,
            (int) ($session['monster_hp_current'] ?? $session['monster_hp_start']),
            $poisons
        );
        $this->sessionModel->incrementTurn($sessionId);

        return [
            'fled'              => false,
            'session_status'    => $result['player_dead'] ? 'defeat' : 'active',
            'counter_attack'    => $result['counter_attack'],
            'saving_throw'      => $result['saving_throw'],
            'poison'            => $this->poisonState(0, $result['player_dead'] ? [] : $poisons),
            'player_hp_current' => $result['counter_attack']['player_hp_current'],
            'player_dead'       => $result['player_dead'],
            'log'               => "La fuite échoue. {$monster['name']} vous attaque.",
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Riposte du monstre, commune à l'attaque et à la fuite ratée : dégâts, jet de
     * sauvegarde contre une attaque spéciale, défaite à 0 PV.
     *
     * @return array{counter_attack: array, saving_throw: ?array, poisoned: bool, player_dead: bool}
     */
    private function monsterAttack(array $player, array $session, array $monster, array &$log): array
    {
        $sessionId = (int) $session['id'];
        $turn      = (int) $session['turn'];
        $modifier  = intdiv((int) $session['monster_level'], 2);
        $roll      = random_int(1, 20);
        $hit       = $roll + $modifier >= $this->playerAc($player);
        $damage    = $hit ? $this->rollDice($monster['damage_dice']) : 0;
        $hp        = max(0, (int) $player['hp_current'] - $damage);

        $log[] = $this->log($sessionId, $turn, 'monster', $hit ? 'attack' : 'miss', $roll, $modifier, $damage, $hit
            ? "{$monster['name']} vous attaque pour {$damage} dégâts."
            : "{$monster['name']} vous rate.");

        $savingThrow = null;
        if ($hp === 0) {
            $hp   = $this->defeat($player, $session, $monster);
            $dead = true;
        } else {
            $dead = false;
            $this->playerModel->updateHp((int) $player['player_id'], $hp);
            if ($hit && $monster['special_attack'] !== 'none') {
                $savingThrow = $this->savingThrow($player, $monster);
                $log[] = $this->log($sessionId, $turn, 'player', 'save', $savingThrow['roll'], $savingThrow['modifier'], $savingThrow['total'], $savingThrow['success']
                    ? 'Jet de sauvegarde réussi.'
                    : 'Jet de sauvegarde raté : vous êtes empoisonné.');
            }
        }

        return [
            'counter_attack' => [
                'hit'               => $hit,
                'attack_roll'       => $roll,
                'damage_dealt'      => $damage,
                'player_hp_current' => $hp,
            ],
            'saving_throw' => $savingThrow,
            'poisoned'     => $savingThrow !== null && !$savingThrow['success'],
            'player_dead'  => $dead,
        ];
    }

    private function savingThrow(array $player, array $monster): array
    {
        $stat     = $monster['save_stat'] === 'sag' ? 'stat_sag' : 'stat_con';
        $roll     = random_int(1, 20);
        $modifier = (int) floor(((int) $player[$stat] - 10) / 2);
        $dc       = (int) $monster['save_dc'];

        return [
            'roll'     => $roll,
            'modifier' => $modifier,
            'total'    => $roll + $modifier,
            'dc'       => $dc,
            'success'  => $roll + $modifier >= $dc,
        ];
    }

    /** Clôt le combat sur une défaite et ranime le joueur à 30 % ; retourne ses PV. */
    private function defeat(array $player, array $session, array $monster): int
    {
        $playerId   = (int) $player['player_id'];
        $restoredHp = max(1, (int) round($player['hp_max'] * 0.30));
        $this->playerModel->updateHp($playerId, $restoredHp);
        $this->sessionModel->updateStatus((int) $session['id'], 'defeat');
        $this->sessionModel->addJournalEntry(
            $playerId, (int) $session['id'], (int) $monster['id'],
            $monster['name'], (int) $session['monster_level'], 'defeat', 0
        );

        return $restoredHp;
    }

    /** @param int[] $poisons tours restants de chaque poison actif */
    private function poisonState(int $damage, array $poisons): ?array
    {
        return $damage || $poisons ? ['damage' => $damage, 'turns_left' => $poisons ? max($poisons) : 0] : null;
    }

    /** Enregistre une ligne de journal de combat et la retourne au format de la réponse. */
    private function log(int $sessionId, int $turn, string $actor, string $action, ?int $roll, ?int $modifier, ?int $result, string $text): array
    {
        $this->sessionModel->addLog($sessionId, $turn, $actor, $action, $roll, $modifier, $result, $text);

        return ['actor' => $actor, 'action' => $action, 'roll' => $roll, 'result' => $result, 'text' => $text];
    }

    private function playerAc(array $player): int
    {
        $dexMod = (int) floor(((int) $player['stat_dex'] - 10) / 2);
        return 10 + $dexMod;
    }

    private function scaledAc(array $monster, int $levelEff): int
    {
        return (int) $monster['ac'] + (int) floor(($levelEff - (int) $monster['level_base']) / 5);
    }

    private function scaledXp(array $monster, int $levelEff): int
    {
        $ratio = (int) $monster['level_base'] > 0
            ? $levelEff / (int) $monster['level_base']
            : 1;
        return max(1, (int) round((int) $monster['xp_reward'] * $ratio));
    }

    /**
     * Évalue une expression de dés : "2d6+2", "1d8", "1d6", "3d8+4", etc.
     */
    private function rollDice(string $expr): int
    {
        if (!preg_match('/^(\d+)d(\d+)([+-]\d+)?$/D', strtolower(trim($expr)), $m)) {
            return 1;
        }
        $total = (int) ($m[3] ?? 0);
        for ($i = 0; $i < (int) $m[1]; $i++) {
            $total += random_int(1, (int) $m[2]);
        }
        return max(1, $total);
    }
}
