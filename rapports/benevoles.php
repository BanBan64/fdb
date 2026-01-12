<?php
/**
 * FDB - Fetes de Bayonne - Rapport par Benevole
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

// Filtres
$filter_departement = $_GET['departement'] ?? '';

// Recuperer les benevoles avec leurs heures
$where = ["d.edition_id = ?"];
$params = [$edition_id];

if (!empty($filter_departement)) {
    $where[] = "b.departement_code = ?";
    $params[] = $filter_departement;
}

$benevoles = db_fetch_all("
    SELECT
        b.id, b.nom, b.prenom, b.departement_code,
        dept.nom AS departement_nom,
        COUNT(DISTINCT a.id) AS nb_affectations,
        SUM(CASE WHEN d.type = 'NUIT' THEN 1 ELSE 0 END) AS nb_nuits,
        SUM(CASE WHEN d.type = 'JOUR' THEN 1 ELSE 0 END) AS nb_jours,
        SUM(COALESCE(d.duree_forfaitaire_heures, 0)) AS total_heures
    FROM fdb_benevoles b
    LEFT JOIN fdb_departements dept ON b.departement_code = dept.code
    LEFT JOIN fdb_affectations a ON b.id = a.benevole_id
    LEFT JOIN fdb_postes p ON a.poste_id = p.id
    LEFT JOIN fdb_dps d ON p.dps_id = d.id AND d.edition_id = ?
    WHERE b.actif = 1 AND " . implode(' AND ', $where) . "
    GROUP BY b.id
    HAVING nb_affectations > 0
    ORDER BY b.departement_code, b.nom, b.prenom
", array_merge([$edition_id], $params));

// Departements pour le filtre
$departements = db_fetch_all("SELECT * FROM fdb_departements ORDER BY nom");

// Totaux
$totaux = [
    'nb_benevoles' => count($benevoles),
    'nb_affectations' => 0,
    'nb_nuits' => 0,
    'nb_jours' => 0,
    'total_heures' => 0
];

foreach ($benevoles as $b) {
    $totaux['nb_affectations'] += $b['nb_affectations'];
    $totaux['nb_nuits'] += $b['nb_nuits'];
    $totaux['nb_jours'] += $b['nb_jours'];
    $totaux['total_heures'] += $b['total_heures'];
}

ob_start();
?>

<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-people me-2"></i>Heures par Benevole
            <span class="fdb-badge fdb-badge-info ms-2"><?= count($benevoles) ?> benevoles</span>
        </h3>
    </div>
    <div class="fdb-card-body">
        <!-- Filtres -->
        <form method="get" class="row g-3 mb-4" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end;">
            <div style="flex: 0 0 250px;">
                <label class="form-label">Departement</label>
                <select name="departement" class="form-select">
                    <option value="">Tous les departements</option>
                    <?php foreach ($departements as $dept): ?>
                        <option value="<?= fdb_h($dept['code']) ?>" <?= $filter_departement === $dept['code'] ? 'selected' : '' ?>>
                            <?= fdb_h($dept['code'] . ' - ' . $dept['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-funnel"></i> Filtrer
                </button>
                <?php if (!empty($filter_departement)): ?>
                    <a href="<?= $base_url ?>/rapports/benevoles.php" class="fdb-btn fdb-btn-outline">
                        <i class="bi bi-x"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($benevoles)): ?>
            <div class="fdb-empty-state">
                <i class="bi bi-people"></i>
                <h3>Aucune donnee</h3>
                <p class="text-muted">Aucun benevole affecte pour cette edition.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="fdb-table">
                    <thead>
                        <tr>
                            <th>Benevole</th>
                            <th>Departement</th>
                            <th style="text-align: center;">DPS</th>
                            <th style="text-align: center;">Nuits</th>
                            <th style="text-align: center;">Jours</th>
                            <th style="text-align: right;">Heures</th>
                            <th style="width: 100px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $current_dept = null;
                        foreach ($benevoles as $b):
                            // Separateur de departement
                            if ($current_dept !== $b['departement_code']):
                                $current_dept = $b['departement_code'];
                        ?>
                        <tr style="background: var(--fdb-bg);">
                            <td colspan="7" style="padding: 8px 16px;">
                                <strong>
                                    <span class="fdb-badge fdb-badge-info me-2"><?= fdb_h($b['departement_code']) ?></span>
                                    <?= fdb_h($b['departement_nom']) ?>
                                </strong>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <td>
                                <a href="<?= $base_url ?>/benevoles/voir.php?id=<?= $b['id'] ?>">
                                    <?= fdb_h($b['prenom'] . ' ' . $b['nom']) ?>
                                </a>
                            </td>
                            <td>
                                <span class="fdb-badge fdb-badge-secondary"><?= fdb_h($b['departement_code']) ?></span>
                            </td>
                            <td style="text-align: center;">
                                <strong><?= $b['nb_affectations'] ?></strong>
                            </td>
                            <td style="text-align: center;">
                                <?php if ($b['nb_nuits'] > 0): ?>
                                    <span class="fdb-badge fdb-badge-primary"><?= $b['nb_nuits'] ?></span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;">
                                <?php if ($b['nb_jours'] > 0): ?>
                                    <span class="fdb-badge fdb-badge-warning"><?= $b['nb_jours'] ?></span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <strong><?= number_format($b['total_heures'], 1, ',', ' ') ?>h</strong>
                            </td>
                            <td>
                                <a href="<?= $base_url ?>/rapports/pdf_planning.php?benevole_id=<?= $b['id'] ?>"
                                   class="fdb-btn fdb-btn-outline fdb-btn-sm" target="_blank" title="Planning PDF">
                                    <i class="bi bi-file-pdf"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background: var(--fdb-bg); font-weight: 700;">
                            <td>TOTAL</td>
                            <td><?= $totaux['nb_benevoles'] ?> benevoles</td>
                            <td style="text-align: center;"><?= $totaux['nb_affectations'] ?></td>
                            <td style="text-align: center;"><?= $totaux['nb_nuits'] ?></td>
                            <td style="text-align: center;"><?= $totaux['nb_jours'] ?></td>
                            <td style="text-align: right; font-size: 16px; color: var(--fdb-primary-light);">
                                <?= number_format($totaux['total_heures'], 1, ',', ' ') ?>h
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
$page_content = ob_get_clean();
$page_title = "Rapport Benevoles";
$breadcrumb = [
    ['label' => 'Rapports', 'url' => $base_url . '/rapports/'],
    ['label' => 'Par benevole']
];

require_once FDB_ROOT . '/includes/layout.php';
