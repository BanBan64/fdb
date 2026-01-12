<?php
/**
 * FDB - Configuration des Créneaux et Categories de Disponibilités
 * Permet de gerer les categories et creneaux
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';

// Vérifier les permissions admin
fdb_require_permission('admin');

$page_title = "Configurer les disponibilités";
$breadcrumb = [
    ['label' => 'Disponibilités', 'url' => 'admin.php'],
    ['label' => 'Configuration']
];

$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

$message = '';
$message_type = '';

// Onglet actif
$tab = $_GET['tab'] ?? 'creneaux';

// Vérifier si la table categories existe
$table_exists = true;
try {
    db_fetch_one("SELECT 1 FROM fdb_disponibilites_categories LIMIT 1");
} catch (Exception $e) {
    $table_exists = false;
}

// Récupérer les categories depuis la base de donnees
function getCategories($edition_id) {
    global $table_exists;

    if (!$table_exists) {
        // Fallback sur les categories par defaut
        return [
            ['id' => 0, 'code' => 'dps_nuit', 'nom' => 'DPS NUIT', 'icone' => 'bi-moon-stars', 'couleur' => '#6f42c1', 'ordre' => 1],
            ['id' => 0, 'code' => 'dps_jour', 'nom' => 'DPS JOURNEE', 'icone' => 'bi-sun', 'couleur' => '#fd7e14', 'ordre' => 2],
            ['id' => 0, 'code' => 'logistique', 'nom' => 'LOGISTIQUE', 'icone' => 'bi-truck', 'couleur' => '#20c997', 'ordre' => 3],
            ['id' => 0, 'code' => 'universite', 'nom' => 'DPS UNIVERSITE', 'icone' => 'bi-mortarboard', 'couleur' => '#0dcaf0', 'ordre' => 4],
            ['id' => 0, 'code' => 'vaches', 'nom' => 'COURSES DE VACHES', 'icone' => 'bi-emoji-smile', 'couleur' => '#dc3545', 'ordre' => 5],
            ['id' => 0, 'code' => 'evenement', 'nom' => 'EVENEMENTS SPECIFIQUES', 'icone' => 'bi-star', 'couleur' => '#ffc107', 'ordre' => 6]
        ];
    }

    return db_fetch_all("
        SELECT * FROM fdb_disponibilites_categories
        WHERE edition_id = ?
        ORDER BY ordre, nom
    ", [$edition_id]);
}

$categories = getCategories($edition_id);
$categories_labels = [];
foreach ($categories as $cat) {
    $categories_labels[$cat['code']] = $cat['nom'];
}

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {
            // ==================== CATEGORIES ====================
            case 'add_category':
                if (!$table_exists) {
                    throw new Exception("Executez d'abord la migration: /fdb/sql/create_disponibilités_categories.php");
                }

                $code = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', trim($_POST['code'] ?? '')));
                $nom = trim($_POST['nom'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $icone = trim($_POST['icone'] ?? 'bi-calendar-check');
                $couleur = trim($_POST['couleur'] ?? '#004080');

                if (!$code || !$nom) {
                    throw new Exception("Code et nom sont obligatoires.");
                }

                // Vérifier unicite
                $existing = db_fetch_one("
                    SELECT id FROM fdb_disponibilites_categories
                    WHERE edition_id = ? AND code = ?
                ", [$edition_id, $code]);

                if ($existing) {
                    throw new Exception("Le code '$code' existe déjà.");
                }

                $max_ordre = db_fetch_single("
                    SELECT MAX(ordre) FROM fdb_disponibilites_categories WHERE edition_id = ?
                ", [$edition_id]) ?: 0;

                db_execute("
                    INSERT INTO fdb_disponibilites_categories
                    (edition_id, code, nom, description, icone, couleur, ordre)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ", [$edition_id, $code, $nom, $description, $icone, $couleur, $max_ordre + 1]);

                $message = "Catégorie ajoutee avec succes.";
                $message_type = "success";
                $tab = 'categories';
                break;

            case 'update_category':
                if (!$table_exists) {
                    throw new Exception("Table categories non disponible.");
                }

                $id = (int)($_POST['id'] ?? 0);
                $nom = trim($_POST['nom'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $icone = trim($_POST['icone'] ?? 'bi-calendar-check');
                $couleur = trim($_POST['couleur'] ?? '#004080');

                if (!$id || !$nom) {
                    throw new Exception("ID et nom sont obligatoires.");
                }

                db_execute("
                    UPDATE fdb_disponibilites_categories
                    SET nom = ?, description = ?, icone = ?, couleur = ?
                    WHERE id = ? AND edition_id = ?
                ", [$nom, $description, $icone, $couleur, $id, $edition_id]);

                $message = "Catégorie modifiee avec succes.";
                $message_type = "success";
                $tab = 'categories';
                break;

            case 'delete_category':
                if (!$table_exists) {
                    throw new Exception("Table categories non disponible.");
                }

                $id = (int)($_POST['id'] ?? 0);
                $cat = db_fetch_one("SELECT code FROM fdb_disponibilites_categories WHERE id = ?", [$id]);

                if (!$cat) {
                    throw new Exception("Catégorie introuvable.");
                }

                // Vérifier si des creneaux utilisent cette categorie
                $creneaux_count = db_fetch_single("
                    SELECT COUNT(*) FROM fdb_disponibilites_config
                    WHERE edition_id = ? AND categorie = ?
                ", [$edition_id, $cat['code']]);

                if ($creneaux_count > 0) {
                    throw new Exception("Impossible de supprimer: {$creneaux_count} creneau(x) utilise(nt) cette categorie.");
                }

                db_execute("DELETE FROM fdb_disponibilites_categories WHERE id = ? AND edition_id = ?",
                    [$id, $edition_id]);

                $message = "Catégorie supprimee.";
                $message_type = "success";
                $tab = 'categories';
                break;

            case 'reorder_categories':
                if (!$table_exists) break;

                $items = $_POST['items'] ?? [];
                foreach ($items as $ordre => $id) {
                    db_execute("
                        UPDATE fdb_disponibilites_categories
                        SET ordre = ?
                        WHERE id = ? AND edition_id = ?
                    ", [(int)$ordre + 1, (int)$id, $edition_id]);
                }
                $message = "Ordre des categories mis a jour.";
                $message_type = "success";
                $tab = 'categories';
                break;

            // ==================== CRENEAUX ====================
            case 'add':
                $categorie = trim($_POST['categorie'] ?? '');
                $code = strtoupper(trim($_POST['code'] ?? ''));
                $nom = trim($_POST['nom'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $type_reponse = $_POST['type_reponse'] ?? 'checkbox';

                if (!$categorie || !$code || !$nom) {
                    throw new Exception("Catégorie, code et nom sont obligatoires.");
                }

                $existing = db_fetch_one("
                    SELECT id FROM fdb_disponibilites_config
                    WHERE edition_id = ? AND code = ?
                ", [$edition_id, $code]);

                if ($existing) {
                    throw new Exception("Le code '$code' existe déjà pour cette édition.");
                }

                $max_ordre = db_fetch_single("
                    SELECT MAX(ordre) FROM fdb_disponibilites_config
                    WHERE edition_id = ? AND categorie = ?
                ", [$edition_id, $categorie]) ?: 0;

                db_execute("
                    INSERT INTO fdb_disponibilites_config
                    (edition_id, categorie, code, nom, description, type_reponse, ordre, actif)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ", [$edition_id, $categorie, $code, $nom, $description, $type_reponse, $max_ordre + 1]);

                $message = "Créneau ajoute avec succes.";
                $message_type = "success";
                break;

            case 'update':
                $id = (int)($_POST['id'] ?? 0);
                $categorie = trim($_POST['categorie'] ?? '');
                $nom = trim($_POST['nom'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $type_reponse = $_POST['type_reponse'] ?? 'checkbox';

                if (!$id || !$nom || !$categorie) {
                    throw new Exception("ID, categorie et nom sont obligatoires.");
                }

                db_execute("
                    UPDATE fdb_disponibilites_config
                    SET categorie = ?, nom = ?, description = ?, type_reponse = ?
                    WHERE id = ? AND edition_id = ?
                ", [$categorie, $nom, $description, $type_reponse, $id, $edition_id]);

                $message = "Créneau modifié avec succès.";
                $message_type = "success";
                break;

            case 'delete':
                $id = (int)($_POST['id'] ?? 0);

                if (!$id) {
                    throw new Exception("ID manquant.");
                }

                db_execute("DELETE FROM fdb_disponibilites WHERE config_id = ?", [$id]);
                db_execute("DELETE FROM fdb_disponibilites_config WHERE id = ? AND edition_id = ?",
                    [$id, $edition_id]);

                $message = "Créneau supprimé avec succès.";
                $message_type = "success";
                break;

            case 'toggle':
                $id = (int)($_POST['id'] ?? 0);

                if (!$id) {
                    throw new Exception("ID manquant.");
                }

                db_execute("
                    UPDATE fdb_disponibilites_config
                    SET actif = NOT actif
                    WHERE id = ? AND edition_id = ?
                ", [$id, $edition_id]);

                $message = "Statut modifie.";
                $message_type = "success";
                break;

            case 'duplicate_from':
                $source_edition_id = (int)($_POST['source_edition_id'] ?? 0);

                if (!$source_edition_id) {
                    throw new Exception("Édition source manquante.");
                }

                $existing = db_fetch_single("
                    SELECT COUNT(*) FROM fdb_disponibilites_config WHERE edition_id = ?
                ", [$edition_id]);

                if ($existing > 0) {
                    throw new Exception("Des creneaux existent deja. Supprimez-les d'abord.");
                }

                // Copier les categories si la table existe
                if ($table_exists) {
                    $source_cats = db_fetch_all("
                        SELECT code, nom, description, icone, couleur, ordre
                        FROM fdb_disponibilites_categories WHERE edition_id = ?
                    ", [$source_edition_id]);

                    foreach ($source_cats as $c) {
                        db_execute("
                            INSERT INTO fdb_disponibilites_categories
                            (edition_id, code, nom, description, icone, couleur, ordre)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ", [$edition_id, $c['code'], $c['nom'], $c['description'], $c['icone'], $c['couleur'], $c['ordre']]);
                    }
                }

                // Copier les creneaux
                $source_creneaux = db_fetch_all("
                    SELECT categorie, code, nom, description, type_reponse, ordre, actif
                    FROM fdb_disponibilites_config WHERE edition_id = ?
                ", [$source_edition_id]);

                foreach ($source_creneaux as $c) {
                    db_execute("
                        INSERT INTO fdb_disponibilites_config
                        (edition_id, categorie, code, nom, description, type_reponse, ordre, actif)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ", [$edition_id, $c['categorie'], $c['code'], $c['nom'], $c['description'],
                        $c['type_reponse'], $c['ordre'], $c['actif']]);
                }

                $message = count($source_creneaux) . " creneaux dupliques avec succes.";
                $message_type = "success";
                break;

            // ==================== IMPORT PC64 ====================
            case 'import_pc64':
                // Fonction pour lire un fichier XLSX (Excel)
                $readXlsxFile = function($filepath) {
                    $zip = new ZipArchive();
                    if ($zip->open($filepath) !== true) {
                        throw new Exception("Impossible d'ouvrir le fichier Excel");
                    }

                    // Lire les chaînes partagées
                    $sharedStrings = [];
                    $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
                    if ($sharedStringsXml) {
                        $xml = simplexml_load_string($sharedStringsXml);
                        foreach ($xml->si as $si) {
                            if (isset($si->t)) {
                                $sharedStrings[] = (string)$si->t;
                            } elseif (isset($si->r)) {
                                $text = '';
                                foreach ($si->r as $r) {
                                    $text .= (string)$r->t;
                                }
                                $sharedStrings[] = $text;
                            }
                        }
                    }

                    // Lire la feuille principale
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
                                $index = (int)$cell->v;
                                $value = $sharedStrings[$index] ?? '';
                            } elseif (isset($cell->v)) {
                                $value = (string)$cell->v;
                            }

                            $cellRef = (string)$cell['r'];
                            preg_match('/([A-Z]+)/', $cellRef, $matches);
                            $col = $matches[1] ?? 'A';
                            $rowData[$col] = $value;
                        }
                        $rows[] = $rowData;
                    }

                    $zip->close();
                    return $rows;
                };

                // Fonction de mapping Section → Antenne
                $mapSectionToAntenne = function($section) {
                    $section = trim($section);
                    if (empty($section)) return null;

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

                    return $section; // Garde l'original si pas de correspondance
                };

                if (!isset($_FILES['xlsx_file']) || $_FILES['xlsx_file']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception("Erreur lors de l'upload du fichier.");
                }

                $file = $_FILES['xlsx_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if ($ext !== 'xlsx') {
                    throw new Exception("Format non supporté. Utilisez un fichier .xlsx (Excel)");
                }

                // Lire le fichier Excel
                $rows = $readXlsxFile($file['tmp_name']);

                if (empty($rows)) {
                    throw new Exception("Le fichier Excel est vide.");
                }

                // Première ligne = en-têtes (colonnes A, B, C...)
                $headerRow = $rows[0];

                // Normaliser les en-têtes et créer un mapping colonne → nom normalisé
                $normalizeHeader = function($h) {
                    $h = trim($h);
                    $h = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $h);
                    $h = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $h));
                    $h = preg_replace('/_+/', '_', trim($h, '_'));
                    return $h;
                };

                $colMapping = []; // A => 'nom', B => 'prenom', etc.
                foreach ($headerRow as $col => $headerValue) {
                    $colMapping[$col] = $normalizeHeader($headerValue);
                }

                $imported = 0;
                $updated = 0;
                $errors_list = [];

                // Parcourir les lignes de données (à partir de la 2ème)
                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    if (empty($row)) continue;

                    // Construire $data avec les noms de colonnes normalisés
                    $data = [];
                    foreach ($row as $col => $value) {
                        if (isset($colMapping[$col])) {
                            $data[$colMapping[$col]] = $value;
                        }
                    }

                    if (empty($data)) continue;

                    $nom = strtoupper(trim($data['nom'] ?? ''));
                    $prenom = ucfirst(strtolower(trim($data['prenom'] ?? '')));

                    if (!$nom || !$prenom) continue;

                    $email = trim($data['email'] ?? $data['mail'] ?? $data['e_mail'] ?? $data['adresse_mail'] ?? $data['adresse_de_messagerie'] ?? $data['courriel'] ?? '');
                    $telephone = trim($data['telephone'] ?? $data['telephone_mobile'] ?? $data['tel'] ?? $data['portable'] ?? $data['mobile'] ?? $data['numero'] ?? '');
                    $date_naissance = trim($data['date_naissance'] ?? $data['date_de_naissance'] ?? $data['naissance'] ?? $data['ddn'] ?? $data['ne_le'] ?? '');
                    $section = trim($data['section'] ?? $data['antenne'] ?? $data['unite'] ?? '');

                    // Convertir date si format FR (DD/MM/YYYY ou DD-MM-YYYY)
                    if ($date_naissance && preg_match('#^(\d{2})[/\-](\d{2})[/\-](\d{4})$#', $date_naissance, $m)) {
                        $date_naissance = "{$m[3]}-{$m[2]}-{$m[1]}";
                    }

                    // Mapper Section → Antenne
                    $antenne = $mapSectionToAntenne($section);

                    // Vérifier si existe déjà
                    $existing = db_fetch_one("
                        SELECT id FROM fdb_benevoles
                        WHERE edition_id = ? AND nom = ? AND prenom = ?
                    ", [$edition_id, $nom, $prenom]);

                    if ($existing) {
                        // Mise à jour
                        db_execute("
                            UPDATE fdb_benevoles SET
                                email = COALESCE(NULLIF(?, ''), email),
                                telephone = COALESCE(NULLIF(?, ''), telephone),
                                date_naissance = COALESCE(NULLIF(?, ''), date_naissance),
                                antenne = COALESCE(NULLIF(?, ''), antenne),
                                departement_code = '64'
                            WHERE id = ?
                        ", [$email, $telephone, $date_naissance ?: null, $antenne, $existing['id']]);
                        $updated++;
                    } else {
                        // Insertion
                        db_execute("
                            INSERT INTO fdb_benevoles
                            (edition_id, nom, prenom, email, telephone, date_naissance, departement_code, antenne, actif)
                            VALUES (?, ?, ?, ?, ?, ?, '64', ?, 1)
                        ", [$edition_id, $nom, $prenom, $email ?: null, $telephone ?: null, $date_naissance ?: null, $antenne]);
                        $imported++;
                    }
                }

                $message = "Import terminé : $imported nouveaux, $updated mis à jour.";
                $message_type = "success";
                $tab = 'import';
                break;

            case 'delete_all_pc64':
                $count = db_fetch_single("
                    SELECT COUNT(*) FROM fdb_benevoles
                    WHERE edition_id = ? AND departement_code = '64'
                ", [$edition_id]);

                db_execute("
                    DELETE FROM fdb_benevoles
                    WHERE edition_id = ? AND departement_code = '64'
                ", [$edition_id]);

                $message = "$count bénévoles PC64 supprimés.";
                $message_type = "success";
                $tab = 'import';
                break;
        }

        // Rafraichir les categories apres modification
        $categories = getCategories($edition_id);
        $categories_labels = [];
        foreach ($categories as $cat) {
            $categories_labels[$cat['code']] = $cat['nom'];
        }

    } catch (Exception $e) {
        $message = $e->getMessage();
        $message_type = "error";
    }
}

// Récupérer tous les creneaux par categorie
$creneaux = db_fetch_all("
    SELECT * FROM fdb_disponibilites_config
    WHERE edition_id = ?
    ORDER BY categorie, ordre
", [$edition_id]);

$creneaux_par_categorie = [];
foreach ($creneaux as $c) {
    $creneaux_par_categorie[$c['categorie']][] = $c;
}

// Editions avec creneaux pour duplication
$editions_avec_creneaux = db_fetch_all("
    SELECT DISTINCT e.id, e.annee, COUNT(c.id) as nb_creneaux
    FROM fdb_editions e
    JOIN fdb_disponibilites_config c ON e.id = c.edition_id
    WHERE e.id != ?
    GROUP BY e.id
    ORDER BY e.annee DESC
", [$edition_id]);

// Liste d'icones disponibles
$icones_disponibles = [
    'bi-moon-stars' => 'Lune',
    'bi-sun' => 'Soleil',
    'bi-truck' => 'Camion',
    'bi-mortarboard' => 'Diplome',
    'bi-emoji-smile' => 'Sourire',
    'bi-star' => 'Etoile',
    'bi-calendar-check' => 'Calendrier',
    'bi-clock' => 'Horloge',
    'bi-people' => 'Personnes',
    'bi-heart' => 'Coeur',
    'bi-flag' => 'Drapeau',
    'bi-music-note' => 'Musique',
    'bi-megaphone' => 'Megaphone',
    'bi-shield' => 'Bouclier',
    'bi-lightning' => 'Eclair'
];

ob_start();
?>

<?php if (!$table_exists): ?>
<div class="fdb-alert fdb-alert-warning">
    <i class="bi bi-exclamation-triangle"></i>
    La table des categories n'existe pas encore.
    <a href="/fdb/sql/create_disponibilités_categories.php" style="color: inherit; text-decoration: underline; margin-left: 8px;">
        Executer la migration
    </a>
</div>
<?php endif; ?>

<?php if ($message): ?>
<div class="fdb-alert fdb-alert-<?= $message_type ?>">
    <?= fdb_h($message) ?>
    <button type="button" class="fdb-alert-close" onclick="this.parentElement.remove()">
        <i class="bi bi-x"></i>
    </button>
</div>
<?php endif; ?>

<!-- Navigation par onglets -->
<div class="fdb-card mb-4">
    <div class="fdb-card-body" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; gap: 4px;">
            <a href="?tab=creneaux" class="fdb-btn <?= $tab === 'creneaux' ? 'fdb-btn-primary' : 'fdb-btn-outline' ?>">
                <i class="bi bi-list-check"></i>
                Créneaux
            </a>
            <a href="?tab=categories" class="fdb-btn <?= $tab === 'categories' ? 'fdb-btn-primary' : 'fdb-btn-outline' ?>">
                <i class="bi bi-folder"></i>
                Categories
            </a>
            <a href="?tab=import" class="fdb-btn <?= $tab === 'import' ? 'fdb-btn-primary' : 'fdb-btn-outline' ?>">
                <i class="bi bi-upload"></i>
                Import PC64
            </a>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="admin.php" class="fdb-btn fdb-btn-outline fdb-btn-sm">
                <i class="bi bi-arrow-left"></i>
                Retour
            </a>
            <?php if ($tab === 'categories' && $table_exists): ?>
            <button type="button" class="fdb-btn fdb-btn-primary fdb-btn-sm" onclick="showAddCategoryModal()">
                <i class="bi bi-plus-lg"></i>
                Ajouter une categorie
            </button>
            <?php elseif ($tab === 'creneaux'): ?>
            <?php if (!empty($editions_avec_creneaux) && empty($creneaux)): ?>
            <button type="button" class="fdb-btn fdb-btn-outline fdb-btn-sm" onclick="showDuplicateModal()">
                <i class="bi bi-copy"></i>
                Dupliquer
            </button>
            <?php endif; ?>
            <button type="button" class="fdb-btn fdb-btn-primary fdb-btn-sm" onclick="showAddModal()">
                <i class="bi bi-plus-lg"></i>
                Ajouter un creneau
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($tab === 'categories'): ?>
<!-- ==================== ONGLET CATEGORIES ==================== -->

<?php if (!$table_exists): ?>
    <div class="fdb-card">
        <div class="fdb-card-body">
            <div class="fdb-empty-state">
                <i class="bi bi-database-exclamation"></i>
                <p>La table des categories doit etre creee.</p>
                <a href="/fdb/sql/create_disponibilités_categories.php" class="fdb-btn fdb-btn-primary" style="margin-top: 16px;">
                    Executer la migration
                </a>
            </div>
        </div>
    </div>
<?php elseif (empty($categories)): ?>
    <div class="fdb-card">
        <div class="fdb-card-body">
            <div class="fdb-empty-state">
                <i class="bi bi-folder-plus"></i>
                <p>Aucune categorie configuree.</p>
                <button type="button" class="fdb-btn fdb-btn-primary" style="margin-top: 16px;" onclick="showAddCategoryModal()">
                    <i class="bi bi-plus-lg"></i>
                    Ajouter une categorie
                </button>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-folder"></i>
                Categories (<?= count($categories) ?>)
            </h3>
        </div>
        <div class="fdb-card-body" style="padding: 0;">
            <table class="fdb-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">Ordre</th>
                        <th style="width: 50px;">Icone</th>
                        <th style="width: 120px;">Code</th>
                        <th>Nom</th>
                        <th>Description</th>
                        <th style="width: 100px;">Créneaux</th>
                        <th style="width: 120px;">Actions</th>
                    </tr>
                </thead>
                <tbody id="categoriesTable">
                    <?php foreach ($categories as $cat): ?>
                    <?php
                        $nb_creneaux = isset($creneaux_par_categorie[$cat['code']]) ? count($creneaux_par_categorie[$cat['code']]) : 0;
                    ?>
                    <tr data-id="<?= $cat['id'] ?>">
                        <td>
                            <span style="cursor: move; color: var(--fdb-text-muted);">
                                <i class="bi bi-grip-vertical"></i>
                            </span>
                            <?= $cat['ordre'] ?>
                        </td>
                        <td>
                            <i class="bi <?= fdb_h($cat['icone']) ?>" style="font-size: 20px; color: <?= fdb_h($cat['couleur']) ?>;"></i>
                        </td>
                        <td><code><?= fdb_h($cat['code']) ?></code></td>
                        <td style="font-weight: 500;"><?= fdb_h($cat['nom']) ?></td>
                        <td style="color: var(--fdb-text-muted); font-size: 13px;">
                            <?= fdb_h($cat['description'] ?: '-') ?>
                        </td>
                        <td>
                            <span class="fdb-badge fdb-badge-secondary"><?= $nb_creneaux ?></span>
                        </td>
                        <td>
                            <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline"
                                    onclick="showEditCategoryModal(<?= htmlspecialchars(json_encode($cat), ENT_QUOTES) ?>)">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <?php if ($nb_creneaux == 0): ?>
                            <form method="post" style="display: inline;"
                                  onsubmit="return confirm('Supprimer cette categorie ?');">
                                <?= CsrfProtection::getTokenField() ?>
                                <input type="hidden" name="action" value="delete_category">
                                <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                                <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-danger" style="padding: 4px 8px;">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php elseif ($tab === 'import'): ?>
<!-- ==================== ONGLET IMPORT PC64 ==================== -->
<?php
    // Compter les bénévoles PC64 actuels
    $nb_pc64 = db_fetch_single("
        SELECT COUNT(*) FROM fdb_benevoles
        WHERE edition_id = ? AND departement_code = '64'
    ", [$edition_id]);
?>

<div class="fdb-card mb-4">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-people"></i>
            Bénévoles PC64 importés
        </h3>
        <span class="fdb-badge fdb-badge-primary" style="font-size: 16px;"><?= $nb_pc64 ?></span>
    </div>
    <div class="fdb-card-body">
        <p style="color: var(--fdb-text-muted); margin-bottom: 16px;">
            Importer les bénévoles de la Protection Civile 64 depuis l'export eProtec (.xlsx).
            Ces bénévoles pourront ensuite remplir le formulaire de disponibilités.
        </p>

        <!-- Formulaire d'import -->
        <form method="post" enctype="multipart/form-data" style="margin-bottom: 24px;">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="import_pc64">

            <div class="form-group" style="margin-bottom: 16px;">
                <label class="form-label">Fichier Excel (.xlsx) *</label>
                <input type="file" name="xlsx_file" class="form-control" accept=".xlsx" required
                       style="padding: 12px; background: var(--fdb-bg); border: 2px dashed var(--fdb-border);">
                <small style="color: var(--fdb-text-muted); display: block; margin-top: 8px;">
                    <strong>Export eProtec direct</strong> - Pas de conversion nécessaire<br>
                    Colonnes utilisées : Nom, Prénom, Téléphone mobile, Adresse de messagerie, Section, Date naissance
                </small>
            </div>

            <button type="submit" class="fdb-btn fdb-btn-primary">
                <i class="bi bi-file-earmark-excel"></i>
                Importer le fichier Excel
            </button>
        </form>

        <?php if ($nb_pc64 > 0): ?>
        <hr style="border-color: var(--fdb-border); margin: 24px 0;">

        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <strong style="color: var(--fdb-text);">Supprimer tous les bénévoles PC64</strong>
                <p style="color: var(--fdb-text-muted); font-size: 13px; margin: 4px 0 0;">
                    Cette action supprimera les <?= $nb_pc64 ?> bénévoles PC64 de l'édition courante.
                </p>
            </div>
            <form method="post" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer tous les bénévoles PC64 (<?= $nb_pc64 ?>) ?');">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="delete_all_pc64">
                <button type="submit" class="fdb-btn fdb-btn-danger">
                    <i class="bi bi-trash"></i>
                    Tout supprimer
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-file-earmark-excel"></i>
            Format du fichier Excel
        </h3>
    </div>
    <div class="fdb-card-body">
        <p style="color: var(--fdb-text-muted); margin-bottom: 16px;">
            Import direct depuis l'export eProtec (.xlsx). Colonnes reconnues :
        </p>
        <table class="fdb-table" style="margin-bottom: 16px;">
            <thead>
                <tr>
                    <th>Colonne</th>
                    <th>Obligatoire</th>
                    <th>Variantes acceptées</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>Nom</code></td>
                    <td><span class="fdb-badge fdb-badge-success">Oui</span></td>
                    <td>nom</td>
                </tr>
                <tr>
                    <td><code>Prénom</code></td>
                    <td><span class="fdb-badge fdb-badge-success">Oui</span></td>
                    <td>prenom</td>
                </tr>
                <tr>
                    <td><code>Adresse de messagerie</code></td>
                    <td><span class="fdb-badge fdb-badge-secondary">Non</span></td>
                    <td>email, mail, adresse_mail</td>
                </tr>
                <tr>
                    <td><code>Téléphone mobile</code></td>
                    <td><span class="fdb-badge fdb-badge-secondary">Non</span></td>
                    <td>telephone, tel, portable, mobile</td>
                </tr>
                <tr>
                    <td><code>Date naissance</code></td>
                    <td><span class="fdb-badge fdb-badge-secondary">Non</span></td>
                    <td>date_naissance, naissance (formats: JJ/MM/AAAA, JJ-MM-AAAA)</td>
                </tr>
                <tr>
                    <td><code>Section</code></td>
                    <td><span class="fdb-badge fdb-badge-secondary">Non</span></td>
                    <td>antenne, unite → converti en Béarn/Pays Basque/Réserve</td>
                </tr>
            </tbody>
        </table>

        <div style="background: var(--fdb-bg); border-radius: 8px; padding: 16px;">
            <strong style="color: var(--fdb-primary);"><i class="bi bi-lightbulb"></i> Astuce :</strong>
            <p style="margin: 8px 0 0; color: var(--fdb-text-muted);">
                Dans eProtec, exportez la liste du personnel au format Excel (.xlsx).<br>
                L'import reconnaît automatiquement les colonnes même si le fichier en contient d'autres.
            </p>
        </div>

        <div style="background: var(--fdb-bg); border-radius: 8px; padding: 16px; margin-top: 16px;">
            <strong style="color: var(--fdb-primary);">Conversion automatique des sections :</strong>
            <ul style="margin: 8px 0 0 20px; color: var(--fdb-text-muted);">
                <li><code>*bearn*</code> ou <code>*béarn*</code> → <strong>Béarn</strong></li>
                <li><code>*pays basque*</code> → <strong>Pays Basque</strong></li>
                <li><code>*réserve*</code> ou <code>*reserve*</code> → <strong>Réserve</strong></li>
            </ul>
        </div>
    </div>
</div>

<?php else: ?>
<!-- ==================== ONGLET CRENEAUX ==================== -->

<?php if (empty($creneaux)): ?>
    <div class="fdb-card">
        <div class="fdb-card-body">
            <div class="fdb-empty-state">
                <i class="bi bi-calendar-plus"></i>
                <p>Aucun creneau configure pour cette édition.</p>
                <p style="font-size: 13px; color: var(--fdb-text-muted); margin-top: 8px;">
                    Ajoutez des creneaux pour permettre aux bénévoles de remplir leurs disponibilités.
                </p>
            </div>
        </div>
    </div>
<?php else: ?>

    <?php foreach ($categories as $cat): ?>
    <?php if (isset($creneaux_par_categorie[$cat['code']])): ?>
    <div class="fdb-card mb-4">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi <?= fdb_h($cat['icone'] ?? 'bi-calendar-check') ?>" style="color: <?= fdb_h($cat['couleur'] ?? '#004080') ?>;"></i>
                <?= fdb_h($cat['nom']) ?>
            </h3>
            <span class="fdb-badge fdb-badge-secondary"><?= count($creneaux_par_categorie[$cat['code']]) ?> creneaux</span>
        </div>
        <div class="fdb-card-body" style="padding: 0;">
            <table class="fdb-table">
                <thead>
                    <tr>
                        <th style="width: 80px;">Ordre</th>
                        <th style="width: 100px;">Code</th>
                        <th>Nom</th>
                        <th>Description</th>
                        <th style="width: 100px;">Type</th>
                        <th style="width: 80px;">Actif</th>
                        <th style="width: 120px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($creneaux_par_categorie[$cat['code']] as $creneau): ?>
                    <tr class="<?= !$creneau['actif'] ? 'opacity-50' : '' ?>">
                        <td><?= $creneau['ordre'] ?></td>
                        <td><code><?= fdb_h($creneau['code']) ?></code></td>
                        <td><?= fdb_h($creneau['nom']) ?></td>
                        <td style="color: var(--fdb-text-muted); font-size: 13px;">
                            <?= fdb_h($creneau['description'] ?: '-') ?>
                        </td>
                        <td>
                            <span class="fdb-badge fdb-badge-<?= $creneau['type_reponse'] === 'oui_non' ? 'info' : 'secondary' ?>">
                                <?= $creneau['type_reponse'] === 'oui_non' ? 'Oui/Non' : 'Oui/?/Non' ?>
                            </span>
                        </td>
                        <td>
                            <form method="post" style="display: inline;">
                                <?= CsrfProtection::getTokenField() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= $creneau['id'] ?>">
                                <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-outline" style="padding: 4px 8px;">
                                    <i class="bi bi-<?= $creneau['actif'] ? 'eye' : 'eye-slash' ?>"></i>
                                </button>
                            </form>
                        </td>
                        <td>
                            <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline"
                                    onclick="showEditModal(<?= htmlspecialchars(json_encode($creneau), ENT_QUOTES) ?>)">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <form method="post" style="display: inline;"
                                  onsubmit="return confirm('Supprimer ce creneau et toutes ses réponses ?');">
                                <?= CsrfProtection::getTokenField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $creneau['id'] ?>">
                                <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-danger" style="padding: 4px 8px;">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>

<?php endif; ?>
<?php endif; ?>

<!-- ==================== MODALS ==================== -->

<!-- Modal Ajout Catégorie -->
<div id="addCategoryModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 500px; max-height: 90vh; overflow-y: auto; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;">Ajouter une categorie</h3>
            <button type="button" onclick="closeModal('addCategoryModal')" style="background: none; border: none; color: var(--fdb-text); cursor: pointer; font-size: 20px;">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="add_category">
            <div style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Code unique *</label>
                    <input type="text" name="code" class="form-control" required
                           placeholder="Ex: dps_nuit, logistique"
                           pattern="[a-zA-Z0-9_]+" title="Lettres, chiffres et underscores uniquement">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Nom affiche *</label>
                    <input type="text" name="nom" class="form-control" required
                           placeholder="Ex: DPS NUIT">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" class="form-control"
                           placeholder="Ex: DPS de nuit (19h-7h)">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Icone</label>
                        <select name="icone" class="form-select">
                            <?php foreach ($icones_disponibles as $code => $label): ?>
                            <option value="<?= $code ?>"><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Couleur</label>
                        <input type="color" name="couleur" class="form-control" value="#004080" style="height: 42px; padding: 4px;">
                    </div>
                </div>
            </div>
            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('addCategoryModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-plus-lg"></i>
                    Ajouter
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Catégorie -->
<div id="editCategoryModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 500px; max-height: 90vh; overflow-y: auto; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;">Modifier la categorie</h3>
            <button type="button" onclick="closeModal('editCategoryModal')" style="background: none; border: none; color: var(--fdb-text); cursor: pointer; font-size: 20px;">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update_category">
            <input type="hidden" name="id" id="editCatId">
            <div style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Nom affiche *</label>
                    <input type="text" name="nom" id="editCatNom" class="form-control" required>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" id="editCatDescription" class="form-control">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div class="form-group">
                        <label class="form-label">Icone</label>
                        <select name="icone" id="editCatIcone" class="form-select">
                            <?php foreach ($icones_disponibles as $code => $label): ?>
                            <option value="<?= $code ?>"><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Couleur</label>
                        <input type="color" name="couleur" id="editCatCouleur" class="form-control" style="height: 42px; padding: 4px;">
                    </div>
                </div>
            </div>
            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('editCategoryModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-check-lg"></i>
                    Enregistrer
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Ajout Créneau -->
<div id="addModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 500px; max-height: 90vh; overflow-y: auto; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;">Ajouter un creneau</h3>
            <button type="button" onclick="closeModal('addModal')" style="background: none; border: none; color: var(--fdb-text); cursor: pointer; font-size: 20px;">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="add">
            <div style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Catégorie *</label>
                    <select name="categorie" class="form-select" required>
                        <option value="">-- Choisir --</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= fdb_h($cat['code']) ?>"><?= fdb_h($cat['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Code unique *</label>
                    <input type="text" name="code" class="form-control" required
                           placeholder="Ex: NUIT_1, JOUR_2"
                           style="text-transform: uppercase;">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Nom affiche *</label>
                    <input type="text" name="nom" class="form-control" required
                           placeholder="Ex: NUIT 1 (mercredi)">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Description / Horaires</label>
                    <input type="text" name="description" class="form-control"
                           placeholder="Ex: 19h - 7h">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Type de réponse</label>
                    <select name="type_reponse" class="form-select">
                        <option value="checkbox">Oui / Peut-etre / Non</option>
                        <option value="oui_non">Oui / Non uniquement</option>
                    </select>
                </div>
            </div>
            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('addModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-plus-lg"></i>
                    Ajouter
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Créneau -->
<div id="editModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 500px; max-height: 90vh; overflow-y: auto; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;">Modifier le creneau</h3>
            <button type="button" onclick="closeModal('editModal')" style="background: none; border: none; color: var(--fdb-text); cursor: pointer; font-size: 20px;">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editId">
            <div style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Catégorie *</label>
                    <select name="categorie" id="editCatégorie" class="form-select" required>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= fdb_h($cat['code']) ?>"><?= fdb_h($cat['nom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Nom affiche *</label>
                    <input type="text" name="nom" id="editNom" class="form-control" required>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Description / Horaires</label>
                    <input type="text" name="description" id="editDescription" class="form-control">
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Type de réponse</label>
                    <select name="type_reponse" id="editTypeRéponse" class="form-select">
                        <option value="checkbox">Oui / Peut-etre / Non</option>
                        <option value="oui_non">Oui / Non uniquement</option>
                    </select>
                </div>
            </div>
            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('editModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-check-lg"></i>
                    Enregistrer
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Duplication -->
<div id="duplicateModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 100%; max-width: 400px; margin: 20px;">
        <div style="padding: 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0;">Dupliquer les creneaux</h3>
            <button type="button" onclick="closeModal('duplicateModal')" style="background: none; border: none; color: var(--fdb-text); cursor: pointer; font-size: 20px;">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="duplicate_from">
            <div style="padding: 20px;">
                <p style="color: var(--fdb-text-muted); margin-bottom: 16px;">
                    Copier les categories et creneaux d'une edition precedente.
                </p>
                <div class="form-group">
                    <label class="form-label">Edition source</label>
                    <select name="source_edition_id" class="form-select" required>
                        <option value="">-- Choisir --</option>
                        <?php foreach ($editions_avec_creneaux as $ed): ?>
                        <option value="<?= $ed['id'] ?>">
                            <?= $ed['annee'] ?> (<?= $ed['nb_creneaux'] ?> creneaux)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div style="padding: 16px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeModal('duplicateModal')">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-copy"></i>
                    Dupliquer
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function showAddModal() {
    document.getElementById('addModal').style.display = 'flex';
}

function showEditModal(creneau) {
    document.getElementById('editId').value = creneau.id;
    document.getElementById('editCatégorie').value = creneau.categorie;
    document.getElementById('editNom').value = creneau.nom;
    document.getElementById('editDescription').value = creneau.description || '';
    document.getElementById('editTypeRéponse').value = creneau.type_reponse;
    document.getElementById('editModal').style.display = 'flex';
}

function showAddCategoryModal() {
    document.getElementById('addCategoryModal').style.display = 'flex';
}

function showEditCategoryModal(cat) {
    document.getElementById('editCatId').value = cat.id;
    document.getElementById('editCatNom').value = cat.nom;
    document.getElementById('editCatDescription').value = cat.description || '';
    document.getElementById('editCatIcone').value = cat.icone || 'bi-calendar-check';
    document.getElementById('editCatCouleur').value = cat.couleur || '#004080';
    document.getElementById('editCategoryModal').style.display = 'flex';
}

function showDuplicateModal() {
    document.getElementById('duplicateModal').style.display = 'flex';
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}

// Fermer modal avec Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('[id$="Modal"]').forEach(m => m.style.display = 'none');
    }
});
</script>

<?php
$page_content = ob_get_clean();
require FDB_ROOT . '/includes/layout.php';
?>
