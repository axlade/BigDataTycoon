<?php
/**
 * src/Versus.php — Logique mode versus 1v1
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../src/Game.php';

class Versus
{
    public const DEFAULT_MAX_DAYS = 250;
    public const TICK_SECONDS     = 12;

    // Coût unique pour débloquer les attaques avancées (achat permanent par partie)
    public const UNLOCK_COSTS = [
        'VIRUS'      => 0,
        'POWER_CUT'  => 0,
        'STRIKE'     => 0,
        'SMEAR'      => 15000,
        'TAX_AUDIT'  => 20000,
        'DDOS'       => 35000,
        'HEADHUNT'   => 55000,
        'SABOTAGE'   => 80000,
    ];

    // Cooldowns en secondes réelles par type d'attaque
    public const COOLDOWNS = [
        'VIRUS'      => 60,
        'POWER_CUT'  => 120,
        'STRIKE'     => 90,
        'SMEAR'      => 90,
        'TAX_AUDIT'  => 120,
        'DDOS'       => 100,
        'HEADHUNT'   => 150,
        'SABOTAGE'   => 130,
    ];

    // Coûts de base (le coût réel est dynamique selon l'argent du joueur)
    public const MALUS_TYPES = [
        'VIRUS'     => [
            'name' => 'Virus Serveurs', 'icon' => '🦠', 'cost' => 4000,
            'desc' => 'Endommage tous les serveurs actifs de l\'adversaire (−30 santé)',
        ],
        'POWER_CUT' => [
            'name' => 'Coupure Électrique', 'icon' => '⚡', 'cost' => 6000,
            'desc' => 'Tous les serveurs adverses mis hors ligne 1 jour · −8 réputation',
        ],
        'STRIKE'    => [
            'name' => 'Grève Générale', 'icon' => '✊', 'cost' => 5000,
            'desc' => 'Salaires doublés + 3 employés quittent chez l\'adversaire',
        ],
        'SMEAR'     => [
            'name' => 'Diffamation', 'icon' => '📰', 'cost' => 7000,
            'desc' => '−20 réputation + clients à risque chez l\'adversaire',
            'unlock_cost' => 15000,
        ],
        'TAX_AUDIT' => [
            'name' => 'Audit Fiscal', 'icon' => '🏛️', 'cost' => 9000,
            'desc' => 'L\'adversaire perd 20% de son solde bancaire',
            'unlock_cost' => 20000,
        ],
        'DDOS'      => [
            'name' => 'Attaque DDoS', 'icon' => '💻', 'cost' => 12000,
            'desc' => 'Réduit les revenus contrats adverses de 50% pendant 2 jours',
            'unlock_cost' => 35000,
        ],
        'HEADHUNT'  => [
            'name' => 'Débauchage', 'icon' => '🎯', 'cost' => 16000,
            'desc' => 'Vole le meilleur employé de l\'adversaire',
            'unlock_cost' => 55000,
        ],
        'SABOTAGE'  => [
            'name' => 'Sabotage R&D', 'icon' => '🔧', 'cost' => 20000,
            'desc' => 'Annule la recherche en cours et vole 100 RP à l\'adversaire',
            'unlock_cost' => 80000,
        ],
    ];

    /**
     * Calcule le coût réel d'une attaque en fonction de l'argent du joueur.
     * Plus le joueur est riche, plus attaquer coûte cher (anti-spam pour les gros).
     * Formule : base_cost × clamp(1 + money/100000, 1, 6)
     */
    public static function computeActualCost(string $type, float $money): int
    {
        if (!isset(self::MALUS_TYPES[$type])) return 0;
        $base  = self::MALUS_TYPES[$type]['cost'];
        $multi = min(6.0, max(1.0, 1.0 + max(0, $money) / 100000));
        return (int)round($base * $multi);
    }

    // ── Création d'un match ───────────────────────────────────

    public static function createMatch(int $userId, int $maxDays = self::DEFAULT_MAX_DAYS): array
    {
        $db     = getDB();
        $gameId = Game::create($userId);

        $db->prepare(
            'INSERT INTO versus_matches (player1_id, game1_id, status, max_days) VALUES (?, ?, "waiting", ?)'
        )->execute([$userId, $gameId, $maxDays]);
        $matchId = (int)$db->lastInsertId();

        $db->prepare('UPDATE games SET versus_match_id = ? WHERE id = ?')->execute([$matchId, $gameId]);
        $_SESSION['game_id'] = $gameId;

        return ['success' => true, 'match_id' => $matchId, 'game_id' => $gameId];
    }

    // ── Rejoindre un match ────────────────────────────────────

    public static function joinMatch(int $userId, int $matchId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM versus_matches WHERE id = ? AND status = "waiting"');
        $stmt->execute([$matchId]);
        $match = $stmt->fetch();

        if (!$match)
            return ['success' => false, 'message' => 'Match introuvable ou déjà démarré.'];
        if ((int)$match['player1_id'] === $userId)
            return ['success' => false, 'message' => 'Vous avez créé ce match, attendez un adversaire.'];

        $gameId = Game::create($userId);
        $db->prepare('UPDATE games SET versus_match_id = ? WHERE id = ?')->execute([$matchId, $gameId]);
        $db->prepare(
            'UPDATE versus_matches SET player2_id = ?, game2_id = ?, status = "active", started_at = DATE_ADD(NOW(), INTERVAL 10 SECOND) WHERE id = ?'
        )->execute([$userId, $gameId, $matchId]);

        $_SESSION['game_id'] = $gameId;
        return ['success' => true, 'match_id' => $matchId, 'game_id' => $gameId];
    }

    // ── Reconnexion à un match actif ──────────────────────────
    // Permet de retrouver la partie si la session a été perdue.

    public static function reconnect(int $userId): array
    {
        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT g.id AS game_id, vm.id AS match_id, vm.status
             FROM games g
             JOIN versus_matches vm ON g.versus_match_id = vm.id
             WHERE g.user_id = ?
               AND vm.status IN ("waiting","active")
             ORDER BY g.id DESC LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!$row) return ['success' => false];

        $_SESSION['game_id'] = (int)$row['game_id'];
        return [
            'success'  => true,
            'game_id'  => (int)$row['game_id'],
            'match_id' => (int)$row['match_id'],
            'status'   => $row['status'],
        ];
    }

    // ── Liste des matches ouverts ─────────────────────────────

    public static function getOpenMatches(int $userId): array
    {
        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT vm.id, vm.created_at, vm.max_days, u.username AS p1_name
             FROM versus_matches vm
             JOIN users u ON vm.player1_id = u.id
             WHERE vm.status = "waiting" AND vm.player1_id != ?
             ORDER BY vm.created_at DESC LIMIT 10'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ── Calcul du jour partagé ────────────────────────────────

    public static function computeCurrentDay(array $match): int
    {
        $startedUnix = isset($match['started_unix']) ? (int)$match['started_unix'] : 0;
        if (!$startedUnix) return 1;
        $elapsed = time() - $startedUnix;
        if ($elapsed <= 0) return 1;
        $maxDays = (int)($match['max_days'] ?? self::DEFAULT_MAX_DAYS);
        return min($maxDays, 1 + (int)floor($elapsed / self::TICK_SECONDS));
    }

    public static function computeCountdown(array $match): int
    {
        $startedUnix = isset($match['started_unix']) ? (int)$match['started_unix'] : 0;
        if (!$startedUnix) return 0;
        $remaining = $startedUnix - time();
        return max(0, $remaining);
    }

    // ── Traitement serveur des ticks journaliers ─────────────

    public static function processTicksIfNeeded(array $match, int $gameId): array
    {
        if ($match['status'] !== 'active') return [];
        $countdown = self::computeCountdown($match);
        if ($countdown > 0) return [];

        $matchId     = (int)$match['id'];
        $game1Id     = (int)$match['game1_id'];
        $game2Id     = (int)($match['game2_id'] ?? 0);
        $isGame1     = ($gameId === $game1Id);
        $expectedDay = self::computeCurrentDay($match);
        $currentDay  = (int)($match['current_day'] ?? 1);

        $pending = self::_popPendingEvents($matchId, $isGame1);

        if ($currentDay >= $expectedDay) return $pending;

        $db       = getDB();
        $lockName = 'vs_match_' . $matchId;
        $locked   = (bool)(int)$db->query("SELECT GET_LOCK('{$lockName}', 0)")->fetchColumn();
        if (!$locked) return $pending;

        require_once __DIR__ . '/../src/Tick.php';
        $callerEvents = [];
        try {
            $cdStmt = $db->prepare('SELECT current_day FROM versus_matches WHERE id = ?');
            $cdStmt->execute([$matchId]);
            $currentDay = (int)$cdStmt->fetchColumn();

            $chkStmt = $db->prepare('SELECT status FROM versus_matches WHERE id = ?');

            while ($currentDay < $expectedDay) {
                $ev1 = $game1Id ? Tick::dayTick($game1Id) : [];
                $ev2 = $game2Id ? Tick::dayTick($game2Id) : [];

                $callerEvents = array_merge($callerEvents, $isGame1 ? $ev1 : $ev2);
                $otherEvents  = $isGame1 ? $ev2 : $ev1;

                if (!empty($otherEvents)) {
                    self::_appendPendingEvents($matchId, !$isGame1, $otherEvents);
                }

                $db->prepare('UPDATE versus_matches SET current_day = current_day + 1 WHERE id = ?')
                   ->execute([$matchId]);
                $currentDay++;

                $chkStmt->execute([$matchId]);
                if ((string)$chkStmt->fetchColumn() !== 'active') break;
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('{$lockName}')");
        }
        return array_merge($pending, $callerEvents);
    }

    private static function _popPendingEvents(int $matchId, bool $isGame1): array
    {
        $col  = $isGame1 ? 'pending_events1' : 'pending_events2';
        $db   = getDB();
        $stmt = $db->prepare("SELECT `{$col}` FROM versus_matches WHERE id = ?");
        $stmt->execute([$matchId]);
        $raw  = $stmt->fetchColumn();
        if (!$raw) return [];
        $db->prepare("UPDATE versus_matches SET `{$col}` = NULL WHERE id = ?")
           ->execute([$matchId]);
        return json_decode($raw, true) ?: [];
    }

    private static function _appendPendingEvents(int $matchId, bool $isGame1, array $events): void
    {
        $col      = $isGame1 ? 'pending_events1' : 'pending_events2';
        $db       = getDB();
        $stmt     = $db->prepare("SELECT `{$col}` FROM versus_matches WHERE id = ?");
        $stmt->execute([$matchId]);
        $existing = json_decode($stmt->fetchColumn() ?: '[]', true) ?: [];
        $db->prepare("UPDATE versus_matches SET `{$col}` = ? WHERE id = ?")
           ->execute([json_encode(array_merge($existing, $events)), $matchId]);
    }

    // ── Statut du match ───────────────────────────────────────

    public static function getMatchStatus(int $gameId): array
    {
        $db    = getDB();
        $gStmt = $db->prepare('SELECT versus_match_id FROM games WHERE id = ?');
        $gStmt->execute([$gameId]);
        $game  = $gStmt->fetch();
        if (!$game || !$game['versus_match_id']) return ['match_status' => 'none'];

        $matchId = (int)$game['versus_match_id'];
        $mStmt   = $db->prepare('SELECT *, UNIX_TIMESTAMP(started_at) AS started_unix FROM versus_matches WHERE id = ?');
        $mStmt->execute([$matchId]);
        $match   = $mStmt->fetch();
        if (!$match) return ['match_status' => 'none'];

        $isP1 = ($match['game1_id'] == $gameId);

        // Mise à jour last_seen (non-bloquant)
        try {
            $lsCol = $isP1 ? 'last_seen1' : 'last_seen2';
            $db->prepare("UPDATE versus_matches SET `{$lsCol}` = NOW() WHERE id = ?")
               ->execute([$matchId]);
        } catch (Throwable $_) {}

        $tickEvents = self::processTicksIfNeeded($match, $gameId);
        $mStmt->execute([$matchId]);
        $match = $mStmt->fetch();
        if (!$match) return ['match_status' => 'none'];

        $maxDays    = (int)($match['max_days'] ?? self::DEFAULT_MAX_DAYS);
        $currentDay = self::computeCurrentDay($match);
        $countdown  = self::computeCountdown($match);
        $serverTs   = microtime(true);

        $startedUnix = (int)$match['started_unix'];
        $gameTime    = 0.0;
        if ($countdown === 0 && $startedUnix > 0) {
            $elapsed  = $serverTs - (float)$startedUnix;
            $gameTime = fmod($elapsed, self::TICK_SECONDS) / self::TICK_SECONDS * 24.0;
        }

        if ($currentDay >= $maxDays && $match['status'] === 'active' && $countdown === 0) {
            $final = self::finalizeMatch($matchId, $match);
            $match['status']    = 'finished';
            $match['winner_id'] = $final['winner_id'];
            $match['score1']    = $final['score1'];
            $match['score2']    = $final['score2'];
        }

        $opponentGameId = $isP1 ? $match['game2_id'] : $match['game1_id'];

        // Enrichissement non-critique : cooldowns, coûts dynamiques, présence adversaire
        $attackCooldowns = [];
        $dynamicCosts    = [];
        $myMoney         = 100000.0;
        $oppOnline       = true;
        try {
            $lsOpp       = $isP1 ? 'last_seen2' : 'last_seen1';
            $oppLastSeen = $match[$lsOpp] ?? null;
            if ($oppLastSeen) {
                $oppOnline = (time() - strtotime($oppLastSeen) < 90);
            } elseif ($startedUnix > 0) {
                // Adversaire pas encore vu : en ligne si la partie a commencé il y a < 90s
                $oppOnline = (time() - $startedUnix < 90);
            } else {
                $oppOnline = true; // Match en attente, on considère tout le monde connecté
            }

            $attackCooldowns = self::getAttackCooldowns($gameId);
            $myMoney         = self::_getPlayerMoney($gameId);
            foreach (self::MALUS_TYPES as $k => $m) {
                $dynamicCosts[$k] = self::computeActualCost($k, $myMoney);
            }
        } catch (Throwable $_) {}

        $myScore         = 0.0;
        $oppStats        = null;
        $gameState       = [];
        $unlockedAttacks = [];
        try { $myScore          = self::computeScore($gameId); } catch (Throwable $_) {}
        try { $oppStats         = $opponentGameId ? self::getOpponentStats((int)$opponentGameId) : null; } catch (Throwable $_) {}
        try { $gameState        = Game::getState($gameId); } catch (Throwable $_) {}
        try { $unlockedAttacks  = self::getUnlockedAttacks($gameId); } catch (Throwable $_) {}

        return [
            'match_id'        => $matchId,
            'match_status'    => $match['status'],
            'max_days'        => $maxDays,
            'current_day'     => $currentDay,
            'countdown'       => $countdown,
            'started_unix'    => $startedUnix,
            'server_ts'       => $serverTs,
            'game_time'       => round($gameTime, 4),
            'my_score'        => $myScore,
            'opponent_score'  => $oppStats['score'] ?? 0,
            'opponent'        => $oppStats,
            'opponent_online' => $oppOnline,
            'winner_id'       => $match['winner_id'],
            'score1'          => (float)$match['score1'],
            'score2'          => (float)$match['score2'],
            'player1_id'      => (int)$match['player1_id'],
            'player2_id'      => (int)$match['player2_id'],
            'attack_cooldowns'=> $attackCooldowns,
            'dynamic_costs'   => $dynamicCosts,
            'my_money'         => $myMoney,
            'unlocked_attacks' => $unlockedAttacks,
            'state'            => $gameState,
            'events'           => $tickEvents,
        ];
    }

    private static function _getPlayerMoney(int $gameId): float
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT money FROM games WHERE id = ?');
        $stmt->execute([$gameId]);
        return (float)($stmt->fetchColumn() ?: 0);
    }

    private static function _ensureUnlocksTable(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        getDB()->exec(
            'CREATE TABLE IF NOT EXISTS versus_unlocks (
                id          INT AUTO_INCREMENT PRIMARY KEY,
                game_id     INT NOT NULL,
                type        VARCHAR(20) NOT NULL,
                unlocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_game_type (game_id, type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    public static function getUnlockedAttacks(int $gameId): array
    {
        self::_ensureUnlocksTable();
        $stmt = getDB()->prepare('SELECT type FROM versus_unlocks WHERE game_id = ?');
        $stmt->execute([$gameId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    public static function buyUnlock(int $gameId, string $type): array
    {
        if (!isset(self::MALUS_TYPES[$type]))
            return ['success' => false, 'message' => 'Type d\'attaque inconnu.'];

        $unlockCost = self::UNLOCK_COSTS[$type] ?? 0;
        if ($unlockCost === 0)
            return ['success' => false, 'message' => 'Cette attaque est déjà disponible gratuitement.'];

        self::_ensureUnlocksTable();
        $db = getDB();

        $chk = $db->prepare('SELECT 1 FROM versus_unlocks WHERE game_id = ? AND type = ?');
        $chk->execute([$gameId, $type]);
        if ($chk->fetchColumn())
            return ['success' => false, 'message' => 'Attaque déjà débloquée.'];

        $mStmt = $db->prepare('SELECT money FROM games WHERE id = ?');
        $mStmt->execute([$gameId]);
        $money = (float)$mStmt->fetchColumn();

        if ($money < $unlockCost)
            return ['success' => false, 'message' => sprintf(
                'Fonds insuffisants. Coût : $%s (vous avez $%s).',
                number_format($unlockCost, 0, ',', ' '),
                number_format($money, 0, ',', ' ')
            )];

        $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')
           ->execute([$unlockCost, $gameId]);
        $db->prepare('INSERT INTO versus_unlocks (game_id, type) VALUES (?, ?)')
           ->execute([$gameId, $type]);

        $m = self::MALUS_TYPES[$type];
        return [
            'success' => true,
            'message' => '🔓 ' . $m['icon'] . ' ' . $m['name'] . ' débloquée ! (−$' . number_format($unlockCost, 0, ',', ' ') . ')',
        ];
    }

    /**
     * Retourne pour chaque type d'attaque les secondes restantes avant réutilisation.
     * Une seule requête GROUP BY pour tous les types.
     */
    public static function getAttackCooldowns(int $senderGameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT type, UNIX_TIMESTAMP(MAX(created_at)) AS last_ts
             FROM versus_malus
             WHERE sender_game_id = ?
             GROUP BY type'
        );
        $stmt->execute([$senderGameId]);
        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);  // ['TYPE' => timestamp]

        $result = [];
        $now    = time();
        foreach (array_keys(self::MALUS_TYPES) as $type) {
            $cd   = self::COOLDOWNS[$type] ?? 60;
            $last = isset($rows[$type]) ? (int)$rows[$type] : 0;
            $result[$type] = $last ? max(0, $cd - ($now - $last)) : 0;
        }
        return $result;
    }

    // ── Stats publiques de l'adversaire ──────────────────────

    public static function getOpponentStats(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT g.day, g.money, g.reputation, u.username
             FROM games g JOIN users u ON g.user_id = u.id WHERE g.id = ?'
        );
        $stmt->execute([$gameId]);
        $g = $stmt->fetch();
        if (!$g) return [];

        $sStmt = $db->prepare('SELECT COUNT(*) FROM servers WHERE game_id = ? AND active = 1');
        $sStmt->execute([$gameId]);
        $cStmt = $db->prepare("SELECT COUNT(*) FROM clients WHERE game_id = ? AND status = 'active'");
        $cStmt->execute([$gameId]);

        return [
            'username'   => $g['username'],
            'day'        => (int)$g['day'],
            'money'      => (float)$g['money'],
            'reputation' => round((float)$g['reputation'], 1),
            'servers'    => (int)$sStmt->fetchColumn(),
            'clients'    => (int)$cStmt->fetchColumn(),
            'score'      => self::computeScore($gameId),
        ];
    }

    // ── Calcul du score (max 100 pts) ─────────────────────────

    public static function computeScore(int $gameId): float
    {
        $db = getDB();
        $stmt = $db->prepare('SELECT money, reputation FROM games WHERE id = ?');
        $stmt->execute([$gameId]);
        $g = $stmt->fetch();
        if (!$g) return 0.0;

        $cStmt = $db->prepare("SELECT COUNT(*) FROM clients WHERE game_id = ? AND status = 'active'");
        $cStmt->execute([$gameId]);
        $tStmt = $db->prepare('SELECT COUNT(*) FROM researched_techs WHERE game_id = ?');
        $tStmt->execute([$gameId]);

        $scoreFinance = min(35, max(0, (float)$g['money']) / 300000 * 35);
        $scoreRep     = (float)$g['reputation'] / 100 * 25;
        $scoreClients = min(20, (int)$cStmt->fetchColumn() * 4);
        $scoreTech    = min(20, (int)$tStmt->fetchColumn() / 18 * 20);

        return round($scoreFinance + $scoreRep + $scoreClients + $scoreTech, 1);
    }

    // ── Envoi d'un malus ──────────────────────────────────────

    public static function sendMalus(int $senderGameId, string $type): array
    {
        if (!isset(self::MALUS_TYPES[$type]))
            return ['success' => false, 'message' => 'Type de malus inconnu.'];

        $db    = getDB();
        $malus = self::MALUS_TYPES[$type];

        $gStmt = $db->prepare('SELECT money, versus_match_id FROM games WHERE id = ?');
        $gStmt->execute([$senderGameId]);
        $sender = $gStmt->fetch();

        if (!$sender || !$sender['versus_match_id'])
            return ['success' => false, 'message' => 'Partie versus introuvable.'];

        $money = (float)$sender['money'];

        // Vérification du déblocage (achat unique requis)
        $unlockCost = self::UNLOCK_COSTS[$type] ?? 0;
        if ($unlockCost > 0) {
            self::_ensureUnlocksTable();
            $ulStmt = $db->prepare('SELECT 1 FROM versus_unlocks WHERE game_id = ? AND type = ?');
            $ulStmt->execute([$senderGameId, $type]);
            if (!$ulStmt->fetchColumn())
                return ['success' => false, 'message' => '🔒 Attaque non débloquée. Achetez-la d\'abord dans le panneau ⚔️.'];
        }

        // Vérification du cooldown
        $cooldownSecs = self::COOLDOWNS[$type] ?? 60;
        $cdStmt = $db->prepare(
            'SELECT UNIX_TIMESTAMP(created_at) AS ts FROM versus_malus
             WHERE sender_game_id = ? AND type = ? ORDER BY created_at DESC LIMIT 1'
        );
        $cdStmt->execute([$senderGameId, $type]);
        $lastTs = $cdStmt->fetchColumn();
        if ($lastTs) {
            $remaining = $cooldownSecs - (time() - (int)$lastTs);
            if ($remaining > 0)
                return ['success' => false, 'message' => "⏳ Cooldown : encore {$remaining}s avant de relancer cette attaque."];
        }

        // Coût dynamique
        $actualCost = self::computeActualCost($type, $money);
        if ($money < $actualCost)
            return ['success' => false, 'message' => 'Fonds insuffisants pour ce malus.'];

        $matchId = (int)$sender['versus_match_id'];
        $mStmt   = $db->prepare('SELECT * FROM versus_matches WHERE id = ? AND status = "active"');
        $mStmt->execute([$matchId]);
        $match = $mStmt->fetch();
        if (!$match)
            return ['success' => false, 'message' => 'Match non actif.'];

        $targetGameId = $match['game1_id'] == $senderGameId ? $match['game2_id'] : $match['game1_id'];
        if (!$targetGameId)
            return ['success' => false, 'message' => 'Adversaire pas encore connecté.'];

        $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')
           ->execute([$actualCost, $senderGameId]);

        // Token de défense pour le mini-jeu (valide pendant 20s)
        $defenseToken = bin2hex(random_bytes(16));
        $db->prepare(
            'INSERT INTO versus_malus (match_id, sender_game_id, target_game_id, type, defense_token, defense_expires_at)
             VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 20 SECOND))'
        )->execute([$matchId, $senderGameId, $targetGameId, $type, $defenseToken]);
        $malusId = (int)$db->lastInsertId();

        // Notif à l'adversaire via pending_events
        $isP1 = ($match['game1_id'] == $senderGameId);
        $senderUser = $db->prepare('SELECT u.username FROM games g JOIN users u ON g.user_id = u.id WHERE g.id = ?');
        $senderUser->execute([$senderGameId]);
        $senderName = $senderUser->fetchColumn() ?: 'Adversaire';

        $alertEvent = [
            'type'         => 'attack_alert',
            'attack_type'  => $type,
            'attack_name'  => $malus['name'],
            'attack_icon'  => $malus['icon'],
            'competitor'   => $senderName,
            'malus_id'     => $malusId,
            'defense_token'=> $defenseToken,
        ];
        self::_appendPendingEvents($matchId, !$isP1, [$alertEvent]);

        return [
            'success' => true,
            'message' => '🎯 Malus envoyé : ' . $malus['icon'] . ' ' . $malus['name']
                       . ' (−$' . number_format($actualCost, 0, ',', ' ') . ')',
        ];
    }

    // ── Défense via mini-jeu ──────────────────────────────────

    public static function defendMalus(int $defenderGameId, string $token): array
    {
        if (!$token) return ['success' => false, 'message' => 'Token manquant.'];

        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT id FROM versus_malus
             WHERE target_game_id = ? AND defense_token = ?
               AND blocked = 0 AND applied = 0
               AND defense_expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([$defenderGameId, $token]);
        $malusId = $stmt->fetchColumn();

        if (!$malusId)
            return ['success' => false, 'message' => 'Trop tard ou token invalide.'];

        $db->prepare('UPDATE versus_malus SET blocked = 1 WHERE id = ?')->execute([$malusId]);

        return ['success' => true, 'message' => '🛡️ Attaque bloquée ! Mini-jeu réussi.'];
    }

    // ── Application des malus en attente (appelé par Tick) ───

    public static function applyPendingMalus(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM versus_malus WHERE target_game_id = ? AND applied = 0 AND blocked = 0');
        $stmt->execute([$gameId]);
        $pending = $stmt->fetchAll();

        $events = [];
        foreach ($pending as $m) {
            // Ne pas appliquer si le mini-jeu est encore en cours
            if ($m['defense_expires_at'] && strtotime($m['defense_expires_at']) > time()) {
                continue;
            }
            $events = [...$events, ...self::_applyMalus($gameId, $m['type'])];
            $db->prepare('UPDATE versus_malus SET applied = 1 WHERE id = ?')->execute([$m['id']]);
        }
        return $events;
    }

    private static function _applyMalus(int $gameId, string $type): array
    {
        $db     = getDB();
        $events = [];

        switch ($type) {

            case 'VIRUS':
                $db->prepare('UPDATE servers SET health = GREATEST(1, health - 30) WHERE game_id = ? AND active = 1')
                   ->execute([$gameId]);
                $affected = $db->prepare('SELECT COUNT(*) FROM servers WHERE game_id = ? AND active = 1');
                $affected->execute([$gameId]);
                $n = (int)$affected->fetchColumn();
                $events[] = ['type' => 'error', 'msg' => "🦠 Attaque Virus ! {$n} serveurs endommagés (−30 santé)"];
                break;

            case 'POWER_CUT':
                $db->prepare('UPDATE servers SET active = 0 WHERE game_id = ?')->execute([$gameId]);
                $db->prepare('UPDATE games SET reputation = GREATEST(0, reputation - 8) WHERE id = ?')->execute([$gameId]);
                $events[] = ['type' => 'error', 'msg' => '⚡ Coupure électrique ! Tous les serveurs hors ligne — réputation −8'];
                break;

            case 'STRIKE':
                $salStmt = $db->prepare('SELECT COALESCE(SUM(salary), 0) FROM employees WHERE game_id = ?');
                $salStmt->execute([$gameId]);
                $extra = (float)$salStmt->fetchColumn();
                $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')->execute([$extra, $gameId]);
                $empStmt = $db->prepare('SELECT id FROM employees WHERE game_id = ? ORDER BY RAND() LIMIT 3');
                $empStmt->execute([$gameId]);
                foreach ($empStmt->fetchAll() as $e) {
                    $db->prepare('DELETE FROM employees WHERE id = ?')->execute([$e['id']]);
                }
                $events[] = ['type' => 'error', 'msg' => '✊ Grève ! Salaires doublés (−$' . number_format($extra, 0, ',', ' ') . ') + 3 employés quittent'];
                break;

            case 'SMEAR':
                $db->prepare('UPDATE games SET reputation = GREATEST(0, reputation - 20) WHERE id = ?')->execute([$gameId]);
                $db->prepare("UPDATE clients SET status = 'at_risk' WHERE game_id = ? AND status = 'active'")->execute([$gameId]);
                $events[] = ['type' => 'error', 'msg' => '📰 Campagne diffamatoire ! −20 réputation, clients en danger'];
                break;

            case 'TAX_AUDIT':
                $mStmt2 = $db->prepare('SELECT money FROM games WHERE id = ?');
                $mStmt2->execute([$gameId]);
                $money = (float)$mStmt2->fetchColumn();
                $fine  = max(0, $money * 0.20);
                $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')->execute([$fine, $gameId]);
                $events[] = ['type' => 'error', 'msg' => '🏛️ Audit fiscal ! −$' . number_format($fine, 0, ',', ' ') . ' (20% du solde)'];
                break;

            case 'DDOS':
                // Stocke un flag dans le jeu pour réduire les revenus contrats 2 jours
                $db->prepare('UPDATE games SET reputation = GREATEST(0, reputation - 5) WHERE id = ?')->execute([$gameId]);
                $cStmt = $db->prepare("SELECT id FROM clients WHERE game_id = ? AND status = 'active' LIMIT 5");
                $cStmt->execute([$gameId]);
                $affected = 0;
                foreach ($cStmt->fetchAll() as $c) {
                    $db->prepare("UPDATE clients SET status = 'at_risk' WHERE id = ?")->execute([$c['id']]);
                    $affected++;
                }
                $events[] = ['type' => 'error', 'msg' => "💻 DDoS ! −5 réputation, {$affected} clients déstabilisés"];
                break;

            case 'HEADHUNT':
                // Retire le meilleur employé (salaire le plus élevé)
                $eStmt = $db->prepare('SELECT id, name, salary FROM employees WHERE game_id = ? ORDER BY salary DESC LIMIT 1');
                $eStmt->execute([$gameId]);
                $emp = $eStmt->fetch();
                if ($emp) {
                    $db->prepare('DELETE FROM employees WHERE id = ?')->execute([$emp['id']]);
                    $events[] = ['type' => 'error', 'msg' => '🎯 Débauchage ! ' . $emp['name'] . ' (salaire $' . number_format($emp['salary'], 0, ',', ' ') . ') a été débauché'];
                } else {
                    $events[] = ['type' => 'warning', 'msg' => '🎯 Tentative de débauchage — aucun employé disponible'];
                }
                break;

            case 'SABOTAGE':
                // Retire 100 RP à l'adversaire
                $db->prepare('UPDATE games SET rp = GREATEST(0, rp - 100) WHERE id = ?')->execute([$gameId]);
                $events[] = ['type' => 'error', 'msg' => '🔧 Sabotage R&D ! −100 RP de recherche perdus'];
                break;
        }

        return $events;
    }

    // ── Finalisation d'un match ───────────────────────────────

    public static function finalizeMatch(int $matchId, array $match, ?int $forcedWinnerId = null): array
    {
        $db      = getDB();
        $game1Id = (int)$match['game1_id'];
        $game2Id = (int)$match['game2_id'];
        $score1  = $game1Id ? self::computeScore($game1Id) : 0;
        $score2  = $game2Id ? self::computeScore($game2Id) : 0;
        $winnerId = $forcedWinnerId ?? (($score1 >= $score2) ? (int)$match['player1_id'] : (int)$match['player2_id']);
        $db->prepare(
            'UPDATE versus_matches SET status = "finished", winner_id = ?, score1 = ?, score2 = ?, finished_at = NOW() WHERE id = ?'
        )->execute([$winnerId, $score1, $score2, $matchId]);
        return ['winner_id' => $winnerId, 'score1' => $score1, 'score2' => $score2];
    }

    // ── Vérification fin de partie (appelé par Tick) ──────────

    public static function checkEndCondition(int $gameId): void
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT money, versus_match_id FROM games WHERE id = ?');
        $stmt->execute([$gameId]);
        $g    = $stmt->fetch();
        if (!$g || !$g['versus_match_id']) return;

        $matchId = (int)$g['versus_match_id'];
        $mStmt   = $db->prepare('SELECT *, UNIX_TIMESTAMP(started_at) AS started_unix FROM versus_matches WHERE id = ? AND status = "active"');
        $mStmt->execute([$matchId]);
        $match = $mStmt->fetch();
        if (!$match) return;

        $countdown  = self::computeCountdown($match);
        if ($countdown > 0) return;

        $maxDays    = (int)($match['max_days'] ?? self::DEFAULT_MAX_DAYS);
        $currentDay = self::computeCurrentDay($match);
        $bankrupt   = (float)$g['money'] < -50000;
        $dayOver    = $currentDay >= $maxDays;

        if (!$dayOver && !$bankrupt) return;

        $forcedWinner = null;
        if ($bankrupt) {
            $isP1         = $match['game1_id'] == $gameId;
            $forcedWinner = $isP1 ? (int)$match['player2_id'] : (int)$match['player1_id'];
        }
        self::finalizeMatch($matchId, $match, $forcedWinner);
    }

    // ── Annuler un match en attente ───────────────────────────

    public static function cancelWaiting(int $gameId): array
    {
        $db    = getDB();
        $gStmt = $db->prepare('SELECT versus_match_id FROM games WHERE id = ?');
        $gStmt->execute([$gameId]);
        $matchId = (int)$gStmt->fetchColumn();
        if (!$matchId) return ['success' => false, 'message' => 'Aucun match trouvé.'];

        $db->prepare('DELETE FROM versus_matches WHERE id = ? AND status = "waiting"')->execute([$matchId]);
        $db->prepare('UPDATE games SET versus_match_id = NULL WHERE id = ?')->execute([$gameId]);
        return ['success' => true];
    }
}
