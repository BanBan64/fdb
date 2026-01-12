<?php
/**
 * FDB - Dupliquer un DPS
 * Crée une copie d'un DPS existant avec possibilité de changer date/horaires
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/dps/');
    exit;
}

$base_url = fdb_base_url();
$errors = [];

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];
$edition = $current_edition;

// Récupérer le DPS source
if (!isset($_GET['id'])) {
    fdb_set_flash('DPS non spécifié', 'error');
    header('Location: ' . $base_url . '/dps/');
    exit;
}

$source_dps = db_fetch_one("
    SELECT d.*, c.nom AS categorie_nom
    FROM fdb_dps d
    LEFT JOIN fdb_dps_categories c ON d.categorie_id = c.id
    WHERE d.id = ? AND d.edition_id = ?
", [(int)$_GET['id'], $edition_id]);

if (!$source_dps) {
    fdb_set_flash('DPS non trouvé', 'error');
    header('Location: ' . $base_url . '/dps/');
    exit;
}

// Récupérer les postes du DPS source
$source_postes = db_fetch_all("
    SELECT * FROM fdb_postes WHERE dps_id = ? ORDER BY ordre_affichage
", [$source_dps['id']]);

// Catégories DPS
$categories = db_fetch_all("SELECT id, nom, couleur, icone FROM fdb_dps_categories ORDER BY ordre_affichage, nom");

// Valeurs par défaut (copie du DPS source)
$dps = [
    'nom' => $source_dps['nom'] . ' (copie)',
    'type' => $source_dps['type'],
    'categorie_id' => $source_dps['categorie_id'],
    'date' => $source_dps['date_dps'],
    'heure_rassemblement' => $source_dps['heure_rassemblement'],
    'heure_debut' => $source_dps['heure_debut'],
    'heure_fin' => $source_dps['heure_fin'],
    'lieu' => $source_dps['lieu'],
    'description' => $source_dps['description'],
    'duree_forfaitaire_heures' => $source_dps['duree_forfaitaire_heures'],
    'mineurs_autorises' => $source_dps['mineurs_autorises'],
    'actif' => $source_dps['actif']
];

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $dps = [
        'nom' => trim($_POST['nom'] ?? ''),
        'type' => $_POST['type'] ?? 'NUIT',
        'categorie_id' => !empty($_POST['categorie_id']) ? (int)$_POST['categorie_id'] : null,
        'date' => $_POST['date'] ?? '',
        'heure_rassemblement' => $_POST['heure_rassemblement'] ?: null,
        'heure_debut' => $_POST['heure_debut'] ?? '',
        'heure_fin' => $_POST['heure_fin'] ?? '',
        'lieu' => trim($_POST['lieu'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'duree_forfaitaire_heures' => floatval(str_replace(',', '.', $_POST['duree_forfaitaire_heures'] ?? 0)),
        'mineurs_autorises' => isset($_POST['mineurs_autorises']) ? 1 : 0,
        'actif' => isset($_POST['actif']) ? 1 : 0
    ];

    $copier_postes = isset($_POST['copier_postes']);

    // Validations
    if (empty($dps['nom'])) {
        $errors[] = 'Le nom du DPS est obligatoire';
    }
    if (empty($dps['date'])) {
        $errors[] = 'La date est obligatoire';
    }
    if (empty($dps['heure_debut']) || empty($dps['heure_fin'])) {
        $errors[] = 'Les horaires sont obligatoires';
    }

    if (empty($errors)) {
        // Créer le nouveau DPS
        db_execute("
            INSERT INTO fdb_dps (edition_id, nom, type, categorie_id, date_dps, heure_rassemblement,
                                 heure_debut, heure_fin, lieu, adresse, latitude, longitude,
                                 description, duree_forfaitaire_heures, mineurs_autorises, actif)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $edition_id,
            $dps['nom'],
            $dps['type'],
            $dps['categorie_id'],
            $dps['date'],
            $dps['heure_rassemblement'],
            $dps['heure_debut'],
            $dps['heure_fin'],
            $dps['lieu'] ?: null,
            $dps['adresse'] ?? null,
            $dps['latitude'] ?? null,
            $dps['longitude'] ?? null,
            $dps['description'] ?: null,
            $dps['duree_forfaitaire_heures'] ?: null,
            $dps['mineurs_autorises'],
            $dps['actif']
        ]);

        $new_dps_id = db_last_insert_id();

        // Copier les postes si demandé
        if ($copier_postes && !empty($source_postes)) {
            foreach ($source_postes as $poste) {
                db_execute("
                    INSERT INTO fdb_postes (dps_id, nom, secteur, compétence_requise_id,
                                            necessite_permis_vps, necessite_volontaire_vac,
                                            véhicule_associe, ordre_affichage)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ", [
                    $new_dps_id,
                    $poste['nom'],
                    $poste['secteur'],
                    $poste['compétence_requise_id'],
                    $poste['necessite_permis_vps'],
                    $poste['necessite_volontaire_vac'],
                    $poste['véhicule_associe'],
                    $poste['ordre_affichage']
                ]);
            }
        }

        fdb_set_flash('DPS dupliqué avec succès', 'success');
        header('Location: ' . $base_url . '/dps/voir.php?id=' . $new_dps_id);
        exit;
    }
}

$page_title = 'Dupliquer DPS';
$breadcrumb = [
    ['label' => 'DPS', 'url' => $base_url . '/dps/'],
    ['label' => $source_dps['nom'], 'url' => $base_url . '/dps/voir.php?id=' . $source_dps['id']],
    ['label' => 'Dupliquer']
];

ob_start();
?>

<style>
.form-grid { display: grid; gap: 16px; }
.form-grid-2 { grid-template-columns: 1fr 1fr; }
.form-grid-3 { grid-template-columns: 1fr 1fr 1fr; }
.form-group { display: flex; flex-direction: column; gap: 6px; }
.form-group label { font-size: 13px; font-weight: 500; color: var(--fdb-text-muted); }
.form-group input, .form-group select, .form-group textarea {
    padding: 10px 12px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    background: var(--fdb-dark-bg);
    color: var(--fdb-text);
    font-size: 14px;
}
.form-group input:focus, .form-group select:focus, .form-group textarea:focus {
    outline: none;
    border-color: var(--fdb-primary);
    box-shadow: 0 0 0 2px rgba(251, 191, 36, 0.2);
}
.form-divider { border: none; border-top: 1px solid var(--fdb-border); margin: 8px 0; }
.form-check-inline { display: flex; align-items: center; gap: 8px; }
.form-check-inline input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--fdb-primary); }
.form-check-inline label { font-size: 14px; cursor: pointer; }
.source-info {
    background: linear-gradient(135deg, rgba(251, 191, 36, 0.08) 0%, rgba(251, 191, 36, 0.03) 100%);
    border-radius: 10px;
    padding: 20px;
    border: 1px solid rgba(251, 191, 36, 0.25);
    border-left: 4px solid #fbbf24;
}
.source-info-title {
    font-size: 11px;
    color: #fbbf24;
    margin-bottom: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 600;
}
.source-info-value {
    font-weight: 600;
    font-size: 16px;
    color: #fff;
}
@media (max-width: 768px) {
    .form-grid-2, .form-grid-3 { grid-template-columns: 1fr; }
}
</style>

<?php if (!empty($errors)): ?>
<div class="fdb-alert fdb-alert-error mb-4">
    <i class="bi bi-exclamation-triangle" style="margin-right: 8px;"></i>
    <ul style="margin: 0; padding-left: 20px;">
        <?php foreach ($errors as $error): ?>
        <li><?php echo fdb_h($error); ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<!-- Info DPS source -->
<div class="fdb-card" style="margin-bottom: 24px;">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-copy" style="margin-right: 8px;"></i>Duplication de DPS
        </h3>
    </div>
    <div class="fdb-card-body">
        <div class="source-info">
            <div class="source-info-title">DPS source</div>
            <div class="source-info-value">
                <i class="bi bi-<?php echo $source_dps['type'] === 'NUIT' ? 'moon-stars' : 'sun'; ?>" style="margin-right: 6px;"></i>
                <?php echo fdb_h($source_dps['nom']); ?>
                <span style="color: var(--fdb-text-muted); margin-left: 8px;">
                    <?php echo fdb_formatDateFr($source_dps['date_dps']); ?>
                    (<?php echo substr($source_dps['heure_debut'], 0, 5); ?> - <?php echo substr($source_dps['heure_fin'], 0, 5); ?>)
                </span>
                <?php if ($source_dps['categorie_nom']): ?>
                <span class="fdb-badge fdb-badge-info" style="margin-left: 8px;">
                    <?php echo fdb_h($source_dps['categorie_nom']); ?>
                </span>
                <?php endif; ?>
            </div>
            <div style="margin-top: 8px; font-size: 13px; color: var(--fdb-text-muted);">
                <?php echo count($source_postes); ?> poste(s) à dupliquer
            </div>
        </div>
    </div>
</div>

<form method="post">
    <?= CsrfProtection::getTokenField() ?>
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-clipboard-pulse" style="margin-right: 8px;"></i>Nouveau DPS
            </h3>
            <span class="fdb-badge fdb-badge-info"><?php echo $edition['annee']; ?></span>
        </div>
        <div class="fdb-card-body">
            <div class="form-group" style="margin-bottom: 16px;">
                <label>Nom du DPS *</label>
                <input type="text" name="nom"
                       value="<?php echo fdb_h($dps['nom']); ?>" required
                       placeholder="Ex: Nuit Mercredi, Course de vaches Matin...">
            </div>

            <div class="form-grid form-grid-2" style="margin-bottom: 16px;">
                <div class="form-group">
                    <label>Type *</label>
                    <select name="type">
                        <option value="NUIT" <?php echo $dps['type'] === 'NUIT' ? 'selected' : ''; ?>>Nuit</option>
                        <option value="JOUR" <?php echo $dps['type'] === 'JOUR' ? 'selected' : ''; ?>>Jour</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Catégorie</label>
                    <select name="categorie_id">
                        <option value="">-- Aucune --</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>"
                                <?php echo $dps['categorie_id'] == $cat['id'] ? 'selected' : ''; ?>>
                            <?php echo fdb_h($cat['nom']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-grid form-grid-2" style="margin-bottom: 16px;">
                <div class="form-group">
                    <label>Date *</label>
                    <input type="date" name="date"
                           value="<?php echo fdb_h($dps['date']); ?>" required
                           min="<?php echo $edition['date_debut']; ?>"
                           max="<?php echo $edition['date_fin']; ?>">
                </div>
                <div class="form-group">
                    <label>Lieu</label>
                    <input type="text" name="lieu"
                           value="<?php echo fdb_h($dps['lieu']); ?>">
                </div>
            </div>

            <hr class="form-divider">

            <div class="form-grid form-grid-3" style="margin-bottom: 16px;">
                <div class="form-group">
                    <label>Rassemblement</label>
                    <input type="time" name="heure_rassemblement"
                           value="<?php echo $dps['heure_rassemblement'] ? substr($dps['heure_rassemblement'], 0, 5) : ''; ?>">
                </div>
                <div class="form-group">
                    <label>Début *</label>
                    <input type="time" name="heure_debut"
                           value="<?php echo substr($dps['heure_debut'], 0, 5); ?>" required>
                </div>
                <div class="form-group">
                    <label>Fin *</label>
                    <input type="time" name="heure_fin"
                           value="<?php echo substr($dps['heure_fin'], 0, 5); ?>" required>
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label>Durée forfaitaire (heures)</label>
                <input type="number" name="duree_forfaitaire_heures" style="max-width: 150px;"
                       value="<?php echo $dps['duree_forfaitaire_heures']; ?>" step="0.5" min="0">
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label>Description</label>
                <textarea name="description" rows="2"><?php echo fdb_h($dps['description']); ?></textarea>
            </div>

            <hr class="form-divider">

            <div class="form-check-inline" style="margin-bottom: 8px;">
                <input type="checkbox" name="mineurs_autorises" id="mineurs_autorises"
                       <?php echo $dps['mineurs_autorises'] ? 'checked' : ''; ?>>
                <label for="mineurs_autorises">Mineurs autorisés</label>
            </div>

            <div class="form-check-inline" style="margin-bottom: 16px;">
                <input type="checkbox" name="actif" id="actif"
                       <?php echo $dps['actif'] ? 'checked' : ''; ?>>
                <label for="actif">DPS actif</label>
            </div>

            <hr class="form-divider">

            <div class="form-check-inline" style="background: var(--fdb-dark-bg); padding: 16px; border-radius: 8px;">
                <input type="checkbox" name="copier_postes" id="copier_postes" checked>
                <label for="copier_postes">
                    <strong>Copier les <?php echo count($source_postes); ?> poste(s)</strong>
                    <small style="display: block; color: var(--fdb-text-muted);">
                        Les postes seront dupliqués sans les affectations
                    </small>
                </label>
            </div>
        </div>
    </div>

    <!-- Boutons -->
    <div style="display: flex; gap: 12px; margin-top: 24px;">
        <button type="submit" class="fdb-btn fdb-btn-primary">
            <i class="bi bi-copy" style="margin-right: 6px;"></i> Dupliquer le DPS
        </button>
        <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $source_dps['id']; ?>" class="fdb-btn fdb-btn-outline">
            <i class="bi bi-x-lg" style="margin-right: 6px;"></i> Annuler
        </a>
    </div>
</form>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
