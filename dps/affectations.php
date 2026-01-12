<?php
/**
 * FDB - Affectation des participants aux rôles d'un DPS
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$base_url = fdb_base_url();
$can_edit = fdb_has_permission('write');

if (!$can_edit) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . $base_url . '/dps/');
    exit;
}

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer le DPS
if (!isset($_GET['id'])) {
    header('Location: ' . $base_url . '/dps/');
    exit;
}

$dps = db_fetch_one("
    SELECT d.*, e.annee
    FROM fdb_dps d
    JOIN fdb_editions e ON d.edition_id = e.id
    WHERE d.id = ? AND d.edition_id = ?
", [(int)$_GET['id'], $edition_id]);

if (!$dps) {
    fdb_set_flash('DPS non trouvé', 'error');
    header('Location: ' . $base_url . '/dps/');
    exit;
}

// Normaliser la date
if (!isset($dps['date']) && isset($dps['date_dps'])) {
    $dps['date'] = $dps['date_dps'];
}

// Récupérer l'organisation du DPS avec les affectations actuelles
$organisation = [];
try {
    $organisation = db_fetch_all("
        SELECT o.*,
               a.id AS affectation_id,
               a.participant_id,
               a.statut AS affectation_statut,
               p.nom AS participant_nom,
               p.prenom AS participant_prenom,
               p.departement AS participant_dept
        FROM fdb_dps_organisation o
        LEFT JOIN fdb_dps_affectations_org a ON a.organisation_id = o.id
        LEFT JOIN fdb_participants p ON a.participant_id = p.id
        WHERE o.dps_id = ?
        ORDER BY o.ordre
    ", [$dps['id']]);
} catch (Exception $e) {
    // Table n'existe peut-être pas
    fdb_set_flash('Tables non installées. Exécutez la migration.', 'error');
    header('Location: ' . $base_url . '/dps/voir.php?id=' . $dps['id']);
    exit;
}

// Récupérer les participants disponibles pour cette édition
// On récupère tous les participants, la disponibilité par jour sera filtrée côté JS
$participants = [];
try {
    $participants = db_fetch_all("
        SELECT p.id, p.nom, p.prenom, p.departement, p.source_type,
               p.dispo_mercredi, p.dispo_jeudi, p.dispo_vendredi, p.dispo_samedi, p.dispo_dimanche,
               GROUP_CONCAT(c.code SEPARATOR ', ') AS competences
        FROM fdb_participants p
        LEFT JOIN fdb_participant_competences pc ON p.id = pc.participant_id
        LEFT JOIN fdb_competences c ON pc.competence_id = c.id
        WHERE p.edition_id = ? AND p.actif = 1
        GROUP BY p.id
        ORDER BY p.departement, p.nom, p.prenom
    ", [$edition_id]);
} catch (Exception $e) {
    $participants = [];
}

// Déterminer le jour de la semaine du DPS pour filtrer les disponibilités
$dpsDate = new DateTime($dps['date']);
$dayOfWeek = strtolower($dpsDate->format('l')); // monday, tuesday, etc.
$dayMap = [
    'monday' => 'mercredi', // Les fêtes commencent le mercredi
    'tuesday' => 'mercredi',
    'wednesday' => 'mercredi',
    'thursday' => 'jeudi',
    'friday' => 'vendredi',
    'saturday' => 'samedi',
    'sunday' => 'dimanche'
];
$dispoField = 'dispo_' . ($dayMap[$dayOfWeek] ?? 'mercredi');

// Construire l'arbre d'organisation
function buildOrgTree($items, $parentId = null) {
    $tree = [];
    foreach ($items as $item) {
        if ($item['parent_id'] == $parentId) {
            $item['children'] = buildOrgTree($items, $item['id']);
            $tree[] = $item;
        }
    }
    return $tree;
}

$orgTree = buildOrgTree($organisation);

// Labels et icônes des rôles
$roles_info = [
    'chef_dispositif' => ['label' => 'Chef Dispo', 'icon' => 'bi-star-fill', 'color' => '#dc2626'],
    'chef_dispositif_adjoint' => ['label' => 'Chef Dispo Adj.', 'icon' => 'bi-star-half', 'color' => '#ef4444'],
    'chef_secteur' => ['label' => 'Chef Secteur', 'icon' => 'bi-flag', 'color' => '#ea580c'],
    'chef_secteur_adjoint' => ['label' => 'Chef Sect. Adj.', 'icon' => 'bi-flag-fill', 'color' => '#f97316'],
    'chef_secteur_stagiaire' => ['label' => 'Chef Sect. Stag.', 'icon' => 'bi-mortarboard', 'color' => '#fb923c'],
    'chef_poste' => ['label' => 'Chef Poste', 'icon' => 'bi-person-check', 'color' => '#d97706'],
    'chef_equipe' => ['label' => "Chef d'Équipe", 'icon' => 'bi-person-gear', 'color' => '#ca8a04'],
    'conducteur_vps' => ['label' => 'Conducteur VPS', 'icon' => 'bi-car-front', 'color' => '#16a34a'],
    'pse2' => ['label' => 'PSE2', 'icon' => 'bi-heart-pulse', 'color' => '#2563eb'],
    'pse1' => ['label' => 'PSE1', 'icon' => 'bi-bandaid', 'color' => '#7c3aed'],
    'logisticien' => ['label' => 'Logisticien', 'icon' => 'bi-box-seam', 'color' => '#64748b'],
];

$type_icons = [
    'secteur' => 'bi-geo-alt',
    'vps' => 'bi-truck',
    'equipe' => 'bi-people',
    'binome' => 'bi-person-badge',
    'poste_fixe' => 'bi-pin-map',
];

$page_title = 'Affectations - ' . $dps['nom'];
$breadcrumb = [
    ['label' => 'DPS', 'url' => $base_url . '/dps/'],
    ['label' => $dps['nom'], 'url' => $base_url . '/dps/voir.php?id=' . $dps['id']],
    ['label' => 'Affectations']
];

ob_start();
?>

<style>
.aff-container { display: flex; gap: 24px; }
.aff-main { flex: 1; min-width: 0; }
.aff-sidebar { width: 320px; flex-shrink: 0; }

.aff-item { margin-bottom: 8px; }
.aff-header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    background: var(--fdb-dark-bg);
    border-radius: 6px;
    transition: background 0.2s;
}
.aff-header.is-role { background: var(--fdb-card-bg); border: 1px solid var(--fdb-border); }
.aff-header.is-role:hover { border-color: var(--fdb-primary); }

.aff-icon {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    color: white;
    flex-shrink: 0;
}

.aff-name { font-weight: 500; flex: 1; min-width: 0; }
.aff-badge {
    font-size: 10px;
    padding: 2px 6px;
    border-radius: 4px;
    background: var(--fdb-border);
    color: var(--fdb-text-muted);
}

.aff-children {
    margin-left: 24px;
    padding-left: 16px;
    border-left: 2px solid var(--fdb-border);
    margin-top: 8px;
}

/* Sélection de participant */
.aff-select-wrapper {
    position: relative;
    width: 220px;
    flex-shrink: 0;
}
.aff-select {
    width: 100%;
    padding: 6px 10px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    background: var(--fdb-dark-bg);
    color: var(--fdb-text);
    font-size: 13px;
    cursor: pointer;
}
.aff-select:focus { border-color: var(--fdb-primary); outline: none; }

