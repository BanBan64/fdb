<?php
/**
 * FDB - Detail d'une reponse Disponibilites PC64
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('read')) {
    fdb_set_flash("Acces refuse.", 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$base_url = fdb_base_url();
$edition = fdb_require_edition();

// Recuperer la reponse
$id = (int)($_GET['id'] ?? 0);
$reponse = db_fetch_one("
    SELECT
        r.*,
        b.nom, b.prenom, b.email AS membre_email, b.telephone AS membre_tel, b.numero_eprotec
    FROM fdb_reponses_dispo_64 r
    JOIN fdb_benevoles b ON r.benevole_id = b.id
    WHERE r.id = ?
", [$id]);

if (!$reponse) {
    fdb_set_flash("Reponse non trouvee.", 'error');
    header('Location: ' . $base_url . '/disponibilites64/');
    exit;
}

// Suppression
if (isset($_POST['delete']) && fdb_has_permission('write')) {
    db_execute("DELETE FROM fdb_reponses_dispo_64 WHERE id = ?", [$id]);
    fdb_set_flash("Reponse supprimee.", 'success');
    header('Location: ' . $base_url . '/disponibilites64/');
    exit;
}

$page_title = 'Reponse de ' . $reponse['prenom'] . ' ' . $reponse['nom'];
$breadcrumb = [
    ['label' => 'Disponibilites 64', 'url' => $base_url . '/disponibilites64/'],
    ['label' => $reponse['prenom'] . ' ' . $reponse['nom']]
];

ob_start();
?>

<style>
.response-header {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 24px;
}

.response-avatar {
    width: 80px;
    height: 80px;
    background: var(--fdb-primary);
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    font-weight: 700;
}

.response-info h2 {
    margin: 0 0 8px 0;
    font-size: 24px;
}

.response-meta {
    color: var(--fdb-text-muted);
    font-size: 13px;
}

.detail-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
}

.detail-section {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 12px;
    padding: 20px;
}

.detail-section h4 {
    font-size: 14px;
    font-weight: 600;
    color: var(--fdb-text-muted);
    text-transform: uppercase;
    letter-spacing: 1px;
    margin: 0 0 16px 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px solid var(--fdb-border);
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-label {
    color: var(--fdb-text-muted);
    font-size: 13px;
}

.detail-value {
    font-weight: 600;
}

.badge-yes {
    background: var(--fdb-success);
    color: white;
    padding: 4px 10px;
    border-radius: 4px;
    font-size: 12px;
}

.badge-no {
    background: var(--fdb-border);
    color: var(--fdb-text-muted);
    padding: 4px 10px;
    border-radius: 4px;
    font-size: 12px;
}

.days-display {
    display: flex;
    gap: 8px;
}

.day-box {
    width: 50px;
    text-align: center;
    padding: 8px;
    border-radius: 8px;
    font-size: 12px;
}

.day-box.active {
    background: var(--fdb-success);
    color: white;
}

.day-box.inactive {
    background: var(--fdb-bg);
    color: var(--fdb-text-muted);
}

.day-box .day-name {
    font-weight: 600;
}

.comment-box {
    background: var(--fdb-bg);
    border-radius: 8px;
    padding: 16px;
    font-style: italic;
    color: var(--fdb-text);
}
</style>

<div class="response-header">
    <div class="response-avatar">
        <?= strtoupper(substr($reponse['prenom'], 0, 1) . substr($reponse['nom'], 0, 1)) ?>
    </div>
    <div class="response-info">
        <h2><?= fdb_h($reponse['prenom'] . ' ' . $reponse['nom']) ?></h2>
        <div class="response-meta">
            <i class="bi bi-clock me-1"></i>
            Repondu le <?= date('d/m/Y a H:i', strtotime($reponse['created_at'])) ?>
            <?php if ($reponse['updated_at'] !== $reponse['created_at']): ?>
            | Modifie le <?= date('d/m/Y a H:i', strtotime($reponse['updated_at'])) ?>
            <?php endif; ?>
        </div>
    </div>
    <div style="flex: 1;"></div>
    <a href="<?= $base_url ?>/disponibilites64/" class="fdb-btn fdb-btn-outline">
        <i class="bi bi-arrow-left me-1"></i> Retour
    </a>
</div>

<!-- Jours de disponibilite -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body">
        <h4 style="margin: 0 0 16px 0;"><i class="bi bi-calendar3 me-2"></i>Disponibilites</h4>
        <div class="days-display">
            <div class="day-box <?= $reponse['dispo_mercredi'] ? 'active' : 'inactive' ?>">
                <div class="day-name">Mer</div>
                <i class="bi bi-<?= $reponse['dispo_mercredi'] ? 'check' : 'x' ?>"></i>
            </div>
            <div class="day-box <?= $reponse['dispo_jeudi'] ? 'active' : 'inactive' ?>">
                <div class="day-name">Jeu</div>
                <i class="bi bi-<?= $reponse['dispo_jeudi'] ? 'check' : 'x' ?>"></i>
            </div>
            <div class="day-box <?= $reponse['dispo_vendredi'] ? 'active' : 'inactive' ?>">
                <div class="day-name">Ven</div>
                <i class="bi bi-<?= $reponse['dispo_vendredi'] ? 'check' : 'x' ?>"></i>
            </div>
            <div class="day-box <?= $reponse['dispo_samedi'] ? 'active' : 'inactive' ?>">
                <div class="day-name">Sam</div>
                <i class="bi bi-<?= $reponse['dispo_samedi'] ? 'check' : 'x' ?>"></i>
            </div>
            <div class="day-box <?= $reponse['dispo_dimanche'] ? 'active' : 'inactive' ?>">
                <div class="day-name">Dim</div>
                <i class="bi bi-<?= $reponse['dispo_dimanche'] ? 'check' : 'x' ?>"></i>
            </div>
        </div>
    </div>
</div>

<div class="detail-grid">
    <!-- Preferences -->
    <div class="detail-section">
        <h4><i class="bi bi-sliders"></i> Preferences</h4>
        <div class="detail-row">
            <span class="detail-label">Preference horaire</span>
            <span class="detail-value">
                <?php if ($reponse['pref_nuit']): ?>
                <span class="badge-yes"><i class="bi bi-moon"></i> Nuits</span>
                <?php elseif ($reponse['pref_jour']): ?>
                <span class="badge-yes" style="background: #fbbf24; color: #78350f;"><i class="bi bi-sun"></i> Jours</span>
                <?php else: ?>
                <span class="badge-no">Indifferent</span>
                <?php endif; ?>
            </span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Volontaire VAC</span>
            <span class="detail-value">
                <?= $reponse['volontaire_vac'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?>
            </span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Volontaire Logistique</span>
            <span class="detail-value">
                <?= $reponse['volontaire_log'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?>
            </span>
        </div>
    </div>

    <!-- Competences -->
    <div class="detail-section">
        <h4><i class="bi bi-award"></i> Competences</h4>
        <div class="detail-row">
            <span class="detail-label">PSE1</span>
            <span class="detail-value"><?= $reponse['competence_pse1'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">PSE2</span>
            <span class="detail-value"><?= $reponse['competence_pse2'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">CI</span>
            <span class="detail-value"><?= $reponse['competence_ci'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Chef d'Equipe</span>
            <span class="detail-value"><?= $reponse['competence_chef_equipe'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Chef de Secteur</span>
            <span class="detail-value"><?= $reponse['competence_chef_secteur'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Chef de Dispositif</span>
            <span class="detail-value"><?= $reponse['competence_chef_dispositif'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Permis VPS</span>
            <span class="detail-value"><?= $reponse['permis_vps'] ? '<span class="badge-yes">Oui</span>' : '<span class="badge-no">Non</span>' ?></span>
        </div>
    </div>

    <!-- Contact -->
    <div class="detail-section">
        <h4><i class="bi bi-person-lines-fill"></i> Contact</h4>
        <div class="detail-row">
            <span class="detail-label">Email</span>
            <span class="detail-value"><?= fdb_h($reponse['email_contact'] ?: $reponse['membre_email'] ?: '-') ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Telephone</span>
            <span class="detail-value"><?= fdb_h($reponse['telephone_contact'] ?: $reponse['membre_tel'] ?: '-') ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">N° eProtec</span>
            <span class="detail-value"><?= fdb_h($reponse['numero_eprotec'] ?: '-') ?></span>
        </div>
    </div>

    <!-- Metadata -->
    <div class="detail-section">
        <h4><i class="bi bi-info-circle"></i> Informations</h4>
        <div class="detail-row">
            <span class="detail-label">Date reponse</span>
            <span class="detail-value"><?= date('d/m/Y H:i', strtotime($reponse['created_at'])) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">IP</span>
            <span class="detail-value" style="font-size: 12px;"><?= fdb_h($reponse['ip_address'] ?: '-') ?></span>
        </div>
    </div>
</div>

<?php if ($reponse['commentaires']): ?>
<div class="fdb-card mt-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title"><i class="bi bi-chat-dots me-2"></i>Commentaires</h3>
    </div>
    <div class="fdb-card-body">
        <div class="comment-box">
            <?= nl2br(fdb_h($reponse['commentaires'])) ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (fdb_has_permission('write')): ?>
<div class="mt-4">
    <form method="post" onsubmit="return confirm('Supprimer cette reponse ?');" style="display: inline;">
        <input type="hidden" name="delete" value="1">
        <button type="submit" class="fdb-btn fdb-btn-danger">
            <i class="bi bi-trash me-1"></i> Supprimer cette reponse
        </button>
    </form>
</div>
<?php endif; ?>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
