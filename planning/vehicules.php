<?php
/**
 * FDB - Fetes de Bayonne - Planning Vehicules par Nuit
 * Affiche les vehicules affectes a chaque nuit (VPS 1-12 + reserves)
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';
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

// Recuperer les vehicules par nuit
$vehicules_par_nuit = fdb_getVehiculesParNuit($edition_id);

// Recuperer tous les vehicules disponibles
$vehicules_disponibles = fdb_getVehiculesDisponibles($edition_id);

// Traitement des actions POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'affecter') {
            $vehicule_id = (int)($_POST['vehicule_id'] ?? 0);
            $dps_id = (int)($_POST['dps_id'] ?? 0);
            $numero_vps = (int)($_POST['numero_vps'] ?? 0);
            $en_reserve = isset($_POST['en_reserve']);

            if ($vehicule_id && $dps_id) {
                fdb_affecterVehicule($vehicule_id, $dps_id, $numero_vps ?: null, $en_reserve);
                fdb_set_flash("Vehicule affecte avec succes.", 'success');
            }
        } elseif ($action === 'retirer') {
            $vehicule_id = (int)($_POST['vehicule_id'] ?? 0);
            $dps_id = (int)($_POST['dps_id'] ?? 0);

            if ($vehicule_id && $dps_id) {
                db_execute("DELETE FROM fdb_vehicule_dps WHERE vehicule_id = ? AND dps_id = ?",
                    [$vehicule_id, $dps_id]);
                fdb_set_flash("Vehicule retire avec succes.", 'success');
            }
        }

        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    } catch (Exception $e) {
        fdb_set_flash("Erreur: " . $e->getMessage(), 'error');
    }
}

// Stats globales
$total_vehicules = 0;
$total_reserves = 0;
foreach ($vehicules_par_nuit as $dps_id => $data) {
    $total_vehicules += count($data['vehicules']);
    $total_reserves += count($data['reserves']);
}

ob_start();
?>

<style>
.grille-container {
    overflow-x: auto;
    margin: 0 -16px;
    padding: 0 16px;
}

.grille-vehicules {
    width: 100%;
    min-width: 900px;
    border-collapse: collapse;
    font-size: 12px;
}

.grille-vehicules th,
.grille-vehicules td {
    border: 1px solid var(--fdb-border);
    padding: 8px 10px;
    vertical-align: middle;
}

.grille-vehicules thead th {
    background: var(--fdb-primary);
    color: white;
    font-weight: 600;
    text-align: center;
    position: sticky;
    top: 0;
    z-index: 10;
}

.grille-vehicules .col-vps {
    width: 80px;
    min-width: 80px;
    text-align: center;
    font-weight: 600;
}

.grille-vehicules .col-nuit {
    width: 160px;
    min-width: 160px;
    text-align: center;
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

.cell-vehicule {
    background: rgba(40, 167, 69, 0.1);
}

.cell-vide {
    background: rgba(255, 193, 7, 0.1);
    cursor: pointer;
}

.cell-vide:hover {
    background: rgba(255, 193, 7, 0.3);
}

.vehicule-info {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.vehicule-indicatif {
    font-weight: 600;
    color: var(--fdb-text);
}

.vehicule-dept {
    display: inline-block;
    padding: 1px 4px;
    border-radius: 3px;
    font-size: 10px;
    font-weight: 600;
    color: white;
}

.vehicule-type {
    font-size: 10px;
    color: var(--fdb-text-muted);
}

.btn-retirer {
    font-size: 10px;
    padding: 2px 6px;
    background: var(--fdb-danger);
    color: white;
    border: none;
    border-radius: 3px;
    cursor: pointer;
    margin-top: 4px;
}

.btn-retirer:hover {
    background: #c82333;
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

/* Section reserves */
.section-reserves {
    margin-top: 24px;
}

.reserves-header {
    background: var(--fdb-bg);
    padding: 10px 16px;
    border-radius: 8px 8px 0 0;
    border: 1px solid var(--fdb-border);
    font-weight: 600;
}

.reserves-body {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-top: none;
    border-radius: 0 0 8px 8px;
    padding: 16px;
}

.reserves-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 12px;
}

