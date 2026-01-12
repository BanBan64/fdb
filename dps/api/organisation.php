<?php
/**
 * API pour la gestion de l'organisation DPS
 * Actions: add, update, delete, reorder
 */

define('FDB_ROOT', dirname(dirname(__DIR__)));

require_once FDB_ROOT . '/includes/auth.php';

header('Content-Type: application/json');

// Vérifier l'authentification
if (!isset($_SESSION['fdb_user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non authentifié']);
    exit;
}

// Vérifier les permissions
if (!fdb_has_permission('write')) {
    echo json_encode(['success' => false, 'message' => 'Accès refusé']);
    exit;
}

// SECURITE: Protection CSRF pour API JSON (29/12/2024)
// Verifier que la requete vient bien du site (header XMLHttpRequest)
$xhr_header = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
if (strtolower($xhr_header) !== 'xmlhttprequest') {
    // Verifier aussi l'origine
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $allowed_hosts = ['www.myprotec.org', 'myprotec.org', 'localhost'];
    $is_valid = false;
    
    foreach ($allowed_hosts as $host) {
        if (strpos($origin, $host) !== false || strpos($referer, $host) !== false) {
            $is_valid = true;
            break;
        }
    }
    
    if (!$is_valid && !empty($origin)) {
        echo json_encode(['success' => false, 'message' => 'Requete non autorisee (CSRF)']);
        exit;
    }
}

// Récupérer les données
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['action'])) {
    echo json_encode(['success' => false, 'message' => 'Données invalides']);
    exit;
}

$action = $input['action'];

try {
    switch ($action) {
        case 'add':
            $result = addItem($input);
            break;

        case 'update':
            $result = updateItem($input);
            break;

        case 'delete':
            $result = deleteItem($input);
            break;

        case 'reorder':
            $result = reorderItems($input);
            break;

        default:
            $result = ['success' => false, 'message' => 'Action inconnue'];
    }

    echo json_encode($result);

} catch (Exception $e) {
    // SECURITE: Ne pas exposer les details d'erreur (29/12/2024)
    error_log('API Error in ' . basename(__FILE__) . ': ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Une erreur est survenue']);
}

/**
 * Ajouter un élément
 */
function addItem($data) {
    $dps_id = (int)($data['dps_id'] ?? 0);
    $parent_id = !empty($data['parent_id']) ? (int)$data['parent_id'] : null;
    $type = $data['type'] ?? '';
    $nom = trim($data['nom'] ?? '');
    $role_type = $data['role_type'] ?? null;
    $template = $data['template'] ?? null;

    if (!$dps_id || !$type || !$nom) {
        return ['success' => false, 'message' => 'Données manquantes'];
    }

    // Vérifier que le DPS existe
    $dps = db_fetch_one("SELECT id FROM fdb_dps WHERE id = ?", [$dps_id]);
    if (!$dps) {
        return ['success' => false, 'message' => 'DPS non trouvé'];
    }

    // Récupérer l'ordre max
    $maxOrdre = db_fetch_single("
        SELECT COALESCE(MAX(ordre), 0) FROM fdb_dps_organisation
        WHERE dps_id = ? AND parent_id " . ($parent_id ? "= ?" : "IS NULL"),
        $parent_id ? [$dps_id, $parent_id] : [$dps_id]
    );

    // Insérer l'élément
    db_execute("
        INSERT INTO fdb_dps_organisation (dps_id, parent_id, type, nom, role_type, ordre)
        VALUES (?, ?, ?, ?, ?, ?)
    ", [$dps_id, $parent_id, $type, $nom, $role_type, $maxOrdre + 1]);

    $itemId = $GLOBALS['pdo']->lastInsertId();

    // Si c'est un template, ajouter les enfants
    if ($template) {
        $templates = [
            'vps' => [
                ['type' => 'role', 'role_type' => 'chef_equipe', 'nom' => "Chef d'Équipe"],
                ['type' => 'role', 'role_type' => 'conducteur_vps', 'nom' => 'Conducteur VPS'],
                ['type' => 'role', 'role_type' => 'pse2', 'nom' => 'PSE2'],
                ['type' => 'role', 'role_type' => 'pse1', 'nom' => 'PSE1']
            ],
            'equipe' => [
                ['type' => 'role', 'role_type' => 'chef_equipe', 'nom' => "Chef d'Équipe"],
                ['type' => 'role', 'role_type' => 'pse2', 'nom' => 'PSE2'],
                ['type' => 'role', 'role_type' => 'pse2', 'nom' => 'PSE2'],
                ['type' => 'role', 'role_type' => 'pse1', 'nom' => 'PSE1']
            ],
            'binome' => [
                ['type' => 'role', 'role_type' => 'pse2', 'nom' => 'PSE2'],
                ['type' => 'role', 'role_type' => 'pse1', 'nom' => 'PSE1']
            ]
        ];

        if (isset($templates[$template])) {
            $childOrdre = 0;
            foreach ($templates[$template] as $child) {
                $childOrdre++;
                db_execute("
                    INSERT INTO fdb_dps_organisation (dps_id, parent_id, type, nom, role_type, ordre)
                    VALUES (?, ?, ?, ?, ?, ?)
                ", [$dps_id, $itemId, $child['type'], $child['nom'], $child['role_type'], $childOrdre]);
            }
        }
    }

    return ['success' => true, 'id' => $itemId];
}

/**
 * Mettre à jour un élément
 */
function updateItem($data) {
    $id = (int)($data['id'] ?? 0);
    $nom = trim($data['nom'] ?? '');

    if (!$id || !$nom) {
        return ['success' => false, 'message' => 'Données manquantes'];
    }

    db_execute("UPDATE fdb_dps_organisation SET nom = ? WHERE id = ?", [$nom, $id]);

    return ['success' => true];
}

/**
 * Supprimer un élément (et ses enfants via CASCADE)
 */
function deleteItem($data) {
    $id = (int)($data['id'] ?? 0);

    if (!$id) {
        return ['success' => false, 'message' => 'ID manquant'];
    }

    db_execute("DELETE FROM fdb_dps_organisation WHERE id = ?", [$id]);

    return ['success' => true];
}

/**
 * Réordonner les éléments
 */
function reorderItems($data) {
    $items = $data['items'] ?? [];

    if (empty($items)) {
        return ['success' => false, 'message' => 'Aucun élément'];
    }

    foreach ($items as $item) {
        $id = (int)($item['id'] ?? 0);
        $parent_id = !empty($item['parent_id']) ? (int)$item['parent_id'] : null;
        $ordre = (int)($item['ordre'] ?? 0);

        if ($id) {
            db_execute("
                UPDATE fdb_dps_organisation
                SET parent_id = ?, ordre = ?
                WHERE id = ?
            ", [$parent_id, $ordre, $id]);
        }
    }

    return ['success' => true];
}
