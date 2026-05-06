<?php
/**
 * api/client.php — Gestion des clients par abonnement
 */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Client.php';

$gameId = requireAuth();
$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {
    case 'sign':
        $result = Client::sign($gameId, (int)($body['offer_id'] ?? 0));
        break;
    case 'cancel':
        $result = Client::cancel($gameId, (int)($body['client_id'] ?? 0));
        break;
    case 'pr_campaign':
        $result = Client::prCampaign($gameId, (string)($body['size'] ?? ''));
        break;
    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}

if ($result['success']) {
    $result['state'] = Game::getState($gameId);
}
jsonResponse($result);
