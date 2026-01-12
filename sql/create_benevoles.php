<?php
/**
 * Création des tables pour les bénévoles et leurs compétences
 */

require_once dirname(__DIR__) . '/includes/auth.php';

echo "<h1>Création des tables Bénévoles</h1>";

try {
    $pdo = db_connect();

    // Table des compétences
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
    echo "<p>✅ Table fdb_competences créée</p>";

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
    echo "<p>✅ Compétences de référence insérées</p>";

    // Table des bénévoles
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_benevoles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            renfort_id INT NULL COMMENT 'Lien vers fdb_renforts si vient d un renfort',
            renfort_is_id INT NULL COMMENT 'Lien vers fdb_renforts_is',
            departement VARCHAR(3) NOT NULL,
            nom VARCHAR(100) NOT NULL,
            prenom VARCHAR(100) NOT NULL,
            date_naissance DATE NULL,
            sexe ENUM('H', 'F') NULL,
            email VARCHAR(255) NULL,
            telephone VARCHAR(20) NULL,
            volontaire_log TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Volontaire logistique',
            volontaire_vac TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Volontaire arène vaches',
            est_chef_detachement TINYINT(1) NOT NULL DEFAULT 0,
            dispo_mercredi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_jeudi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_vendredi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_samedi TINYINT(1) NOT NULL DEFAULT 0,
            dispo_dimanche TINYINT(1) NOT NULL DEFAULT 0,
            notes TEXT,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

            INDEX idx_edition (edition_id),
            INDEX idx_departement (departement),
            INDEX idx_renfort (renfort_id),
            INDEX idx_nom_prenom (nom, prenom)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "<p>✅ Table fdb_benevoles créée</p>";

    // Table de liaison bénévoles - compétences
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_benevole_competences (
            benevole_id INT NOT NULL,
            competence_id INT NOT NULL,
            date_obtention DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (benevole_id, competence_id),
            FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,
            FOREIGN KEY (competence_id) REFERENCES fdb_competences(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "<p>✅ Table fdb_benevole_competences créée</p>";

    echo "<h2>✅ Installation terminée avec succès !</h2>";
    echo "<p><a href='../renforts/index.php'>Retour aux pré-inscriptions</a></p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ Erreur : " . htmlspecialchars($e->getMessage()) . "</p>";
}
