<?php
/** api/server.php — POST: actions sur les serveurs (buy / sell / repair) */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Server.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {
    case 'buy':
        $result = Server::buy(
            $gameId,
            (string)($body['type']    ?? ''),
            (int)   ($body['room_id'] ?? 0)
        );
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'sell':
        $result = Server::sell($gameId, (int)($body['server_id'] ?? 0));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'repair':
        $result = Server::repair($gameId, (int)($body['server_id'] ?? 0));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'sell_all':
        $result = Server::sellAll($gameId);
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'repair_all':
        $result = Server::repairAll($gameId);
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
