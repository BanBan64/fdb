<?php
/**
 * Création des tables pour le module DISPONIBILITÉS RENFORT
 * Gestion des inscriptions des organisations externes
 */

define('PROTEC64_V2', true);
require_once dirname(dirname(__DIR__)) . '/shared/includes/config.php';
require_once dirname(dirname(__DIR__)) . '/shared/includes/db.php';

echo "<h2>Création des tables RENFORTS</h2>";

$pdo = db_connect();

try {
    // Table principale des inscriptions renforts
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_renforts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,

            -- Informations organisation
            departement VARCHAR(5) NOT NULL COMMENT 'Code département (ex: 09, 64)',

            -- Demandeur
            demandeur_prenom VARCHAR(100) NOT NULL,
            demandeur_nom VARCHAR(100) NOT NULL,
            demandeur_email VARCHAR(255) NOT NULL,

            -- eProtec
            numero_eprotec VARCHAR(50) NULL,

            -- Arrivée
            jour_arrivee ENUM('veille', 'jour_meme', 'autre') NOT NULL DEFAULT 'jour_meme',
            jour_arrivee_date DATE NULL COMMENT 'Si jour_arrivee = autre',

            -- Nombre d'IS
            nombre_is TINYINT NOT NULL DEFAULT 1 COMMENT 'Entre 1 et 8',

            -- Véhicules
            nb_vps INT NOT NULL DEFAULT 0,
            nb_vtp INT NOT NULL DEFAULT 0,
            nb_autre_vehicule INT NOT NULL DEFAULT 0,

            -- Commentaire
            commentaire TEXT NULL,

            -- Métadonnées
            statut ENUM('nouveau', 'valide', 'refuse') NOT NULL DEFAULT 'nouveau',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            INDEX idx_edition (edition_id),
            INDEX idx_departement (departement),
            INDEX idx_statut (statut)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color: green;'>✓ Table fdb_renforts créée</p>";

    // Table des intervenants secouristes (IS) liés à une inscription
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_renforts_is (
            id INT AUTO_INCREMENT PRIMARY KEY,
            renfort_id INT NOT NULL,
            ordre TINYINT NOT NULL COMMENT '1 = Chef de détachement, 2-8 = Secouristes',
            prenom VARCHAR(100) NOT NULL,
            nom VARCHAR(100) NOT NULL,
            volontaire_arene TINYINT(1) NOT NULL DEFAULT 0,

            INDEX idx_renfort (renfort_id),
            FOREIGN KEY (renfort_id) REFERENCES fdb_renforts(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color: green;'>✓ Table fdb_renforts_is créée</p>";

    // Table des disponibilités par IS et par jour
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_renforts_disponibilites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            renfort_is_id INT NOT NULL,
            jour ENUM('mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche') NOT NULL,
            disponible TINYINT(1) NOT NULL DEFAULT 0,

            UNIQUE KEY uk_is_jour (renfort_is_id, jour),
            INDEX idx_is (renfort_is_id),
            FOREIGN KEY (renfort_is_id) REFERENCES fdb_renforts_is(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color: green;'>✓ Table fdb_renforts_disponibilites créée</p>";

    // Table des départements (liste de référence)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_departements (
            code VARCHAR(5) PRIMARY KEY,
            nom VARCHAR(100) NOT NULL,
            actif TINYINT(1) NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color: green;'>✓ Table fdb_departements créée</p>";

    // Insérer les départements des APC voisines
    $departements = [
        ['09', 'Ariège'],
        ['11', 'Aude'],
        ['12', 'Aveyron'],
        ['17', 'Charente-Maritime'],
        ['24', 'Dordogne'],
        ['31', 'Haute-Garonne'],
        ['32', 'Gers'],
        ['33', 'Gironde'],
        ['40', 'Landes'],
        ['46', 'Lot'],
        ['47', 'Lot-et-Garonne'],
        ['65', 'Hautes-Pyrénées'],
        ['66', 'Pyrénées-Orientales'],
        ['81', 'Tarn'],
        ['82', 'Tarn-et-Garonne'],
        ['87', 'Haute-Vienne'],
    ];

    $stmt = $pdo->prepare("INSERT IGNORE INTO fdb_departements (code, nom, actif) VALUES (?, ?, 1)");
    foreach ($departements as $d) {
        $stmt->execute($d);
    }
    echo "<p style='color: green;'>✓ " . count($departements) . " départements insérés</p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>Erreur : " . $e->getMessage() . "</p>";
    exit;
}

// Vérification
echo "<h3>Vérification</h3>";
$tables = ['fdb_renforts', 'fdb_renforts_is', 'fdb_renforts_disponibilites', 'fdb_departements'];
foreach ($tables as $table) {
    $count = $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    echo "<p>$table : $count enregistrements</p>";
}

echo "<hr>";
echo "<p style='font-size: 18px; color: green;'><strong>✓ Installation terminée !</strong></p>";
echo "<p><a href='/fdb/renforts/' style='display: inline-block; padding: 12px 24px; background: #004080; color: white; text-decoration: none; border-radius: 8px;'>→ Aller aux inscriptions Renfort</a></p>";
