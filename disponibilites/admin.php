<?php
/**
 * FDB - Administration des Disponibilités
 * Vue d'ensemble des réponses des bénévoles
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

// Vérifier les permissions
fdb_require_permission('read');

$page_title = "Disponibilités";
$breadcrumb = [['label' => 'Disponibilités']];

$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Filtre par catégorie
$filter_categorie = $_GET['categorie'] ?? '';

// Récupérer les catégories disponibles
$categories = db_fetch_all("
    SELECT DISTINCT categorie FROM fdb_disponibilites_config
    WHERE edition_id = ? AND actif = 1
    ORDER BY categorie
", [$edition_id]);

// Récupérer les catégories depuis la base de donnees
$categories_labels = [];
try {
    $categories_db = db_fetch_all("
        SELECT code, nom FROM fdb_disponibilites_categories
        WHERE edition_id = ?
        ORDER BY ordre
    ", [$edition_id]);
    foreach ($categories_db as $cat) {
        $categories_labels[$cat['code']] = $cat['nom'];
    }
} catch (Exception $e) {
    // Fallback si la table n'existe pas encore
    $categories_labels = [
        'dps_nuit' => 'DPS NUIT',
        'dps_jour' => 'DPS JOURNEE',
        'logistique' => 'LOGISTIQUE',
        'universite' => 'DPS UNIVERSITE',
        'vaches' => 'COURSES DE VACHES',
        'evenement' => 'EVENEMENTS SPECIFIQUES'
    ];
}

// Récupérer les créneaux pour la catégorie sélectionnée (ou tous)
$creneaux_query = "
    SELECT * FROM fdb_disponibilites_config
    WHERE edition_id = ? AND actif = 1
";
$creneaux_params = [$edition_id];

if ($filter_categorie) {
    $creneaux_query .= " AND categorie = ?";
    $creneaux_params[] = $filter_categorie;
}

$creneaux_query .= " ORDER BY categorie, ordre";
$creneaux = db_fetch_all($creneaux_query, $creneaux_params);

// Récupérer les bénévoles qui ont repondu
$benevoles_réponses = db_fetch_all("
    SELECT DISTINCT b.id, b.nom, b.prenom, b.email,
           c.commentaire, c.email_contact, c.telephone_contact
    FROM fdb_benevoles b
    JOIN fdb_disponibilites d ON b.id = d.benevole_id AND d.edition_id = ?
    LEFT JOIN fdb_disponibilites_commentaires c ON b.id = c.benevole_id AND c.edition_id = ?
    WHERE b.edition_id = ?
    ORDER BY b.nom, b.prenom
", [$edition_id, $edition_id, $edition_id]);

// Récupérer toutes les réponses
$reponses_data = [];
if (!empty($benevoles_réponses)) {
    $all_reponses = db_fetch_all("
        SELECT benevole_id, config_id, reponse
        FROM fdb_disponibilites
        WHERE edition_id = ?
    ", [$edition_id]);

    foreach ($all_reponses as $r) {
        $reponses_data[$r['benevole_id']][$r['config_id']] = $r['reponse'];
    }
}

// Statistiques par créneau
$stats_creneaux = [];
foreach ($creneaux as $creneau) {
    $stats = db_fetch_one("
        SELECT
            COUNT(CASE WHEN reponse = 'oui' THEN 1 END) as oui,
            COUNT(CASE WHEN reponse = 'peut-etre' THEN 1 END) as peut_etre,
            COUNT(CASE WHEN reponse = 'non' THEN 1 END) as non
        FROM fdb_disponibilites
        WHERE edition_id = ? AND config_id = ?
    ", [$edition_id, $creneau['id']]);
    $stats_creneaux[$creneau['id']] = $stats;
}

// Statistiques générales
$stats_générales = [
    'nb_bénévoles_total' => db_fetch_single("SELECT COUNT(*) FROM fdb_benevoles WHERE edition_id = ? AND actif = 1", [$edition_id]) ?: 0,
    'nb_bénévoles_repondu' => count($benevoles_réponses),
];
$stats_générales['taux_réponse'] = $stats_générales['nb_bénévoles_total'] > 0
    ? round($stats_générales['nb_bénévoles_repondu'] * 100 / $stats_générales['nb_bénévoles_total'], 1)
    : 0;

ob_start();
?>

<!-- Statistiques générales -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 36px; font-weight: 700; color: var(--fdb-primary-light);">
                <?= $stats_générales['nb_bénévoles_repondu'] ?>
            </div>
            <div style="color: var(--fdb-text-muted); font-size: 13px;">Bénévoles ont répondu</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 36px; font-weight: 700; color: var(--fdb-success);">
                <?= $stats_générales['taux_réponse'] ?>%
            </div>
            <div style="color: var(--fdb-text-muted); font-size: 13px;">Taux de réponse</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 36px; font-weight: 700;">
                <?= count($creneaux) ?>
            </div>
            <div style="color: var(--fdb-text-muted); font-size: 13px;">Créneaux configures</div>
        </div>
    </div>
</div>

<!-- Actions -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="?categorie=" class="fdb-btn <?= !$filter_categorie ? 'fdb-btn-primary' : 'fdb-btn-outline' ?> fdb-btn-sm">
                Tous
            </a>
            <?php foreach ($categories as $cat): ?>
            <a href="?categorie=<?= urlencode($cat['categorie']) ?>"
               class="fdb-btn <?= $filter_categorie === $cat['categorie'] ? 'fdb-btn-primary' : 'fdb-btn-outline' ?> fdb-btn-sm">
                <?= fdb_h($categories_labels[$cat['categorie']] ?? $cat['categorie']) ?>
            </a>
            <?php endforeach; ?>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="index.php" target="_blank" class="fdb-btn fdb-btn-primary fdb-btn-sm">
                <i class="bi bi-box-arrow-up-right"></i>
                Formulaire public
            </a>
            <a href="configurer.php" class="fdb-btn fdb-btn-outline fdb-btn-sm">
                <i class="bi bi-gear"></i>
                Configurer
            </a>
            <a href="export.php<?= $filter_categorie ? '?categorie=' . urlencode($filter_categorie) : '' ?>"
               class="fdb-btn fdb-btn-outline fdb-btn-sm">
                <i class="bi bi-download"></i>
                Exporter CSV
            </a>
        </div>
    </div>
</div>

<?php if (empty($creneaux)): ?>
    <div class="fdb-card">
        <div class="fdb-card-body">
            <div class="fdb-empty-state">
                <i class="bi bi-calendar-x"></i>
                <p>Aucun créneau configure pour cette édition.</p>
                <a href="configurer.php" class="fdb-btn fdb-btn-primary" style="margin-top: 16px;">
                    <i class="bi bi-plus-lg"></i>
                    Configurer les créneaux
                </a>
            </div>
        </div>
    </div>
<?php elseif (empty($benevoles_réponses)): ?>
    <div class="fdb-card">
        <div class="fdb-card-body">
            <div class="fdb-empty-state">
                <i class="bi bi-inbox"></i>
                <p>Aucune réponse enregistree pour le moment.</p>
                <p style="font-size: 13px; color: var(--fdb-text-muted); margin-top: 8px;">
                    Lien du formulaire : <code>/fdb/disponibilites/</code>
                </p>
            </div>
        </div>
    </div>
<?php else: ?>

    <!-- Tableau des réponses -->
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-table"></i>
                Réponses des bénévoles
            </h3>
        </div>
        <div class="fdb-card-body" style="padding: 0; overflow-x: auto;">
            <table class="fdb-table" style="min-width: 100%;">
                <thead>
                    <tr>
                        <th style="position: sticky; left: 0; background: var(--fdb-card-bg); z-index: 10; min-width: 180px;">
                            Bénévole
                        </th>
                        <?php foreach ($creneaux as $creneau): ?>
                        <th style="text-align: center; min-width: 80px; font-size: 11px; padding: 8px 4px;">
                            <div style="font-weight: 600;"><?= fdb_h($creneau['nom']) ?></div>
                            <div style="font-weight: 400; color: var(--fdb-text-muted); font-size: 10px;">
                                <?= $stats_creneaux[$creneau['id']]['oui'] ?> <span style="color: var(--fdb-success);">oui</span>
                            </div>
                        </th>
                        <?php endforeach; ?>
                        <th style="min-width: 200px;">Commentaire</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($benevoles_réponses as $benevole): ?>
                    <tr>
                        <td style="position: sticky; left: 0; background: var(--fdb-card-bg); z-index: 5;">
                            <div style="font-weight: 500;"><?= fdb_h($benevole['nom'] . ' ' . $benevole['prenom']) ?></div>
                            <?php if ($benevole['email_contact'] || $benevole['telephone_contact']): ?>
                            <div style="font-size: 11px; color: var(--fdb-text-muted);">
                                <?= fdb_h($benevole['email_contact'] ?: $benevole['telephone_contact']) ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <?php foreach ($creneaux as $creneau): ?>
                        <td style="text-align: center; padding: 8px 4px;">
                            <?php
                            $reponse = $reponses_data[$benevole['id']][$creneau['id']] ?? '';
                            if ($reponse === 'oui'):
                            ?>
                                <span style="display: inline-block; width: 24px; height: 24px; border-radius: 50%; background: var(--fdb-success); color: white; line-height: 24px; font-size: 12px;">
                                    <i class="bi bi-check"></i>
                                </span>
                            <?php elseif ($reponse === 'non'): ?>
                                <span style="display: inline-block; width: 24px; height: 24px; border-radius: 50%; background: var(--fdb-danger); color: white; line-height: 24px; font-size: 12px;">
                                    <i class="bi bi-x"></i>
                                </span>
                            <?php elseif ($reponse === 'peut-etre'): ?>
                                <span style="display: inline-block; width: 24px; height: 24px; border-radius: 50%; background: var(--fdb-warning); color: #333; line-height: 24px; font-size: 12px; font-weight: 600;">
                                    ?
                                </span>
                            <?php else: ?>
                                <span style="color: var(--fdb-text-muted);">-</span>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                        <td style="font-size: 12px; max-width: 250px;">
                            <?php if ($benevole['commentaire']): ?>
                                <span title="<?= fdb_h($benevole['commentaire']) ?>">
                                    <?= fdb_h(mb_substr($benevole['commentaire'], 0, 80)) ?><?= mb_strlen($benevole['commentaire']) > 80 ? '...' : '' ?>
                                </span>
                            <?php else: ?>
                                <span style="color: var(--fdb-text-muted);">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Statistiques par créneau -->
    <div class="fdb-card" style="margin-top: 20px;">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-bar-chart"></i>
                Statistiques par créneau
            </h3>
        </div>
        <div class="fdb-card-body">
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px;">
                <?php foreach ($creneaux as $creneau): ?>
                <?php
                    $stats = $stats_creneaux[$creneau['id']];
                    $total = $stats['oui'] + $stats['peut_etre'] + $stats['non'];
                    $pct_oui = $total > 0 ? round($stats['oui'] * 100 / $total) : 0;
                ?>
                <div style="background: var(--fdb-bg); border-radius: 8px; padding: 12px;">
                    <div style="font-weight: 500; margin-bottom: 8px;"><?= fdb_h($creneau['nom']) ?></div>
                    <div style="display: flex; gap: 4px; margin-bottom: 8px; height: 6px; border-radius: 3px; overflow: hidden; background: var(--fdb-border);">
                        <?php if ($total > 0): ?>
                        <div style="width: <?= $pct_oui ?>%; background: var(--fdb-success);"></div>
                        <div style="width: <?= $total > 0 ? round($stats['peut_etre'] * 100 / $total) : 0 ?>%; background: var(--fdb-warning);"></div>
                        <div style="width: <?= $total > 0 ? round($stats['non'] * 100 / $total) : 0 ?>%; background: var(--fdb-danger);"></div>
                        <?php endif; ?>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--fdb-text-muted);">
                        <span><span style="color: var(--fdb-success);"><?= $stats['oui'] ?></span> oui</span>
                        <span><span style="color: var(--fdb-warning);"><?= $stats['peut_etre'] ?></span> ?</span>
                        <span><span style="color: var(--fdb-danger);"><?= $stats['non'] ?></span> non</span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

<?php endif; ?>

<?php
$page_content = ob_get_clean();
require FDB_ROOT . '/includes/layout.php';
?>
