<?php
/**
 * Création de la table fdb_dps_categories et migration des données
 */
define('PROTEC64_V2', true);
define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';

fdb_require_login();
header('Content-Type: text/html; charset=utf-8');
echo "<pre style='background:#1a1a2e;color:#eee;padding:20px;font-family:monospace;'>";

echo "=== CRÉATION TABLE CATÉGORIES DPS ===\n\n";

// 1. Créer la table des catégories
echo "--- Étape 1: Création de la table fdb_dps_categories ---\n";
try {
    $count = db_fetch_single("SELECT COUNT(*) FROM fdb_dps_categories");
    echo "<span style='color:#4ade80;'>Table existe déjà ($count catégories)</span>\n";
} catch (Exception $e) {
    echo "Table n'existe pas, création...\n";

    db_execute("
        CREATE TABLE fdb_dps_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nom VARCHAR(100) NOT NULL,
            couleur VARCHAR(7) DEFAULT '#3b82f6',
            icone VARCHAR(50) DEFAULT 'bi-calendar-event',
            description TEXT NULL,
            ordre_affichage INT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_nom (nom)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<span style='color:#4ade80;'>Table créée avec succès!</span>\n";
}

// 2. Migrer les catégories existantes depuis fdb_dps
echo "\n--- Étape 2: Migration des catégories existantes ---\n";

// Récupérer les catégories uniques existantes
$categories_existantes = db_fetch_all("
    SELECT DISTINCT catégorie
    FROM fdb_dps
    WHERE catégorie IS NOT NULL AND catégorie != ''
    ORDER BY catégorie
");

if (empty($categories_existantes)) {
    echo "Aucune catégorie existante à migrer.\n";

    // Insérer des catégories par défaut
    echo "\nInsertion des catégories par défaut...\n";
    $categories_defaut = [
        ['Roi Léon', '#f59e0b', 'bi-sunrise'],
        ['Courses de vaches', '#ef4444', 'bi-trophy'],
        ['Défilé des Bandas', '#8b5cf6', 'bi-music-note-list'],
        ['Nuit standard', '#3b82f6', 'bi-moon-stars'],
        ['Jour standard', '#10b981', 'bi-sun'],
        ['Karrikaldi', '#ec4899', 'bi-people'],
    ];

    $ordre = 0;
    foreach ($categories_defaut as $cat) {
        $ordre++;
        try {
            db_execute(
                "INSERT INTO fdb_dps_categories (nom, couleur, icone, ordre_affichage) VALUES (?, ?, ?, ?)",
                [$cat[0], $cat[1], $cat[2], $ordre]
            );
            echo "  + {$cat[0]}\n";
        } catch (Exception $e) {
            echo "  · {$cat[0]} (existe déjà)\n";
        }
    }
} else {
    echo "Migration de " . count($categories_existantes) . " catégories...\n";

    $couleurs = ['#f59e0b', '#ef4444', '#8b5cf6', '#3b82f6', '#10b981', '#ec4899', '#6366f1', '#14b8a6'];
    $i = 0;

    foreach ($categories_existantes as $cat) {
        $nom = $cat['catégorie'];
        $couleur = $couleurs[$i % count($couleurs)];
        $i++;

        try {
            db_execute(
                "INSERT INTO fdb_dps_categories (nom, couleur, ordre_affichage) VALUES (?, ?, ?)",
                [$nom, $couleur, $i]
            );
            echo "  + $nom\n";
        } catch (Exception $e) {
            echo "  · $nom (existe déjà)\n";
        }
    }
}

// 3. Ajouter la colonne categorie_id si elle n'existe pas
echo "\n--- Étape 3: Ajout de la colonne categorie_id dans fdb_dps ---\n";

$columns = db_fetch_all("SHOW COLUMNS FROM fdb_dps");
$has_categorie_id = false;
foreach ($columns as $col) {
    if ($col['Field'] === 'categorie_id') {
        $has_categorie_id = true;
        break;
    }
}

if ($has_categorie_id) {
    echo "<span style='color:#4ade80;'>Colonne categorie_id existe déjà</span>\n";
} else {
    db_execute("ALTER TABLE fdb_dps ADD COLUMN categorie_id INT NULL AFTER type");
    db_execute("ALTER TABLE fdb_dps ADD INDEX idx_categorie_id (categorie_id)");
    db_execute("ALTER TABLE fdb_dps ADD CONSTRAINT fk_dps_categorie FOREIGN KEY (categorie_id) REFERENCES fdb_dps_categories(id) ON DELETE SET NULL");
    echo "<span style='color:#4ade80;'>Colonne categorie_id ajoutée avec succès!</span>\n";
}

// 4. Migrer les données existantes
echo "\n--- Étape 4: Migration des données existantes ---\n";

$dps_a_migrer = db_fetch_all("
    SELECT d.id, d.catégorie
    FROM fdb_dps d
    WHERE d.catégorie IS NOT NULL
    AND d.catégorie != ''
    AND d.categorie_id IS NULL
");

if (empty($dps_a_migrer)) {
    echo "Aucun DPS à migrer (déjà fait ou pas de catégories texte).\n";
} else {
    echo "Migration de " . count($dps_a_migrer) . " DPS...\n";

    $migres = 0;
    foreach ($dps_a_migrer as $dps) {
        // Trouver la catégorie correspondante
        $cat_id = db_fetch_single(
            "SELECT id FROM fdb_dps_categories WHERE nom = ?",
            [$dps['catégorie']]
        );

        if ($cat_id) {
            db_execute("UPDATE fdb_dps SET categorie_id = ? WHERE id = ?", [$cat_id, $dps['id']]);
            $migres++;
        }
    }
    echo "<span style='color:#4ade80;'>$migres DPS migrés avec succès!</span>\n";
}

echo "\n<span style='color:#4ade80;'>=== MIGRATION TERMINÉE ===</span>\n";
echo "</pre>";

// Afficher les catégories
echo "<h3 style='color:#fff;margin:20px 0 10px;'>Catégories créées :</h3>";
echo "<div style='display:flex;flex-wrap:wrap;gap:10px;'>";
$categories = db_fetch_all("SELECT * FROM fdb_dps_categories ORDER BY ordre_affichage");
foreach ($categories as $cat) {
    echo "<span style='background:{$cat['couleur']};color:#fff;padding:8px 16px;border-radius:6px;'>";
    echo "<i class='{$cat['icone']}' style='margin-right:6px;'></i>";
    echo htmlspecialchars($cat['nom']);
    echo "</span>";
}
echo "</div>";

echo "<p style='margin-top:20px;'><a href='/fdb/admin/categories_dps.php' style='color:#60a5fa;'>→ Gérer les catégories DPS</a></p>";
echo "<p><a href='/fdb/dps/' style='color:#60a5fa;'>→ Retour à la liste des DPS</a></p>";
