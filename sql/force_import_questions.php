<?php
/**
 * Import forcé des questions avec PDO direct
 */

define('PROTEC64_V2', true);
require_once dirname(dirname(__DIR__)) . '/shared/includes/config.php';
require_once dirname(dirname(__DIR__)) . '/shared/includes/db.php';

echo "<h2>Import forcé des questions</h2>";

$pdo = db_connect();
$edition_id = 1;

// Vérifier la connexion
echo "<p>Connexion PDO : " . ($pdo ? "OK" : "ERREUR") . "</p>";

// Test d'insertion simple
echo "<h3>Test d'insertion...</h3>";

try {
    $stmt = $pdo->prepare("INSERT INTO fdb_questions (edition_id, titre, description, type, obligatoire, ordre, actif) VALUES (?, ?, ?, ?, ?, ?, ?)");

    $questions = [
        ['DPS NUIT', 'Quelle(s) NUIT(s) veux-tu participer ? (19h-7h)', 'checkbox', 0, 1],
        ['DPS JOURNEE', 'Quelle(s) JOUR(s) veux-tu participer ?', 'checkbox', 0, 2],
        ['EQUIPE LOGISTIQUE JOURNEE', 'Quels créneaux horaires en journée souhaites-tu participer à la LOG ?', 'checkbox', 0, 3],
        ['DPS UNIVERSITE', 'Quel(s) DPS de jour à l\'Université veux-tu participer ? (12h30-20h)', 'checkbox', 0, 4],
        ['COURSES DE VACHES', 'Quelle(s) course(s) de vaches veux-tu participer ?', 'checkbox', 0, 5],
        ['JOURNEE DES ENFANTS', 'Veux-tu participer à la Journée des Enfants du jeudi ? (10h-18h)', 'radio', 1, 6],
        ['REVEIL DU ROI LEON', 'Quel(s) DPS du Réveil du Roi Léon veux-tu participer ?', 'checkbox', 0, 7],
        ['KARRIKALDI', 'Quel(s) DPS de Karrikaldi (danses et chants basques) veux-tu participer ? (16h-21h)', 'checkbox', 0, 8],
        ['DEFILE DES BANDAS', 'Veux-tu participer aux DPS du défilé des BANDAS le dimanche ? (11h30-13h)', 'radio', 1, 9],
        ['OUVERTURE DES FETES', 'Veux-tu participer au DPS de l\'ouverture des Fêtes le mercredi ? (16h30-18h)', 'radio', 1, 10],
        ['COMMENTAIRES', 'Remarques, contraintes horaires, indisponibilités...', 'text', 0, 11],
    ];

    $choix_par_question = [
        1 => ['NUIT 1 (mercredi)', 'NUIT 2 (jeudi)', 'NUIT 3 (vendredi)', 'NUIT 4 (samedi)', 'NUIT 5 (dimanche)'],
        2 => ['JOUR 1 (mercredi)', 'JOUR 2 (jeudi)', 'JOUR 3 (vendredi)', 'JOUR 4 (samedi)', 'JOUR 5 (dimanche)'],
        3 => ['JOUR 1 (Mercredi : 9h-19h)', 'JOUR 2 (Jeudi : 9h-19h)', 'JOUR 3 (Vendredi : 9h-19h)', 'JOUR 4 (Samedi : 9h-19h)', 'JOUR 5 (Dimanche : 9h-19h)', 'JOUR 6 (Lundi : 9h-14h)'],
        4 => ['Mercredi', 'Vendredi', 'Samedi', 'Dimanche'],
        5 => ['Jeudi après-midi (15h-19h30)', 'Vendredi après-midi (15h-19h30)', 'Samedi MATIN (9h30-13h)', 'Samedi APRÈS-MIDI (16h-19h30)'],
        6 => ['Oui', 'Non'],
        7 => ['Jeudi (11h30-13h)', 'Vendredi (11h30-13h)', 'Samedi (11h30-13h)', 'Dimanche (12h30-14h)'],
        8 => ['Jeudi', 'Vendredi', 'Samedi', 'Dimanche'],
        9 => ['Oui', 'Non'],
        10 => ['Oui', 'Non'],
        11 => [],
    ];

    $question_ids = [];

    foreach ($questions as $index => $q) {
        $result = $stmt->execute([$edition_id, $q[0], $q[1], $q[2], $q[3], $q[4], 1]);

        if ($result) {
            $question_id = $pdo->lastInsertId();
            $question_ids[$q[4]] = $question_id;
            echo "<p style='color: green;'>✓ Question '{$q[0]}' insérée (ID: $question_id)</p>";
        } else {
            echo "<p style='color: red;'>✗ Erreur pour '{$q[0]}': " . implode(', ', $stmt->errorInfo()) . "</p>";
        }
    }

    // Insérer les choix
    echo "<h3>Insertion des choix...</h3>";
    $stmt_choix = $pdo->prepare("INSERT INTO fdb_choix (question_id, libelle, ordre, actif) VALUES (?, ?, ?, 1)");

    foreach ($choix_par_question as $ordre_question => $choix_list) {
        if (empty($choix_list)) continue;

        $question_id = $question_ids[$ordre_question] ?? null;
        if (!$question_id) continue;

        $ordre_choix = 1;
        foreach ($choix_list as $choix) {
            $result = $stmt_choix->execute([$question_id, $choix, $ordre_choix]);
            if (!$result) {
                echo "<p style='color: red;'>✗ Erreur choix '$choix': " . implode(', ', $stmt_choix->errorInfo()) . "</p>";
            }
            $ordre_choix++;
        }
        echo "<p>→ " . count($choix_list) . " choix pour question $ordre_question</p>";
    }

} catch (PDOException $e) {
    echo "<p style='color: red;'>Exception PDO : " . $e->getMessage() . "</p>";
}

// Vérification
echo "<h3>Vérification finale</h3>";
$count_q = $pdo->query("SELECT COUNT(*) FROM fdb_questions WHERE edition_id = $edition_id")->fetchColumn();
$count_c = $pdo->query("SELECT COUNT(*) FROM fdb_choix c JOIN fdb_questions q ON c.question_id = q.id WHERE q.edition_id = $edition_id")->fetchColumn();

echo "<p><strong>$count_q questions</strong> et <strong>$count_c choix</strong> dans la base.</p>";

if ($count_q > 0) {
    echo "<p style='color: green; font-size: 18px;'>✓ Import réussi !</p>";
    echo "<p><a href='/fdb/disponibilites64/configurer.php' style='display: inline-block; padding: 12px 24px; background: #004080; color: white; text-decoration: none; border-radius: 8px;'>→ Aller à la configuration</a></p>";
} else {
    echo "<p style='color: red;'>✗ Aucune question insérée</p>";
}
