<?php
/**
 * FDB - Fetes de Bayonne - Vue Grille Planning Nuits
 * Affiche les 5 nuits cote a cote comme dans le fichier Excel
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

// Recuperer les nuits
$nuits = fdb_getDpsNuits($edition_id);

if (empty($nuits)) {
    fdb_set_flash("Aucun DPS de nuit configure pour cette edition.", 'warning');
}

// Construire la grille
$grille = fdb_getGrillePlanningNuits($edition_id);

// Ordre des secteurs (comme dans l'Excel)
$ordre_secteurs = [
    'COMMANDEMENT', 'PRM', 'SECTEUR 1', 'SECTEUR 2',
    'EQUIPE LOGISTIQUE', 'VPSP 1', 'VPSP 2', 'VPSP 3', 'VPSP 4',
    'VPSP 5', 'VPSP 6', 'VPSP 7', 'VPSP 8', 'VPSP 9', 'VPSP 10',
    'VPSP 11', 'VPSP 12', 'GENERAL'
];

// Trier les secteurs
$secteurs_ordonnes = [];
foreach ($ordre_secteurs as $s) {
    if (isset($grille['secteurs'][$s])) {
        $secteurs_ordonnes[$s] = $grille['secteurs'][$s];
    }
}
// Ajouter les secteurs non listes
foreach ($grille['secteurs'] as $s => $postes) {
    if (!isset($secteurs_ordonnes[$s])) {
        $secteurs_ordonnes[$s] = $postes;
    }
}

ob_start();
?>

<style>
.grille-container {
    overflow-x: auto;
    margin: 0 -16px;
    padding: 0 16px;
}

.grille-nuits {
    width: 100%;
    min-width: 900px;
    border-collapse: collapse;
    font-size: 12px;
}

.grille-nuits th,
.grille-nuits td {
    border: 1px solid var(--fdb-border);
    padding: 6px 8px;
    vertical-align: middle;
}

.grille-nuits thead th {
    background: var(--fdb-primary);
    color: white;
    font-weight: 600;
    text-align: center;
    position: sticky;
    top: 0;
    z-index: 10;
}

.grille-nuits .col-secteur {
    width: 120px;
    min-width: 120px;
}

.grille-nuits .col-poste {
    width: 180px;
    min-width: 180px;
}

.grille-nuits .col-nuit {
    width: 140px;
    min-width: 140px;
    text-align: center;
}

.secteur-header {
    background: var(--fdb-bg) !important;
    font-weight: 700;
    color: var(--fdb-primary-light);
}

.secteur-header td {
    padding: 10px 8px !important;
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

.nuit-header {
    display: flex;
    flex-direction: column;
    align-items: center;
}

.nuit-date {
    font-size: 10px;
    font-weight: 400;
    opacity: 0.8;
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
                    <div class="stat-value"><?= count($nuits) ?></div>
                    <div class="stat-label">Nuits</div>
                </div>
            </div>
            <?php
            $total_postes = 0;
            $total_pourvus = 0;
            foreach ($nuits as $n) {
                $total_postes += $n['total_postes'];
                $total_pourvus += $n['postes_pourvus'];
            }
            $taux = $total_postes > 0 ? round($total_pourvus * 100 / $total_postes) : 0;
            ?>
            <div class="stat-item">
                <div>
                    <div class="stat-value"><?= $total_pourvus ?>/<?= $total_postes ?></div>
                    <div class="stat-label">Postes pourvus</div>
                </div>
            </div>
            <div class="stat-item">
                <div>
                    <div class="stat-value" style="color: <?= $taux >= 80 ? 'var(--fdb-success)' : ($taux >= 50 ? 'var(--fdb-warning)' : 'var(--fdb-danger)') ?>;">
                        <?= $taux ?>%
                    </div>
                    <div class="stat-label">Taux remplissage</div>
                </div>
            </div>
            <div style="flex: 1;"></div>
            <div>
                <a href="<?= $base_url ?>/planning/" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-arrow-left"></i> Retour
                </a>
                <?php if ($can_edit): ?>
                <a href="<?= $base_url ?>/planning/affecter.php?dps=<?= $nuits[0]['id'] ?? '' ?>" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-plus"></i> Mode detail
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Grille principale -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-grid-3x3 me-2"></i>Planning des Nuits - Edition <?= $edition['annee'] ?>
        </h3>
    </div>
    <div class="fdb-card-body" style="padding: 0;">
        <div class="grille-container">
            <table class="grille-nuits">
                <thead>
                    <tr>
                        <th class="col-secteur">Secteur</th>
                        <th class="col-poste">Poste</th>
                        <?php foreach ($nuits as $i => $nuit): ?>
                        <th class="col-nuit">
                            <div class="nuit-header">
                                <span>NUIT <?= $i + 1 ?></span>
                                <span class="nuit-date"><?= fdb_formatDateFr($nuit['date']) ?></span>
                                <div class="progress-bar" style="width: 60px;">
                                    <?php $pct = $nuit['total_postes'] > 0 ? round($nuit['postes_pourvus'] * 100 / $nuit['total_postes']) : 0; ?>
                                    <div class="progress-fill" style="width: <?= $pct ?>%;"></div>
                                </div>
                            </div>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($secteurs_ordonnes as $secteur => $postes): ?>
                    <!-- En-tete secteur -->
                    <tr class="secteur-header">
                        <td colspan="<?= 2 + count($nuits) ?>">
                            <i class="bi bi-geo-alt me-1"></i><?= fdb_h($secteur) ?>
                            <span class="fdb-badge fdb-badge-secondary ms-2"><?= count($postes) ?> postes</span>
                        </td>
                    </tr>
                    <!-- Postes du secteur -->
                    <?php foreach ($postes as $poste_nom => $poste_data): ?>
                    <tr>
                        <td></td>
                        <td>
                            <?= fdb_h($poste_nom) ?>
                            <?php if (!empty($poste_data['competence_code'])): ?>
                            <span class="badge-competence"><?= $poste_data['competence_code'] ?></span>
                            <?php endif; ?>
                        </td>
                        <?php foreach ($nuits as $nuit): ?>
                        <?php
                        $cell = $poste_data['nuits'][$nuit['id']] ?? null;
                        $has_affectation = $cell && !empty($cell['benevole_id']);
                        ?>
                        <td class="<?= $has_affectation ? 'cell-affecte' : 'cell-vide' ?>"
                            <?php if ($can_edit && $cell): ?>
                            data-poste-id="<?= $cell['poste_id'] ?>"
                            data-dps-id="<?= $nuit['id'] ?>"
                            data-jour="<?= fdb_dateToJour($nuit['date']) ?>"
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
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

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
$page_title = "Planning Nuits - Grille";
$breadcrumb = [
    ['label' => 'Planning', 'url' => $base_url . '/planning/'],
    ['label' => 'Grille Nuits']
];

require_once FDB_ROOT . '/includes/layout.php';
