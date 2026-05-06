<?php
/** api/room.php — POST: actions sur les salles (build / demolish) */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Room.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {
    case 'build':
        $result = Room::build(
            $gameId,
            (string)($body['type'] ?? ''),
            (int)($body['x'] ?? 0),
            (int)($body['y'] ?? 0),
            (int)($body['w'] ?? 1),
            (int)($body['h'] ?? 1)
        );
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'demolish':
        $result = Room::demolish($gameId, (int)($body['room_id'] ?? 0));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'move':
        $result = Room::move(
            $gameId,
            (int)($body['room_id'] ?? 0),
            (array)($body['cells'] ?? [])
        );
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'update_cells':
        $result = Room::updateCells(
            $gameId,
            (int)($body['room_id'] ?? 0),
            (array)($body['cells'] ?? [])
        );
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
