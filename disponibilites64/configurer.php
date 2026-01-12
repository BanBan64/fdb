<?php
/**
 * FDB - Configuration du formulaire de disponibilités
 * Interface simple pour gérer les questions et choix
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';

fdb_require_permission('admin');

$page_title = "Configurer le formulaire";
$breadcrumb = [
    ['label' => 'Disponibilités', 'url' => 'index.php'],
    ['label' => 'Configuration']
];

$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

$message = '';
$message_type = '';

// Vérifier si les tables existent
$tables_ok = true;
try {
    db_fetch_one("SELECT 1 FROM fdb_questions LIMIT 1");
} catch (Exception $e) {
    $tables_ok = false;
}

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tables_ok) {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {
            // ========== QUESTIONS ==========
            case 'add_question':
                $titre = trim($_POST['titre'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $type = $_POST['type'] ?? 'checkbox';
                $obligatoire = isset($_POST['obligatoire']) ? 1 : 0;

                if (!$titre) {
                    throw new Exception("Le titre est obligatoire.");
                }

                $max_ordre = db_fetch_single("SELECT MAX(ordre) FROM fdb_questions WHERE edition_id = ?", [$edition_id]) ?: 0;

                db_execute("
                    INSERT INTO fdb_questions (edition_id, titre, description, type, obligatoire, ordre)
                    VALUES (?, ?, ?, ?, ?, ?)
                ", [$edition_id, $titre, $description ?: null, $type, $obligatoire, $max_ordre + 1]);

                $question_id = db_last_insert_id();

                // Si des choix sont fournis, les ajouter
                if (!empty($_POST['choix']) && is_array($_POST['choix'])) {
                    $ordre = 1;
                    foreach ($_POST['choix'] as $choix) {
                        $choix = trim($choix);
                        if ($choix) {
                            db_execute("
                                INSERT INTO fdb_choix (question_id, libelle, ordre)
                                VALUES (?, ?, ?)
                            ", [$question_id, $choix, $ordre++]);
                        }
                    }
                }

                $message = "Question ajoutée.";
                $message_type = "success";
                break;

            case 'update_question':
                $id = (int)($_POST['id'] ?? 0);
                $titre = trim($_POST['titre'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $type = $_POST['type'] ?? 'checkbox';
                $obligatoire = isset($_POST['obligatoire']) ? 1 : 0;

                if (!$id || !$titre) {
                    throw new Exception("Données manquantes.");
                }

                db_execute("
                    UPDATE fdb_questions SET titre = ?, description = ?, type = ?, obligatoire = ?
                    WHERE id = ? AND edition_id = ?
                ", [$titre, $description ?: null, $type, $obligatoire, $id, $edition_id]);

                $message = "Question modifiée.";
                $message_type = "success";
                break;

            case 'delete_question':
                $id = (int)($_POST['id'] ?? 0);

                // Vérifier s'il y a des réponses
                $nb_reponses = db_fetch_single("
                    SELECT COUNT(*) FROM fdb_formulaire_reponses WHERE question_id = ?
                ", [$id]);

                if ($nb_reponses > 0) {
                    throw new Exception("Impossible de supprimer : $nb_reponses réponse(s) enregistrée(s).");
                }

                db_execute("DELETE FROM fdb_choix WHERE question_id = ?", [$id]);
                db_execute("DELETE FROM fdb_questions WHERE id = ? AND edition_id = ?", [$id, $edition_id]);

                $message = "Question supprimée.";
                $message_type = "success";
                break;

            case 'toggle_question':
                $id = (int)($_POST['id'] ?? 0);
                db_execute("UPDATE fdb_questions SET actif = NOT actif WHERE id = ? AND edition_id = ?", [$id, $edition_id]);
                $message = "Statut modifié.";
                $message_type = "success";
                break;

            case 'reorder_questions':
                $ordre = json_decode($_POST['ordre'] ?? '[]', true);
                if (is_array($ordre)) {
                    foreach ($ordre as $pos => $id) {
                        db_execute("UPDATE fdb_questions SET ordre = ? WHERE id = ? AND edition_id = ?",
                            [$pos + 1, (int)$id, $edition_id]);
                    }
                }
                $message = "Ordre mis à jour.";
                $message_type = "success";
                break;

            // ========== CHOIX ==========
            case 'add_choix':
                $question_id = (int)($_POST['question_id'] ?? 0);
                $libelle = trim($_POST['libelle'] ?? '');

                if (!$question_id || !$libelle) {
                    throw new Exception("Données manquantes.");
                }

                $max_ordre = db_fetch_single("SELECT MAX(ordre) FROM fdb_choix WHERE question_id = ?", [$question_id]) ?: 0;

                db_execute("
                    INSERT INTO fdb_choix (question_id, libelle, ordre)
                    VALUES (?, ?, ?)
                ", [$question_id, $libelle, $max_ordre + 1]);

                $message = "Choix ajouté.";
                $message_type = "success";
                break;

            case 'update_choix':
                $id = (int)($_POST['id'] ?? 0);
                $libelle = trim($_POST['libelle'] ?? '');

                if (!$id || !$libelle) {
                    throw new Exception("Données manquantes.");
                }

                db_execute("UPDATE fdb_choix SET libelle = ? WHERE id = ?", [$libelle, $id]);

                $message = "Choix modifié.";
                $message_type = "success";
                break;

            case 'delete_choix':
                $id = (int)($_POST['id'] ?? 0);

                // Vérifier s'il y a des réponses
                $nb_reponses = db_fetch_single("SELECT COUNT(*) FROM fdb_formulaire_reponses WHERE choix_id = ?", [$id]);

                if ($nb_reponses > 0) {
                    throw new Exception("Impossible de supprimer : $nb_reponses réponse(s) enregistrée(s).");
                }

                db_execute("DELETE FROM fdb_choix WHERE id = ?", [$id]);
                $message = "Choix supprimé.";
                $message_type = "success";
                break;

            case 'reorder_choix':
                $question_id = (int)($_POST['question_id'] ?? 0);
                $ordre = json_decode($_POST['ordre'] ?? '[]', true);
                if (is_array($ordre) && $question_id) {
                    foreach ($ordre as $pos => $id) {
                        db_execute("UPDATE fdb_choix SET ordre = ? WHERE id = ? AND question_id = ?",
                            [$pos + 1, (int)$id, $question_id]);
                    }
                }
                $message = "Ordre mis à jour.";
                $message_type = "success";
                break;

            // ========== IMPORT BENEVOLES ==========
            case 'import_pc64':
                // Code d'import existant...
                include __DIR__ . '/_import_pc64.php';
                break;
        }
    } catch (Exception $e) {
        $message = $e->getMessage();
        $message_type = "error";
    }
}

// Récupérer les questions avec leurs choix
$questions = [];
if ($tables_ok) {
    $questions = db_fetch_all("
        SELECT * FROM fdb_questions
        WHERE edition_id = ?
        ORDER BY ordre
    ", [$edition_id]);

    foreach ($questions as &$q) {
        $q['choix'] = db_fetch_all("
            SELECT * FROM fdb_choix
            WHERE question_id = ?
            ORDER BY ordre
        ", [$q['id']]);
    }
    unset($q);
}

// Nombre de bénévoles PC64
$nb_pc64 = db_fetch_single("
    SELECT COUNT(*) FROM fdb_benevoles
    WHERE edition_id = ? AND departement_code = '64'
", [$edition_id]) ?: 0;

// Nombre de répondants
$nb_repondants = 0;
if ($tables_ok) {
    $nb_repondants = db_fetch_single("
        SELECT COUNT(DISTINCT benevole_id) FROM fdb_formulaire_reponses WHERE edition_id = ?
    ", [$edition_id]) ?: 0;
}

$tab = $_GET['tab'] ?? 'formulaire';

ob_start();
?>

<style>
.config-tabs {
    display: flex;
    gap: 4px;
    margin-bottom: 24px;
    background: var(--fdb-bg);
    padding: 4px;
    border-radius: 8px;
    width: fit-content;
}

.config-tab {
    padding: 10px 20px;
    border-radius: 6px;
    text-decoration: none;
    color: var(--fdb-text-muted);
    font-weight: 500;
    transition: all 0.2s;
}

.config-tab:hover {
    color: var(--fdb-text);
}

.config-tab.active {
    background: var(--fdb-primary);
    color: white;
}

.question-card {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 12px;
    margin-bottom: 16px;
    overflow: hidden;
}

.question-card.inactive {
    opacity: 0.5;
}

.question-header {
    padding: 16px 20px;
    background: var(--fdb-bg);
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: move;
}

.question-drag {
    color: var(--fdb-text-muted);
    cursor: move;
}

.question-type {
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.question-type.checkbox { background: #dbeafe; color: #1e40af; }
.question-type.radio { background: #fce7f3; color: #9d174d; }
.question-type.text { background: #d1fae5; color: #065f46; }

.question-title {
    flex: 1;
    font-weight: 600;
    font-size: 15px;
}

.question-required {
    color: var(--fdb-danger);
    font-weight: 600;
}

.question-actions {
    display: flex;
    gap: 8px;
}

.question-body {
    padding: 16px 20px;
}

.choix-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-bottom: 16px;
}

.choix-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    background: var(--fdb-bg);
    border-radius: 6px;
}

.choix-icon {
    color: var(--fdb-text-muted);
}

.choix-label {
    flex: 1;
}

.choix-actions {
    display: flex;
    gap: 4px;
}

.add-choix-form {
    display: flex;
    gap: 8px;
}

.add-choix-form input {
    flex: 1;
    padding: 8px 12px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    font-size: 14px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: var(--fdb-text-muted);
}

.empty-state i {
    font-size: 64px;
    margin-bottom: 16px;
    opacity: 0.5;
}

.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-box {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 12px;
    padding: 20px;
    text-align: center;
}

.stat-value {
    font-size: 32px;
    font-weight: 700;
    color: var(--fdb-primary);
}

.stat-label {
    font-size: 13px;
    color: var(--fdb-text-muted);
    margin-top: 4px;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 16px;
    margin-bottom: 16px;
}

.form-row.full {
    grid-template-columns: 1fr;
}

.type-selector {
    display: flex;
    gap: 8px;
}

.type-option {
    flex: 1;
    padding: 12px;
    border: 2px solid var(--fdb-border);
    border-radius: 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s;
}

.type-option:hover {
    border-color: var(--fdb-primary);
}

.type-option.selected {
    border-color: var(--fdb-primary);
    background: rgba(0, 64, 128, 0.1);
}

.type-option input {
    display: none;
}

.type-option i {
    font-size: 24px;
    display: block;
    margin-bottom: 8px;
    color: var(--fdb-primary);
}

.choix-inputs {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.choix-input-row {
    display: flex;
    gap: 8px;
}

.choix-input-row input {
    flex: 1;
    padding: 10px 12px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
}

.choix-input-row button {
    padding: 10px;
    background: none;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    cursor: pointer;
    color: var(--fdb-text-muted);
}

.choix-input-row button:hover {
    background: var(--fdb-danger);
    border-color: var(--fdb-danger);
    color: white;
}
</style>

<?php if ($message): ?>
<div class="fdb-alert fdb-alert-<?= $message_type ?>">
    <?= fdb_h($message) ?>
    <button type="button" class="fdb-alert-close" onclick="this.parentElement.remove()">
        <i class="bi bi-x"></i>
    </button>
</div>
<?php endif; ?>

<?php if (!$tables_ok): ?>
<div class="fdb-card">
    <div class="fdb-card-body">
        <div class="empty-state">
            <i class="bi bi-database-exclamation"></i>
            <h3>Installation requise</h3>
            <p style="margin: 16px 0;">Les tables du formulaire doivent être créées.</p>
            <a href="/fdb/sql/run_create_questions_choix.php" class="fdb-btn fdb-btn-primary">
                <i class="bi bi-play-circle"></i>
                Exécuter la migration
            </a>
        </div>
    </div>
</div>
<?php else: ?>

<!-- Onglets -->
<div class="config-tabs">
    <a href="?tab=formulaire" class="config-tab <?= $tab === 'formulaire' ? 'active' : '' ?>">
        <i class="bi bi-ui-checks"></i> Formulaire
    </a>
    <a href="?tab=import" class="config-tab <?= $tab === 'import' ? 'active' : '' ?>">
        <i class="bi bi-upload"></i> Import PC64
    </a>
</div>

<?php if ($tab === 'import'): ?>
<!-- ========== IMPORT PC64 ========== -->

<div class="stats-row">
    <div class="stat-box">
        <div class="stat-value"><?= $nb_pc64 ?></div>
        <div class="stat-label">Bénévoles PC64</div>
    </div>
    <div class="stat-box">
        <div class="stat-value"><?= $nb_repondants ?></div>
        <div class="stat-label">Ont répondu</div>
    </div>
    <div class="stat-box">
        <div class="stat-value"><?= $nb_pc64 > 0 ? round($nb_repondants / $nb_pc64 * 100) : 0 ?>%</div>
        <div class="stat-label">Taux de réponse</div>
    </div>
</div>

<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title"><i class="bi bi-file-earmark-excel"></i> Import depuis eProtec</h3>
    </div>
    <div class="fdb-card-body">
        <p style="color: var(--fdb-text-muted); margin-bottom: 20px;">
            Importez les bénévoles depuis un export eProtec (.xlsx). Ces bénévoles pourront ensuite remplir le formulaire.
        </p>

        <form method="post" enctype="multipart/form-data">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="import_pc64">

            <div style="margin-bottom: 16px;">
                <input type="file" name="xlsx_file" accept=".xlsx" required
                       style="width: 100%; padding: 16px; background: var(--fdb-bg); border: 2px dashed var(--fdb-border); border-radius: 8px;">
            </div>

            <button type="submit" class="fdb-btn fdb-btn-primary">
                <i class="bi bi-upload"></i> Importer
            </button>
        </form>

        <?php if ($nb_pc64 > 0): ?>
        <hr style="margin: 24px 0; border-color: var(--fdb-border);">

        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <strong>Réinitialiser</strong>
                <p style="color: var(--fdb-text-muted); font-size: 13px; margin: 4px 0 0;">
                    Supprimer les <?= $nb_pc64 ?> bénévoles PC64 importés.
                </p>
            </div>
            <form method="post" onsubmit="return confirm('Êtes-vous sûr ?');">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="delete_all_pc64">
                <button type="submit" class="fdb-btn fdb-btn-danger fdb-btn-sm">
                    <i class="bi bi-trash"></i> Tout supprimer
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<!-- ========== CONFIGURATION FORMULAIRE ========== -->

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
    <div>
        <span style="color: var(--fdb-text-muted);">
            <?= count($questions) ?> question<?= count($questions) > 1 ? 's' : '' ?> configurée<?= count($questions) > 1 ? 's' : '' ?>
        </span>
    </div>
    <div style="display: flex; gap: 8px;">
        <a href="formulaire.php" target="_blank" class="fdb-btn fdb-btn-outline fdb-btn-sm">
            <i class="bi bi-eye"></i> Aperçu
        </a>
        <button type="button" class="fdb-btn fdb-btn-primary fdb-btn-sm" onclick="showAddQuestionModal()">
            <i class="bi bi-plus-lg"></i> Ajouter une question
        </button>
    </div>
</div>

<?php if (empty($questions)): ?>
<div class="fdb-card">
    <div class="fdb-card-body">
        <div class="empty-state">
            <i class="bi bi-ui-checks"></i>
            <h3>Aucune question configurée</h3>
            <p style="margin: 16px 0;">Commencez par ajouter des questions au formulaire.</p>
            <button type="button" class="fdb-btn fdb-btn-primary" onclick="showAddQuestionModal()">
                <i class="bi bi-plus-lg"></i> Ajouter une question
            </button>
        </div>
    </div>
</div>
<?php else: ?>

<div id="questions-container">
<?php foreach ($questions as $q): ?>
<div class="question-card <?= $q['actif'] ? '' : 'inactive' ?>" data-id="<?= $q['id'] ?>">
    <div class="question-header">
        <span class="question-drag"><i class="bi bi-grip-vertical"></i></span>
        <span class="question-type <?= $q['type'] ?>">
            <?php
            $types = ['checkbox' => 'Cases à cocher', 'radio' => 'Choix unique', 'text' => 'Texte libre'];
            echo $types[$q['type']] ?? $q['type'];
            ?>
        </span>
        <span class="question-title"><?= fdb_h($q['titre']) ?></span>
        <?php if ($q['obligatoire']): ?>
        <span class="question-required">*</span>
        <?php endif; ?>
        <div class="question-actions">
            <form method="post" style="display: inline;">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="toggle_question">
                <input type="hidden" name="id" value="<?= $q['id'] ?>">
                <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-outline" title="<?= $q['actif'] ? 'Désactiver' : 'Activer' ?>">
                    <i class="bi bi-<?= $q['actif'] ? 'eye' : 'eye-slash' ?>"></i>
                </button>
            </form>
            <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline"
                    onclick="editQuestion(<?= htmlspecialchars(json_encode($q), ENT_QUOTES) ?>)">
                <i class="bi bi-pencil"></i>
            </button>
            <form method="post" style="display: inline;" onsubmit="return confirm('Supprimer cette question ?');">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="delete_question">
                <input type="hidden" name="id" value="<?= $q['id'] ?>">
                <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-danger">
                    <i class="bi bi-trash"></i>
                </button>
            </form>
        </div>
    </div>

    <?php if ($q['type'] !== 'text'): ?>
    <div class="question-body">
        <?php if (!empty($q['description'])): ?>
        <p style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 12px;">
            <?= fdb_h($q['description']) ?>
        </p>
        <?php endif; ?>

        <div class="choix-list">
            <?php foreach ($q['choix'] as $c): ?>
            <div class="choix-item" data-id="<?= $c['id'] ?>">
                <span class="choix-icon">
                    <i class="bi bi-<?= $q['type'] === 'radio' ? 'circle' : 'square' ?>"></i>
                </span>
                <span class="choix-label"><?= fdb_h($c['libelle']) ?></span>
                <div class="choix-actions">
                    <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline"
                            onclick="editChoix(<?= $c['id'] ?>, '<?= fdb_h(addslashes($c['libelle'])) ?>')">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <form method="post" style="display: inline;" onsubmit="return confirm('Supprimer ce choix ?');">
                        <?= CsrfProtection::getTokenField() ?>
                        <input type="hidden" name="action" value="delete_choix">
                        <input type="hidden" name="id" value="<?= $c['id'] ?>">
                        <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-outline" style="color: var(--fdb-danger);">
                            <i class="bi bi-x"></i>
                        </button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <form method="post" class="add-choix-form">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="add_choix">
            <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
            <input type="text" name="libelle" placeholder="Ajouter un choix..." required>
            <button type="submit" class="fdb-btn fdb-btn-primary fdb-btn-sm">
                <i class="bi bi-plus"></i>
            </button>
        </form>
    </div>
    <?php else: ?>
    <div class="question-body">
        <p style="color: var(--fdb-text-muted); font-size: 13px; font-style: italic;">
            <i class="bi bi-fonts"></i> Champ texte libre
        </p>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
</div>

<?php endif; ?>
<?php endif; ?>
<?php endif; ?>

<!-- Modal Ajout Question -->
<div id="addQuestionModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 600px; max-height: 90vh; overflow-y: auto; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;"><i class="bi bi-plus-lg"></i> Ajouter une question</h3>
            <button type="button" onclick="closeModal('addQuestionModal')" style="background: none; border: none; cursor: pointer; font-size: 20px; color: var(--fdb-text);">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post" id="addQuestionForm">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="add_question">
            <div style="padding: 20px;">

                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label">Question *</label>
                    <input type="text" name="titre" class="form-control" required
                           placeholder="Ex: Quels jours êtes-vous disponible ?">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label">Description (optionnel)</label>
                    <input type="text" name="description" class="form-control"
                           placeholder="Précisions ou aide pour répondre">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label">Type de réponse</label>
                    <div class="type-selector">
                        <label class="type-option selected">
                            <input type="radio" name="type" value="checkbox" checked onchange="updateTypeSelection(this); toggleChoixInputs(true)">
                            <i class="bi bi-ui-checks"></i>
                            Cases à cocher
                        </label>
                        <label class="type-option">
                            <input type="radio" name="type" value="radio" onchange="updateTypeSelection(this); toggleChoixInputs(true)">
                            <i class="bi bi-ui-radios"></i>
                            Choix unique
                        </label>
                        <label class="type-option">
                            <input type="radio" name="type" value="text" onchange="updateTypeSelection(this); toggleChoixInputs(false)">
                            <i class="bi bi-fonts"></i>
                            Texte libre
                        </label>
                    </div>
                </div>

                <div id="choixContainer" class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label">Choix possibles</label>
                    <div class="choix-inputs" id="choixInputs">
                        <div class="choix-input-row">
                            <input type="text" name="choix[]" placeholder="Choix 1">
                            <button type="button" onclick="removeChoixRow(this)"><i class="bi bi-x"></i></button>
                        </div>
                        <div class="choix-input-row">
                            <input type="text" name="choix[]" placeholder="Choix 2">
                            <button type="button" onclick="removeChoixRow(this)"><i class="bi bi-x"></i></button>
                        </div>
                    </div>
                    <button type="button" class="fdb-btn fdb-btn-outline fdb-btn-sm" style="margin-top: 8px;" onclick="addChoixRow()">
                        <i class="bi bi-plus"></i> Ajouter un choix
                    </button>
                </div>

                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" name="obligatoire" checked style="width: 18px; height: 18px;">
                        <span>Question obligatoire</span>
                    </label>
                </div>
            </div>

            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('addQuestionModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Question -->
<div id="editQuestionModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 500px; max-height: 90vh; overflow-y: auto; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;"><i class="bi bi-pencil"></i> Modifier la question</h3>
            <button type="button" onclick="closeModal('editQuestionModal')" style="background: none; border: none; cursor: pointer; font-size: 20px; color: var(--fdb-text);">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_question">
            <input type="hidden" name="id" id="editQId">
            <div style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Question *</label>
                    <input type="text" name="titre" id="editQTitre" class="form-control" required>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" id="editQDescription" class="form-control">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Type</label>
                    <select name="type" id="editQType" class="form-select">
                        <option value="checkbox">Cases à cocher (plusieurs réponses)</option>
                        <option value="radio">Choix unique</option>
                        <option value="text">Texte libre</option>
                    </select>
                </div>
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" name="obligatoire" id="editQObligatoire" style="width: 18px; height: 18px;">
                        <span>Question obligatoire</span>
                    </label>
                </div>
            </div>
            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('editQuestionModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Choix -->
<div id="editChoixModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 400px; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;">Modifier le choix</h3>
            <button type="button" onclick="closeModal('editChoixModal')" style="background: none; border: none; cursor: pointer; font-size: 20px; color: var(--fdb-text);">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_choix">
            <input type="hidden" name="id" id="editCId">
            <div style="padding: 20px;">
                <div class="form-group">
                    <label class="form-label">Libellé *</label>
                    <input type="text" name="libelle" id="editCLibelle" class="form-control" required>
                </div>
            </div>
            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('editChoixModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<script>
function showAddQuestionModal() {
    document.getElementById('addQuestionModal').style.display = 'flex';
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}

function updateTypeSelection(radio) {
    document.querySelectorAll('.type-option').forEach(el => el.classList.remove('selected'));
    radio.closest('.type-option').classList.add('selected');
}

function toggleChoixInputs(show) {
    document.getElementById('choixContainer').style.display = show ? 'block' : 'none';
}

function addChoixRow() {
    const container = document.getElementById('choixInputs');
    const count = container.children.length + 1;
    const row = document.createElement('div');
    row.className = 'choix-input-row';
    row.innerHTML = `
        <input type="text" name="choix[]" placeholder="Choix ${count}">
        <button type="button" onclick="removeChoixRow(this)"><i class="bi bi-x"></i></button>
    `;
    container.appendChild(row);
}

function removeChoixRow(btn) {
    const container = document.getElementById('choixInputs');
    if (container.children.length > 1) {
        btn.closest('.choix-input-row').remove();
    }
}

function editQuestion(q) {
    document.getElementById('editQId').value = q.id;
    document.getElementById('editQTitre').value = q.titre;
    document.getElementById('editQDescription').value = q.description || '';
    document.getElementById('editQType').value = q.type;
    document.getElementById('editQObligatoire').checked = q.obligatoire == 1;
    document.getElementById('editQuestionModal').style.display = 'flex';
}

function editChoix(id, libelle) {
    document.getElementById('editCId').value = id;
    document.getElementById('editCLibelle').value = libelle;
    document.getElementById('editChoixModal').style.display = 'flex';
}

// Fermer modals avec Escape
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('[id$="Modal"]').forEach(m => m.style.display = 'none');
    }
});
</script>

<?php
$page_content = ob_get_clean();
require FDB_ROOT . '/includes/layout.php';
?>
