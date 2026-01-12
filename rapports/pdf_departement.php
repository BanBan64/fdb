<?php
/**
 * FDB - Fetes de Bayonne - Export PDF Recapitulatif Departements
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

// Recuperer les donnees
$departements = db_fetch_all("SELECT * FROM fdb_departements ORDER BY code");

$rapports = [];
$totaux = [
    'nb_benevoles' => 0,
    'heures_is' => 0,
    'montant_heures' => 0,
    'jours_vps' => 0,
    'jours_vtp' => 0,
    'jours_vl' => 0,
    'montant_vehicules' => 0,
    'km_total' => 0,
    'montant_km' => 0,
    'total' => 0
];

foreach ($departements as $dept) {
    $recap = fdb_calculerRemboursementDépartement($dept['code'], $edition_id);

    $nb_benevoles = db_fetch_single("
        SELECT COUNT(DISTINCT a.benevole_id)
        FROM fdb_affectations a
        JOIN fdb_benevoles b ON a.benevole_id = b.id
        JOIN fdb_postes p ON a.poste_id = p.id
        JOIN fdb_dps d ON p.dps_id = d.id
        WHERE b.departement_code = ? AND d.edition_id = ?
    ", [$dept['code'], $edition_id]) ?: 0;

    if ($recap && ($nb_benevoles > 0 || $recap['heures_is'] > 0 || $recap['total'] > 0)) {
        $recap['nb_benevoles'] = $nb_benevoles;
        $recap['montant_vehicules'] = $recap['montant_vps'] + $recap['montant_vtp'] + $recap['montant_vl'];
        $rapports[$dept['code']] = $recap;

        $totaux['nb_benevoles'] += $nb_benevoles;
        $totaux['heures_is'] += $recap['heures_is'];
        $totaux['montant_heures'] += $recap['montant_heures'];
        $totaux['jours_vps'] += $recap['jours_vps'];
        $totaux['jours_vtp'] += $recap['jours_vtp'];
        $totaux['jours_vl'] += $recap['jours_vl'];
        $totaux['montant_vehicules'] += $recap['montant_vehicules'];
        $totaux['km_total'] += $recap['km_total'];
        $totaux['montant_km'] += $recap['montant_km'];
        $totaux['total'] += $recap['total'];
    }
}

// Creation du PDF
$pdf = new FPDF('L', 'mm', 'A4'); // Paysage pour plus de colonnes
$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();

// En-tete
$pdf->SetFont('Arial', 'B', 16);
$pdf->SetTextColor(0, 61, 122);
$pdf->Cell(0, 10, pdfEncode('FÊTES DE BAYONNE ' . $edition['annee']), 0, 1, 'C');

$pdf->SetFont('Arial', 'B', 12);
$pdf->SetTextColor(51, 51, 51);
$pdf->Cell(0, 8, pdfEncode('Récapitulatif Remboursements par Département'), 0, 1, 'C');

$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(128, 128, 128);
$pdf->Cell(0, 5, pdfEncode('Généré le ' . date('d/m/Y à H:i')), 0, 1, 'C');
$pdf->Ln(5);

// Tarifs appliques
$pdf->SetFillColor(245, 248, 252);
$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(51, 51, 51);
$tarifs = pdfEncode(sprintf(
    'Tarifs : Heure IS = %.2f EUR | VPS = %.2f EUR/j | VTP = %.2f EUR/j | VL = %.2f EUR/j | Km = %.2f EUR',
    $edition['tarif_heure_is'],
    $edition['tarif_jour_vps'],
    $edition['tarif_jour_vtp'],
    $edition['tarif_jour_vl'],
    $edition['tarif_km']
));
$pdf->Cell(0, 6, $tarifs, 0, 1, 'C', true);
$pdf->Ln(5);

// En-tete du tableau
$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(0, 61, 122);
$pdf->SetTextColor(255, 255, 255);

// Largeurs colonnes (total = 277mm pour A4 paysage avec marges)
$w = [35, 18, 22, 28, 15, 15, 15, 28, 22, 28, 30];

$pdf->Cell($w[0], 7, pdfEncode('Département'), 1, 0, 'C', true);
$pdf->Cell($w[1], 7, pdfEncode('Bénév.'), 1, 0, 'C', true);
$pdf->Cell($w[2], 7, pdfEncode('Heures IS'), 1, 0, 'C', true);
$pdf->Cell($w[3], 7, pdfEncode('Mnt Heures'), 1, 0, 'C', true);
$pdf->Cell($w[4], 7, pdfEncode('VPS'), 1, 0, 'C', true);
$pdf->Cell($w[5], 7, pdfEncode('VTP'), 1, 0, 'C', true);
$pdf->Cell($w[6], 7, pdfEncode('VL'), 1, 0, 'C', true);
$pdf->Cell($w[7], 7, pdfEncode('Mnt Véhic.'), 1, 0, 'C', true);
$pdf->Cell($w[8], 7, pdfEncode('Km Total'), 1, 0, 'C', true);
$pdf->Cell($w[9], 7, pdfEncode('Mnt Km'), 1, 0, 'C', true);
$pdf->Cell($w[10], 7, pdfEncode('TOTAL'), 1, 1, 'C', true);

// Lignes du tableau
$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(51, 51, 51);
$fill = false;

foreach ($rapports as $code => $r) {
    $pdf->SetFillColor($fill ? 245 : 255, $fill ? 248 : 255, $fill ? 252 : 255);

    $pdf->Cell($w[0], 6, pdfEncode($code . ' - ' . substr($r['département']['nom'], 0, 20)), 1, 0, 'L', true);
    $pdf->Cell($w[1], 6, $r['nb_benevoles'], 1, 0, 'C', true);
    $pdf->Cell($w[2], 6, number_format($r['heures_is'], 0, ',', ' '), 1, 0, 'R', true);
    $pdf->Cell($w[3], 6, number_format($r['montant_heures'], 2, ',', ' ') . ' EUR', 1, 0, 'R', true);
    $pdf->Cell($w[4], 6, $r['jours_vps'] ?: '-', 1, 0, 'C', true);
    $pdf->Cell($w[5], 6, $r['jours_vtp'] ?: '-', 1, 0, 'C', true);
    $pdf->Cell($w[6], 6, $r['jours_vl'] ?: '-', 1, 0, 'C', true);
    $pdf->Cell($w[7], 6, $r['montant_vehicules'] > 0 ? number_format($r['montant_vehicules'], 2, ',', ' ') . ' EUR' : '-', 1, 0, 'R', true);
    $pdf->Cell($w[8], 6, number_format($r['km_total'], 0, ',', ' '), 1, 0, 'R', true);
    $pdf->Cell($w[9], 6, $r['montant_km'] > 0 ? number_format($r['montant_km'], 2, ',', ' ') . ' EUR' : '-', 1, 0, 'R', true);
    $pdf->Cell($w[10], 6, number_format($r['total'], 2, ',', ' ') . ' EUR', 1, 1, 'R', true);

    $fill = !$fill;
}

// Ligne de totaux
$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(0, 61, 122);
$pdf->SetTextColor(255, 255, 255);

$pdf->Cell($w[0], 7, pdfEncode('TOTAL GÉNÉRAL'), 1, 0, 'L', true);
$pdf->Cell($w[1], 7, $totaux['nb_benevoles'], 1, 0, 'C', true);
$pdf->Cell($w[2], 7, number_format($totaux['heures_is'], 0, ',', ' '), 1, 0, 'R', true);
$pdf->Cell($w[3], 7, number_format($totaux['montant_heures'], 2, ',', ' ') . ' EUR', 1, 0, 'R', true);
$pdf->Cell($w[4], 7, $totaux['jours_vps'], 1, 0, 'C', true);
$pdf->Cell($w[5], 7, $totaux['jours_vtp'], 1, 0, 'C', true);
$pdf->Cell($w[6], 7, $totaux['jours_vl'], 1, 0, 'C', true);
$pdf->Cell($w[7], 7, number_format($totaux['montant_vehicules'], 2, ',', ' ') . ' EUR', 1, 0, 'R', true);
$pdf->Cell($w[8], 7, number_format($totaux['km_total'], 0, ',', ' '), 1, 0, 'R', true);
$pdf->Cell($w[9], 7, number_format($totaux['montant_km'], 2, ',', ' ') . ' EUR', 1, 0, 'R', true);
$pdf->Cell($w[10], 7, number_format($totaux['total'], 2, ',', ' ') . ' EUR', 1, 1, 'R', true);

// Pied de page
$pdf->Ln(10);
$pdf->SetFont('Arial', 'I', 8);
$pdf->SetTextColor(128, 128, 128);
$pdf->Cell(0, 5, pdfEncode('Protection Civile 64 - Fêtes de Bayonne ' . $edition['annee']), 0, 1, 'C');
$pdf->Cell(0, 5, pdfEncode(count($rapports) . ' départements - ' . $totaux['nb_benevoles'] . ' bénévoles'), 0, 1, 'C');

// Sortie du PDF
$filename = 'FDB_Recap_Departements_' . $edition['annee'] . '_' . date('Ymd') . '.pdf';
$pdf->Output('I', $filename);
