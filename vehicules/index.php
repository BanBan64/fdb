<?php
/**
 * FDB - Fêtes de Bayonne - Liste des véhicules
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$can_edit = fdb_has_permission('write');
$base_url = fdb_base_url();

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Traitement suppression
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
    CsrfProtection::validateOrDie();
    if (isset($_POST['action']) && $_POST['action'] === 'supprimer' && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
        // Vérifier pas d'affectation et appartient a cette édition
        $vehicule = db_fetch_one("SELECT id FROM fdb_vehicules WHERE id = ? AND edition_id = ?", [$id, $edition_id]);
        if (!$vehicule) {
            fdb_set_flash('Véhicule non trouve', 'error');
        } else {
            $in_use = db_fetch_one("SELECT id FROM fdb_véhicule_dps WHERE véhicule_id = ?", [$id]);
            if ($in_use) {
                fdb_set_flash('Ce véhicule est affecte a des DPS et ne peut pas etre supprime', 'error');
            } else {
                db_execute("DELETE FROM fdb_vehicules WHERE id = ?", [$id]);
                fdb_set_flash('Véhicule supprime', 'success');
            }
        }
        header('Location: ' . $base_url . '/vehicules/');
        exit;
    }
}

// Filtres
$filter_departement = $_GET['departement'] ?? '';
$filter_type = $_GET['type'] ?? '';

// Toujours filtrer par édition courante
$where = ["v.edition_id = ?"];
$params = [$edition_id];

if (!empty($filter_departement)) {
    $where[] = "v.departement_code = ?";
    $params[] = $filter_departement;
}
if (!empty($filter_type)) {
    $where[] = "v.type = ?";
    $params[] = $filter_type;
}

$where_clause = 'WHERE ' . implode(' AND ', $where);

$vehicules = db_fetch_all("
    SELECT v.*, d.nom AS département_nom
    FROM fdb_vehicules v
    LEFT JOIN fdb_departements d ON v.departement_code = d.code
    $where_clause
    ORDER BY v.departement_code, v.type, v.indicatif
", $params);

// Données pour les filtres
$departements = db_fetch_all("SELECT code, nom FROM fdb_departements ORDER BY code");
$types_véhicules = ['VPS', 'VPSP', 'VTP', 'VL', 'VLHR', 'PERSO'];

$page_title = 'Véhicules';
$breadcrumb = [['label' => 'Véhicules']];

ob_start();
?>

<!-- Filtres -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Département</label>
                <select name="département" class="form-select">
                    <option value="">Tous</option>
                    <?php foreach ($departements as $dept): ?>
                    <option value="<?php echo fdb_h($dept['code']); ?>"
                            <?php echo $filter_departement === $dept['code'] ? 'selected' : ''; ?>>
                        <?php echo fdb_h($dept['code'] . ' - ' . $dept['nom']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Type</label>
                <select name="type" class="form-select">
                    <option value="">Tous</option>
                    <?php foreach ($types_véhicules as $t): ?>
                    <option value="<?php echo $t; ?>" <?php echo $filter_type === $t ? 'selected' : ''; ?>>
                        <?php echo $t; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-search me-1"></i> Filtrer
                </button>
                <a href="<?php echo $base_url; ?>/vehicules/" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Liste des véhicules -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-truck me-2"></i>Véhicules
            <span class="fdb-badge fdb-badge-info ms-2"><?php echo count($vehicules); ?></span>
        </h3>
        <?php if ($can_edit): ?>
        <a href="<?php echo $base_url; ?>/vehicules/nouveau.php" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-plus-circle me-1"></i> Ajouter
        </a>
        <?php endif; ?>
    </div>
    <div class="fdb-card-body">
        <?php if (empty($vehicules)): ?>
        <div class="fdb-empty-state">
            <i class="bi bi-truck" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
            <p style="margin: 16px 0 0; color: var(--fdb-text-muted);">
                Aucun véhicule enregistré
            </p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="fdb-table">
                <thead>
                    <tr>
                        <th>Indicatif</th>
                        <th>Type</th>
                        <th>Département</th>
                        <th>Immatriculation</th>
                        <th>Marque/Modele</th>
                        <th>Statut</th>
                        <?php if ($can_edit): ?>
                        <th style="text-align: right;">Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($vehicules as $v): ?>
                    <tr class="<?php echo !$v['actif'] ? 'opacity-50' : ''; ?>">
                        <td>
                            <strong><?php echo fdb_h($v['indicatif'] ?: '-'); ?></strong>
                        </td>
                        <td>
                            <?php
                            $type_class = 'secondary';
                            if (in_array($v['type'], ['VPS', 'VPSP'])) $type_class = 'info';
                            elseif ($v['type'] === 'VTP') $type_class = 'warning';
                            elseif ($v['type'] === 'VL') $type_class = 'success';
                            ?>
                            <span class="fdb-badge fdb-badge-<?php echo $type_class; ?>">
                                <?php echo fdb_h($v['type']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($v['departement_code']): ?>
                            <span class="fdb-badge fdb-badge-secondary">
                                <?php echo fdb_h($v['departement_code']); ?>
                            </span>
                            <?php echo fdb_h($v['département_nom']); ?>
                            <?php else: ?>
                            <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo fdb_h($v['immatriculation'] ?: '-'); ?></td>
                        <td><?php echo fdb_h($v['marque_modele'] ?: '-'); ?></td>
                        <td>
                            <?php if ($v['actif']): ?>
                            <span class="fdb-badge fdb-badge-success">Actif</span>
                            <?php else: ?>
                            <span class="fdb-badge fdb-badge-secondary">Inactif</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($can_edit): ?>
                        <td style="text-align: right;">
                            <div class="d-flex gap-2 justify-content-end">
                                <a href="<?php echo $base_url; ?>/vehicules/nouveau.php?id=<?php echo $v['id']; ?>"
                                   class="fdb-btn fdb-btn-sm fdb-btn-outline" title="Modifier">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" style="display: inline;"
                                      onsubmit="return confirm('Supprimer ce véhicule ?');">
                                    <?= CsrfProtection::getTokenField() ?>
                                    <input type="hidden" name="action" value="supprimer">
                                    <input type="hidden" name="id" value="<?php echo $v['id']; ?>">
                                    <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-danger" title="Supprimer">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
