<?php
require_once 'config/db.php';
require_once 'src/Competitor.php';
require_once 'src/Game.php';

// Assuming user ID 1 for now, adjust if needed
$userId = 1; // Change this to the actual user ID
$gameId = Game::findOrCreate($userId);
echo "Game ID: $gameId\n";

// Check if competitors exist
$db = getDB();
$stmt = $db->prepare('SELECT COUNT(*) FROM competitors WHERE game_id = ?');
$stmt->execute([$gameId]);
$count = $stmt->fetchColumn();
echo "Competitors count: $count\n";

if ($count == 0) {
    Competitor::initCompetitors($gameId);
    echo "Competitors initialized!\n";

    // Check again
    $stmt->execute([$gameId]);
    $count = $stmt->fetchColumn();
    echo "New count: $count\n";
}
?>