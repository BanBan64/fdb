-- ============================================================
-- FDB - Migration: Systeme Disponibilites PC64
-- Version 2: Utilise fdb_benevoles existants (dept 64)
-- ============================================================

-- Note: On ne cree plus de table fdb_membres_pc64 separee
-- Les benevoles PC64 sont deja dans fdb_benevoles avec departement_code = '64'

-- Table des reponses au formulaire Disponibilites 64
CREATE TABLE IF NOT EXISTS fdb_reponses_dispo_64 (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    benevole_id INT NOT NULL,  -- Reference vers fdb_benevoles (dept 64)

    -- Disponibilites par jour
    dispo_mercredi TINYINT(1) DEFAULT 0,
    dispo_jeudi TINYINT(1) DEFAULT 0,
    dispo_vendredi TINYINT(1) DEFAULT 0,
    dispo_samedi TINYINT(1) DEFAULT 0,
    dispo_dimanche TINYINT(1) DEFAULT 0,

    -- Preferences nuit/jour
    pref_nuit TINYINT(1) DEFAULT 0 COMMENT 'Prefere les nuits',
    pref_jour TINYINT(1) DEFAULT 0 COMMENT 'Prefere les jours',
    pref_indifferent TINYINT(1) DEFAULT 1 COMMENT 'Indifferent nuit/jour',

    -- Volontariats speciaux
    volontaire_vac TINYINT(1) DEFAULT 0 COMMENT 'Volontaire arenes vaches',
    volontaire_log TINYINT(1) DEFAULT 0 COMMENT 'Volontaire logistique',

    -- Competences declarees
    competence_pse1 TINYINT(1) DEFAULT 0,
    competence_pse2 TINYINT(1) DEFAULT 0,
    competence_ci TINYINT(1) DEFAULT 0,
    competence_chef_equipe TINYINT(1) DEFAULT 0,
    competence_chef_secteur TINYINT(1) DEFAULT 0,
    competence_chef_dispositif TINYINT(1) DEFAULT 0,
    permis_vps TINYINT(1) DEFAULT 0 COMMENT 'Peut conduire VPS',

    -- Infos complementaires
    commentaires TEXT,
    email_contact VARCHAR(255) DEFAULT NULL,
    telephone_contact VARCHAR(20) DEFAULT NULL,

    -- Metadata
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_benevole_edition (benevole_id, edition_id),
    INDEX idx_edition (edition_id),
    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vue des statistiques par edition
CREATE OR REPLACE VIEW v_fdb_stats_dispo_64 AS
SELECT
    r.edition_id,
    e.annee,
    COUNT(*) AS total_reponses,
    SUM(r.dispo_mercredi) AS dispo_mercredi,
    SUM(r.dispo_jeudi) AS dispo_jeudi,
    SUM(r.dispo_vendredi) AS dispo_vendredi,
    SUM(r.dispo_samedi) AS dispo_samedi,
    SUM(r.dispo_dimanche) AS dispo_dimanche,
    SUM(r.pref_nuit) AS pref_nuit,
    SUM(r.pref_jour) AS pref_jour,
    SUM(r.pref_indifferent) AS pref_indifferent,
    SUM(r.volontaire_vac) AS volontaire_vac,
    SUM(r.volontaire_log) AS volontaire_log,
    SUM(r.competence_pse1) AS competence_pse1,
    SUM(r.competence_pse2) AS competence_pse2,
    SUM(r.competence_ci) AS competence_ci,
    SUM(r.competence_chef_equipe) AS competence_chef_equipe,
    SUM(r.competence_chef_secteur) AS competence_chef_secteur,
    SUM(r.competence_chef_dispositif) AS competence_chef_dispositif,
    SUM(r.permis_vps) AS permis_vps
FROM fdb_reponses_dispo_64 r
JOIN fdb_editions e ON r.edition_id = e.id
GROUP BY r.edition_id;
