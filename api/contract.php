<?php
/** api/contract.php — POST: actions sur les contrats (accept / break) */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Contract.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {
    case 'accept':
        $result = Contract::accept($gameId, (int)($body['contract_id'] ?? 0));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'break':
        $result = Contract::break($gameId, (int)($body['contract_id'] ?? 0));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
