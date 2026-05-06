<?php
/** api/state.php — GET: état complet de la partie */

require_once __DIR__ . '/init.php';

$gameId = requireAuth();
jsonResponse(['success' => true, 'state' => Game::getState($gameId)]);
