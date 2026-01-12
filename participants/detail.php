<?php
/**
 * FDB - Fiche détaillée d'un participant
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    fdb_set_flash("Participant non trouvé.", 'error');
    header('Location: index.php');
    exit;
}

$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer le participant
$participant = db_fetch("
    SELECT p.*, d.nom as departement_nom
    FROM fdb_participants p
    LEFT JOIN fdb_departements d ON d.code COLLATE utf8mb4_unicode_ci = p.departement COLLATE utf8mb4_unicode_ci
    WHERE p.id = ? AND p.edition_id = ?
", [$id, $edition_id]);

if (!$participant) {
    fdb_set_flash("Participant non trouvé.", 'error');
    header('Location: index.php');
    exit;
}

// Récupérer les compétences du participant
$competences_participant = db_fetch_all("
    SELECT c.*
    FROM fdb_participant_competences pc
    JOIN fdb_competences c ON c.id = pc.competence_id
    WHERE pc.participant_id = ?
    ORDER BY c.niveau_hierarchique, c.libelle
", [$id]);

// Récupérer toutes les compétences disponibles
$all_competences = db_fetch_all("
    SELECT * FROM fdb_competences 
    ORDER BY type, ordre_affichage, libelle
");

// Regrouper les compétences par type
$competences_by_type = [];
foreach ($all_competences as $c) {
    $competences_by_type[$c['type']][] = $c;
}

// Traitement des modifications
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_info') {
        $nom = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $telephone = trim($_POST['telephone'] ?? '');
        $date_naissance = $_POST['date_naissance'] ?? null;

        if ($nom && $prenom) {
            db_execute("
                UPDATE fdb_participants SET
                    nom = ?, prenom = ?, email = ?, telephone = ?, date_naissance = ?
                WHERE id = ?
            ", [$nom, $prenom, $email ?: null, $telephone ?: null, $date_naissance ?: null, $id]);

            fdb_set_flash("Informations mises à jour.", 'success');
        }
        header('Location: detail.php?id=' . $id);
        exit;
    }

    if ($action === 'update_dispo') {
        $dispos = [
            'dispo_mercredi' => isset($_POST['dispo_mercredi']) ? 1 : 0,
            'dispo_jeudi' => isset($_POST['dispo_jeudi']) ? 1 : 0,
            'dispo_vendredi' => isset($_POST['dispo_vendredi']) ? 1 : 0,
            'dispo_samedi' => isset($_POST['dispo_samedi']) ? 1 : 0,
            'dispo_dimanche' => isset($_POST['dispo_dimanche']) ? 1 : 0,
        ];

        db_execute("
            UPDATE fdb_participants SET
                dispo_mercredi = ?, dispo_jeudi = ?, dispo_vendredi = ?,
                dispo_samedi = ?, dispo_dimanche = ?
            WHERE id = ?
        ", [$dispos['dispo_mercredi'], $dispos['dispo_jeudi'], $dispos['dispo_vendredi'],
            $dispos['dispo_samedi'], $dispos['dispo_dimanche'], $id]);

        fdb_set_flash("Disponibilités mises à jour.", 'success');
        header('Location: detail.php?id=' . $id);
        exit;
    }

    if ($action === 'update_roles') {
        $est_chef = isset($_POST['est_chef_detachement']) ? 1 : 0;
        $vol_log = isset($_POST['volontaire_log']) ? 1 : 0;
        $vol_vac = isset($_POST['volontaire_vac']) ? 1 : 0;

        db_execute("
            UPDATE fdb_participants SET
                est_chef_detachement = ?, volontaire_log = ?, volontaire_vac = ?
            WHERE id = ?
        ", [$est_chef, $vol_log, $vol_vac, $id]);

        fdb_set_flash("Rôles mis à jour.", 'success');
        header('Location: detail.php?id=' . $id);
        exit;
    }

    if ($action === 'update_competences') {
        $comp_ids = $_POST['competences'] ?? [];

        // Supprimer les anciennes
        db_execute("DELETE FROM fdb_participant_competences WHERE participant_id = ?", [$id]);

        // Ajouter les nouvelles
        foreach ($comp_ids as $cid) {
            db_execute("
                INSERT INTO fdb_participant_competences (participant_id, competence_id)
                VALUES (?, ?)
            ", [$id, (int)$cid]);
        }

        fdb_set_flash("Compétences mises à jour.", 'success');
        header('Location: detail.php?id=' . $id);
        exit;
    }

    if ($action === 'update_notes') {
        $notes = trim($_POST['notes'] ?? '');
        db_execute("UPDATE fdb_participants SET notes = ? WHERE id = ?", [$notes ?: null, $id]);
        fdb_set_flash("Notes mises à jour.", 'success');
        header('Location: detail.php?id=' . $id);
        exit;
    }
}

$page_title = $participant['prenom'] . ' ' . $participant['nom'];
$breadcrumb = [
    ['url' => 'index.php', 'label' => 'Participants'],
    ['label' => $page_title]
];

ob_start();
?>

<div class="participant-header">
    <div class="participant-avatar">
        <?= strtoupper(substr($participant['prenom'], 0, 1) . substr($participant['nom'], 0, 1)) ?>
    </div>
    <div class="participant-info">
        <h1><?= fdb_h($participant['prenom'] . ' ' . $participant['nom']) ?></h1>
        <div class="participant-meta">
            <span class="dept-badge"><?= fdb_h($participant['departement']) ?></span>
            <?php if ($participant['source_type'] === 'pc64'): ?>
                <span class="source-badge pc64">PC64</span>
                <?php if ($participant['antenne']): ?>
                    <span class="antenne-badge"><?= fdb_h($participant['antenne']) ?></span>
                <?php endif; ?>
            <?php else: ?>
                <span class="source-badge renfort">Renfort</span>
            <?php endif; ?>
            <?php if ($participant['est_chef_detachement']): ?>
                <span class="role-badge chef"><i class="bi bi-star-fill"></i> Chef</span>
            <?php endif; ?>
            <?php if ($participant['volontaire_vac']): ?>
                <span class="role-badge arene">🐮 Arène</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="detail-grid">
    <!-- Informations personnelles -->
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title"><i class="bi bi-person"></i> Informations</h3>
            <button type="button" class="btn-edit" onclick="openModal('modal-info')">
                <i class="bi bi-pencil"></i>
            </button>
        </div>
        <div class="fdb-card-body">
            <div class="info-row">
                <span class="info-label">Nom</span>
                <span class="info-value"><?= fdb_h($participant['nom']) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Prénom</span>
                <span class="info-value"><?= fdb_h($participant['prenom']) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Date de naissance</span>
                <span class="info-value"><?= $participant['date_naissance'] ? date('d/m/Y', strtotime($participant['date_naissance'])) : '-' ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Email</span>
                <span class="info-value"><?= $participant['email'] ? '<a href="mailto:' . fdb_h($participant['email']) . '">' . fdb_h($participant['email']) . '</a>' : '-' ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Téléphone</span>
                <span class="info-value"><?= $participant['telephone'] ? '<a href="tel:' . fdb_h($participant['telephone']) . '">' . fdb_h($participant['telephone']) . '</a>' : '-' ?></span>
            </div>
        </div>
    </div>

    <!-- Disponibilités -->
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title"><i class="bi bi-calendar-check"></i> Disponibilités</h3>
            <button type="button" class="btn-edit" onclick="openModal('modal-dispo')">
                <i class="bi bi-pencil"></i>
            </button>
        </div>
        <div class="fdb-card-body">
            <div class="dispo-grid">
                <div class="dispo-day <?= $participant['dispo_mercredi'] ? 'available' : '' ?>">
                    <span class="day-name">Mer</span>
                    <i class="bi bi-<?= $participant['dispo_mercredi'] ? 'check-circle-fill' : 'x-circle' ?>"></i>
                </div>
                <div class="dispo-day <?= $participant['dispo_jeudi'] ? 'available' : '' ?>">
                    <span class="day-name">Jeu</span>
                    <i class="bi bi-<?= $participant['dispo_jeudi'] ? 'check-circle-fill' : 'x-circle' ?>"></i>
                </div>
                <div class="dispo-day <?= $participant['dispo_vendredi'] ? 'available' : '' ?>">
                    <span class="day-name">Ven</span>
                    <i class="bi bi-<?= $participant['dispo_vendredi'] ? 'check-circle-fill' : 'x-circle' ?>"></i>
                </div>
                <div class="dispo-day <?= $participant['dispo_samedi'] ? 'available' : '' ?>">
                    <span class="day-name">Sam</span>
                    <i class="bi bi-<?= $participant['dispo_samedi'] ? 'check-circle-fill' : 'x-circle' ?>"></i>
                </div>
                <div class="dispo-day <?= $participant['dispo_dimanche'] ? 'available' : '' ?>">
                    <span class="day-name">Dim</span>
                    <i class="bi bi-<?= $participant['dispo_dimanche'] ? 'check-circle-fill' : 'x-circle' ?>"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Rôles -->
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title"><i class="bi bi-award"></i> Rôles</h3>
            <button type="button" class="btn-edit" onclick="openModal('modal-roles')">
                <i class="bi bi-pencil"></i>
            </button>
        </div>
        <div class="fdb-card-body">
            <div class="roles-list">
                <label class="role-item <?= $participant['est_chef_detachement'] ? 'active' : '' ?>">
                    <i class="bi bi-star-fill"></i> Chef de détachement
                </label>
                <label class="role-item <?= $participant['volontaire_log'] ? 'active' : '' ?>">
                    <i class="bi bi-box-seam"></i> Volontaire logistique
                </label>
                <label class="role-item <?= $participant['volontaire_vac'] ? 'active' : '' ?>">
                    🐮 Volontaire arène
                </label>
            </div>
        </div>
    </div>

    <!-- Compétences -->
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title"><i class="bi bi-mortarboard"></i> Compétences</h3>
            <button type="button" class="btn-edit" onclick="openModal('modal-competences')">
                <i class="bi bi-pencil"></i>
            </button>
        </div>
        <div class="fdb-card-body">
            <?php if (empty($competences_participant)): ?>
                <p class="text-muted" style="font-size: 13px;">Aucune compétence renseignée.</p>
            <?php else: ?>
                <div class="competences-list">
                    <?php foreach ($competences_participant as $c): ?>
                        <span class="comp-badge type-<?= $c['type'] ?>">
                            <?= fdb_h($c['code']) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Notes -->
    <div class="fdb-card" style="grid-column: 1 / -1;">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title"><i class="bi bi-chat-left-text"></i> Notes</h3>
            <button type="button" class="btn-edit" onclick="openModal('modal-notes')">
                <i class="bi bi-pencil"></i>
            </button>
        </div>
        <div class="fdb-card-body">
            <?php if ($participant['notes']): ?>
                <p style="white-space: pre-line;"><?= fdb_h($participant['notes']) ?></p>
            <?php else: ?>
                <p class="text-muted" style="font-size: 13px;">Aucune note.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- MODALS -->

<!-- Modal Informations -->
<div id="modal-info" class="modal-overlay" onclick="closeModal(event, 'modal-info')">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3>Modifier les informations</h3>
            <button type="button" class="modal-close" onclick="closeModal(event, 'modal-info')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_info">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Nom</label>
                        <input type="text" name="nom" class="form-control" value="<?= fdb_h($participant['nom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Prénom</label>
                        <input type="text" name="prenom" class="form-control" value="<?= fdb_h($participant['prenom']) ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Date de naissance</label>
                    <input type="date" name="date_naissance" class="form-control" value="<?= $participant['date_naissance'] ?>">
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control" value="<?= fdb_h($participant['email']) ?>">
                </div>
                <div class="form-group">
                    <label>Téléphone</label>
                    <input type="tel" name="telephone" class="form-control" value="<?= fdb_h($participant['telephone']) ?>">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal(event, 'modal-info')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Disponibilités -->
<div id="modal-dispo" class="modal-overlay" onclick="closeModal(event, 'modal-dispo')">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3>Modifier les disponibilités</h3>
            <button type="button" class="modal-close" onclick="closeModal(event, 'modal-dispo')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_dispo">
            <div class="modal-body">
                <div class="dispo-edit-grid">
                    <?php
                    $jours = ['mercredi' => 'Mercredi', 'jeudi' => 'Jeudi', 'vendredi' => 'Vendredi', 'samedi' => 'Samedi', 'dimanche' => 'Dimanche'];
                    foreach ($jours as $key => $label):
                        $checked = $participant['dispo_' . $key];
                    ?>
                    <label class="dispo-toggle <?= $checked ? 'checked' : '' ?>">
                        <input type="checkbox" name="dispo_<?= $key ?>" <?= $checked ? 'checked' : '' ?>>
                        <span class="dispo-toggle-label"><?= $label ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal(event, 'modal-dispo')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Rôles -->
<div id="modal-roles" class="modal-overlay" onclick="closeModal(event, 'modal-roles')">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3>Modifier les rôles</h3>
            <button type="button" class="modal-close" onclick="closeModal(event, 'modal-roles')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_roles">
            <div class="modal-body">
                <div class="roles-edit-list">
                    <label class="role-checkbox">
                        <input type="checkbox" name="est_chef_detachement" <?= $participant['est_chef_detachement'] ? 'checked' : '' ?>>
                        <span><i class="bi bi-star-fill"></i> Chef de détachement</span>
                    </label>
                    <label class="role-checkbox">
                        <input type="checkbox" name="volontaire_log" <?= $participant['volontaire_log'] ? 'checked' : '' ?>>
                        <span><i class="bi bi-box-seam"></i> Volontaire logistique</span>
                    </label>
                    <label class="role-checkbox">
                        <input type="checkbox" name="volontaire_vac" <?= $participant['volontaire_vac'] ? 'checked' : '' ?>>
                        <span>🐮 Volontaire arène (vaches)</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal(event, 'modal-roles')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Compétences -->
<div id="modal-competences" class="modal-overlay" onclick="closeModal(event, 'modal-competences')">
    <div class="modal-content modal-lg" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3>Modifier les compétences</h3>
            <button type="button" class="modal-close" onclick="closeModal(event, 'modal-competences')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_competences">
            <div class="modal-body">
                <?php
                $type_labels = [
                    'operationnel' => 'Opérationnel',
                    'medical' => 'Médical',
                    'permis' => 'Permis',
                    'specialite' => 'Spécialités',
                    'diplome' => 'Diplômes'
                ];
                $participant_comp_ids = array_column($competences_participant, 'id');
                foreach ($competences_by_type as $type => $comps):
                ?>
                <div class="comp-group">
                    <h4><?= $type_labels[$type] ?? $type ?></h4>
                    <div class="comp-checkboxes">
                        <?php foreach ($comps as $c): ?>
                        <label class="comp-checkbox">
                            <input type="checkbox" name="competences[]" value="<?= $c['id'] ?>"
                                   <?= in_array($c['id'], $participant_comp_ids) ? 'checked' : '' ?>>
                            <span><?= fdb_h($c['code']) ?> - <?= fdb_h($c['libelle']) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal(event, 'modal-competences')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Notes -->
<div id="modal-notes" class="modal-overlay" onclick="closeModal(event, 'modal-notes')">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3>Modifier les notes</h3>
            <button type="button" class="modal-close" onclick="closeModal(event, 'modal-notes')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_notes">
            <div class="modal-body">
                <textarea name="notes" class="form-control" rows="6" placeholder="Notes..."><?= fdb_h($participant['notes']) ?></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal(event, 'modal-notes')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<style>
/* Header */
.participant-header {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 24px;
    padding: 20px;
    background: var(--fdb-card-bg);
    border-radius: 12px;
    border: 1px solid var(--fdb-border);
}

