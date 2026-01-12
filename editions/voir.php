<?php
/**
 * FDB - Dashboard d une edition
 * Utilise le layout partage
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$base_url = fdb_base_url();
$user = fdb_get_current_user();
$can_edit = fdb_has_permission('admin') || fdb_has_permission('adjoint');

$edition_id = (int)($_GET['id'] ?? 0);
if (!$edition_id) {
    header('Location: ' . $base_url);
    exit;
}

$edition = db_fetch_one("SELECT * FROM fdb_editions WHERE id = ?", [$edition_id]);
if (!$edition) {
    fdb_set_flash('Edition non trouvee', 'error');
    header('Location: ' . $base_url);
    exit;
}

$_SESSION['fdb_edition_id'] = $edition_id;
$current_edition = $edition;

// Statistiques depuis fdb_participants (table unifiee)
$stats_participants = db_fetch("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN source_type = 'pc64' THEN 1 ELSE 0 END) as total_pc64,
        SUM(CASE WHEN source_type = 'renfort' THEN 1 ELSE 0 END) as total_renforts,
        COUNT(DISTINCT departement) as nb_departements
    FROM fdb_participants
    WHERE edition_id = ?
", [$edition_id]);

$stats = [
    'pc64' => $stats_participants['total_pc64'] ?? 0,
    'renforts' => $stats_participants['total_renforts'] ?? 0,
    'dps' => db_fetch_one("SELECT COUNT(*) as n FROM fdb_dps WHERE edition_id = ?", [$edition_id])['n'] ?? 0,
    'departements' => $stats_participants['nb_departements'] ?? 0,
];

$dps_list = db_fetch_all("
    SELECT d.*,
           (SELECT COUNT(*) FROM fdb_postes WHERE dps_id = d.id) as nb_postes,
           (SELECT COUNT(*) FROM fdb_affectations a JOIN fdb_postes p ON a.poste_id = p.id WHERE p.dps_id = d.id) as nb_affectes
    FROM fdb_dps d
    WHERE d.edition_id = ?
    ORDER BY d.date_dps, d.heure_debut
    LIMIT 8
", [$edition_id]);

// Participants par departement (depuis fdb_participants)
$participants_par_dept = db_fetch_all("
    SELECT p.departement as code, d.nom, COUNT(p.id) as nb
    FROM fdb_participants p
    LEFT JOIN fdb_departements d ON d.code COLLATE utf8mb4_unicode_ci = p.departement COLLATE utf8mb4_unicode_ci
    WHERE p.edition_id = ?
    GROUP BY p.departement, d.nom
    ORDER BY nb DESC
    LIMIT 8
", [$edition_id]);

$page_title = 'Tableau de bord';

ob_start();
?>

<style>
    .fdb-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px; }
    .fdb-stat-card { background: var(--fdb-card-bg); border: 1px solid var(--fdb-border); border-radius: 12px; padding: 20px; display: flex; align-items: center; gap: 16px; }
    .fdb-stat-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px; }
    .fdb-stat-icon.purple { background: rgba(111, 66, 193, 0.2); color: #6f42c1; }
    .fdb-stat-icon.green { background: rgba(40, 167, 69, 0.2); color: var(--fdb-success); }
    .fdb-stat-icon.orange { background: rgba(255, 193, 7, 0.2); color: var(--fdb-warning); }
    .fdb-stat-icon.cyan { background: rgba(23, 162, 184, 0.2); color: #17a2b8; }
    .fdb-stat-value { font-size: 28px; font-weight: 700; }
    .fdb-stat-label { font-size: 13px; color: var(--fdb-text-muted); }
    .fdb-row { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
    @media (max-width: 1200px) { .fdb-row { grid-template-columns: 1fr; } }
    .fdb-dps-list { display: flex; flex-direction: column; gap: 8px; }
    .fdb-dps-item { display: flex; align-items: center; gap: 12px; padding: 12px; background: var(--fdb-bg); border-radius: 8px; }
    .fdb-dps-date { width: 45px; text-align: center; font-weight: 700; color: var(--fdb-primary-light); }
    .fdb-dps-date small { display: block; font-size: 10px; text-transform: uppercase; font-weight: 500; }
    .fdb-dps-info { flex: 1; }
    .fdb-dps-name { font-weight: 500; margin-bottom: 2px; }
    .fdb-dps-meta { font-size: 12px; color: var(--fdb-text-muted); }
    .fdb-dps-progress { text-align: right; }
    .fdb-dps-count { font-weight: 600; font-size: 14px; }
    .fdb-dept-list { display: flex; flex-direction: column; gap: 6px; }
    .fdb-dept-item { display: flex; align-items: center; gap: 12px; padding: 10px 12px; background: var(--fdb-bg); border-radius: 6px; }
    .fdb-dept-code { font-weight: 700; color: var(--fdb-primary-light); width: 30px; }
    .fdb-dept-name { flex: 1; }
    .fdb-dept-count { font-weight: 600; color: var(--fdb-text-muted); }
    .fdb-empty { text-align: center; padding: 32px; color: var(--fdb-text-muted); }
    .fdb-empty i { font-size: 32px; margin-bottom: 8px; }
</style>

<div class="fdb-stats">
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon purple"><i class="bi bi-person-badge"></i></div>
        <div>
            <div class="fdb-stat-value"><?= $stats['pc64'] ?></div>
            <div class="fdb-stat-label">PC64</div>
        </div>
    </div>
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon cyan"><i class="bi bi-people"></i></div>
        <div>
            <div class="fdb-stat-value"><?= $stats['renforts'] ?></div>
            <div class="fdb-stat-label">Renforts</div>
        </div>
    </div>
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon orange"><i class="bi bi-calendar-event"></i></div>
        <div>
            <div class="fdb-stat-value"><?= $stats['dps'] ?></div>
            <div class="fdb-stat-label">DPS planifies</div>
        </div>
    </div>
    <div class="fdb-stat-card">
        <div class="fdb-stat-icon green"><i class="bi bi-geo-alt"></i></div>
        <div>
            <div class="fdb-stat-value"><?= $stats['departements'] ?></div>
            <div class="fdb-stat-label">Departements</div>
        </div>
    </div>
</div>

<div class="fdb-row">
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title"><i class="bi bi-calendar-event"></i> DPS</h3>
            <?php if ($can_edit): ?>
            <a href="<?= $base_url ?>/dps/nouveau.php?edition=<?= $edition_id ?>" class="fdb-btn fdb-btn-sm fdb-btn-primary">
                <i class="bi bi-plus"></i> Ajouter
            </a>
            <?php endif; ?>
        </div>
        <div class="fdb-card-body">
            <?php if (empty($dps_list)): ?>
            <div class="fdb-empty"><i class="bi bi-calendar-x"></i><p>Aucun DPS cree</p></div>
            <?php else: ?>
            <div class="fdb-dps-list">
                <?php foreach ($dps_list as $dps): ?>
                <div class="fdb-dps-item">
                    <div class="fdb-dps-date"><?= date('d', strtotime($dps['date_dps'])) ?><small><?= date('M', strtotime($dps['date_dps'])) ?></small></div>
                    <div class="fdb-dps-info">
                        <div class="fdb-dps-name"><?= fdb_h($dps['nom']) ?></div>
                        <div class="fdb-dps-meta">
                            <span class="fdb-badge fdb-badge-<?= strtolower($dps['type']) === 'nuit' ? 'dark' : 'info' ?>"><?= ucfirst($dps['type']) ?></span>
                            <?php if ($dps['heure_debut']): ?><?= substr($dps['heure_debut'], 0, 5) ?> - <?= substr($dps['heure_fin'], 0, 5) ?><?php endif; ?>
                        </div>
                    </div>
                    <div class="fdb-dps-progress"><div class="fdb-dps-count"><?= $dps['nb_affectes'] ?>/<?= $dps['nb_postes'] ?></div></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title"><i class="bi bi-geo-alt"></i> Participants par departement</h3>
            <a href="<?= $base_url ?>/participants/" class="fdb-btn fdb-btn-sm fdb-btn-outline">Voir tous</a>
        </div>
        <div class="fdb-card-body">
            <?php if (empty($participants_par_dept)): ?>
            <div class="fdb-empty"><i class="bi bi-people"></i><p>Aucun participant</p></div>
            <?php else: ?>
            <div class="fdb-dept-list">
                <?php foreach ($participants_par_dept as $dept): ?>
                <div class="fdb-dept-item">
                    <span class="fdb-dept-code"><?= fdb_h($dept['code']) ?></span>
                    <span class="fdb-dept-name"><?= fdb_h($dept['nom'] ?: 'Non defini') ?></span>
                    <span class="fdb-dept-count"><?= $dept['nb'] ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
