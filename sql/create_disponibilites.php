<?php
/**
 * Migration: Créer les tables pour le module Disponibilités
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

echo "<h2>Migration FDB - Module Disponibilités</h2>";
echo "<pre>";

try {
    // Table de configuration des créneaux disponibles par édition
    echo "Création de la table fdb_disponibilites_config...\n";
    db_execute("
        CREATE TABLE IF NOT EXISTS fdb_disponibilites_config (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            categorie VARCHAR(100) NOT NULL COMMENT 'Ex: dps_nuit, dps_jour, logistique, evenement',
            code VARCHAR(50) NOT NULL COMMENT 'Code unique du créneau',
            nom VARCHAR(255) NOT NULL COMMENT 'Nom affiché',
            description TEXT NULL COMMENT 'Description/horaires',
            date_creneau DATE NULL COMMENT 'Date du créneau si applicable',
            heure_debut TIME NULL,
            heure_fin TIME NULL,
            type_reponse ENUM('checkbox', 'oui_non') DEFAULT 'checkbox',
            ordre INT DEFAULT 0,
            actif TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
            UNIQUE KEY unique_creneau (edition_id, code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "OK\n";

    // Table des réponses de disponibilités
    echo "Création de la table fdb_disponibilites...\n";
    db_execute("
        CREATE TABLE IF NOT EXISTS fdb_disponibilites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            benevole_id INT NOT NULL,
            config_id INT NOT NULL COMMENT 'Référence au créneau',
            reponse VARCHAR(50) NOT NULL COMMENT 'oui, non, ou valeur checkbox',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
            FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,
            FOREIGN KEY (config_id) REFERENCES fdb_disponibilites_config(id) ON DELETE CASCADE,
            UNIQUE KEY unique_reponse (edition_id, benevole_id, config_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "OK\n";

    // Table pour stocker les commentaires des bénévoles
    echo "Création de la table fdb_disponibilites_commentaires...\n";
    db_execute("
        CREATE TABLE IF NOT EXISTS fdb_disponibilites_commentaires (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            benevole_id INT NOT NULL,
            commentaire TEXT,
            email_contact VARCHAR(255) NULL,
            telephone_contact VARCHAR(20) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
            FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,
            UNIQUE KEY unique_commentaire (edition_id, benevole_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "OK\n";

    // Insérer des données de configuration par défaut pour tester
    echo "\nVérification s'il existe une édition...\n";
    $edition = db_fetch_one("SELECT id, annee FROM fdb_editions ORDER BY annee DESC LIMIT 1");

    if ($edition) {
        echo "Édition trouvée: {$edition['annee']} (ID: {$edition['id']})\n";

        // Vérifier si des configs existent déjà
        $existing = db_fetch_one("SELECT COUNT(*) as cnt FROM fdb_disponibilites_config WHERE edition_id = ?", [$edition['id']]);

        if ($existing['cnt'] == 0) {
            echo "Insertion des créneaux par défaut...\n";

            $creneaux = [
                // DPS Nuit
                ['dps_nuit', 'NUIT_1', 'NUIT 1 (mercredi)', 'Mercredi 19h - Jeudi 7h', 1],
                ['dps_nuit', 'NUIT_2', 'NUIT 2 (jeudi)', 'Jeudi 19h - Vendredi 7h', 2],
                ['dps_nuit', 'NUIT_3', 'NUIT 3 (vendredi)', 'Vendredi 19h - Samedi 7h', 3],
                ['dps_nuit', 'NUIT_4', 'NUIT 4 (samedi)', 'Samedi 19h - Dimanche 7h', 4],
                ['dps_nuit', 'NUIT_5', 'NUIT 5 (dimanche)', 'Dimanche 19h - Lundi 7h', 5],

                // DPS Journée
                ['dps_jour', 'JOUR_1', 'JOUR 1 (mercredi)', 'Mercredi', 1],
                ['dps_jour', 'JOUR_2', 'JOUR 2 (jeudi)', 'Jeudi', 2],
                ['dps_jour', 'JOUR_3', 'JOUR 3 (vendredi)', 'Vendredi', 3],
                ['dps_jour', 'JOUR_4', 'JOUR 4 (samedi)', 'Samedi', 4],
                ['dps_jour', 'JOUR_5', 'JOUR 5 (dimanche)', 'Dimanche', 5],

                // Logistique
                ['logistique', 'LOG_1', 'JOUR 1 (Mercredi)', '9h/19h', 1],
                ['logistique', 'LOG_2', 'JOUR 2 (Jeudi)', '9h/19h', 2],
                ['logistique', 'LOG_3', 'JOUR 3 (Vendredi)', '9h/19h', 3],
                ['logistique', 'LOG_4', 'JOUR 4 (Samedi)', '9h/19h', 4],
                ['logistique', 'LOG_5', 'JOUR 5 (Dimanche)', '9h/19h', 5],
                ['logistique', 'LOG_6', 'JOUR 6 (Lundi)', '9h/14h', 6],

                // DPS Université
                ['universite', 'UNIV_MER', 'Mercredi', '12h30-20h', 1],
                ['universite', 'UNIV_VEN', 'Vendredi', '12h30-20h', 2],
                ['universite', 'UNIV_SAM', 'Samedi', '12h30-20h', 3],
                ['universite', 'UNIV_DIM', 'Dimanche', '12h30-20h', 4],

                // Courses de vaches
                ['vaches', 'VAC_JEU_AM', 'Jeudi après-midi', '15h-19h30', 1],
                ['vaches', 'VAC_VEN_AM', 'Vendredi après-midi', '15h-19h30', 2],
                ['vaches', 'VAC_SAM_MAT', 'Samedi MATIN', '9h30-13h', 3],
                ['vaches', 'VAC_SAM_AM', 'Samedi APRÈS-MIDI', '16h-19h30', 4],

                // Événements spéciaux (oui/non)
                ['evenement', 'ENFANTS', 'Journée des Enfants du jeudi', '10h-18h', 1],
                ['evenement', 'ROI_LEON_JEU', 'Réveil du Roi Léon - Jeudi', '11h30-13h', 2],
                ['evenement', 'ROI_LEON_VEN', 'Réveil du Roi Léon - Vendredi', '11h30-13h', 3],
                ['evenement', 'ROI_LEON_SAM', 'Réveil du Roi Léon - Samedi', '11h30-13h', 4],
                ['evenement', 'ROI_LEON_DIM', 'Réveil du Roi Léon - Dimanche', '12h30-14h', 5],
                ['evenement', 'KARRI_JEU', 'Karrikaldi - Jeudi', '16h-21h', 6],
                ['evenement', 'KARRI_VEN', 'Karrikaldi - Vendredi', '16h-21h', 7],
                ['evenement', 'KARRI_SAM', 'Karrikaldi - Samedi', '16h-21h', 8],
                ['evenement', 'KARRI_DIM', 'Karrikaldi - Dimanche', '16h-21h', 9],
                ['evenement', 'BANDAS', 'Défilé des BANDAS (dimanche)', '11h30-13h', 10],
                ['evenement', 'OUVERTURE', 'Ouverture des Fêtes (mercredi)', '16h30-18h', 11],
            ];

            foreach ($creneaux as $c) {
                db_execute("
                    INSERT INTO fdb_disponibilites_config
                    (edition_id, categorie, code, nom, description, ordre)
                    VALUES (?, ?, ?, ?, ?, ?)
                ", [$edition['id'], $c[0], $c[1], $c[2], $c[3], $c[4]]);
            }

            echo "Créneaux insérés: " . count($creneaux) . "\n";
        } else {
            echo "Des créneaux existent déjà pour cette édition.\n";
        }
    } else {
        echo "Aucune édition trouvée. Créez d'abord une édition.\n";
    }

    echo "\n<strong style='color: green;'>Migration terminée avec succès!</strong>\n";

} catch (Exception $e) {
    echo "<strong style='color: red;'>ERREUR: " . $e->getMessage() . "</strong>\n";
}

echo "</pre>";
echo "<p><a href='/fdb/'>Retour à FDB</a></p>";
