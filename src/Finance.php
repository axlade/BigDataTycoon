<?php
/**
 * src/Finance.php — Prêts bancaires et remboursements
 */

require_once __DIR__ . '/../config/db.php';

class Finance
{
    /** Souscrit un nouveau prêt (5%/mois). */
    public static function takeLoan(int $gameId, float $amount): array
    {
        if ($amount < 5000 || $amount > 500000) {
            return ['success' => false, 'message' => 'Montant valide: 5 000$ – 500 000$'];
        }

        $dailyInterest = $amount * 0.05 / 30;
        $db = getDB();
        $db->prepare('INSERT INTO loans (game_id, amount, remaining, daily_interest) VALUES (?, ?, ?, ?)')
           ->execute([$gameId, $amount, $amount, $dailyInterest]);

        $db->prepare('UPDATE games SET money = money + ? WHERE id = ?')
           ->execute([$amount, $gameId]);

        return ['success' => true, 'message' => 'Prêt de ' . number_format($amount) . '$ accordé! (5%/mois)'];
    }

    /** Rembourse tout ou partie d'un prêt. */
    public static function repayLoan(int $gameId, int $loanId, float $amount): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM loans WHERE id = ? AND game_id = ?');
        $stmt->execute([$loanId, $gameId]);
        $loan = $stmt->fetch();
        if (!$loan) return ['success' => false, 'message' => 'Prêt introuvable.'];

        $moneyQ = $db->prepare('SELECT money FROM games WHERE id = ?');
        $moneyQ->execute([$gameId]);
        $money  = (float)$moneyQ->fetchColumn();

        $pay = min($amount, $loan['remaining'], $money);
        if ($pay <= 0) return ['success' => false, 'message' => 'Fonds insuffisants!'];

        $db->prepare('UPDATE games SET money = money - ? WHERE id = ?')->execute([$pay, $gameId]);

        $remaining = $loan['remaining'] - $pay;
        if ($remaining <= 1) {
            $db->prepare('DELETE FROM loans WHERE id = ?')->execute([$loanId]);
            return ['success' => true, 'message' => 'Prêt intégralement remboursé! 🎉'];
        }

        $db->prepare('UPDATE loans SET remaining = ? WHERE id = ?')->execute([$remaining, $loanId]);
        return ['success' => true, 'message' => 'Remboursé: ' . number_format($pay) . '$. Reste: ' . number_format($remaining) . '$'];
    }

    /** Applique les intérêts quotidiens sur tous les prêts actifs. */
    public static function tickDay(int $gameId): void
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM loans WHERE game_id = ?');
        $stmt->execute([$gameId]);
        $loans = $stmt->fetchAll();

        $totalInterest = 0.0;
        foreach ($loans as $l) {
            $interest   = $l['remaining'] * 0.05 / 30;
            $totalInterest += $interest;
            $db->prepare('UPDATE loans SET remaining = remaining + ? WHERE id = ?')
               ->execute([$interest, $l['id']]);
        }

        if ($totalInterest > 0) {
            // Les intérêts ne sont pas débités directement mais capitalisés dans le remaining
            // Le paiement réel se fait via les dépenses du tick
        }
    }
}
