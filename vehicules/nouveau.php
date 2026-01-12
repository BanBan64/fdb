<?php
/**
 * FDB - Fêtes de Bayonne - Creer/Modifier un véhicule
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/vehicules/');
    exit;
}

$base_url = fdb_base_url();
$errors = [];
$is_edit = false;
$vehicule = null;

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Mode edition
if (isset($_GET['id'])) {
    $vehicule = db_fetch_one("SELECT * FROM fdb_vehicules WHERE id = ? AND edition_id = ?", [(int)$_GET['id'], $edition_id]);
    if (!$vehicule) {
        fdb_set_flash('Véhicule non trouve', 'error');
        header('Location: ' . $base_url . '/vehicules/');
        exit;
    }
    $is_edit = true;
}

// Données de référence
$departements = db_fetch_all("SELECT code, nom FROM fdb_departements ORDER BY code");
$types_véhicules = ['VPS', 'VPSP', 'VTP', 'VL', 'VLHR', 'PERSO'];

// Valeurs par défaut
if (!$vehicule) {
    $vehicule = [
        'departement_code' => '64',
        'type' => 'VPS',
        'immatriculation' => '',
        'marque_modele' => '',
        'indicatif' => '',
        'actif' => 1
    ];
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $vehicule = [
        'departement_code' => $_POST['departement_code'] ?: null,
        'type' => $_POST['type'] ?? 'VPS',
        'immatriculation' => strtoupper(trim($_POST['immatriculation'] ?? '')),
        'marque_modele' => trim($_POST['marque_modele'] ?? ''),
        'indicatif' => strtoupper(trim($_POST['indicatif'] ?? '')),
        'actif' => isset($_POST['actif']) ? 1 : 0
    ];

    // Validations
    if (empty($vehicule['type'])) {
        $errors[] = 'Le type est obligatoire';
    }

    if (empty($errors)) {
        if ($is_edit) {
            db_execute("
                UPDATE fdb_vehicules SET
                    departement_code = ?, type = ?, immatriculation = ?,
                    marque_modele = ?, indicatif = ?, actif = ?
                WHERE id = ?
            ", [
                $vehicule['departement_code'],
                $vehicule['type'],
                $vehicule['immatriculation'] ?: null,
                $vehicule['marque_modele'] ?: null,
                $vehicule['indicatif'] ?: null,
                $vehicule['actif'],
                $_GET['id']
            ]);
            fdb_set_flash('Véhicule modifié avec succès', 'success');
        } else {
            db_execute("
                INSERT INTO fdb_vehicules (edition_id, departement_code, type, immatriculation, marque_modele, indicatif, actif)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ", [
                $edition_id,
                $vehicule['departement_code'],
                $vehicule['type'],
                $vehicule['immatriculation'] ?: null,
                $vehicule['marque_modele'] ?: null,
                $vehicule['indicatif'] ?: null,
                $vehicule['actif']
            ]);
            fdb_set_flash('Véhicule créé avec succès', 'success');
        }
        header('Location: ' . $base_url . '/vehicules/');
        exit;
    }
}

$page_title = $is_edit ? 'Modifier le véhicule' : 'Nouveau véhicule';
$breadcrumb = [
    ['label' => 'Véhicules', 'url' => $base_url . '/vehicules/'],
    ['label' => $is_edit ? 'Modifier' : 'Nouveau']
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

<div class="row">
    <div class="col-lg-6">
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <div class="fdb-card">
                <div class="fdb-card-header">
                    <h3 class="fdb-card-title">
                        <i class="bi bi-truck me-2"></i>Informations véhicule
                    </h3>
                </div>
                <div class="fdb-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Département</label>
                            <select name="departement_code" class="form-select">
                                <option value="">-- Aucun --</option>
                                <?php foreach ($departements as $dept): ?>
                                <option value="<?php echo fdb_h($dept['code']); ?>"
                                        <?php echo $vehicule['departement_code'] === $dept['code'] ? 'selected' : ''; ?>>
                                    <?php echo fdb_h($dept['code'] . ' - ' . $dept['nom']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Type *</label>
                            <select name="type" class="form-select" required>
                                <?php foreach ($types_véhicules as $t): ?>
                                <option value="<?php echo $t; ?>" <?php echo $vehicule['type'] === $t ? 'selected' : ''; ?>>
                                    <?php echo $t; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Indicatif / Nom</label>
                        <input type="text" name="indicatif" class="form-control"
                               value="<?php echo fdb_h($vehicule['indicatif']); ?>"
                               placeholder="Ex: RHUNE, IPARLA, AYOUS...">
                        <small class="text-muted">Nom ou indicatif radio du véhicule</small>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Immatriculation</label>
                            <input type="text" name="immatriculation" class="form-control"
                                   value="<?php echo fdb_h($vehicule['immatriculation']); ?>"
                                   placeholder="XX-000-XX" style="text-transform: uppercase;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Marque / Modele</label>
                            <input type="text" name="marque_modele" class="form-control"
                                   value="<?php echo fdb_h($vehicule['marque_modele']); ?>"
                                   placeholder="Ex: Renault Master">
                        </div>
                    </div>

                    <hr style="border-color: var(--fdb-border); margin: 20px 0;">

                    <div class="form-check">
                        <input type="checkbox" name="actif" id="actif" class="form-check-input"
                               <?php echo $vehicule['actif'] ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="actif">
                            Véhicule actif
                        </label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-3 mt-4">
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-check-lg me-1"></i>
                    <?php echo $is_edit ? 'Enregistrer' : 'Creer le véhicule'; ?>
                </button>
                <a href="<?php echo $base_url; ?>/vehicules/" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x-lg me-1"></i> Annuler
                </a>
            </div>
        </form>
    </div>

    <!-- Aide -->
    <div class="col-lg-6">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-info-circle me-2"></i>Types de véhicules
                </h3>
            </div>
            <div class="fdb-card-body">
                <dl style="margin: 0;">
                    <dt>VPS / VPSP</dt>
                    <dd style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        Véhicule de Premiers Secours (standard ou polyvalent)
                    </dd>

                    <dt>VTP</dt>
                    <dd style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        Véhicule de Transport de Personnel
                    </dd>

                    <dt>VL</dt>
                    <dd style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        Véhicule Leger
                    </dd>

                    <dt>VLHR</dt>
                    <dd style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        Véhicule Leger Hors Route
                    </dd>

                    <dt>PERSO</dt>
                    <dd style="color: var(--fdb-text-muted); margin-bottom: 0;">
                        Véhicule personnel (pour remboursement km)
                    </dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
