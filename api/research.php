<?php
/** api/research.php — POST: gestion de la recherche progressive */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Research.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {
    case 'start':
        $result = Research::startResearch($gameId, (string)($body['tech_id'] ?? ''));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'cancel':
        $result = Research::cancelResearch($gameId);
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
