-- ============================================================
-- FDB - Fêtes de Bayonne - Schema MySQL v2
-- Architecture avec éditions indépendantes
-- Protection Civile des Pyrénées Atlantiques (PC64)
-- ============================================================

-- Préfixe des tables: fdb_

-- ============================================================
-- TABLE: fdb_users
-- Utilisateurs de l'application FDB (authentification)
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

-- ============================================================
-- TABLE: fdb_editions
-- Éditions annuelles (chaque année est indépendante)
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_editions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    annee INT NOT NULL UNIQUE,
    nom VARCHAR(100),                          -- Ex: "Fêtes de Bayonne 2025"
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    statut ENUM('preparation', 'active', 'terminee', 'archivee') DEFAULT 'preparation',

    -- Tarifs remboursement pour cette édition
    tarif_heure_is DECIMAL(10,2) DEFAULT 4.00,
    tarif_jour_vps DECIMAL(10,2) DEFAULT 290.00,
    tarif_jour_vtp DECIMAL(10,2) DEFAULT 100.00,
    tarif_jour_vl DECIMAL(10,2) DEFAULT 75.00,
    tarif_km DECIMAL(10,4) DEFAULT 0.50,
    km_locaux_vps_jour INT DEFAULT 40,
    km_locaux_vtp_jour INT DEFAULT 10,

    -- Paramètres
    inscriptions_ouvertes TINYINT(1) DEFAULT 0,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_annee (annee),
    INDEX idx_statut (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_departements
-- Départements participants (référentiel global)
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_departements (
    code VARCHAR(3) PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    region VARCHAR(100),
    km_aller INT DEFAULT 0,                    -- Distance aller vers Bayonne
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_competences
-- Compétences possibles (référentiel global)
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_competences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(10) NOT NULL UNIQUE,
    libelle VARCHAR(100) NOT NULL,
    type ENUM('operationnel', 'medical', 'permis', 'specialite') NOT NULL,
    niveau_hierarchique INT DEFAULT NULL,      -- 1=CDD (plus haut), NULL=spécialité
    description TEXT,
    ordre_affichage INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_type (type),
    INDEX idx_ordre (ordre_affichage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_benevoles
-- Bénévoles inscrits à une édition spécifique
-- Chaque ligne = un bénévole pour UNE édition
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_benevoles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,

    -- Identité
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    date_naissance DATE,
    sexe ENUM('H', 'F') NOT NULL,

    -- Coordonnées
    email VARCHAR(255),
    telephone VARCHAR(20),

    -- Département d'origine
    departement_code VARCHAR(3),

    -- Options spécifiques
    volontaire_log TINYINT(1) DEFAULT 0,       -- Volontaire équipe logistique
    volontaire_vac TINYINT(1) DEFAULT 0,       -- Volontaire arène vaches

    -- Statut pour cette édition
    statut ENUM('inscrit', 'valide', 'refuse', 'annule') DEFAULT 'inscrit',

    -- Hébergement
    hebergement_pc TINYINT(1) DEFAULT 0,       -- Hébergé par PC64

    notes TEXT,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
    FOREIGN KEY (departement_code) REFERENCES fdb_departements(code),

    INDEX idx_edition (edition_id),
    INDEX idx_nom (nom, prenom),
    INDEX idx_departement (departement_code),
    INDEX idx_statut (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_benevole_competences
-- Compétences d'un bénévole pour une édition
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_benevole_competences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    benevole_id INT NOT NULL,
    competence_id INT NOT NULL,
    date_obtention DATE,
    date_expiration DATE,
    valide TINYINT(1) DEFAULT 1,

    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,
    FOREIGN KEY (competence_id) REFERENCES fdb_competences(id) ON DELETE CASCADE,

    UNIQUE KEY uk_benevole_competence (benevole_id, competence_id),
    INDEX idx_benevole (benevole_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_vehicules
-- Véhicules disponibles pour une édition
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_vehicules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,

    type ENUM('VPS', 'VTP', 'VL', 'VPSP', 'Autre') NOT NULL,
    immatriculation VARCHAR(20),
    denomination VARCHAR(100),                  -- Ex: "VPS 64-01"
    departement_code VARCHAR(3),

    -- Disponibilité
    disponible TINYINT(1) DEFAULT 1,

    notes TEXT,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
    FOREIGN KEY (departement_code) REFERENCES fdb_departements(code),

    INDEX idx_edition (edition_id),
    INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_dps
-- DPS (Dispositifs Prévisionnels de Secours) d'une édition
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_dps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,

    nom VARCHAR(100) NOT NULL,                 -- Ex: "Nuit 1", "Jour 2", "Vaches matin J3"
    type ENUM('nuit', 'jour', 'vaches', 'autre') NOT NULL,
    date_dps DATE NOT NULL,

    heure_debut TIME,
    heure_fin TIME,
    duree_heures DECIMAL(4,2),                 -- Durée en heures (calculée ou saisie)

    lieu VARCHAR(255),
    description TEXT,

    -- Effectifs prévus
    effectif_prevu INT DEFAULT 0,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,

    INDEX idx_edition (edition_id),
    INDEX idx_date (date_dps),
    INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_postes
-- Postes dans un DPS (chaque poste = une place à affecter)
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_postes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dps_id INT NOT NULL,

    nom VARCHAR(100) NOT NULL,                 -- Ex: "Chef de secteur", "Équipier 1"
    competence_requise_id INT,                 -- Compétence minimum requise
    obligatoire TINYINT(1) DEFAULT 1,          -- Poste obligatoire ou optionnel

    ordre_affichage INT DEFAULT 0,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (dps_id) REFERENCES fdb_dps(id) ON DELETE CASCADE,
    FOREIGN KEY (competence_requise_id) REFERENCES fdb_competences(id),

    INDEX idx_dps (dps_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_affectations
-- Affectation d'un bénévole à un poste
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_affectations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    poste_id INT NOT NULL,
    benevole_id INT NOT NULL,

    statut ENUM('prevue', 'confirmee', 'annulee') DEFAULT 'prevue',

    notes TEXT,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (poste_id) REFERENCES fdb_postes(id) ON DELETE CASCADE,
    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,

    UNIQUE KEY uk_poste_benevole (poste_id, benevole_id),
    INDEX idx_poste (poste_id),
    INDEX idx_benevole (benevole_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_vehicule_dps
-- Véhicules affectés à un DPS
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_vehicule_dps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicule_id INT NOT NULL,
    dps_id INT NOT NULL,

    chauffeur_id INT,                          -- Bénévole conducteur

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (vehicule_id) REFERENCES fdb_vehicules(id) ON DELETE CASCADE,
    FOREIGN KEY (dps_id) REFERENCES fdb_dps(id) ON DELETE CASCADE,
    FOREIGN KEY (chauffeur_id) REFERENCES fdb_benevoles(id) ON DELETE SET NULL,

    UNIQUE KEY uk_vehicule_dps (vehicule_id, dps_id),
    INDEX idx_dps (dps_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_contacts_departement
-- Contacts par département pour une édition
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_contacts_departement (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    departement_code VARCHAR(3) NOT NULL,

    responsable_nom VARCHAR(100),
    responsable_email VARCHAR(255),
    responsable_telephone VARCHAR(20),

    notes TEXT,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
    FOREIGN KEY (departement_code) REFERENCES fdb_departements(code),

    UNIQUE KEY uk_edition_dept (edition_id, departement_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABLE: fdb_logs
-- Historique des actions
-- ============================================================
CREATE TABLE IF NOT EXISTS fdb_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    edition_id INT,
    action VARCHAR(50) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    details TEXT,
    ip_address VARCHAR(45),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES fdb_users(id) ON DELETE SET NULL,
    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE SET NULL,

    INDEX idx_user (user_id),
    INDEX idx_edition (edition_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DONNÉES DE RÉFÉRENCE
-- ============================================================

-- Compétences opérationnelles (hiérarchie)
INSERT INTO fdb_competences (code, libelle, type, niveau_hierarchique, ordre_affichage) VALUES
('CDD', 'Chef de Dispositif', 'operationnel', 1, 10),
('CS', 'Chef de Secteur', 'operationnel', 2, 20),
('CP', 'Chef de Poste', 'operationnel', 3, 30),
('CE', 'Chef d\'Équipe', 'operationnel', 4, 40),
('PSE2', 'Équipier Secouriste PSE2', 'operationnel', 5, 50),
('PSE1', 'Équipier Secouriste PSE1', 'operationnel', 6, 60)
ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

-- Compétences médicales
INSERT INTO fdb_competences (code, libelle, type, ordre_affichage) VALUES
('IDE', 'Infirmier(e)', 'medical', 100),
('MEDC', 'Médecin', 'medical', 110)
ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

-- Permis
INSERT INTO fdb_competences (code, libelle, type, ordre_affichage) VALUES
('PB', 'Permis B', 'permis', 200),
('PVPS', 'Permis VPS (>3.5T)', 'permis', 210)
ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

-- Spécialités
INSERT INTO fdb_competences (code, libelle, type, ordre_affichage) VALUES
('LOG', 'Logistique', 'specialite', 300),
('VAC', 'Arène Vaches', 'specialite', 310)
ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

-- Départements (quelques exemples)
INSERT INTO fdb_departements (code, nom, region, km_aller) VALUES
('64', 'Pyrénées-Atlantiques', 'Nouvelle-Aquitaine', 0),
('40', 'Landes', 'Nouvelle-Aquitaine', 60),
('33', 'Gironde', 'Nouvelle-Aquitaine', 200),
('31', 'Haute-Garonne', 'Occitanie', 300),
('65', 'Hautes-Pyrénées', 'Occitanie', 150),
('32', 'Gers', 'Occitanie', 180),
('47', 'Lot-et-Garonne', 'Nouvelle-Aquitaine', 180),
('24', 'Dordogne', 'Nouvelle-Aquitaine', 280),
('17', 'Charente-Maritime', 'Nouvelle-Aquitaine', 350),
('75', 'Paris', 'Île-de-France', 800),
('69', 'Rhône', 'Auvergne-Rhône-Alpes', 650),
('13', 'Bouches-du-Rhône', 'Provence-Alpes-Côte d\'Azur', 700)
ON DUPLICATE KEY UPDATE nom = VALUES(nom);
