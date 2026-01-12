<?php
/**
 * Migration: Ajouter la colonne antenne a fdb_benevoles
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

echo "<h2>Migration FDB - Ajout colonne Antenne</h2>";
echo "<pre>";

try {
    // Verifier si la colonne existe deja
    $columns = db_fetch_all("SHOW COLUMNS FROM fdb_benevoles");
    $column_names = array_column($columns, 'Field');

    if (in_array('antenne', $column_names)) {
        echo "La colonne 'antenne' existe deja.\n";
    } else {
        echo "Ajout de la colonne 'antenne'... ";
        db_execute("
            ALTER TABLE fdb_benevoles
            ADD COLUMN antenne VARCHAR(50) NULL AFTER departement_code
        ");
        echo "OK\n";
    }

    // Verifier/ajouter aussi la colonne sexe avec valeur par defaut
    if (!in_array('sexe', $column_names)) {
        echo "Ajout de la colonne 'sexe'... ";
        db_execute("
            ALTER TABLE fdb_benevoles
            MODIFY COLUMN sexe ENUM('H', 'F') NULL DEFAULT NULL
        ");
        echo "OK\n";
    } else {
        // Rendre la colonne nullable
        echo "Modification de la colonne 'sexe' pour la rendre nullable... ";
        db_execute("
            ALTER TABLE fdb_benevoles
            MODIFY COLUMN sexe ENUM('H', 'F') NULL DEFAULT NULL
        ");
        echo "OK\n";
    }

    echo "\n<strong style='color: green;'>Migration terminee avec succes!</strong>\n";

    // Afficher la structure mise a jour
    echo "\nStructure de la table fdb_benevoles:\n";
    $columns = db_fetch_all("SHOW COLUMNS FROM fdb_benevoles");
    foreach ($columns as $col) {
        echo "  - {$col['Field']} ({$col['Type']}) " . ($col['Null'] === 'YES' ? 'NULL' : 'NOT NULL') . "\n";
    }

} catch (Exception $e) {
    echo "<strong style='color: red;'>ERREUR: " . $e->getMessage() . "</strong>\n";
}

echo "</pre>";
echo "<p><a href='/fdb/benevoles/import.php'>Aller a l'import</a></p>";
