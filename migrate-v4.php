<?php
/**
 * Exécute la migration v4 pour ajouter le système de concurrents
 */

require_once __DIR__ . '/config/db.php';

$db = getDB();
$sql = file_get_contents(__DIR__ . '/sql/migration_v4.sql');

// Diviser le fichier en instructions individuelles
$statements = array_filter(
    array_map('trim', explode(';', $sql)),
    fn($s) => !empty($s) && !str_starts_with($s, '--')
);

echo "<h2>Migration v4 - Système de Concurrents</h2>";
echo "<pre>";

foreach ($statements as $stmt) {
    try {
        $db->exec($stmt);
        echo "✓ Instruction exécutée\n";
    } catch (Exception $e) {
        echo "✗ Erreur: " . $e->getMessage() . "\n";
    }
}

echo "</pre>";
echo "<p>✅ Migration terminée!</p>";
echo "<p><a href='/'>Retour au jeu</a></p>";
