<?php
/**
 * src/Room.php — Construction, démolition, déplacement et modification de salles
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';

class Room
{
    // ── Utilitaires cellules ──────────────────────────────────

    /** Retourne [[x,y], ...] pour une salle (cells JSON ou rectangle). */
    public static function getRoomCells(array $room): array
    {
        if (!empty($room['cells'])) {
            $decoded = json_decode($room['cells'], true);
            if (is_array($decoded)) return $decoded;
        }
        $cells = [];
        for ($cy = (int)$room['y']; $cy < (int)$room['y'] + (int)$room['h']; $cy++)
            for ($cx = (int)$room['x']; $cx < (int)$room['x'] + (int)$room['w']; $cx++)
                $cells[] = [$cx, $cy];
        return $cells;
    }

    /** Calcule la bounding-box et sérialise les cellules. */
    private static function cellsToBbox(array $cells): array
    {
        $xs = array_column($cells, 0);
        $ys = array_column($cells, 1);
        $minX = min($xs); $minY = min($ys);
        $maxX = max($xs); $maxY = max($ys);
        $w    = $maxX - $minX + 1;
        $h    = $maxY - $minY + 1;
        // Si la zone est un rectangle plein, pas besoin de stocker cells
        $isRect = count($cells) === $w * $h;
        return [
            'x'          => $minX,
            'y'          => $minY,
            'w'          => $w,
            'h'          => $h,
            'cell_count' => count($cells),
            'cells_json' => $isRect ? null : json_encode(array_values($cells)),
        ];
    }

    /** Vérifie que les cellules sont libres (hors grille exclus). */
    public static function canPlaceCells(int $gameId, array $cells, int $excludeId = 0): bool
    {
        foreach ($cells as [$cx, $cy]) {
            if ($cx < 0 || $cy < 0 || $cx >= GW || $cy >= GH) return false;
        }
        $db  = getDB();
        $sql = 'SELECT * FROM rooms WHERE game_id = ?' . ($excludeId ? ' AND id != ?' : '');
        $prm = $excludeId ? [$gameId, $excludeId] : [$gameId];
        $stmt = $db->prepare($sql);
        $stmt->execute($prm);

        $occupied = [];
        foreach ($stmt->fetchAll() as $r) {
            foreach (self::getRoomCells($r) as [$rx, $ry]) {
                $occupied["$rx,$ry"] = true;
            }
        }
        foreach ($cells as [$cx, $cy]) {
            if (isset($occupied["$cx,$cy"])) return false;
        }
        return true;
    }

    // ── Construction ──────────────────────────────────────────

    public static function canPlace(int $gameId, int $x, int $y, int $w, int $h): bool
    {
        if ($x < 0 || $y < 0 || $x + $w > GW || $y + $h > GH) return false;
        $cells = [];
        for ($cy = $y; $cy < $y + $h; $cy++)
            for ($cx = $x; $cx < $x + $w; $cx++)
                $cells[] = [$cx, $cy];
        return self::canPlaceCells($gameId, $cells);
    }

    public static function build(int $gameId, string $type, int $x, int $y, int $w, int $h): array
    {
        if (!array_key_exists($type, ROOMS)) {
            return ['success' => false, 'message' => 'Type de salle invalide.'];
        }
        $rt   = ROOMS[$type];
        $cost = $rt['cost'] + $w * $h * 450;

        $db     = getDB();
        $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
        $moneyQ->execute([$gameId]);
        $money  = (float)$moneyQ->fetchColumn();

        if ($money < $cost) {
            return ['success' => false, 'message' => 'Fonds insuffisants! Coût: ' . number_format($cost) . '$'];
        }
        if (!self::canPlace($gameId, $x, $y, $w, $h)) {
            return ['success' => false, 'message' => 'Emplacement occupé ou hors grille!'];
        }

        $db->prepare('INSERT INTO rooms (game_id, type, x, y, w, h, cells, cell_count) VALUES (?, ?, ?, ?, ?, ?, NULL, ?)')
           ->execute([$gameId, $type, $x, $y, $w, $h, $w * $h]);

        $db->prepare('UPDATE games SET money = money - ?, total_exp = total_exp + ? WHERE id = ?')
           ->execute([$cost, $cost, $gameId]);

        return ['success' => true, 'message' => $rt['name'] . ' construite! (' . number_format($cost) . '$)'];
    }

    // ── Démolition ────────────────────────────────────────────

    public static function demolish(int $gameId, int $roomId): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM rooms WHERE id = ? AND game_id = ?');
        $stmt->execute([$roomId, $gameId]);
        $room = $stmt->fetch();

        if (!$room) {
            return ['success' => false, 'message' => 'Salle introuvable.'];
        }

        $rt     = ROOMS[$room['type']];
        $cnt    = (int)($room['cell_count'] ?: $room['w'] * $room['h']);
        $refund = (int)floor(($rt['cost'] + $cnt * 450) * 0.4);

        $db->prepare('DELETE FROM rooms WHERE id = ? AND game_id = ?')
           ->execute([$roomId, $gameId]);

        $db->prepare('UPDATE games SET money = money + ? WHERE id = ?')
           ->execute([$refund, $gameId]);

        // Si c'est un Bureau, licencier les employés en surnombre
        $fired = [];
        if ($room['type'] === 'OFFICE') {
            $officeQ = $db->prepare("SELECT COALESCE(SUM(w*h),0) FROM rooms WHERE game_id = ? AND type = 'OFFICE'");
            $officeQ->execute([$gameId]);
            $maxEmp = 3 + (int)$officeQ->fetchColumn() * 4;

            $empQ = $db->prepare('SELECT id FROM employees WHERE game_id = ? ORDER BY id DESC');
            $empQ->execute([$gameId]);
            $employees = $empQ->fetchAll();

            $surplus = count($employees) - $maxEmp;
            for ($i = 0; $i < $surplus; $i++) {
                $db->prepare('DELETE FROM employees WHERE id = ?')->execute([$employees[$i]['id']]);
                $fired[] = $employees[$i]['id'];
            }
        }

        $msg = 'Salle démolie. Remboursement : ' . number_format($refund) . '$';
        if ($fired) $msg .= ' · ' . count($fired) . ' employé(s) licencié(s) (capacité dépassée).';
        return ['success' => true, 'message' => $msg, 'fired_employees' => $fired];
    }

    // ── Déplacement ───────────────────────────────────────────

    public static function move(int $gameId, int $roomId, array $newCells): array
    {
        if (empty($newCells)) return ['success' => false, 'message' => 'Aucune cellule fournie.'];

        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM rooms WHERE id = ? AND game_id = ?');
        $stmt->execute([$roomId, $gameId]);
        $room = $stmt->fetch();
        if (!$room) return ['success' => false, 'message' => 'Salle introuvable.'];

        // La forme doit être identique (même nombre de cellules)
        $oldCells = self::getRoomCells($room);
        if (count($newCells) !== count($oldCells)) {
            return ['success' => false, 'message' => 'Le déplacement ne doit pas changer la forme.'];
        }

        if (!self::canPlaceCells($gameId, $newCells, $roomId)) {
            return ['success' => false, 'message' => 'Emplacement occupé ou hors grille!'];
        }

        $bbox = self::cellsToBbox($newCells);
        $db->prepare('UPDATE rooms SET x=?, y=?, w=?, h=?, cells=?, cell_count=? WHERE id=?')
           ->execute([$bbox['x'], $bbox['y'], $bbox['w'], $bbox['h'], $bbox['cells_json'], $bbox['cell_count'], $roomId]);

        return ['success' => true, 'message' => 'Salle déplacée.'];
    }

    // ── Modification de forme ─────────────────────────────────

    public static function updateCells(int $gameId, int $roomId, array $newCells): array
    {
        if (empty($newCells)) return ['success' => false, 'message' => 'La salle doit avoir au moins 1 cellule.'];

        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM rooms WHERE id = ? AND game_id = ?');
        $stmt->execute([$roomId, $gameId]);
        $room = $stmt->fetch();
        if (!$room) return ['success' => false, 'message' => 'Salle introuvable.'];

        $oldCells = self::getRoomCells($room);
        $oldSet   = [];
        foreach ($oldCells as [$x, $y]) $oldSet["$x,$y"] = true;
        $newSet   = [];
        foreach ($newCells as [$x, $y]) $newSet["$x,$y"] = true;

        $added   = array_values(array_filter($newCells, fn($c) => !isset($oldSet["{$c[0]},{$c[1]}"])));
        $removed = array_values(array_filter($oldCells, fn($c) => !isset($newSet["{$c[0]},{$c[1]}"])));

        // Vérif hors-grille
        foreach ($newCells as [$cx, $cy]) {
            if ($cx < 0 || $cy < 0 || $cx >= GW || $cy >= GH) {
                return ['success' => false, 'message' => 'Hors grille!'];
            }
        }

        // Vérif chevauchement pour les cellules ajoutées seulement
        if (!empty($added) && !self::canPlaceCells($gameId, $added, $roomId)) {
            return ['success' => false, 'message' => 'Emplacement occupé!'];
        }

        $moneyCost = count($added)   * 450;
        $moneyGain = count($removed) * 180;
        $netCost   = $moneyCost - $moneyGain;

        if ($netCost > 0) {
            $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
            $moneyQ->execute([$gameId]);
            $money = (float)$moneyQ->fetchColumn();
            if ($money < $netCost) {
                return ['success' => false, 'message' => 'Fonds insuffisants! Besoin: $' . number_format($netCost)];
            }
        }

        $bbox = self::cellsToBbox($newCells);
        $db->prepare('UPDATE rooms SET x=?, y=?, w=?, h=?, cells=?, cell_count=? WHERE id=?')
           ->execute([$bbox['x'], $bbox['y'], $bbox['w'], $bbox['h'], $bbox['cells_json'], $bbox['cell_count'], $roomId]);

        if ($netCost !== 0) {
            $db->prepare('UPDATE games SET money = money - ?, total_exp = total_exp + ? WHERE id = ?')
               ->execute([$netCost, max(0, $netCost), $gameId]);
        }

        $msgs = [];
        if (!empty($added))   $msgs[] = '+' . count($added)   . ' cellule(s) (-$' . number_format($moneyCost) . ')';
        if (!empty($removed)) $msgs[] = '-' . count($removed) . ' cellule(s) (+$' . number_format($moneyGain) . ' remb.)';
        return ['success' => true, 'message' => 'Forme mise à jour. ' . implode(', ', $msgs)];
    }
}
