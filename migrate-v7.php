<?php
/**
 * Exécute la migration v7 pour ajouter le mode versus
 */

require_once __DIR__ . '/config/db.php';

$db  = getDB();
$sql = file_get_contents(__DIR__ . '/sql/migration_v7.sql');

$statements = array_filter(
    array_map('trim', explode(';', $sql)),
    fn($s) => !empty($s) && !str_starts_with($s, '--')
);

echo "<h2>Migration v7 — Mode Versus</h2><pre>";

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
