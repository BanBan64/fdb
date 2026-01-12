<?php
/**
 * FDB - Fêtes de Bayonne - Planning des jours
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$can_edit = fdb_has_permission('write');
$base_url = fdb_base_url();

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer les DPS jour
$dps_list = db_fetch_all("
    SELECT d.*,
           COUNT(p.id) AS total_postes,
           COUNT(a.id) AS postes_pourvus
    FROM fdb_dps d
    LEFT JOIN fdb_postes p ON d.id = p.dps_id
    LEFT JOIN fdb_affectations a ON p.id = a.poste_id
    WHERE d.edition_id = ? AND d.type = 'JOUR' AND d.actif = 1
    GROUP BY d.id
    ORDER BY d.date, d.heure_debut
", [$edition_id]);

// Grouper par date
$dps_by_date = [];
foreach ($dps_list as $dps) {
    $dps_by_date[$dps['date']][] = $dps;
}

$page_title = 'Planning Jours';
$breadcrumb = [
    ['label' => 'Planning', 'url' => $base_url . '/planning/'],
    ['label' => 'Jours']
];

ob_start();
?>

<div class="fdb-card mb-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-sun me-2"></i>Planning des Jours - <?php echo $current_edition['annee']; ?>
        </h3>
        <a href="<?php echo $base_url; ?>/planning/nuits.php" class="fdb-btn fdb-btn-outline">
            <i class="bi bi-moon-stars me-1"></i> Voir les Nuits
        </a>
    </div>
</div>

<?php if (empty($dps_list)): ?>
<div class="fdb-card">
    <div class="fdb-card-body">
        <div class="fdb-empty-state">
            <i class="bi bi-sun" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
            <p style="margin: 16px 0 0; color: var(--fdb-text-muted);">
                Aucun DPS jour planifie
            </p>
        </div>
    </div>
</div>
<?php else: ?>

<?php foreach ($dps_by_date as $date => $dps_jour): ?>
<div class="fdb-card mb-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-calendar3 me-2"></i><?php echo fdb_formatDateFr($date); ?>
        </h3>
        <span class="fdb-badge fdb-badge-warning"><?php echo count($dps_jour); ?> DPS</span>
    </div>
    <div class="fdb-card-body">
        <div class="row g-4">
            <?php foreach ($dps_jour as $dps):
                $taux = $dps['total_postes'] > 0 ? round($dps['postes_pourvus'] * 100 / $dps['total_postes']) : 0;
            ?>
            <div class="col-md-6 col-lg-4">
                <div style="background: var(--fdb-dark-bg); border-radius: 8px; padding: 16px; height: 100%;">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 12px;">
                        <div>
                            <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>" style="font-weight: 600; font-size: 16px;">
                                <?php echo fdb_h($dps['nom']); ?>
                            </a>
                            <div style="color: var(--fdb-text-muted); font-size: 13px; margin-top: 4px;">
                                <?php echo substr($dps['heure_debut'], 0, 5); ?> - <?php echo substr($dps['heure_fin'], 0, 5); ?>
                                <?php if ($dps['catégorie']): ?>
                                | <?php echo fdb_h($dps['catégorie']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="fdb-badge fdb-badge-<?php echo $taux >= 80 ? 'success' : ($taux >= 50 ? 'warning' : 'danger'); ?>">
                            <?php echo $taux; ?>%
                        </span>
                    </div>

                    <div style="margin-bottom: 12px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                            <span style="font-size: 12px; color: var(--fdb-text-muted);">
                                <?php echo $dps['postes_pourvus']; ?>/<?php echo $dps['total_postes']; ?> postes
                            </span>
                        </div>
                        <div style="height: 6px; background: var(--fdb-border); border-radius: 3px; overflow: hidden;">
                            <div style="height: 100%; width: <?php echo $taux; ?>%; background: <?php echo $taux >= 80 ? 'var(--fdb-success)' : ($taux >= 50 ? 'var(--fdb-warning)' : 'var(--fdb-danger)'); ?>;"></div>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>"
                           class="fdb-btn fdb-btn-sm fdb-btn-outline" style="flex: 1;">
                            <i class="bi bi-eye"></i> Voir
                        </a>
                        <?php if ($can_edit): ?>
                        <a href="<?php echo $base_url; ?>/planning/affecter.php?dps=<?php echo $dps['id']; ?>"
                           class="fdb-btn fdb-btn-sm fdb-btn-primary" style="flex: 1;">
                            <i class="bi bi-people"></i> Affecter
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php endif; ?>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
