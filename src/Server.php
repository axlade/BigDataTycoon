<?php
/**
 * src/Server.php — Achat, vente, réparation et santé des serveurs
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';

class Server
{
    /** Installe un serveur dans une salle serveur. */
    public static function buy(int $gameId, string $type, int $roomId): array
    {
        if (!array_key_exists($type, SRVTYPES)) {
            return ['success' => false, 'message' => 'Type de serveur invalide.'];
        }
        $st = SRVTYPES[$type];
        $db = getDB();

        // Vérifie que la salle existe, appartient à la partie et est de type SERVER
        $rStmt = $db->prepare('SELECT * FROM rooms WHERE id = ? AND game_id = ? AND type = ?');
        $rStmt->execute([$roomId, $gameId, 'SERVER']);
        $room = $rStmt->fetch();
        if (!$room) {
            return ['success' => false, 'message' => 'Cliquez sur une Salle Serveur valide!'];
        }

        // Slots disponibles
        $used = (int)$db->prepare('SELECT COUNT(*) FROM servers WHERE room_id = ?')
                        ->execute([$roomId]) ?: 0;
        $slotQ = $db->prepare('SELECT COUNT(*) FROM servers WHERE room_id = ?');
        $slotQ->execute([$roomId]);
        $used = (int)$slotQ->fetchColumn();
        $capacity = $room['w'] * $room['h'];
        if ($used >= $capacity) {
            return ['success' => false, 'message' => 'Salle serveur pleine! (' . $capacity . ' slots)'];
        }

        // Salle électrique requise
        $powerQ = $db->prepare("SELECT COUNT(*) FROM rooms WHERE game_id = ? AND type = 'POWER'");
        $powerQ->execute([$gameId]);
        if (!(int)$powerQ->fetchColumn()) {
            return ['success' => false, 'message' => "Construisez d'abord une Salle Électrique!"];
        }

        // Fonds
        $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
        $moneyQ->execute([$gameId]);
        if ((float)$moneyQ->fetchColumn() < $st['cost']) {
            return ['success' => false, 'message' => 'Fonds insuffisants! Coût: ' . number_format($st['cost']) . '$'];
        }

        $db->prepare('INSERT INTO servers (game_id, room_id, type) VALUES (?, ?, ?)')
           ->execute([$gameId, $roomId, $type]);

        $db->prepare('UPDATE games SET money = money - ?, total_exp = total_exp + ? WHERE id = ?')
           ->execute([$st['cost'], $st['cost'], $gameId]);

        return ['success' => true, 'message' => $st['name'] . ' installé!'];
    }

    /** Vend un serveur (50% de la valeur résiduelle selon la santé). */
    public static function sell(int $gameId, int $serverId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM servers WHERE id = ? AND game_id = ?');
        $stmt->execute([$serverId, $gameId]);
        $sv   = $stmt->fetch();
        if (!$sv) return ['success' => false, 'message' => 'Serveur introuvable.'];

        $refund = (int)floor(SRVTYPES[$sv['type']]['cost'] * 0.5 * $sv['health'] / 100);
        $db->prepare('DELETE FROM servers WHERE id = ?')->execute([$serverId]);
        $db->prepare('UPDATE games SET money = money + ? WHERE id = ?')->execute([$refund, $gameId]);

        return ['success' => true, 'message' => 'Serveur vendu: ' . number_format($refund) . '$'];
    }

    /** Répare un serveur (+60 hp, coût 12% du prix d'achat). */
    public static function repair(int $gameId, int $serverId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM servers WHERE id = ? AND game_id = ?');
        $stmt->execute([$serverId, $gameId]);
        $sv   = $stmt->fetch();
        if (!$sv) return ['success' => false, 'message' => 'Serveur introuvable.'];

        $cost = (int)floor(SRVTYPES[$sv['type']]['cost'] * 0.12);
        $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
        $moneyQ->execute([$gameId]);
        if ((float)$moneyQ->fetchColumn() < $cost) {
            return ['success' => false, 'message' => 'Fonds insuffisants! Réparation: ' . number_format($cost) . '$'];
        }

        $newHealth = min(100, $sv['health'] + 60);
        $active    = $newHealth > 20 ? 1 : 0;
        $db->prepare('UPDATE servers SET health = ?, active = ? WHERE id = ?')
           ->execute([$newHealth, $active, $serverId]);
        $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')
           ->execute([$cost, $gameId]);

        return ['success' => true, 'message' => 'Serveur réparé! (' . number_format($cost) . '$)'];
    }

    /** Vend tous les serveurs de la partie. */
    public static function sellAll(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT id, type, health FROM servers WHERE game_id = ?');
        $stmt->execute([$gameId]);
        $servers = $stmt->fetchAll();
        if (!$servers) return ['success' => false, 'message' => 'Aucun serveur à vendre.'];

        $total = 0;
        foreach ($servers as $sv) {
            $total += (int)floor(SRVTYPES[$sv['type']]['cost'] * 0.5 * $sv['health'] / 100);
        }
        $db->prepare('DELETE FROM servers WHERE game_id = ?')->execute([$gameId]);
        $db->prepare('UPDATE games SET money = money + ? WHERE id = ?')->execute([$total, $gameId]);

        return ['success' => true, 'message' => count($servers) . ' serveur(s) vendus: ' . number_format($total) . '$'];
    }

    /** Répare tous les serveurs en panne de la partie. */
    public static function repairAll(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT id, type, health FROM servers WHERE game_id = ? AND active = 0 AND health > 0');
        $stmt->execute([$gameId]);
        $broken = $stmt->fetchAll();
        if (!$broken) return ['success' => false, 'message' => 'Aucun serveur en panne.'];

        $totalCost = 0;
        foreach ($broken as $sv) {
            $totalCost += (int)floor(SRVTYPES[$sv['type']]['cost'] * 0.12);
        }

        $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
        $moneyQ->execute([$gameId]);
        if ((float)$moneyQ->fetchColumn() < $totalCost) {
            return ['success' => false, 'message' => 'Fonds insuffisants! Coût total: ' . number_format($totalCost) . '$'];
        }

        foreach ($broken as $sv) {
            $cost      = (int)floor(SRVTYPES[$sv['type']]['cost'] * 0.12);
            $newHealth = min(100, $sv['health'] + 60);
            $db->prepare('UPDATE servers SET health = ?, active = 1 WHERE id = ?')->execute([$newHealth, $sv['id']]);
            $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')->execute([$cost, $gameId]);
        }

        return ['success' => true, 'message' => count($broken) . ' serveur(s) réparé(s): -' . number_format($totalCost) . '$'];
    }

    /**
     * Simulation de la santé des serveurs.
     * Retourne ['failures' => string[], 'overheating' => bool].
     */
    public static function tick(int $gameId, array $researched): array
    {
        $db = getDB();

        // ── Employés ──────────────────────────────────────────────
        $techQ = $db->prepare("SELECT COUNT(*) FROM employees WHERE game_id = ? AND type = 'TECHNICIAN'");
        $techQ->execute([$gameId]);
        $techs = (int)$techQ->fetchColumn();

        $secQ = $db->prepare("SELECT COUNT(*) FROM employees WHERE game_id = ? AND type = 'SECURITY'");
        $secQ->execute([$gameId]);
        $hasSec = (int)$secQ->fetchColumn() > 0;

        // ── Salles de sécurité : −12 % de failFactor par cellule ──
        $secRoomQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'SECURITY'");
        $secRoomQ->execute([$gameId]);
        $secRoomCells = (int)$secRoomQ->fetchColumn();

        // ── Refroidissement : COOLING = 20 u/cell, HYPERCOOL = 50 u/cell
        $coolQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'COOLING'");
        $coolQ->execute([$gameId]);
        $hcoolQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'HYPERCOOL'");
        $hcoolQ->execute([$gameId]);
        $totalCooling = (int)$coolQ->fetchColumn() * 20 + (int)$hcoolQ->fetchColumn() * 50;

        // ── UPS : chance de sauver un serveur de la panne ─────────
        $upsQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'UPS'");
        $upsQ->execute([$gameId]);
        $upsCells = (int)$upsQ->fetchColumn();

        // ── Bonheur → efficacité de maintenance ───────────────────
        $happyQ = $db->prepare('SELECT COALESCE(AVG(happiness),80) FROM employees WHERE game_id = ?');
        $happyQ->execute([$gameId]);
        $avgHappiness = (float)$happyQ->fetchColumn();
        $happinessEff = max(0.5, $avgHappiness / 100); // 50 %–100 % selon bonheur

        require_once __DIR__ . '/../src/Research.php';
        $mults    = Research::computeMults($researched);
        $maxMaint = (int)floor($techs * $mults['techMaintain'] * $happinessEff);

        // ── failFactor (recherche + employés + salles sécu) ───────
        $baseFailChance = $hasSec ? 0.3 : 1.0;
        $failChance     = $baseFailChance * $mults['failFactor'];
        if ($secRoomCells > 0) {
            $failChance *= max(0.15, pow(0.88, $secRoomCells)); // −12 % par cellule
        }

        // ── Serveurs ───────────────────────────────────────────────
        $srvQ = $db->prepare('SELECT * FROM servers WHERE game_id = ? ORDER BY id');
        $srvQ->execute([$gameId]);
        $servers = $srvQ->fetchAll();

        // Chaleur totale = somme des puissances (kW) de tous les serveurs
        $totalHeat = 0.0;
        foreach ($servers as $sv) {
            $totalHeat += (float)(SRVTYPES[$sv['type']]['pwr'] ?? 0);
        }

        // ── Facteur de refroidissement ─────────────────────────────
        // Sans refroid : ~10 % HP/jour en moyenne (serveur mort en ~10 jours)
        $isOverheating = false;
        if ($totalHeat <= 0 || empty($servers)) {
            $coolingFactor = 1.0;
        } elseif ($totalCooling === 0) {
            $coolingFactor = 4.0;   // surchauffe critique — ~10 % HP/jour
            $isOverheating = true;
        } else {
            $ratio = $totalCooling / $totalHeat;
            if      ($ratio >= 1.0) { $coolingFactor = 0.30; }
            elseif  ($ratio >= 0.6) { $coolingFactor = 0.80; }
            elseif  ($ratio >= 0.3) { $coolingFactor = 1.50; $isOverheating = true; }
            else                    { $coolingFactor = 2.50; $isOverheating = true; }
        }

        $failures = [];
        foreach ($servers as $i => $sv) {
            if ($i < $maxMaint) {
                // Sous maintenance active
                $newHealth = min(100, $sv['health'] + 1.5);
                $active    = ($newHealth > 25) ? 1 : (int)$sv['active'];
            } elseif ($researched['SEC_3'] ?? false) {
                // Auto-réparation
                $newHealth = min(100, $sv['health'] + 0.4);
                $active    = ($newHealth > 25) ? 1 : (int)$sv['active'];
            } else {
                // Dégradation : recherche + refroidissement
                $dmg       = (mt_rand(0, 100) / 100) * 5.0 * $failChance * $coolingFactor;
                $newHealth = max(0, $sv['health'] - $dmg);
                $active    = (int)$sv['active'];

                if ($newHealth < 20 && $sv['active']) {
                    // UPS : chaque cellule = 12 % de chance de stabiliser (max 70 %)
                    if ($upsCells > 0 && mt_rand(0, 99) < min(70, $upsCells * 12)) {
                        $newHealth = 20.0; // UPS maintient le serveur en vie
                    } else {
                        $active     = 0;
                        $failures[] = SRVTYPES[$sv['type']]['name'];
                    }
                }
            }
            $db->prepare('UPDATE servers SET health = ?, active = ? WHERE id = ?')
               ->execute([$newHealth, $active, $sv['id']]);
        }

        return ['failures' => $failures, 'overheating' => $isOverheating];
    }
}
