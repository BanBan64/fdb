<?php
/**
 * FDB - Fêtes de Bayonne - Créer un bénévole
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/benevoles/');
    exit;
}

$base_url = fdb_base_url();
$errors = [];

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Données de référence
$departements = db_fetch_all("SELECT code, nom FROM fdb_departements ORDER BY code");
$competences = db_fetch_all("SELECT id, code, libelle, type FROM fdb_competences ORDER BY ordre_affichage");

// Valeurs par défaut
$benevole = [
    'nom' => '',
    'prenom' => '',
    'date_naissance' => '',
    'sexe' => 'H',
    'departement_code' => '64',
    'email' => '',
    'telephone' => '',
    'volontaire_log' => 0,
    'volontaire_vac' => 0,
    'notes' => ''
];
$selected_compétences = [];

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $benevole = [
        'nom' => strtoupper(trim($_POST['nom'] ?? '')),
        'prenom' => ucfirst(strtolower(trim($_POST['prenom'] ?? ''))),
        'date_naissance' => $_POST['date_naissance'] ?? null,
        'sexe' => $_POST['sexe'] ?? 'H',
        'departement_code' => $_POST['departement_code'] ?: null,
        'email' => strtolower(trim($_POST['email'] ?? '')),
        'telephone' => trim($_POST['telephone'] ?? ''),
        'volontaire_log' => isset($_POST['volontaire_log']) ? 1 : 0,
        'volontaire_vac' => isset($_POST['volontaire_vac']) ? 1 : 0,
        'notes' => trim($_POST['notes'] ?? '')
    ];
    $selected_compétences = $_POST['compétences'] ?? [];

    // Validations
    if (empty($benevole['nom'])) {
        $errors[] = 'Le nom est obligatoire';
    }
    if (empty($benevole['prenom'])) {
        $errors[] = 'Le prénom est obligatoire';
    }

    // Vérifier doublon dans cette édition
    if (empty($errors)) {
        $existing = db_fetch_one(
            "SELECT id FROM fdb_benevoles WHERE edition_id = ? AND nom = ? AND prenom = ? AND departement_code = ?",
            [$edition_id, $benevole['nom'], $benevole['prenom'], $benevole['departement_code']]
        );
        if ($existing) {
            $errors[] = 'Un bénévole avec ce nom, prénom et département existe déjà pour cette édition';
        }
    }

    if (empty($errors)) {
        // Inserer le bénévole avec l'édition courante
        db_execute("
            INSERT INTO fdb_benevoles (edition_id, nom, prenom, date_naissance, sexe, departement_code,
                                       email, telephone, volontaire_log, volontaire_vac, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $edition_id,
            $benevole['nom'],
            $benevole['prenom'],
            $benevole['date_naissance'] ?: null,
            $benevole['sexe'],
            $benevole['departement_code'],
            $benevole['email'] ?: null,
            $benevole['telephone'] ?: null,
            $benevole['volontaire_log'],
            $benevole['volontaire_vac'],
            $benevole['notes'] ?: null
        ]);

        $benevole_id = $pdo->lastInsertId();

        // Ajouter les compétences
        foreach ($selected_compétences as $comp_id) {
            db_execute(
                "INSERT INTO fdb_benevole_competences (benevole_id, competence_id) VALUES (?, ?)",
                [$benevole_id, (int)$comp_id]
            );
        }

        fdb_set_flash('Bénévole créé avec succès', 'success');
        header('Location: ' . $base_url . '/benevoles/voir.php?id=' . $benevole_id);
        exit;
    }
}

$page_title = 'Nouveau bénévole';
$breadcrumb = [
    ['label' => 'Bénévoles', 'url' => $base_url . '/benevoles/'],
    ['label' => 'Nouveau']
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
        </div>
    </div>

    <!-- Boutons -->
    <div class="d-flex gap-3 mt-4">
        <button type="submit" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-check-lg me-1"></i> Créer le bénévole
        </button>
        <a href="<?php echo $base_url; ?>/benevoles/" class="fdb-btn fdb-btn-outline">
            <i class="bi bi-x-lg me-1"></i> Annuler
        </a>
    </div>
</form>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
