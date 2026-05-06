<?php
/**
 * api/init.php — Bootstrap commun à tous les endpoints API
 * Inclure en premier dans chaque fichier api/*.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ob_start();

session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$BASE = dirname(__DIR__);
require_once $BASE . '/config/db.php';
require_once $BASE . '/config/constants.php';
require_once $BASE . '/src/Game.php';

/** Envoie une réponse JSON et termine l'exécution. */
function jsonResponse(array $data, int $httpCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Vérifie la session et retourne le game_id. Redirige si non authentifié. */
function requireAuth(): int
{
    if (empty($_SESSION['user_id'])) {
        jsonResponse(['success' => false, 'message' => 'Non authentifié.', 'redirect' => '/views/lobby.php'], 401);
    }

    if (empty($_SESSION['game_id'])) {
        $_SESSION['game_id'] = Game::findOrCreate((int)$_SESSION['user_id']);
    }

    // Mise à jour du statut en ligne (throttlé via session pour éviter une requête par tick)
    $now = time();
    if (empty($_SESSION['last_touch']) || $now - $_SESSION['last_touch'] > 20) {
        getDB()->prepare('UPDATE users SET last_activity = NOW() WHERE id = ?')
               ->execute([(int)$_SESSION['user_id']]);
        $_SESSION['last_touch'] = $now;
    }

    return (int)$_SESSION['game_id'];
}

/** Décode le corps JSON de la requête. */
function getBody(): array
{
    $raw = file_get_contents('php://input');
    return $raw ? (json_decode($raw, true) ?? []) : [];
}

/** Retourne l'état complet + un message et stoppe. */
function respondWithState(int $gameId, bool $success, string $message): void
{
    jsonResponse([
        'success' => $success,
        'message' => $message,
        'state'   => Game::getState($gameId),
    ]);
}
