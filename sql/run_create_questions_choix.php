<?php
/**
 * Migration : Création des tables Question/Choix pour le formulaire dynamique
 */

define('PROTEC64_V2', true);
require_once dirname(dirname(__DIR__)) . '/shared/includes/config.php';
require_once dirname(dirname(__DIR__)) . '/shared/includes/db.php';

echo "<h2>Migration : Système Question/Choix</h2>";

try {
    // Lire le fichier SQL
    $sql = file_get_contents(__DIR__ . '/create_questions_choix.sql');

    // Séparer les requêtes
    $queries = array_filter(array_map('trim', explode(';', $sql)));

    $pdo = db_connect();

    foreach ($queries as $query) {
        if (empty($query) || strpos($query, '--') === 0) continue;

        try {
            $pdo->exec($query);
            // Extraire le nom de la table/vue
            if (preg_match('/CREATE\s+(?:TABLE|VIEW)\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:OR\s+REPLACE\s+)?(\w+)/i', $query, $m)) {
                echo "<p style='color: green;'>✓ Créé : {$m[1]}</p>";
            }
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'already exists') !== false) {
                echo "<p style='color: orange;'>⚠ Existe déjà</p>";
            } else {
                echo "<p style='color: red;'>✗ Erreur : " . htmlspecialchars($e->getMessage()) . "</p>";
            }
        }
    }

    echo "<h3 style='color: green;'>Migration terminée !</h3>";
    echo "<p><a href='/fdb/disponibilites/configurer.php'>→ Aller à la configuration</a></p>";

} catch (Exception $e) {
    echo "<p style='color: red;'>Erreur : " . htmlspecialchars($e->getMessage()) . "</p>";
}
