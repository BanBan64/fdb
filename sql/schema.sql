-- ============================================================
-- FDB - Fetes de Bayonne - Schema MySQL
-- Application de gestion des plannings DPS
-- Protection Civile des Pyrenees Atlantiques (PC64)
-- ============================================================

-- Prefixe des tables: fdb_

-- ============================================================
-- TABLE: fdb_users
-- Utilisateurs de l'application FDB (authentification independante)
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    role ENUM('admin', 'adjoint', 'lecteur') NOT NULL DEFAULT 'lecteur',
    actif TINYINT(1) DEFAULT 1,
    derniere_connexion DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_email (email),
    INDEX idx_actif (actif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Utilisateur admin par defaut (mot de passe: Admin2025!)
INSERT INTO fdb_users (email, password_hash, nom, prenom, role) VALUES
('contact@protectioncivile64.org', '$2y$10$YourHashedPasswordHere', 'ADMIN', 'FDB', 'admin')
ON DUPLICATE KEY UPDATE email = email;

-- ============================================================
-- TABLE: fdb_editions
-- Gestion des editions annuelles des Fetes de Bayonne
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_editions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    annee INT NOT NULL UNIQUE,
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    active TINYINT(1) DEFAULT 0,
    -- Tarifs remboursement
    tarif_heure_is DECIMAL(10,2) DEFAULT 4.00,
    tarif_jour_vps DECIMAL(10,2) DEFAULT 290.00,
    tarif_jour_vtp DECIMAL(10,2) DEFAULT 100.00,
    tarif_jour_vl DECIMAL(10,2) DEFAULT 75.00,
    tarif_km DECIMAL(10,4) DEFAULT 0.50,
    km_locaux_vps_jour INT DEFAULT 40,
    km_locaux_vtp_jour INT DEFAULT 10,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_departements
-- Departements francais participants
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_departements (
    code VARCHAR(3) PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    email_responsable VARCHAR(255),
    telephone_responsable VARCHAR(20),
    km_aller INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_competences
-- Competences des benevoles (operationnelles, medicales, permis)
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_competences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(10) NOT NULL UNIQUE,
    libelle VARCHAR(100) NOT NULL,
    niveau_hierarchique INT DEFAULT NULL,  -- 1=CDD (plus haut), 6=PSE1 (plus bas), NULL=specialite
    type ENUM('operationnel', 'medical', 'permis', 'specialite', 'diplome') NOT NULL,
    description TEXT,
    ordre_affichage INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_benevoles
-- Benevoles participants
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_benevoles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    date_naissance DATE,
    sexe ENUM('H', 'F') NOT NULL,
    departement_code VARCHAR(3),
    email VARCHAR(255),
    telephone VARCHAR(20),
    volontaire_log TINYINT(1) DEFAULT 0,  -- Volontaire equipe logistique
    volontaire_vac TINYINT(1) DEFAULT 0,  -- Volontaire arene vaches
    actif TINYINT(1) DEFAULT 1,
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_departement (departement_code),
    INDEX idx_nom_prenom (nom, prenom),
    INDEX idx_actif (actif),
    FOREIGN KEY (departement_code) REFERENCES fdb_departements(code) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_benevole_competences
-- Relation N:M entre benevoles et competences
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_benevole_competences (
    benevole_id INT NOT NULL,
    competence_id INT NOT NULL,
    date_obtention DATE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (benevole_id, competence_id),
    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,
    FOREIGN KEY (competence_id) REFERENCES fdb_competences(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_dps
-- DPS (Dispositifs Previsionnels de Secours)
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_dps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    nom VARCHAR(200) NOT NULL,
    type ENUM('NUIT', 'JOUR') NOT NULL,
    categorie VARCHAR(100),  -- 'Courses de vaches', 'Roi Leon', 'Karrikaldi', etc.
    date DATE NOT NULL,
    heure_rassemblement TIME,
    heure_debut TIME NOT NULL,
    heure_fin TIME NOT NULL,
    lieu VARCHAR(200),
    description TEXT,
    duree_forfaitaire_heures DECIMAL(4,1) DEFAULT NULL,  -- Heures forfaitaires pour ce DPS
    mineurs_autorises TINYINT(1) DEFAULT 1,
    actif TINYINT(1) DEFAULT 1,
    ordre_affichage INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_edition_date (edition_id, date),
    INDEX idx_type (type),
    INDEX idx_categorie (categorie),
    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_postes
-- Postes au sein d'un DPS
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_postes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dps_id INT NOT NULL,
    nom VARCHAR(200) NOT NULL,
    secteur VARCHAR(100),  -- 'COMMANDEMENT', 'PRM', 'VPS 1', 'ARENE', etc.
    competence_requise_id INT,
    ordre_affichage INT DEFAULT 0,
    necessite_permis_vps TINYINT(1) DEFAULT 0,
    necessite_volontaire_vac TINYINT(1) DEFAULT 0,
    vehicule_associe VARCHAR(50),  -- 'VPS 1', 'VPS 2', etc.
    description TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_dps (dps_id),
    INDEX idx_secteur (secteur),
    FOREIGN KEY (dps_id) REFERENCES fdb_dps(id) ON DELETE CASCADE,
    FOREIGN KEY (competence_requise_id) REFERENCES fdb_competences(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_affectations
-- Affectation d'un benevole a un poste
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_affectations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    poste_id INT NOT NULL,
    benevole_id INT NOT NULL,
    date_affectation DATETIME DEFAULT CURRENT_TIMESTAMP,
    affecte_par_user_id INT,
    notes TEXT,

    UNIQUE KEY unique_poste (poste_id),  -- Un seul benevole par poste
    INDEX idx_benevole (benevole_id),
    INDEX idx_poste (poste_id),
    FOREIGN KEY (poste_id) REFERENCES fdb_postes(id) ON DELETE CASCADE,
    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_vehicules
-- Vehicules des departements
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_vehicules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    departement_code VARCHAR(3),
    type ENUM('VPS', 'VPSP', 'VTP', 'VL', 'VLHR', 'PERSO') NOT NULL,
    immatriculation VARCHAR(20),
    marque_modele VARCHAR(100),
    indicatif VARCHAR(50),  -- 'RHUNE', 'IPARLA', 'AYOUS', 'OSSAU', 'ASPE'
    actif TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_departement (departement_code),
    INDEX idx_type (type),
    FOREIGN KEY (departement_code) REFERENCES fdb_departements(code) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_vehicule_dps
-- Attribution des vehicules aux DPS
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_vehicule_dps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicule_id INT NOT NULL,
    dps_id INT NOT NULL,
    numero_vps INT,  -- 1-12
    en_reserve TINYINT(1) DEFAULT 0,

    UNIQUE KEY unique_dps_numero (dps_id, numero_vps),
    INDEX idx_dps (dps_id),
    FOREIGN KEY (vehicule_id) REFERENCES fdb_vehicules(id) ON DELETE CASCADE,
    FOREIGN KEY (dps_id) REFERENCES fdb_dps(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_inscriptions
-- Demandes d'inscription des renforts exterieurs
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_inscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    departement_code VARCHAR(3),
    nom_demandeur VARCHAR(200) NOT NULL,
    email_demandeur VARCHAR(255) NOT NULL,
    telephone_demandeur VARCHAR(20),
    numero_eprotec VARCHAR(50),
    jour_arrivee VARCHAR(100),
    date_soumission DATETIME DEFAULT CURRENT_TIMESTAMP,
    statut ENUM('EN_ATTENTE', 'VALIDEE', 'REFUSEE') DEFAULT 'EN_ATTENTE',
    nb_vps INT DEFAULT 0,
    nb_vtp INT DEFAULT 0,
    nb_autres_vehicules INT DEFAULT 0,
    notes_admin TEXT,
    validee_par_user_id INT,
    date_validation DATETIME,

    INDEX idx_edition (edition_id),
    INDEX idx_statut (statut),
    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
    FOREIGN KEY (departement_code) REFERENCES fdb_departements(code) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_inscription_benevoles
-- Benevoles declares dans une inscription
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_inscription_benevoles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    inscription_id INT NOT NULL,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    role VARCHAR(100),  -- 'Chef de detachement', 'Secouriste n2', etc.
    est_chef_detachement TINYINT(1) DEFAULT 0,
    dispo_mercredi TINYINT(1) DEFAULT 1,
    dispo_jeudi TINYINT(1) DEFAULT 1,
    dispo_vendredi TINYINT(1) DEFAULT 1,
    dispo_samedi TINYINT(1) DEFAULT 1,
    dispo_dimanche TINYINT(1) DEFAULT 1,
    volontaire_vac TINYINT(1) DEFAULT 0,
    benevole_id INT DEFAULT NULL,  -- Lie apres validation

    INDEX idx_inscription (inscription_id),
    FOREIGN KEY (inscription_id) REFERENCES fdb_inscriptions(id) ON DELETE CASCADE,
    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_logs
-- Journal d'audit
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(50) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    details TEXT,
    ip_address VARCHAR(45),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_user (user_id),
    INDEX idx_action (action),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DONNEES DE REFERENCE: Competences
-- ============================================================
INSERT INTO fdb_competences (code, libelle, niveau_hierarchique, type, ordre_affichage) VALUES
('CDD', 'Chef de Dispositif', 1, 'operationnel', 1),
('CS', 'Chef de Secteur', 2, 'operationnel', 2),
('CP', 'Chef de Poste', 3, 'operationnel', 3),
('CE', 'Chef d''Equipe', 4, 'operationnel', 4),
('PSE2', 'Equipier Secouriste', 5, 'operationnel', 5),
('PSE1', 'Secouriste', 6, 'operationnel', 6),
('LAT', 'Logisticien', NULL, 'specialite', 10),
('OPC', 'Operateur PC', NULL, 'specialite', 11),
('Com', 'Photos/Videos Communication', NULL, 'specialite', 12),
('IDE', 'Infirmier Diplome d''Etat', NULL, 'medical', 20),
('Med', 'Medecin', NULL, 'medical', 21),
('AEP1', 'Aide et Ecoute Psychologique N1', NULL, 'specialite', 13),
('AEP2', 'Aide et Ecoute Psychologique N2', NULL, 'specialite', 14),
('P.VPS', 'Permis VPS', NULL, 'permis', 30),
('PES', 'Pilotage Embarcation de Sauvetage', NULL, 'permis', 31),
('BNSSA', 'Brevet National Securite Sauvetage Aquatique', NULL, 'diplome', 40)
ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

-- ============================================================
-- DONNEES DE REFERENCE: Departements
-- ============================================================
INSERT INTO fdb_departements (code, nom, km_aller) VALUES
('64', 'Pyrenees-Atlantiques', 0),
('25', 'Doubs', 915),
('26', 'Drome', 728),
('31', 'Haute-Garonne', 300),
('44', 'Loire-Atlantique', 532),
('49', 'Maine-et-Loire', 589),
('52', 'Haute-Marne', 939),
('57', 'Moselle', 1109),
('58', 'Nievre', 715),
('69', 'Rhone', 736),
('77', 'Seine-et-Marne', 784),
('81', 'Tarn', 379),
('82', 'Tarn-et-Garonne', 348),
('85', 'Vendee', 479),
('87', 'Haute-Vienne', 406)
ON DUPLICATE KEY UPDATE nom = VALUES(nom), km_aller = VALUES(km_aller);

-- ============================================================
-- DONNEES DE REFERENCE: Vehicules PC64 (indicatifs fixes)
-- ============================================================
INSERT INTO fdb_vehicules (departement_code, type, indicatif, actif) VALUES
('64', 'VPSP', 'RHUNE', 1),
('64', 'VPSP', 'IPARLA', 1),
('64', 'VPSP', 'AYOUS', 1),
('64', 'VPSP', 'OSSAU', 1),
('64', 'VPSP', 'ASPE', 1)
ON DUPLICATE KEY UPDATE indicatif = VALUES(indicatif);

-- ============================================================
-- VUE: v_fdb_benevoles_complet
-- Vue complete des benevoles avec leurs competences
-- ============================================================
CREATE OR REPLACE VIEW v_fdb_benevoles_complet AS
SELECT
    b.*,
    d.nom AS departement_nom,
    TIMESTAMPDIFF(YEAR, b.date_naissance, CURDATE()) AS age,
    CASE WHEN TIMESTAMPDIFF(YEAR, b.date_naissance, CURDATE()) < 18 THEN 1 ELSE 0 END AS est_mineur,
    GROUP_CONCAT(c.code ORDER BY c.ordre_affichage SEPARATOR ', ') AS competences_codes,
    GROUP_CONCAT(c.libelle ORDER BY c.ordre_affichage SEPARATOR ', ') AS competences_libelles,
    MIN(c.niveau_hierarchique) AS niveau_max_competence
FROM fdb_benevoles b
LEFT JOIN fdb_departements d ON b.departement_code = d.code
LEFT JOIN fdb_benevole_competences bc ON b.id = bc.benevole_id
LEFT JOIN fdb_competences c ON bc.competence_id = c.id
GROUP BY b.id;

-- ============================================================
-- VUE: v_fdb_dps_stats
-- Statistiques par DPS (postes pourvus, total, etc.)
-- ============================================================
CREATE OR REPLACE VIEW v_fdb_dps_stats AS
SELECT
    d.*,
    e.annee,
    COUNT(p.id) AS total_postes,
    COUNT(a.id) AS postes_pourvus,
    COUNT(p.id) - COUNT(a.id) AS postes_vides,
    CASE WHEN COUNT(p.id) > 0
         THEN ROUND(COUNT(a.id) * 100.0 / COUNT(p.id), 1)
         ELSE 0 END AS taux_remplissage
FROM fdb_dps d
JOIN fdb_editions e ON d.edition_id = e.id
LEFT JOIN fdb_postes p ON d.id = p.dps_id
LEFT JOIN fdb_affectations a ON p.id = a.poste_id
GROUP BY d.id;

-- ============================================================
-- VUE: v_fdb_affectations_benevole
-- Affectations par benevole avec details DPS
-- ============================================================
CREATE OR REPLACE VIEW v_fdb_affectations_benevole AS
SELECT
    b.id AS benevole_id,
    b.nom AS benevole_nom,
    b.prenom AS benevole_prenom,
    b.departement_code,
    d.id AS dps_id,
    d.nom AS dps_nom,
    d.type AS dps_type,
    d.date AS dps_date,
    d.heure_debut,
    d.heure_fin,
    d.duree_forfaitaire_heures,
    p.id AS poste_id,
    p.nom AS poste_nom,
    p.secteur,
    a.date_affectation
FROM fdb_affectations a
JOIN fdb_benevoles b ON a.benevole_id = b.id
JOIN fdb_postes p ON a.poste_id = p.id
JOIN fdb_dps d ON p.dps_id = d.id
ORDER BY b.nom, b.prenom, d.date, d.heure_debut;

-- ============================================================
-- VUE: v_fdb_stats_departement
-- Statistiques par departement pour les recaps
-- ============================================================
CREATE OR REPLACE VIEW v_fdb_stats_departement AS
SELECT
    dept.code AS departement_code,
    dept.nom AS departement_nom,
    dept.km_aller,
    e.id AS edition_id,
    e.annee,
    COUNT(DISTINCT b.id) AS nb_benevoles,
    COUNT(DISTINCT a.id) AS nb_affectations,
    SUM(COALESCE(dps.duree_forfaitaire_heures, 0)) AS total_heures,
    COUNT(DISTINCT v.id) AS nb_vehicules
FROM fdb_departements dept
CROSS JOIN fdb_editions e
LEFT JOIN fdb_benevoles b ON dept.code = b.departement_code AND b.actif = 1
LEFT JOIN fdb_affectations a ON b.id = a.benevole_id
LEFT JOIN fdb_postes p ON a.poste_id = p.id
LEFT JOIN fdb_dps dps ON p.dps_id = dps.id AND dps.edition_id = e.id
LEFT JOIN fdb_vehicules v ON dept.code = v.departement_code AND v.actif = 1
GROUP BY dept.code, e.id;
