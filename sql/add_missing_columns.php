<?php
/**
 * Migration: Ajouter les colonnes manquantes à fdb_editions
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

echo "<h2>Migration FDB - Ajout colonnes manquantes</h2>";
echo "<pre>";

try {
    // Vérifier si la colonne 'nom' existe déjà
    $columns = db_fetch_all("SHOW COLUMNS FROM fdb_editions");
    $column_names = array_column($columns, 'Field');

    echo "Colonnes actuelles: " . implode(', ', $column_names) . "\n\n";

    // Ajouter 'nom' si manquant
    if (!in_array('nom', $column_names)) {
        echo "Ajout de la colonne 'nom'... ";
        db_execute("ALTER TABLE fdb_editions ADD COLUMN nom VARCHAR(255) NULL AFTER annee");
        echo "OK\n";

        // Mettre à jour avec valeur par défaut
        echo "Mise à jour des noms par défaut... ";
        db_execute("UPDATE fdb_editions SET nom = CONCAT('Fêtes de Bayonne ', annee) WHERE nom IS NULL");
        echo "OK\n";
    } else {
        echo "Colonne 'nom' existe déjà.\n";
    }

    // Ajouter 'statut' si manquant
    if (!in_array('statut', $column_names)) {
        echo "Ajout de la colonne 'statut'... ";
        db_execute("ALTER TABLE fdb_editions ADD COLUMN statut ENUM('preparation', 'active', 'terminee', 'archivee') DEFAULT 'preparation' AFTER date_fin");
        echo "OK\n";
    } else {
        echo "Colonne 'statut' existe déjà.\n";
    }

    echo "\n<strong style='color: green;'>Migration terminée avec succès!</strong>\n";

    // Afficher la structure mise à jour
    echo "\nNouvelle structure de la table:\n";
    $columns = db_fetch_all("SHOW COLUMNS FROM fdb_editions");
    foreach ($columns as $col) {
        echo "  - {$col['Field']} ({$col['Type']})\n";
    }

} catch (Exception $e) {
    echo "<strong style='color: red;'>ERREUR: " . $e->getMessage() . "</strong>\n";
}

echo "</pre>";
echo "<p><a href='/fdb/'>Retour à FDB</a></p>";