.aff-assigned {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 4px 10px;
    background: var(--fdb-success);
    background: rgba(34, 197, 94, 0.15);
    border: 1px solid rgba(34, 197, 94, 0.3);
    border-radius: 6px;
    font-size: 13px;
}
.aff-assigned-name { font-weight: 500; color: #22c55e; }
.aff-assigned-dept { font-size: 11px; color: var(--fdb-text-muted); }
.aff-btn-remove {
    padding: 2px 6px;
    background: transparent;
    border: none;
    color: #ef4444;
    cursor: pointer;
    border-radius: 4px;
}
.aff-btn-remove:hover { background: rgba(239, 68, 68, 0.2); }

/* Statistiques */
.aff-stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    margin-bottom: 16px;
}
.aff-stat {
    background: var(--fdb-dark-bg);
    padding: 12px;
    border-radius: 8px;
    text-align: center;
}
.aff-stat-value { font-size: 24px; font-weight: 700; color: var(--fdb-primary-light); }
.aff-stat-label { font-size: 11px; color: var(--fdb-text-muted); margin-top: 2px; }

/* Légende */
.aff-legend { margin-top: 16px; }
.aff-legend-title { font-size: 12px; font-weight: 600; color: var(--fdb-text-muted); margin-bottom: 8px; }
.aff-legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 4px 0;
    font-size: 12px;
}
.aff-legend-dot {
    width: 12px;
    height: 12px;
    border-radius: 3px;
}

