<?php
/**
 * API pour la gestion des affectations DPS
 * Actions: set, remove, list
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
        case 'set':
            $result = setAffectation($input);
            break;

        case 'remove':
            $result = removeAffectation($input);
            break;

        case 'list':
            $result = listAffectations($input);
            break;

        case 'update_statut':
            $result = updateStatut($input);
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
 * Affecter un participant à un rôle
 */
function setAffectation($data) {
    $organisation_id = (int)($data['organisation_id'] ?? 0);
    $participant_id = (int)($data['participant_id'] ?? 0);
    $statut = $data['statut'] ?? 'prevu';

    if (!$organisation_id || !$participant_id) {
        return ['success' => false, 'message' => 'Données manquantes'];
    }

    // Vérifier que l'organisation existe et est un rôle
    $org = db_fetch_one("SELECT id, type, dps_id FROM fdb_dps_organisation WHERE id = ?", [$organisation_id]);
    if (!$org) {
        return ['success' => false, 'message' => 'Élément d\'organisation non trouvé'];
    }

    if ($org['type'] !== 'role') {
        return ['success' => false, 'message' => 'Seuls les rôles peuvent recevoir des affectations'];
    }

    // Vérifier que le participant existe
    $participant = db_fetch_one("SELECT id FROM fdb_participants WHERE id = ?", [$participant_id]);
    if (!$participant) {
        return ['success' => false, 'message' => 'Participant non trouvé'];
    }

    // Vérifier si une affectation existe déjà pour ce rôle
    $existing = db_fetch_one(
        "SELECT id FROM fdb_dps_affectations_org WHERE organisation_id = ?",
        [$organisation_id]
    );

    if ($existing) {
        // Mettre à jour l'affectation existante
        db_execute(
            "UPDATE fdb_dps_affectations_org SET participant_id = ?, statut = ? WHERE organisation_id = ?",
            [$participant_id, $statut, $organisation_id]
        );
    } else {
        // Créer une nouvelle affectation
        db_execute(
            "INSERT INTO fdb_dps_affectations_org (organisation_id, participant_id, statut) VALUES (?, ?, ?)",
            [$organisation_id, $participant_id, $statut]
        );
    }

    return ['success' => true, 'message' => 'Affectation enregistrée'];
}

/**
 * Retirer une affectation
 */
function removeAffectation($data) {
    $organisation_id = (int)($data['organisation_id'] ?? 0);

    if (!$organisation_id) {
        return ['success' => false, 'message' => 'ID manquant'];
    }

    db_execute(
        "DELETE FROM fdb_dps_affectations_org WHERE organisation_id = ?",
        [$organisation_id]
    );

    return ['success' => true, 'message' => 'Affectation supprimée'];
}

/**
 * Lister les affectations d'un DPS
 */
function listAffectations($data) {
    $dps_id = (int)($data['dps_id'] ?? 0);

    if (!$dps_id) {
        return ['success' => false, 'message' => 'DPS ID manquant'];
    }

    $affectations = db_fetch_all("
        SELECT a.*, o.nom AS role_nom, o.role_type,
               p.nom AS participant_nom, p.prenom AS participant_prenom, p.departement
        FROM fdb_dps_affectations_org a
        JOIN fdb_dps_organisation o ON a.organisation_id = o.id
        JOIN fdb_participants p ON a.participant_id = p.id
        WHERE o.dps_id = ?
        ORDER BY o.ordre
    ", [$dps_id]);

    return ['success' => true, 'affectations' => $affectations];
}

/**
 * Mettre à jour le statut d'une affectation
 */
function updateStatut($data) {
    $affectation_id = (int)($data['affectation_id'] ?? 0);
    $statut = $data['statut'] ?? '';

    if (!$affectation_id || !$statut) {
        return ['success' => false, 'message' => 'Données manquantes'];
    }

    $valid_statuts = ['prevu', 'confirme', 'present', 'absent'];
    if (!in_array($statut, $valid_statuts)) {
        return ['success' => false, 'message' => 'Statut invalide'];
    }

    db_execute(
        "UPDATE fdb_dps_affectations_org SET statut = ? WHERE id = ?",
        [$statut, $affectation_id]
    );

    return ['success' => true, 'message' => 'Statut mis à jour'];
}
