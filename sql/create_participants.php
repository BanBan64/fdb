<?php
/**
 * Création des tables pour les PARTICIPANTS effectifs
 *
 * Les participants sont les bénévoles qui seront réellement présents aux Fêtes.
 * Ils proviennent de deux sources :
 * - PC64 : membres du 64 ayant répondu au formulaire de disponibilités
 * - Renforts : bénévoles des départements extérieurs ayant été validés
 */

require_once dirname(__DIR__) . '/includes/auth.php';

echo "<h1>Création des tables Participants</h1>";

try {
    $pdo = db_connect();

    // Table des compétences (si n'existe pas déjà)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_competences (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(10) UNIQUE NOT NULL,
            libelle VARCHAR(100) NOT NULL,
            niveau_hierarchique INT NULL COMMENT '1=CDD (plus haut), 6=PSE1 (plus bas), NULL=spécialité',
            type ENUM('operationnel', 'medical', 'permis', 'specialite', 'diplome') NOT NULL,
            description TEXT,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "<p>Table fdb_competences vérifiée</p>";

    // Insertion des compétences de référence
    $competences = [
        ['CDD', 'Chef de Dispositif', 1, 'operationnel'],
        ['CS', 'Chef de Secteur', 2, 'operationnel'],
        ['CP', 'Chef de Poste', 3, 'operationnel'],
        ['CE', "Chef d'Équipe", 4, 'operationnel'],
        ['PSE2', 'Équipier Secouriste', 5, 'operationnel'],
        ['PSE1', 'Secouriste', 6, 'operationnel'],
        ['LAT', 'Logisticien', null, 'specialite'],
        ['OPC', 'Opérateur PC', null, 'specialite'],
        ['Com', 'Photos/Vidéos Communication', null, 'specialite'],
        ['IDE', "Infirmier Diplômé d'État", null, 'medical'],
        ['Med', 'Médecin', null, 'medical'],
        ['AEP1', 'Aide et Écoute Psychologique N1', null, 'specialite'],
        ['AEP2', 'Aide et Écoute Psychologique N2', null, 'specialite'],
        ['P.VPS', 'Permis VPS', null, 'permis'],
        ['PES', 'Pilotage Embarcation de Sauvetage', null, 'permis'],
        ['BNSSA', 'Brevet National Sécurité Sauvetage Aquatique', null, 'diplome'],
    ];

    $stmt = $pdo->prepare("
        INSERT IGNORE INTO fdb_competences (code, libelle, niveau_hierarchique, type)
        VALUES (?, ?, ?, ?)
    ");

    foreach ($competences as $c) {
        $stmt->execute($c);
    }
    echo "<p>Compétences de référence insérées</p>";

    // Table des participants
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_participants (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,

            -- Source du participant
            source_type ENUM('pc64', 'renfort') NOT NULL COMMENT 'pc64=membre PC64, renfort=département extérieur',
            source_benevole_id INT NULL COMMENT 'ID dans fdb_benevoles pour PC64',
            source_renfort_id INT NULL COMMENT 'ID dans fdb_renforts pour renforts',
            source_renfort_is_id INT NULL COMMENT 'ID dans fdb_renforts_is pour renforts',

            -- Département
            departement VARCHAR(3) NOT NULL COMMENT 'Code département (64, 40, 33...)',
            antenne VARCHAR(50) NULL COMMENT 'Pour PC64: Béarn, Pays Basque, Réserve',

            -- Identité
            nom VARCHAR(100) NOT NULL,
            prenom VARCHAR(100) NOT NULL,
            date_naissance DATE NULL,
            sexe ENUM('H', 'F') NULL,
            email VARCHAR(255) NULL,
            telephone VARCHAR(20) NULL,

            -- Rôles spéciaux
            est_chef_detachement TINYINT(1) NOT NULL DEFAULT 0,
            volontaire_log TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Volontaire logistique',
            volontaire_vac TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Volontaire arène vaches',

            -- Disponibilités
            dispo_mercredi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_jeudi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_vendredi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_samedi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_dimanche TINYINT(1) NOT NULL DEFAULT 0,

            -- Notes et statut
            notes TEXT,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            INDEX idx_edition (edition_id),
            INDEX idx_departement (departement),
            INDEX idx_source_type (source_type),
            INDEX idx_source_benevole (source_benevole_id),
            INDEX idx_source_renfort_is (source_renfort_is_id),
            INDEX idx_nom_prenom (nom, prenom),

            -- Unicité : un seul participant par source
            UNIQUE KEY unique_pc64 (edition_id, source_benevole_id),
            UNIQUE KEY unique_renfort (edition_id, source_renfort_is_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "<p>Table fdb_participants créée</p>";

    // Table de liaison participants - compétences
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_participant_competences (
            participant_id INT NOT NULL,
            competence_id INT NOT NULL,
            date_obtention DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (participant_id, competence_id),
            FOREIGN KEY (participant_id) REFERENCES fdb_participants(id) ON DELETE CASCADE,
            FOREIGN KEY (competence_id) REFERENCES fdb_competences(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "<p>Table fdb_participant_competences créée</p>";

    echo "<hr>";
    echo "<h2>Installation terminée</h2>";
    echo "<p><a href='generer_participants.php' class='btn'>Générer les participants depuis les données existantes</a></p>";
    echo "<p><a href='../participants/'>Voir la liste des participants</a></p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>Erreur : " . htmlspecialchars($e->getMessage()) . "</p>";
}
