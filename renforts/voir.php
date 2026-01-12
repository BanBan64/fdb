<?php
/**
 * FDB - Grille récapitulative des Renforts
 * Vue d'ensemble des disponibilités par jour
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

fdb_require_login();

// Variables du layout
$page_title = 'Grille des Renforts';
$breadcrumb = [['label' => 'Renforts', 'url' => 'index.php'], ['label' => 'Grille']];
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Filtre par statut (par défaut : validées seulement)
$statut_filtre = $_GET['statut'] ?? 'valide';

// Récupérer tous les IS avec leurs disponibilités (groupés par inscription)
$where_statut = $statut_filtre !== 'tous' ? "AND r.statut = ?" : "";
$params = [$edition_id];
if ($statut_filtre !== 'tous') $params[] = $statut_filtre;

$inscriptions = db_fetch_all("
    SELECT r.id, r.departement, r.demandeur_prenom, r.demandeur_nom, r.statut, r.nombre_is,
           r.nb_vps, r.nb_vtp, r.nb_autre_vehicule,
           d.nom as departement_nom
    FROM fdb_renforts r
    LEFT JOIN fdb_departements d ON d.code = r.departement
    WHERE r.edition_id = ? $where_statut
    ORDER BY r.departement, r.created_at
", $params);

// Pour chaque inscription, récupérer les IS et disponibilités
foreach ($inscriptions as &$insc) {
    $insc['is_list'] = db_fetch_all("
        SELECT i.id, i.ordre, i.prenom, i.nom, i.volontaire_arene
        FROM fdb_renforts_is i
        WHERE i.renfort_id = ?
        ORDER BY i.ordre
    ", [$insc['id']]);

    foreach ($insc['is_list'] as &$is) {
        $dispos = db_fetch_all("
            SELECT jour, disponible
            FROM fdb_renforts_disponibilites
            WHERE renfort_is_id = ?
        ", [$is['id']]);

        $is['disponibilites'] = [];
        foreach ($dispos as $d) {
            $is['disponibilites'][$d['jour']] = $d['disponible'];
        }
    }
}

// Calculer les totaux par jour
$jours = ['mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
$totaux_jour = [];
foreach ($jours as $j) $totaux_jour[$j] = 0;
$total_arene = 0;

foreach ($inscriptions as $insc) {
    foreach ($insc['is_list'] as $is) {
        foreach ($jours as $j) {
            if (!empty($is['disponibilites'][$j])) {
                $totaux_jour[$j]++;
            }
        }
        if ($is['volontaire_arene']) $total_arene++;
    }
}

// Contenu de la page
ob_start();
?>

<!-- Filtres -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <div style="display: flex; gap: 8px;">
        <a href="?statut=tous" class="fdb-btn fdb-btn-sm <?= $statut_filtre === 'tous' ? 'fdb-btn-primary' : 'fdb-btn-outline' ?>">Tous</a>
        <a href="?statut=nouveau" class="fdb-btn fdb-btn-sm <?= $statut_filtre === 'nouveau' ? 'fdb-btn-primary' : 'fdb-btn-outline' ?>">Nouveaux</a>
        <a href="?statut=valide" class="fdb-btn fdb-btn-sm <?= $statut_filtre === 'valide' ? 'fdb-btn-primary' : 'fdb-btn-outline' ?>">Validés</a>
        <a href="?statut=refuse" class="fdb-btn fdb-btn-sm <?= $statut_filtre === 'refuse' ? 'fdb-btn-primary' : 'fdb-btn-outline' ?>">Refusés</a>
    </div>
    <div>
        <a href="index.php" class="fdb-btn fdb-btn-outline fdb-btn-sm">
            <i class="bi bi-list"></i> Liste
        </a>
    </div>
</div>

<!-- Totaux par jour -->
<div class="fdb-card mb-4">
    <div class="fdb-card-header">
        <h2 class="fdb-card-title"><i class="bi bi-bar-chart"></i> Totaux par jour</h2>
    </div>
    <div class="fdb-card-body">
        <div style="display: flex; gap: 24px; justify-content: center;">
            <?php
            $jours_labels = ['mercredi' => 'Mer', 'jeudi' => 'Jeu', 'vendredi' => 'Ven', 'samedi' => 'Sam', 'dimanche' => 'Dim'];
            foreach ($jours_labels as $code => $label):
            ?>
                <div style="text-align: center;">
                    <div style="font-size: 28px; font-weight: 700; color: var(--fdb-primary-light);"><?= $totaux_jour[$code] ?></div>
                    <div style="font-size: 13px; color: var(--fdb-text-muted);"><?= $label ?></div>
                </div>
            <?php endforeach; ?>
            <div style="text-align: center; border-left: 1px solid var(--fdb-border); padding-left: 24px;">
                <div style="font-size: 28px; font-weight: 700; color: var(--fdb-warning);"><?= $total_arene ?></div>
                <div style="font-size: 13px; color: var(--fdb-text-muted);">Arène</div>
            </div>
        </div>
    </div>
</div>

<!-- Grille détaillée -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h2 class="fdb-card-title"><i class="bi bi-table"></i> Grille des disponibilités</h2>
    </div>
    <div class="fdb-card-body" style="padding: 0;">
        <?php if (empty($inscriptions)): ?>
            <div class="fdb-empty-state">
                <i class="bi bi-inbox"></i>
                <p>Aucune inscription à afficher.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="fdb-table">
                    <thead>
                        <tr>
                            <th style="min-width: 80px;">Dept</th>
                            <th>IS</th>
                            <th style="text-align: center; width: 60px;">Mer</th>
                            <th style="text-align: center; width: 60px;">Jeu</th>
                            <th style="text-align: center; width: 60px;">Ven</th>
                            <th style="text-align: center; width: 60px;">Sam</th>
                            <th style="text-align: center; width: 60px;">Dim</th>
                            <th style="text-align: center; width: 60px;">Arène</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inscriptions as $insc): ?>
                            <?php
                            $statut_class = ['nouveau' => 'warning', 'valide' => 'success', 'refuse' => 'danger'];
                            $row_count = count($insc['is_list']);
                            $first = true;
                            ?>
                            <?php foreach ($insc['is_list'] as $is): ?>
                                <tr style="<?= $insc['statut'] === 'refuse' ? 'opacity: 0.5;' : '' ?>">
                                    <?php if ($first): ?>
                                        <td rowspan="<?= $row_count ?>" style="vertical-align: middle; border-right: 2px solid var(--fdb-border);">
                                            <strong style="font-size: 18px;"><?= fdb_h($insc['departement']) ?></strong>
                                            <br>
                                            <span style="font-size: 11px; color: var(--fdb-text-muted);"><?= fdb_h($insc['departement_nom']) ?></span>
                                            <br>
                                            <span class="fdb-badge fdb-badge-<?= $statut_class[$insc['statut']] ?>" style="font-size: 10px; margin-top: 4px;">
                                                <?= ucfirst($insc['statut']) ?>
                                            </span>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <?php if ($is['ordre'] === 1): ?>
                                            <span style="color: var(--fdb-primary-light); font-weight: 600;">
                                                <i class="bi bi-star-fill" style="font-size: 10px;"></i>
                                            </span>
                                        <?php endif; ?>
                                        <?= fdb_h($is['prenom'] . ' ' . $is['nom']) ?>
                                    </td>
                                    <?php foreach ($jours as $jour): ?>
                                        <td style="text-align: center;">
                                            <?php if (!empty($is['disponibilites'][$jour])): ?>
                                                <i class="bi bi-check-circle-fill" style="color: var(--fdb-success); font-size: 18px;"></i>
                                            <?php else: ?>
                                                <span style="color: #444;">-</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td style="text-align: center;">
                                        <?php if ($is['volontaire_arene']): ?>
                                            <i class="bi bi-check-circle-fill" style="color: var(--fdb-warning); font-size: 18px;"></i>
                                        <?php else: ?>
                                            <span style="color: #444;">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php $first = false; ?>
                            <?php endforeach; ?>
                            <!-- Ligne séparatrice entre inscriptions -->
                            <tr style="height: 4px; background: var(--fdb-bg);">
                                <td colspan="8" style="padding: 0; border: none;"></td>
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
