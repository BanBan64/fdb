<?php
/**
 * FDB - Import des Bénévoles depuis Excel
 * Importe Nom, Prenom et Section (Antenne) depuis un fichier XLSX
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';

// Vérifier les permissions admin
fdb_require_permission('admin');

$page_title = "Importer des bénévoles";
$breadcrumb = [
    ['label' => 'Bénévoles', 'url' => 'index.php'],
    ['label' => 'Import']
];

$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

$message = '';
$message_type = '';
$preview_data = [];
$import_done = false;

// Si c'est un GET (arrivée fraîche sur la page), nettoyer les anciennes données de session
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    unset($_SESSION['fdb_import_data']);
}

// Mapping des sections vers les antennes
function mapSectionToAntenne($section) {
    $section = trim($section);
    $section_lower = mb_strtolower($section);

    if (strpos($section_lower, 'bearn') !== false || strpos($section_lower, 'béarn') !== false) {
        return 'Béarn';
    }
    if (strpos($section_lower, 'pays basque') !== false) {
        return 'Pays Basque';
    }
    if (strpos($section_lower, 'réserve') !== false || strpos($section_lower, 'reserve') !== false) {
        return 'Réserve';
    }

    // Retourner la section originale si pas de correspondance
    return $section;
}

// Fonction pour lire un fichier XLSX
function readXlsxFile($filepath) {
    $data = [];

    // Ouvrir le fichier XLSX (c'est un ZIP)
    $zip = new ZipArchive();
    if ($zip->open($filepath) !== true) {
        throw new Exception("Impossible d'ouvrir le fichier Excel");
    }

    // Lire les chaines partagees (sharedStrings.xml)
    $sharedStrings = [];
    $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedStringsXml) {
        $xml = simplexml_load_string($sharedStringsXml);
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $sharedStrings[] = (string)$si->t;
            } elseif (isset($si->r)) {
                // Texte avec formatage
                $text = '';
                foreach ($si->r as $r) {
                    $text .= (string)$r->t;
                }
                $sharedStrings[] = $text;
            }
        }
    }

    // Lire la feuille principale (sheet1.xml)
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    if (!$sheetXml) {
        $zip->close();
        throw new Exception("Impossible de lire la feuille Excel");
    }

    $xml = simplexml_load_string($sheetXml);
    $rows = [];

    foreach ($xml->sheetData->row as $row) {
        $rowData = [];
        foreach ($row->c as $cell) {
            $value = '';
            $cellType = (string)$cell['t'];

            if ($cellType === 's') {
                // Chaine partagee
                $index = (int)$cell->v;
                $value = $sharedStrings[$index] ?? '';
            } elseif (isset($cell->v)) {
                $value = (string)$cell->v;
            }

            // Récupérer la reference de cellule (A1, B1, etc.)
            $cellRef = (string)$cell['r'];
            preg_match('/([A-Z]+)/', $cellRef, $matches);
            $col = $matches[1] ?? 'A';

            $rowData[$col] = $value;
        }
        $rows[] = $rowData;
    }

    $zip->close();
    return $rows;
}

// Traitement de l'upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();

    if (isset($_POST['action']) && $_POST['action'] === 'preview') {
        // Etape 1: Previsualisation
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            $message = "Erreur lors du telechargement du fichier.";
            $message_type = "error";
        } else {
            $file = $_FILES['excel_file'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if ($ext !== 'xlsx') {
                $message = "Format non supporte. Utilisez un fichier .xlsx";
                $message_type = "error";
            } else {
                try {
                    $rows = readXlsxFile($file['tmp_name']);

                    if (empty($rows)) {
                        throw new Exception("Le fichier est vide");
                    }

                    // Premiere ligne = en-tetes
                    $headers = $rows[0];

                    // Trouver les colonnes Nom, Prenom, Section
                    $colNom = null;
                    $colPrenom = null;
                    $colSection = null;

                    foreach ($headers as $col => $header) {
                        $h = mb_strtolower(trim($header));
                        if ($h === 'nom') $colNom = $col;
                        if ($h === 'prénom' || $h === 'prenom') $colPrenom = $col;
                        if ($h === 'section') $colSection = $col;
                    }

                    if (!$colNom || !$colPrenom) {
                        throw new Exception("Colonnes 'Nom' et 'Prénom' requises");
                    }

                    // Extraire les donnees (sauter l'en-tete)
                    for ($i = 1; $i < count($rows); $i++) {
                        $row = $rows[$i];
                        $nom = trim($row[$colNom] ?? '');
                        $prenom = trim($row[$colPrenom] ?? '');
                        $section = trim($row[$colSection] ?? '');

                        if ($nom && $prenom) {
                            $antenne = mapSectionToAntenne($section);
                            $preview_data[] = [
                                'nom' => $nom,
                                'prenom' => $prenom,
                                'section_originale' => $section,
                                'antenne' => $antenne
                            ];
                        }
                    }

                    if (empty($preview_data)) {
                        throw new Exception("Aucune donnee valide trouvee");
                    }

                    // Sauvegarder en session pour l'import
                    $_SESSION['fdb_import_data'] = $preview_data;

                    $message = count($preview_data) . " bénévoles trouves. Verifiez les donnees ci-dessous.";
                    $message_type = "success";

                } catch (Exception $e) {
                    $message = "Erreur: " . $e->getMessage();
                    $message_type = "error";
                }
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'import') {
        // Etape 2: Import effectif
        $preview_data = $_SESSION['fdb_import_data'] ?? [];

        if (empty($preview_data)) {
            $message = "Aucune donnee a importer. Recommencez l'upload.";
            $message_type = "error";
        } else {
            try {
                $imported = 0;
                $skipped = 0;

                foreach ($preview_data as $b) {
                    // Vérifier si le bénévole existe déjà
                    $existing = db_fetch_one("
                        SELECT id FROM fdb_benevoles
                        WHERE edition_id = ? AND LOWER(nom) = LOWER(?) AND LOWER(prenom) = LOWER(?)
                    ", [$edition_id, $b['nom'], $b['prenom']]);

                    if ($existing) {
                        $skipped++;
                        continue;
                    }

                    // Inserer le bénévole
                    db_execute("
                        INSERT INTO fdb_benevoles (edition_id, nom, prenom, departement_code, antenne, actif)
                        VALUES (?, ?, ?, '64', ?, 1)
                    ", [$edition_id, $b['nom'], $b['prenom'], $b['antenne']]);

                    $imported++;
                }

                unset($_SESSION['fdb_import_data']);
                // Message de succès et redirection
                $success_msg = "$imported bénévole(s) importé(s)";
                if ($skipped > 0) {
                    $success_msg .= ", $skipped ignoré(s) (déjà existants)";
                }
                fdb_set_flash($success_msg, 'success');
                header('Location: index.php');
                exit;

            } catch (Exception $e) {
                $message = "Erreur lors de l'import: " . $e->getMessage();
                $message_type = "error";
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'cancel') {
        unset($_SESSION['fdb_import_data']);
        $preview_data = [];
    }
}

// Récupérer les donnees de previsualisation en session
if (empty($preview_data) && isset($_SESSION['fdb_import_data'])) {
    $preview_data = $_SESSION['fdb_import_data'];
}

ob_start();
?>

<?php if ($message): ?>
<div class="fdb-alert fdb-alert-<?= $message_type ?>">
    <?= fdb_h($message) ?>
    <button type="button" class="fdb-alert-close" onclick="this.parentElement.remove()">
        <i class="bi bi-x"></i>
    </button>
</div>
<?php endif; ?>

<div class="fdb-card mb-4">
    <div class="fdb-card-body" style="display: flex; justify-content: space-between; align-items: center;">
        <a href="index.php" class="fdb-btn fdb-btn-outline">
            <i class="bi bi-arrow-left"></i>
            Retour aux bénévoles
        </a>
    </div>
</div>

<?php if ($import_done): ?>
    <!-- Import terminé -->
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 40px;">
            <i class="bi bi-check-circle" style="font-size: 64px; color: var(--fdb-success);"></i>
            <h3 style="margin-top: 20px;">Import terminé !</h3>
            <p style="color: var(--fdb-text-muted); margin-top: 10px;"><?= fdb_h($message) ?></p>
            <div style="margin-top: 24px; display: flex; gap: 12px; justify-content: center;">
                <a href="index.php" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-people"></i>
                    Voir les bénévoles
                </a>
                <a href="import.php" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-upload"></i>
                    Nouvel import
                </a>
            </div>
        </div>
    </div>

<?php elseif (!empty($preview_data)): ?>
    <!-- Etape 2: Previsualisation et confirmation -->
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-eye"></i>
                Previsualisation (<?= count($preview_data) ?> bénévoles)
            </h3>
        </div>
        <div class="fdb-card-body" style="padding: 0; max-height: 400px; overflow-y: auto;">
            <table class="fdb-table">
                <thead style="position: sticky; top: 0; background: var(--fdb-card-bg);">
                    <tr>
                        <th>#</th>
                        <th>Nom</th>
                        <th>Prénom</th>
                        <th>Section (originale)</th>
                        <th>Antenne (convertie)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($preview_data as $i => $b): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= fdb_h($b['nom']) ?></td>
                        <td><?= fdb_h($b['prenom']) ?></td>
                        <td style="color: var(--fdb-text-muted);"><?= fdb_h($b['section_originale']) ?></td>
                        <td>
                            <span class="fdb-badge fdb-badge-<?= $b['antenne'] === 'Béarn' ? 'primary' : ($b['antenne'] === 'Pays Basque' ? 'success' : 'secondary') ?>">
                                <?= fdb_h($b['antenne']) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="display: flex; gap: 12px; margin-top: 20px; justify-content: flex-end;">
        <form method="post" style="display: inline;">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="fdb-btn fdb-btn-outline">
                <i class="bi bi-x"></i>
                Annuler
            </button>
        </form>
        <form method="post" style="display: inline;">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="import">
            <button type="submit" class="fdb-btn fdb-btn-primary">
                <i class="bi bi-check-lg"></i>
                Importer <?= count($preview_data) ?> bénévoles
            </button>
        </form>
    </div>

<?php else: ?>
    <!-- Etape 1: Upload du fichier -->
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-file-earmark-excel"></i>
                Importer depuis Excel
            </h3>
        </div>
        <div class="fdb-card-body">
            <div style="background: var(--fdb-bg); border-radius: 8px; padding: 16px; margin-bottom: 20px;">
                <h4 style="margin: 0 0 12px 0; font-size: 14px;">Format attendu :</h4>
                <p style="color: var(--fdb-text-muted); font-size: 13px; margin: 0;">
                    Le fichier Excel doit contenir les colonnes <strong>Nom</strong>, <strong>Prénom</strong> et <strong>Section</strong>.<br>
                    Les sections seront converties automatiquement en antennes :
                </p>
                <ul style="color: var(--fdb-text-muted); font-size: 13px; margin: 8px 0 0 20px; padding: 0;">
                    <li>"64 Bearn" → <span class="fdb-badge fdb-badge-primary">Béarn</span></li>
                    <li>"64 Pays Basque" → <span class="fdb-badge fdb-badge-success">Pays Basque</span></li>
                    <li>"64 Réserve dépt." → <span class="fdb-badge fdb-badge-secondary">Réserve</span></li>
                </ul>
            </div>

            <form method="post" enctype="multipart/form-data">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="preview">

                <div class="form-group">
                    <label class="form-label">Fichier Excel (.xlsx)</label>
                    <div id="dropzone" style="border: 2px dashed var(--fdb-border); border-radius: 8px; padding: 40px; text-align: center; cursor: pointer; transition: all 0.2s;">
                        <i class="bi bi-cloud-arrow-up" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
                        <p style="margin: 12px 0 0 0; color: var(--fdb-text-muted);">
                            Glissez-deposez un fichier Excel ici<br>
                            ou cliquez pour selectionner
                        </p>
                        <p id="fileName" style="margin-top: 12px; font-weight: 500; color: var(--fdb-primary-light); display: none;"></p>
                    </div>
                    <input type="file" name="excel_file" id="excelFile" accept=".xlsx" required style="display: none;">
                </div>

                <button type="submit" class="fdb-btn fdb-btn-primary" id="btnPreview" disabled style="margin-top: 16px;">
                    <i class="bi bi-eye"></i>
                    Previsualiser
                </button>
            </form>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const dropzone = document.getElementById('dropzone');
        const fileInput = document.getElementById('excelFile');
        const fileName = document.getElementById('fileName');
        const btnPreview = document.getElementById('btnPreview');

        dropzone.addEventListener('click', () => fileInput.click());

        dropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropzone.style.borderColor = 'var(--fdb-primary-light)';
            dropzone.style.background = 'rgba(0, 102, 204, 0.1)';
        });

        dropzone.addEventListener('dragleave', () => {
            dropzone.style.borderColor = 'var(--fdb-border)';
            dropzone.style.background = 'transparent';
        });

        dropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropzone.style.borderColor = 'var(--fdb-border)';
            dropzone.style.background = 'transparent';

            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                updateFileName();
            }
        });

        fileInput.addEventListener('change', updateFileName);

        function updateFileName() {
            if (fileInput.files.length) {
                fileName.textContent = fileInput.files[0].name;
                fileName.style.display = 'block';
                btnPreview.disabled = false;
                dropzone.style.borderColor = 'var(--fdb-success)';
            }
        }
    });
    </script>
<?php endif; ?>

<?php
$page_content = ob_get_clean();
require FDB_ROOT . '/includes/layout.php';
?>

