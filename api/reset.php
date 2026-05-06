<?php
/** api/reset.php — Démarre une nouvelle partie pour l'utilisateur connecté */

require_once __DIR__ . '/init.php';

requireAuth();
$userId = (int)$_SESSION['user_id'];

$newGameId = Game::create($userId);
$_SESSION['game_id'] = $newGameId;

jsonResponse(['success' => true]);
