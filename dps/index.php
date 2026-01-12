<?php
/**
 * FDB - Fêtes de Bayonne - Liste des DPS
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

// Détecter le nom de la colonne date (peut être 'date' ou 'date_dps')
$date_column = 'date';
try {
    $cols = db_fetch_all("SHOW COLUMNS FROM fdb_dps LIKE 'date_dps'");
    if (!empty($cols)) {
        $date_column = 'date_dps';
    }
} catch (Exception $e) {
    // Garder 'date' par défaut
}

// Catégories DPS
$categories = db_fetch_all("SELECT id, nom, couleur, icone FROM fdb_dps_categories ORDER BY ordre_affichage, nom");

// Filtres
$filter_type = $_GET['type'] ?? '';
$filter_date = $_GET['date'] ?? '';
$filter_categorie = $_GET['categorie'] ?? '';

// Construire la requête
$where = ["d.edition_id = ?"];
$params = [$edition_id];

if (!empty($filter_type)) {
    $where[] = "d.type = ?";
    $params[] = $filter_type;
}

if (!empty($filter_date)) {
    $where[] = "d.$date_column = ?";
    $params[] = $filter_date;
}

if (!empty($filter_categorie)) {
    $where[] = "d.categorie_id = ?";
    $params[] = (int)$filter_categorie;
}

$where_clause = 'WHERE ' . implode(' AND ', $where);

$dps_list = db_fetch_all("
    SELECT d.*, d.$date_column AS date,
           c.nom AS categorie_nom,
           c.couleur AS categorie_couleur,
           c.icone AS categorie_icone,
           (SELECT COUNT(*) FROM fdb_dps_organisation WHERE dps_id = d.id AND type = 'role') AS effectifs
    FROM fdb_dps d
    LEFT JOIN fdb_dps_categories c ON d.categorie_id = c.id
    $where_clause
    ORDER BY d.$date_column, d.heure_debut
", $params);

// Dates disponibles pour le filtre
$dates_dispo = db_fetch_all(
    "SELECT DISTINCT $date_column AS date FROM fdb_dps WHERE edition_id = ? ORDER BY $date_column",
    [$edition_id]
);

$page_title = 'DPS';
$breadcrumb = [['label' => 'DPS']];

ob_start();
?>

<!-- Filtres -->
<div class="fdb-card" style="margin-bottom: 20px;">
    <div class="fdb-card-body">
        <form method="get" style="display: grid; grid-template-columns: 120px 180px 180px auto; gap: 16px; align-items: end;">
            <div>
                <label style="font-size: 13px; font-weight: 500; color: var(--fdb-text-muted); display: block; margin-bottom: 6px;">Période</label>
                <select name="type" style="width: 100%; padding: 8px 12px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); color: var(--fdb-text);">
                    <option value="">Toutes</option>
                    <option value="NUIT" <?php echo $filter_type === 'NUIT' ? 'selected' : ''; ?>>Nuit</option>
                    <option value="JOUR" <?php echo $filter_type === 'JOUR' ? 'selected' : ''; ?>>Jour</option>
                </select>
            </div>
            <div>
                <label style="font-size: 13px; font-weight: 500; color: var(--fdb-text-muted); display: block; margin-bottom: 6px;">Date</label>
                <select name="date" style="width: 100%; padding: 8px 12px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); color: var(--fdb-text);">
                    <option value="">Toutes</option>
                    <?php foreach ($dates_dispo as $dt): ?>
                    <option value="<?php echo fdb_h($dt['date']); ?>"
                            <?php echo $filter_date === $dt['date'] ? 'selected' : ''; ?>>
                        <?php echo fdb_formatDateFr($dt['date']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="font-size: 13px; font-weight: 500; color: var(--fdb-text-muted); display: block; margin-bottom: 6px;">Catégorie</label>
                <select name="categorie" style="width: 100%; padding: 8px 12px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); color: var(--fdb-text);">
                    <option value="">Toutes</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo $cat['id']; ?>"
                            <?php echo $filter_categorie == $cat['id'] ? 'selected' : ''; ?>>
                        <?php echo fdb_h($cat['nom']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-search" style="margin-right: 6px;"></i> Filtrer
                </button>
                <a href="<?php echo $base_url; ?>/dps/" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Liste des DPS -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-clipboard-pulse" style="margin-right: 8px;"></i>DPS
            <span class="fdb-badge fdb-badge-info" style="margin-left: 8px;"><?php echo count($dps_list); ?></span>
        </h3>
        <?php if ($can_edit): ?>
        <a href="<?php echo $base_url; ?>/dps/nouveau.php" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-plus-circle" style="margin-right: 6px;"></i> Nouveau DPS
        </a>
        <?php endif; ?>
    </div>
    <div class="fdb-card-body">
        <?php if (empty($dps_list)): ?>
        <div class="fdb-empty-state">
            <i class="bi bi-clipboard-x" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
            <p style="margin: 16px 0 0; color: var(--fdb-text-muted);">
                Aucun DPS pour cette édition
            </p>
            <?php if ($can_edit): ?>
            <a href="<?php echo $base_url; ?>/dps/nouveau.php" class="fdb-btn fdb-btn-primary" style="margin-top: 16px;">
                <i class="bi bi-plus-circle" style="margin-right: 6px;"></i> Créer le premier DPS
            </a>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="fdb-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Nom</th>
                        <th>Période</th>
                        <th>Horaires</th>
                        <th>Catégorie</th>
                        <th>Effectifs</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $current_date = null;
                    foreach ($dps_list as $dps):
                        $is_new_date = ($current_date !== $dps['date']);
                        $current_date = $dps['date'];
                    ?>
                    <?php if ($is_new_date): ?>
                    <tr class="fdb-table-group-header">
                        <td colspan="7" style="background: linear-gradient(90deg, rgba(251,191,36,0.15) 0%, transparent 100%); font-weight: 600; color: #fbbf24; padding: 12px 16px;">
                            <i class="bi bi-calendar-event" style="margin-right: 8px;"></i>
                            <?php echo fdb_formatDateFr($dps['date']); ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php $is_nuit = strtoupper($dps['type']) === 'NUIT'; ?>
                    <tr class="<?php echo empty($dps['actif']) ? 'opacity-50' : ''; ?>">
                        <td>
                            <?php if (empty($dps['actif'])): ?>
                            <span class="fdb-badge fdb-badge-secondary">Inactif</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>" style="font-weight: 600; color: #fff; text-decoration: none;">
                                <?php echo fdb_h($dps['nom']); ?>
                            </a>
                        </td>
                        <td>
                            <span class="fdb-badge fdb-badge-<?php echo $is_nuit ? 'info' : 'warning'; ?>">
                                <?php if ($is_nuit): ?>
                                <i class="bi bi-moon-stars" style="margin-right: 4px;"></i>Nuit
                                <?php else: ?>
                                <i class="bi bi-sun" style="margin-right: 4px;"></i>Jour
                                <?php endif; ?>
                            </span>
                        </td>
                        <td>
                            <?php echo substr($dps['heure_debut'], 0, 5); ?> -
                            <?php echo substr($dps['heure_fin'], 0, 5); ?>
                            <?php if ($dps['duree_forfaitaire_heures']): ?>
                            <small class="text-muted">(<?php echo $dps['duree_forfaitaire_heures']; ?>h)</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($dps['categorie_nom']): ?>
                            <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 4px; font-size: 12px; background: <?php echo fdb_h($dps['categorie_couleur'] ?: '#3b82f6'); ?>22;">
                                <i class="bi <?php echo fdb_h($dps['categorie_icone'] ?: 'bi-tag'); ?>" style="color: <?php echo fdb_h($dps['categorie_couleur'] ?: '#3b82f6'); ?>;"></i>
                                <span style="color: <?php echo fdb_h($dps['categorie_couleur'] ?: '#3b82f6'); ?>;"><?php echo fdb_h($dps['categorie_nom']); ?></span>
                            </span>
                            <?php else: ?>
                            -
                            <?php endif; ?>
                        </td>
                        <td>
                            <span style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; background: var(--fdb-dark-bg); border-radius: 6px;">
                                <i class="bi bi-people" style="color: var(--fdb-primary);"></i>
                                <span style="font-weight: 600;"><?php echo $dps['effectifs'] ?: 0; ?></span>
                            </span>
                        </td>
                        <td style="text-align: right;">
                            <div class="d-flex gap-2 justify-content-end">
                                <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>"
                                   class="fdb-btn fdb-btn-sm fdb-btn-outline" title="Voir">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ($can_edit): ?>
                                <a href="<?php echo $base_url; ?>/dps/modifier.php?id=<?php echo $dps['id']; ?>"
                                   class="fdb-btn fdb-btn-sm fdb-btn-outline" title="Modifier">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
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
