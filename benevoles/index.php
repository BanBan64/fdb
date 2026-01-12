<?php
/**
 * FDB - Liste des bénévoles
 * Vue d'ensemble des bénévoles inscrits
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

fdb_require_login();

$page_title = 'Bénévoles';
$breadcrumb = [['label' => 'Bénévoles']];
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Filtres
$filtre_dept = $_GET['dept'] ?? '';
$filtre_dispo = $_GET['dispo'] ?? '';
$filtre_search = trim($_GET['q'] ?? '');

// Construire la requête
$where = ["b.edition_id = ?"];
$params = [$edition_id];

if ($filtre_dept) {
    $where[] = "b.departement = ?";
    $params[] = $filtre_dept;
}

if ($filtre_dispo) {
    $where[] = "b.dispo_$filtre_dispo = 1";
}

if ($filtre_search) {
    $where[] = "(b.nom LIKE ? OR b.prenom LIKE ?)";
    $params[] = "%$filtre_search%";
    $params[] = "%$filtre_search%";
}

$where_sql = implode(" AND ", $where);

// Récupérer les bénévoles
$benevoles = db_fetch_all("
    SELECT b.*, d.nom as departement_nom,
           (SELECT GROUP_CONCAT(c.code SEPARATOR ', ')
            FROM fdb_benevole_competences bc
            JOIN fdb_competences c ON c.id = bc.competence_id
            WHERE bc.benevole_id = b.id
            ORDER BY c.niveau_hierarchique) as competences
    FROM fdb_benevoles b
    LEFT JOIN fdb_departements d ON d.code = b.departement
    WHERE $where_sql
    ORDER BY b.departement, b.nom, b.prenom
", $params);

// Statistiques
$stats = db_fetch("
    SELECT
        COUNT(*) as total,
        SUM(dispo_mercredi) as dispo_mer,
        SUM(dispo_jeudi) as dispo_jeu,
        SUM(dispo_vendredi) as dispo_ven,
        SUM(dispo_samedi) as dispo_sam,
        SUM(dispo_dimanche) as dispo_dim,
        SUM(volontaire_vac) as volontaires_arene,
        COUNT(DISTINCT departement) as nb_departements
    FROM fdb_benevoles
    WHERE edition_id = ?
", [$edition_id]);

// Départements pour le filtre
$departements = db_fetch_all("
    SELECT DISTINCT b.departement, d.nom
    FROM fdb_benevoles b
    LEFT JOIN fdb_departements d ON d.code = b.departement
    WHERE b.edition_id = ?
    ORDER BY b.departement
", [$edition_id]);

ob_start();
?>

<!-- Statistiques -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(100px, 1fr)); gap: 12px; margin-bottom: 24px;">
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: var(--fdb-primary-light);"><?= $stats['total'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">Bénévoles</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: #17a2b8;"><?= $stats['nb_departements'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">Départements</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 16px;">
            <div style="font-size: 28px; font-weight: 700; color: var(--fdb-warning);"><?= $stats['volontaires_arene'] ?? 0 ?></div>
            <div style="font-size: 11px; color: var(--fdb-text-muted);">🐮 Arène</div>
        </div>
    </div>
</div>

<!-- Filtres -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body">
        <form method="get" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
            <div>
                <input type="text" name="q" class="form-control" placeholder="Rechercher un nom..."
                       value="<?= fdb_h($filtre_search) ?>" style="width: 200px;">
            </div>
            <div>
                <select name="dept" class="form-select" style="width: 180px;">
                    <option value="">Tous les départements</option>
                    <?php foreach ($departements as $d): ?>
                        <option value="<?= $d['departement'] ?>" <?= $filtre_dept === $d['departement'] ? 'selected' : '' ?>>
                            <?= fdb_h($d['departement'] . ' - ' . $d['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <select name="dispo" class="form-select" style="width: 150px;">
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
            <?php if ($filtre_dept || $filtre_dispo || $filtre_search): ?>
                <a href="index.php" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x"></i> Réinitialiser
                </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Liste des bénévoles -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h2 class="fdb-card-title">
            <i class="bi bi-people"></i>
            Bénévoles (<?= count($benevoles) ?>)
        </h2>
    </div>
    <div class="fdb-card-body" style="padding: 0;">
        <?php if (empty($benevoles)): ?>
            <div class="fdb-empty-state">
                <i class="bi bi-inbox"></i>
                <p>Aucun bénévole trouvé.</p>
                <p style="font-size: 13px;">Les bénévoles sont créés automatiquement lors de la validation des pré-inscriptions.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="fdb-table">
                    <thead>
                        <tr>
                            <th>Dpt</th>
                            <th>Nom</th>
                            <th>Prénom</th>
                            <th style="text-align: center;">Mer</th>
                            <th style="text-align: center;">Jeu</th>
                            <th style="text-align: center;">Ven</th>
                            <th style="text-align: center;">Sam</th>
                            <th style="text-align: center;">Dim</th>
                            <th style="text-align: center;">🐮</th>
                            <th>Compétences</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $current_dept = null;
                        foreach ($benevoles as $b):
                            $new_dept = $b['departement'] !== $current_dept;
                            $current_dept = $b['departement'];
                        ?>
                            <?php if ($new_dept && !$filtre_dept): ?>
                                <tr class="dept-header">
                                    <td colspan="11">
                                        <strong><?= fdb_h($b['departement']) ?></strong> - <?= fdb_h($b['departement_nom']) ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <td>
                                    <span class="dept-badge"><?= fdb_h($b['departement']) ?></span>
                                </td>
                                <td>
                                    <strong><?= fdb_h($b['nom']) ?></strong>
                                    <?php if ($b['est_chef_detachement']): ?>
                                        <i class="bi bi-star-fill" style="color: var(--fdb-warning); font-size: 12px;" title="Chef de détachement"></i>
                                    <?php endif; ?>
                                </td>
                                <td><?= fdb_h($b['prenom']) ?></td>
                                <td style="text-align: center;">
                                    <?= $b['dispo_mercredi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $b['dispo_jeudi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $b['dispo_vendredi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $b['dispo_samedi'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $b['dispo_dimanche'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $b['volontaire_vac'] ? '🐮' : '' ?>
                                </td>
                                <td>
                                    <?php if ($b['competences']): ?>
                                        <span class="comp-pills"><?= fdb_h($b['competences']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="detail.php?id=<?= $b['id'] ?>" class="btn-view" title="Voir la fiche">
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

    .comp-pills {
        display: inline-block;
        font-size: 11px;
        color: var(--fdb-text-muted);
        max-width: 200px;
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
