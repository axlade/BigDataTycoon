<?php
/**
 * src/Competitor.php — Gestion des concurrents IA et attaques
 */

class Competitor
{
    /** Nombre de clients de départ par niveau. */
    private static function initClients(string $level): int
    {
        return match ($level) {
            'WEAK'   => rand(3, 6),
            'NORMAL' => rand(7, 12),
            'STRONG' => rand(13, 20),
            'GENIUS' => rand(22, 35),
            default  => 5,
        };
    }

    /** Calcule la valorisation d'un concurrent à partir de ses stats. */
    public static function computeValuation(float $power, float $money, int $clientCount, int $techLevel): float
    {
        return round(
            $power       * 1800.0
            + $money     * 0.35
            + $clientCount * 7000.0
            + $techLevel * 12000.0
        );
    }

    /**
     * Initialiser les concurrents pour une nouvelle partie
     */
    public static function initCompetitors(int $gameId): void
    {
        $db = getDB();

        $competitors = [
            ['name' => 'TechCorp International', 'level' => 'NORMAL', 'power' => 55.0],
            ['name' => 'CloudMax Systems',        'level' => 'WEAK',   'power' => 35.0],
            ['name' => 'Quantum Servers Inc',     'level' => 'STRONG', 'power' => 70.0],
            ['name' => 'DataFlow Networks',       'level' => 'NORMAL', 'power' => 50.0],
        ];

        foreach ($competitors as $comp) {
            $money = match ($comp['level']) {
                'WEAK'   => 30000.0,
                'STRONG' => 80000.0,
                default  => 50000.0,
            };
            $clients   = self::initClients($comp['level']);
            $valuation = self::computeValuation($comp['power'], $money, $clients, 0);

            $db->prepare(
                'INSERT INTO competitors
                    (game_id, name, level, power, reputation, money, client_count, valuation, created_day)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([$gameId, $comp['name'], $comp['level'], $comp['power'], 50.0, $money, $clients, $valuation]);
        }
    }

    /**
     * Tick quotidien des concurrents (attaques, innovations)
     */
    public static function tickDay(int $gameId): array
    {
        $db = getDB();
        $events = [];

        $compStmt = $db->prepare('SELECT * FROM competitors WHERE game_id = ? AND status = "active"');
        $compStmt->execute([$gameId]);
        $competitors = $compStmt->fetchAll();

        // Récupérer le jour courant
        $dayStmt = $db->prepare('SELECT day FROM games WHERE id = ?');
        $dayStmt->execute([$gameId]);
        $currentDay = (int)$dayStmt->fetchColumn();

        // Probabilité d'attaque : 1/20 par jour = ~5 %/jour + cooldown min 12 jours
        $eligibleAttackers = array_values(array_filter($competitors, fn($c) =>
            ((int)$currentDay - (int)$c['last_attack_day']) >= 12
        ));
        if (rand(1, 20) === 1 && !empty($eligibleAttackers)) {
            $attacker = $eligibleAttackers[array_rand($eligibleAttackers)];
            $attack   = self::chooseAttack($gameId, $attacker);

            if ($attack) {
                $events[] = self::executeAttack($gameId, $attacker, $attack, $currentDay);
            }
        }

        // Innovations occasionnelles (réduit notre réputation relative)
        foreach ($competitors as $comp) {
            if (rand(1, 100) <= 2) {  // 2% de chance par concurrent par jour
                $innovation = self::createInnovation($gameId, $comp, $currentDay);
                if ($innovation) {
                    $events[] = $innovation;
                }
            }
        }

        // Évolution des clients et de la valorisation des concurrents
        foreach ($competitors as $comp) {
            $clientDelta = 0;
            // 20% chance de gagner un client, 8% d'en perdre un
            if (rand(1, 100) <= 20) $clientDelta++;
            if (rand(1, 100) <= 8)  $clientDelta--;
            $newClients   = max(0, (int)$comp['client_count'] + $clientDelta);
            $newValuation = self::computeValuation(
                (float)$comp['power'],
                (float)$comp['money'],
                $newClients,
                (int)$comp['technology_level']
            );
            $db->prepare(
                'UPDATE competitors SET client_count = ?, valuation = ? WHERE id = ?'
            )->execute([$newClients, $newValuation, $comp['id']]);
        }

        return $events;
    }

    /**
     * Racheter un concurrent : le joueur acquiert ses parts de marché.
     *
     * Le coût est la valorisation actuelle du concurrent.
     * En retour : suppression du concurrent, bonus réputation, et ajout
     * d'un lot d'offres clients issus de son portefeuille.
     */
    public static function acquire(int $gameId, int $competitorId): array
    {
        $db = getDB();

        // Récupérer le concurrent
        $stmt = $db->prepare(
            'SELECT * FROM competitors WHERE id = ? AND game_id = ? AND status = "active"'
        );
        $stmt->execute([$competitorId, $gameId]);
        $comp = $stmt->fetch();
        if (!$comp) {
            return ['success' => false, 'message' => 'Concurrent introuvable ou déjà acquis.'];
        }

        $valuation   = (float)$comp['valuation'];
        $clientCount = (int)$comp['client_count'];

        // Vérifier les fonds du joueur
        $gStmt = $db->prepare('SELECT money, reputation, day FROM games WHERE id = ?');
        $gStmt->execute([$gameId]);
        $game = $gStmt->fetch();
        if ((float)$game['money'] < $valuation) {
            return [
                'success' => false,
                'message' => 'Fonds insuffisants. Coût d\'acquisition : $' . number_format($valuation, 0, ',', ' ') . '.',
            ];
        }

        // Déduire le coût
        $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')
           ->execute([$valuation, $gameId]);

        // Marquer le concurrent comme acquis
        $db->prepare('UPDATE competitors SET status = "defeated" WHERE id = ?')
           ->execute([$competitorId]);

        // Bonus réputation (proportionnel au niveau)
        $repBonus = match ($comp['level']) {
            'WEAK'   => 3.0,
            'NORMAL' => 6.0,
            'STRONG' => 10.0,
            'GENIUS' => 15.0,
            default  => 5.0,
        };
        $db->prepare('UPDATE games SET reputation = LEAST(100, reputation + ?) WHERE id = ?')
           ->execute([$repBonus, $gameId]);

        // Convertir une partie des clients en offres (max 3, min 1)
        $offerCount = max(1, min(3, (int)ceil($clientCount * 0.25)));
        self::injectAcquiredOffers($gameId, $comp, $offerCount, (int)$game['day']);

        return [
            'success' => true,
            'message' => sprintf(
                '🏆 %s racheté pour $%s! +%s réputation. %d offre(s) clients récupérée(s).',
                $comp['name'],
                number_format($valuation, 0, ',', ' '),
                $repBonus,
                $offerCount
            ),
        ];
    }

    /**
     * Injecte des offres clients provenant du portefeuille du concurrent racheté.
     */
    private static function injectAcquiredOffers(int $gameId, array $comp, int $count, int $day): void
    {
        $db = getDB();

        // Choisir le tier des offres selon le niveau du concurrent
        $tier = match ($comp['level']) {
            'WEAK'   => 'SMALL',
            'NORMAL' => 'MEDIUM',
            'STRONG' => 'LARGE',
            'GENIUS' => 'HYPERSCALE',
            default  => 'SMALL',
        };

        require_once __DIR__ . '/../config/constants.php';
        $pool = array_values(array_filter(CLIENT_POOL, fn($c) => $c['tier'] === $tier));
        if (empty($pool)) return;

        $ins = $db->prepare(
            'INSERT INTO client_offers (game_id, name, tier, required_cap, monthly_rev, min_rep)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        for ($i = 0; $i < $count; $i++) {
            $tmpl = $pool[array_rand($pool)];
            // Offre légèrement bonifiée (+10% revenus) pour récompenser l'acquisition
            $ins->execute([
                $gameId,
                '[Acquis] ' . $tmpl['name'],
                $tmpl['tier'],
                $tmpl['required_cap'],
                round($tmpl['monthly_rev'] * 1.10),
                0, // réputation requise à 0 : déjà méritée
            ]);
        }
    }

    /**
     * Choisir le type d'attaque basé sur la stratégie du concurrent
     */
    private static function chooseAttack(int $gameId, array $competitor): ?string
    {
        $db = getDB();
        
        // Récupérer l'état du joueur
        $playerStmt = $db->prepare('SELECT money, reputation FROM games WHERE id = ?');
        $playerStmt->execute([$gameId]);
        $player = $playerStmt->fetch();

        $power = $competitor['power'];
        $playerMoney = $player['money'];

        // Stratégie basée sur le pouvoir et la richesse du joueur
        if ($power > 70 && $playerMoney > 50000) {
            // Attaque forte si on est riche
            $attacks = ['HACK', 'STEAL_CONTRACT', 'SABOTAGE'];
        } elseif ($power > 50) {
            $attacks = ['HACK', 'REPUTATION_SMEAR', 'INNOVATION'];
        } else {
            $attacks = ['REPUTATION_SMEAR', 'INNOVATION'];
        }

        $weights = [
            'HACK' => 30,
            'STEAL_CONTRACT' => 35,
            'INNOVATION' => 15,
            'SABOTAGE' => 15,
            'REPUTATION_SMEAR' => 5,
        ];

        $totalWeight = 0;
        $chosen = null;

        foreach ($attacks as $attack) {
            $totalWeight += $weights[$attack] ?? 10;
        }

        $rand = rand(1, $totalWeight);
        $sum = 0;

        foreach ($attacks as $attack) {
            $sum += $weights[$attack] ?? 10;
            if ($rand <= $sum) {
                $chosen = $attack;
                break;
            }
        }

        return $chosen ?? $attacks[0];
    }

    /**
     * Exécuter une attaque (insertion en pending, impact appliqué plus tard)
     */
    private static function executeAttack(int $gameId, array $competitor, string $attackType, int $currentDay): array
    {
        $db = getDB();
        $cost = 0;
        $targetId = null;
        $impactType = 'money';
        $msg = '';

        switch ($attackType) {
            case 'HACK':
                // Piratage : demander au joueur de payer ou jouer un mini-jeu
                $cost = rand(2000, 8000);
                $impactType = 'hack';
                $msg = "🔓 {$competitor['name']} tente de vous pirater!";
                break;

            case 'STEAL_CONTRACT':
                // Voler un contrat (impact différé)
                $contractStmt = $db->prepare(
                    'SELECT id, pay FROM contracts WHERE game_id = ? AND is_available = 0 ORDER BY RAND() LIMIT 1'
                );
                $contractStmt->execute([$gameId]);
                $contract = $contractStmt->fetch();

                if ($contract) {
                    $targetId = $contract['id'];
                    $cost = $contract['pay'] * 2;
                    $msg = "📋 {$competitor['name']} tente de voler un de vos contrats!";
                    $impactType = 'contract';
                }
                break;

            case 'SABOTAGE':
                // Sabotage d'employé ou serveur (impact différé)
                $serverStmt = $db->prepare(
                    'SELECT id FROM servers WHERE game_id = ? ORDER BY RAND() LIMIT 1'
                );
                $serverStmt->execute([$gameId]);
                $server = $serverStmt->fetch();

                if ($server) {
                    $targetId = $server['id'];
                    $cost = 3000;
                    $msg = "⚙️ {$competitor['name']} tente de saboter un de vos serveurs!";
                    $impactType = 'health';
                }
                break;

            case 'REPUTATION_SMEAR':
                // Campagne de diffamation (impact différé)
                $cost = 1500;
                $msg = "📢 {$competitor['name']} lance une campagne de diffamation!";
                $impactType = 'reputation';
                break;

            case 'INNOVATION':
                // Devrait être géré par createInnovation
                return ['type' => 'info', 'msg' => ''];
        }

        if ($cost > 0 || $impactType !== '') {
            // Insérer l'attaque en pending (impact appliqué lors de la résolution)
            $db->prepare(
                'INSERT INTO competitor_attacks (game_id, competitor_id, attack_type, target_id, impact, 
                                                  day_triggered, status, cost_to_player, day_resolved)
                 VALUES (?, ?, ?, ?, ?, ?, "pending", ?, NULL)'
            )->execute([
                $gameId,
                $competitor['id'],
                $attackType,
                $targetId,
                $impactType,
                $currentDay,
                $cost
            ]);

            // Mettre à jour le cooldown d'attaque
            $db->prepare('UPDATE competitors SET last_attack_day = ? WHERE id = ?')
               ->execute([$currentDay, $competitor['id']]);

            return ['type' => 'attack_alert', 'msg' => $msg, 'attack_id' => $db->lastInsertId(), 'competitor' => $competitor['name'], 'attack_type' => $attackType, 'cost' => $cost];
        }

        return ['type' => 'info', 'msg' => ''];
    }

