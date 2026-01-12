<?php
/**
 * FDB - Fêtes de Bayonne - Organisation d'un DPS
 * Interface drag & drop pour configurer la structure du DPS
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/dps/');
    exit;
}

$base_url = fdb_base_url();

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

// Vérifier si la table existe
$tableExists = false;
try {
    $result = db_fetch_all("SHOW TABLES LIKE 'fdb_dps_organisation'");
    $tableExists = !empty($result);
} catch (Exception $e) {
    $tableExists = false;
}

if (!$tableExists) {
    fdb_set_flash('La table organisation n\'existe pas. <a href="' . $base_url . '/sql/migration_organisation_dps.php">Exécuter la migration</a>', 'error');
    header('Location: ' . $base_url . '/dps/voir.php?id=' . $dps['id']);
    exit;
}

// Récupérer l'organisation existante
$organisation = db_fetch_all("
    SELECT * FROM fdb_dps_organisation
    WHERE dps_id = ?
    ORDER BY ordre
", [$dps['id']]);

// Construire l'arbre
function buildTree($items, $parentId = null) {
    $tree = [];
    foreach ($items as $item) {
        if ($item['parent_id'] == $parentId) {
            $item['children'] = buildTree($items, $item['id']);
            $tree[] = $item;
        }
    }
    return $tree;
}

$orgTree = buildTree($organisation);

$page_title = 'Organisation - ' . $dps['nom'];
$breadcrumb = [
    ['label' => 'DPS', 'url' => $base_url . '/dps/'],
    ['label' => $dps['nom'], 'url' => $base_url . '/dps/voir.php?id=' . $dps['id']],
    ['label' => 'Organisation']
];

ob_start();
?>

<style>
/* Layout principal */
.org-layout {
    display: grid;
    grid-template-columns: 280px 1fr;
    gap: 24px;
    min-height: calc(100vh - 200px);
}

/* Sidebar */
.org-sidebar {
    position: sticky;
    top: 20px;
    align-self: start;
    max-height: calc(100vh - 40px);
    overflow-y: auto;
}

.org-sidebar::-webkit-scrollbar {
    width: 6px;
}

.org-sidebar::-webkit-scrollbar-track {
    background: transparent;
}

.org-sidebar::-webkit-scrollbar-thumb {
    background: var(--fdb-border);
    border-radius: 3px;
}

.org-sidebar::-webkit-scrollbar-thumb:hover {
    background: var(--fdb-text-muted);
}

.org-sidebar-section {
    margin-bottom: 20px;
}

.org-sidebar-title {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    color: var(--fdb-text-muted);
    margin-bottom: 10px;
    padding: 0 8px;
}

.org-element {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 8px;
    margin-bottom: 8px;
    cursor: grab;
    transition: all 0.2s;
}

.org-element:hover {
    border-color: var(--fdb-primary);
    transform: translateX(4px);
}

.org-element:active {
    cursor: grabbing;
}

.org-element-icon {
    width: 32px;
    height: 32px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
}

.org-element-info {
    flex: 1;
}

.org-element-name {
    font-weight: 500;
    font-size: 13px;
}

.org-element-desc {
    font-size: 11px;
    color: var(--fdb-text-muted);
}

/* Zone principale */
.org-main {
    background: var(--fdb-dark-bg);
    border-radius: 12px;
    padding: 24px;
    min-height: 500px;
}

.org-dropzone {
    min-height: 100px;
    border: 2px dashed var(--fdb-border);
    border-radius: 8px;
    padding: 16px;
    transition: all 0.2s;
}

.org-dropzone.drag-over {
    border-color: var(--fdb-primary);
    background: rgba(251, 191, 36, 0.15);
    box-shadow: inset 0 0 20px rgba(251, 191, 36, 0.3);
}

/* Highlight des zones enfants lors du drag */
.org-item-children.drag-over {
    background: rgba(251, 191, 36, 0.2) !important;
    border: 2px dashed var(--fdb-primary) !important;
    box-shadow: inset 0 0 15px rgba(251, 191, 36, 0.3);
}

/* Highlight de l'item parent survolé */
.org-item.drag-target {
    outline: 3px solid var(--fdb-primary);
    outline-offset: 2px;
}

