<?php
/** api/employee.php — POST: actions sur les employés (hire / fire) */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Employee.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {
    case 'hire':
        $result = Employee::hire($gameId, (string)($body['type'] ?? ''));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'fire':
        $result = Employee::fire($gameId, (int)($body['emp_id'] ?? 0));
        respondWithState($gameId, $result['success'], $result['message']);
        break;

    case 'position':
        // Mise à jour de position (envoyée régulièrement par le client)
        Employee::updatePosition(
            $gameId,
            (int)  ($body['emp_id'] ?? 0),
            (float)($body['x']      ?? 0),
            (float)($body['y']      ?? 0)
        );
        jsonResponse(['success' => true]);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
