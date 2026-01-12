<?php
/**
 * FDB - Fêtes de Bayonne - Modifier un bénévole
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once FDB_ROOT . '/functions_planning.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/benevoles/');
    exit;
}

$base_url = fdb_base_url();

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer le bénévole (doit appartenir a l'édition courante)
if (!isset($_GET['id'])) {
    header('Location: ' . $base_url . '/benevoles/');
    exit;
}

$benevole = db_fetch_one("SELECT * FROM fdb_benevoles WHERE id = ? AND edition_id = ?", [(int)$_GET['id'], $edition_id]);
if (!$benevole) {
    fdb_set_flash('Bénévole non trouvé', 'error');
    header('Location: ' . $base_url . '/benevoles/');
    exit;
}

$errors = [];

// Données de référence
$departements = db_fetch_all("SELECT code, nom FROM fdb_departements ORDER BY code");
$competences = db_fetch_all("SELECT id, code, libelle, type FROM fdb_competences ORDER BY ordre_affichage");

// Compétences actuelles
$current_comps = db_fetch_all(
    "SELECT competence_id FROM fdb_benevole_competences WHERE benevole_id = ?",
    [$benevole['id']]
);
$selected_compétences = array_column($current_comps, 'competence_id');

// Disponibilités actuelles
$disponibilites = fdb_getDisponibilites($benevole['id'], $edition_id);
if (!$disponibilites) {
    $disponibilites = [
        'dispo_mercredi' => 1,
        'dispo_jeudi' => 1,
        'dispo_vendredi' => 1,
        'dispo_samedi' => 1,
        'dispo_dimanche' => 1,
        'notes' => ''
    ];
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $benevole['nom'] = strtoupper(trim($_POST['nom'] ?? ''));
    $benevole['prenom'] = ucfirst(strtolower(trim($_POST['prenom'] ?? '')));
    $benevole['date_naissance'] = $_POST['date_naissance'] ?: null;
    $benevole['sexe'] = $_POST['sexe'] ?? 'H';
    $benevole['departement_code'] = $_POST['departement_code'] ?: null;
    $benevole['email'] = strtolower(trim($_POST['email'] ?? ''));
    $benevole['telephone'] = trim($_POST['telephone'] ?? '');
    $benevole['volontaire_log'] = isset($_POST['volontaire_log']) ? 1 : 0;
    $benevole['volontaire_vac'] = isset($_POST['volontaire_vac']) ? 1 : 0;
    $benevole['notes'] = trim($_POST['notes'] ?? '');
    $benevole['actif'] = isset($_POST['actif']) ? 1 : 0;
    $selected_compétences = $_POST['compétences'] ?? [];

    // Validations
    if (empty($benevole['nom'])) {
        $errors[] = 'Le nom est obligatoire';
    }
    if (empty($benevole['prenom'])) {
        $errors[] = 'Le prénom est obligatoire';
    }

    // Vérifier doublon (hors lui-meme, dans cette édition)
    if (empty($errors)) {
        $existing = db_fetch_one(
            "SELECT id FROM fdb_benevoles WHERE edition_id = ? AND nom = ? AND prenom = ? AND departement_code = ? AND id != ?",
            [$edition_id, $benevole['nom'], $benevole['prenom'], $benevole['departement_code'], $benevole['id']]
        );
        if ($existing) {
            $errors[] = 'Un autre bénévole avec ce nom, prénom et département existe déjà';
        }
    }

    if (empty($errors)) {
        // Mettre à jour le bénévole
        db_execute("
            UPDATE fdb_benevoles SET
                nom = ?, prenom = ?, date_naissance = ?, sexe = ?, departement_code = ?,
                email = ?, telephone = ?, volontaire_log = ?, volontaire_vac = ?,
                notes = ?, actif = ?
            WHERE id = ?
        ", [
            $benevole['nom'],
            $benevole['prenom'],
            $benevole['date_naissance'],
            $benevole['sexe'],
            $benevole['departement_code'],
            $benevole['email'] ?: null,
            $benevole['telephone'] ?: null,
            $benevole['volontaire_log'],
            $benevole['volontaire_vac'],
            $benevole['notes'] ?: null,
            $benevole['actif'],
            $benevole['id']
        ]);

        // Mettre à jour les compétences
        db_execute("DELETE FROM fdb_benevole_competences WHERE benevole_id = ?", [$benevole['id']]);
        foreach ($selected_compétences as $comp_id) {
            db_execute(
                "INSERT INTO fdb_benevole_competences (benevole_id, competence_id) VALUES (?, ?)",
                [$benevole['id'], (int)$comp_id]
            );
        }

        // Mettre à jour les disponibilités
        $dispos = [
            'mercredi' => isset($_POST['dispo_mercredi']) ? 1 : 0,
            'jeudi' => isset($_POST['dispo_jeudi']) ? 1 : 0,
            'vendredi' => isset($_POST['dispo_vendredi']) ? 1 : 0,
            'samedi' => isset($_POST['dispo_samedi']) ? 1 : 0,
            'dimanche' => isset($_POST['dispo_dimanche']) ? 1 : 0,
            'notes' => trim($_POST['notes_dispo'] ?? '')
        ];
        fdb_setDisponibilites($benevole['id'], $edition_id, $dispos);

        fdb_set_flash('Bénévole modifié avec succès', 'success');
        header('Location: ' . $base_url . '/benevoles/voir.php?id=' . $benevole['id']);
        exit;
    }
}

$page_title = 'Modifier ' . $benevole['prenom'] . ' ' . $benevole['nom'];
$breadcrumb = [
    ['label' => 'Bénévoles', 'url' => $base_url . '/benevoles/'],
    ['label' => $benevole['prenom'] . ' ' . $benevole['nom'], 'url' => $base_url . '/benevoles/voir.php?id=' . $benevole['id']],
    ['label' => 'Modifier']
];

ob_start();
?>

<?php if (!empty($errors)): ?>
<div class="fdb-alert fdb-alert-error mb-4">
    <i class="bi bi-exclamation-triangle me-2"></i>
    <ul style="margin: 0; padding-left: 20px;">
        <?php foreach ($errors as $error): ?>
        <li><?php echo fdb_h($error); ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post">
    <?= CsrfProtection::getTokenField() ?>
    <div class="row g-4">
        <!-- Informations personnelles -->
        <div class="col-lg-6">
            <div class="fdb-card">
                <div class="fdb-card-header">
                    <h3 class="fdb-card-title">
                        <i class="bi bi-person me-2"></i>Informations personnelles
                    </h3>
                </div>
                <div class="fdb-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nom *</label>
                            <input type="text" name="nom" class="form-control"
                                   value="<?php echo fdb_h($benevole['nom']); ?>" required
                                   style="text-transform: uppercase;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Prenom *</label>
                            <input type="text" name="prenom" class="form-control"
                                   value="<?php echo fdb_h($benevole['prenom']); ?>" required
                                   style="text-transform: capitalize;">
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Date de naissance</label>
                            <input type="date" name="date_naissance" class="form-control"
                                   value="<?php echo fdb_h($benevole['date_naissance']); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sexe</label>
                            <div class="d-flex gap-3 mt-2">
                                <div class="form-check">
                                    <input type="radio" name="sexe" value="H" id="sexe_h"
                                           class="form-check-input"
                                           <?php echo $benevole['sexe'] === 'H' ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="sexe_h">Homme</label>
                                </div>
                                <div class="form-check">
                                    <input type="radio" name="sexe" value="F" id="sexe_f"
                                           class="form-check-input"
                                           <?php echo $benevole['sexe'] === 'F' ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="sexe_f">Femme</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Département</label>
                        <select name="departement_code" class="form-select">
                            <option value="">-- Aucun --</option>
                            <?php foreach ($departements as $dept): ?>
                            <option value="<?php echo fdb_h($dept['code']); ?>"
                                    <?php echo $benevole['departement_code'] === $dept['code'] ? 'selected' : ''; ?>>
                                <?php echo fdb_h($dept['code'] . ' - ' . $dept['nom']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <hr style="border-color: var(--fdb-border); margin: 20px 0;">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control"
                                   value="<?php echo fdb_h($benevole['email']); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Telephone</label>
                            <input type="tel" name="telephone" class="form-control"
                                   value="<?php echo fdb_h($benevole['telephone']); ?>">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3"><?php echo fdb_h($benevole['notes']); ?></textarea>
                    </div>

                    <hr style="border-color: var(--fdb-border); margin: 20px 0;">

                    <div class="form-check">
                        <input type="checkbox" name="actif" id="actif" class="form-check-input"
                               <?php echo $benevole['actif'] ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="actif">
                            Bénévole actif
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Compétences et options -->
        <div class="col-lg-6">
            <div class="fdb-card">
                <div class="fdb-card-header">
                    <h3 class="fdb-card-title">
                        <i class="bi bi-award me-2"></i>Compétences
                    </h3>
                </div>
                <div class="fdb-card-body">
                    <?php
                    $competences_by_type = [];
                    foreach ($competences as $c) {
                        $competences_by_type[$c['type']][] = $c;
                    }
                    ?>

                    <?php if (isset($competences_by_type['operationnel'])): ?>
                    <h6 style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        <i class="bi bi-star me-1"></i>Operationnelles
                    </h6>
                    <div class="row g-2 mb-3">
                        <?php foreach ($competences_by_type['operationnel'] as $c): ?>
                        <div class="col-6">
                            <div class="form-check">
                                <input type="checkbox" name="compétences[]" value="<?php echo $c['id']; ?>"
                                       id="comp_<?php echo $c['id']; ?>" class="form-check-input"
                                       <?php echo in_array($c['id'], $selected_compétences) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="comp_<?php echo $c['id']; ?>">
                                    <strong><?php echo fdb_h($c['code']); ?></strong>
                                    <span class="text-muted">- <?php echo fdb_h($c['libelle']); ?></span>
                                </label>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (isset($competences_by_type['medical'])): ?>
                    <h6 style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        <i class="bi bi-heart-pulse me-1"></i>Medicales
                    </h6>
                    <div class="row g-2 mb-3">
                        <?php foreach ($competences_by_type['medical'] as $c): ?>
                        <div class="col-6">
                            <div class="form-check">
                                <input type="checkbox" name="compétences[]" value="<?php echo $c['id']; ?>"
                                       id="comp_<?php echo $c['id']; ?>" class="form-check-input"
                                       <?php echo in_array($c['id'], $selected_compétences) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="comp_<?php echo $c['id']; ?>">
                                    <strong><?php echo fdb_h($c['code']); ?></strong>
                                    <span class="text-muted">- <?php echo fdb_h($c['libelle']); ?></span>
                                </label>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (isset($competences_by_type['permis'])): ?>
                    <h6 style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        <i class="bi bi-truck me-1"></i>Permis
                    </h6>
                    <div class="row g-2 mb-3">
                        <?php foreach ($competences_by_type['permis'] as $c): ?>
                        <div class="col-6">
                            <div class="form-check">
                                <input type="checkbox" name="compétences[]" value="<?php echo $c['id']; ?>"
                                       id="comp_<?php echo $c['id']; ?>" class="form-check-input"
                                       <?php echo in_array($c['id'], $selected_compétences) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="comp_<?php echo $c['id']; ?>">
                                    <strong><?php echo fdb_h($c['code']); ?></strong>
                                    <span class="text-muted">- <?php echo fdb_h($c['libelle']); ?></span>
                                </label>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (isset($competences_by_type['specialite'])): ?>
                    <h6 style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        <i class="bi bi-tools me-1"></i>Specialites
                    </h6>
                    <div class="row g-2 mb-3">
                        <?php foreach ($competences_by_type['specialite'] as $c): ?>
                        <div class="col-6">
                            <div class="form-check">
                                <input type="checkbox" name="compétences[]" value="<?php echo $c['id']; ?>"
                                       id="comp_<?php echo $c['id']; ?>" class="form-check-input"
                                       <?php echo in_array($c['id'], $selected_compétences) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="comp_<?php echo $c['id']; ?>">
                                    <strong><?php echo fdb_h($c['code']); ?></strong>
                                    <span class="text-muted">- <?php echo fdb_h($c['libelle']); ?></span>
                                </label>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <hr style="border-color: var(--fdb-border); margin: 20px 0;">

                    <h6 style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        <i class="bi bi-hand-thumbs-up me-1"></i>Volontariats
                    </h6>
                    <div class="form-check mb-2">
                        <input type="checkbox" name="volontaire_log" id="volontaire_log" class="form-check-input"
                               <?php echo $benevole['volontaire_log'] ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="volontaire_log">
                            Volontaire équipe logistique (LOG)
                        </label>
                    </div>
                    <div class="form-check">
                        <input type="checkbox" name="volontaire_vac" id="volontaire_vac" class="form-check-input"
                               <?php echo $benevole['volontaire_vac'] ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="volontaire_vac">
                            Volontaire arène vaches (VAC)
                        </label>
                    </div>
                </div>
            </div>

            <!-- Disponibilités -->
            <div class="fdb-card mt-4">
                <div class="fdb-card-header">
                    <h3 class="fdb-card-title">
                        <i class="bi bi-calendar-check me-2"></i>Disponibilités Edition <?php echo $current_edition['annee']; ?>
                    </h3>
                </div>
                <div class="fdb-card-body">
                    <p style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 16px;">
                        Cochez les jours où le bénévole est disponible pour les DPS
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                        <div class="form-check">
                            <input type="checkbox" name="dispo_mercredi" id="dispo_mercredi" class="form-check-input"
                                   <?php echo $disponibilites['dispo_mercredi'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="dispo_mercredi">Mercredi</label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" name="dispo_jeudi" id="dispo_jeudi" class="form-check-input"
                                   <?php echo $disponibilites['dispo_jeudi'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="dispo_jeudi">Jeudi</label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" name="dispo_vendredi" id="dispo_vendredi" class="form-check-input"
                                   <?php echo $disponibilites['dispo_vendredi'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="dispo_vendredi">Vendredi</label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" name="dispo_samedi" id="dispo_samedi" class="form-check-input"
                                   <?php echo $disponibilites['dispo_samedi'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="dispo_samedi">Samedi</label>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" name="dispo_dimanche" id="dispo_dimanche" class="form-check-input"
                                   <?php echo $disponibilites['dispo_dimanche'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="dispo_dimanche">Dimanche</label>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label">Notes disponibilités</label>
                        <textarea name="notes_dispo" class="form-control" rows="2"
                                  placeholder="Ex: Disponible uniquement après 18h le jeudi..."><?php echo fdb_h($disponibilites['notes'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Boutons -->
    <div class="d-flex gap-3 mt-4">
        <button type="submit" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-check-lg me-1"></i> Enregistrer les modifications
        </button>
        <a href="<?php echo $base_url; ?>/benevoles/voir.php?id=<?php echo $benevole['id']; ?>" class="fdb-btn fdb-btn-outline">
            <i class="bi bi-x-lg me-1"></i> Annuler
        </a>
    </div>
</form>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
