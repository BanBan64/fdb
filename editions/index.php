<?php
/**
 * FDB - Liste des éditions
 * Affiche toutes les années créées avec leurs statistiques
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$can_edit = fdb_has_permission('admin');
$base_url = fdb_base_url();

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'changer_statut' && $id > 0) {
        $nouveau_statut = $_POST['statut'] ?? '';
        $statuts_valides = ['preparation', 'active', 'terminee', 'archivee'];

        if (in_array($nouveau_statut, $statuts_valides)) {
            // Si on active cette édition, désactiver les autres
            if ($nouveau_statut === 'active') {
                db_execute("UPDATE fdb_editions SET statut = 'preparation' WHERE statut = 'active'");
            }
            db_execute("UPDATE fdb_editions SET statut = ? WHERE id = ?", [$nouveau_statut, $id]);
            fdb_set_flash('Statut mis à jour', 'success');
        }
        header('Location: ' . $base_url . '/editions/');
        exit;
    }

    if ($action === 'supprimer' && $id > 0) {
        // Vérifier qu'il n'y a pas de données liées
        $stats = db_fetch_one("
            SELECT
                (SELECT COUNT(*) FROM fdb_dps WHERE edition_id = ?) as nb_dps,
                (SELECT COUNT(*) FROM fdb_benevoles WHERE edition_id = ?) as nb_bénévoles
        ", [$id, $id]);

        if ($stats['nb_dps'] > 0 || $stats['nb_bénévoles'] > 0) {
            fdb_set_flash('Impossible de supprimer : cette édition contient des données', 'error');
        } else {
            db_execute("DELETE FROM fdb_editions WHERE id = ?", [$id]);
            fdb_set_flash('Édition supprimée', 'success');
        }
        header('Location: ' . $base_url . '/editions/');
        exit;
    }
}

// Récupérer les éditions avec statistiques
$editions = db_fetch_all("
    SELECT e.*,
           (SELECT COUNT(*) FROM fdb_dps WHERE edition_id = e.id) as nb_dps,
           (SELECT COUNT(*) FROM fdb_benevoles WHERE edition_id = e.id) as nb_bénévoles,
           (SELECT COUNT(*) FROM fdb_vehicules WHERE edition_id = e.id) as nb_véhicules,
           (SELECT COUNT(DISTINCT departement_code) FROM fdb_benevoles WHERE edition_id = e.id) as nb_départements
    FROM fdb_editions e
    ORDER BY e.annee DESC
");

$page_title = 'Éditions';
$breadcrumb = [['label' => 'Éditions']];

ob_start();
?>

<div class="fdb-page-header">
    <div>
        <h1><i class="bi bi-calendar3"></i> Éditions</h1>
        <p class="text-muted">Gérez les différentes années des Fêtes de Bayonne</p>
    </div>
    <?php if ($can_edit): ?>
    <a href="<?= $base_url ?>/editions/nouveau.php" class="fdb-btn fdb-btn-primary">
        <i class="bi bi-plus-circle"></i> Nouvelle édition
    </a>
    <?php endif; ?>
</div>

<?php if (empty($editions)): ?>
<div class="fdb-card">
    <div class="fdb-empty-state">
        <i class="bi bi-calendar-x"></i>
        <h3>Aucune édition</h3>
        <p>Créez votre première édition pour commencer à gérer les Fêtes de Bayonne.</p>
        <?php if ($can_edit): ?>
        <a href="<?= $base_url ?>/editions/nouveau.php" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-plus-circle"></i> Créer la première édition
        </a>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>

<div class="fdb-editions-grid">
    <?php foreach ($editions as $edition): ?>
    <?php
        $statut_classes = [
            'preparation' => 'fdb-badge-warning',
            'active' => 'fdb-badge-success',
            'terminee' => 'fdb-badge-secondary',
            'archivee' => 'fdb-badge-dark'
        ];
        $statut_labels = [
            'preparation' => 'En préparation',
            'active' => 'Active',
            'terminee' => 'Terminée',
            'archivee' => 'Archivée'
        ];
        $statut_class = $statut_classes[$edition['statut']] ?? 'fdb-badge-secondary';
        $statut_label = $statut_labels[$edition['statut']] ?? $edition['statut'];
        $is_active = $edition['statut'] === 'active';
    ?>
    <div class="fdb-edition-card <?= $is_active ? 'active' : '' ?>">
        <div class="fdb-edition-header">
            <div class="fdb-edition-year"><?= fdb_h($edition['annee']) ?></div>
            <span class="fdb-badge <?= $statut_class ?>"><?= $statut_label ?></span>
        </div>

        <div class="fdb-edition-dates">
            <i class="bi bi-calendar-range"></i>
            <?= fdb_formatDateFr($edition['date_debut']) ?> → <?= fdb_formatDateFr($edition['date_fin']) ?>
        </div>

        <div class="fdb-edition-stats">
            <div class="fdb-stat">
                <span class="fdb-stat-value"><?= $edition['nb_bénévoles'] ?></span>
                <span class="fdb-stat-label">Bénévoles</span>
            </div>
            <div class="fdb-stat">
                <span class="fdb-stat-value"><?= $edition['nb_dps'] ?></span>
                <span class="fdb-stat-label">DPS</span>
            </div>
            <div class="fdb-stat">
                <span class="fdb-stat-value"><?= $edition['nb_véhicules'] ?></span>
                <span class="fdb-stat-label">Véhicules</span>
            </div>
            <div class="fdb-stat">
                <span class="fdb-stat-value"><?= $edition['nb_départements'] ?></span>
                <span class="fdb-stat-label">Depts</span>
            </div>
        </div>

        <div class="fdb-edition-tarifs">
            <small>
                <i class="bi bi-currency-euro"></i>
                IS: <?= number_format($edition['tarif_heure_is'], 2, ',', '') ?>€/h |
                VPS: <?= number_format($edition['tarif_jour_vps'], 0) ?>€/j
            </small>
        </div>

        <div class="fdb-edition-actions">
            <a href="<?= $base_url ?>/editions/voir.php?id=<?= $edition['id'] ?>" class="fdb-btn fdb-btn-primary fdb-btn-sm">
                <i class="bi bi-box-arrow-in-right"></i> Accéder
            </a>

            <?php if ($can_edit): ?>
            <a href="<?= $base_url ?>/editions/nouveau.php?id=<?= $edition['id'] ?>" class="fdb-btn fdb-btn-outline fdb-btn-sm" title="Modifier">
                <i class="bi bi-pencil"></i>
            </a>

            <div class="fdb-dropdown">
                <button class="fdb-btn fdb-btn-outline fdb-btn-sm" title="Plus d'actions">
                    <i class="bi bi-three-dots-vertical"></i>
                </button>
                <div class="fdb-dropdown-menu">
                    <?php if ($edition['statut'] !== 'active'): ?>
                    <form method="post" style="display: contents;">
                        <?= CsrfProtection::getTokenField() ?>
                        <input type="hidden" name="action" value="changer_statut">
                        <input type="hidden" name="id" value="<?= $edition['id'] ?>">
                        <input type="hidden" name="statut" value="active">
                        <button type="submit" class="fdb-dropdown-item">
                            <i class="bi bi-check-circle"></i> Activer
                        </button>
                    </form>
                    <?php endif; ?>

                    <?php if ($edition['statut'] === 'active'): ?>
                    <form method="post" style="display: contents;">
                        <?= CsrfProtection::getTokenField() ?>
                        <input type="hidden" name="action" value="changer_statut">
                        <input type="hidden" name="id" value="<?= $edition['id'] ?>">
                        <input type="hidden" name="statut" value="terminee">
                        <button type="submit" class="fdb-dropdown-item">
                            <i class="bi bi-flag"></i> Marquer terminée
                        </button>
                    </form>
                    <?php endif; ?>

                    <a href="<?= $base_url ?>/editions/dupliquer.php?id=<?= $edition['id'] ?>" class="fdb-dropdown-item">
                        <i class="bi bi-files"></i> Dupliquer vers nouvelle année
                    </a>

                    <?php if ($edition['nb_dps'] == 0 && $edition['nb_bénévoles'] == 0): ?>
                    <hr class="fdb-dropdown-divider">
                    <form method="post" style="display: contents;" onsubmit="return confirm('Supprimer cette édition ?');">
                        <?= CsrfProtection::getTokenField() ?>
                        <input type="hidden" name="action" value="supprimer">
                        <input type="hidden" name="id" value="<?= $edition['id'] ?>">
                        <button type="submit" class="fdb-dropdown-item text-danger">
                            <i class="bi bi-trash"></i> Supprimer
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php endif; ?>

<style>
.fdb-page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}
.fdb-page-header h1 {
    margin: 0;
    font-size: 24px;
}
.fdb-page-header p {
    margin: 4px 0 0;
    font-size: 14px;
}

.fdb-editions-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 20px;
}

.fdb-edition-card {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 12px;
    padding: 20px;
    transition: all 0.2s;
}
.fdb-edition-card:hover {
    border-color: var(--fdb-primary);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}
.fdb-edition-card.active {
    border-color: var(--fdb-success);
    border-width: 2px;
}

.fdb-edition-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}
.fdb-edition-year {
    font-size: 32px;
    font-weight: 700;
    color: var(--fdb-primary);
}

.fdb-edition-dates {
    color: var(--fdb-text-muted);
    font-size: 14px;
    margin-bottom: 16px;
}
.fdb-edition-dates i {
    margin-right: 6px;
}

.fdb-edition-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 8px;
    background: var(--fdb-bg);
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 12px;
}
.fdb-stat {
    text-align: center;
}
.fdb-stat-value {
    display: block;
    font-size: 20px;
    font-weight: 600;
    color: var(--fdb-text);
}
.fdb-stat-label {
    font-size: 11px;
    color: var(--fdb-text-muted);
    text-transform: uppercase;
}

.fdb-edition-tarifs {
    color: var(--fdb-text-muted);
    margin-bottom: 16px;
}

.fdb-edition-actions {
    display: flex;
    gap: 8px;
}

.fdb-empty-state {
    text-align: center;
    padding: 60px 20px;
}
.fdb-empty-state i {
    font-size: 64px;
    color: var(--fdb-text-muted);
    margin-bottom: 16px;
}
.fdb-empty-state h3 {
    margin: 0 0 8px;
    color: var(--fdb-text);
}
.fdb-empty-state p {
    color: var(--fdb-text-muted);
    margin-bottom: 20px;
}

/* Dropdown */
.fdb-dropdown {
    position: relative;
}
.fdb-dropdown-menu {
    display: none;
    position: absolute;
    right: 0;
    top: 100%;
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 8px;
    min-width: 200px;
    padding: 8px 0;
    z-index: 100;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}
.fdb-dropdown:hover .fdb-dropdown-menu,
.fdb-dropdown:focus-within .fdb-dropdown-menu {
    display: block;
}
.fdb-dropdown-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    color: var(--fdb-text);
    text-decoration: none;
    border: none;
    background: none;
    width: 100%;
    text-align: left;
    cursor: pointer;
    font-size: 14px;
}
.fdb-dropdown-item:hover {
    background: var(--fdb-hover);
}
.fdb-dropdown-item.text-danger {
    color: var(--fdb-danger);
}
.fdb-dropdown-divider {
    border: none;
    border-top: 1px solid var(--fdb-border);
    margin: 8px 0;
}
</style>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
