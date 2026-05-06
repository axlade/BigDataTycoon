<?php
/**
 * src/Contract.php — Acceptation et rupture de contrats clients
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../src/Game.php';

class Contract
{
    /** Accepte un contrat disponible si la capacité est suffisante. */
    public static function accept(int $gameId, int $contractId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM contracts WHERE id = ? AND game_id = ? AND is_available = 1');
        $stmt->execute([$contractId, $gameId]);
        $c    = $stmt->fetch();
        if (!$c) return ['success' => false, 'message' => 'Contrat introuvable.'];

        // Vérification Salle Électrique
        $powerQ = $db->prepare("SELECT COUNT(*) FROM rooms WHERE game_id = ? AND type = 'POWER'");
        $powerQ->execute([$gameId]);
        if (!(int)$powerQ->fetchColumn()) {
            return ['success' => false, 'message' => 'Une Salle Électrique est requise pour les contrats.'];
        }

        // Vérification capacité libre
        $state   = Game::getState($gameId);
        $freeCap = $state['stats']['total_cap'] - $state['stats']['used_cap'];
        if ($freeCap < $c['cap']) {
            return [
                'success' => false,
                'message' => 'Capacité insuffisante! Besoin: ' . $c['cap'] . ' UC, libre: ' . $freeCap . ' UC',
            ];
        }

        $db->prepare('UPDATE contracts SET is_available = 0 WHERE id = ?')->execute([$contractId]);
        return ['success' => true, 'message' => 'Contrat accepté: ' . $c['name'] . ' (+' . number_format($c['pay']) . '$/j)'];
    }

    /** Rompt un contrat actif avec pénalité financière. */
    public static function break(int $gameId, int $contractId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM contracts WHERE id = ? AND game_id = ? AND is_available = 0');
        $stmt->execute([$contractId, $gameId]);
        $c    = $stmt->fetch();
        if (!$c) return ['success' => false, 'message' => 'Contrat actif introuvable.'];

        $db->prepare('DELETE FROM contracts WHERE id = ?')->execute([$contractId]);
        $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')->execute([$c['penalty'], $gameId]);

        return ['success' => true, 'message' => 'Contrat rompu! Pénalité: ' . number_format($c['penalty']) . '$'];
    }

    /** Décrémente les jours restants et supprime les contrats expirés. Retourne les noms expirés. */
    public static function tickDay(int $gameId): array
    {
        $db   = getDB();
        $db->prepare('UPDATE contracts SET days_left = days_left - 1 WHERE game_id = ? AND is_available = 0')
           ->execute([$gameId]);

        $expQ = $db->prepare('SELECT name FROM contracts WHERE game_id = ? AND is_available = 0 AND days_left <= 0');
        $expQ->execute([$gameId]);
        $expired = $expQ->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($expired)) {
            $db->prepare('DELETE FROM contracts WHERE game_id = ? AND is_available = 0 AND days_left <= 0')
               ->execute([$gameId]);
        }

        return $expired;
    }
}
