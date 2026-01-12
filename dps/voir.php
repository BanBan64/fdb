<?php
/**
 * FDB - Fêtes de Bayonne - Detail DPS
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$base_url = fdb_base_url();
$can_edit = fdb_has_permission('write');

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer le DPS (doit appartenir a l'édition courante)
if (!isset($_GET['id'])) {
    header('Location: ' . $base_url . '/dps/');
    exit;
}

$dps = db_fetch_one("
    SELECT d.*, d.adresse, d.latitude, d.longitude,
           e.annee, c.nom AS categorie_nom, c.couleur AS categorie_couleur, c.icone AS categorie_icone
    FROM fdb_dps d
    JOIN fdb_editions e ON d.edition_id = e.id
    LEFT JOIN fdb_dps_categories c ON d.categorie_id = c.id
    WHERE d.id = ? AND d.edition_id = ?
", [(int)$_GET['id'], $edition_id]);

if (!$dps) {
    fdb_set_flash('DPS non trouve', 'error');
    header('Location: ' . $base_url . '/dps/');
    exit;
}

// Normaliser les noms de colonnes (la table peut avoir 'date' ou 'date_dps')
if (!isset($dps['date']) && isset($dps['date_dps'])) {
    $dps['date'] = $dps['date_dps'];
}
// Valeurs par défaut pour les colonnes qui pourraient ne pas exister
if (!array_key_exists('heure_rassemblement', $dps)) {
    $dps['heure_rassemblement'] = null;
}
if (!array_key_exists('duree_forfaitaire_heures', $dps)) {
    $dps['duree_forfaitaire_heures'] = null;
}
if (!array_key_exists('mineurs_autorises', $dps)) {
    $dps['mineurs_autorises'] = 1;
}
if (!array_key_exists('actif', $dps)) {
    $dps['actif'] = 1;
}

// Organisation du DPS
$organisation = [];
$total_roles = 0;
$roles_count = [];
try {
    $organisation = db_fetch_all("
        SELECT * FROM fdb_dps_organisation
        WHERE dps_id = ?
        ORDER BY ordre
    ", [$dps['id']]);

    // Compter les rôles par type
    foreach ($organisation as $o) {
        if ($o['type'] === 'role' && $o['role_type']) {
            $roles_count[$o['role_type']] = ($roles_count[$o['role_type']] ?? 0) + 1;
            $total_roles++;
        }
    }
} catch (Exception $e) {
    // Table n'existe peut-être pas encore
    $organisation = [];
}

// Labels et ordre d'affichage des rôles
$roles_labels = [
    'chef_dispositif' => ['label' => 'Chef Dispo', 'short' => 'CD', 'color' => '#dc2626'],
    'chef_dispositif_adjoint' => ['label' => 'Chef Dispo Adj.', 'short' => 'CDA', 'color' => '#ef4444'],
    'chef_secteur' => ['label' => 'Chef Secteur', 'short' => 'CS', 'color' => '#ea580c'],
    'chef_secteur_adjoint' => ['label' => 'Chef Sect. Adj.', 'short' => 'CSA', 'color' => '#f97316'],
    'chef_secteur_stagiaire' => ['label' => 'Chef Sect. Stag.', 'short' => 'CSS', 'color' => '#fb923c'],
    'chef_poste' => ['label' => 'Chef Poste', 'short' => 'CP', 'color' => '#d97706'],
    'chef_equipe' => ['label' => "Chef d'Équipe", 'short' => 'CE', 'color' => '#ca8a04'],
    'conducteur_vps' => ['label' => 'Conducteur VPS', 'short' => 'CVPS', 'color' => '#16a34a'],
    'pse2' => ['label' => 'PSE2', 'short' => 'PSE2', 'color' => '#2563eb'],
    'pse1' => ['label' => 'PSE1', 'short' => 'PSE1', 'color' => '#7c3aed'],
    'logisticien' => ['label' => 'Logisticien', 'short' => 'LOG', 'color' => '#64748b'],
];

// Construire l'arbre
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

$page_title = $dps['nom'];
$breadcrumb = [
    ['label' => 'DPS', 'url' => $base_url . '/dps/'],
    ['label' => $dps['nom']]
];

ob_start();
?>

<div class="row g-4" style="display: flex; flex-wrap: wrap;">
    <!-- Informations DPS -->
    <div class="col-8" style="flex: 0 0 66.666%; max-width: 66.666%;">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-clipboard-pulse me-2"></i>Informations
                </h3>
                <?php if ($can_edit): ?>
                <div style="display: flex; gap: 6px;">
                    <a href="<?php echo $base_url; ?>/dps/organisation.php?id=<?php echo $dps['id']; ?>"
                       class="fdb-btn fdb-btn-sm fdb-btn-primary" title="Gérer l'organisation">
                        <i class="bi bi-diagram-3"></i>
                    </a>
                    <a href="<?php echo $base_url; ?>/dps/dupliquer.php?id=<?php echo $dps['id']; ?>"
                       class="fdb-btn fdb-btn-sm fdb-btn-outline" title="Dupliquer ce DPS">
                        <i class="bi bi-copy"></i>
                    </a>
                    <a href="<?php echo $base_url; ?>/dps/modifier.php?id=<?php echo $dps['id']; ?>"
                       class="fdb-btn fdb-btn-sm fdb-btn-outline" title="Modifier">
                        <i class="bi bi-pencil"></i>
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <div class="fdb-card-body" style="padding: 16px;">
                <!-- Ligne 1: Badges -->
                <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px;">
                    <span class="fdb-badge fdb-badge-<?php echo strtoupper($dps['type']) === 'NUIT' ? 'info' : 'warning'; ?>" style="font-size: 13px; padding: 6px 12px;">
                        <?php if (strtoupper($dps['type']) === 'NUIT'): ?>
                        <i class="bi bi-moon-stars" style="margin-right: 4px;"></i>Nuit
                        <?php else: ?>
                        <i class="bi bi-sun" style="margin-right: 4px;"></i>Jour
                        <?php endif; ?>
                    </span>
                    <?php if ($dps['categorie_nom']): ?>
                    <span style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 12px; border-radius: 6px; font-size: 13px; background: <?php echo fdb_h($dps['categorie_couleur'] ?: '#3b82f6'); ?>22;">
                        <i class="bi <?php echo fdb_h($dps['categorie_icone'] ?: 'bi-tag'); ?>" style="color: <?php echo fdb_h($dps['categorie_couleur'] ?: '#3b82f6'); ?>;"></i>
                        <span style="color: <?php echo fdb_h($dps['categorie_couleur'] ?: '#3b82f6'); ?>;"><?php echo fdb_h($dps['categorie_nom']); ?></span>
                    </span>
                    <?php endif; ?>
                    <?php if (empty($dps['actif'])): ?>
                    <span class="fdb-badge fdb-badge-secondary">Inactif</span>
                    <?php endif; ?>
                    <?php if (empty($dps['mineurs_autorises'])): ?>
                    <span class="fdb-badge fdb-badge-danger" title="Mineurs non autorisés">18+</span>
                    <?php endif; ?>
                </div>

                <!-- Grille d'informations -->
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px;">
                    <!-- Date -->
                    <div style="background: var(--fdb-dark-bg); padding: 12px; border-radius: 8px;">
                        <div style="font-size: 11px; text-transform: uppercase; color: var(--fdb-text-muted); margin-bottom: 4px;">
                            <i class="bi bi-calendar3" style="margin-right: 4px;"></i>Date
                        </div>
                        <div style="font-weight: 600; color: #fbbf24;"><?php echo fdb_formatDateFr($dps['date']); ?></div>
                    </div>

                    <!-- Horaires -->
                    <div style="background: var(--fdb-dark-bg); padding: 12px; border-radius: 8px;">
                        <div style="font-size: 11px; text-transform: uppercase; color: var(--fdb-text-muted); margin-bottom: 4px;">
                            <i class="bi bi-clock" style="margin-right: 4px;"></i>Horaires
                        </div>
                        <div style="font-weight: 600;">
                            <?php echo substr($dps['heure_debut'], 0, 5); ?> - <?php echo substr($dps['heure_fin'], 0, 5); ?>
                            <?php if ($dps['duree_forfaitaire_heures']): ?>
                            <span style="font-size: 12px; color: var(--fdb-text-muted); font-weight: normal;">(<?php echo $dps['duree_forfaitaire_heures']; ?>h)</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($dps['heure_rassemblement']): ?>
                        <div style="font-size: 12px; color: var(--fdb-text-muted); margin-top: 2px;">
                            Rassemblement: <?php echo substr($dps['heure_rassemblement'], 0, 5); ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Édition -->
                    <div style="background: var(--fdb-dark-bg); padding: 12px; border-radius: 8px;">
                        <div style="font-size: 11px; text-transform: uppercase; color: var(--fdb-text-muted); margin-bottom: 4px;">
                            <i class="bi bi-calendar-heart" style="margin-right: 4px;"></i>Édition
                        </div>
                        <div style="font-weight: 600;"><?php echo $dps['annee']; ?></div>
                    </div>

                    <?php if ($dps['lieu'] || !empty($dps['adresse'])): ?>
                    <!-- Localisation (pleine largeur) -->
                    <div style="background: var(--fdb-dark-bg); padding: 12px; border-radius: 8px; grid-column: span 3;">
                        <div style="font-size: 11px; text-transform: uppercase; color: var(--fdb-text-muted); margin-bottom: 4px;">
                            <i class="bi bi-geo-alt" style="margin-right: 4px;"></i>Localisation
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                            <div>
                                <?php if ($dps['lieu']): ?>
                                <span style="font-weight: 600;"><?php echo fdb_h($dps['lieu']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($dps['adresse'])): ?>
                                <span style="color: var(--fdb-text-muted);"> - <?php echo fdb_h($dps['adresse']); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($dps['latitude']) && !empty($dps['longitude'])): ?>
                            <a href="https://www.google.com/maps?q=<?php echo $dps['latitude']; ?>,<?php echo $dps['longitude']; ?>"
                               target="_blank" rel="noopener"
                               class="fdb-btn fdb-btn-sm fdb-btn-outline" style="padding: 4px 10px; font-size: 12px;">
                                <i class="bi bi-map" style="margin-right: 4px;"></i>Carte
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($dps['description']): ?>
                <!-- Description -->
                <div style="margin-top: 16px; padding: 12px; background: var(--fdb-dark-bg); border-radius: 8px;">
                    <div style="font-size: 11px; text-transform: uppercase; color: var(--fdb-text-muted); margin-bottom: 4px;">
                        <i class="bi bi-card-text" style="margin-right: 4px;"></i>Description
                    </div>
                    <div style="color: var(--fdb-text);"><?php echo nl2br(fdb_h($dps['description'])); ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Stats effectifs -->
    <div class="col-4" style="flex: 0 0 33.333%; max-width: 33.333%;">
        <div class="fdb-card" style="height: 100%;">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title" style="font-size: 14px;">
                    <i class="bi bi-people me-2"></i>Effectifs
                </h3>
                <span class="fdb-badge fdb-badge-primary" style="font-size: 16px; padding: 6px 12px;"><?php echo $total_roles; ?></span>
            </div>
            <div class="fdb-card-body" style="padding: 12px;">
                <?php if (empty($roles_count)): ?>
                <div style="text-align: center; color: var(--fdb-text-muted); padding: 16px;">
                    Aucun rôle défini
                </div>
                <?php else: ?>
                <div style="display: grid; grid-template-columns: 1fr; gap: 6px;">
                    <?php foreach ($roles_labels as $role_type => $info): ?>
                        <?php if (isset($roles_count[$role_type])): ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 8px 12px; background: <?php echo $info['color']; ?>15; border-radius: 6px;">
                            <span style="font-size: 12px; color: var(--fdb-text);"><?php echo $info['label']; ?></span>
                            <span style="font-weight: 700; font-size: 14px; color: <?php echo $info['color']; ?>; background: <?php echo $info['color']; ?>25; padding: 2px 8px; border-radius: 4px;"><?php echo $roles_count[$role_type]; ?></span>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Organisation -->
    <div class="col-12">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-diagram-3 me-2"></i>Organisation
                    <span class="fdb-badge fdb-badge-info ms-2"><?php echo $total_roles; ?> rôles</span>
                </h3>
                <?php if ($can_edit): ?>
                <a href="<?php echo $base_url; ?>/dps/organisation.php?id=<?php echo $dps['id']; ?>"
                   class="fdb-btn fdb-btn-sm fdb-btn-primary">
                    <i class="bi bi-pencil me-1"></i> Modifier
                </a>
                <?php endif; ?>
            </div>
            <div class="fdb-card-body">
                <?php if (empty($orgTree)): ?>
                <div class="fdb-empty-state" style="padding: 32px;">
                    <i class="bi bi-diagram-3" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
                    <p style="margin: 16px 0 0; color: var(--fdb-text-muted);">
                        Aucune organisation définie pour ce DPS
                    </p>
                    <?php if ($can_edit): ?>
                    <a href="<?php echo $base_url; ?>/dps/organisation.php?id=<?php echo $dps['id']; ?>" class="fdb-btn fdb-btn-primary mt-3">
                        <i class="bi bi-plus-circle me-1"></i> Configurer l'organisation
                    </a>
                    <?php endif; ?>
                </div>
                <?php else: ?>

                <style>
                .org-view-item { margin-bottom: 8px; }
                .org-view-header { display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: var(--fdb-dark-bg); border-radius: 6px; }
                .org-view-icon { width: 28px; height: 28px; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 12px; color: white; }
                .org-view-name { font-weight: 500; }
                .org-view-badge { font-size: 10px; padding: 2px 6px; border-radius: 4px; background: var(--fdb-border); color: var(--fdb-text-muted); margin-left: 8px; }
                .org-view-children { margin-left: 24px; padding-left: 16px; border-left: 2px solid var(--fdb-border); margin-top: 8px; }
                .icon-secteur { background: #3b82f6; }
                .icon-vps { background: #10b981; }
                .icon-equipe { background: #8b5cf6; }
                .icon-binome { background: #f59e0b; }
                .icon-poste_fixe { background: #ef4444; }
                .icon-role { background: #6b7280; }
                .icon-chef_dispositif, .icon-chef_dispositif_adjoint { background: #dc2626; }
                .icon-chef_secteur, .icon-chef_secteur_adjoint, .icon-chef_secteur_stagiaire { background: #ea580c; }
                .icon-chef_poste { background: #d97706; }
                .icon-chef_equipe { background: #ca8a04; }
                .icon-conducteur_vps { background: #16a34a; }
                .icon-pse2 { background: #2563eb; }
                .icon-pse1 { background: #7c3aed; }
                .icon-logisticien { background: #64748b; }
                </style>

                <?php
                $icons = [
                    'secteur' => 'bi-geo-alt',
                    'poste_fixe' => 'bi-pin-map',
                    'vps' => 'bi-truck',
                    'equipe' => 'bi-people',
                    'binome' => 'bi-person-badge',
                    'chef_dispositif' => 'bi-star-fill',
                    'chef_dispositif_adjoint' => 'bi-star-half',
                    'chef_secteur' => 'bi-flag',
                    'chef_secteur_adjoint' => 'bi-flag-fill',
                    'chef_secteur_stagiaire' => 'bi-mortarboard',
                    'chef_poste' => 'bi-person-check',
                    'chef_equipe' => 'bi-person-gear',
                    'conducteur_vps' => 'bi-car-front',
                    'pse2' => 'bi-heart-pulse',
                    'pse1' => 'bi-bandaid',
                    'logisticien' => 'bi-box-seam'
                ];

                function renderOrgItem($item, $icons) {
                    $iconClass = $item['type'] === 'role' ? ($item['role_type'] ?: 'role') : $item['type'];
                    $icon = $icons[$item['role_type'] ?? ''] ?? $icons[$item['type']] ?? 'bi-circle';
                    ?>
                    <div class="org-view-item">
                        <div class="org-view-header">
                            <div class="org-view-icon icon-<?php echo $iconClass; ?>">
                                <i class="bi <?php echo $icon; ?>"></i>
                            </div>
                            <span class="org-view-name"><?php echo fdb_h($item['nom']); ?></span>
                            <?php if ($item['role_type']): ?>
                            <span class="org-view-badge"><?php echo strtoupper(str_replace('_', ' ', $item['role_type'])); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($item['children'])): ?>
                        <div class="org-view-children">
                            <?php foreach ($item['children'] as $child): ?>
                            <?php renderOrgItem($child, $icons); ?>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php
                }

                foreach ($orgTree as $item) {
                    renderOrgItem($item, $icons);
                }
                ?>

                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
