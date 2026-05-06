<?php
/** api/versus.php — Endpoints mode versus */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Versus.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? ($_GET['action'] ?? '');

try {

    switch ($action) {

        case 'create':
            $maxDays = max(50, min(1000, (int)($body['max_days'] ?? Versus::DEFAULT_MAX_DAYS)));
            $result  = Versus::createMatch((int)$_SESSION['user_id'], $maxDays);
            jsonResponse($result);

        case 'cancel_waiting':
            $result = Versus::cancelWaiting($gameId);
            jsonResponse($result);

        case 'join':
            $matchId = (int)($body['match_id'] ?? 0);
            if (!$matchId) jsonResponse(['success' => false, 'message' => 'match_id requis.']);
            $result = Versus::joinMatch((int)$_SESSION['user_id'], $matchId);
            jsonResponse($result);

        case 'reconnect':
            $result = Versus::reconnect((int)$_SESSION['user_id']);
            jsonResponse($result);

        case 'list':
            $matches = Versus::getOpenMatches((int)$_SESSION['user_id']);
            jsonResponse(['success' => true, 'matches' => $matches]);

        case 'status':
            session_write_close(); // libère le verrou de session avant les requêtes DB
            $status = Versus::getMatchStatus($gameId);
            jsonResponse(['success' => true] + $status);

        case 'send_malus':
            $type   = $body['type'] ?? '';
            $result = Versus::sendMalus($gameId, $type);
            if ($result['success']) {
                $result['state'] = Game::getState($gameId);
            }
            jsonResponse($result);

        case 'buy_unlock':
            $type   = $body['type'] ?? '';
            $result = Versus::buyUnlock($gameId, $type);
            if ($result['success']) {
                $result['state']             = Game::getState($gameId);
                $result['unlocked_attacks']  = Versus::getUnlockedAttacks($gameId);
            }
            jsonResponse($result);

        case 'defend_malus':
            $token  = $body['token'] ?? '';
            $result = Versus::defendMalus($gameId, $token);
            jsonResponse($result);

        default:
            jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
    }

} catch (Throwable $e) {
    jsonResponse(['success' => false, 'message' => 'Erreur serveur : ' . $e->getMessage()], 500);
}