.org-empty {
    text-align: center;
    padding: 60px 20px;
    color: var(--fdb-text-muted);
}

.org-empty i {
    font-size: 48px;
    margin-bottom: 16px;
    opacity: 0.5;
}

/* Items dans l'arbre */
.org-item {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 8px;
    margin-bottom: 8px;
    overflow: hidden;
}

.org-item-header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 16px;
    cursor: grab;
}

.org-item-header:active {
    cursor: grabbing;
}

.org-item-icon {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
}

.org-item-name {
    flex: 1;
    font-weight: 500;
    font-size: 14px;
}

.org-item-name input {
    background: transparent;
    border: none;
    color: inherit;
    font: inherit;
    width: 100%;
    padding: 0;
}

.org-item-name input:focus {
    outline: none;
    background: var(--fdb-dark-bg);
    padding: 4px 8px;
    margin: -4px -8px;
    border-radius: 4px;
}

.org-item-actions {
    display: flex;
    gap: 4px;
    opacity: 0;
    transition: opacity 0.2s;
}

.org-item:hover .org-item-actions {
    opacity: 1;
}

.org-item-btn {
    width: 28px;
    height: 28px;
    border: none;
    background: var(--fdb-dark-bg);
    color: var(--fdb-text-muted);
    border-radius: 4px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.org-item-btn:hover {
    color: var(--fdb-text);
}

.org-item-btn.delete:hover {
    background: var(--fdb-danger);
    color: white;
}

.org-item-btn.move {
    width: 22px;
    height: 22px;
    font-size: 10px;
}

/* Enfants */
.org-item-children {
    padding: 8px 8px 8px 40px;
    background: rgba(0,0,0,0.1);
    min-height: 40px;
}

.org-item-children.empty {
    border: 1px dashed var(--fdb-border);
    margin: 8px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--fdb-text-muted);
    font-size: 12px;
}

