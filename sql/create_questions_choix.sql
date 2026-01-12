-- ============================================================
-- FDB - Système de formulaire dynamique Question/Choix
-- ============================================================

-- Table des questions
CREATE TABLE IF NOT EXISTS fdb_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    titre VARCHAR(255) NOT NULL COMMENT 'Texte de la question',
    description TEXT NULL COMMENT 'Aide ou précision optionnelle',
    type ENUM('checkbox', 'radio', 'text') NOT NULL DEFAULT 'checkbox' COMMENT 'checkbox=plusieurs choix, radio=un seul, text=libre',
    obligatoire TINYINT(1) NOT NULL DEFAULT 1,
    ordre INT NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_edition (edition_id),
    INDEX idx_ordre (edition_id, ordre),
    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table des choix (réponses possibles pour chaque question)
CREATE TABLE IF NOT EXISTS fdb_choix (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question_id INT NOT NULL,
    libelle VARCHAR(255) NOT NULL COMMENT 'Texte du choix',
    description TEXT NULL COMMENT 'Précision optionnelle',
    ordre INT NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 1,

    INDEX idx_question (question_id),
    INDEX idx_ordre (question_id, ordre),
    FOREIGN KEY (question_id) REFERENCES fdb_questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table des réponses des bénévoles
CREATE TABLE IF NOT EXISTS fdb_formulaire_reponses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    edition_id INT NOT NULL,
    benevole_id INT NOT NULL,
    question_id INT NOT NULL,
    choix_id INT NULL COMMENT 'Pour checkbox/radio',
    valeur_texte TEXT NULL COMMENT 'Pour type text',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_edition_benevole (edition_id, benevole_id),
    INDEX idx_question (question_id),
    INDEX idx_choix (choix_id),
    FOREIGN KEY (edition_id) REFERENCES fdb_editions(id) ON DELETE CASCADE,
    FOREIGN KEY (benevole_id) REFERENCES fdb_benevoles(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES fdb_questions(id) ON DELETE CASCADE,
    FOREIGN KEY (choix_id) REFERENCES fdb_choix(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vue pour faciliter les statistiques
CREATE OR REPLACE VIEW fdb_stats_reponses AS
SELECT
    q.edition_id,
    q.id as question_id,
    q.titre as question,
    q.type as question_type,
    c.id as choix_id,
    c.libelle as choix,
    COUNT(DISTINCT r.benevole_id) as nb_reponses
FROM fdb_questions q
LEFT JOIN fdb_choix c ON c.question_id = q.id AND c.actif = 1
LEFT JOIN fdb_formulaire_reponses r ON r.question_id = q.id AND r.choix_id = c.id
WHERE q.actif = 1
GROUP BY q.edition_id, q.id, q.titre, q.type, c.id, c.libelle;
