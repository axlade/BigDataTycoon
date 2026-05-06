<?php
/**
 * api/competitor.php — Gestion des concurrents (attaques, défense)
 */

require_once __DIR__ . '/../api/init.php';
require_once __DIR__ . '/../src/Game.php';
require_once __DIR__ . '/../src/Competitor.php';

$gameId = requireAuth();
$body   = getBody();
$action = $_GET['action'] ?? ($body['action'] ?? null);

if ($action === 'list') {
    // Lister les concurrents
    $stats = Competitor::getCompetitorStats($gameId);
    jsonResponse(['competitors' => $stats]);

} elseif ($action === 'pending_attacks') {
    // Récupérer les attaques en attente
    $attacks = Competitor::getPendingAttacks($gameId);
    jsonResponse(['attacks' => $attacks]);

} elseif ($action === 'defend_pay') {
    // Payer pour se défendre
    $body = getBody();
    $attackId = (int)($body['attack_id'] ?? 0);
    
    $result = Competitor::defendWithPayment($gameId, $attackId);
    jsonResponse($result);

} elseif ($action === 'defend_game') {
    // Défendre avec mini-jeu
    $body = getBody();
    $attackId = (int)($body['attack_id'] ?? 0);
    $score = (int)($body['score'] ?? 0);
    
    $result = Competitor::defendWithMiniGame($gameId, $attackId, $score);
    jsonResponse($result);

} elseif ($action === 'auto_resolve') {
    // Résoudre automatiquement (timeout)
    $body = getBody();
    $attackId = (int)($body['attack_id'] ?? 0);
    
    $result = Competitor::autoResolveAttack($gameId, $attackId);
    jsonResponse($result);

} elseif ($action === 'acquire') {
    $competitorId = (int)($body['competitor_id'] ?? 0);
    $result = Competitor::acquire($gameId, $competitorId);
    if ($result['success']) {
        $result['state'] = Game::getState($gameId);
    }
    jsonResponse($result);

} else {
    jsonResponse(['error' => 'Action inconnue'], 400);
}
