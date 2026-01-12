<?php
/**
 * Création des tables ET import des questions
 */

define('PROTEC64_V2', true);
require_once dirname(dirname(__DIR__)) . '/shared/includes/config.php';
require_once dirname(dirname(__DIR__)) . '/shared/includes/db.php';

echo "<h2>Création des tables et import</h2>";

$pdo = db_connect();
$edition_id = 1;

// 1. CRÉER LES TABLES
echo "<h3>1. Création des tables</h3>";

try {
    // Table fdb_questions
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_questions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            titre VARCHAR(255) NOT NULL,
            description TEXT NULL,
            type ENUM('checkbox', 'radio', 'text') NOT NULL DEFAULT 'checkbox',
            obligatoire TINYINT(1) NOT NULL DEFAULT 1,
            ordre INT NOT NULL DEFAULT 0,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_edition (edition_id),
            INDEX idx_ordre (edition_id, ordre)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color: green;'>✓ Table fdb_questions créée</p>";

    // Table fdb_choix
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_choix (
            id INT AUTO_INCREMENT PRIMARY KEY,
            question_id INT NOT NULL,
            libelle VARCHAR(255) NOT NULL,
            description TEXT NULL,
            ordre INT NOT NULL DEFAULT 0,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            INDEX idx_question (question_id),
            INDEX idx_ordre (question_id, ordre),
            FOREIGN KEY (question_id) REFERENCES fdb_questions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color: green;'>✓ Table fdb_choix créée</p>";

    // Table fdb_formulaire_reponses
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fdb_formulaire_reponses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            benevole_id INT NOT NULL,
            question_id INT NOT NULL,
            choix_id INT NULL,
            valeur_texte TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_edition_benevole (edition_id, benevole_id),
            INDEX idx_question (question_id),
            INDEX idx_choix (choix_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color: green;'>✓ Table fdb_formulaire_reponses créée</p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>Erreur création tables : " . $e->getMessage() . "</p>";
    exit;
}

// 2. IMPORTER LES QUESTIONS
echo "<h3>2. Import des questions</h3>";

$questions = [
    ['DPS NUIT', 'Quelle(s) NUIT(s) veux-tu participer ? (19h-7h)', 'checkbox', 0, ['NUIT 1 (mercredi)', 'NUIT 2 (jeudi)', 'NUIT 3 (vendredi)', 'NUIT 4 (samedi)', 'NUIT 5 (dimanche)']],
    ['DPS JOURNEE', 'Quelle(s) JOUR(s) veux-tu participer ?', 'checkbox', 0, ['JOUR 1 (mercredi)', 'JOUR 2 (jeudi)', 'JOUR 3 (vendredi)', 'JOUR 4 (samedi)', 'JOUR 5 (dimanche)']],
    ['EQUIPE LOGISTIQUE JOURNEE', 'Quels créneaux horaires en journée souhaites-tu participer à la LOG ?', 'checkbox', 0, ['JOUR 1 (Mercredi : 9h-19h)', 'JOUR 2 (Jeudi : 9h-19h)', 'JOUR 3 (Vendredi : 9h-19h)', 'JOUR 4 (Samedi : 9h-19h)', 'JOUR 5 (Dimanche : 9h-19h)', 'JOUR 6 (Lundi : 9h-14h)']],
    ['DPS UNIVERSITE', 'Quel(s) DPS de jour à l\'Université veux-tu participer ? (12h30-20h)', 'checkbox', 0, ['Mercredi', 'Vendredi', 'Samedi', 'Dimanche']],
    ['COURSES DE VACHES', 'Quelle(s) course(s) de vaches veux-tu participer ?', 'checkbox', 0, ['Jeudi après-midi (15h-19h30)', 'Vendredi après-midi (15h-19h30)', 'Samedi MATIN (9h30-13h)', 'Samedi APRÈS-MIDI (16h-19h30)']],
    ['JOURNEE DES ENFANTS', 'Veux-tu participer à la Journée des Enfants du jeudi ? (10h-18h)', 'radio', 1, ['Oui', 'Non']],
    ['REVEIL DU ROI LEON', 'Quel(s) DPS du Réveil du Roi Léon veux-tu participer ?', 'checkbox', 0, ['Jeudi (11h30-13h)', 'Vendredi (11h30-13h)', 'Samedi (11h30-13h)', 'Dimanche (12h30-14h)']],
    ['KARRIKALDI', 'Quel(s) DPS de Karrikaldi veux-tu participer ? (16h-21h)', 'checkbox', 0, ['Jeudi', 'Vendredi', 'Samedi', 'Dimanche']],
    ['DEFILE DES BANDAS', 'Veux-tu participer aux DPS du défilé des BANDAS le dimanche ? (11h30-13h)', 'radio', 1, ['Oui', 'Non']],
    ['OUVERTURE DES FETES', 'Veux-tu participer au DPS de l\'ouverture des Fêtes le mercredi ? (16h30-18h)', 'radio', 1, ['Oui', 'Non']],
    ['COMMENTAIRES', 'Remarques, contraintes horaires, indisponibilités...', 'text', 0, []],
];

$stmt_q = $pdo->prepare("INSERT INTO fdb_questions (edition_id, titre, description, type, obligatoire, ordre, actif) VALUES (?, ?, ?, ?, ?, ?, 1)");
$stmt_c = $pdo->prepare("INSERT INTO fdb_choix (question_id, libelle, ordre, actif) VALUES (?, ?, ?, 1)");

$ordre = 1;
$total_choix = 0;

foreach ($questions as $q) {
    $stmt_q->execute([$edition_id, $q[0], $q[1], $q[2], $q[3], $ordre]);
    $question_id = $pdo->lastInsertId();

    $ordre_c = 1;
    foreach ($q[4] as $choix) {
        $stmt_c->execute([$question_id, $choix, $ordre_c++]);
        $total_choix++;
    }

    echo "<p>✓ <strong>{$q[0]}</strong> - " . count($q[4]) . " choix</p>";
    $ordre++;
}

// 3. VÉRIFICATION
echo "<h3>3. Résultat</h3>";
$count_q = $pdo->query("SELECT COUNT(*) FROM fdb_questions")->fetchColumn();
$count_c = $pdo->query("SELECT COUNT(*) FROM fdb_choix")->fetchColumn();

echo "<p style='font-size: 18px;'><strong>$count_q questions</strong> et <strong>$count_c choix</strong> créés !</p>";

echo "<hr>";
echo "<p><a href='https://www.myprotec.org/fdb/disponibilites64/configurer.php' style='display: inline-block; padding: 14px 28px; background: #004080; color: white; text-decoration: none; border-radius: 8px; font-size: 16px; font-weight: bold;'>→ Aller à la configuration</a></p>";
