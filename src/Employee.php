<?php
/**
 * src/Employee.php — Embauche, licenciement et déplacements
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';

class Employee
{
    private static array $FNAMES = ['Alex','Sam','Jordan','Taylor','Morgan','Casey','Riley','Avery','Quinn','Blake','Léa','Noah','Emma','Lucas','Inès','Hugo','Chloé','Liam'];
    private static array $LNAMES = ['Martin','Dupont','Bernard','Petit','Robert','Simon','Laurent','Michel','Morin','Lefebvre','Roux','Garcia','Durand','Leroy'];

    /** Embauche un employé si le quota de bureaux le permet. */
    public static function hire(int $gameId, string $type): array
    {
        if (!array_key_exists($type, EMPTYPES)) {
            return ['success' => false, 'message' => "Type d'employé invalide."];
        }
        $et = EMPTYPES[$type];
        $db = getDB();

        // Quota : 3 de base + 4 par cellule de Bureau
        $officeQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'OFFICE'");
        $officeQ->execute([$gameId]);
        $officeCells = (int)$officeQ->fetchColumn();
        $maxEmp      = 3 + $officeCells * 4;

        $empQ = $db->prepare('SELECT COUNT(*) FROM employees WHERE game_id = ?');
        $empQ->execute([$gameId]);
        if ((int)$empQ->fetchColumn() >= $maxEmp) {
            return ['success' => false, 'message' => "Maximum atteint! Construisez un Bureau pour plus d'employés."];
        }

        // Position initiale dans une salle aléatoire
        $roomQ = $db->prepare('SELECT * FROM rooms WHERE game_id = ? ORDER BY RAND() LIMIT 1');
        $roomQ->execute([$gameId]);
        $room  = $roomQ->fetch();
        $px    = $room ? ($room['x'] + mt_rand(0, ($room['w'] - 1) * 10) / 10) : 2.0;
        $py    = $room ? ($room['y'] + mt_rand(0, ($room['h'] - 1) * 10) / 10) : 2.0;

        $name = self::$FNAMES[array_rand(self::$FNAMES)] . ' ' . self::$LNAMES[array_rand(self::$LNAMES)];

        $db->prepare(
            'INSERT INTO employees (game_id, type, name, salary, pos_x, pos_y) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$gameId, $type, $name, $et['salary'], $px, $py]);

        return ['success' => true, 'message' => $name . ' embauché(e) comme ' . $et['name'] . '!'];
    }

    /** Licencie un employé. */
    public static function fire(int $gameId, int $empId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT id FROM employees WHERE id = ? AND game_id = ?');
        $stmt->execute([$empId, $gameId]);
        if (!$stmt->fetch()) {
            return ['success' => false, 'message' => 'Employé introuvable.'];
        }

        $db->prepare('DELETE FROM employees WHERE id = ?')->execute([$empId]);
        return ['success' => true, 'message' => 'Employé licencié.'];
    }

    /** Met à jour la position d'un employé (depuis le client). */
    public static function updatePosition(int $gameId, int $empId, float $x, float $y): void
    {
        getDB()->prepare('UPDATE employees SET pos_x = ?, pos_y = ? WHERE id = ? AND game_id = ?')
               ->execute([$x, $y, $empId, $gameId]);
    }

    /**
     * Met à jour le bonheur de tous les employés.
     * Retourne les événements (démissions éventuelles).
     */
    public static function tickHappiness(int $gameId): array
    {
        $db     = getDB();
        $events = [];

        // Capacité bureaux : 3 de base + 4 par cellule OFFICE
        $officeQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'OFFICE'");
        $officeQ->execute([$gameId]);
        $officeCells   = (int)$officeQ->fetchColumn();
        $officeCapacity = 3 + $officeCells * 4;

        $empQ = $db->prepare('SELECT COUNT(*) FROM employees WHERE game_id = ?');
        $empQ->execute([$gameId]);
        $empCount = (int)$empQ->fetchColumn();

        $overcrowding = max(0, $empCount - $officeCapacity);

        if ($overcrowding > 0) {
            // Sureffectif : malus proportionnel (max −8/jour)
            $malus = min(8, 2 + $overcrowding);
            $db->prepare('UPDATE employees SET happiness = GREATEST(10, happiness - ?) WHERE game_id = ?')
               ->execute([$malus, $gameId]);
        } else {
            // Bureaux suffisants : +3 bonheur/jour
            $db->prepare('UPDATE employees SET happiness = LEAST(100, happiness + 3) WHERE game_id = ?')
               ->execute([$gameId]);
        }

        // Démissions : employés opérationnels avec bonheur ≤ 15 → 20 % de chance/jour
        $quitQ = $db->prepare(
            "SELECT id, name FROM employees
             WHERE game_id = ? AND happiness <= 15
               AND type IN ('TECHNICIAN','SECURITY','NETADMIN','DEVOPS')"
        );
        $quitQ->execute([$gameId]);
        foreach ($quitQ->fetchAll() as $emp) {
            if (mt_rand(1, 100) <= 20) {
                $db->prepare('DELETE FROM employees WHERE id = ?')->execute([$emp['id']]);
                $events[] = ['type' => 'warning', 'msg' => '😤 ' . $emp['name'] . ' a démissionné (bonheur critique) !'];
            }
        }

        return $events;
    }
}
