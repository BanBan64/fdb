<?php
/**
 * FDB - Fetes de Bayonne - Liste des Inscriptions
 * Page admin pour gerer les demandes d'inscription
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

// Verifier permission
if (!fdb_has_permission('inscriptions')) {
    fdb_set_flash("Vous n'avez pas la permission d'acceder aux inscriptions.", 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$edition = fdb_require_edition();
$base_url = fdb_base_url();
$edition_id = $edition['id'];

// Filtres
$filter_statut = $_GET['statut'] ?? '';
$filter_departement = $_GET['departement'] ?? '';

// Construire la requete
$where = ["i.edition_id = ?"];
$params = [$edition_id];

if (!empty($filter_statut)) {
    $where[] = "i.statut = ?";
    $params[] = $filter_statut;
}

if (!empty($filter_departement)) {
    $where[] = "i.departement_code = ?";
    $params[] = $filter_departement;
}

$where_clause = implode(' AND ', $where);

// Recuperer les inscriptions
$inscriptions = db_fetch_all("
    SELECT i.*,
           d.nom AS departement_nom,
           (SELECT COUNT(*) FROM fdb_inscription_benevoles WHERE inscription_id = i.id) AS nb_benevoles
    FROM fdb_inscriptions i
    LEFT JOIN fdb_departements d ON i.departement_code = d.code
    WHERE {$where_clause}
    ORDER BY i.date_soumission DESC
", $params);

// Stats
$stats = db_fetch_one("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN statut = 'EN_ATTENTE' THEN 1 ELSE 0 END) AS en_attente,
        SUM(CASE WHEN statut = 'VALIDEE' THEN 1 ELSE 0 END) AS validees,
        SUM(CASE WHEN statut = 'REFUSEE' THEN 1 ELSE 0 END) AS refusees
    FROM fdb_inscriptions
    WHERE edition_id = ?
", [$edition_id]);

// Departements pour le filtre
$departements = db_fetch_all("SELECT * FROM fdb_departements ORDER BY nom");

// Contenu de la page
ob_start();
?>

<!-- Stats -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 16px;">
                <div style="font-size: 28px; font-weight: 700; color: var(--fdb-warning);">
                    <?= $stats['en_attente'] ?? 0 ?>
                </div>
                <div style="font-size: 12px; color: var(--fdb-text-muted);">En attente</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 16px;">
                <div style="font-size: 28px; font-weight: 700; color: var(--fdb-success);">
                    <?= $stats['validees'] ?? 0 ?>
                </div>
                <div style="font-size: 12px; color: var(--fdb-text-muted);">Validees</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 16px;">
                <div style="font-size: 28px; font-weight: 700; color: var(--fdb-danger);">
                    <?= $stats['refusees'] ?? 0 ?>
                </div>
                <div style="font-size: 12px; color: var(--fdb-text-muted);">Refusees</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="fdb-card">
            <div class="fdb-card-body" style="text-align: center; padding: 16px;">
                <div style="font-size: 28px; font-weight: 700; color: var(--fdb-primary-light);">
                    <?= $stats['total'] ?? 0 ?>
                </div>
                <div style="font-size: 12px; color: var(--fdb-text-muted);">Total</div>
            </div>
        </div>
    </div>
</div>

<!-- Liste -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-inbox me-2"></i>Inscriptions
        </h3>
        <a href="<?= $base_url ?>/inscriptions/formulaire.php" target="_blank" class="fdb-btn fdb-btn-outline fdb-btn-sm">
            <i class="bi bi-link-45deg"></i> Lien formulaire
        </a>
    </div>
    <div class="fdb-card-body">
        <!-- Filtres -->
        <form method="get" class="row g-3 mb-4">
            <div class="col-md-3">
                <select name="statut" class="form-select">
                    <option value="">Tous les statuts</option>
                    <option value="EN_ATTENTE" <?= $filter_statut === 'EN_ATTENTE' ? 'selected' : '' ?>>En attente</option>
                    <option value="VALIDEE" <?= $filter_statut === 'VALIDEE' ? 'selected' : '' ?>>Validee</option>
                    <option value="REFUSEE" <?= $filter_statut === 'REFUSEE' ? 'selected' : '' ?>>Refusee</option>
                </select>
            </div>
            <div class="col-md-3">
                <select name="departement" class="form-select">
                    <option value="">Tous les departements</option>
                    <?php foreach ($departements as $dept): ?>
                        <option value="<?= fdb_h($dept['code']) ?>" <?= $filter_departement === $dept['code'] ? 'selected' : '' ?>>
                            <?= fdb_h($dept['code'] . ' - ' . $dept['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-funnel"></i> Filtrer
                </button>
                <?php if (!empty($filter_statut) || !empty($filter_departement)): ?>
                    <a href="<?= $base_url ?>/inscriptions/" class="fdb-btn fdb-btn-outline">
                        <i class="bi bi-x"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($inscriptions)): ?>
            <div class="fdb-empty-state">
                <i class="bi bi-inbox"></i>
                <h3>Aucune inscription</h3>
                <p class="text-muted">Aucune demande d'inscription pour le moment.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="fdb-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Departement</th>
                            <th>Demandeur</th>
                            <th>Benevoles</th>
                            <th>Vehicules</th>
                            <th>Statut</th>
                            <th style="width: 100px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inscriptions as $insc): ?>
                            <tr>
                                <td>
                                    <span style="font-size: 13px;">
                                        <?= fdb_formatDateFr($insc['date_soumission']) ?>
                                    </span>
                                    <br>
                                    <span style="font-size: 11px; color: var(--fdb-text-muted);">
                                        <?= date('H:i', strtotime($insc['date_soumission'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="fdb-badge fdb-badge-info">
                                        <?= fdb_h($insc['departement_code']) ?>
                                    </span>
                                    <?= fdb_h($insc['departement_nom']) ?>
                                </td>
                                <td>
                                    <strong><?= fdb_h($insc['nom_demandeur']) ?></strong>
                                    <br>
                                    <span style="font-size: 12px; color: var(--fdb-text-muted);">
                                        <?= fdb_h($insc['email_demandeur']) ?>
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <span class="fdb-badge fdb-badge-secondary">
                                        <?= $insc['nb_benevoles'] ?>
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <?php
                                    $vehicules = [];
                                    if ($insc['nb_vps'] > 0) $vehicules[] = $insc['nb_vps'] . ' VPS';
                                    if ($insc['nb_vtp'] > 0) $vehicules[] = $insc['nb_vtp'] . ' VTP';
                                    if ($insc['nb_autres_vehicules'] > 0) $vehicules[] = $insc['nb_autres_vehicules'] . ' autres';
                                    echo !empty($vehicules) ? fdb_h(implode(', ', $vehicules)) : '-';
                                    ?>
                                </td>
                                <td>
                                    <?= fdb_getBadgeStatutInscription($insc['statut']) ?>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <a href="<?= $base_url ?>/inscriptions/voir.php?id=<?= $insc['id'] ?>"
                                           class="fdb-btn fdb-btn-outline fdb-btn-sm" title="Voir">
                                            <i class="bi bi-eye"></i>
                                        </a>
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
$page_title = "Inscriptions";
$breadcrumb = [
    ['label' => 'Inscriptions']
];

require_once FDB_ROOT . '/includes/layout.php';
