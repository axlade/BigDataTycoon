<?php
/**
 * src/Game.php — Chargement et sérialisation de l'état complet d'une partie
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../src/Research.php';
require_once __DIR__ . '/../src/Client.php';
require_once __DIR__ . '/../src/Competitor.php';

class Game
{
    // ── Création / récupération ────────────────────────────────

    public static function create(int $userId): int
    {
        $db   = getDB();
        $stmt = $db->prepare('INSERT INTO games (user_id) VALUES (?)');
        $stmt->execute([$userId]);
        $gameId = (int)$db->lastInsertId();
        self::ensureContracts($gameId);
        Competitor::initCompetitors($gameId);  // Initialiser les concurrents
        return $gameId;
    }

    public static function findOrCreate(int $userId): int
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT id FROM games WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$userId]);
        $row  = $stmt->fetch();
        return $row ? (int)$row['id'] : self::create($userId);
    }

    public static function findOrCreateSolo(int $userId): int
    {
        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT id FROM games WHERE user_id = ? AND (versus_match_id IS NULL OR versus_match_id = 0)
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row  = $stmt->fetch();
        return $row ? (int)$row['id'] : self::create($userId);
    }

    // ── État complet ───────────────────────────────────────────

    public static function getState(int $gameId): array
    {
        $db   = getDB();
        $gStmt = $db->prepare('SELECT * FROM games WHERE id = ?');
        $gStmt->execute([$gameId]);
        $game = $gStmt->fetch();
        if (!$game) return [];

        // Rooms
        $rStmt = $db->prepare('SELECT * FROM rooms WHERE game_id = ? ORDER BY id');
        $rStmt->execute([$gameId]);
        $rawRooms = $rStmt->fetchAll();

        // Servers
        $sStmt = $db->prepare('SELECT * FROM servers WHERE game_id = ? ORDER BY id');
        $sStmt->execute([$gameId]);
        $rawServers = $sStmt->fetchAll();

        // Regrouper serveurs par room
        $srvByRoom = [];
        foreach ($rawServers as $sv) {
            $srvByRoom[$sv['room_id']][] = (int)$sv['id'];
        }

        $rooms = [];
        foreach ($rawRooms as $r) {
            $cells = null;
            if (!empty($r['cells'])) {
                $cells = json_decode($r['cells'], true);
            }
            $rooms[] = [
                'id'         => (int)$r['id'],
                'type'       => $r['type'],
                'x'          => (int)$r['x'],
                'y'          => (int)$r['y'],
                'w'          => (int)$r['w'],
                'h'          => (int)$r['h'],
                'cell_count' => isset($r['cell_count']) ? (int)$r['cell_count'] : (int)$r['w'] * (int)$r['h'],
                'cells'      => $cells,
                'servers'    => $srvByRoom[(int)$r['id']] ?? [],
            ];
        }

        $servers = [];
        foreach ($rawServers as $sv) {
            $servers[] = [
                'id'      => (int)$sv['id'],
                'type'    => $sv['type'],
                'room_id' => (int)$sv['room_id'],
                'health'  => (float)$sv['health'],
                'active'  => (bool)$sv['active'],
            ];
        }

        // Employees
        $eStmt = $db->prepare('SELECT * FROM employees WHERE game_id = ? ORDER BY id');
        $eStmt->execute([$gameId]);
        $employees = [];
        foreach ($eStmt->fetchAll() as $e) {
            $employees[] = [
                'id'        => (int)$e['id'],
                'type'      => $e['type'],
                'name'      => $e['name'],
                'salary'    => (float)$e['salary'],
                'happiness' => (float)$e['happiness'],
                'x'         => (float)$e['pos_x'],
                'y'         => (float)$e['pos_y'],
            ];
        }

        // Contrats
        $cStmt = $db->prepare('SELECT * FROM contracts WHERE game_id = ? ORDER BY id');
        $cStmt->execute([$gameId]);
        $contracts = []; $available = [];
        foreach ($cStmt->fetchAll() as $c) {
            $entry = [
                'id'      => (int)$c['id'],
                'name'    => $c['name'],
                'cap'     => (int)$c['cap'],
                'pay'     => (float)$c['pay'],
                'dur'     => (int)$c['dur'],
                'left'    => (int)$c['days_left'],
                'tier'    => (int)$c['tier'],
                'penalty' => (float)$c['penalty'],
            ];
            if ($c['is_available']) $available[] = $entry;
            else                    $contracts[] = $entry;
        }

        // Prêts
        $lStmt = $db->prepare('SELECT * FROM loans WHERE game_id = ? ORDER BY id');
        $lStmt->execute([$gameId]);
        $loans = [];
        foreach ($lStmt->fetchAll() as $l) {
            $loans[] = [
                'id'             => (int)$l['id'],
                'amount'         => (float)$l['amount'],
                'remaining'      => (float)$l['remaining'],
                'daily_interest' => (float)$l['daily_interest'],
            ];
        }

        // Recherches
        $researched = Research::load($gameId);

        // Recherche active + RP/jour
        $activeResearch = Research::getActive($gameId);
        $rpPerDay       = round(Research::rpPerDay($gameId), 2);

        // Clients abonnés + offres
        $clients      = Client::load($gameId);
        $clientOffers = Client::getOffers($gameId);

        // Stats calculées
        $stats = self::computeStats($rooms, $servers, $employees, $contracts, $loans, $researched, $clients);

        // Concurrents (extrait avant pour le calcul de victoire)
        $competitors  = Competitor::getCompetitorStats($gameId);

        // Conditions de fin de partie
        $money        = (float)$game['money'];
        $reputation   = (float)$game['reputation'];
        $totalCells   = array_sum(array_column($rooms, 'cell_count'));
        $allDefeated  = !empty($competitors)
            && count(array_filter($competitors, fn($c) => $c['status'] !== 'defeated')) === 0;
        $gameLost = $money < -50000;
        $gameWon  = !$gameLost
            && $allDefeated
            && $reputation >= 100
            && $totalCells >= 225;

        return [
            'id'              => (int)$game['id'],
            'money'           => $money,
            'day'             => (int)$game['day'],
            'time'            => (float)$game['time_of_day'],
            'rp'              => (float)$game['rp'],
            'reputation'      => round($reputation, 1),
            'total_rev'       => (float)$game['total_rev'],
            'total_exp'       => (float)$game['total_exp'],
            'cam_x'           => (int)$game['cam_x'],
            'cam_y'           => (int)$game['cam_y'],
            'rooms'           => $rooms,
            'servers'         => $servers,
            'employees'       => $employees,
            'contracts'       => $contracts,
            'available'       => $available,
            'loans'           => $loans,
            'clients'         => $clients,
            'client_offers'   => $clientOffers,
            'researched'      => $researched,
            'active_research' => $activeResearch,
            'rp_per_day'      => $rpPerDay,
            'stats'           => $stats,
            'competitors'     => $competitors,
            'pending_attacks' => Competitor::getPendingAttacks($gameId),
            'game_lost'       => $gameLost,
            'game_won'        => $gameWon,
        ];
    }

    // ── Calcul des statistiques ────────────────────────────────

    public static function computeStats(
        array $rooms, array $servers, array $employees,
        array $contracts, array $loans, array $researched,
        array $clients = []
    ): array {
        $m = Research::computeMults($researched);

        // Puissance: salles POWER + UPS
        $totalPow = 0;
        foreach ($rooms as $r) {
            if ($r['type'] === 'POWER')     $totalPow += $r['w'] * $r['h'] * 25;
            if ($r['type'] === 'UPS')       $totalPow += $r['w'] * $r['h'] * 40;
            if ($r['type'] === 'HYPERCOOL') $totalPow += $r['w'] * $r['h'] * 15; // bonus indirecte via réduction conso
        }
        $totalPow = (int)floor($totalPow * $m['powerMult']);

        $usedPow = 0;
        foreach ($servers as $sv) {
            if ($sv['active']) $usedPow += SRVTYPES[$sv['type']]['pwr'];
        }

        // Capacité
        $activeCap = 0; $failedCap = 0;
        foreach ($servers as $sv) {
            $cap = SRVTYPES[$sv['type']]['cap'];
            if ($sv['active'] && $sv['health'] > 20) $activeCap += $cap;
            else                                      $failedCap += $cap;
        }
        if ($researched['SEC_2'] ?? false) $activeCap += (int)floor($failedCap * 0.35);
        $totalCap = (int)floor($activeCap * $m['capMult']);
        $usedCap  = (int)array_sum(array_column($contracts, 'cap'));

        // Revenus — utilise networkRoomBonus depuis les multiplicateurs
        $hasNetwork  = !empty(array_filter($rooms, fn($r) => $r['type'] === 'NETWORK'));
        $netAdmins   = count(array_filter($employees, fn($e) => $e['type'] === 'NETADMIN'));
        $managers    = count(array_filter($employees, fn($e) => $e['type'] === 'MANAGER'));
        $sysArchis   = count(array_filter($employees, fn($e) => $e['type'] === 'SYSARCHI'));
        $netBonus    = ($hasNetwork ? $m['networkRoomBonus'] : 0)
                     + $netAdmins * 0.15
                     + $managers  * 0.10
                     + $sysArchis * 0.08;

        $dailyIncome = 0.0;
        foreach ($contracts as $c) {
            $bonus = (str_contains($c['name'], 'Stream') || str_contains($c['name'], 'App')) ? $netBonus : 0;
            $dailyIncome += $c['pay'] * $m['revMult'] * (1 + $bonus);
        }

        // Clients abonnés
        $clientDailyRev = 0.0;
        $clientUsedCap  = 0;
        foreach ($clients as $cl) {
            $clientDailyRev += $cl['daily_rev'];
            $clientUsedCap  += $cl['required_cap'];
        }

        $salaries = (float)array_sum(array_column($employees, 'salary'));
        $maint    = array_sum(array_map(fn($sv) => SRVTYPES[$sv['type']]['maint'], $servers));
        $interest = (float)array_sum(array_column($loans, 'daily_interest'));
        $totalIncome = $dailyIncome + $clientDailyRev;

        return [
            'total_pow'         => $totalPow,
            'used_pow'          => (int)$usedPow,
            'total_cap'         => $totalCap,
            'used_cap'          => $usedCap,
            'client_used_cap'   => $clientUsedCap,
            'contract_daily_rev'=> round($dailyIncome, 2),
            'client_daily_rev'  => round($clientDailyRev, 2),
            'daily_income'      => round($totalIncome, 2),
            'daily_expenses'    => round($salaries + $maint + $interest, 2),
            'daily_net'         => round($totalIncome - $salaries - $maint - $interest, 2),
        ];
    }

    // ── Génération de contrats disponibles ────────────────────

    public static function ensureContracts(int $gameId): void
    {
        $db    = getDB();
        $cStmt = $db->prepare('SELECT COUNT(*) FROM contracts WHERE game_id = ? AND is_available = 1');
        $cStmt->execute([$gameId]);
        $count = (int)$cStmt->fetchColumn();
        if ($count >= 4) return;

        // Capacité et recherches pour déterminer les tiers disponibles
        $state      = self::getState($gameId);
        $totalCap   = $state['stats']['total_cap'] ?? 0;
        $researched = $state['researched'] ?? [];

        $tiers = [1];
        if ($totalCap >= 50)                                          $tiers[] = 2;
        if ($totalCap >= 200)                                         $tiers[] = 3;
        if ($totalCap >= 500 && ($researched['SW_3'] ?? false))       $tiers[] = 4;

        $pool = array_values(array_filter(CONTRACT_POOL, fn($c) => in_array($c['tier'], $tiers)));
        $ins  = $db->prepare(
            'INSERT INTO contracts (game_id, name, cap, pay, dur, days_left, tier, penalty, is_available)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );

        while ($count < 4 && !empty($pool)) {
            $tmpl = $pool[array_rand($pool)];
            $ins->execute([
                $gameId, $tmpl['name'], $tmpl['cap'], $tmpl['pay'],
                $tmpl['dur'], $tmpl['dur'], $tmpl['tier'], $tmpl['pay'] * 5,
            ]);
            $count++;
        }
    }

    // ── Caméra ────────────────────────────────────────────────

    public static function saveCamera(int $gameId, int $camX, int $camY): void
    {
        getDB()->prepare('UPDATE games SET cam_x = ?, cam_y = ? WHERE id = ?')
               ->execute([$camX, $camY, $gameId]);
    }
}
