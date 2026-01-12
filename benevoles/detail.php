<?php
/**
 * FDB - Fiche individuelle d'un bénévole
 * Affichage et modification des informations
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

$id = intval($_GET['id'] ?? 0);
if (!$id) {
    header('Location: index.php');
    exit;
}

// Récupérer les compétences disponibles
$competences = db_fetch_all("SELECT * FROM fdb_competences WHERE actif = 1 ORDER BY niveau_hierarchique IS NULL, niveau_hierarchique, libelle");

// Traitement des modifications
$message = null;
$message_type = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_info') {
        $nom = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $date_naissance = !empty($_POST['date_naissance']) ? $_POST['date_naissance'] : null;
        $sexe = in_array($_POST['sexe'] ?? '', ['H', 'F']) ? $_POST['sexe'] : null;
        $email = trim($_POST['email'] ?? '');
        $telephone = trim($_POST['telephone'] ?? '');
        $volontaire_vac = isset($_POST['volontaire_vac']) ? 1 : 0;
        $volontaire_log = isset($_POST['volontaire_log']) ? 1 : 0;
        $notes = trim($_POST['notes'] ?? '');

        db_execute("
            UPDATE fdb_benevoles SET
                nom = ?, prenom = ?, date_naissance = ?, sexe = ?,
                email = ?, telephone = ?, volontaire_vac = ?, volontaire_log = ?, notes = ?
            WHERE id = ? AND edition_id = ?
        ", [$nom, $prenom, $date_naissance, $sexe, $email, $telephone, $volontaire_vac, $volontaire_log, $notes, $id, $edition_id]);

        $message = "Informations mises à jour.";
        $message_type = "success";
    }

    if ($action === 'update_dispos') {
        $dispo_mercredi = isset($_POST['dispo_mercredi']) ? 1 : 0;
        $dispo_jeudi = isset($_POST['dispo_jeudi']) ? 1 : 0;
        $dispo_vendredi = isset($_POST['dispo_vendredi']) ? 1 : 0;
        $dispo_samedi = isset($_POST['dispo_samedi']) ? 1 : 0;
        $dispo_dimanche = isset($_POST['dispo_dimanche']) ? 1 : 0;

        db_execute("
            UPDATE fdb_benevoles SET
                dispo_mercredi = ?, dispo_jeudi = ?, dispo_vendredi = ?, dispo_samedi = ?, dispo_dimanche = ?
            WHERE id = ? AND edition_id = ?
        ", [$dispo_mercredi, $dispo_jeudi, $dispo_vendredi, $dispo_samedi, $dispo_dimanche, $id, $edition_id]);

        $message = "Disponibilités mises à jour.";
        $message_type = "success";
    }

    if ($action === 'update_competences') {
        // Supprimer les anciennes compétences
        db_execute("DELETE FROM fdb_benevole_competences WHERE benevole_id = ?", [$id]);

        // Ajouter les nouvelles
        $comp_ids = $_POST['competences'] ?? [];
        foreach ($comp_ids as $comp_id) {
            db_execute("INSERT INTO fdb_benevole_competences (benevole_id, competence_id) VALUES (?, ?)", [$id, intval($comp_id)]);
        }

        $message = "Compétences mises à jour.";
        $message_type = "success";
    }
}

// Récupérer le bénévole
$benevole = db_fetch("
    SELECT b.*, d.nom as departement_nom
    FROM fdb_benevoles b
    LEFT JOIN fdb_departements d ON d.code = b.departement
    WHERE b.id = ? AND b.edition_id = ?
", [$id, $edition_id]);

if (!$benevole) {
    fdb_flash('error', 'Bénévole introuvable.');
    header('Location: index.php');
    exit;
}

// Récupérer les compétences du bénévole
$benevole_competences = db_fetch_all("
    SELECT c.* FROM fdb_competences c
    INNER JOIN fdb_benevole_competences bc ON bc.competence_id = c.id
    WHERE bc.benevole_id = ?
    ORDER BY c.niveau_hierarchique IS NULL, c.niveau_hierarchique
", [$id]);
$benevole_comp_ids = array_column($benevole_competences, 'id');

// Calculer l'âge
$age = null;
if ($benevole['date_naissance']) {
    $birth = new DateTime($benevole['date_naissance']);
    $today = new DateTime();
    $age = $birth->diff($today)->y;
}

// Variables du layout
$page_title = $benevole['prenom'] . ' ' . $benevole['nom'];
$breadcrumb = [
    ['label' => 'Bénévoles', 'url' => 'index.php'],
    ['label' => $benevole['prenom'] . ' ' . $benevole['nom']]
];

// Contenu de la page
ob_start();
?>

<?php if ($message): ?>
    <div class="fdb-alert fdb-alert-<?= $message_type ?>">
        <?= htmlspecialchars($message) ?>
        <button type="button" class="fdb-alert-close" onclick="this.parentElement.remove()">
            <i class="bi bi-x"></i>
        </button>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
    <!-- Colonne gauche -->
    <div>
        <!-- Informations personnelles -->
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-person"></i> Informations personnelles</h2>
                <button type="button" class="btn-edit" onclick="openModal('modal-info')">
                    <i class="bi bi-pencil"></i>
                </button>
            </div>
            <div class="fdb-card-body">
                <div class="info-grid">
                    <div class="info-label">Nom</div>
                    <div class="info-value"><strong><?= fdb_h($benevole['nom']) ?></strong></div>

                    <div class="info-label">Prénom</div>
                    <div class="info-value"><strong><?= fdb_h($benevole['prenom']) ?></strong></div>

                    <div class="info-label">Département</div>
                    <div class="info-value">
                        <span class="fdb-badge fdb-badge-primary"><?= fdb_h($benevole['departement']) ?></span>
                        <?= fdb_h($benevole['departement_nom']) ?>
                    </div>

                    <div class="info-label">Date naissance</div>
                    <div class="info-value">
                        <?php if ($benevole['date_naissance']): ?>
                            <?= date('d/m/Y', strtotime($benevole['date_naissance'])) ?>
                            <span style="color: var(--fdb-text-muted);">(<?= $age ?> ans)</span>
                        <?php else: ?>
                            <span class="text-muted">Non renseignée</span>
                        <?php endif; ?>
                    </div>

                    <div class="info-label">Sexe</div>
                    <div class="info-value">
                        <?php if ($benevole['sexe']): ?>
                            <?= $benevole['sexe'] === 'H' ? 'Homme' : 'Femme' ?>
                        <?php else: ?>
                            <span class="text-muted">Non renseigné</span>
                        <?php endif; ?>
                    </div>

                    <div class="info-label">Email</div>
                    <div class="info-value">
                        <?php if ($benevole['email']): ?>
                            <a href="mailto:<?= fdb_h($benevole['email']) ?>"><?= fdb_h($benevole['email']) ?></a>
                        <?php else: ?>
                            <span class="text-muted">Non renseigné</span>
                        <?php endif; ?>
                    </div>

                    <div class="info-label">Téléphone</div>
                    <div class="info-value">
                        <?php if ($benevole['telephone']): ?>
                            <a href="tel:<?= fdb_h($benevole['telephone']) ?>"><?= fdb_h($benevole['telephone']) ?></a>
                        <?php else: ?>
                            <span class="text-muted">Non renseigné</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Badges spéciaux -->
                <div style="margin-top: 16px; display: flex; gap: 10px; flex-wrap: wrap;">
                    <?php if ($benevole['est_chef_detachement']): ?>
                        <span class="fdb-badge fdb-badge-primary"><i class="bi bi-star-fill"></i> Chef de détachement</span>
                    <?php endif; ?>
                    <?php if ($benevole['volontaire_vac']): ?>
                        <span class="fdb-badge fdb-badge-warning">🐮 Volontaire arène</span>
                    <?php endif; ?>
                    <?php if ($benevole['volontaire_log']): ?>
                        <span class="fdb-badge fdb-badge-info"><i class="bi bi-box-seam"></i> Volontaire logistique</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Disponibilités -->
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-calendar-check"></i> Disponibilités</h2>
                <button type="button" class="btn-edit" onclick="openModal('modal-dispos')">
                    <i class="bi bi-pencil"></i>
                </button>
            </div>
            <div class="fdb-card-body">
                <div class="dispos-grid">
                    <?php
                    $jours = [
                        'mercredi' => 'Mercredi',
                        'jeudi' => 'Jeudi',
                        'vendredi' => 'Vendredi',
                        'samedi' => 'Samedi',
                        'dimanche' => 'Dimanche'
                    ];
                    foreach ($jours as $code => $label):
                        $dispo = $benevole["dispo_$code"];
                    ?>
                        <div class="dispo-item <?= $dispo ? 'available' : 'unavailable' ?>">
                            <span class="dispo-day"><?= $label ?></span>
                            <?php if ($dispo): ?>
                                <i class="bi bi-check-circle-fill"></i>
                            <?php else: ?>
                                <i class="bi bi-x-circle"></i>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Notes -->
        <?php if ($benevole['notes']): ?>
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-sticky"></i> Notes</h2>
            </div>
            <div class="fdb-card-body">
                <p style="margin: 0; white-space: pre-wrap;"><?= fdb_h($benevole['notes']) ?></p>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Colonne droite -->
    <div>
        <!-- Compétences -->
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-award"></i> Compétences</h2>
                <button type="button" class="btn-edit" onclick="openModal('modal-competences')">
                    <i class="bi bi-pencil"></i>
                </button>
            </div>
            <div class="fdb-card-body">
                <?php if (empty($benevole_competences)): ?>
                    <p class="text-muted" style="margin: 0; font-style: italic;">
                        Aucune compétence renseignée.
                    </p>
                <?php else: ?>
                    <div class="competences-list">
                        <?php foreach ($benevole_competences as $comp): ?>
                            <div class="competence-item">
                                <span class="comp-code <?= $comp['type'] ?>"><?= fdb_h($comp['code']) ?></span>
                                <span class="comp-libelle"><?= fdb_h($comp['libelle']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Actions -->
<div style="margin-top: 24px; display: flex; gap: 12px;">
    <a href="index.php" class="fdb-btn fdb-btn-outline">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
    <?php if ($benevole['renfort_id']): ?>
        <a href="../renforts/detail.php?id=<?= $benevole['renfort_id'] ?>" class="fdb-btn fdb-btn-outline">
            <i class="bi bi-link-45deg"></i> Voir la pré-inscription
        </a>
    <?php endif; ?>
</div>

<!-- MODALS -->

<!-- Modal Informations -->
<div class="modal-overlay" id="modal-info">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3><i class="bi bi-person"></i> Modifier les informations</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-info')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_info">
            <div class="modal-body">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label>Nom *</label>
                        <input type="text" name="nom" class="form-control" value="<?= fdb_h($benevole['nom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Prénom *</label>
                        <input type="text" name="prenom" class="form-control" value="<?= fdb_h($benevole['prenom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Date de naissance</label>
                        <input type="date" name="date_naissance" class="form-control" value="<?= $benevole['date_naissance'] ?>">
                    </div>
                    <div class="form-group">
                        <label>Sexe</label>
                        <select name="sexe" class="form-select">
                            <option value="">-- Choisir --</option>
                            <option value="H" <?= $benevole['sexe'] === 'H' ? 'selected' : '' ?>>Homme</option>
                            <option value="F" <?= $benevole['sexe'] === 'F' ? 'selected' : '' ?>>Femme</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" class="form-control" value="<?= fdb_h($benevole['email']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Téléphone</label>
                        <input type="tel" name="telephone" class="form-control" value="<?= fdb_h($benevole['telephone']) ?>">
                    </div>
                </div>

                <div style="margin-top: 16px; display: flex; gap: 24px;">
                    <label class="checkbox-label">
                        <input type="checkbox" name="volontaire_vac" value="1" <?= $benevole['volontaire_vac'] ? 'checked' : '' ?>>
                        🐮 Volontaire arène
                    </label>
                    <label class="checkbox-label">
                        <input type="checkbox" name="volontaire_log" value="1" <?= $benevole['volontaire_log'] ? 'checked' : '' ?>>
                        <i class="bi bi-box-seam"></i> Volontaire logistique
                    </label>
                </div>

                <div class="form-group" style="margin-top: 16px;">
                    <label>Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= fdb_h($benevole['notes']) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('modal-info')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Disponibilités -->
<div class="modal-overlay" id="modal-dispos">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="bi bi-calendar-check"></i> Modifier les disponibilités</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-dispos')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_dispos">
            <div class="modal-body">
                <div class="modal-dispos">
                    <?php foreach ($jours as $code => $label): ?>
                        <label class="modal-dispo-check <?= $benevole["dispo_$code"] ? 'checked' : '' ?>">
                            <input type="checkbox" name="dispo_<?= $code ?>" value="1" <?= $benevole["dispo_$code"] ? 'checked' : '' ?>>
                            <span><?= $label ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('modal-dispos')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Compétences -->
<div class="modal-overlay" id="modal-competences">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3><i class="bi bi-award"></i> Modifier les compétences</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-competences')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_competences">
            <div class="modal-body">
                <div class="competences-grid">
                    <?php
                    $grouped = [];
                    foreach ($competences as $c) {
                        $grouped[$c['type']][] = $c;
                    }
                    $type_labels = [
                        'operationnel' => 'Opérationnel',
                        'medical' => 'Médical',
                        'permis' => 'Permis',
                        'specialite' => 'Spécialités',
                        'diplome' => 'Diplômes'
                    ];
                    foreach ($type_labels as $type => $label):
                        if (empty($grouped[$type])) continue;
                    ?>
                        <div class="comp-group">
                            <h4><?= $label ?></h4>
                            <?php foreach ($grouped[$type] as $c): ?>
                                <label class="comp-checkbox">
                                    <input type="checkbox" name="competences[]" value="<?= $c['id'] ?>"
                                           <?= in_array($c['id'], $benevole_comp_ids) ? 'checked' : '' ?>>
                                    <span class="comp-code <?= $c['type'] ?>"><?= fdb_h($c['code']) ?></span>
                                    <span><?= fdb_h($c['libelle']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('modal-competences')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<style>
    .text-muted { color: var(--fdb-text-muted); }

    .btn-edit {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 6px;
        border: 1px solid var(--fdb-border);
        background: var(--fdb-bg);
        color: var(--fdb-text-muted);
        cursor: pointer;
        transition: all 0.2s;
    }
    .btn-edit:hover {
        background: var(--fdb-primary);
        border-color: var(--fdb-primary);
        color: white;
    }

    .info-grid {
        display: grid;
        grid-template-columns: 120px 1fr;
        gap: 10px 16px;
        align-items: baseline;
    }
    .info-label { color: var(--fdb-text-muted); font-size: 13px; }
    .info-value a { color: var(--fdb-primary-light); }

    .dispos-grid {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }
    .dispo-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        padding: 12px 16px;
        border-radius: 10px;
        min-width: 80px;
    }
    .dispo-item.available {
        background: rgba(40, 167, 69, 0.2);
        color: var(--fdb-success);
    }
    .dispo-item.unavailable {
        background: var(--fdb-bg);
        color: var(--fdb-text-muted);
    }
    .dispo-day {
        font-size: 12px;
        margin-bottom: 6px;
    }
    .dispo-item i {
        font-size: 20px;
    }

    .competences-list {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .competence-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px;
        background: var(--fdb-bg);
        border-radius: 8px;
    }
    .comp-code {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 6px;
        font-weight: 600;
        font-size: 12px;
        min-width: 50px;
        text-align: center;
    }
    .comp-code.operationnel { background: #1e90ff; color: white; }
    .comp-code.medical { background: #dc3545; color: white; }
    .comp-code.permis { background: #6f42c1; color: white; }
    .comp-code.specialite { background: #17a2b8; color: white; }
    .comp-code.diplome { background: #ffc107; color: #333; }

    /* Modal */
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.6);
        z-index: 1000;
        align-items: center;
        justify-content: center;
    }
    .modal-overlay.active { display: flex; }
    .modal-content {
        background: var(--fdb-card-bg);
        border-radius: 12px;
        width: 100%;
        max-width: 480px;
        max-height: 90vh;
        overflow: auto;
        box-shadow: 0 20px 60px rgba(0,0,0,0.4);
    }
    .modal-content.modal-lg { max-width: 640px; }
    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 16px 20px;
        border-bottom: 1px solid var(--fdb-border);
    }
    .modal-header h3 {
        margin: 0;
        font-size: 18px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .modal-close {
        background: none;
        border: none;
        font-size: 28px;
        color: var(--fdb-text-muted);
        cursor: pointer;
        line-height: 1;
    }
    .modal-body { padding: 20px; }
    .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        padding: 16px 20px;
        border-top: 1px solid var(--fdb-border);
    }

    .form-group { margin-bottom: 16px; }
    .form-group:last-child { margin-bottom: 0; }
    .form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        color: var(--fdb-text-muted);
    }

    .checkbox-label {
        display: flex !important;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        color: var(--fdb-text) !important;
    }
    .checkbox-label input { width: 18px; height: 18px; }

    .modal-dispos {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        justify-content: center;
    }
    .modal-dispo-check {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 14px 20px;
        border-radius: 10px;
        background: var(--fdb-bg);
        border: 2px solid var(--fdb-border);
        cursor: pointer;
        transition: all 0.2s;
        font-weight: 500;
    }
    .modal-dispo-check input { display: none; }
    .modal-dispo-check.checked {
        background: var(--fdb-success);
        border-color: var(--fdb-success);
        color: white;
    }

    .competences-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }
    .comp-group h4 {
        margin: 0 0 10px;
        font-size: 14px;
        color: var(--fdb-text-muted);
        border-bottom: 1px solid var(--fdb-border);
        padding-bottom: 6px;
    }
    .comp-checkbox {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 6px 0;
        cursor: pointer;
        font-size: 13px;
    }
    .comp-checkbox input { width: 16px; height: 16px; }
</style>

<script>
function openModal(id) {
    document.getElementById(id).classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
    document.body.style.overflow = '';
}

document.querySelectorAll('.modal-overlay').forEach(function(overlay) {
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) {
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
});

document.querySelectorAll('.modal-dispo-check').forEach(function(label) {
    const checkbox = label.querySelector('input[type="checkbox"]');
    if (checkbox) {
        checkbox.addEventListener('change', function() {
            label.classList.toggle('checked', checkbox.checked);
        });
    }
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.active').forEach(function(m) {
            m.classList.remove('active');
        });
        document.body.style.overflow = '';
    }
});
</script>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