.participant-avatar {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: var(--fdb-primary);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    font-weight: 700;
}

.participant-info h1 {
    font-size: 24px;
    margin: 0 0 8px;
}

.participant-meta {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.dept-badge {
    display: inline-block;
    padding: 2px 10px;
    background: var(--fdb-primary);
    color: white;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 600;
}

.source-badge {
    padding: 2px 10px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
}
.source-badge.pc64 { background: #ddd6fe; color: #5b21b6; }
.source-badge.renfort { background: #cffafe; color: #0e7490; }

.antenne-badge {
    padding: 2px 10px;
    background: var(--fdb-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 10px;
    font-size: 11px;
}

.role-badge {
    padding: 2px 10px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
}
.role-badge.chef { background: #fef3c7; color: #92400e; }
.role-badge.arene { background: #fee2e2; color: #991b1b; }

/* Grid */
.detail-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 16px;
}

/* Cards */
.fdb-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.btn-edit {
    background: transparent;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: var(--fdb-text-muted);
    transition: all 0.2s;
}
.btn-edit:hover {
    background: var(--fdb-primary);
    border-color: var(--fdb-primary);
    color: white;
}

/* Info rows */
.info-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid var(--fdb-border);
}
.info-row:last-child { border-bottom: none; }
.info-label { color: var(--fdb-text-muted); font-size: 13px; }
.info-value { font-weight: 500; font-size: 13px; }
.info-value a { color: var(--fdb-primary-light); }

/* Dispo */
.dispo-grid {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.dispo-day {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 12px 16px;
    border-radius: 8px;
    background: var(--fdb-bg);
    color: var(--fdb-text-muted);
}
.dispo-day.available {
    background: #dcfce7;
    color: #16a34a;
}
.dispo-day .day-name {
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 4px;
}
.dispo-day i { font-size: 20px; }

/* Roles */
.roles-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.role-item {
    padding: 10px 14px;
    background: var(--fdb-bg);
    border-radius: 6px;
    font-size: 13px;
    color: var(--fdb-text-muted);
    display: flex;
    align-items: center;
    gap: 8px;
}
.role-item.active {
    background: #dbeafe;
    color: #1d4ed8;
}

/* Competences */
.competences-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.comp-badge {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}
.comp-badge.type-operationnel { background: #dbeafe; color: #1d4ed8; }
.comp-badge.type-medical { background: #fce7f3; color: #be185d; }
.comp-badge.type-permis { background: #d1fae5; color: #059669; }
.comp-badge.type-specialite { background: #fef3c7; color: #d97706; }
.comp-badge.type-diplome { background: #e0e7ff; color: #4f46e5; }

.text-muted { color: var(--fdb-text-muted); }

/* Modals */
.modal-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.6);
    z-index: 1000;
    justify-content: center;
    align-items: center;
    padding: 20px;
}
.modal-overlay.active { display: flex; }

.modal-content {
    background: var(--fdb-card-bg);
    border-radius: 12px;
    max-width: 500px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
}
.modal-content.modal-lg { max-width: 700px; }

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 20px;
    border-bottom: 1px solid var(--fdb-border);
}
.modal-header h3 { margin: 0; font-size: 18px; }
.modal-close {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: var(--fdb-text-muted);
}

.modal-body { padding: 20px; }
.modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    padding: 16px 20px;
    border-top: 1px solid var(--fdb-border);
}

/* Forms in modals */
.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.form-group {
    margin-bottom: 16px;
}
.form-group label {
    display: block;
    margin-bottom: 6px;
    font-size: 13px;
    font-weight: 500;
}

.form-control {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    font-size: 14px;
    background: var(--fdb-bg);
    color: var(--fdb-text);
}
.form-control:focus {
    outline: none;
    border-color: var(--fdb-primary);
}

/* Dispo edit */
.dispo-edit-grid {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.dispo-toggle {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    background: var(--fdb-bg);
    border: 2px solid var(--fdb-border);
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
}
.dispo-toggle:hover { border-color: var(--fdb-primary-light); }
.dispo-toggle.checked {
    background: rgba(34, 197, 94, 0.1);
    border-color: #22c55e;
}
.dispo-toggle input { display: none; }
.dispo-toggle-label { font-weight: 500; }

/* Roles edit */
.roles-edit-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.role-checkbox {
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
}
.role-checkbox input[type="checkbox"] {
    width: 20px;
    height: 20px;
}
.role-checkbox span {
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Comp edit */
.comp-group {
    margin-bottom: 20px;
}
.comp-group h4 {
    font-size: 14px;
    margin: 0 0 12px;
    color: var(--fdb-text-muted);
}

.comp-checkboxes {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.comp-checkbox {
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    font-size: 13px;
}
.comp-checkbox input { width: 18px; height: 18px; }
</style>

<script>
function openModal(id) {
    document.getElementById(id).classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal(event, id) {
    document.getElementById(id).classList.remove('active');
    document.body.style.overflow = '';
}

// Gestion des toggles de disponibilité
document.querySelectorAll('.dispo-toggle input').forEach(input => {
    input.addEventListener('change', function() {
        this.closest('.dispo-toggle').classList.toggle('checked', this.checked);
    });
});
</script>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
