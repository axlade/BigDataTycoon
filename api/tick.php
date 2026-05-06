<?php
/**
 * api/tick.php — POST: avance d'un jour de jeu
 * Appelé par le client JS quand le temps local atteint 24h.
 */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Tick.php';

$gameId = requireAuth();
$body   = getBody();

// Sauvegarde du temps courant (pour affichage)
$time = (float)($body['time'] ?? 0);
getDB()->prepare('UPDATE games SET time_of_day = ? WHERE id = ?')->execute([$time, $gameId]);

$events = Tick::dayTick($gameId);
$state  = Game::getState($gameId);

jsonResponse([
    'success' => true,
    'events'  => $events,
    'state'   => $state,
]);
