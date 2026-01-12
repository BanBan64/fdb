<?php
/**
 * FDB - Détail d'une pré-inscription Renfort
 * Avec possibilité de modification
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

// Traitement des modifications
$message = null;
$message_type = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_info') {
        // Mise à jour des infos générales
        $demandeur_prenom = trim($_POST['demandeur_prenom'] ?? '');
        $demandeur_nom = trim($_POST['demandeur_nom'] ?? '');
        $demandeur_email = trim($_POST['demandeur_email'] ?? '');
        $numero_eprotec = trim($_POST['numero_eprotec'] ?? '');
        $nb_vps = intval($_POST['nb_vps'] ?? 0);
        $nb_vtp = intval($_POST['nb_vtp'] ?? 0);
        $nb_autre_vehicule = intval($_POST['nb_autre_vehicule'] ?? 0);
        $commentaire = trim($_POST['commentaire'] ?? '');
        $jour_arrivee = $_POST['jour_arrivee'] ?? null;
        $jour_arrivee_date = !empty($_POST['jour_arrivee_date']) ? $_POST['jour_arrivee_date'] : null;

        // Si jour_arrivee n'est pas dans le POST, on garde les valeurs existantes
        if ($jour_arrivee !== null) {
            db_execute("
                UPDATE fdb_renforts SET
                    demandeur_prenom = ?,
                    demandeur_nom = ?,
                    demandeur_email = ?,
                    numero_eprotec = ?,
                    nb_vps = ?,
                    nb_vtp = ?,
                    nb_autre_vehicule = ?,
                    commentaire = ?,
                    jour_arrivee = ?,
                    jour_arrivee_date = ?
                WHERE id = ? AND edition_id = ?
            ", [$demandeur_prenom, $demandeur_nom, $demandeur_email, $numero_eprotec, $nb_vps, $nb_vtp, $nb_autre_vehicule, $commentaire, $jour_arrivee, $jour_arrivee_date, $id, $edition_id]);
        } else {
            db_execute("
                UPDATE fdb_renforts SET
                    demandeur_prenom = ?,
                    demandeur_nom = ?,
                    demandeur_email = ?,
                    numero_eprotec = ?,
                    nb_vps = ?,
                    nb_vtp = ?,
                    nb_autre_vehicule = ?,
                    commentaire = ?
                WHERE id = ? AND edition_id = ?
            ", [$demandeur_prenom, $demandeur_nom, $demandeur_email, $numero_eprotec, $nb_vps, $nb_vtp, $nb_autre_vehicule, $commentaire, $id, $edition_id]);
        }

        $message = "Informations mises à jour.";
        $message_type = "success";
    }

    if ($action === 'update_is') {
        // Mise à jour d'un IS
        $is_id = intval($_POST['is_id'] ?? 0);
        $is_prenom = trim($_POST['is_prenom'] ?? '');
        $is_nom = trim($_POST['is_nom'] ?? '');
        $is_arene = isset($_POST['is_arene']) ? 1 : 0;

        if ($is_id && $is_prenom && $is_nom) {
            db_execute("
                UPDATE fdb_renforts_is SET prenom = ?, nom = ?, volontaire_arene = ?
                WHERE id = ? AND renfort_id = ?
            ", [$is_prenom, $is_nom, $is_arene, $is_id, $id]);

            $message = "IS mis à jour.";
            $message_type = "success";
        }
    }

    if ($action === 'update_dispos') {
        // Mise à jour des disponibilités
        $is_id = intval($_POST['is_id'] ?? 0);
        $jours = ['mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

        if ($is_id) {
            foreach ($jours as $jour) {
                $dispo = isset($_POST["dispo_$jour"]) ? 1 : 0;
                db_execute("
                    INSERT INTO fdb_renforts_disponibilites (renfort_is_id, jour, disponible)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE disponible = ?
                ", [$is_id, $jour, $dispo, $dispo]);
            }

            $message = "Disponibilités mises à jour.";
            $message_type = "success";
        }
    }

    if ($action === 'update_is_full') {
        // Mise à jour complète d'un IS (infos + disponibilités)
        $is_id = intval($_POST['is_id'] ?? 0);
        $is_prenom = trim($_POST['is_prenom'] ?? '');
        $is_nom = trim($_POST['is_nom'] ?? '');
        $is_arene = isset($_POST['is_arene']) ? 1 : 0;
        $jours = ['mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

        if ($is_id && $is_prenom && $is_nom) {
            // Mise à jour des infos
            db_execute("
                UPDATE fdb_renforts_is SET prenom = ?, nom = ?, volontaire_arene = ?
                WHERE id = ? AND renfort_id = ?
            ", [$is_prenom, $is_nom, $is_arene, $is_id, $id]);

            // Mise à jour des disponibilités
            foreach ($jours as $jour) {
                $dispo = isset($_POST["dispo_$jour"]) ? 1 : 0;
                db_execute("
                    INSERT INTO fdb_renforts_disponibilites (renfort_is_id, jour, disponible)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE disponible = ?
                ", [$is_id, $jour, $dispo, $dispo]);
            }

            $message = "IS mis à jour.";
            $message_type = "success";
        }
    }
}

// Récupérer l'inscription
$inscription = db_fetch("
    SELECT r.*, d.nom as departement_nom
    FROM fdb_renforts r
    LEFT JOIN fdb_departements d ON d.code = r.departement
    WHERE r.id = ? AND r.edition_id = ?
", [$id, $edition_id]);

if (!$inscription) {
    fdb_flash('error', 'Pré-inscription introuvable.');
    header('Location: index.php');
    exit;
}

// Récupérer les IS avec leurs disponibilités
$is_list = db_fetch_all("
    SELECT i.*,
           (SELECT GROUP_CONCAT(CONCAT(jour, ':', disponible) SEPARATOR ',')
            FROM fdb_renforts_disponibilites WHERE renfort_is_id = i.id) as dispos_raw
    FROM fdb_renforts_is i
    WHERE i.renfort_id = ?
    ORDER BY i.ordre
", [$id]);

// Parser les disponibilités
foreach ($is_list as &$is) {
    $is['disponibilites'] = [];
    if ($is['dispos_raw']) {
        foreach (explode(',', $is['dispos_raw']) as $d) {
            list($jour, $val) = explode(':', $d);
            $is['disponibilites'][$jour] = intval($val);
        }
    }
}

// Variables du layout
$page_title = 'Détail pré-inscription';
$breadcrumb = [
    ['label' => 'Renforts', 'url' => 'index.php'],
    ['label' => $inscription['departement_nom']]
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

<?php
$statut_class = ['nouveau' => 'warning', 'valide' => 'success', 'refuse' => 'danger'];
$statut_label = ['nouveau' => 'En attente', 'valide' => 'Validé', 'refuse' => 'Refusé'];
$arrivees = ['veille' => 'La veille (mardi)', 'jour_meme' => 'Le jour même (mercredi)', 'autre' => 'Autre'];
$jours = ['mercredi' => 'Mer', 'jeudi' => 'Jeu', 'vendredi' => 'Ven', 'samedi' => 'Sam', 'dimanche' => 'Dim'];
?>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
    <!-- Colonne gauche -->
    <div>
        <!-- Informations organisation -->
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-building"></i> Organisation</h2>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <span class="fdb-badge fdb-badge-<?= $statut_class[$inscription['statut']] ?>">
                        <?= $statut_label[$inscription['statut']] ?>
                    </span>
                    <button type="button" class="btn-edit" onclick="openModal('modal-info')">
                        <i class="bi bi-pencil"></i>
                    </button>
                </div>
            </div>
            <div class="fdb-card-body">
                <div class="info-grid">
                    <div class="info-label">Département</div>
                    <div class="info-value"><strong><?= fdb_h($inscription['departement']) ?></strong> - <?= fdb_h($inscription['departement_nom']) ?></div>

                    <div class="info-label">Demandeur</div>
                    <div class="info-value"><?= fdb_h($inscription['demandeur_prenom'] . ' ' . $inscription['demandeur_nom']) ?></div>

                    <div class="info-label">Email</div>
                    <div class="info-value"><a href="mailto:<?= fdb_h($inscription['demandeur_email']) ?>"><?= fdb_h($inscription['demandeur_email']) ?></a></div>

                    <div class="info-label">N° eProtec</div>
                    <div class="info-value"><?= fdb_h($inscription['numero_eprotec']) ?: '-' ?></div>

                    <div class="info-label">Arrivée</div>
                    <div class="info-value">
                        <?= $arrivees[$inscription['jour_arrivee']] ?? '-' ?>
                        <?php if ($inscription['jour_arrivee'] === 'autre' && $inscription['jour_arrivee_date']): ?>
                            <br><small style="color: var(--fdb-text-muted);"><?= date('d/m/Y H:i', strtotime($inscription['jour_arrivee_date'])) ?></small>
                        <?php endif; ?>
                    </div>

                    <div class="info-label">Inscription</div>
                    <div class="info-value"><?= date('d/m/Y à H:i', strtotime($inscription['created_at'])) ?></div>
                </div>
            </div>
        </div>

        <!-- Véhicules -->
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-truck"></i> Véhicules</h2>
                <button type="button" class="btn-edit" onclick="openModal('modal-vehicules')">
                    <i class="bi bi-pencil"></i>
                </button>
            </div>
            <div class="fdb-card-body">
                <div style="display: flex; gap: 32px; justify-content: center;">
                    <div class="vehicule-stat">
                        <div class="vehicule-count"><?= $inscription['nb_vps'] ?></div>
                        <div class="vehicule-label">VPS</div>
                    </div>
                    <div class="vehicule-stat">
                        <div class="vehicule-count"><?= $inscription['nb_vtp'] ?></div>
                        <div class="vehicule-label">VTP</div>
                    </div>
                    <div class="vehicule-stat">
                        <div class="vehicule-count"><?= $inscription['nb_autre_vehicule'] ?></div>
                        <div class="vehicule-label">Autre</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Commentaire -->
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-chat-text"></i> Commentaire</h2>
                <button type="button" class="btn-edit" onclick="openModal('modal-commentaire')">
                    <i class="bi bi-pencil"></i>
                </button>
            </div>
            <div class="fdb-card-body">
                <?php if ($inscription['commentaire']): ?>
                    <p style="margin: 0; white-space: pre-wrap;"><?= fdb_h($inscription['commentaire']) ?></p>
                <?php else: ?>
                    <p style="margin: 0; color: var(--fdb-text-muted); font-style: italic;">Aucun commentaire</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Colonne droite -->
    <div>
        <!-- Équipe et disponibilités -->
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h2 class="fdb-card-title"><i class="bi bi-people"></i> Équipe (<?= count($is_list) ?> IS)</h2>
            </div>
            <div class="fdb-card-body" style="padding: 0;">
                <?php foreach ($is_list as $is): ?>
                    <div class="is-card">
                        <div class="is-card-header">
                            <div class="is-card-info">
                                <?php if ($is['ordre'] === 1): ?>
                                    <span class="fdb-badge fdb-badge-primary">Chef</span>
                                <?php else: ?>
                                    <span class="fdb-badge fdb-badge-secondary">IS <?= $is['ordre'] ?></span>
                                <?php endif; ?>
                                <span class="is-name"><?= fdb_h($is['prenom'] . ' ' . $is['nom']) ?></span>
                                <?php if ($is['volontaire_arene']): ?>
                                    <span class="arene-badge" title="Volontaire arène">🐮</span>
                                <?php endif; ?>
                            </div>
                            <button type="button" class="btn-edit" onclick="openModal('modal-is-<?= $is['id'] ?>')">
                                <i class="bi bi-pencil"></i>
                            </button>
                        </div>
                        <div class="is-dispos">
                            <?php foreach ($jours as $code => $label): ?>
                                <?php if (!empty($is['disponibilites'][$code])): ?>
                                    <span class="dispo-badge dispo-oui"><?= $label ?></span>
                                <?php else: ?>
                                    <span class="dispo-badge dispo-non"><?= $label ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Actions -->
<div style="margin-top: 24px; display: flex; gap: 12px;">
    <a href="index.php" class="fdb-btn fdb-btn-outline">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
    <?php if ($inscription['statut'] === 'nouveau'): ?>
        <form method="post" action="index.php" style="display: inline;">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="renfort_id" value="<?= $inscription['id'] ?>">
            <input type="hidden" name="action" value="valider">
            <button type="submit" class="fdb-btn fdb-btn-primary" onclick="return confirm('Valider cette pré-inscription ?\nUn email sera envoyé.');">
                <i class="bi bi-check-lg"></i> Valider
            </button>
        </form>
        <form method="post" action="index.php" style="display: inline;">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="renfort_id" value="<?= $inscription['id'] ?>">
            <input type="hidden" name="action" value="refuser">
            <button type="submit" class="fdb-btn fdb-btn-danger" onclick="return confirm('Refuser cette pré-inscription ?\nUn email sera envoyé.');">
                <i class="bi bi-x-lg"></i> Refuser
            </button>
        </form>
    <?php endif; ?>
</div>

<!-- MODALS -->

<!-- Modal Info Organisation -->
<div class="modal-overlay" id="modal-info">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="bi bi-building"></i> Modifier les informations</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-info')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_info">
            <input type="hidden" name="nb_vps" value="<?= $inscription['nb_vps'] ?>">
            <input type="hidden" name="nb_vtp" value="<?= $inscription['nb_vtp'] ?>">
            <input type="hidden" name="nb_autre_vehicule" value="<?= $inscription['nb_autre_vehicule'] ?>">
            <input type="hidden" name="commentaire" value="<?= fdb_h($inscription['commentaire']) ?>">

            <div class="modal-body">
                <div class="form-group">
                    <label>Prénom</label>
                    <input type="text" name="demandeur_prenom" class="form-control" value="<?= fdb_h($inscription['demandeur_prenom']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Nom</label>
                    <input type="text" name="demandeur_nom" class="form-control" value="<?= fdb_h($inscription['demandeur_nom']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="demandeur_email" class="form-control" value="<?= fdb_h($inscription['demandeur_email']) ?>" required>
                </div>
                <div class="form-group">
                    <label>N° eProtec</label>
                    <input type="text" name="numero_eprotec" class="form-control" value="<?= fdb_h($inscription['numero_eprotec']) ?>">
                </div>
                <div class="form-group">
                    <label>Jour d'arrivée prévu</label>
                    <select name="jour_arrivee" class="form-select" id="select-jour-arrivee" onchange="toggleDateArrivee()">
                        <option value="jour_meme" <?= $inscription['jour_arrivee'] === 'jour_meme' ? 'selected' : '' ?>>Le jour même (mercredi) avant 16h</option>
                        <option value="veille" <?= $inscription['jour_arrivee'] === 'veille' ? 'selected' : '' ?>>La veille (mardi)</option>
                        <option value="autre" <?= $inscription['jour_arrivee'] === 'autre' ? 'selected' : '' ?>>Autre</option>
                    </select>
                </div>
                <div class="form-group" id="groupe-date-arrivee" style="<?= $inscription['jour_arrivee'] !== 'autre' ? 'display:none;' : '' ?>">
                    <label>Date et heure d'arrivée</label>
                    <input type="datetime-local" name="jour_arrivee_date" class="form-control" value="<?= $inscription['jour_arrivee_date'] ? date('Y-m-d\TH:i', strtotime($inscription['jour_arrivee_date'])) : '' ?>">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('modal-info')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Véhicules -->
<div class="modal-overlay" id="modal-vehicules">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="bi bi-truck"></i> Modifier les véhicules</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-vehicules')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_info">
            <input type="hidden" name="demandeur_prenom" value="<?= fdb_h($inscription['demandeur_prenom']) ?>">
            <input type="hidden" name="demandeur_nom" value="<?= fdb_h($inscription['demandeur_nom']) ?>">
            <input type="hidden" name="demandeur_email" value="<?= fdb_h($inscription['demandeur_email']) ?>">
            <input type="hidden" name="numero_eprotec" value="<?= fdb_h($inscription['numero_eprotec']) ?>">
            <input type="hidden" name="commentaire" value="<?= fdb_h($inscription['commentaire']) ?>">

            <div class="modal-body">
                <div style="display: flex; gap: 24px; justify-content: center;">
                    <div class="form-group" style="text-align: center;">
                        <label>VPS</label>
                        <select name="nb_vps" class="form-select" style="width: 80px;">
                            <?php for ($i = 0; $i <= 10; $i++): ?>
                                <option value="<?= $i ?>" <?= $inscription['nb_vps'] == $i ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group" style="text-align: center;">
                        <label>VTP</label>
                        <select name="nb_vtp" class="form-select" style="width: 80px;">
                            <?php for ($i = 0; $i <= 10; $i++): ?>
                                <option value="<?= $i ?>" <?= $inscription['nb_vtp'] == $i ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group" style="text-align: center;">
                        <label>Autre</label>
                        <select name="nb_autre_vehicule" class="form-select" style="width: 80px;">
                            <?php for ($i = 0; $i <= 10; $i++): ?>
                                <option value="<?= $i ?>" <?= $inscription['nb_autre_vehicule'] == $i ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('modal-vehicules')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Commentaire -->
<div class="modal-overlay" id="modal-commentaire">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="bi bi-chat-text"></i> Modifier le commentaire</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-commentaire')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_info">
            <input type="hidden" name="demandeur_prenom" value="<?= fdb_h($inscription['demandeur_prenom']) ?>">
            <input type="hidden" name="demandeur_nom" value="<?= fdb_h($inscription['demandeur_nom']) ?>">
            <input type="hidden" name="demandeur_email" value="<?= fdb_h($inscription['demandeur_email']) ?>">
            <input type="hidden" name="numero_eprotec" value="<?= fdb_h($inscription['numero_eprotec']) ?>">
            <input type="hidden" name="nb_vps" value="<?= $inscription['nb_vps'] ?>">
            <input type="hidden" name="nb_vtp" value="<?= $inscription['nb_vtp'] ?>">
            <input type="hidden" name="nb_autre_vehicule" value="<?= $inscription['nb_autre_vehicule'] ?>">

            <div class="modal-body">
                <div class="form-group">
                    <label>Commentaire</label>
                    <textarea name="commentaire" class="form-control" rows="4"><?= fdb_h($inscription['commentaire']) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('modal-commentaire')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modals pour chaque IS -->
<?php foreach ($is_list as $is): ?>
<div class="modal-overlay" id="modal-is-<?= $is['id'] ?>">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="bi bi-person"></i> Modifier <?= $is['ordre'] === 1 ? 'le Chef d\'équipe' : 'IS ' . $is['ordre'] ?></h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-is-<?= $is['id'] ?>')">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_is_full">
            <input type="hidden" name="is_id" value="<?= $is['id'] ?>">

            <div class="modal-body">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label>Prénom</label>
                        <input type="text" name="is_prenom" class="form-control" value="<?= fdb_h($is['prenom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Nom</label>
                        <input type="text" name="is_nom" class="form-control" value="<?= fdb_h($is['nom']) ?>" required>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 16px;">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_arene" value="1" <?= $is['volontaire_arene'] ? 'checked' : '' ?>>
                        <span style="font-size: 18px;">🐮</span> Volontaire pour l'arène
                    </label>
                </div>

                <div class="form-group" style="margin-top: 20px;">
                    <label>Disponibilités</label>
                    <div class="modal-dispos">
                        <?php foreach ($jours as $code => $label): ?>
                            <label class="modal-dispo-check <?= !empty($is['disponibilites'][$code]) ? 'checked' : '' ?>">
                                <input type="checkbox" name="dispo_<?= $code ?>" value="1" <?= !empty($is['disponibilites'][$code]) ? 'checked' : '' ?>>
                                <span><?= $label ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('modal-is-<?= $is['id'] ?>')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<style>
    /* Bouton modifier */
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

    /* Grille d'infos */
    .info-grid {
        display: grid;
        grid-template-columns: 120px 1fr;
        gap: 10px 16px;
        align-items: baseline;
    }
    .info-label {
        color: var(--fdb-text-muted);
        font-size: 13px;
    }
    .info-value {
        color: var(--fdb-text);
    }
    .info-value a {
        color: var(--fdb-primary-light);
    }

    /* Stats véhicules */
    .vehicule-stat {
        text-align: center;
    }
    .vehicule-count {
        font-size: 32px;
        font-weight: 700;
        color: var(--fdb-primary-light);
    }
    .vehicule-label {
        font-size: 13px;
        color: var(--fdb-text-muted);
    }

    /* Cards IS */
    .is-card {
        padding: 16px;
        border-bottom: 1px solid var(--fdb-border);
    }
    .is-card:last-child {
        border-bottom: none;
    }
    .is-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
    }
    .is-card-info {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .is-name {
        font-weight: 500;
    }
    .arene-badge {
        color: var(--fdb-warning);
        font-size: 14px;
    }
    .is-dispos {
        display: flex;
        gap: 6px;
    }
    .dispo-badge {
        padding: 4px 10px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 500;
    }
    .dispo-oui {
        background: var(--fdb-success);
        color: white;
    }
    .dispo-non {
        background: var(--fdb-bg);
        color: var(--fdb-text-muted);
        border: 1px solid var(--fdb-border);
    }

    /* Modal */
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.6);
        z-index: 1000;
        align-items: center;
        justify-content: center;
    }
    .modal-overlay.active {
        display: flex;
    }
    .modal-content {
        background: var(--fdb-card-bg);
        border-radius: 12px;
        width: 100%;
        max-width: 480px;
        max-height: 90vh;
        overflow: auto;
        box-shadow: 0 20px 60px rgba(0,0,0,0.4);
    }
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
    .modal-close:hover {
        color: var(--fdb-text);
    }
    .modal-body {
        padding: 20px;
    }
    .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        padding: 16px 20px;
        border-top: 1px solid var(--fdb-border);
    }

    .form-group {
        margin-bottom: 16px;
    }
    .form-group:last-child {
        margin-bottom: 0;
    }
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
    .checkbox-label input {
        width: 18px;
        height: 18px;
    }

    .modal-dispos {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }
    .modal-dispo-check {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 10px 16px;
        border-radius: 8px;
        background: var(--fdb-bg);
        border: 2px solid var(--fdb-border);
        cursor: pointer;
        transition: all 0.2s;
        font-weight: 500;
    }
    .modal-dispo-check input {
        display: none;
    }
    .modal-dispo-check.checked,
    .modal-dispo-check:has(input:checked) {
        background: var(--fdb-success);
        border-color: var(--fdb-success);
        color: white;
    }
</style>

<script>
function openModal(id) {
    document.getElementById(id).classList.add('active');
    document.body.style.overflow = 'hidden';
}

function toggleDateArrivee() {
    var select = document.getElementById('select-jour-arrivee');
    var groupe = document.getElementById('groupe-date-arrivee');
    if (select && groupe) {
        groupe.style.display = select.value === 'autre' ? 'block' : 'none';
    }
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
    document.body.style.overflow = '';
}

// Fermer le modal en cliquant sur l'overlay
document.querySelectorAll('.modal-overlay').forEach(function(overlay) {
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) {
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
});

// Toggle visuel pour les checkboxes de disponibilité dans les modals
document.querySelectorAll('.modal-dispo-check').forEach(function(label) {
    const checkbox = label.querySelector('input[type="checkbox"]');
    if (checkbox) {
        // Écouter l'événement change sur le checkbox (plus fiable)
        checkbox.addEventListener('change', function() {
            if (checkbox.checked) {
                label.classList.add('checked');
            } else {
                label.classList.remove('checked');
            }
        });
    }
});

// Fermer avec Escape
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
