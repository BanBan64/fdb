<?php
/**
 * FDB - Fêtes de Bayonne - Planning global
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once FDB_ROOT . '/functions_planning.php';

fdb_require_login();

$can_edit = fdb_has_permission('write');
$base_url = fdb_base_url();

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Filtres
$filter_type = $_GET['type'] ?? '';
$filter_date = $_GET['date'] ?? '';

// Récupérer les DPS
$where = ["d.edition_id = ? AND d.actif = 1"];
$params = [$edition_id];

if (!empty($filter_type)) {
    $where[] = "d.type = ?";
    $params[] = $filter_type;
}
if (!empty($filter_date)) {
    $where[] = "d.date = ?";
    $params[] = $filter_date;
}

$where_clause = 'WHERE ' . implode(' AND ', $where);

$dps_list = db_fetch_all("
    SELECT d.*,
           COUNT(p.id) AS total_postes,
           COUNT(a.id) AS postes_pourvus
    FROM fdb_dps d
    LEFT JOIN fdb_postes p ON d.id = p.dps_id
    LEFT JOIN fdb_affectations a ON p.id = a.poste_id
    $where_clause
    GROUP BY d.id
    ORDER BY d.date, d.heure_debut
", $params);

// Dates disponibles
$dates = db_fetch_all(
    "SELECT DISTINCT date FROM fdb_dps WHERE edition_id = ? ORDER BY date",
    [$edition_id]
);

// Stats globales
$stats = fdb_getStatistiquesEdition($edition_id);

$page_title = 'Planning';
$breadcrumb = [['label' => 'Planning']];

ob_start();
?>

<!-- Stats rapides -->
<div class="fdb-stats mb-4">
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon blue">
            <i class="bi bi-calendar-check"></i>
        </div>
        <div class="fdb-stat-content">
            <div class="fdb-stat-value"><?php echo $stats['nb_dps'] ?? 0; ?></div>
            <div class="fdb-stat-label">DPS planifies</div>
        </div>
    </div>
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon green">
            <i class="bi bi-people"></i>
        </div>
        <div class="fdb-stat-content">
            <div class="fdb-stat-value"><?php echo $stats['nb_bénévoles'] ?? 0; ?></div>
            <div class="fdb-stat-label">Bénévoles</div>
        </div>
    </div>
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon <?php echo ($stats['taux_remplissage'] ?? 0) >= 80 ? 'green' : 'orange'; ?>">
            <i class="bi bi-pie-chart"></i>
        </div>
        <div class="fdb-stat-content">
            <div class="fdb-stat-value"><?php echo $stats['taux_remplissage'] ?? 0; ?>%</div>
            <div class="fdb-stat-label">Remplissage</div>
        </div>
    </div>
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon red">
            <i class="bi bi-exclamation-triangle"></i>
        </div>
        <div class="fdb-stat-content">
            <div class="fdb-stat-value"><?php echo $stats['postes_vides'] ?? 0; ?></div>
            <div class="fdb-stat-label">Postes vides</div>
        </div>
    </div>
</div>

<!-- Filtres -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-2">
                <label class="form-label">Type</label>
                <select name="type" class="form-select">
                    <option value="">Tous</option>
                    <option value="NUIT" <?php echo $filter_type === 'NUIT' ? 'selected' : ''; ?>>Nuits</option>
                    <option value="JOUR" <?php echo $filter_type === 'JOUR' ? 'selected' : ''; ?>>Jours</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date</label>
                <select name="date" class="form-select">
                    <option value="">Toutes</option>
                    <?php foreach ($dates as $dt): ?>
                    <option value="<?php echo fdb_h($dt['date']); ?>"
                            <?php echo $filter_date === $dt['date'] ? 'selected' : ''; ?>>
                        <?php echo fdb_formatDateFr($dt['date']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-filter me-1"></i> Filtrer
                </button>
                <a href="<?php echo $base_url; ?>/planning/" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
            <div class="col-md-5 text-end d-flex gap-2 justify-content-end">
                <a href="<?php echo $base_url; ?>/planning/grille_nuits.php" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-grid-3x3 me-1"></i> Grille Nuits
                </a>
                <a href="<?php echo $base_url; ?>/planning/grille_jours.php" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-grid me-1"></i> Grille Jours
                </a>
                <a href="<?php echo $base_url; ?>/planning/vehicules.php" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-truck me-1"></i> Vehicules
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Liste DPS -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-calendar-week me-2"></i>Planning <?php echo $current_edition['annee']; ?>
        </h3>
    </div>
    <div class="fdb-card-body">
        <?php if (empty($dps_list)): ?>
        <div class="fdb-empty-state">
            <i class="bi bi-calendar-x" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
            <p style="margin: 16px 0 0; color: var(--fdb-text-muted);">
                Aucun DPS pour cette selection
            </p>
        </div>
        <?php else: ?>

        <?php
        $current_date = null;
        foreach ($dps_list as $dps):
            $is_new_date = ($current_date !== $dps['date']);
            $current_date = $dps['date'];
            $taux = $dps['total_postes'] > 0 ? round($dps['postes_pourvus'] * 100 / $dps['total_postes']) : 0;
        ?>

        <?php if ($is_new_date): ?>
        <div class="mb-4 mt-<?php echo $is_new_date ? '4' : '0'; ?>">
            <h4 style="color: var(--fdb-blue-light); margin-bottom: 16px; padding-bottom: 8px; border-bottom: 2px solid var(--fdb-blue);">
                <i class="bi bi-calendar3 me-2"></i><?php echo fdb_formatDateFr($dps['date']); ?>
            </h4>
        <?php endif; ?>

            <div class="fdb-planning-dps" style="background: var(--fdb-dark-bg); border-radius: 8px; padding: 16px; margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <span class="fdb-badge fdb-badge-<?php echo $dps['type'] === 'NUIT' ? 'info' : 'warning'; ?>" style="width: 60px; text-align: center;">
                        <?php echo $dps['type']; ?>
                    </span>
                    <div>
                        <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>" style="font-weight: 600; font-size: 16px;">
                            <?php echo fdb_h($dps['nom']); ?>
                        </a>
                        <div style="color: var(--fdb-text-muted); font-size: 13px;">
                            <?php echo substr($dps['heure_debut'], 0, 5); ?> - <?php echo substr($dps['heure_fin'], 0, 5); ?>
                            <?php if ($dps['catégorie']): ?>
                            | <?php echo fdb_h($dps['catégorie']); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div style="display: flex; align-items: center; gap: 24px;">
                    <!-- Barre de progression -->
                    <div style="width: 150px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                            <span style="font-size: 12px; color: var(--fdb-text-muted);">
                                <?php echo $dps['postes_pourvus']; ?>/<?php echo $dps['total_postes']; ?> postes
                            </span>
                            <span style="font-size: 12px; font-weight: 600; color: <?php echo $taux >= 80 ? 'var(--fdb-success)' : ($taux >= 50 ? 'var(--fdb-warning)' : 'var(--fdb-danger)'); ?>;">
                                <?php echo $taux; ?>%
                            </span>
                        </div>
                        <div style="height: 6px; background: var(--fdb-border); border-radius: 3px; overflow: hidden;">
                            <div style="height: 100%; width: <?php echo $taux; ?>%; background: <?php echo $taux >= 80 ? 'var(--fdb-success)' : ($taux >= 50 ? 'var(--fdb-warning)' : 'var(--fdb-danger)'); ?>;"></div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="d-flex gap-2">
                        <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>"
                           class="fdb-btn fdb-btn-sm fdb-btn-outline">
                            <i class="bi bi-eye"></i>
                        </a>
                        <?php if ($can_edit): ?>
                        <a href="<?php echo $base_url; ?>/planning/affecter.php?dps=<?php echo $dps['id']; ?>"
                           class="fdb-btn fdb-btn-sm fdb-btn-primary">
                            <i class="bi bi-people me-1"></i> Affecter
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        <?php if ($is_new_date): ?>
        </div>
        <?php endif; ?>

        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