.reserve-card {
    background: rgba(255, 193, 7, 0.1);
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    padding: 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

/* Modal */
.modal-vehicule {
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

.modal-vehicule.active {
    display: flex;
}

.modal-content {
    background: var(--fdb-card-bg);
    border-radius: 12px;
    width: 100%;
    max-width: 450px;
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

.vehicule-option {
    padding: 10px 12px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    margin-bottom: 8px;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.vehicule-option:hover {
    border-color: var(--fdb-primary-light);
    background: rgba(0, 102, 204, 0.1);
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
            <div class="stat-item">
                <div>
                    <div class="stat-value"><?= $total_vehicules ?></div>
                    <div class="stat-label">Vehicules affectes</div>
                </div>
            </div>
            <div class="stat-item">
                <div>
                    <div class="stat-value"><?= $total_reserves ?></div>
                    <div class="stat-label">En reserve</div>
                </div>
            </div>
            <div class="stat-item">
                <div>
                    <div class="stat-value"><?= count($vehicules_disponibles) ?></div>
                    <div class="stat-label">Vehicules dispo</div>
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

<!-- Grille VPS -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-truck me-2"></i>Affectation VPS par Nuit - Edition <?= $edition['annee'] ?>
        </h3>
    </div>
    <div class="fdb-card-body" style="padding: 0;">
        <div class="grille-container">
            <table class="grille-vehicules">
                <thead>
                    <tr>
                        <th class="col-vps">VPS #</th>
                        <?php foreach ($nuits as $i => $nuit): ?>
                        <th class="col-nuit">
                            <div class="nuit-header">
                                <span>NUIT <?= $i + 1 ?></span>
                                <span class="nuit-date"><?= fdb_formatDateFr($nuit['date']) ?></span>
                            </div>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($vps = 1; $vps <= 12; $vps++): ?>
                    <tr>
                        <td class="col-vps">VPS <?= $vps ?></td>
                        <?php foreach ($nuits as $nuit): ?>
                        <?php
                        $vehicule = null;
                        $dps_data = $vehicules_par_nuit[$nuit['id']] ?? ['vehicules' => []];
                        foreach ($dps_data['vehicules'] as $v) {
                            if ($v['numero_vps'] == $vps && !$v['en_reserve']) {
                                $vehicule = $v;
                                break;
                            }
                        }
                        ?>
                        <td class="<?= $vehicule ? 'cell-vehicule' : 'cell-vide' ?>"
                            <?php if ($can_edit && !$vehicule): ?>
                            data-dps-id="<?= $nuit['id'] ?>"
                            data-vps="<?= $vps ?>"
                            onclick="openVehiculeModal(this)"
                            <?php endif; ?>>
                            <?php if ($vehicule): ?>
                                <div class="vehicule-info">
                                    <span class="vehicule-indicatif">
                                        <?= fdb_h($vehicule['indicatif']) ?>
                                    </span>
                                    <span class="vehicule-dept" style="background: <?= fdb_getDeptColor($vehicule['departement_code']) ?>;">
                                        <?= $vehicule['departement_code'] ?>
                                    </span>
                                    <span class="vehicule-type"><?= fdb_h($vehicule['type']) ?></span>
                                    <?php if ($can_edit): ?>
                                    <form method="post" style="display: inline;">
                                        <?= CsrfProtection::getTokenField() ?>
                                        <input type="hidden" name="action" value="retirer">
                                        <input type="hidden" name="vehicule_id" value="<?= $vehicule['vehicule_id'] ?>">
                                        <input type="hidden" name="dps_id" value="<?= $nuit['id'] ?>">
                                        <button type="submit" class="btn-retirer" onclick="return confirm('Retirer ce vehicule ?')">
                                            <i class="bi bi-x"></i> Retirer
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="opacity: 0.5; font-size: 11px;">
                                    <?= $can_edit ? 'Cliquer pour affecter' : '-' ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Section Reserves -->
<div class="section-reserves">
    <div class="reserves-header">
        <i class="bi bi-shield me-2"></i>Vehicules en Reserve par Nuit
    </div>
    <div class="reserves-body">
        <?php if (empty($nuits)): ?>
        <p class="text-muted text-center">Aucune nuit configuree.</p>
        <?php else: ?>
        <?php foreach ($nuits as $i => $nuit): ?>
        <?php
        $reserves = $vehicules_par_nuit[$nuit['id']]['reserves'] ?? [];
        ?>
        <div class="mb-3">
            <h5 style="font-size: 13px; margin-bottom: 8px;">
                <i class="bi bi-moon me-1"></i>NUIT <?= $i + 1 ?> - <?= fdb_formatDateFr($nuit['date']) ?>
                <span class="fdb-badge fdb-badge-secondary ms-2"><?= count($reserves) ?> reserve(s)</span>
            </h5>
            <?php if (empty($reserves)): ?>
            <p class="text-muted" style="font-size: 12px;">Aucun vehicule en reserve</p>
            <?php else: ?>
            <div class="reserves-grid">
                <?php foreach ($reserves as $v): ?>
                <div class="reserve-card">
                    <div>
                        <strong><?= fdb_h($v['indicatif']) ?></strong>
                        <span class="vehicule-dept ms-1" style="background: <?= fdb_getDeptColor($v['departement_code']) ?>;">
                            <?= $v['departement_code'] ?>
                        </span>
                        <div class="vehicule-type"><?= fdb_h($v['type']) ?></div>
                    </div>
                    <?php if ($can_edit): ?>
                    <form method="post">
                        <?= CsrfProtection::getTokenField() ?>
                        <input type="hidden" name="action" value="retirer">
                        <input type="hidden" name="vehicule_id" value="<?= $v['vehicule_id'] ?>">
                        <input type="hidden" name="dps_id" value="<?= $nuit['id'] ?>">
                        <button type="submit" class="btn-retirer" onclick="return confirm('Retirer ce vehicule ?')">
                            <i class="bi bi-x"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($can_edit): ?>
            <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline mt-2"
                    onclick="openReserveModal(<?= $nuit['id'] ?>)">
                <i class="bi bi-plus"></i> Ajouter reserve
            </button>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Legende -->
<div class="fdb-card mt-4">
    <div class="fdb-card-body">
        <div style="display: flex; gap: 24px; flex-wrap: wrap; font-size: 12px;">
            <div><span style="display: inline-block; width: 12px; height: 12px; background: rgba(40, 167, 69, 0.3); border-radius: 2px; margin-right: 6px;"></span> VPS affecte</div>
            <div><span style="display: inline-block; width: 12px; height: 12px; background: rgba(255, 193, 7, 0.3); border-radius: 2px; margin-right: 6px;"></span> VPS vacant</div>
            <div style="display: flex; gap: 8px; align-items: center;">
                Departements:
                <?php foreach (['64', '25', '44', '57', '85'] as $d): ?>
                <span class="vehicule-dept" style="background: <?= fdb_getDeptColor($d) ?>;"><?= $d ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($can_edit): ?>
<!-- Modal Affectation VPS -->
<div class="modal-vehicule" id="modal-vehicule">
    <div class="modal-content">
        <div class="modal-header">
            <h4 id="modal-title">Affecter un vehicule</h4>
            <button type="button" class="btn-close-modal" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" id="form-affecter">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="affecter">
                <input type="hidden" name="dps_id" id="input-dps-id">
                <input type="hidden" name="numero_vps" id="input-numero-vps">
                <input type="hidden" name="vehicule_id" id="input-vehicule-id">

                <div id="vehicules-list">
                    <?php if (empty($vehicules_disponibles)): ?>
                    <p class="text-muted text-center">Aucun vehicule disponible</p>
                    <?php else: ?>
                    <?php foreach ($vehicules_disponibles as $v): ?>
                    <div class="vehicule-option" onclick="selectVehicule(<?= $v['id'] ?>)">
                        <div>
                            <strong><?= fdb_h($v['indicatif']) ?></strong>
                            <span class="vehicule-dept ms-1" style="background: <?= fdb_getDeptColor($v['departement_code']) ?>;">
                                <?= $v['departement_code'] ?>
                            </span>
                            <div class="vehicule-type"><?= fdb_h($v['type']) ?> - <?= fdb_h($v['immatriculation']) ?></div>
                        </div>
                        <i class="bi bi-chevron-right"></i>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Reserve -->
<div class="modal-vehicule" id="modal-reserve">
    <div class="modal-content">
        <div class="modal-header">
            <h4>Ajouter un vehicule en reserve</h4>
            <button type="button" class="btn-close-modal" onclick="closeReserveModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" id="form-reserve">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="affecter">
                <input type="hidden" name="dps_id" id="input-reserve-dps-id">
                <input type="hidden" name="numero_vps" value="0">
                <input type="hidden" name="en_reserve" value="1">
                <input type="hidden" name="vehicule_id" id="input-reserve-vehicule-id">

                <div id="vehicules-reserve-list">
                    <?php if (empty($vehicules_disponibles)): ?>
                    <p class="text-muted text-center">Aucun vehicule disponible</p>
                    <?php else: ?>
                    <?php foreach ($vehicules_disponibles as $v): ?>
                    <div class="vehicule-option" onclick="selectReserveVehicule(<?= $v['id'] ?>)">
                        <div>
                            <strong><?= fdb_h($v['indicatif']) ?></strong>
                            <span class="vehicule-dept ms-1" style="background: <?= fdb_getDeptColor($v['departement_code']) ?>;">
                                <?= $v['departement_code'] ?>
                            </span>
                            <div class="vehicule-type"><?= fdb_h($v['type']) ?></div>
                        </div>
                        <i class="bi bi-chevron-right"></i>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openVehiculeModal(cell) {
    document.getElementById('input-dps-id').value = cell.dataset.dpsId;
    document.getElementById('input-numero-vps').value = cell.dataset.vps;
    document.getElementById('modal-title').textContent = 'Affecter VPS ' + cell.dataset.vps;
    document.getElementById('modal-vehicule').classList.add('active');
}

function closeModal() {
    document.getElementById('modal-vehicule').classList.remove('active');
}

function selectVehicule(vehiculeId) {
    document.getElementById('input-vehicule-id').value = vehiculeId;
    document.getElementById('form-affecter').submit();
}

function openReserveModal(dpsId) {
    document.getElementById('input-reserve-dps-id').value = dpsId;
    document.getElementById('modal-reserve').classList.add('active');
}

function closeReserveModal() {
    document.getElementById('modal-reserve').classList.remove('active');
}

function selectReserveVehicule(vehiculeId) {
    document.getElementById('input-reserve-vehicule-id').value = vehiculeId;
    document.getElementById('form-reserve').submit();
}

// Fermer modals avec Echap
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeModal();
        closeReserveModal();
    }
});
</script>
<?php endif; ?>

<?php
$page_content = ob_get_clean();
$page_title = "Planning Vehicules";
$breadcrumb = [
    ['label' => 'Planning', 'url' => $base_url . '/planning/'],
    ['label' => 'Vehicules']
];

require_once FDB_ROOT . '/includes/layout.php';
