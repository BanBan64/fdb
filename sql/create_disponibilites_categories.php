<?php
/**
 * Migration: Creer la table pour les categories de disponibilites
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

echo "<h2>Migration FDB - Categories de Disponibilites</h2>";
echo "<pre>";

try {
    // Creer la table des categories
    echo "Creation de la table fdb_disponibilites_categories...\n";
    db_execute("
        CREATE TABLE IF NOT EXISTS fdb_disponibilites_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            code VARCHAR(50) NOT NULL,
            nom VARCHAR(255) NOT NULL,
            description TEXT NULL,
            icone VARCHAR(50) DEFAULT 'bi-calendar-check',
            couleur VARCHAR(20) DEFAULT '#004080',
            ordre INT DEFAULT 0,
            actif TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
            UNIQUE KEY unique_categorie (edition_id, code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "OK\n";

    // Verifier s'il existe une edition
    echo "\nVerification des editions existantes...\n";
    $editions = db_fetch_all("SELECT id, annee FROM fdb_editions ORDER BY annee DESC");

    if (empty($editions)) {
        echo "Aucune edition trouvee.\n";
    } else {
        // Categories par defaut
        $categories_defaut = [
            ['dps_nuit', 'DPS NUIT', 'DPS de nuit (19h-7h)', 'bi-moon-stars', '#6f42c1', 1],
            ['dps_jour', 'DPS JOURNEE', 'DPS de journee', 'bi-sun', '#fd7e14', 2],
            ['logistique', 'LOGISTIQUE', 'Equipes logistique (9h-19h)', 'bi-truck', '#20c997', 3],
            ['universite', 'DPS UNIVERSITE', 'DPS Universite (12h30-20h)', 'bi-mortarboard', '#0dcaf0', 4],
            ['vaches', 'COURSES DE VACHES', 'DPS courses de vaches', 'bi-emoji-smile', '#dc3545', 5],
            ['evenement', 'EVENEMENTS SPECIFIQUES', 'Evenements ponctuels', 'bi-star', '#ffc107', 6]
        ];

        foreach ($editions as $edition) {
            // Verifier si des categories existent deja
            $existing = db_fetch_single("
                SELECT COUNT(*) FROM fdb_disponibilites_categories WHERE edition_id = ?
            ", [$edition['id']]);

            if ($existing == 0) {
                echo "Insertion des categories par defaut pour l'edition {$edition['annee']}...\n";

                foreach ($categories_defaut as $cat) {
                    db_execute("
                        INSERT INTO fdb_disponibilites_categories
                        (edition_id, code, nom, description, icone, couleur, ordre)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ", [$edition['id'], $cat[0], $cat[1], $cat[2], $cat[3], $cat[4], $cat[5]]);
                }
                echo "OK - " . count($categories_defaut) . " categories inserees\n";
            } else {
                echo "Edition {$edition['annee']}: des categories existent deja ({$existing})\n";
            }
        }
    }

    echo "\n<strong style='color: green;'>Migration terminee avec succes!</strong>\n";

} catch (Exception $e) {
    echo "<strong style='color: red;'>ERREUR: " . $e->getMessage() . "</strong>\n";
}

echo "</pre>";
echo "<p><a href='/fdb/disponibilites/configurer.php'>Retour a la configuration</a></p>";
