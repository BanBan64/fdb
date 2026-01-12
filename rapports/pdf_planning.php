<?php
/**
 * FDB - Fetes de Bayonne - Export PDF Planning Individuel Benevole
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once dirname(FDB_ROOT) . '/shared/includes/fpdf.php';

fdb_require_login();

if (!fdb_has_permission('rapports')) {
    die('Acces refuse');
}

$edition = fdb_require_edition();
$edition_id = $edition['id'];

// Fonction d'encodage UTF-8 vers Windows-1252 pour FPDF
function pdfEncode($text) {
    if (function_exists('iconv')) {
        $result = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($result !== false) {
            return $result;
        }
    }
    return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
}

// Recuperer le benevole
$benevole_id = (int)($_GET['benevole_id'] ?? 0);

$benevole = db_fetch_one("
    SELECT b.*, d.nom AS departement_nom
    FROM fdb_benevoles b
    LEFT JOIN fdb_departements d ON b.departement_code = d.code
    WHERE b.id = ?
", [$benevole_id]);

if (!$benevole) {
    die('Benevole introuvable');
}

// Recuperer les affectations du benevole pour cette edition
$affectations = db_fetch_all("
    SELECT
        a.*,
        p.nom AS poste_nom,
        p.secteur,
        p.competence_requise,
        d.nom AS dps_nom,
        d.date_debut,
        d.date_fin,
        d.type AS dps_type,
        d.duree_forfaitaire_heures
    FROM fdb_affectations a
    JOIN fdb_postes p ON a.poste_id = p.id
    JOIN fdb_dps d ON p.dps_id = d.id
    WHERE a.benevole_id = ? AND d.edition_id = ?
    ORDER BY d.date_debut, d.date_fin
", [$benevole_id, $edition_id]);

// Calculs
$total_heures = 0;
$nb_nuits = 0;
$nb_jours = 0;

foreach ($affectations as $aff) {
    $total_heures += $aff['duree_forfaitaire_heures'] ?? 0;
    if ($aff['dps_type'] === 'NUIT') {
        $nb_nuits++;
    } else {
        $nb_jours++;
    }
}

// Creation du PDF
$pdf = new FPDF('P', 'mm', 'A4');
$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();

// En-tete
$pdf->SetFont('Arial', 'B', 16);
$pdf->SetTextColor(0, 61, 122);
$pdf->Cell(0, 10, pdfEncode('FÊTES DE BAYONNE ' . $edition['annee']), 0, 1, 'C');

$pdf->SetFont('Arial', 'B', 14);
$pdf->SetTextColor(51, 51, 51);
$pdf->Cell(0, 8, pdfEncode('Planning Individuel'), 0, 1, 'C');

$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(128, 128, 128);
$pdf->Cell(0, 5, pdfEncode('Généré le ' . date('d/m/Y à H:i')), 0, 1, 'C');
$pdf->Ln(8);

// Informations du benevole
$pdf->SetFillColor(245, 248, 252);
$pdf->SetDrawColor(200, 200, 200);
$pdf->SetFont('Arial', 'B', 11);
$pdf->SetTextColor(0, 61, 122);
$pdf->Cell(0, 8, pdfEncode('  ' . $benevole['prenom'] . ' ' . $benevole['nom']), 1, 1, 'L', true);

$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(51, 51, 51);
$pdf->Cell(95, 6, pdfEncode('Département : ' . $benevole['departement_code'] . ' - ' . $benevole['departement_nom']), 'LB', 0, 'L');
$pdf->Cell(95, 6, pdfEncode('Compétence : ' . ($benevole['competence'] ?? 'Non renseignée')), 'RB', 1, 'L');
$pdf->Ln(5);

// Resume
$pdf->SetFont('Arial', 'B', 10);
$pdf->SetTextColor(51, 51, 51);
$pdf->Cell(0, 6, pdfEncode('Résumé'), 0, 1, 'L');

$pdf->SetFont('Arial', '', 9);
$pdf->SetFillColor(255, 255, 255);

// Stats en ligne
$pdf->Cell(47, 6, pdfEncode('DPS effectués : ' . count($affectations)), 1, 0, 'C');
$pdf->Cell(47, 6, pdfEncode('Nuits : ' . $nb_nuits), 1, 0, 'C');
$pdf->Cell(48, 6, pdfEncode('Jours : ' . $nb_jours), 1, 0, 'C');
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetFillColor(0, 61, 122);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(48, 6, pdfEncode('Total : ' . number_format($total_heures, 1, ',', ' ') . 'h'), 1, 1, 'C', true);
$pdf->Ln(8);

// Tableau des affectations
if (empty($affectations)) {
    $pdf->SetFont('Arial', 'I', 10);
    $pdf->SetTextColor(128, 128, 128);
    $pdf->Cell(0, 20, pdfEncode('Aucune affectation pour cette édition'), 0, 1, 'C');
} else {
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetTextColor(51, 51, 51);
    $pdf->Cell(0, 6, pdfEncode('Détail des affectations'), 0, 1, 'L');
    $pdf->Ln(2);

    // En-tete tableau
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetFillColor(0, 61, 122);
    $pdf->SetTextColor(255, 255, 255);

    $w = [55, 35, 40, 30, 30];
    $pdf->Cell($w[0], 7, pdfEncode('DPS'), 1, 0, 'C', true);
    $pdf->Cell($w[1], 7, pdfEncode('Date'), 1, 0, 'C', true);
    $pdf->Cell($w[2], 7, pdfEncode('Poste'), 1, 0, 'C', true);
    $pdf->Cell($w[3], 7, pdfEncode('Secteur'), 1, 0, 'C', true);
    $pdf->Cell($w[4], 7, pdfEncode('Heures'), 1, 1, 'C', true);

    // Lignes
    $pdf->SetFont('Arial', '', 8);
    $pdf->SetTextColor(51, 51, 51);
    $fill = false;

    foreach ($affectations as $aff) {
        $pdf->SetFillColor($fill ? 245 : 255, $fill ? 248 : 255, $fill ? 252 : 255);

        // Formatage de la date
        $date_str = '';
        if ($aff['date_debut']) {
            $date_debut = new DateTime($aff['date_debut']);
            $date_str = $date_debut->format('d/m H:i');
            if ($aff['date_fin']) {
                $date_fin = new DateTime($aff['date_fin']);
                $date_str .= ' - ' . $date_fin->format('H:i');
            }
        }

        // Type badge
        $type_badge = $aff['dps_type'] === 'NUIT' ? '[N] ' : '[J] ';

        $pdf->Cell($w[0], 6, pdfEncode($type_badge . substr($aff['dps_nom'], 0, 30)), 1, 0, 'L', true);
        $pdf->Cell($w[1], 6, pdfEncode($date_str), 1, 0, 'C', true);
        $pdf->Cell($w[2], 6, pdfEncode(substr($aff['poste_nom'], 0, 25)), 1, 0, 'L', true);
        $pdf->Cell($w[3], 6, pdfEncode($aff['secteur'] ?? '-'), 1, 0, 'C', true);
        $pdf->Cell($w[4], 6, number_format($aff['duree_forfaitaire_heures'] ?? 0, 1, ',', ' ') . 'h', 1, 1, 'R', true);

        $fill = !$fill;
    }
}

// Notes si presentes
if (!empty($benevole['notes'])) {
    $pdf->Ln(8);
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->SetTextColor(51, 51, 51);
    $pdf->Cell(0, 6, pdfEncode('Notes'), 0, 1, 'L');

    $pdf->SetFont('Arial', '', 8);
    $pdf->SetFillColor(255, 250, 240);
    $pdf->MultiCell(0, 5, pdfEncode($benevole['notes']), 1, 'L', true);
}

// Indicateurs speciaux
$indicateurs = [];
if ($benevole['volontaire_vac']) {
    $indicateurs[] = 'Volontaire VAC';
}
if ($benevole['mineur']) {
    $indicateurs[] = 'Mineur (pas de nuits)';
}

if (!empty($indicateurs)) {
    $pdf->Ln(5);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->SetTextColor(128, 128, 128);
    $pdf->Cell(0, 5, pdfEncode('Indicateurs : ' . implode(' | ', $indicateurs)), 0, 1, 'L');
}

// Pied de page
$pdf->Ln(10);
$pdf->SetFont('Arial', 'I', 8);
$pdf->SetTextColor(128, 128, 128);
$pdf->Cell(0, 5, pdfEncode('Protection Civile 64 - Fêtes de Bayonne ' . $edition['annee']), 0, 1, 'C');
$pdf->Cell(0, 5, pdfEncode('Document généré automatiquement - Ne pas modifier'), 0, 1, 'C');

// Sortie du PDF
$filename = 'FDB_Planning_' . preg_replace('/[^a-zA-Z0-9]/', '_', $benevole['nom'] . '_' . $benevole['prenom']) . '_' . $edition['annee'] . '.pdf';
$pdf->Output('I', $filename);
