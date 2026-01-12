<?php
/**
 * FDB - Fetes de Bayonne - Rapport par Departement
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('rapports')) {
    fdb_set_flash("Vous n'avez pas la permission d'acceder aux rapports.", 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$edition = fdb_require_edition();
$base_url = fdb_base_url();
$edition_id = $edition['id'];

// Recuperer tous les departements avec leurs stats
$departements = db_fetch_all("SELECT * FROM fdb_departements ORDER BY code");

$rapports = [];
$totaux = [
    'nb_benevoles' => 0,
    'heures_is' => 0,
    'montant_heures' => 0,
    'jours_vps' => 0,
    'jours_vtp' => 0,
    'jours_vl' => 0,
    'montant_vps' => 0,
    'montant_vtp' => 0,
    'montant_vl' => 0,
    'km_aller_retour' => 0,
    'km_locaux' => 0,
    'km_total' => 0,
    'montant_km' => 0,
    'total' => 0
];

foreach ($departements as $dept) {
    $recap = fdb_calculerRemboursementDépartement($dept['code'], $edition_id);

    // Nombre de benevoles affectes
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
        $rapports[$dept['code']] = $recap;

        // Totaux
        $totaux['nb_benevoles'] += $nb_benevoles;
        $totaux['heures_is'] += $recap['heures_is'];
        $totaux['montant_heures'] += $recap['montant_heures'];
        $totaux['jours_vps'] += $recap['jours_vps'];
        $totaux['jours_vtp'] += $recap['jours_vtp'];
        $totaux['jours_vl'] += $recap['jours_vl'];
        $totaux['montant_vps'] += $recap['montant_vps'];
        $totaux['montant_vtp'] += $recap['montant_vtp'];
        $totaux['montant_vl'] += $recap['montant_vl'];
        $totaux['km_aller_retour'] += $recap['km_aller_retour'];
        $totaux['km_locaux'] += $recap['km_locaux'];
        $totaux['km_total'] += $recap['km_total'];
        $totaux['montant_km'] += $recap['montant_km'];
        $totaux['total'] += $recap['total'];
    }
}

ob_start();
?>

<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-building me-2"></i>Recapitulatif par Departement
            <span class="fdb-badge fdb-badge-info ms-2"><?= count($rapports) ?> departements</span>
        </h3>
        <a href="<?= $base_url ?>/rapports/pdf_departement.php" class="fdb-btn fdb-btn-outline fdb-btn-sm" target="_blank">
            <i class="bi bi-file-pdf"></i> Export PDF
        </a>
    </div>
    <div class="fdb-card-body" style="padding: 0; overflow-x: auto;">
        <?php if (empty($rapports)): ?>
            <div class="fdb-empty-state">
                <i class="bi bi-inbox"></i>
                <h3>Aucune donnee</h3>
                <p class="text-muted">Aucune affectation pour cette edition.</p>
            </div>
        <?php else: ?>
            <table class="fdb-table" style="min-width: 1200px;">
                <thead>
                    <tr>
                        <th rowspan="2" style="vertical-align: bottom;">Departement</th>
                        <th rowspan="2" style="vertical-align: bottom; text-align: center;">Benevoles</th>
                        <th colspan="2" style="text-align: center; border-bottom: 1px solid var(--fdb-border);">Heures IS</th>
                        <th colspan="4" style="text-align: center; border-bottom: 1px solid var(--fdb-border);">Vehicules (jours)</th>
                        <th colspan="3" style="text-align: center; border-bottom: 1px solid var(--fdb-border);">Kilometres</th>
                        <th rowspan="2" style="vertical-align: bottom; text-align: right;">Total</th>
                    </tr>
                    <tr>
                        <th style="text-align: right;">Heures</th>
                        <th style="text-align: right;">Montant</th>
                        <th style="text-align: center;">VPS</th>
                        <th style="text-align: center;">VTP</th>
                        <th style="text-align: center;">VL</th>
                        <th style="text-align: right;">Montant</th>
                        <th style="text-align: right;">A/R</th>
                        <th style="text-align: right;">Locaux</th>
                        <th style="text-align: right;">Montant</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rapports as $code => $r): ?>
                        <tr>
                            <td>
                                <span class="fdb-badge fdb-badge-info me-2"><?= fdb_h($code) ?></span>
                                <?= fdb_h($r['département']['nom']) ?>
                            </td>
                            <td style="text-align: center;">
                                <strong><?= $r['nb_benevoles'] ?></strong>
                            </td>
                            <td style="text-align: right;"><?= number_format($r['heures_is'], 0, ',', ' ') ?></td>
                            <td style="text-align: right;"><?= fdb_formatMontant($r['montant_heures']) ?></td>
                            <td style="text-align: center;"><?= $r['jours_vps'] ?: '-' ?></td>
                            <td style="text-align: center;"><?= $r['jours_vtp'] ?: '-' ?></td>
                            <td style="text-align: center;"><?= $r['jours_vl'] ?: '-' ?></td>
                            <td style="text-align: right;">
                                <?= ($r['montant_vps'] + $r['montant_vtp'] + $r['montant_vl']) > 0
                                    ? fdb_formatMontant($r['montant_vps'] + $r['montant_vtp'] + $r['montant_vl'])
                                    : '-' ?>
                            </td>
                            <td style="text-align: right;"><?= $r['km_aller_retour'] ?: '-' ?></td>
                            <td style="text-align: right;"><?= $r['km_locaux'] ?: '-' ?></td>
                            <td style="text-align: right;">
                                <?= $r['montant_km'] > 0 ? fdb_formatMontant($r['montant_km']) : '-' ?>
                            </td>
                            <td style="text-align: right;">
                                <strong style="color: var(--fdb-success);"><?= fdb_formatMontant($r['total']) ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background: var(--fdb-bg); font-weight: 700;">
                        <td>TOTAL</td>
                        <td style="text-align: center;"><?= $totaux['nb_benevoles'] ?></td>
                        <td style="text-align: right;"><?= number_format($totaux['heures_is'], 0, ',', ' ') ?></td>
                        <td style="text-align: right;"><?= fdb_formatMontant($totaux['montant_heures']) ?></td>
                        <td style="text-align: center;"><?= $totaux['jours_vps'] ?></td>
                        <td style="text-align: center;"><?= $totaux['jours_vtp'] ?></td>
                        <td style="text-align: center;"><?= $totaux['jours_vl'] ?></td>
                        <td style="text-align: right;">
                            <?= fdb_formatMontant($totaux['montant_vps'] + $totaux['montant_vtp'] + $totaux['montant_vl']) ?>
                        </td>
                        <td style="text-align: right;"><?= number_format($totaux['km_aller_retour'], 0, ',', ' ') ?></td>
                        <td style="text-align: right;"><?= number_format($totaux['km_locaux'], 0, ',', ' ') ?></td>
                        <td style="text-align: right;"><?= fdb_formatMontant($totaux['montant_km']) ?></td>
                        <td style="text-align: right; font-size: 16px; color: var(--fdb-success);">
                            <?= fdb_formatMontant($totaux['total']) ?>
                        </td>
                    </tr>
                </tfoot>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Details des tarifs appliques -->
<div class="fdb-card mt-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-info-circle me-2"></i>Tarifs appliques
        </h3>
    </div>
    <div class="fdb-card-body">
        <div style="display: flex; gap: 32px; flex-wrap: wrap; font-size: 13px;">
            <div>
                <strong>Heures IS :</strong> <?= fdb_formatMontant($edition['tarif_heure_is']) ?>/h
            </div>
            <div>
                <strong>VPS/VPSP :</strong> <?= fdb_formatMontant($edition['tarif_jour_vps']) ?>/jour
            </div>
            <div>
                <strong>VTP :</strong> <?= fdb_formatMontant($edition['tarif_jour_vtp']) ?>/jour
            </div>
            <div>
                <strong>VL :</strong> <?= fdb_formatMontant($edition['tarif_jour_vl']) ?>/jour
            </div>
            <div>
                <strong>Km :</strong> <?= number_format($edition['tarif_km'], 2, ',', ' ') ?> EUR/km
            </div>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
$page_title = "Rapport Departements";
$breadcrumb = [
    ['label' => 'Rapports', 'url' => $base_url . '/rapports/'],
    ['label' => 'Par departement']
];

require_once FDB_ROOT . '/includes/layout.php';
