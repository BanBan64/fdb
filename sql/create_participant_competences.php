<?php
/**
 * Création de la table de liaison participant-compétences
 */
define('PROTEC64_V2', true);
define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

fdb_require_login();
header('Content-Type: text/html; charset=utf-8');
echo "<pre style='background:#1a1a2e;color:#eee;padding:20px;'>";

echo "=== CRÉATION TABLE PARTICIPANT-COMPÉTENCES ===\n\n";

// Vérifier si la table existe
echo "--- Vérification table fdb_participant_competences ---\n";
try {
    $count = db_fetch_single("SELECT COUNT(*) FROM fdb_participant_competences");
    echo "<span style='color:#4ade80;'>Table existe déjà ($count enregistrements)</span>\n";
} catch (Exception $e) {
    echo "Table n'existe pas, création...\n";

    db_execute("
        CREATE TABLE fdb_participant_competences (
            id INT AUTO_INCREMENT PRIMARY KEY,
            participant_id INT NOT NULL,
            competence_id INT NOT NULL,
            date_obtention DATE NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_participant_competence (participant_id, competence_id),
            INDEX idx_participant (participant_id),
            INDEX idx_competence (competence_id),
            FOREIGN KEY (participant_id) REFERENCES fdb_participants(id) ON DELETE CASCADE,
            FOREIGN KEY (competence_id) REFERENCES fdb_competences(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<span style='color:#4ade80;'>Table créée avec succès!</span>\n";
}

// Vérifier la structure de fdb_competences
echo "\n--- Vérification structure fdb_competences ---\n";
$structure = db_fetch_all("DESCRIBE fdb_competences");
$has_actif = false;
foreach ($structure as $col) {
    if ($col['Field'] === 'actif') {
        $has_actif = true;
    }
    echo "{$col['Field']} | {$col['Type']}\n";
}

if (!$has_actif) {
    echo "\n<span style='color:#fbbf24;'>Colonne 'actif' manquante, elle sera ignorée dans les requêtes</span>\n";
}

echo "\n<span style='color:#4ade80;'>=== TERMINÉ ===</span>\n";
echo "</pre>";
echo "<p><a href='/fdb/participants/detail.php?id=4' style='color:#60a5fa;'>→ Retour à la fiche participant</a></p>";
