<?php
/** api/finance.php — POST: actions financières (loan / repay) */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Finance.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {
    case 'loan':
        $result = Finance::takeLoan($gameId, (float)($body['amount'] ?? 0));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'repay':
        $result = Finance::repayLoan(
            $gameId,
            (int)  ($body['loan_id'] ?? 0),
            (float)($body['amount']  ?? 0)
        );
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
