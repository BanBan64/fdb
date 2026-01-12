<?php
/**
 * FDB - Fetes de Bayonne - Vue Grille Planning Jours
 * Affiche les DPS de jour groupes par categorie
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once FDB_ROOT . '/functions_planning.php';

fdb_require_login();

if (!fdb_has_permission('read')) {
    fdb_set_flash("Acces refuse.", 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$edition = fdb_require_edition();
$base_url = fdb_base_url();
$edition_id = $edition['id'];
$can_edit = fdb_has_permission('write');

// Recuperer les DPS jour groupes par categorie
$categories = fdb_getDpsJoursParCategorie($edition_id);

if (empty($categories)) {
    fdb_set_flash("Aucun DPS de jour configure pour cette edition.", 'warning');
}

// Calculer stats globales
$total_postes = 0;
$total_pourvus = 0;
$total_dps = 0;
foreach ($categories as $cat => $dps_list) {
    $total_dps += count($dps_list);
    foreach ($dps_list as $d) {
        $total_postes += $d['total_postes'];
        $total_pourvus += $d['postes_pourvus'];
    }
}
$taux_global = $total_postes > 0 ? round($total_pourvus * 100 / $total_postes) : 0;

// Construire la grille complete
$grille = fdb_getGrillePlanningJours($edition_id);

ob_start();
?>

<style>
.grille-container {
    overflow-x: auto;
    margin: 0 -16px;
    padding: 0 16px;
}

.grille-jours {
    width: 100%;
    min-width: 700px;
    border-collapse: collapse;
    font-size: 12px;
}

.grille-jours th,
.grille-jours td {
    border: 1px solid var(--fdb-border);
    padding: 6px 8px;
    vertical-align: middle;
}

.grille-jours thead th {
    background: var(--fdb-primary);
    color: white;
    font-weight: 600;
    text-align: center;
    position: sticky;
    top: 0;
    z-index: 10;
}

.grille-jours .col-poste {
    width: 200px;
    min-width: 200px;
}

.grille-jours .col-dps {
    width: 130px;
    min-width: 130px;
    text-align: center;
}

.cell-vide {
    background: rgba(255, 193, 7, 0.1);
    color: var(--fdb-text-muted);
    cursor: pointer;
    transition: all 0.2s;
}

.cell-vide:hover {
    background: rgba(255, 193, 7, 0.3);
}

.cell-affecte {
    background: rgba(40, 167, 69, 0.1);
}

.cell-affecte a {
    color: var(--fdb-text);
    text-decoration: none;
    display: block;
}

.cell-affecte a:hover {
    color: var(--fdb-primary-light);
}

.badge-dept {
    display: inline-block;
    padding: 1px 4px;
    border-radius: 3px;
    font-size: 10px;
    font-weight: 600;
    margin-left: 4px;
}

.badge-competence {
    display: inline-block;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 10px;
    background: var(--fdb-primary);
    color: white;
    margin-left: 4px;
}

.stats-bar {
    display: flex;
    gap: 24px;
    margin-bottom: 16px;
    flex-wrap: wrap;
}

.stat-item {
    display: flex;
    align-items: center;
    gap: 8px;
}

.stat-value {
    font-size: 24px;
    font-weight: 700;
}

.stat-label {
    font-size: 12px;
    color: var(--fdb-text-muted);
}

.dps-header {
    display: flex;
    flex-direction: column;
    align-items: center;
}

.dps-date {
    font-size: 10px;
    font-weight: 400;
    opacity: 0.8;
}

.dps-heures {
    font-size: 9px;
    opacity: 0.7;
}

.progress-bar {
    height: 4px;
    background: var(--fdb-border);
    border-radius: 2px;
    margin-top: 4px;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: var(--fdb-success);
    transition: width 0.3s;
}

/* Categories accordion */
.categorie-section {
    margin-bottom: 16px;
}

.categorie-header {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 8px 8px 0 0;
    padding: 12px 16px;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 12px;
    transition: background 0.2s;
}

