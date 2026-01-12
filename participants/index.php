<?php
/**
 * FDB - Liste des participants
 * Vue d'ensemble des participants effectifs (PC64 + renforts validés)
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

fdb_require_login();

$page_title = 'Participants';
$breadcrumb = [['label' => 'Participants']];
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Vérifier si la table existe
try {
    db_fetch("SELECT 1 FROM fdb_participants LIMIT 1");
} catch (Exception $e) {
    ob_start();
    ?>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 60px;">
            <i class="bi bi-database-exclamation" style="font-size: 64px; color: var(--fdb-text-muted);"></i>
            <h3 style="margin: 20px 0;">Installation requise</h3>
            <p style="color: var(--fdb-text-muted); margin-bottom: 24px;">
                Les tables des participants doivent être créées.
            </p>
            <a href="../sql/create_participants.php" class="fdb-btn fdb-btn-primary">
                <i class="bi bi-play-circle"></i> Créer les tables
            </a>
        </div>
    </div>
    <?php
    $page_content = ob_get_clean();
    require_once FDB_ROOT . '/includes/layout.php';
    exit;
}

// Filtres
$filtre_source = $_GET['source'] ?? '';
$filtre_dept = $_GET['dept'] ?? '';
$filtre_dispo = $_GET['dispo'] ?? '';
$filtre_search = trim($_GET['q'] ?? '');

// Construire la requête
$where = ["p.edition_id = ?"];
$params = [$edition_id];

if ($filtre_source) {
    $where[] = "p.source_type = ?";
    $params[] = $filtre_source;
}

if ($filtre_dept) {
    $where[] = "p.departement = ?";
    $params[] = $filtre_dept;
}

if ($filtre_dispo) {
    $where[] = "p.dispo_$filtre_dispo = 1";
}

if ($filtre_search) {
    $where[] = "(p.nom LIKE ? OR p.prenom LIKE ?)";
    $params[] = "%$filtre_search%";
    $params[] = "%$filtre_search%";
}

$where_sql = implode(" AND ", $where);

// Récupérer les participants (avec COLLATE pour éviter erreur de collation)
$participants = db_fetch_all("
    SELECT p.*, d.nom as departement_nom, NULL as competences
    FROM fdb_participants p
    LEFT JOIN fdb_departements d ON d.code COLLATE utf8mb4_unicode_ci = p.departement COLLATE utf8mb4_unicode_ci
    WHERE $where_sql
    ORDER BY p.departement, p.source_type DESC, p.nom, p.prenom
", $params);

// Statistiques
$stats = db_fetch("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN source_type = 'pc64' THEN 1 ELSE 0 END) as total_pc64,
        SUM(CASE WHEN source_type = 'renfort' THEN 1 ELSE 0 END) as total_renforts,
        SUM(dispo_mercredi) as dispo_mer,
        SUM(dispo_jeudi) as dispo_jeu,
        SUM(dispo_vendredi) as dispo_ven,
        SUM(dispo_samedi) as dispo_sam,
        SUM(dispo_dimanche) as dispo_dim,
        SUM(volontaire_vac) as volontaires_arene,
        COUNT(DISTINCT departement) as nb_departements
    FROM fdb_participants
    WHERE edition_id = ?
", [$edition_id]);

// Départements pour le filtre (avec COLLATE)
$departements = db_fetch_all("
    SELECT DISTINCT p.departement, d.nom
    FROM fdb_participants p
    LEFT JOIN fdb_departements d ON d.code COLLATE utf8mb4_unicode_ci = p.departement COLLATE utf8mb4_unicode_ci
    WHERE p.edition_id = ?
    ORDER BY p.departement
", [$edition_id]);

ob_start();
?>

<!-- Statistiques -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(100px, 1fr)); gap: 12px; margin-bottom: 24px;">
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: var(--fdb-primary-light);"><?= $stats['total'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">Total</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: #6f42c1;"><?= $stats['total_pc64'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">PC64</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: #17a2b8;"><?= $stats['total_renforts'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">Renforts</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: #28a745;"><?= $stats['nb_departements'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">Départements</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: var(--fdb-warning);"><?= $stats['volontaires_arene'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">Arène</div>
        </div>
    </div>
</div>

<!-- Filtres -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body">
        <form method="get" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
            <div>
                <input type="text" name="q" class="form-control" placeholder="Rechercher..."
                       value="<?= fdb_h($filtre_search) ?>" style="width: 180px;">
            </div>
            <div>
                <select name="source" class="form-select" style="width: 130px;">
                    <option value="">Toutes sources</option>
                    <option value="pc64" <?= $filtre_source === 'pc64' ? 'selected' : '' ?>>PC64</option>
                    <option value="renfort" <?= $filtre_source === 'renfort' ? 'selected' : '' ?>>Renforts</option>
                </select>
            </div>
            <div>
                <select name="dept" class="form-select" style="width: 160px;">
                    <option value="">Tous les depts</option>
                    <?php foreach ($departements as $d): ?>
                        <option value="<?= $d['departement'] ?>" <?= $filtre_dept === $d['departement'] ? 'selected' : '' ?>>
                            <?= fdb_h($d['departement'] . ' - ' . ($d['nom'] ?: '?')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <select name="dispo" class="form-select" style="width: 130px;">
                    <option value="">Tous les jours</option>
                    <option value="mercredi" <?= $filtre_dispo === 'mercredi' ? 'selected' : '' ?>>Mercredi</option>
                    <option value="jeudi" <?= $filtre_dispo === 'jeudi' ? 'selected' : '' ?>>Jeudi</option>
                    <option value="vendredi" <?= $filtre_dispo === 'vendredi' ? 'selected' : '' ?>>Vendredi</option>
                    <option value="samedi" <?= $filtre_dispo === 'samedi' ? 'selected' : '' ?>>Samedi</option>
                    <option value="dimanche" <?= $filtre_dispo === 'dimanche' ? 'selected' : '' ?>>Dimanche</option>
                </select>
            </div>
            <button type="submit" class="fdb-btn fdb-btn-primary">
                <i class="bi bi-search"></i> Filtrer
            </button>
            <?php if ($filtre_source || $filtre_dept || $filtre_dispo || $filtre_search): ?>
                <a href="index.php" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x"></i> Reset
                </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Liste des participants -->
<div class="fdb-card">
    <div class="fdb-card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h2 class="fdb-card-title">
            <i class="bi bi-people"></i>
            Participants (<?= count($participants) ?>)
        </h2>
        <a href="export.php" class="fdb-btn fdb-btn-sm fdb-btn-outline">
            <i class="bi bi-download"></i> Exporter
        </a>
    </div>
    <div class="fdb-card-body" style="padding: 0;">
        <?php if (empty($participants)): ?>
            <div class="fdb-empty-state">
                <i class="bi bi-inbox"></i>
                <p>Aucun participant trouvé.</p>
                <p style="font-size: 13px;">
                    <a href="../sql/generer_participants.php">Générer les participants</a> depuis les données existantes.
                </p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="fdb-table">
                    <thead>
                        <tr>
                            <th>Dpt</th>
                            <th>Source</th>
                            <th>Nom</th>
                            <th>Prénom</th>
                            <th style="text-align: center;">Mer</th>
                            <th style="text-align: center;">Jeu</th>
                            <th style="text-align: center;">Ven</th>
                            <th style="text-align: center;">Sam</th>
                            <th style="text-align: center;">Dim</th>
                            <th>Compétences</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $current_dept = null;
                        foreach ($participants as $p):
                            $new_dept = $p['departement'] !== $current_dept;
                            $current_dept = $p['departement'];
                        ?>
                            <?php if ($new_dept && !$filtre_dept): ?>
                                <tr class="dept-header">
                                    <td colspan="11">
                                        <strong><?= fdb_h($p['departement']) ?></strong> - <?= fdb_h($p['departement_nom'] ?: 'Non défini') ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <td>
                                    <span class="dept-badge"><?= fdb_h($p['departement']) ?></span>
                                </td>
                                <td>
                                    <?php if ($p['source_type'] === 'pc64'): ?>
                                        <span class="source-badge pc64">PC64</span>
                                    <?php else: ?>
                                        <span class="source-badge renfort">Renfort</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= fdb_h($p['nom']) ?></strong>
                                    <?php if ($p['est_chef_detachement']): ?>
                                        <i class="bi bi-star-fill" style="color: var(--fdb-warning); font-size: 12px;" title="Chef de détachement"></i>
                                    <?php endif; ?>
                                    <?php if ($p['volontaire_vac']): ?>
                                        <span title="Volontaire arène">🐮</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= fdb_h($p['prenom']) ?></td>
                                <td style="text-align: center;">
                                    <?= $p['dispo_mercredi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $p['dispo_jeudi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $p['dispo_vendredi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $p['dispo_samedi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $p['dispo_dimanche'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td>
                                    <?php if ($p['competences']): ?>
                                        <span class="comp-pills"><?= fdb_h($p['competences']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="detail.php?id=<?= $p['id'] ?>" class="btn-view" title="Voir la fiche">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    .text-success { color: var(--fdb-success); }
    .text-muted { color: var(--fdb-text-muted); }

    .fdb-table {
        width: 100%;
        border-collapse: collapse;
    }
    .fdb-table th, .fdb-table td {
        padding: 10px 12px;
        border-bottom: 1px solid var(--fdb-border);
        font-size: 13px;
    }
    .fdb-table th {
        background: rgba(0,0,0,0.2);
        font-weight: 600;
        text-align: left;
    }
    .fdb-table tbody tr:hover {
        background: var(--fdb-hover);
    }

    .dept-header {
        background: var(--fdb-bg) !important;
    }
    .dept-header td {
        padding: 8px 12px;
        font-size: 12px;
        color: var(--fdb-primary-light);
    }

    .dept-badge {
        display: inline-block;
        padding: 2px 8px;
        background: var(--fdb-primary);
        color: white;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 600;
    }

    .source-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 10px;
        font-weight: 600;
        text-transform: uppercase;
    }
    .source-badge.pc64 {
        background: #ddd6fe;
        color: #5b21b6;
    }
    .source-badge.renfort {
        background: #cffafe;
        color: #0e7490;
    }

    .comp-pills {
        display: inline-block;
        font-size: 11px;
        color: var(--fdb-text-muted);
        max-width: 150px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .btn-view {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 6px;
        background: var(--fdb-bg);
        border: 1px solid var(--fdb-border);
        color: var(--fdb-text);
        text-decoration: none;
        transition: all 0.2s;
    }
    .btn-view:hover {
        background: var(--fdb-primary);
        border-color: var(--fdb-primary);
        color: white;
    }
</style>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
