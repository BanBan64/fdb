<?php
/**
 * FDB - Dashboard Disponibilités PC64
 * Statistiques et liste des réponses
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('read')) {
    fdb_set_flash("Accès refusé.", 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$base_url = fdb_base_url();
$edition = fdb_require_edition();
$edition_id = $edition['id'];

// Vérifier si les tables existent
$tables_ok = true;
try {
    db_fetch_one("SELECT 1 FROM fdb_questions LIMIT 1");
} catch (Exception $e) {
    $tables_ok = false;
}

// Statistiques générales
$total_membres = db_fetch_single("
    SELECT COUNT(*) FROM fdb_benevoles
    WHERE actif = 1 AND edition_id = ? AND departement_code = '64'
", [$edition_id]) ?: 0;

$total_repondants = 0;
$repondants_bearn = 0;
$repondants_pays_basque = 0;

if ($tables_ok) {
    $total_repondants = db_fetch_single("
        SELECT COUNT(DISTINCT benevole_id) FROM fdb_formulaire_reponses WHERE edition_id = ?
    ", [$edition_id]) ?: 0;

    $repondants_bearn = db_fetch_single("
        SELECT COUNT(DISTINCT r.benevole_id)
        FROM fdb_formulaire_reponses r
        JOIN fdb_benevoles b ON r.benevole_id = b.id
        WHERE r.edition_id = ? AND b.antenne = 'Béarn'
    ", [$edition_id]) ?: 0;

    $repondants_pays_basque = db_fetch_single("
        SELECT COUNT(DISTINCT r.benevole_id)
        FROM fdb_formulaire_reponses r
        JOIN fdb_benevoles b ON r.benevole_id = b.id
        WHERE r.edition_id = ? AND b.antenne = 'Pays Basque'
    ", [$edition_id]) ?: 0;
}

// Récupérer les questions avec statistiques
$questions_stats = [];
if ($tables_ok) {
    $questions = db_fetch_all("
        SELECT * FROM fdb_questions
        WHERE edition_id = ? AND actif = 1
        ORDER BY ordre
    ", [$edition_id]);

    foreach ($questions as $q) {
        $q['choix'] = db_fetch_all("
            SELECT c.*,
                   (SELECT COUNT(*) FROM fdb_formulaire_reponses r WHERE r.choix_id = c.id) as nb_reponses
            FROM fdb_choix c
            WHERE c.question_id = ? AND c.actif = 1
            ORDER BY c.ordre
        ", [$q['id']]);

        $questions_stats[] = $q;
    }
}

// Liste des répondants
$repondants = [];
if ($tables_ok && $total_repondants > 0) {
    $repondants = db_fetch_all("
        SELECT DISTINCT b.id, b.nom, b.prenom, b.antenne, b.email, b.telephone,
               (SELECT MAX(created_at) FROM fdb_formulaire_reponses r WHERE r.benevole_id = b.id AND r.edition_id = ?) as date_reponse
        FROM fdb_benevoles b
        JOIN fdb_formulaire_reponses r ON r.benevole_id = b.id AND r.edition_id = ?
        WHERE b.edition_id = ?
        ORDER BY date_reponse DESC
    ", [$edition_id, $edition_id, $edition_id]);
}

// URL du formulaire
$form_url = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'www.myprotec.org') . '/fdb/disponibilites64/formulaire.php';

$page_title = 'Disponibilités PC64';
$breadcrumb = [['label' => 'Disponibilités 64']];

ob_start();
?>

<style>
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 12px;
    padding: 20px;
    text-align: center;
}

.stat-card .value {
    font-size: 32px;
    font-weight: 700;
    color: var(--fdb-primary-light);
}

.stat-card .value.success { color: var(--fdb-success); }
.stat-card .value.purple { color: #6f42c1; }
.stat-card .value.red { color: #dc3545; }

.stat-card .label {
    color: var(--fdb-text-muted);
    font-size: 13px;
    margin-top: 4px;
}

.question-stats {
    margin-bottom: 20px;
}

.question-stats-title {
    font-weight: 600;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.question-type-badge {
    font-size: 10px;
    padding: 2px 8px;
    border-radius: 10px;
    font-weight: 600;
    text-transform: uppercase;
}

.question-type-badge.checkbox { background: #dbeafe; color: #1e40af; }
.question-type-badge.radio { background: #fce7f3; color: #9d174d; }

.bar-chart {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.bar-row {
    display: flex;
    align-items: center;
    gap: 12px;
}

.bar-label {
    width: 120px;
    font-size: 13px;
    text-align: right;
    flex-shrink: 0;
}

.bar-container {
    flex: 1;
    height: 28px;
    background: var(--fdb-bg);
    border-radius: 6px;
    overflow: hidden;
}

.bar-fill {
    height: 100%;
    border-radius: 6px;
    display: flex;
    align-items: center;
    padding-left: 10px;
    color: white;
    font-size: 12px;
    font-weight: 600;
    min-width: fit-content;
    transition: width 0.5s ease;
}

.bar-fill.blue { background: var(--fdb-primary); }

.bar-value {
    width: 60px;
    text-align: right;
    font-size: 13px;
    font-weight: 600;
    flex-shrink: 0;
}

.link-box {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.link-box input {
    flex: 1;
    min-width: 200px;
    padding: 8px 12px;
    background: var(--fdb-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    font-size: 12px;
    color: var(--fdb-text);
}

.respondent-table {
    font-size: 13px;
}

.respondent-table th {
    background: var(--fdb-primary);
    color: white;
    padding: 10px 12px;
    font-weight: 600;
}

.respondent-table td {
    padding: 10px 12px;
    border-bottom: 1px solid var(--fdb-border);
}

.respondent-table tr:hover td {
    background: var(--fdb-bg);
}

.antenne-badge {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
}

.antenne-badge.bearn { background: #ddd6fe; color: #5b21b6; }
.antenne-badge.pays-basque { background: #fecaca; color: #991b1b; }
.antenne-badge.reserve { background: #d1fae5; color: #065f46; }
</style>

<?php if (!$tables_ok): ?>
<div class="fdb-card">
    <div class="fdb-card-body" style="text-align: center; padding: 60px;">
        <i class="bi bi-database-exclamation" style="font-size: 64px; color: var(--fdb-text-muted);"></i>
        <h3 style="margin: 20px 0;">Installation requise</h3>
        <p style="color: var(--fdb-text-muted); margin-bottom: 24px;">
            Les tables du formulaire doivent être créées.
        </p>
        <a href="/fdb/sql/run_create_questions_choix.php" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-play-circle"></i> Exécuter la migration
        </a>
    </div>
</div>
<?php else: ?>

<!-- Statistiques principales -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="value"><?= $total_repondants ?></div>
        <div class="label">Réponses</div>
    </div>
    <div class="stat-card">
        <div class="value <?= $total_membres > 0 ? ($total_repondants / $total_membres >= 0.5 ? 'success' : '') : '' ?>">
            <?= $total_membres > 0 ? round($total_repondants / $total_membres * 100) : 0 ?>%
        </div>
        <div class="label">Taux de réponse</div>
    </div>
    <div class="stat-card">
        <div class="value purple"><?= $repondants_bearn ?></div>
        <div class="label">Béarn</div>
    </div>
    <div class="stat-card">
        <div class="value red"><?= $repondants_pays_basque ?></div>
        <div class="label">Pays Basque</div>
    </div>
</div>

<!-- Lien formulaire -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body" style="padding: 16px 20px;">
        <div class="link-box">
            <span style="color: var(--fdb-text-muted); font-size: 13px; white-space: nowrap;">
                <i class="bi bi-link-45deg"></i> Formulaire :
            </span>
            <input type="text" id="form-link" value="<?= htmlspecialchars($form_url) ?>" readonly>
            <button onclick="copyLink()" class="fdb-btn fdb-btn-sm fdb-btn-primary">
                <i class="bi bi-clipboard"></i> Copier
            </button>
            <a href="<?= $form_url ?>" target="_blank" class="fdb-btn fdb-btn-sm fdb-btn-outline">
                <i class="bi bi-box-arrow-up-right"></i> Ouvrir
            </a>
            <a href="configurer.php" class="fdb-btn fdb-btn-sm fdb-btn-outline">
                <i class="bi bi-gear"></i> Configurer
            </a>
        </div>
    </div>
</div>

<script>
function copyLink() {
    const input = document.getElementById('form-link');
    input.select();
    navigator.clipboard.writeText(input.value).then(() => {
        const btn = event.target.closest('button');
        const originalHTML = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check"></i> Copié !';
        btn.style.background = '#28a745';
        setTimeout(() => {
            btn.innerHTML = originalHTML;
            btn.style.background = '';
        }, 2000);
    });
}
</script>

<?php if ($total_repondants > 0 && !empty($questions_stats)): ?>

<!-- Statistiques par question -->
<div class="fdb-card mb-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title"><i class="bi bi-bar-chart"></i> Résultats par question</h3>
    </div>
    <div class="fdb-card-body">
        <?php foreach ($questions_stats as $q): ?>
        <?php if ($q['type'] !== 'text' && !empty($q['choix'])): ?>
        <div class="question-stats">
            <div class="question-stats-title">
                <span class="question-type-badge <?= $q['type'] ?>"><?= $q['type'] === 'radio' ? 'Choix unique' : 'Multiple' ?></span>
                <?= htmlspecialchars($q['titre']) ?>
            </div>

            <div class="bar-chart">
                <?php
                $max_reponses = max(array_column($q['choix'], 'nb_reponses')) ?: 1;
                foreach ($q['choix'] as $c):
                    $pct = round($c['nb_reponses'] / $max_reponses * 100);
                    $pct_total = $total_repondants > 0 ? round($c['nb_reponses'] / $total_repondants * 100) : 0;
                ?>
                <div class="bar-row">
                    <div class="bar-label"><?= htmlspecialchars($c['libelle']) ?></div>
                    <div class="bar-container">
                        <div class="bar-fill blue" style="width: <?= $pct ?>%;">
                            <?= $c['nb_reponses'] ?>
                        </div>
                    </div>
                    <div class="bar-value"><?= $pct_total ?>%</div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>

<!-- Liste des répondants -->
<div class="fdb-card">
    <div class="fdb-card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h3 class="fdb-card-title"><i class="bi bi-people"></i> Répondants (<?= $total_repondants ?>)</h3>
        <a href="export.php" class="fdb-btn fdb-btn-sm fdb-btn-outline">
            <i class="bi bi-download"></i> Exporter
        </a>
    </div>
    <div class="fdb-card-body" style="padding: 0; overflow-x: auto;">
        <table class="fdb-table respondent-table" style="width: 100%;">
            <thead>
                <tr>
                    <th>Nom</th>
                    <th>Antenne</th>
                    <th>Date réponse</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($repondants as $r): ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($r['prenom'] . ' ' . $r['nom']) ?></strong>
                    </td>
                    <td>
                        <?php if ($r['antenne']): ?>
                        <?php
                        $antenne_class = 'reserve';
                        if ($r['antenne'] === 'Béarn') $antenne_class = 'bearn';
                        elseif ($r['antenne'] === 'Pays Basque') $antenne_class = 'pays-basque';
                        ?>
                        <span class="antenne-badge <?= $antenne_class ?>"><?= htmlspecialchars($r['antenne']) ?></span>
                        <?php else: ?>
                        <span style="color: var(--fdb-text-muted);">-</span>
                        <?php endif; ?>
                    </td>
                    <td style="color: var(--fdb-text-muted); font-size: 12px;">
                        <?= $r['date_reponse'] ? date('d/m/Y H:i', strtotime($r['date_reponse'])) : '-' ?>
                    </td>
                    <td>
                        <a href="voir.php?id=<?= $r['id'] ?>" class="fdb-btn fdb-btn-sm fdb-btn-outline">
                            <i class="bi bi-eye"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif (empty($questions_stats)): ?>
<div class="fdb-card">
    <div class="fdb-card-body" style="text-align: center; padding: 60px;">
        <i class="bi bi-ui-checks" style="font-size: 64px; color: var(--fdb-text-muted);"></i>
        <h3 style="margin: 20px 0;">Aucune question configurée</h3>
        <p style="color: var(--fdb-text-muted); margin-bottom: 24px;">
            Configurez le formulaire pour commencer à collecter les disponibilités.
        </p>
        <a href="configurer.php" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-gear"></i> Configurer le formulaire
        </a>
    </div>
</div>

<?php else: ?>
<div class="fdb-card">
    <div class="fdb-card-body" style="text-align: center; padding: 60px;">
        <i class="bi bi-inbox" style="font-size: 64px; color: var(--fdb-text-muted);"></i>
        <h3 style="margin: 20px 0;">Aucune réponse</h3>
        <p style="color: var(--fdb-text-muted); margin-bottom: 24px;">
            Partagez le lien du formulaire pour collecter les disponibilités.
        </p>
        <a href="<?= $form_url ?>" target="_blank" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-box-arrow-up-right"></i> Tester le formulaire
        </a>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
