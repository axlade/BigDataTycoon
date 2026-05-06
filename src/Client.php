<?php
/**
 * src/Client.php — Gestion des clients par abonnement + réputation
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';

class Client
{
    // ── Lecture ────────────────────────────────────────────────

    /** Clients actifs et à risque (pas churned). */
    public static function load(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM clients WHERE game_id = ? AND status != 'churned' ORDER BY id");
        $stmt->execute([$gameId]);
        $clients = [];
        foreach ($stmt->fetchAll() as $c) {
            $clients[] = self::hydrate($c);
        }
        return $clients;
    }

    /** Offres disponibles à signer. */
    public static function getOffers(int $gameId): array
    {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM client_offers WHERE game_id = ? ORDER BY min_rep, monthly_rev");
        $stmt->execute([$gameId]);
        $offers = [];
        foreach ($stmt->fetchAll() as $o) {
            $offers[] = [
                'id'           => (int)$o['id'],
                'name'         => $o['name'],
                'tier'         => $o['tier'],
                'required_cap' => (int)$o['required_cap'],
                'monthly_rev'  => (float)$o['monthly_rev'],
                'daily_rev'    => round((float)$o['monthly_rev'] / 30, 2),
                'min_rep'      => (int)$o['min_rep'],
            ];
        }
        return $offers;
    }

    // ── Actions ────────────────────────────────────────────────

    /** Signe un client (convertit une offre en abonnement actif). */
    public static function sign(int $gameId, int $offerId): array
    {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM client_offers WHERE id = ? AND game_id = ?");
        $stmt->execute([$offerId, $gameId]);
        $offer = $stmt->fetch();
        if (!$offer) return ['success' => false, 'message' => 'Offre introuvable.'];

        // Vérification réputation
        $gStmt = $db->prepare("SELECT reputation, day FROM games WHERE id = ?");
        $gStmt->execute([$gameId]);
        $game = $gStmt->fetch();
        if ((float)$game['reputation'] < (int)$offer['min_rep']) {
            return ['success' => false, 'message' => 'Réputation insuffisante (minimum ' . $offer['min_rep'] . '/100 requis).'];
        }

        // Conversion offre → client actif
        $db->prepare(
            "INSERT INTO clients (game_id, name, tier, required_cap, monthly_rev, satisfaction, joined_day, status)
             VALUES (?, ?, ?, ?, ?, 80.0, ?, 'active')"
        )->execute([$gameId, $offer['name'], $offer['tier'], $offer['required_cap'], $offer['monthly_rev'], (int)$game['day']]);

        $db->prepare("DELETE FROM client_offers WHERE id = ?")->execute([$offerId]);

        // Légère hausse de réputation
        $db->prepare("UPDATE games SET reputation = LEAST(100, reputation + 1.5) WHERE id = ?")
           ->execute([$gameId]);

        return ['success' => true, 'message' => $offer['name'] . ' est maintenant abonné! (+1.5 réputation)'];
    }

    /** Résilie un abonnement (pénalité réputation). */
    public static function cancel(int $gameId, int $clientId): array
    {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM clients WHERE id = ? AND game_id = ? AND status != 'churned'");
        $stmt->execute([$clientId, $gameId]);
        $client = $stmt->fetch();
        if (!$client) return ['success' => false, 'message' => 'Client introuvable.'];

        $db->prepare("UPDATE clients SET status = 'churned' WHERE id = ?")->execute([$clientId]);
        $db->prepare("UPDATE games SET reputation = GREATEST(0, reputation - 5.0) WHERE id = ?")
           ->execute([$gameId]);

        return ['success' => true, 'message' => 'Abonnement de ' . $client['name'] . ' résilié (-5 réputation).'];
    }

    // ── Tick journalier ────────────────────────────────────────

    /**
     * Met à jour la satisfaction de chaque client, génère les revenus,
     * gère les churns. Retourne les events, le revenu total et le delta réputation.
     */
    public static function tickDay(int $gameId, array $gameState): array
    {
        $db = getDB();

        $totalCap  = $gameState['stats']['total_cap'] ?? 0;
        $usedCap   = $gameState['stats']['used_cap']  ?? 0;
        $servers   = $gameState['servers'] ?? [];
        $avgHealth = empty($servers) ? 100.0
                   : array_sum(array_column($servers, 'health')) / count($servers);
        $failures  = count(array_filter($servers, fn($s) => !$s['active']));

        $stmt = $db->prepare("SELECT * FROM clients WHERE game_id = ? AND status != 'churned'");
        $stmt->execute([$gameId]);
        $rows = $stmt->fetchAll();

        $totalIncome = 0.0;
        $repDelta    = 0.0;
        $events      = [];

        foreach ($rows as $c) {
            $clientId     = (int)$c['id'];
            $name         = $c['name'];
            $satisfaction = (float)$c['satisfaction'];
            $dailyRev     = (float)$c['monthly_rev'] / 30;

            // ── Calcul delta satisfaction ──────────────────────
            $satDelta = 0.0;

            // Capacité disponible pour ce client
            $freeAfterContracts = $totalCap - $usedCap;
            if ($freeAfterContracts < $c['required_cap']) {
                $satDelta -= 5.0; // capacité insuffisante
            } else {
                $satDelta += 0.5;
            }

            // Santé des serveurs
            if ($avgHealth < 40)       $satDelta -= 3.0;
            elseif ($avgHealth < 70)   $satDelta -= 0.8;
            elseif ($avgHealth >= 85)  $satDelta += 0.4;

            // Pannes en cours
            if ($failures > 0) $satDelta -= min($failures * 1.5, 8.0);

            $satisfaction = max(0.0, min(100.0, $satisfaction + $satDelta));

            // ── Statut ─────────────────────────────────────────
            $status = $satisfaction >= 40 ? 'active' : 'at_risk';

            // ── Churn ─────────────────────────────────────────
            if ($satisfaction < 12.0) {
                $db->prepare("UPDATE clients SET status = 'churned', satisfaction = ? WHERE id = ?")
                   ->execute([$satisfaction, $clientId]);
                $repDelta -= 6.0;
                $events[] = ['type' => 'error', 'msg' => "📉 {$name} a résilié son abonnement! (satisfaction → 0%)"];
                continue;
            }

            // ── Mise à jour ────────────────────────────────────
            $db->prepare("UPDATE clients SET satisfaction = ?, status = ? WHERE id = ?")
               ->execute([$satisfaction, $status, $clientId]);

            // ── Revenus ────────────────────────────────────────
            $totalIncome += $dailyRev;

            // ── Impact réputation ──────────────────────────────
            if ($satisfaction >= 75)      $repDelta += 0.35;
            elseif ($satisfaction < 40)   $repDelta -= 0.8;
        }

        return ['events' => $events, 'income' => $totalIncome, 'rep_delta' => $repDelta];
    }

    // ── Génération d'offres ────────────────────────────────────

    public static function ensureOffers(int $gameId, float $reputation, int $totalCap): void
    {
        $db   = getDB();
        $stmt = $db->prepare("SELECT COUNT(*) FROM client_offers WHERE game_id = ?");
        $stmt->execute([$gameId]);
        $count = (int)$stmt->fetchColumn();
        if ($count >= 3) return;

        // Tiers disponibles selon réputation et capacité
        $tiers = ['SMALL'];
        if ($reputation >= 30 && $totalCap >= 60)  $tiers[] = 'MEDIUM';
        if ($reputation >= 55 && $totalCap >= 250) $tiers[] = 'LARGE';
        if ($reputation >= 75 && $totalCap >= 700) $tiers[] = 'HYPERSCALE';

        $pool = array_values(array_filter(CLIENT_POOL, fn($c) => in_array($c['tier'], $tiers)));
        if (empty($pool)) return;

        $ins = $db->prepare(
            "INSERT INTO client_offers (game_id, name, tier, required_cap, monthly_rev, min_rep)
             VALUES (?, ?, ?, ?, ?, ?)"
        );

        $added = 0;
        $tried = 0;
        while ($count + $added < 3 && $tried < 20) {
            $tmpl = $pool[array_rand($pool)];
            $ins->execute([$gameId, $tmpl['name'], $tmpl['tier'], $tmpl['required_cap'], $tmpl['monthly_rev'], $tmpl['min_rep']]);
            $added++;
            $tried++;
        }
    }

    // ── Réputation ─────────────────────────────────────────────

    /** Applique un delta de réputation (positif ou négatif), clampé [0,100]. */
    public static function applyReputation(int $gameId, float $delta): void
    {
        if ($delta == 0) return;
        $sql = $delta > 0
            ? "UPDATE games SET reputation = LEAST(100, reputation + ?) WHERE id = ?"
            : "UPDATE games SET reputation = GREATEST(0, reputation + ?) WHERE id = ?";
        getDB()->prepare($sql)->execute([$delta, $gameId]);
    }

    /**
     * Lance une campagne de relations publiques pour booster la réputation.
     * Tiers : 'small' (+10 rep, $8k) | 'medium' (+25 rep, $22k) | 'large' (+50 rep, $50k)
     */
    public static function prCampaign(int $gameId, string $size): array
    {
        $tiers = [
            'small'  => ['cost' => 8000,  'rep' => 10, 'label' => 'Communiqué de Presse'],
            'medium' => ['cost' => 22000, 'rep' => 25, 'label' => 'Campagne Médias'],
            'large'  => ['cost' => 50000, 'rep' => 50, 'label' => 'Campagne Nationale'],
        ];
        if (!isset($tiers[$size])) {
            return ['success' => false, 'message' => 'Campagne inconnue.'];
        }
        $t  = $tiers[$size];
        $db = getDB();

        $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
        $moneyQ->execute([$gameId]);
        if ((float)$moneyQ->fetchColumn() < $t['cost']) {
            return ['success' => false, 'message' => 'Fonds insuffisants! Coût: ' . number_format($t['cost']) . '$'];
        }

        $db->prepare('UPDATE games SET money = money - ?, total_exp = total_exp + ? WHERE id = ?')
           ->execute([$t['cost'], $t['cost'], $gameId]);
        self::applyReputation($gameId, $t['rep']);

        return ['success' => true, 'message' => '📣 ' . $t['label'] . ' lancée! +' . $t['rep'] . ' réputation'];
    }

    /** Récupère la réputation actuelle. */
    public static function getReputation(int $gameId): float
    {
        $stmt = getDB()->prepare("SELECT reputation FROM games WHERE id = ?");
        $stmt->execute([$gameId]);
        return (float)($stmt->fetchColumn() ?? 50.0);
    }

    // ── Hydratation ────────────────────────────────────────────

    private static function hydrate(array $c): array
    {
        return [
            'id'           => (int)$c['id'],
            'name'         => $c['name'],
            'tier'         => $c['tier'],
            'required_cap' => (int)$c['required_cap'],
            'monthly_rev'  => (float)$c['monthly_rev'],
            'daily_rev'    => round((float)$c['monthly_rev'] / 30, 2),
            'satisfaction' => (float)$c['satisfaction'],
            'joined_day'   => (int)$c['joined_day'],
            'status'       => $c['status'],
        ];
    }
}