.categorie-header:hover {
    background: var(--fdb-bg);
}

.categorie-header.collapsed {
    border-radius: 8px;
}

.categorie-header.collapsed + .categorie-content {
    display: none;
}

.categorie-title {
    font-weight: 600;
    font-size: 14px;
    flex: 1;
}

.categorie-stats {
    display: flex;
    gap: 16px;
    font-size: 12px;
}

.categorie-toggle {
    font-size: 16px;
    transition: transform 0.2s;
}

.categorie-header.collapsed .categorie-toggle {
    transform: rotate(-90deg);
}

.categorie-content {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-top: none;
    border-radius: 0 0 8px 8px;
    overflow: hidden;
}

/* Modal affectation */
.modal-affectation {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.7);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}

.modal-affectation.active {
    display: flex;
}

.modal-content {
    background: var(--fdb-card-bg);
    border-radius: 12px;
    width: 100%;
    max-width: 500px;
    max-height: 80vh;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.modal-header {
    padding: 16px 20px;
    border-bottom: 1px solid var(--fdb-border);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-body {
    padding: 20px;
    overflow-y: auto;
    flex: 1;
}

.benevole-option {
    padding: 10px 12px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    margin-bottom: 8px;
    cursor: pointer;
    transition: all 0.2s;
}

.benevole-option:hover {
    border-color: var(--fdb-primary-light);
    background: rgba(0, 102, 204, 0.1);
}

.benevole-option.selected {
    border-color: var(--fdb-success);
    background: rgba(40, 167, 69, 0.1);
}

.btn-close-modal {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: var(--fdb-text-muted);
}
</style>

<!-- Stats globales -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body">
        <div class="stats-bar">
            <div class="stat-item">
                <div>
                    <div class="stat-value"><?= count($categories) ?></div>
                    <div class="stat-label">Categories</div>
                </div>
            </div>
            <div class="stat-item">
                <div>
                    <div class="stat-value"><?= $total_dps ?></div>
                    <div class="stat-label">DPS Jour</div>
                </div>
            </div>
            <div class="stat-item">
                <div>
                    <div class="stat-value"><?= $total_pourvus ?>/<?= $total_postes ?></div>
                    <div class="stat-label">Postes pourvus</div>
                </div>
            </div>
            <div class="stat-item">
                <div>
                    <div class="stat-value" style="color: <?= $taux_global >= 80 ? 'var(--fdb-success)' : ($taux_global >= 50 ? 'var(--fdb-warning)' : 'var(--fdb-danger)') ?>;">
                        <?= $taux_global ?>%
                    </div>
                    <div class="stat-label">Taux remplissage</div>
                </div>
            </div>
            <div style="flex: 1;"></div>
            <div>
                <a href="<?= $base_url ?>/planning/" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-arrow-left"></i> Retour
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Categories -->
<?php if (empty($categories)): ?>
<div class="fdb-card">
    <div class="fdb-card-body text-center" style="padding: 40px;">
        <i class="bi bi-calendar-x" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
        <p class="mt-3 text-muted">Aucun DPS de jour configure pour cette edition.</p>
        <?php if ($can_edit): ?>
        <a href="<?= $base_url ?>/dps/nouveau.php" class="fdb-btn fdb-btn-primary mt-2">
            <i class="bi bi-plus"></i> Creer un DPS
        </a>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>

<?php foreach ($grille as $categorie => $cat_data): ?>
<?php
$cat_postes = 0;
$cat_pourvus = 0;
foreach ($cat_data['dps'] as $d) {
    $cat_postes += $d['total_postes'];
    $cat_pourvus += $d['postes_pourvus'];
}
$cat_taux = $cat_postes > 0 ? round($cat_pourvus * 100 / $cat_postes) : 0;
?>
<div class="categorie-section">
    <div class="categorie-header" onclick="toggleCategorie(this)">
        <span class="categorie-toggle"><i class="bi bi-chevron-down"></i></span>
        <span class="categorie-title">
            <i class="bi bi-tag me-1"></i><?= fdb_h($categorie) ?>
        </span>
        <div class="categorie-stats">
            <span class="fdb-badge fdb-badge-secondary"><?= count($cat_data['dps']) ?> DPS</span>
            <span class="fdb-badge fdb-badge-<?= $cat_taux >= 80 ? 'success' : ($cat_taux >= 50 ? 'warning' : 'danger') ?>">
                <?= $cat_pourvus ?>/<?= $cat_postes ?> (<?= $cat_taux ?>%)
            </span>
        </div>
    </div>
    <div class="categorie-content">
        <div class="grille-container">
            <table class="grille-jours">
                <thead>
                    <tr>
                        <th class="col-poste">Poste</th>
                        <?php foreach ($cat_data['dps'] as $dps): ?>
                        <th class="col-dps">
                            <div class="dps-header">
                                <span><?= fdb_h(mb_substr($dps['nom'], 0, 18)) ?></span>
                                <span class="dps-date"><?= fdb_formatDateFr($dps['date']) ?></span>
                                <span class="dps-heures"><?= substr($dps['heure_debut'], 0, 5) ?> - <?= substr($dps['heure_fin'], 0, 5) ?></span>
                                <div class="progress-bar" style="width: 50px;">
                                    <?php $pct = $dps['total_postes'] > 0 ? round($dps['postes_pourvus'] * 100 / $dps['total_postes']) : 0; ?>
                                    <div class="progress-fill" style="width: <?= $pct ?>%;"></div>
                                </div>
                            </div>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($cat_data['postes'])): ?>
                    <tr>
                        <td colspan="<?= 1 + count($cat_data['dps']) ?>" class="text-center text-muted" style="padding: 20px;">
                            Aucun poste defini pour ces DPS
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($cat_data['postes'] as $poste_nom => $poste_data): ?>
                    <tr>
                        <td>
                            <?= fdb_h($poste_nom) ?>
                            <?php if (!empty($poste_data['competence_code'])): ?>
                            <span class="badge-competence"><?= $poste_data['competence_code'] ?></span>
                            <?php endif; ?>
                        </td>
                        <?php foreach ($cat_data['dps'] as $dps): ?>
                        <?php
                        $cell = $poste_data['dps'][$dps['id']] ?? null;
                        $has_affectation = $cell && !empty($cell['benevole_id']);
                        ?>
                        <td class="<?= $has_affectation ? 'cell-affecte' : 'cell-vide' ?>"
                            <?php if ($can_edit && $cell): ?>
                            data-poste-id="<?= $cell['poste_id'] ?>"
                            data-dps-id="<?= $dps['id'] ?>"
                            data-jour="<?= fdb_dateToJour($dps['date']) ?>"
                            onclick="openAffectationModal(this)"
                            <?php endif; ?>>
                            <?php if ($has_affectation): ?>
                                <a href="<?= $base_url ?>/benevoles/voir.php?id=<?= $cell['benevole_id'] ?>">
                                    <?= fdb_abregeNom($cell['benevole_nom'], $cell['benevole_prenom']) ?>
                                </a>
                                <?php if ($cell['departement_code']): ?>
                                <span class="badge-dept" style="background: <?= fdb_getDeptColor($cell['departement_code']) ?>; color: white;">
                                    <?= $cell['departement_code'] ?>
                                </span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="opacity: 0.5;">-</span>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php endif; ?>

<!-- Legende -->
<div class="fdb-card mt-4">
    <div class="fdb-card-body">
        <div style="display: flex; gap: 24px; flex-wrap: wrap; font-size: 12px;">
            <div><span style="display: inline-block; width: 12px; height: 12px; background: rgba(40, 167, 69, 0.3); border-radius: 2px; margin-right: 6px;"></span> Poste pourvu</div>
            <div><span style="display: inline-block; width: 12px; height: 12px; background: rgba(255, 193, 7, 0.3); border-radius: 2px; margin-right: 6px;"></span> Poste vacant</div>
            <div style="display: flex; gap: 8px; align-items: center;">
                Departements:
                <?php foreach (['64', '25', '44', '57', '85'] as $d): ?>
                <span class="badge-dept" style="background: <?= fdb_getDeptColor($d) ?>; color: white;"><?= $d ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($can_edit): ?>
<!-- Modal Affectation -->
<div class="modal-affectation" id="modal-affectation">
    <div class="modal-content">
        <div class="modal-header">
            <h4 id="modal-title">Affecter un benevole</h4>
            <button type="button" class="btn-close-modal" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <input type="text" id="search-benevole" class="form-control mb-3" placeholder="Rechercher...">
            <div id="benevoles-list">
                <!-- Liste des benevoles chargee dynamiquement -->
            </div>
        </div>
    </div>
</div>

<script>
let currentPosteId = null;
let currentDpsId = null;

function toggleCategorie(header) {
    header.classList.toggle('collapsed');
}

function openAffectationModal(cell) {
    currentPosteId = cell.dataset.posteId;
    currentDpsId = cell.dataset.dpsId;
    const jour = cell.dataset.jour;

    document.getElementById('modal-title').textContent = 'Affecter un benevole';
    document.getElementById('modal-affectation').classList.add('active');

    // Charger les benevoles disponibles
    loadBenevoles(jour);
}

function closeModal() {
    document.getElementById('modal-affectation').classList.remove('active');
}

function loadBenevoles(jour) {
    fetch('<?= $base_url ?>/planning/api.php?action=benevoles_disponibles&edition_id=<?= $edition_id ?>&jour=' + jour + '&dps_id=' + currentDpsId)
        .then(r => r.json())
        .then(data => {
            const container = document.getElementById('benevoles-list');
            if (data.benevoles && data.benevoles.length > 0) {
                container.innerHTML = data.benevoles.map(b => `
                    <div class="benevole-option" onclick="affecterBenevole(${b.id})">
                        <strong>${b.prenom} ${b.nom}</strong>
                        <span class="badge-dept" style="background: ${getDeptColor(b.departement_code)}; color: white;">${b.departement_code || '?'}</span>
                        ${b.competences ? `<div style="font-size: 11px; color: var(--fdb-text-muted); margin-top: 4px;">${b.competences}</div>` : ''}
                    </div>
                `).join('');
            } else {
                container.innerHTML = '<div style="text-align: center; padding: 20px; color: var(--fdb-text-muted);">Aucun benevole disponible</div>';
            }
        });
}

function affecterBenevole(benevoleId) {
    fetch('<?= $base_url ?>/planning/api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'create',
            poste_id: currentPosteId,
            benevole_id: benevoleId
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Erreur: ' + (data.error || 'Impossible d\'affecter'));
        }
    });
}

function getDeptColor(code) {
    const colors = {
        '64': '#003d7a', '25': '#e74c3c', '26': '#9b59b6', '31': '#e67e22',
        '44': '#1abc9c', '49': '#3498db', '52': '#f39c12', '57': '#2ecc71',
        '58': '#e91e63', '69': '#00bcd4', '77': '#795548', '81': '#ff5722',
        '82': '#607d8b', '85': '#8bc34a', '87': '#673ab7'
    };
    return colors[code] || '#6c757d';
}

// Recherche
document.getElementById('search-benevole').addEventListener('input', function() {
    const search = this.value.toLowerCase();
    document.querySelectorAll('.benevole-option').forEach(opt => {
        const text = opt.textContent.toLowerCase();
        opt.style.display = text.includes(search) ? 'block' : 'none';
    });
});

// Fermer modal avec Echap
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
});
</script>
<?php endif; ?>

<?php
$page_content = ob_get_clean();
$page_title = "Planning Jours - Grille";
$breadcrumb = [
    ['label' => 'Planning', 'url' => $base_url . '/planning/'],
    ['label' => 'Grille Jours']
];

require_once FDB_ROOT . '/includes/layout.php';
