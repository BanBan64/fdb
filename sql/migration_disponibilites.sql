-- ============================================================
-- FDB - Migration: Ajout gestion des disponibilites
-- ============================================================

-- Table des disponibilites par benevole et edition
CREATE TABLE IF NOT EXISTS fdb_disponibilites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    benevole_id INT NOT NULL,
    edition_id INT NOT NULL,
    dispo_mercredi TINYINT(1) DEFAULT 1,
    dispo_jeudi TINYINT(1) DEFAULT 1,
    dispo_vendredi TINYINT(1) DEFAULT 1,
    dispo_samedi TINYINT(1) DEFAULT 1,
    dispo_dimanche TINYINT(1) DEFAULT 1,
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_benevole_edition (benevole_id, edition_id),
    INDEX idx_edition (edition_id),
    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,
    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ajout colonne numero_nuit dans fdb_dps pour identifier les nuits 1-5
ALTER TABLE fdb_dps ADD COLUMN IF NOT EXISTS numero_nuit TINYINT DEFAULT NULL COMMENT 'Numero de nuit (1-5) pour les DPS de type NUIT';

-- Ajout colonne jour_semaine pour faciliter les filtres
ALTER TABLE fdb_dps ADD COLUMN IF NOT EXISTS jour_semaine ENUM('MER', 'JEU', 'VEN', 'SAM', 'DIM') DEFAULT NULL;

-- Ajout colonnes besoin dans fdb_dps pour comparer effectifs/besoins
ALTER TABLE fdb_dps ADD COLUMN IF NOT EXISTS besoin_vps INT DEFAULT 0 COMMENT 'Nombre de VPS necessaires';
ALTER TABLE fdb_dps ADD COLUMN IF NOT EXISTS besoin_effectif INT DEFAULT 0 COMMENT 'Effectif minimum requis';

-- Vue des disponibilites avec infos benevole
CREATE OR REPLACE VIEW v_fdb_disponibilites AS
SELECT
    d.*,
    b.nom, b.prenom, b.departement_code,
    e.annee
FROM fdb_disponibilites d
JOIN fdb_benevoles b ON d.benevole_id = b.id
JOIN fdb_editions e ON d.edition_id = e.id
WHERE b.actif = 1;

-- Vue enrichie des DPS avec stats par jour
CREATE OR REPLACE VIEW v_fdb_dps_planning AS
SELECT
    d.*,
    e.annee,
    DAYNAME(d.date) AS jour_nom,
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
