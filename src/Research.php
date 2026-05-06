<?php
/**
 * src/Research.php — Système de recherche progressif
 *
 * Flux:
 *  1. startResearch()   → insère dans research_queue (une seule à la fois)
 *  2. tickResearch()    → appelé chaque jour par Tick::dayTick()
 *                         rp_invested += rpPerDay ; si complet → complete()
 *  3. cancelResearch()  → supprime la recherche en cours (perte de progression)
 *  4. getActive()       → retourne la recherche active + % + ETA
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';

class Research
{
    // ── Multiplicateurs ───────────────────────────────────────

    public static function computeMults(array $researched): array
    {
        // Infrastructure
        $powerMult = 1.0;
        if ($researched['INFRA_1'] ?? false) $powerMult += 0.25;
        if ($researched['INFRA_3'] ?? false) $powerMult += 0.50;

        // Matériel
        $capMult = 1.0;
        if ($researched['HW_1'] ?? false) $capMult += 0.20;
        if ($researched['HW_2'] ?? false) $capMult += 0.30;
        if ($researched['HW_3'] ?? false) $capMult  *= 2.0;

        // Revenus
        $revMult = 1.0;
        if ($researched['SW_3'] ?? false) $revMult += 0.35;

        // Facteur de panne (1.0 = normal, <1 = mieux)
        $failFactor = 1.0;
        if ($researched['SW_1']    ?? false) $failFactor *= 0.55;
        if ($researched['SEC_1']   ?? false) $failFactor *= 0.70;
        if ($researched['INFRA_2'] ?? false) $failFactor *= 0.60;
        if ($researched['TEAM_2']  ?? false) $failFactor *= 0.80;   // DevOps
        $failFactor = max(0.05, $failFactor);

        // Capacité de maintenance technicien
        $techMaintain = ($researched['SW_2'] ?? false) ? 10 : 6;
        if ($researched['TEAM_1'] ?? false) $techMaintain += 2;     // Formation Continue

        // Bonus réseau (EQUIP_1 améliore le bonus des salles réseau)
        $networkRoomBonus = ($researched['EQUIP_1'] ?? false) ? 0.35 : 0.20;

        // Multiplicateur RP des chercheurs (TEAM_3)
        $researcherMult = ($researched['TEAM_3'] ?? false) ? 1.5 : 1.0;

        return compact(
            'powerMult', 'capMult', 'revMult',
            'failFactor', 'techMaintain',
            'networkRoomBonus', 'researcherMult'
        );
    }

    // ── Chargement ────────────────────────────────────────────

    public static function load(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT tech_id FROM researched_techs WHERE game_id = ?');
        $stmt->execute([$gameId]);
        $res  = [];
        foreach ($stmt->fetchAll() as $r) {
            $res[$r['tech_id']] = true;
        }
        return $res;
    }

    // ── RP par jour ───────────────────────────────────────────

    public static function rpPerDay(int $gameId): float
    {
        $db         = getDB();
        $researched = self::load($gameId);
        $mults      = self::computeMults($researched);

        $labQ = $db->prepare("SELECT COALESCE(SUM(w * h), 0) FROM rooms WHERE game_id = ? AND type = 'LABRD'");
        $labQ->execute([$gameId]);
        $labCells = (float)$labQ->fetchColumn();

        $bioQ = $db->prepare("SELECT COALESCE(SUM(w * h), 0) FROM rooms WHERE game_id = ? AND type = 'BIOLAB'");
        $bioQ->execute([$gameId]);
        $bioCells = (float)$bioQ->fetchColumn();

        $resQ = $db->prepare("SELECT COUNT(*) FROM employees WHERE game_id = ? AND type = 'RESEARCHER'");
        $resQ->execute([$gameId]);
        $researchers = (int)$resQ->fetchColumn();

        $dscQ = $db->prepare("SELECT COUNT(*) FROM employees WHERE game_id = ? AND type = 'DATASCI'");
        $dscQ->execute([$gameId]);
        $dataScientists = (int)$dscQ->fetchColumn();

        // Requiert au moins un lab ET au moins un chercheur
        $hasLab        = ($labCells + $bioCells) > 0;
        $hasResearcher = ($researchers + $dataScientists) > 0;
        if (!$hasLab || !$hasResearcher) return 0.0;

        // Capacité LABRD : 2 chercheurs/cellule à pleine efficacité
        $labCapacity          = $labCells * 2;
        $effectiveResearchers = $labCapacity > 0 ? min($researchers, $labCapacity) : 0;

        return $labCells           * 2.0
             + $bioCells           * 8.0
             + $effectiveResearchers * 4.0 * $mults['researcherMult']
             + $dataScientists     * 15.0;
    }

    // ── Recherche active ──────────────────────────────────────

    public static function getActive(int $gameId): ?array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM research_queue WHERE game_id = ?');
        $stmt->execute([$gameId]);
        $row  = $stmt->fetch();
        if (!$row) return null;

        $tech    = TECHS[$row['tech_id']] ?? null;
        if (!$tech) return null;

        $rpp     = self::rpPerDay($gameId);
        $pct     = $tech['cost'] > 0 ? min(100, round($row['rp_invested'] / $tech['cost'] * 100, 1)) : 100;
        $eta     = $rpp > 0 ? max(1, (int)ceil(($tech['cost'] - $row['rp_invested']) / $rpp)) : 9999;

        return [
            'tech_id'     => $row['tech_id'],
            'name'        => $tech['name'],
            'icon'        => $tech['icon'],
            'rp_invested' => (float)$row['rp_invested'],
            'rp_required' => (int)$tech['cost'],
            'pct'         => $pct,
            'eta_days'    => $eta,
            'started_day' => (int)$row['started_day'],
        ];
    }

    // ── Démarrer une recherche ────────────────────────────────

    public static function startResearch(int $gameId, string $techId): array
    {
        if (!isset(TECHS[$techId])) {
            return ['success' => false, 'message' => 'Technologie inconnue.'];
        }
        $tech       = TECHS[$techId];
        $researched = self::load($gameId);

        if (isset($researched[$techId])) {
            return ['success' => false, 'message' => 'Déjà recherché!'];
        }

        // Prérequis
        if (!empty($tech['requires'])) {
            foreach ($tech['requires'] as $req) {
                if (!isset($researched[$req])) {
                    return ['success' => false, 'message' => 'Prérequis manquant: ' . TECHS[$req]['name']];
                }
            }
        }

        $db = getDB();

        // Vérifie les fonds disponibles
        $moneyCost = $tech['money_cost'] ?? 0;
        if ($moneyCost > 0) {
            $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
            $moneyQ->execute([$gameId]);
            $money = (float)$moneyQ->fetchColumn();
            if ($money < $moneyCost) {
                return [
                    'success' => false,
                    'message' => 'Fonds insuffisants! Coût: $' . number_format($moneyCost, 0, ',', ' ') . ' · Disponible: $' . number_format($money, 0, ',', ' '),
                ];
            }
        }

        // Vérifie qu'aucune recherche n'est déjà active
        $activeQ = $db->prepare('SELECT tech_id FROM research_queue WHERE game_id = ?');
        $activeQ->execute([$gameId]);
        $active  = $activeQ->fetch();
        if ($active) {
            return [
                'success' => false,
                'message' => 'Une recherche est déjà en cours: ' . (TECHS[$active['tech_id']]['name'] ?? $active['tech_id']) . '. Annulez-la d\'abord.',
            ];
        }

        // Récupère le jour actuel
        $dayQ = $db->prepare('SELECT day FROM games WHERE id = ?');
        $dayQ->execute([$gameId]);
        $day  = (int)$dayQ->fetchColumn();

        $db->prepare('INSERT INTO research_queue (game_id, tech_id, rp_invested, started_day) VALUES (?, ?, 0, ?)')
           ->execute([$gameId, $techId, $day]);

        // Déduire le coût en $ au lancement
        if ($moneyCost > 0) {
            $db->prepare('UPDATE games SET money = money - ?, total_exp = total_exp + ? WHERE id = ?')
               ->execute([$moneyCost, $moneyCost, $gameId]);
        }

        $rpp = self::rpPerDay($gameId);
        $eta = $rpp > 0 ? (int)ceil($tech['cost'] / $rpp) : 9999;

        $costStr = $moneyCost > 0 ? ' · Coût: $' . number_format($moneyCost, 0, ',', ' ') : '';
        return [
            'success' => true,
            'message' => '🔬 Recherche démarrée: ' . $tech['name'] . ' (ETA: ~' . $eta . ' jours' . $costStr . ')',
        ];
    }

    // ── Annuler la recherche en cours ─────────────────────────

    public static function cancelResearch(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT tech_id FROM research_queue WHERE game_id = ?');
        $stmt->execute([$gameId]);
        $row  = $stmt->fetch();
        if (!$row) {
            return ['success' => false, 'message' => 'Aucune recherche active.'];
        }

        $db->prepare('DELETE FROM research_queue WHERE game_id = ?')->execute([$gameId]);
        return ['success' => true, 'message' => 'Recherche annulée (progression perdue).'];
    }

    // ── Avancer la recherche (appelé par Tick::dayTick) ───────

    public static function tickResearch(int $gameId, float $rpDay = -1): ?string
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM research_queue WHERE game_id = ?');
        $stmt->execute([$gameId]);
        $row  = $stmt->fetch();
        if (!$row) return null;

        $tech = TECHS[$row['tech_id']] ?? null;
        if (!$tech) {
            $db->prepare('DELETE FROM research_queue WHERE game_id = ?')->execute([$gameId]);
            return null;
        }

        $rpp         = $rpDay >= 0 ? $rpDay : self::rpPerDay($gameId);
        $newInvested = $row['rp_invested'] + $rpp;

        if ($newInvested >= $tech['cost']) {
            // ── Recherche terminée ─────────────────────────────
            $db->prepare('DELETE FROM research_queue WHERE game_id = ?')->execute([$gameId]);
            $db->prepare('INSERT INTO researched_techs (game_id, tech_id) VALUES (?, ?)')
               ->execute([$gameId, $row['tech_id']]);
            return $row['tech_id']; // Retourne l'ID pour notification
        }

        // Avance la progression
        $db->prepare('UPDATE research_queue SET rp_invested = ? WHERE game_id = ?')
           ->execute([$newInvested, $gameId]);
        return null;
    }
}
