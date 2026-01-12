-- ============================================================
-- FDB - Migration: Benevoles lies a une edition
-- Les benevoles ne sont plus permanents, ils sont specifiques a chaque edition
-- ============================================================

-- 1. Ajouter la colonne edition_id a fdb_benevoles
ALTER TABLE fdb_benevoles
ADD COLUMN edition_id INT NULL AFTER id,
ADD INDEX idx_edition (edition_id),
ADD FOREIGN KEY fk_benevole_edition (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE;

-- 2. Mettre a jour la vue v_fdb_benevoles_complet
DROP VIEW IF EXISTS v_fdb_benevoles_complet;
CREATE VIEW v_fdb_benevoles_complet AS
SELECT
    b.*,
    e.annee AS edition_annee,
    d.nom AS departement_nom,
    TIMESTAMPDIFF(YEAR, b.date_naissance, CURDATE()) AS age,
    CASE WHEN TIMESTAMPDIFF(YEAR, b.date_naissance, CURDATE()) < 18 THEN 1 ELSE 0 END AS est_mineur,
    GROUP_CONCAT(c.code ORDER BY c.ordre_affichage SEPARATOR ', ') AS competences_codes,
    GROUP_CONCAT(c.libelle ORDER BY c.ordre_affichage SEPARATOR ', ') AS competences_libelles,
    MIN(c.niveau_hierarchique) AS niveau_max_competence
FROM fdb_benevoles b
LEFT JOIN fdb_editions e ON b.edition_id = e.id
LEFT JOIN fdb_departements d ON b.departement_code = d.code
LEFT JOIN fdb_benevole_competences bc ON b.id = bc.benevole_id
LEFT JOIN fdb_competences c ON bc.competence_id = c.id
GROUP BY b.id;

-- 3. Mettre a jour la vue v_fdb_stats_departement
DROP VIEW IF EXISTS v_fdb_stats_departement;
CREATE VIEW v_fdb_stats_departement AS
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
LEFT JOIN fdb_benevoles b ON dept.code = b.departement_code AND b.actif = 1 AND b.edition_id = e.id
LEFT JOIN fdb_affectations a ON b.id = a.benevole_id
LEFT JOIN fdb_postes p ON a.poste_id = p.id
LEFT JOIN fdb_dps dps ON p.dps_id = dps.id AND dps.edition_id = e.id
LEFT JOIN fdb_vehicules v ON dept.code = v.departement_code AND v.actif = 1
GROUP BY dept.code, e.id;