    /**
     * Créer une innovation du concurrent
     */
    private static function createInnovation(int $gameId, array $competitor, int $currentDay): ?array
    {
        $db = getDB();

        $innovations = [
            'processeur-quantique-v' . $competitor['technology_level'],
            'ai-autonome',
            'virt-cloud-hyperscale',
            'refroid-IA-optimisé',
            'gpu-massif-parallele',
            'edge-computing-decentralisé',
        ];

        $innovation = $innovations[array_rand($innovations)];

        $db->prepare(
            'INSERT INTO competitor_innovations (game_id, competitor_id, innovation_name, day_created, 
                                                  effect, player_reputation_hit)
             VALUES (?, ?, ?, ?, ?, -3.0)'
        )->execute([
            $gameId,
            $competitor['id'],
            $innovation,
            $currentDay,
            'Technologie avancée qui les rend plus compétitifs'
        ]);

        $db->prepare('UPDATE competitors SET technology_level = technology_level + 1 WHERE id = ?')
           ->execute([$competitor['id']]);

        return [
            'type' => 'info',
            'msg' => "🧬 {$competitor['name']} a créé une nouvelle innovation: {$innovation}"
        ];
    }

    /**
     * Obtenir les attaques en attente pour le joueur
     */
    public static function getPendingAttacks(int $gameId): array
    {
        $db = getDB();
        $stmt = $db->prepare(
            'SELECT a.*, c.name as competitor_name FROM competitor_attacks a
             JOIN competitors c ON a.competitor_id = c.id
             WHERE a.game_id = ? AND a.status = "pending"
             ORDER BY a.day_triggered DESC'
        );
        $stmt->execute([$gameId]);
        return $stmt->fetchAll();
    }

    /**
     * Obtenir les statistiques des concurrents
     */
    public static function getCompetitorStats(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT id, name, level, power, reputation, money, technology_level,
                    client_count, valuation, status
             FROM competitors
             WHERE game_id = ?
             ORDER BY power DESC'
        );
        $stmt->execute([$gameId]);
        $rows = [];
        foreach ($stmt->fetchAll() as $c) {
            $rows[] = [
                'id'               => (int)$c['id'],
                'name'             => $c['name'],
                'level'            => $c['level'],
                'power'            => (float)$c['power'],
                'reputation'       => (float)$c['reputation'],
                'money'            => (float)$c['money'],
                'technology_level' => (int)$c['technology_level'],
                'client_count'     => (int)$c['client_count'],
                'valuation'        => (float)$c['valuation'],
                'status'           => $c['status'],
            ];
        }
        return $rows;
    }

    /**
     * Défendre contre une attaque par mini-jeu
     */
    public static function defendWithMiniGame(int $gameId, int $attackId, int $score): array
    {
        $db = getDB();
        
        $attackStmt = $db->prepare('SELECT * FROM competitor_attacks WHERE id = ? AND game_id = ?');
        $attackStmt->execute([$attackId, $gameId]);
        $attack = $attackStmt->fetch();

        if (!$attack) {
            return ['success' => false, 'msg' => 'Attaque non trouvée'];
        }

        // Score >= 60 = succès (défense réussie)
        $success = $score >= 60;
        
        if ($success) {
            // Défense réussie - attaque annulée
            $db->prepare('UPDATE competitor_attacks SET status = "defended", mini_game_score = ? WHERE id = ?')
               ->execute([$score, $attackId]);
            
            return [
                'success' => true,
                'msg' => '✅ Défense réussie! Vous avez repoussé l\'attaque.',
                'reward' => 500
            ];
        } else {
            // Défense échouée - perte complète
            $cost = $attack['cost_to_player'];
            $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')
               ->execute([$cost, $gameId]);
            $db->prepare('UPDATE competitor_attacks SET status = "active", mini_game_score = ? WHERE id = ?')
               ->execute([$score, $attackId]);

            return [
                'success' => false,
                'msg' => "❌ Défense échouée! Vous avez perdu " . number_format($cost, 0, ',', ' ') . "$",
                'cost' => $cost
            ];
        }
    }

    /**
     * Payer pour se défendre contre une attaque
     */
    public static function defendWithPayment(int $gameId, int $attackId): array
    {
        $db = getDB();
        
        $attackStmt = $db->prepare('SELECT cost_to_player FROM competitor_attacks WHERE id = ? AND game_id = ?');
        $attackStmt->execute([$attackId, $gameId]);
        $attack = $attackStmt->fetch();

        if (!$attack) {
            return ['success' => false, 'msg' => 'Attaque non trouvée'];
        }

        $cost = $attack['cost_to_player'];
        
        $gameStmt = $db->prepare('SELECT money FROM games WHERE id = ?');
        $gameStmt->execute([$gameId]);
        $money = (float)$gameStmt->fetchColumn();

        if ($money < $cost) {
            return ['success' => false, 'msg' => 'Fonds insuffisants pour cette rançon'];
        }

        $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')
           ->execute([$cost, $gameId]);
        $db->prepare('UPDATE competitor_attacks SET status = "defended", defense_choice = "pay" WHERE id = ?')
           ->execute([$attackId]);

        return [
            'success' => true,
            'msg' => "💰 Rançon payée: " . number_format($cost, 0, ',', ' ') . "$. Attaque neutralisée.",
            'cost' => $cost
        ];
    }

    /**
     * Résoudre automatiquement une attaque (timeout - impact appliqué)
     */
    public static function autoResolveAttack(int $gameId, int $attackId): array
    {
        $db = getDB();
        
        $attackStmt = $db->prepare('SELECT * FROM competitor_attacks WHERE id = ? AND game_id = ? AND status = "pending"');
        $attackStmt->execute([$attackId, $gameId]);
        $attack = $attackStmt->fetch();

        if (!$attack) {
            return ['success' => false, 'msg' => 'Attaque déjà résolue ou non trouvée'];
        }

        $impactType = $attack['impact'];
        $cost = $attack['cost_to_player'];
        $targetId = $attack['target_id'];

        $msg = '';
        $appliedImpact = 0;

        switch ($impactType) {
            case 'hack':
                // Déduction d'argent
                $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')
                   ->execute([$cost, $gameId]);
                $msg = "🔓 Attaque de piratage réussie! Perte de " . number_format($cost, 0, ',', ' ') . "$";
                $appliedImpact = $cost;
                break;

            case 'contract':
                // Contrat volé
                if ($targetId) {
                    $db->prepare('UPDATE contracts SET is_available = 1 WHERE id = ?')
                       ->execute([$targetId]);
                }
                $msg = "📋 Contrat volé par le concurrent!";
                break;

            case 'health':
                // Serveur endommagé
                if ($targetId) {
                    $db->prepare('UPDATE servers SET health = GREATEST(0, health - 30) WHERE id = ?')
                       ->execute([$targetId]);
                }
                $msg = "⚙️ Serveur saboté! Santé réduite de 30%";
                break;

            case 'reputation':
                // Réputation réduite
                $db->prepare('UPDATE games SET reputation = GREATEST(0, reputation - 5) WHERE id = ?')
                   ->execute([$gameId]);
                $msg = "📢 Campagne de diffamation réussie! Réputation -5";
                $appliedImpact = 5;
                break;
        }

        // Marquer l'attaque comme active (réussie)
        $db->prepare('UPDATE competitor_attacks SET status = "active", day_resolved = (SELECT day FROM games WHERE id = ?) WHERE id = ?')
           ->execute([$gameId, $attackId]);

        return [
            'success' => true,
            'msg' => $msg,
            'impact_type' => $impactType,
            'applied_impact' => $appliedImpact
        ];
    }
}
