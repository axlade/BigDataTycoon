<?php
/** api/friends.php — Système d'amis */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Friends.php';

if (empty($_SESSION['user_id'])) {
    jsonResponse(['success' => false, 'message' => 'Non authentifié.'], 401);
}

$userId = (int)$_SESSION['user_id'];
$body   = getBody();
$action = $body['action'] ?? '';

Friends::touch($userId);

switch ($action) {
    case 'send':
        jsonResponse(Friends::send($userId, trim($body['username'] ?? '')));
        break;

    case 'accept':
        jsonResponse(Friends::accept($userId, (int)($body['fid'] ?? 0)));
        break;

    case 'decline':
        jsonResponse(Friends::decline($userId, (int)($body['fid'] ?? 0)));
        break;

    case 'remove':
        jsonResponse(Friends::remove($userId, (int)($body['friend_id'] ?? 0)));
        break;

    case 'invite_versus':
        $toUserId = (int)($body['friend_id'] ?? 0);
        if (!$toUserId) {
            jsonResponse(['success' => false, 'message' => 'Ami introuvable.']);
        }
        require_once dirname(__DIR__) . '/src/Versus.php';
        $matchResult = Versus::createMatch($userId);
        if (!$matchResult['success']) {
            jsonResponse($matchResult);
        }
        jsonResponse(array_merge(
            $matchResult,
            Friends::sendVersusInvite($userId, $toUserId, $matchResult['match_id'])
        ));
        break;

    case 'decline_invite':
        jsonResponse(Friends::declineVersusInvite($userId, (int)($body['invite_id'] ?? 0)));
        break;

    case 'list':
        $result           = Friends::getAll($userId);
        $result['invites'] = Friends::getPendingInvites($userId);
        jsonResponse($result);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