/* Couleurs par type */
.type-secteur .org-item-icon,
.type-secteur.org-element-icon { background: #3b82f6; color: white; }
.type-vps .org-item-icon,
.type-vps.org-element-icon { background: #10b981; color: white; }
.type-equipe .org-item-icon,
.type-equipe.org-element-icon { background: #8b5cf6; color: white; }
.type-binome .org-item-icon,
.type-binome.org-element-icon { background: #f59e0b; color: white; }
.type-poste_fixe .org-item-icon,
.type-poste_fixe.org-element-icon { background: #ef4444; color: white; }
.type-role .org-item-icon,
.type-role.org-element-icon { background: #6b7280; color: white; }

/* Rôles spécifiques */
.role-chef_dispositif .org-item-icon, .role-chef_dispositif.org-element-icon { background: #dc2626; }
.role-chef_dispositif_adjoint .org-item-icon, .role-chef_dispositif_adjoint.org-element-icon { background: #ef4444; }
.role-chef_secteur .org-item-icon, .role-chef_secteur.org-element-icon { background: #ea580c; }
.role-chef_secteur_adjoint .org-item-icon, .role-chef_secteur_adjoint.org-element-icon { background: #f97316; }
.role-chef_secteur_stagiaire .org-item-icon, .role-chef_secteur_stagiaire.org-element-icon { background: #fb923c; }
.role-chef_poste .org-item-icon, .role-chef_poste.org-element-icon { background: #d97706; }
.role-chef_equipe .org-item-icon, .role-chef_equipe.org-element-icon { background: #ca8a04; }
.role-conducteur_vps .org-item-icon, .role-conducteur_vps.org-element-icon { background: #16a34a; }
.role-pse2 .org-item-icon, .role-pse2.org-element-icon { background: #2563eb; }
.role-pse1 .org-item-icon, .role-pse1.org-element-icon { background: #7c3aed; }
.role-logisticien .org-item-icon, .role-logisticien.org-element-icon { background: #64748b; }

/* Drag ghost */
.sortable-ghost {
    opacity: 0.4;
}

.sortable-chosen {
    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
}

/* Indicateurs de rôle */
.role-badge {
    font-size: 10px;
    padding: 2px 6px;
    border-radius: 4px;
    background: var(--fdb-dark-bg);
    color: var(--fdb-text-muted);
}

@media (max-width: 900px) {
    .org-layout {
        grid-template-columns: 1fr;
    }
    .org-sidebar {
        position: static;
    }
}
</style>

<div class="org-layout">
    <!-- Sidebar -->
    <div class="org-sidebar">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title" style="font-size: 14px;">
                    <i class="bi bi-plus-circle" style="margin-right: 6px;"></i>Ajouter
                </h3>
            </div>
            <div class="fdb-card-body" style="padding: 12px;">
                <!-- Conteneurs -->
                <div class="org-sidebar-section">
                    <div class="org-sidebar-title">Conteneurs</div>

                    <div class="org-element" draggable="true" data-type="secteur" data-nom="Nouveau Secteur">
                        <div class="org-element-icon type-secteur"><i class="bi bi-geo-alt"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Secteur</div>
                            <div class="org-element-desc">Zone géographique</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="poste_fixe" data-nom="Nouveau Poste Fixe">
                        <div class="org-element-icon type-poste_fixe"><i class="bi bi-pin-map"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Poste fixe</div>
                            <div class="org-element-desc">Point de stationnement</div>
                        </div>
                    </div>
                </div>

                <!-- Équipes -->
                <div class="org-sidebar-section">
                    <div class="org-sidebar-title">Équipes (templates)</div>

                    <div class="org-element" draggable="true" data-type="vps" data-template="vps" data-nom="VPS">
                        <div class="org-element-icon type-vps"><i class="bi bi-truck"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">VPS</div>
                            <div class="org-element-desc">CE + Conducteur + PSE2 + PSE1</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="equipe" data-template="equipe" data-nom="Équipe">
                        <div class="org-element-icon type-equipe"><i class="bi bi-people"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Équipe</div>
                            <div class="org-element-desc">CE + 2 PSE2 + PSE1</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="binome" data-template="binome" data-nom="Binôme">
                        <div class="org-element-icon type-binome"><i class="bi bi-person-badge"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Binôme</div>
                            <div class="org-element-desc">PSE2 + PSE1</div>
                        </div>
                    </div>
                </div>

                <!-- Rôles individuels -->
                <div class="org-sidebar-section">
                    <div class="org-sidebar-title">Rôles individuels</div>

                    <div class="org-element" draggable="true" data-type="role" data-role="chef_dispositif" data-nom="Chef de Dispositif">
                        <div class="org-element-icon role-chef_dispositif"><i class="bi bi-star-fill"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Chef de Dispositif</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="chef_dispositif_adjoint" data-nom="Chef de Dispositif Adjoint">
                        <div class="org-element-icon role-chef_dispositif_adjoint"><i class="bi bi-star-half"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Chef de Dispositif Adjoint</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="chef_secteur" data-nom="Chef de Secteur">
                        <div class="org-element-icon role-chef_secteur"><i class="bi bi-flag"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Chef de Secteur</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="chef_secteur_adjoint" data-nom="Chef de Secteur Adjoint">
                        <div class="org-element-icon role-chef_secteur_adjoint"><i class="bi bi-flag-fill"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Chef de Secteur Adjoint</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="chef_secteur_stagiaire" data-nom="Chef de Secteur Stagiaire">
                        <div class="org-element-icon role-chef_secteur_stagiaire"><i class="bi bi-mortarboard"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Chef de Secteur Stagiaire</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="chef_poste" data-nom="Chef de Poste">
                        <div class="org-element-icon role-chef_poste"><i class="bi bi-person-check"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Chef de Poste</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="chef_equipe" data-nom="Chef d'Équipe">
                        <div class="org-element-icon role-chef_equipe"><i class="bi bi-person-gear"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Chef d'Équipe</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="conducteur_vps" data-nom="Conducteur VPS">
                        <div class="org-element-icon role-conducteur_vps"><i class="bi bi-car-front"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Conducteur VPS</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="pse2" data-nom="PSE2">
                        <div class="org-element-icon role-pse2"><i class="bi bi-heart-pulse"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">PSE2</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="pse1" data-nom="PSE1">
                        <div class="org-element-icon role-pse1"><i class="bi bi-bandaid"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">PSE1</div>
                        </div>
                    </div>

                    <div class="org-element" draggable="true" data-type="role" data-role="logisticien" data-nom="Logisticien">
                        <div class="org-element-icon role-logisticien"><i class="bi bi-box-seam"></i></div>
                        <div class="org-element-info">
                            <div class="org-element-name">Logisticien</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Zone principale -->
    <div class="org-main">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h2 style="margin: 0; font-size: 18px;">
                <i class="bi bi-diagram-3" style="margin-right: 8px;"></i>
                Organisation du DPS
            </h2>
            <div style="display: flex; gap: 8px;">
                <span id="save-status" style="font-size: 12px; color: var(--fdb-text-muted);"></span>
                <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>" class="fdb-btn fdb-btn-sm fdb-btn-primary">
                    <i class="bi bi-check-lg"></i> Terminer
                </a>
            </div>
        </div>

        <div id="org-tree" class="org-dropzone">
            <?php if (empty($orgTree)): ?>
            <div class="org-empty" id="org-empty-msg">
                <i class="bi bi-diagram-3"></i>
                <p>Glissez des éléments depuis la barre latérale<br>pour construire l'organisation</p>
            </div>
            <?php else: ?>
            <?php
            function renderItem($item) {
                $hasChildren = in_array($item['type'], ['secteur', 'poste_fixe', 'vps', 'equipe', 'binome']);
                $roleClass = $item['type'] === 'role' ? 'role-' . $item['role_type'] : '';
                ?>
                <div class="org-item type-<?php echo $item['type']; ?> <?php echo $roleClass; ?>" data-id="<?php echo $item['id']; ?>" data-type="<?php echo $item['type']; ?>">
                    <div class="org-item-header">
                        <div class="org-item-icon">
                            <i class="bi bi-grip-vertical"></i>
                        </div>
                        <div class="org-item-name">
                            <input type="text" value="<?php echo fdb_h($item['nom']); ?>" onchange="updateItemName(<?php echo $item['id']; ?>, this.value)">
                        </div>
                        <?php if ($item['role_type']): ?>
                        <span class="role-badge"><?php echo strtoupper(str_replace('_', ' ', $item['role_type'])); ?></span>
                        <?php endif; ?>
                        <div class="org-item-actions">
                            <button class="org-item-btn move" onclick="moveItem(<?php echo $item['id']; ?>, 'up')" title="Monter">
                                <i class="bi bi-chevron-up"></i>
                            </button>
                            <button class="org-item-btn move" onclick="moveItem(<?php echo $item['id']; ?>, 'down')" title="Descendre">
                                <i class="bi bi-chevron-down"></i>
                            </button>
                            <button class="org-item-btn delete" onclick="deleteItem(<?php echo $item['id']; ?>)" title="Supprimer">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>
                    <?php if ($hasChildren): ?>
                    <div class="org-item-children" data-parent-id="<?php echo $item['id']; ?>">
                        <?php if (empty($item['children'])): ?>
                        <span style="font-size: 12px; color: var(--fdb-text-muted);">Glissez des éléments ici</span>
                        <?php else: ?>
                        <?php foreach ($item['children'] as $child): ?>
                        <?php renderItem($child); ?>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php
            }
            foreach ($orgTree as $item) {
                renderItem($item);
            }
            ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- SortableJS -->
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

<script>
const dpsId = <?php echo $dps['id']; ?>;
const baseUrl = '<?php echo $base_url; ?>';

// Templates pour les équipes
const templates = {
    vps: [
        { type: 'role', role_type: 'chef_equipe', nom: "Chef d'Équipe" },
        { type: 'role', role_type: 'conducteur_vps', nom: 'Conducteur VPS' },
        { type: 'role', role_type: 'pse2', nom: 'PSE2' },
        { type: 'role', role_type: 'pse1', nom: 'PSE1' }
    ],
    equipe: [
        { type: 'role', role_type: 'chef_equipe', nom: "Chef d'Équipe" },
        { type: 'role', role_type: 'pse2', nom: 'PSE2' },
        { type: 'role', role_type: 'pse2', nom: 'PSE2' },
        { type: 'role', role_type: 'pse1', nom: 'PSE1' }
    ],
    binome: [
        { type: 'role', role_type: 'pse2', nom: 'PSE2' },
        { type: 'role', role_type: 'pse1', nom: 'PSE1' }
    ]
};

// Icônes par type
const icons = {
    secteur: 'bi-geo-alt',
    poste_fixe: 'bi-pin-map',
    vps: 'bi-truck',
    equipe: 'bi-people',
    binome: 'bi-person-badge',
    chef_dispositif: 'bi-star-fill',
    chef_dispositif_adjoint: 'bi-star-half',
    chef_secteur: 'bi-flag',
    chef_secteur_adjoint: 'bi-flag-fill',
    chef_secteur_stagiaire: 'bi-mortarboard',
    chef_poste: 'bi-person-check',
    chef_equipe: 'bi-person-gear',
    conducteur_vps: 'bi-car-front',
    pse2: 'bi-heart-pulse',
    pse1: 'bi-bandaid',
    logisticien: 'bi-box-seam'
};

// Éléments qui peuvent contenir des enfants
const canHaveChildren = ['secteur', 'poste_fixe', 'vps', 'equipe', 'binome'];

// Initialiser le drag depuis la sidebar
document.querySelectorAll('.org-element').forEach(el => {
    el.addEventListener('dragstart', handleDragStart);
    el.addEventListener('dragend', handleDragEnd);
});

function handleDragStart(e) {
    e.dataTransfer.setData('text/plain', JSON.stringify({
        type: this.dataset.type,
        nom: this.dataset.nom,
        role: this.dataset.role || null,
        template: this.dataset.template || null
    }));
    this.style.opacity = '0.5';
}

function handleDragEnd(e) {
    this.style.opacity = '1';
}

// Initialiser les zones de drop
function initSortable() {
    // Zone racine
    const rootZone = document.getElementById('org-tree');
    new Sortable(rootZone, {
        group: 'org',
        animation: 150,
        fallbackOnBody: true,
        swapThreshold: 0.65,
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        filter: '.org-empty',
        onAdd: handleAdd,
        onEnd: handleReorder
    });

    // Zones enfants
    document.querySelectorAll('.org-item-children').forEach(zone => {
        new Sortable(zone, {
            group: 'org',
            animation: 150,
            fallbackOnBody: true,
            swapThreshold: 0.65,
            ghostClass: 'sortable-ghost',
            chosenClass: 'sortable-chosen',
            onAdd: handleAdd,
            onEnd: handleReorder
        });
    });
}

// Gérer l'ajout via drag depuis la sidebar
const orgTree = document.getElementById('org-tree');
orgTree.addEventListener('dragover', e => {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'copy';
    orgTree.classList.add('drag-over');
});

orgTree.addEventListener('dragleave', e => {
    orgTree.classList.remove('drag-over');
});

orgTree.addEventListener('drop', async e => {
    e.preventDefault();
    orgTree.classList.remove('drag-over');

    const data = JSON.parse(e.dataTransfer.getData('text/plain'));
    await addItem(data, null);
});

// Ajouter aussi le drop sur les zones enfants
document.querySelectorAll('.org-item-children').forEach(zone => {
    zone.addEventListener('dragover', e => {
        e.preventDefault();
        e.stopPropagation();
        e.dataTransfer.dropEffect = 'copy';
        zone.classList.add('drag-over');
        // Highlight le parent aussi
        const parentItem = zone.closest('.org-item');
        if (parentItem) parentItem.classList.add('drag-target');
    });

    zone.addEventListener('dragleave', e => {
        zone.classList.remove('drag-over');
        const parentItem = zone.closest('.org-item');
        if (parentItem) parentItem.classList.remove('drag-target');
    });

    zone.addEventListener('drop', async e => {
        e.preventDefault();
        e.stopPropagation();
        zone.classList.remove('drag-over');
        const parentItem = zone.closest('.org-item');
        if (parentItem) parentItem.classList.remove('drag-target');

        const data = JSON.parse(e.dataTransfer.getData('text/plain'));
        const parentId = zone.dataset.parentId;
        await addItem(data, parentId);
    });
});

// Ajouter un élément
async function addItem(data, parentId) {
    showSaveStatus('saving');

    try {
        const response = await fetch(baseUrl + '/dps/api/organisation.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'add',
                dps_id: dpsId,
                parent_id: parentId,
                type: data.type,
                nom: data.nom,
                role_type: data.role,
                template: data.template
            })
        });

        const result = await response.json();

        if (result.success) {
            // Recharger la page pour afficher les changements
            location.reload();
        } else {
            alert('Erreur: ' + result.message);
            showSaveStatus('error');
        }
    } catch (err) {
        console.error(err);
        showSaveStatus('error');
    }
}

// Mettre à jour le nom d'un élément
async function updateItemName(id, nom) {
    showSaveStatus('saving');

    try {
        const response = await fetch(baseUrl + '/dps/api/organisation.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'update',
                id: id,
                nom: nom
            })
        });

        const result = await response.json();

        if (result.success) {
            showSaveStatus('saved');
        } else {
            showSaveStatus('error');
        }
    } catch (err) {
        console.error(err);
        showSaveStatus('error');
    }
}

// Supprimer un élément
async function deleteItem(id) {
    if (!confirm('Supprimer cet élément et tous ses enfants ?')) return;

    showSaveStatus('saving');

    try {
        const response = await fetch(baseUrl + '/dps/api/organisation.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'delete',
                id: id
            })
        });

        const result = await response.json();

        if (result.success) {
            document.querySelector(`.org-item[data-id="${id}"]`).remove();
            showSaveStatus('saved');

            // Afficher le message vide si plus d'éléments
            const items = document.querySelectorAll('.org-item');
            if (items.length === 0) {
                document.getElementById('org-tree').innerHTML = `
                    <div class="org-empty" id="org-empty-msg">
                        <i class="bi bi-diagram-3"></i>
                        <p>Glissez des éléments depuis la barre latérale<br>pour construire l'organisation</p>
                    </div>
                `;
            }
        } else {
            showSaveStatus('error');
        }
    } catch (err) {
        console.error(err);
        showSaveStatus('error');
    }
}

// Gérer le réordonnancement
async function handleReorder(e) {
    // Récupérer tous les éléments et leurs positions
    const items = [];
    document.querySelectorAll('.org-item').forEach((el, index) => {
        const parentZone = el.parentElement;
        items.push({
            id: el.dataset.id,
            parent_id: parentZone.dataset.parentId || null,
            ordre: index
        });
    });

    showSaveStatus('saving');

    try {
        const response = await fetch(baseUrl + '/dps/api/organisation.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'reorder',
                items: items
            })
        });

        const result = await response.json();

        if (result.success) {
            showSaveStatus('saved');
        } else {
            showSaveStatus('error');
        }
    } catch (err) {
        console.error(err);
        showSaveStatus('error');
    }
}

function handleAdd(e) {
    // Géré par handleReorder
}

// Déplacer un élément vers le haut ou le bas
async function moveItem(id, direction) {
    const item = document.querySelector(`.org-item[data-id="${id}"]`);
    if (!item) return;

    const parent = item.parentElement;
    const siblings = Array.from(parent.querySelectorAll(':scope > .org-item'));
    const currentIndex = siblings.indexOf(item);

    if (direction === 'up' && currentIndex > 0) {
        // Monter: échanger avec l'élément précédent
        parent.insertBefore(item, siblings[currentIndex - 1]);
    } else if (direction === 'down' && currentIndex < siblings.length - 1) {
        // Descendre: insérer après l'élément suivant
        const nextSibling = siblings[currentIndex + 1];
        parent.insertBefore(nextSibling, item);
    } else {
        return; // Pas de mouvement possible
    }

    // Sauvegarder le nouvel ordre
    await handleReorder();
}

// Afficher le statut de sauvegarde
function showSaveStatus(status) {
    const el = document.getElementById('save-status');
    switch(status) {
        case 'saving':
            el.innerHTML = '<i class="bi bi-cloud-arrow-up"></i> Sauvegarde...';
            el.style.color = 'var(--fdb-warning)';
            break;
        case 'saved':
            el.innerHTML = '<i class="bi bi-check-circle"></i> Sauvegardé';
            el.style.color = 'var(--fdb-success)';
            setTimeout(() => { el.innerHTML = ''; }, 2000);
            break;
        case 'error':
            el.innerHTML = '<i class="bi bi-exclamation-circle"></i> Erreur';
            el.style.color = 'var(--fdb-danger)';
            break;
    }
}

// Initialiser
document.addEventListener('DOMContentLoaded', initSortable);
</script>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