/* Couleurs des types */
.icon-secteur { background: #3b82f6; }
.icon-vps { background: #10b981; }
.icon-equipe { background: #8b5cf6; }
.icon-binome { background: #f59e0b; }
.icon-poste_fixe { background: #ef4444; }
.icon-role { background: #6b7280; }
</style>

<div class="fdb-card mb-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-person-lines-fill me-2"></i>Affectations
        </h3>
        <div style="display: flex; align-items: center; gap: 12px;">
            <span style="font-size: 13px; color: var(--fdb-text-muted);">
                <i class="bi bi-calendar3 me-1"></i><?php echo fdb_formatDateFr($dps['date']); ?>
                <span class="fdb-badge fdb-badge-<?php echo strtoupper($dps['type']) === 'NUIT' ? 'info' : 'warning'; ?> ms-2">
                    <?php echo strtoupper($dps['type']) === 'NUIT' ? 'Nuit' : 'Jour'; ?>
                </span>
            </span>
            <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>" class="fdb-btn fdb-btn-sm fdb-btn-outline">
                <i class="bi bi-arrow-left me-1"></i>Retour
            </a>
        </div>
    </div>
</div>

<div class="aff-container">
    <div class="aff-main">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title" style="font-size: 14px;">
                    <i class="bi bi-diagram-3 me-2"></i>Organisation du DPS
                </h3>
            </div>
            <div class="fdb-card-body">
                <?php if (empty($orgTree)): ?>
                <div class="fdb-empty-state" style="padding: 32px;">
                    <i class="bi bi-diagram-3" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
                    <p style="margin: 16px 0; color: var(--fdb-text-muted);">
                        Aucune organisation définie pour ce DPS
                    </p>
                    <a href="<?php echo $base_url; ?>/dps/organisation.php?id=<?php echo $dps['id']; ?>" class="fdb-btn fdb-btn-primary">
                        <i class="bi bi-plus-circle me-1"></i>Configurer l'organisation
                    </a>
                </div>
                <?php else: ?>
                <div id="org-tree">
                    <?php
                    function renderAffItem($item, $roles_info, $type_icons, $base_url) {
                        $isRole = $item['type'] === 'role';
                        $roleInfo = $roles_info[$item['role_type'] ?? ''] ?? null;

                        if ($isRole && $roleInfo) {
                            $iconBg = $roleInfo['color'];
                            $icon = $roleInfo['icon'];
                        } else {
                            $iconBg = match($item['type']) {
                                'secteur' => '#3b82f6',
                                'vps' => '#10b981',
                                'equipe' => '#8b5cf6',
                                'binome' => '#f59e0b',
                                'poste_fixe' => '#ef4444',
                                default => '#6b7280'
                            };
                            $icon = $type_icons[$item['type']] ?? 'bi-circle';
                        }
                        ?>
                        <div class="aff-item" data-id="<?php echo $item['id']; ?>">
                            <div class="aff-header <?php echo $isRole ? 'is-role' : ''; ?>">
                                <div class="aff-icon" style="background: <?php echo $iconBg; ?>;">
                                    <i class="bi <?php echo $icon; ?>"></i>
                                </div>
                                <span class="aff-name"><?php echo fdb_h($item['nom']); ?></span>
                                <?php if ($item['role_type']): ?>
                                <span class="aff-badge"><?php echo strtoupper(str_replace('_', ' ', $item['role_type'])); ?></span>
                                <?php endif; ?>

                                <?php if ($isRole): ?>
                                <div class="aff-select-wrapper">
                                    <?php if ($item['participant_id']): ?>
                                    <div class="aff-assigned" data-participant="<?php echo $item['participant_id']; ?>">
                                        <span class="aff-assigned-name"><?php echo fdb_h($item['participant_prenom'] . ' ' . $item['participant_nom']); ?></span>
                                        <span class="aff-assigned-dept">(<?php echo fdb_h($item['participant_dept']); ?>)</span>
                                        <button type="button" class="aff-btn-remove" onclick="removeAffectation(<?php echo $item['id']; ?>)" title="Retirer">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </div>
                                    <?php else: ?>
                                    <select class="aff-select" data-org-id="<?php echo $item['id']; ?>" onchange="setAffectation(this)">
                                        <option value="">-- Affecter --</option>
                                    </select>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($item['children'])): ?>
                            <div class="aff-children">
                                <?php foreach ($item['children'] as $child): ?>
                                <?php renderAffItem($child, $roles_info, $type_icons, $base_url); ?>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php
                    }

                    foreach ($orgTree as $item) {
                        renderAffItem($item, $roles_info, $type_icons, $base_url);
                    }
                    ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="aff-sidebar">
        <div class="fdb-card" style="position: sticky; top: 80px;">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title" style="font-size: 14px;">
                    <i class="bi bi-bar-chart me-2"></i>Statistiques
                </h3>
            </div>
            <div class="fdb-card-body">
                <div class="aff-stats">
                    <div class="aff-stat">
                        <div class="aff-stat-value" id="stat-total">0</div>
                        <div class="aff-stat-label">Rôles</div>
                    </div>
                    <div class="aff-stat">
                        <div class="aff-stat-value" id="stat-assigned" style="color: #22c55e;">0</div>
                        <div class="aff-stat-label">Affectés</div>
                    </div>
                </div>

                <div class="aff-legend">
                    <div class="aff-legend-title">TYPES D'ÉLÉMENTS</div>
                    <div class="aff-legend-item">
                        <div class="aff-legend-dot" style="background: #3b82f6;"></div>
                        <span>Secteur</span>
                    </div>
                    <div class="aff-legend-item">
                        <div class="aff-legend-dot" style="background: #ef4444;"></div>
                        <span>Poste fixe</span>
                    </div>
                    <div class="aff-legend-item">
                        <div class="aff-legend-dot" style="background: #10b981;"></div>
                        <span>VPS</span>
                    </div>
                    <div class="aff-legend-item">
                        <div class="aff-legend-dot" style="background: #8b5cf6;"></div>
                        <span>Équipe</span>
                    </div>
                    <div class="aff-legend-item">
                        <div class="aff-legend-dot" style="background: #f59e0b;"></div>
                        <span>Binôme</span>
                    </div>
                </div>

                <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--fdb-border);">
                    <div class="aff-legend-title">PARTICIPANTS DISPONIBLES</div>
                    <div id="participant-count" style="font-size: 24px; font-weight: 700; color: var(--fdb-primary-light);">
                        <?php echo count($participants); ?>
                    </div>
                    <div style="font-size: 11px; color: var(--fdb-text-muted);">
                        sur <?php echo count($participants); ?> participants
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Données des participants
const participants = <?php echo json_encode($participants); ?>;
const dpsId = <?php echo $dps['id']; ?>;
const baseUrl = '<?php echo $base_url; ?>';

// Participants déjà affectés (pour les exclure des listes)
let assignedParticipants = new Set();

// Initialisation
document.addEventListener('DOMContentLoaded', function() {
    // Collecter les participants déjà affectés
    document.querySelectorAll('.aff-assigned').forEach(el => {
        const pid = parseInt(el.dataset.participant);
        if (pid) assignedParticipants.add(pid);
    });

    // Remplir les selects
    populateSelects();

    // Calculer les stats
    updateStats();
});

function populateSelects() {
    const selects = document.querySelectorAll('.aff-select');

    selects.forEach(select => {
        // Vider
        select.innerHTML = '<option value="">-- Affecter --</option>';

        // Grouper par département
        const byDept = {};
        participants.forEach(p => {
            if (assignedParticipants.has(p.id)) return; // Déjà affecté ailleurs

            if (!byDept[p.departement]) {
                byDept[p.departement] = [];
            }
            byDept[p.departement].push(p);
        });

        // Ajouter les options groupées
        Object.keys(byDept).sort().forEach(dept => {
            const optgroup = document.createElement('optgroup');
            optgroup.label = `Département ${dept}`;

            byDept[dept].forEach(p => {
                const opt = document.createElement('option');
                opt.value = p.id;
                opt.textContent = `${p.prenom} ${p.nom}`;
                if (p.competences) {
                    opt.textContent += ` (${p.competences})`;
                }
                optgroup.appendChild(opt);
            });

            select.appendChild(optgroup);
        });
    });
}

function setAffectation(selectEl) {
    const orgId = selectEl.dataset.orgId;
    const participantId = selectEl.value;

    if (!participantId) return;

    // Trouver le participant
    const participant = participants.find(p => p.id == participantId);
    if (!participant) return;

    // Appeler l'API
    fetch(baseUrl + '/dps/api/affectations.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'set',
            organisation_id: parseInt(orgId),
            participant_id: parseInt(participantId)
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            // Marquer comme affecté
            assignedParticipants.add(parseInt(participantId));

            // Remplacer le select par l'affichage de l'affectation
            const wrapper = selectEl.parentElement;
            wrapper.innerHTML = `
                <div class="aff-assigned" data-participant="${participantId}">
                    <span class="aff-assigned-name">${participant.prenom} ${participant.nom}</span>
                    <span class="aff-assigned-dept">(${participant.departement})</span>
                    <button type="button" class="aff-btn-remove" onclick="removeAffectation(${orgId})" title="Retirer">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            `;

            // Mettre à jour les autres selects
            populateSelects();
            updateStats();
        } else {
            alert('Erreur: ' + (data.message || 'Erreur inconnue'));
            selectEl.value = '';
        }
    })
    .catch(err => {
        console.error(err);
        alert('Erreur réseau');
        selectEl.value = '';
    });
}

function removeAffectation(orgId) {
    if (!confirm('Retirer cette affectation ?')) return;

    // Trouver le participant avant suppression
    const wrapper = document.querySelector(`[data-org-id="${orgId}"]`)?.parentElement
        || document.querySelector(`.aff-item[data-id="${orgId}"] .aff-assigned`)?.parentElement;

    const assignedDiv = wrapper?.querySelector('.aff-assigned');
    const participantId = assignedDiv?.dataset.participant;

    fetch(baseUrl + '/dps/api/affectations.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'remove',
            organisation_id: parseInt(orgId)
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            // Retirer des affectés
            if (participantId) {
                assignedParticipants.delete(parseInt(participantId));
            }

            // Remplacer par un select
            if (wrapper) {
                wrapper.innerHTML = `
                    <select class="aff-select" data-org-id="${orgId}" onchange="setAffectation(this)">
                        <option value="">-- Affecter --</option>
                    </select>
                `;
            }

            // Rafraîchir les selects
            populateSelects();
            updateStats();
        } else {
            alert('Erreur: ' + (data.message || 'Erreur inconnue'));
        }
    })
    .catch(err => {
        console.error(err);
        alert('Erreur réseau');
    });
}

function updateStats() {
    const totalRoles = document.querySelectorAll('.aff-header.is-role').length;
    const assigned = document.querySelectorAll('.aff-assigned').length;

    document.getElementById('stat-total').textContent = totalRoles;
    document.getElementById('stat-assigned').textContent = assigned;

    // Mettre à jour le style selon le taux
    const pct = totalRoles > 0 ? (assigned / totalRoles) * 100 : 0;
    const statEl = document.getElementById('stat-assigned');
    if (pct >= 100) {
        statEl.style.color = '#22c55e';
    } else if (pct >= 50) {
        statEl.style.color = '#f59e0b';
    } else {
        statEl.style.color = '#ef4444';
    }
}
</script>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
