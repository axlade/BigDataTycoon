<?php
/**
 * Exécute la migration v8 — Gestion du temps dans versus_matches
 */

require_once __DIR__ . '/config/db.php';

$db  = getDB();
$sql = file_get_contents(__DIR__ . '/sql/migration_v8.sql');

$statements = array_filter(
    array_map('trim', explode(';', $sql)),
    fn($s) => !empty($s) && !str_starts_with($s, '--')
);

echo "<h2>Migration v8 — Temps dans le match</h2><pre>";

foreach ($statements as $stmt) {
    try {
        $db->exec($stmt);
        echo "✓ OK\n";
    } catch (Exception $e) {
        echo "✗ " . $e->getMessage() . "\n";
    }
}

echo "</pre><p>✅ Migration terminée!</p>";
echo "<p><a href='/views/lobby.php'>Aller au lobby</a></p>";
