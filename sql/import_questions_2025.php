<?php
/**
 * Import des questions du formulaire FDB 2025
 * Basé sur le Google Form de l'année précédente
 */

define('PROTEC64_V2', true);
require_once dirname(dirname(__DIR__)) . '/shared/includes/config.php';
require_once dirname(dirname(__DIR__)) . '/shared/includes/db.php';

// Récupérer l'édition active
$edition = db_fetch_one("
    SELECT * FROM fdb_editions
    WHERE statut IN ('active', 'preparation')
    ORDER BY CASE statut WHEN 'active' THEN 1 WHEN 'preparation' THEN 2 END, annee DESC
    LIMIT 1
");

if (!$edition) {
    die("Aucune édition active trouvée.");
}

$edition_id = $edition['id'];
echo "<h2>Import des questions pour l'édition {$edition['annee']}</h2>";

// Vérifier si des questions existent déjà
$existing = db_fetch_single("SELECT COUNT(*) FROM fdb_questions WHERE edition_id = ?", [$edition_id]);
if ($existing > 0) {
    echo "<p style='color: orange;'>⚠ Il y a déjà $existing question(s) pour cette édition.</p>";
    echo "<p>Voulez-vous continuer et ajouter les nouvelles questions ?</p>";
    echo "<form method='post'><button type='submit' name='confirm' value='1'>Oui, continuer</button></form>";
    if (!isset($_POST['confirm'])) {
        exit;
    }
}

// Définition des questions
$questions = [
    [
        'titre' => 'DPS NUIT',
        'description' => 'Quelle(s) NUIT(s) veux-tu participer ? (19h-7h)',
        'type' => 'checkbox',
        'obligatoire' => 0,
        'choix' => [
            'NUIT 1 (mercredi)',
            'NUIT 2 (jeudi)',
            'NUIT 3 (vendredi)',
            'NUIT 4 (samedi)',
            'NUIT 5 (dimanche)'
        ]
    ],
    [
        'titre' => 'DPS JOURNEE',
        'description' => 'Quelle(s) JOUR(s) veux-tu participer ? Tu laisses librement le choix de te placer sur les DPS en journée.',
        'type' => 'checkbox',
        'obligatoire' => 0,
        'choix' => [
            'JOUR 1 (mercredi)',
            'JOUR 2 (jeudi)',
            'JOUR 3 (vendredi)',
            'JOUR 4 (samedi)',
            'JOUR 5 (dimanche)'
        ]
    ],
    [
        'titre' => 'EQUIPE LOGISTIQUE JOURNEE',
        'description' => 'Quels créneaux horaires en journée souhaites-tu participer à la LOG ?',
        'type' => 'checkbox',
        'obligatoire' => 0,
        'choix' => [
            'JOUR 1 (Mercredi : 9h-19h)',
            'JOUR 2 (Jeudi : 9h-19h)',
            'JOUR 3 (Vendredi : 9h-19h)',
            'JOUR 4 (Samedi : 9h-19h)',
            'JOUR 5 (Dimanche : 9h-19h)',
            'JOUR 6 (Lundi : 9h-14h)'
        ]
    ],
    [
        'titre' => 'DPS UNIVERSITE',
        'description' => 'Quel(s) DPS de jour à l\'Université veux-tu participer ? (12h30-20h)',
        'type' => 'checkbox',
        'obligatoire' => 0,
        'choix' => [
            'Mercredi',
            'Vendredi',
            'Samedi',
            'Dimanche'
        ]
    ],
    [
        'titre' => 'COURSES DE VACHES',
        'description' => 'Quelle(s) course(s) de vaches veux-tu participer ?',
        'type' => 'checkbox',
        'obligatoire' => 0,
        'choix' => [
            'Jeudi après-midi (15h-19h30)',
            'Vendredi après-midi (15h-19h30)',
            'Samedi MATIN (9h30-13h)',
            'Samedi APRÈS-MIDI (16h-19h30)'
        ]
    ],
    [
        'titre' => 'JOURNEE DES ENFANTS',
        'description' => 'Veux-tu participer à la Journée des Enfants du jeudi ? (10h-18h)',
        'type' => 'radio',
        'obligatoire' => 1,
        'choix' => [
            'Oui',
            'Non'
        ]
    ],
    [
        'titre' => 'REVEIL DU ROI LEON',
        'description' => 'Quel(s) DPS du Réveil du Roi Léon veux-tu participer ?',
        'type' => 'checkbox',
        'obligatoire' => 0,
        'choix' => [
            'Jeudi (11h30-13h)',
            'Vendredi (11h30-13h)',
            'Samedi (11h30-13h)',
            'Dimanche (12h30-14h)'
        ]
    ],
    [
        'titre' => 'KARRIKALDI',
        'description' => 'Quel(s) DPS de Karrikaldi (danses et chants basques) veux-tu participer ? (16h-21h)',
        'type' => 'checkbox',
        'obligatoire' => 0,
        'choix' => [
            'Jeudi',
            'Vendredi',
            'Samedi',
            'Dimanche'
        ]
    ],
    [
        'titre' => 'DEFILE DES BANDAS',
        'description' => 'Veux-tu participer aux DPS du défilé des BANDAS le dimanche ? (11h30-13h)',
        'type' => 'radio',
        'obligatoire' => 1,
        'choix' => [
            'Oui',
            'Non'
        ]
    ],
    [
        'titre' => 'OUVERTURE DES FETES',
        'description' => 'Veux-tu participer au DPS de l\'ouverture des Fêtes le mercredi ? (16h30-18h)',
        'type' => 'radio',
        'obligatoire' => 1,
        'choix' => [
            'Oui',
            'Non'
        ]
    ],
    [
        'titre' => 'COMMENTAIRES',
        'description' => 'Remarques, contraintes horaires, indisponibilités ponctuelles...',
        'type' => 'text',
        'obligatoire' => 0,
        'choix' => []
    ]
];

// Insérer les questions
$ordre = 1;
$nb_questions = 0;
$nb_choix = 0;

foreach ($questions as $q) {
    // Insérer la question
    db_execute("
        INSERT INTO fdb_questions (edition_id, titre, description, type, obligatoire, ordre, actif)
        VALUES (?, ?, ?, ?, ?, ?, 1)
    ", [$edition_id, $q['titre'], $q['description'], $q['type'], $q['obligatoire'], $ordre]);

    $question_id = db_last_insert_id();
    $nb_questions++;

    echo "<p style='color: green;'>✓ Question $ordre : <strong>{$q['titre']}</strong> ({$q['type']})</p>";

    // Insérer les choix
    $choix_ordre = 1;
    foreach ($q['choix'] as $choix) {
        db_execute("
            INSERT INTO fdb_choix (question_id, libelle, ordre, actif)
            VALUES (?, ?, ?, 1)
        ", [$question_id, $choix, $choix_ordre]);
        $choix_ordre++;
        $nb_choix++;
    }

    if (!empty($q['choix'])) {
        echo "<p style='margin-left: 20px; color: #666; font-size: 13px;'>→ " . count($q['choix']) . " choix ajoutés</p>";
    }

    $ordre++;
}

echo "<hr>";
echo "<h3 style='color: green;'>✓ Import terminé !</h3>";
echo "<p>$nb_questions questions et $nb_choix choix créés.</p>";
echo "<p><a href='/fdb/disponibilites64/configurer.php' style='display: inline-block; padding: 10px 20px; background: #004080; color: white; text-decoration: none; border-radius: 6px;'>→ Voir la configuration</a></p>";
