<?php
/**
 * FDB - Fêtes de Bayonne - Affecter bénévoles a un DPS
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/planning/');
    exit;
}

$base_url = fdb_base_url();

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer le DPS (doit appartenir a l'édition courante)
if (!isset($_GET['dps'])) {
    header('Location: ' . $base_url . '/planning/');
    exit;
}

$dps = db_fetch_one("
    SELECT d.*, e.annee
    FROM fdb_dps d
    JOIN fdb_editions e ON d.edition_id = e.id
    WHERE d.id = ? AND d.edition_id = ?
", [(int)$_GET['dps'], $edition_id]);

if (!$dps) {
    fdb_set_flash('DPS non trouve', 'error');
    header('Location: ' . $base_url . '/planning/');
    exit;
}

// Postes du DPS
$postes = db_fetch_all("
    SELECT p.*,
           c.code AS compétence_code,
           a.id AS affectation_id,
           b.id AS benevole_id,
           b.nom AS bénévole_nom,
           b.prenom AS bénévole_prenom,
           b.departement_code AS bénévole_dept
    FROM fdb_postes p
    LEFT JOIN fdb_competences c ON p.compétence_requise_id = c.id
    LEFT JOIN fdb_affectations a ON p.id = a.poste_id
    LEFT JOIN fdb_benevoles b ON a.benevole_id = b.id
    WHERE p.dps_id = ?
    ORDER BY p.ordre_affichage, p.id
", [$dps['id']]);

// Bénévoles disponibles (actifs, de cette édition, pas deja affectes a ce DPS)
$benevoles = db_fetch_all("
    SELECT b.*,
           d.nom AS département_nom,
           GROUP_CONCAT(c.code ORDER BY c.ordre_affichage SEPARATOR ', ') AS compétences,
           TIMESTAMPDIFF(YEAR, b.date_naissance, CURDATE()) AS age
    FROM fdb_benevoles b
    LEFT JOIN fdb_departements d ON b.departement_code = d.code
    LEFT JOIN fdb_benevole_competences bc ON b.id = bc.benevole_id
    LEFT JOIN fdb_competences c ON bc.competence_id = c.id
    WHERE b.actif = 1 AND b.edition_id = ?
    AND b.id NOT IN (
        SELECT a.benevole_id FROM fdb_affectations a
        JOIN fdb_postes p ON a.poste_id = p.id
        WHERE p.dps_id = ?
    )
    GROUP BY b.id
    ORDER BY b.departement_code, b.nom, b.prenom
", [$edition_id, $dps['id']]);

// Grouper par secteur
$postes_by_secteur = [];
foreach ($postes as $p) {
    $secteur = $p['secteur'] ?: 'GENERAL';
    if (!isset($postes_by_secteur[$secteur])) {
        $postes_by_secteur[$secteur] = [];
    }
    $postes_by_secteur[$secteur][] = $p;
}

$page_title = 'Affectations - ' . $dps['nom'];
$breadcrumb = [
    ['label' => 'Planning', 'url' => $base_url . '/planning/'],
    ['label' => $dps['nom'], 'url' => $base_url . '/dps/voir.php?id=' . $dps['id']],
    ['label' => 'Affectations']
];

ob_start();
?>

<style>
.affectation-container {
    display: grid;
    grid-template-columns: 1fr 350px;
    gap: 24px;
    min-height: 600px;
}

.poste-slot {
    background: var(--fdb-dark-bg);
    border: 2px dashed var(--fdb-border);
    border-radius: 8px;
    padding: 12px;
    min-height: 60px;
    transition: all 0.2s;
    cursor: pointer;
}

.poste-slot.occupied {
    border-style: solid;
    border-color: var(--fdb-success);
    background: rgba(40, 167, 69, 0.1);
}

.poste-slot.drag-over {
    border-color: var(--fdb-blue);
    background: rgba(0, 102, 204, 0.2);
}

.bénévole-card {
    background: var(--fdb-dark-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    padding: 10px 12px;
    margin-bottom: 8px;
    cursor: grab;
    transition: all 0.2s;
}

.bénévole-card:hover {
    border-color: var(--fdb-blue);
    transform: translateX(4px);
}

.bénévole-card.dragging {
    opacity: 0.5;
    cursor: grabbing;
}

.bénévole-list {
    max-height: calc(100vh - 300px);
    overflow-y: auto;
    padding-right: 8px;
}

.bénévole-assigned {
    display: flex;
    align-items: center;
    gap: 8px;
}

.btn-remove-affectation {
    background: var(--fdb-danger);
    border: none;
    color: white;
    width: 24px;
    height: 24px;
    border-radius: 4px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
}

.btn-remove-affectation:hover {
    background: #c82333;
}
</style>

<!-- Info DPS -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body" style="display: flex; align-items: center; justify-content: space-between;">
        <div>
            <h2 style="margin: 0; font-size: 20px;">
                <span class="fdb-badge fdb-badge-<?php echo $dps['type'] === 'NUIT' ? 'info' : 'warning'; ?> me-2">
                    <?php echo $dps['type']; ?>
                </span>
                <?php echo fdb_h($dps['nom']); ?>
            </h2>
            <p style="margin: 8px 0 0; color: var(--fdb-text-muted);">
                <?php echo fdb_formatDateFr($dps['date']); ?> |
                <?php echo substr($dps['heure_debut'], 0, 5); ?> - <?php echo substr($dps['heure_fin'], 0, 5); ?>
            </p>
        </div>
        <div>
            <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>" class="fdb-btn fdb-btn-outline">
                <i class="bi bi-arrow-left me-1"></i> Retour au DPS
            </a>
        </div>
    </div>
</div>

<div class="affectation-container">
    <!-- Postes -->
    <div>
        <?php foreach ($postes_by_secteur as $secteur => $secteur_postes): ?>
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-geo-alt me-2"></i><?php echo fdb_h($secteur); ?>
                    <span class="fdb-badge fdb-badge-secondary ms-2"><?php echo count($secteur_postes); ?></span>
                </h3>
            </div>
            <div class="fdb-card-body">
                <div class="row g-3">
                    <?php foreach ($secteur_postes as $p): ?>
                    <div class="col-md-6">
                        <div class="poste-slot <?php echo $p['benevole_id'] ? 'occupied' : ''; ?>"
                             data-poste-id="<?php echo $p['id']; ?>"
                             data-compétence="<?php echo fdb_h($p['compétence_code']); ?>"
                             data-permis-vps="<?php echo $p['necessite_permis_vps']; ?>"
                             data-volontaire-vac="<?php echo $p['necessite_volontaire_vac']; ?>">

                            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 8px;">
                                <div>
                                    <strong style="font-size: 14px;"><?php echo fdb_h($p['nom']); ?></strong>
                                    <?php if ($p['compétence_code']): ?>
                                    <span class="fdb-badge fdb-badge-info ms-1"><?php echo $p['compétence_code']; ?></span>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <?php if ($p['necessite_permis_vps']): ?>
                                    <span class="fdb-badge fdb-badge-success">P.VPS</span>
                                    <?php endif; ?>
                                    <?php if ($p['necessite_volontaire_vac']): ?>
                                    <span class="fdb-badge fdb-badge-warning">VAC</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if ($p['benevole_id']): ?>
                            <div class="bénévole-assigned">
                                <div style="flex: 1;">
                                    <a href="<?php echo $base_url; ?>/benevoles/voir.php?id=<?php echo $p['benevole_id']; ?>">
                                        <?php echo fdb_h($p['bénévole_prenom'] . ' ' . $p['bénévole_nom']); ?>
                                    </a>
                                    <?php if ($p['bénévole_dept']): ?>
                                    <span class="fdb-badge fdb-badge-secondary ms-1"><?php echo $p['bénévole_dept']; ?></span>
                                    <?php endif; ?>
                                </div>
                                <button type="button" class="btn-remove-affectation"
                                        onclick="removeAffectation(<?php echo $p['affectation_id']; ?>, <?php echo $p['id']; ?>)"
                                        title="Retirer">
                                    <i class="bi bi-x"></i>
                                </button>
                            </div>
                            <?php else: ?>
                            <div style="color: var(--fdb-text-muted); font-size: 13px; text-align: center; padding: 8px 0;">
                                <i class="bi bi-person-plus me-1"></i> Glissez un bénévole ici
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Liste bénévoles -->
    <div>
        <div class="fdb-card" style="position: sticky; top: 20px;">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-people me-2"></i>Bénévoles
                    <span class="fdb-badge fdb-badge-info ms-2"><?php echo count($benevoles); ?></span>
                </h3>
            </div>
            <div class="fdb-card-body">
                <input type="text" id="search-bénévole" class="form-control mb-3"
                       placeholder="Rechercher un bénévole...">

                <div class="bénévole-list" id="bénévole-list">
                    <?php if (empty($benevoles)): ?>
                    <div style="text-align: center; padding: 24px; color: var(--fdb-text-muted);">
                        <i class="bi bi-check-circle" style="font-size: 32px;"></i>
                        <p style="margin: 8px 0 0;">Tous les bénévoles sont affectes</p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($benevoles as $b): ?>
                    <div class="bénévole-card" draggable="true"
                         data-bénévole-id="<?php echo $b['id']; ?>"
                         data-compétences="<?php echo fdb_h($b['compétences']); ?>"
                         data-nom="<?php echo fdb_h($b['nom'] . ' ' . $b['prenom']); ?>">
                        <div style="display: flex; justify-content: space-between; align-items: start;">
                            <div>
                                <strong><?php echo fdb_h($b['prenom'] . ' ' . $b['nom']); ?></strong>
                                <?php if ($b['departement_code']): ?>
                                <span class="fdb-badge fdb-badge-secondary ms-1"><?php echo $b['departement_code']; ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($b['age'] && $b['age'] < 18): ?>
                            <span class="fdb-badge fdb-badge-warning">M</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($b['compétences']): ?>
                        <div style="margin-top: 4px; font-size: 12px; color: var(--fdb-text-muted);">
                            <?php echo fdb_h($b['compétences']); ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($b['volontaire_log'] || $b['volontaire_vac']): ?>
                        <div style="margin-top: 4px;">
                            <?php if ($b['volontaire_log']): ?>
                            <span class="fdb-badge fdb-badge-success" style="font-size: 10px;">LOG</span>
                            <?php endif; ?>
                            <?php if ($b['volontaire_vac']): ?>
                            <span class="fdb-badge fdb-badge-warning" style="font-size: 10px;">VAC</span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$dps_id = $dps['id'];
$page_scripts = <<<JS
<script>
const DPS_ID = {$dps_id};
let draggedBénévole = null;

// Drag & Drop
document.querySelectorAll('.bénévole-card').forEach(card => {
    card.addEventListener('dragstart', function(e) {
        draggedBénévole = this;
        this.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
    });

    card.addEventListener('dragend', function() {
        this.classList.remove('dragging');
        draggedBénévole = null;
    });
});

document.querySelectorAll('.poste-slot').forEach(slot => {
    slot.addEventListener('dragover', function(e) {
        e.preventDefault();
        if (!this.classList.contains('occupied')) {
            this.classList.add('drag-over');
        }
    });

    slot.addEventListener('dragleave', function() {
        this.classList.remove('drag-over');
    });

    slot.addEventListener('drop', function(e) {
        e.preventDefault();
        this.classList.remove('drag-over');

        if (this.classList.contains('occupied') || !draggedBénévole) {
            return;
        }

        const posteId = this.dataset.posteId;
        const bénévoleId = draggedBénévole.dataset.bénévoleId;

        createAffectation(posteId, bénévoleId);
    });
});

// Recherche bénévoles
document.getElementById('search-bénévole').addEventListener('input', function() {
    const search = this.value.toLowerCase();
    document.querySelectorAll('.bénévole-card').forEach(card => {
        const nom = card.dataset.nom.toLowerCase();
        const compétences = card.dataset.compétences?.toLowerCase() || '';
        const visible = nom.includes(search) || compétences.includes(search);
        card.style.display = visible ? 'block' : 'none';
    });
});

// API Affectations
function createAffectation(posteId, bénévoleId) {
    fetch('{$base_url}/planning/api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'create',
            poste_id: posteId,
            benevole_id: bénévoleId
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Erreur: ' + (data.error || 'Impossible d\\'affecter'));
        }
    })
    .catch(err => {
        console.error(err);
        alert('Erreur de connexion');
    });
}

function removeAffectation(affectationId, posteId) {
    if (!confirm('Retirer ce bénévole du poste ?')) return;

    fetch('{$base_url}/planning/api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'delete',
            affectation_id: affectationId
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Erreur: ' + (data.error || 'Impossible de retirer'));
        }
    })
    .catch(err => {
        console.error(err);
        alert('Erreur de connexion');
    });
}
</script>
JS;

$page_scripts = str_replace('{$base_url}', $base_url, $page_scripts);
$page_scripts = str_replace('{$dps_id}', $dps_id, $page_scripts);
?>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
