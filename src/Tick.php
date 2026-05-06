<?php
/**
 * src/Tick.php — Progression journalière (serveur-autoritaire)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../src/Research.php';
require_once __DIR__ . '/../src/Contract.php';
require_once __DIR__ . '/../src/Employee.php';
require_once __DIR__ . '/../src/Finance.php';
require_once __DIR__ . '/../src/Server.php';
require_once __DIR__ . '/../src/Client.php';
require_once __DIR__ . '/../src/Competitor.php';
require_once __DIR__ . '/../src/Game.php';
require_once __DIR__ . '/../src/Versus.php';

class Tick
{
    public static function dayTick(int $gameId): array
    {
        $db         = getDB();
        $researched = Research::load($gameId);
        $mults      = Research::computeMults($researched);
        $events     = [];
        $repDelta   = 0.0;

        // ── 1. Jour + 1 ───────────────────────────────────────
        $db->prepare('UPDATE games SET day = day + 1 WHERE id = ?')->execute([$gameId]);
        $dayQ = $db->prepare('SELECT day FROM games WHERE id = ?');
        $dayQ->execute([$gameId]);
        $currentDay = (int)$dayQ->fetchColumn();

        // ── 2. Avancer la recherche + créditer games.rp ──────
        $rpDay         = Research::rpPerDay($gameId);
        $completedTech = Research::tickResearch($gameId, $rpDay);
        // Créditer les RP du jour dans games.rp (affichage topbar)
        if ($rpDay > 0) {
            $db->prepare('UPDATE games SET rp = rp + ? WHERE id = ?')->execute([$rpDay, $gameId]);
        }
        if ($completedTech !== null) {
            $techName = TECHS[$completedTech]['name'] ?? $completedTech;
            $events[] = ['type' => 'success', 'msg' => '🔬 Recherche terminée: ' . $techName . '!'];
            $researched = Research::load($gameId);
            $mults      = Research::computeMults($researched);
        }

        // ── 3. Revenus des contrats ───────────────────────────
        // Réseau : +4 %/cellule sur TOUS les contrats (7 % avec EQUIP_1, max 80 %)
        $netCellQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'NETWORK'");
        $netCellQ->execute([$gameId]);
        $networkCells = (int)$netCellQ->fetchColumn();
        $netPerCell   = ($researched['EQUIP_1'] ?? false) ? 0.07 : 0.04;

        $naQ = $db->prepare("SELECT COUNT(*) FROM employees WHERE game_id = ? AND type = 'NETADMIN'");
        $naQ->execute([$gameId]);
        $mgQ = $db->prepare("SELECT COUNT(*) FROM employees WHERE game_id = ? AND type = 'MANAGER'");
        $mgQ->execute([$gameId]);
        $saQ = $db->prepare("SELECT COUNT(*) FROM employees WHERE game_id = ? AND type = 'SYSARCHI'");
        $saQ->execute([$gameId]);

        $netBonus = min(0.80, $networkCells * $netPerCell)
                  + (int)$naQ->fetchColumn() * 0.15
                  + (int)$mgQ->fetchColumn() * 0.10
                  + (int)$saQ->fetchColumn() * 0.08;

        $cStmt = $db->prepare('SELECT * FROM contracts WHERE game_id = ? AND is_available = 0');
        $cStmt->execute([$gameId]);
        $contractIncome = 0.0;
        foreach ($cStmt->fetchAll() as $c) {
            $contractIncome += $c['pay'] * $mults['revMult'] * (1 + $netBonus);
        }

        // ── 4. Contrats expirés ───────────────────────────────
        $expired = Contract::tickDay($gameId);
        foreach ($expired as $name) {
            $events[] = ['type' => 'warning', 'msg' => 'Contrat terminé: ' . $name];
        }

        // ── 5. Tick clients abonnés ───────────────────────────
        // Charge l'état actuel pour évaluer la satisfaction
        $currentState  = Game::getState($gameId);
        $clientResult  = Client::tickDay($gameId, $currentState);
        $clientIncome  = $clientResult['income'];
        $repDelta     += $clientResult['rep_delta'];
        foreach ($clientResult['events'] as $ev) {
            $events[] = $ev;
        }

        // ── 5b. Tick des concurrents (attaques, innovations) ──
        $compEvents = Competitor::tickDay($gameId);
        foreach ($compEvents as $ev) {
            $events[] = $ev;
        }

        // ── 6. Dépenses ───────────────────────────────────────
        $salQ = $db->prepare('SELECT COALESCE(SUM(salary),0) FROM employees WHERE game_id = ?');
        $salQ->execute([$gameId]);
        $salaries = (float)$salQ->fetchColumn();

        $srvQ = $db->prepare('SELECT type FROM servers WHERE game_id = ?');
        $srvQ->execute([$gameId]);
        $maint = 0.0;
        foreach ($srvQ->fetchAll() as $sv) {
            $maint += SRVTYPES[$sv['type']]['maint'];
        }

        $intQ = $db->prepare('SELECT COALESCE(SUM(daily_interest),0) FROM loans WHERE game_id = ?');
        $intQ->execute([$gameId]);
        $interest = (float)$intQ->fetchColumn();

        Finance::tickDay($gameId);
        $totalExpense = $salaries + $maint + $interest;
        $totalIncome  = $contractIncome + $clientIncome;

        // ── 7. Mise à jour du solde ───────────────────────────
        $db->prepare('UPDATE games SET money = money + ?, total_rev = total_rev + ?, total_exp = total_exp + ? WHERE id = ?')
           ->execute([$totalIncome - $totalExpense, $totalIncome, $totalExpense, $gameId]);

        // ── 8. Bonheur employés ───────────────────────────────
        $empEvents = Employee::tickHappiness($gameId);
        foreach ($empEvents as $ev) { $events[] = $ev; }

        // ── 9. Santé serveurs ─────────────────────────────────
        $serverResult = Server::tick($gameId, $researched);
        foreach ($serverResult['failures'] as $name) {
            $events[]  = ['type' => 'error', 'msg' => '🔴 Panne: ' . $name . '!'];
            $repDelta -= 1.5;
        }
        if ($serverResult['overheating']) {
            $events[]  = ['type' => 'warning', 'msg' => '🌡️ Surchauffe ! Construisez des Salles de Refroidissement ❄️'];
            $repDelta -= 0.5;
        }

        // ── 10. Récupération passive de réputation ────────────
        $repDelta += 0.15;

        // ── 11. Appliquer le delta de réputation ──────────────
        Client::applyReputation($gameId, $repDelta);

        // ── 12. Régénération des offres (contrats + clients) ──
        if ($currentDay % 3 === 0) {
            Game::ensureContracts($gameId);
        }
        if ($currentDay % 4 === 0) {
            $rep = Client::getReputation($gameId);
            $cap = $currentState['stats']['total_cap'] ?? 0;
            Client::ensureOffers($gameId, $rep, $cap);
        }

        // ── 13. Alertes financières ───────────────────────────
        $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
        $moneyQ->execute([$gameId]);
        $money = (float)$moneyQ->fetchColumn();
        if ($money < 0) {
            $events[] = ['type' => 'error',   'msg' => '⚠️ Solde négatif!'];
        } elseif ($money < 5000) {
            $events[] = ['type' => 'warning', 'msg' => '⚠️ Fonds bas (' . number_format($money, 0, ',', ' ') . '$)'];
        }

        // ── 14. Alerte réputation ─────────────────────────────
        $finalRep = Client::getReputation($gameId);
        if ($finalRep < 25) {
            $events[] = ['type' => 'error', 'msg' => '📉 Réputation critique (' . round($finalRep) . '/100) — risque de churn!'];
        } elseif ($finalRep < 40) {
            $events[] = ['type' => 'warning', 'msg' => '⚠️ Réputation basse (' . round($finalRep) . '/100)'];
        }

        // ── 15. Versus : malus entrants + fin de partie ──────────
        $gRowQ = $db->prepare('SELECT versus_match_id FROM games WHERE id = ?');
        $gRowQ->execute([$gameId]);
        $gRow  = $gRowQ->fetch();
        if (!empty($gRow['versus_match_id'])) {
            $malusEvents = Versus::applyPendingMalus($gameId);
            foreach ($malusEvents as $ev) {
                $events[] = $ev;
            }
            Versus::checkEndCondition($gameId);
        }

        return $events;
    }
}
