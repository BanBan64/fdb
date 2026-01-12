-- ============================================================================
-- BASE DE DONNÉES - Application Gestion Plannings DPS Fêtes de Bayonne
-- ============================================================================
-- Version: 1.0
-- Date: Décembre 2025
-- Compatible: PostgreSQL 16+ / MySQL 8.0+
-- ============================================================================

-- Note: Ce script est écrit pour PostgreSQL. 
-- Pour MySQL, remplacer SERIAL par AUTO_INCREMENT et adapter les types ENUM.

-- ============================================================================
-- SUPPRESSION DES TABLES EXISTANTES (dans l'ordre inverse des dépendances)
-- ============================================================================

DROP TABLE IF EXISTS affectations CASCADE;
DROP TABLE IF EXISTS postes CASCADE;
DROP TABLE IF EXISTS vehicule_dps CASCADE;
DROP TABLE IF EXISTS inscription_benevoles CASCADE;
DROP TABLE IF EXISTS inscriptions CASCADE;
DROP TABLE IF EXISTS benevole_competences CASCADE;
DROP TABLE IF EXISTS benevole_disponibilites CASCADE;
DROP TABLE IF EXISTS vehicules CASCADE;
DROP TABLE IF EXISTS benevoles CASCADE;
DROP TABLE IF EXISTS dps CASCADE;
DROP TABLE IF EXISTS editions CASCADE;
DROP TABLE IF EXISTS competences CASCADE;
DROP TABLE IF EXISTS departements CASCADE;
DROP TABLE IF EXISTS users CASCADE;

-- ============================================================================
-- TABLE: users (Utilisateurs de l'application)
-- ============================================================================

CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'lecteur' CHECK (role IN ('admin', 'adjoint', 'lecteur')),
    actif BOOLEAN DEFAULT TRUE,
    derniere_connexion TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_role ON users(role);

-- ============================================================================
-- TABLE: departements
-- ============================================================================

CREATE TABLE departements (
    code VARCHAR(3) PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    email_responsable VARCHAR(255),
    telephone_responsable VARCHAR(20),
    km_aller INTEGER DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================================
-- TABLE: competences
-- ============================================================================

CREATE TABLE competences (
    id SERIAL PRIMARY KEY,
    code VARCHAR(10) UNIQUE NOT NULL,
    libelle VARCHAR(100) NOT NULL,
    libelle_court VARCHAR(20),
    niveau_hierarchique INTEGER, -- 1=CDD (plus haut), 6=PSE1 (plus bas), NULL=spécialité
    type VARCHAR(20) NOT NULL CHECK (type IN ('operationnel', 'medical', 'permis', 'specialite', 'diplome')),
    description TEXT,
    ordre_affichage INTEGER DEFAULT 0,
    actif BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_competences_code ON competences(code);
CREATE INDEX idx_competences_type ON competences(type);
CREATE INDEX idx_competences_niveau ON competences(niveau_hierarchique);

-- ============================================================================
-- TABLE: editions (Années/Éditions des Fêtes)
-- ============================================================================

CREATE TABLE editions (
    id SERIAL PRIMARY KEY,
    annee INTEGER UNIQUE NOT NULL,
    nom VARCHAR(100), -- Ex: "Fêtes de Bayonne 2025"
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    active BOOLEAN DEFAULT FALSE,
    -- Tarifs
    tarif_heure_is DECIMAL(10,2) DEFAULT 4.00,
    tarif_jour_vps DECIMAL(10,2) DEFAULT 290.00,
    tarif_jour_vtp DECIMAL(10,2) DEFAULT 100.00,
    tarif_jour_vl DECIMAL(10,2) DEFAULT 75.00,
    tarif_km DECIMAL(10,4) DEFAULT 0.50,
    -- KM locaux forfaitaires par jour
    km_locaux_vps_jour INTEGER DEFAULT 40,
    km_locaux_vtp_jour INTEGER DEFAULT 10,
    -- Durées forfaitaires (en heures)
    duree_nuit INTEGER DEFAULT 11,
    duree_jour_standard INTEGER DEFAULT 8,
    duree_logistique_jour INTEGER DEFAULT 10,
    duree_journee_enfants INTEGER DEFAULT 8,
    duree_karrikaldi INTEGER DEFAULT 5,
    duree_courses_vaches INTEGER DEFAULT 4,
    duree_defile INTEGER DEFAULT 3,
    duree_ouverture INTEGER DEFAULT 3,
    duree_roi_leon INTEGER DEFAULT 2,
    -- Informations pratiques
    telephone_astreinte VARCHAR(20),
    indicatif_radio VARCHAR(50),
    lieu_repas TEXT,
    horaires_repas TEXT,
    consignes_generales TEXT,
    -- Métadonnées
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_editions_annee ON editions(annee);
CREATE INDEX idx_editions_active ON editions(active);

-- ============================================================================
-- TABLE: benevoles
-- ============================================================================

CREATE TABLE benevoles (
    id SERIAL PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    date_naissance DATE,
    sexe CHAR(1) CHECK (sexe IN ('H', 'F')),
    departement_code VARCHAR(3) REFERENCES departements(code),
    email VARCHAR(255),
    telephone VARCHAR(20),
    adresse TEXT,
    -- Volontariats spéciaux
    volontaire_log BOOLEAN DEFAULT FALSE, -- Volontaire équipe logistique
    volontaire_vac BOOLEAN DEFAULT FALSE, -- Volontaire arène vaches
    -- Statut
    actif BOOLEAN DEFAULT TRUE,
    notes TEXT,
    -- Métadonnées
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_benevoles_departement ON benevoles(departement_code);
CREATE INDEX idx_benevoles_nom_prenom ON benevoles(nom, prenom);
CREATE INDEX idx_benevoles_actif ON benevoles(actif);

-- ============================================================================
-- TABLE: benevole_competences (N:M)
-- ============================================================================

CREATE TABLE benevole_competences (
    benevole_id INTEGER NOT NULL REFERENCES benevoles(id) ON DELETE CASCADE,
    competence_id INTEGER NOT NULL REFERENCES competences(id) ON DELETE CASCADE,
    date_obtention DATE,
    date_validite DATE, -- Pour les compétences à renouveler
    numero_diplome VARCHAR(100),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (benevole_id, competence_id)
);

-- Index
CREATE INDEX idx_benevole_competences_benevole ON benevole_competences(benevole_id);
CREATE INDEX idx_benevole_competences_competence ON benevole_competences(competence_id);

-- ============================================================================
-- TABLE: vehicules
-- ============================================================================

CREATE TABLE vehicules (
    id SERIAL PRIMARY KEY,
    departement_code VARCHAR(3) REFERENCES departements(code),
    type VARCHAR(10) NOT NULL CHECK (type IN ('VPS', 'VPSP', 'VTP', 'VL', 'VLHR', 'PERSO')),
    immatriculation VARCHAR(20),
    marque_modele VARCHAR(100),
    indicatif VARCHAR(50), -- Ex: 'RHUNE', 'IPARLA', 'AYOUS', 'OSSAU', 'ASPE'
    capacite_places INTEGER,
    actif BOOLEAN DEFAULT TRUE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_vehicules_departement ON vehicules(departement_code);
CREATE INDEX idx_vehicules_type ON vehicules(type);
CREATE INDEX idx_vehicules_indicatif ON vehicules(indicatif);

-- ============================================================================
-- TABLE: dps (Dispositifs Prévisionnels de Secours)
-- ============================================================================

CREATE TABLE dps (
    id SERIAL PRIMARY KEY,
    edition_id INTEGER NOT NULL REFERENCES editions(id) ON DELETE CASCADE,
    nom VARCHAR(200) NOT NULL,
    type VARCHAR(10) NOT NULL CHECK (type IN ('NUIT', 'JOUR')),
    categorie VARCHAR(100), -- 'Courses de vaches', 'Roi Léon', 'Karrikaldi', etc.
    date DATE NOT NULL,
    heure_rassemblement TIME,
    heure_debut TIME NOT NULL,
    heure_fin TIME NOT NULL,
    lieu VARCHAR(200),
    description TEXT,
    -- Contraintes
    mineurs_autorises BOOLEAN DEFAULT TRUE,
    -- Statut et affichage
    actif BOOLEAN DEFAULT TRUE,
    ordre_affichage INTEGER DEFAULT 0,
    couleur VARCHAR(7), -- Code couleur hex pour l'affichage
    -- Métadonnées
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_dps_edition ON dps(edition_id);
CREATE INDEX idx_dps_date ON dps(date);
CREATE INDEX idx_dps_type ON dps(type);
CREATE INDEX idx_dps_categorie ON dps(categorie);

-- ============================================================================
-- TABLE: postes (Postes au sein d'un DPS)
-- ============================================================================

CREATE TABLE postes (
    id SERIAL PRIMARY KEY,
    dps_id INTEGER NOT NULL REFERENCES dps(id) ON DELETE CASCADE,
    nom VARCHAR(200) NOT NULL,
    secteur VARCHAR(100), -- 'COMMANDEMENT', 'PRM', 'VPS 1', 'ARENE', etc.
    sous_secteur VARCHAR(100), -- Pour regroupement supplémentaire
    competence_requise_id INTEGER REFERENCES competences(id),
    -- Contraintes spéciales
    necessite_permis_vps BOOLEAN DEFAULT FALSE,
    necessite_volontaire_vac BOOLEAN DEFAULT FALSE,
    mineurs_autorises BOOLEAN DEFAULT TRUE, -- Surcharge la valeur du DPS parent
    -- Association véhicule
    vehicule_associe VARCHAR(50), -- 'VPS 1', 'VPS 2', etc. pour lier à vehicule_dps
    -- Affichage
    ordre_affichage INTEGER DEFAULT 0,
    description TEXT,
    -- Métadonnées
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_postes_dps ON postes(dps_id);
CREATE INDEX idx_postes_secteur ON postes(secteur);
CREATE INDEX idx_postes_competence ON postes(competence_requise_id);

-- ============================================================================
-- TABLE: affectations
-- ============================================================================

CREATE TABLE affectations (
    id SERIAL PRIMARY KEY,
    poste_id INTEGER NOT NULL REFERENCES postes(id) ON DELETE CASCADE,
    benevole_id INTEGER NOT NULL REFERENCES benevoles(id) ON DELETE CASCADE,
    -- Métadonnées
    date_affectation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    affecte_par_user_id INTEGER REFERENCES users(id),
    notes TEXT,
    -- Contrainte: un seul bénévole par poste
    UNIQUE (poste_id)
);

-- Index
CREATE INDEX idx_affectations_poste ON affectations(poste_id);
CREATE INDEX idx_affectations_benevole ON affectations(benevole_id);

-- ============================================================================
-- TABLE: vehicule_dps (Attribution des véhicules aux DPS)
-- ============================================================================

CREATE TABLE vehicule_dps (
    id SERIAL PRIMARY KEY,
    vehicule_id INTEGER NOT NULL REFERENCES vehicules(id) ON DELETE CASCADE,
    dps_id INTEGER NOT NULL REFERENCES dps(id) ON DELETE CASCADE,
    numero_vps INTEGER, -- Position 1-12
    en_reserve BOOLEAN DEFAULT FALSE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Contrainte: un seul véhicule par position par DPS
    UNIQUE (dps_id, numero_vps)
);

-- Index
CREATE INDEX idx_vehicule_dps_dps ON vehicule_dps(dps_id);
CREATE INDEX idx_vehicule_dps_vehicule ON vehicule_dps(vehicule_id);

-- ============================================================================
-- TABLE: inscriptions (Demandes d'inscription des renforts)
-- ============================================================================

CREATE TABLE inscriptions (
    id SERIAL PRIMARY KEY,
    edition_id INTEGER NOT NULL REFERENCES editions(id) ON DELETE CASCADE,
    departement_code VARCHAR(3) NOT NULL REFERENCES departements(code),
    -- Informations demandeur
    nom_demandeur VARCHAR(200) NOT NULL,
    email_demandeur VARCHAR(255) NOT NULL,
    telephone_demandeur VARCHAR(20),
    numero_eprotec VARCHAR(50),
    -- Arrivée
    jour_arrivee VARCHAR(100),
    date_arrivee DATE,
    heure_arrivee_prevue TIME,
    -- Véhicules
    nb_vps INTEGER DEFAULT 0,
    nb_vtp INTEGER DEFAULT 0,
    nb_vl INTEGER DEFAULT 0,
    nb_autres_vehicules INTEGER DEFAULT 0,
    -- Statut
    statut VARCHAR(20) DEFAULT 'EN_ATTENTE' CHECK (statut IN ('EN_ATTENTE', 'VALIDEE', 'REFUSEE', 'ANNULEE')),
    date_soumission TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Validation
    validee_par_user_id INTEGER REFERENCES users(id),
    date_validation TIMESTAMP,
    notes_admin TEXT,
    motif_refus TEXT,
    -- Métadonnées
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_inscriptions_edition ON inscriptions(edition_id);
CREATE INDEX idx_inscriptions_departement ON inscriptions(departement_code);
CREATE INDEX idx_inscriptions_statut ON inscriptions(statut);

-- ============================================================================
-- TABLE: inscription_benevoles (Bénévoles dans une inscription)
-- ============================================================================

CREATE TABLE inscription_benevoles (
    id SERIAL PRIMARY KEY,
    inscription_id INTEGER NOT NULL REFERENCES inscriptions(id) ON DELETE CASCADE,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    role VARCHAR(100), -- 'Chef de détachement', 'Secouriste n°2', etc.
    est_chef_detachement BOOLEAN DEFAULT FALSE,
    -- Disponibilités
    dispo_mercredi BOOLEAN DEFAULT TRUE,
    dispo_jeudi BOOLEAN DEFAULT TRUE,
    dispo_vendredi BOOLEAN DEFAULT TRUE,
    dispo_samedi BOOLEAN DEFAULT TRUE,
    dispo_dimanche BOOLEAN DEFAULT TRUE,
    -- Volontariats
    volontaire_vac BOOLEAN DEFAULT FALSE,
    -- Lien vers bénévole créé après validation
    benevole_id INTEGER REFERENCES benevoles(id),
    -- Métadonnées
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Index
CREATE INDEX idx_inscription_benevoles_inscription ON inscription_benevoles(inscription_id);
CREATE INDEX idx_inscription_benevoles_benevole ON inscription_benevoles(benevole_id);

-- ============================================================================
-- TABLE: benevole_disponibilites (Disponibilités détaillées - pour bénévoles 64)
-- ============================================================================

CREATE TABLE benevole_disponibilites (
    id SERIAL PRIMARY KEY,
    benevole_id INTEGER NOT NULL REFERENCES benevoles(id) ON DELETE CASCADE,
    edition_id INTEGER NOT NULL REFERENCES editions(id) ON DELETE CASCADE,
    dps_id INTEGER REFERENCES dps(id) ON DELETE CASCADE, -- NULL = disponibilité générale sur une date
    date DATE,
    disponible BOOLEAN DEFAULT TRUE,
    commentaire TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Un seul enregistrement par bénévole/DPS ou bénévole/date
    UNIQUE (benevole_id, edition_id, dps_id),
    UNIQUE (benevole_id, edition_id, date)
);

-- Index
CREATE INDEX idx_benevole_disponibilites_benevole ON benevole_disponibilites(benevole_id);
CREATE INDEX idx_benevole_disponibilites_edition ON benevole_disponibilites(edition_id);
CREATE INDEX idx_benevole_disponibilites_dps ON benevole_disponibilites(dps_id);

-- ============================================================================
-- VUES UTILES
-- ============================================================================

-- Vue: Bénévoles avec leur âge et statut mineur
CREATE OR REPLACE VIEW v_benevoles_complet AS
SELECT 
    b.*,
    EXTRACT(YEAR FROM AGE(CURRENT_DATE, b.date_naissance)) AS age,
    CASE 
        WHEN b.date_naissance IS NULL THEN NULL
        WHEN EXTRACT(YEAR FROM AGE(CURRENT_DATE, b.date_naissance)) < 18 THEN TRUE
        ELSE FALSE
    END AS est_mineur,
    d.nom AS departement_nom,
    STRING_AGG(c.code, ', ' ORDER BY c.niveau_hierarchique NULLS LAST) AS competences_codes
FROM benevoles b
LEFT JOIN departements d ON b.departement_code = d.code
LEFT JOIN benevole_competences bc ON b.id = bc.benevole_id
LEFT JOIN competences c ON bc.competence_id = c.id
GROUP BY b.id, d.nom;

-- Vue: Postes avec informations DPS et statut affectation
CREATE OR REPLACE VIEW v_postes_affectations AS
SELECT 
    p.*,
    dps.nom AS dps_nom,
    dps.type AS dps_type,
    dps.date AS dps_date,
    dps.heure_debut AS dps_heure_debut,
    dps.heure_fin AS dps_heure_fin,
    c.code AS competence_code,
    c.libelle AS competence_libelle,
    a.id AS affectation_id,
    a.benevole_id,
    b.nom AS benevole_nom,
    b.prenom AS benevole_prenom,
    b.departement_code AS benevole_departement
FROM postes p
JOIN dps ON p.dps_id = dps.id
LEFT JOIN competences c ON p.competence_requise_id = c.id
LEFT JOIN affectations a ON p.id = a.poste_id
LEFT JOIN benevoles b ON a.benevole_id = b.id;

-- Vue: Calcul des heures par bénévole
CREATE OR REPLACE VIEW v_heures_benevoles AS
SELECT 
    b.id AS benevole_id,
    b.nom,
    b.prenom,
    b.departement_code,
    e.id AS edition_id,
    e.annee,
    COUNT(DISTINCT CASE WHEN dps.type = 'NUIT' THEN dps.id END) AS nb_nuits,
    COUNT(DISTINCT CASE WHEN dps.type = 'JOUR' THEN dps.id END) AS nb_jours,
    SUM(CASE 
        WHEN dps.type = 'NUIT' THEN e.duree_nuit
        WHEN dps.categorie = 'Karrikaldi' THEN e.duree_karrikaldi
        WHEN dps.categorie = 'Courses de vaches' THEN e.duree_courses_vaches
        WHEN dps.categorie = 'Roi Léon' THEN e.duree_roi_leon
        WHEN dps.categorie = 'Défilé' THEN e.duree_defile
        WHEN dps.categorie = 'Ouverture' THEN e.duree_ouverture
        WHEN dps.categorie = 'Journée des enfants' THEN e.duree_journee_enfants
        ELSE e.duree_jour_standard
    END) AS total_heures
FROM benevoles b
JOIN affectations a ON b.id = a.benevole_id
JOIN postes p ON a.poste_id = p.id
JOIN dps ON p.dps_id = dps.id
JOIN editions e ON dps.edition_id = e.id
GROUP BY b.id, b.nom, b.prenom, b.departement_code, e.id, e.annee;

-- ============================================================================
-- FONCTIONS UTILES
-- ============================================================================

-- Fonction: Vérifier si un bénévole peut être affecté à un poste
CREATE OR REPLACE FUNCTION check_affectation_valide(
    p_benevole_id INTEGER,
    p_poste_id INTEGER
) RETURNS TABLE (
    est_valide BOOLEAN,
    message TEXT
) AS $$
DECLARE
    v_benevole RECORD;
    v_poste RECORD;
    v_competence_benevole INTEGER;
    v_competence_requise INTEGER;
BEGIN
    -- Récupérer les infos du bénévole
    SELECT b.*, 
           EXTRACT(YEAR FROM AGE(CURRENT_DATE, b.date_naissance)) AS age
    INTO v_benevole
    FROM benevoles b
    WHERE b.id = p_benevole_id;
    
    -- Récupérer les infos du poste et DPS
    SELECT p.*, dps.mineurs_autorises AS dps_mineurs_ok, dps.type AS dps_type,
           c.niveau_hierarchique AS niveau_requis
    INTO v_poste
    FROM postes p
    JOIN dps ON p.dps_id = dps.id
    LEFT JOIN competences c ON p.competence_requise_id = c.id
    WHERE p.id = p_poste_id;
    
    -- Vérification mineur
    IF v_benevole.age < 18 AND (NOT v_poste.dps_mineurs_ok OR NOT v_poste.mineurs_autorises OR v_poste.dps_type = 'NUIT') THEN
        RETURN QUERY SELECT FALSE, 'Mineur non autorisé sur ce poste/DPS';
        RETURN;
    END IF;
    
    -- Vérification permis VPS
    IF v_poste.necessite_permis_vps THEN
        IF NOT EXISTS (
            SELECT 1 FROM benevole_competences bc
            JOIN competences c ON bc.competence_id = c.id
            WHERE bc.benevole_id = p_benevole_id AND c.code = 'P.VPS'
        ) THEN
            RETURN QUERY SELECT FALSE, 'Permis VPS requis';
            RETURN;
        END IF;
    END IF;
    
    -- Vérification volontaire VAC
    IF v_poste.necessite_volontaire_vac AND NOT v_benevole.volontaire_vac THEN
        RETURN QUERY SELECT FALSE, 'Volontaire arène (VAC) requis';
        RETURN;
    END IF;
    
    -- Vérification compétence (si requise)
    IF v_poste.niveau_requis IS NOT NULL THEN
        -- Récupérer le meilleur niveau du bénévole (le plus bas = le meilleur)
        SELECT MIN(c.niveau_hierarchique)
        INTO v_competence_benevole
        FROM benevole_competences bc
        JOIN competences c ON bc.competence_id = c.id
        WHERE bc.benevole_id = p_benevole_id
          AND c.niveau_hierarchique IS NOT NULL;
        
        IF v_competence_benevole IS NULL OR v_competence_benevole > v_poste.niveau_requis THEN
            RETURN QUERY SELECT FALSE, 'Compétence insuffisante';
            RETURN;
        END IF;
    END IF;
    
    -- Tout est OK
    RETURN QUERY SELECT TRUE, 'OK';
END;
$$ LANGUAGE plpgsql;

-- ============================================================================
-- TRIGGERS
-- ============================================================================

-- Trigger: Mise à jour automatique de updated_at
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER tr_users_updated_at
    BEFORE UPDATE ON users
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER tr_benevoles_updated_at
    BEFORE UPDATE ON benevoles
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER tr_editions_updated_at
    BEFORE UPDATE ON editions
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER tr_dps_updated_at
    BEFORE UPDATE ON dps
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER tr_inscriptions_updated_at
    BEFORE UPDATE ON inscriptions
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

-- ============================================================================
-- FIN DU SCRIPT
-- ============================================================================

COMMENT ON DATABASE current_database IS 'Base de données pour la gestion des plannings DPS des Fêtes de Bayonne - Protection Civile 64';
