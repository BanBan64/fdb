<?php
/**
 * FDB - Export CSV des Disponibilités
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

fdb_require_permission('read');

$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Filtre par catégorie
$filter_catégorie = $_GET['catégorie'] ?? '';

// Récupérer les créneaux
$creneaux_query = "
    SELECT * FROM fdb_disponibilites_config
    WHERE edition_id = ? AND actif = 1
";
$creneaux_params = [$edition_id];

if ($filter_catégorie) {
    $creneaux_query .= " AND catégorie = ?";
    $creneaux_params[] = $filter_catégorie;
}

$creneaux_query .= " ORDER BY catégorie, ordre";
$creneaux = db_fetch_all($creneaux_query, $creneaux_params);

// Récupérer les bénévoles qui ont repondu
$benevoles_réponses = db_fetch_all("
    SELECT DISTINCT b.id, b.nom, b.prenom, b.email,
           c.commentaire, c.email_contact, c.telephone_contact
    FROM fdb_benevoles b
    JOIN fdb_disponibilites d ON b.id = d.benevole_id AND d.edition_id = ?
    LEFT JOIN fdb_disponibilites_commentaires c ON b.id = c.benevole_id AND c.edition_id = ?
    WHERE b.edition_id = ?
    ORDER BY b.nom, b.prenom
", [$edition_id, $edition_id, $edition_id]);

// Récupérer toutes les réponses
$réponses = [];
$all_réponses = db_fetch_all("
    SELECT benevole_id, config_id, réponse
    FROM fdb_disponibilites
    WHERE edition_id = ?
", [$edition_id]);

foreach ($all_réponses as $r) {
    $réponses[$r['benevole_id']][$r['config_id']] = $r['réponse'];
}

// Générer le CSV
$filename = 'disponibilités_fdb_' . $current_edition['annee'];
if ($filter_catégorie) {
    $filename .= '_' . $filter_catégorie;
}
$filename .= '_' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

// BOM UTF-8 pour Excel
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// En-tete
$header = ['Nom', 'Prenom', 'Email', 'Telephone'];
foreach ($creneaux as $creneau) {
    $header[] = $creneau['nom'];
}
$header[] = 'Commentaire';

fputcsv($output, $header, ';');

// Donnees
foreach ($benevoles_réponses as $benevole) {
    $row = [
        $benevole['nom'],
        $benevole['prenom'],
        $benevole['email_contact'] ?: '',
        $benevole['telephone_contact'] ?: ''
    ];

    foreach ($creneaux as $creneau) {
        $réponse = $réponses[$benevole['id']][$creneau['id']] ?? '';
        $row[] = $réponse;
    }

    $row[] = $benevole['commentaire'] ?: '';

    fputcsv($output, $row, ';');
}

fclose($output);
exit;
