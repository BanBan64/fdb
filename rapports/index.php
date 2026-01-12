<?php
/**
 * FDB - Fetes de Bayonne - Dashboard Rapports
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

// Statistiques globales
$stats = fdb_getStatistiquesEdition($edition_id);

// Total heures et remboursements par departement
$departements = db_fetch_all("SELECT * FROM fdb_departements ORDER BY nom");
$total_heures = 0;
$total_km = 0;
$total_remboursement = 0;

foreach ($departements as $dept) {
    $recap = fdb_calculerRemboursementDépartement($dept['code'], $edition_id);
    if ($recap) {
        $total_heures += $recap['heures_is'];
        $total_km += $recap['km_total'];
        $total_remboursement += $recap['total'];
    }
}

ob_start();
?>

<!-- Stats Cards -->
<div class="row mb-4" style="display: flex; gap: 16px; flex-wrap: wrap;">
    <div style="flex: 1; min-width: 200px;">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 24px;">
                <i class="bi bi-clock" style="font-size: 32px; color: var(--fdb-primary-light); margin-bottom: 12px; display: block;"></i>
                <div style="font-size: 32px; font-weight: 700;"><?= number_format($total_heures, 0, ',', ' ') ?></div>
                <div style="font-size: 13px; color: var(--fdb-text-muted);">Heures IS totales</div>
            </div>
        </div>
    </div>
    <div style="flex: 1; min-width: 200px;">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 24px;">
                <i class="bi bi-signpost-2" style="font-size: 32px; color: var(--fdb-warning); margin-bottom: 12px; display: block;"></i>
                <div style="font-size: 32px; font-weight: 700;"><?= number_format($total_km, 0, ',', ' ') ?></div>
                <div style="font-size: 13px; color: var(--fdb-text-muted);">Kilometres totaux</div>
            </div>
        </div>
    </div>
    <div style="flex: 1; min-width: 200px;">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 24px;">
                <i class="bi bi-currency-euro" style="font-size: 32px; color: var(--fdb-success); margin-bottom: 12px; display: block;"></i>
                <div style="font-size: 32px; font-weight: 700;"><?= number_format($total_remboursement, 0, ',', ' ') ?></div>
                <div style="font-size: 13px; color: var(--fdb-text-muted);">EUR remboursement</div>
            </div>
        </div>
    </div>
    <div style="flex: 1; min-width: 200px;">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 24px;">
                <i class="bi bi-percent" style="font-size: 32px; color: var(--fdb-primary-light); margin-bottom: 12px; display: block;"></i>
                <div style="font-size: 32px; font-weight: 700;"><?= $stats['taux_remplissage'] ?>%</div>
                <div style="font-size: 13px; color: var(--fdb-text-muted);">Taux de remplissage</div>
            </div>
        </div>
    </div>
</div>

<!-- Liens Rapports -->
<div class="row" style="display: flex; gap: 24px; flex-wrap: wrap;">
    <div style="flex: 1; min-width: 300px;">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-building me-2"></i>Par Departement
                </h3>
            </div>
            <div class="fdb-card-body">
                <p style="color: var(--fdb-text-muted); margin-bottom: 16px;">
                    Recapitulatif des heures, vehicules et remboursements par departement participant.
                </p>
                <a href="<?= $base_url ?>/rapports/departements.php" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-table"></i> Voir le rapport
                </a>
            </div>
        </div>
    </div>

    <div style="flex: 1; min-width: 300px;">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-people me-2"></i>Par Benevole
                </h3>
            </div>
            <div class="fdb-card-body">
                <p style="color: var(--fdb-text-muted); margin-bottom: 16px;">
                    Detail des heures effectuees par chaque benevole avec export PDF individuel.
                </p>
                <a href="<?= $base_url ?>/rapports/benevoles.php" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-table"></i> Voir le rapport
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Tarifs Edition -->
<div class="fdb-card mt-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-gear me-2"></i>Tarifs Edition <?= $edition['annee'] ?>
        </h3>
    </div>
    <div class="fdb-card-body">
        <div class="row" style="display: flex; gap: 24px; flex-wrap: wrap;">
            <div style="flex: 1; min-width: 200px;">
                <h4 style="font-size: 14px; color: var(--fdb-text-muted); margin-bottom: 12px;">Heures</h4>
                <dl style="display: grid; grid-template-columns: 1fr auto; gap: 8px;">
                    <dt>Tarif heure IS</dt>
                    <dd style="text-align: right; font-weight: 600;"><?= fdb_formatMontant($edition['tarif_heure_is']) ?></dd>
                </dl>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <h4 style="font-size: 14px; color: var(--fdb-text-muted); margin-bottom: 12px;">Vehicules (par jour)</h4>
                <dl style="display: grid; grid-template-columns: 1fr auto; gap: 8px;">
                    <dt>VPS / VPSP</dt>
                    <dd style="text-align: right; font-weight: 600;"><?= fdb_formatMontant($edition['tarif_jour_vps']) ?></dd>
                    <dt>VTP</dt>
                    <dd style="text-align: right; font-weight: 600;"><?= fdb_formatMontant($edition['tarif_jour_vtp']) ?></dd>
                    <dt>VL</dt>
                    <dd style="text-align: right; font-weight: 600;"><?= fdb_formatMontant($edition['tarif_jour_vl']) ?></dd>
                </dl>
            </div>
            <div style="flex: 1; min-width: 200px;">
                <h4 style="font-size: 14px; color: var(--fdb-text-muted); margin-bottom: 12px;">Kilometres</h4>
                <dl style="display: grid; grid-template-columns: 1fr auto; gap: 8px;">
                    <dt>Tarif km</dt>
                    <dd style="text-align: right; font-weight: 600;"><?= number_format($edition['tarif_km'], 2, ',', ' ') ?> EUR</dd>
                    <dt>Km locaux VPS/jour</dt>
                    <dd style="text-align: right; font-weight: 600;"><?= $edition['km_locaux_vps_jour'] ?> km</dd>
                    <dt>Km locaux VTP/jour</dt>
                    <dd style="text-align: right; font-weight: 600;"><?= $edition['km_locaux_vtp_jour'] ?> km</dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
$page_title = "Rapports";
$breadcrumb = [
    ['label' => 'Rapports']
];

require_once FDB_ROOT . '/includes/layout.php';
