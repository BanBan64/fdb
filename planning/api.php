<?php
/**
 * FDB - Fêtes de Bayonne - API Planning (affectations)
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once FDB_ROOT . '/functions_planning.php';

header('Content-Type: application/json');

// Vérifier authentification
if (!fdb_is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Non authentifie']);
    exit;
}

// Vérifier permission
if (!fdb_has_permission('write')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Permission refusee']);
    exit;
}

// SECURITE: Protection CSRF pour requêtes POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Requete non autorisee (CSRF)']);
        exit;
    }
}

// Vérifier édition courante
$current_edition = fdb_get_current_edition();
if (!$current_edition) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Aucune édition sélectionnée']);
    exit;
}
$edition_id = $current_edition['id'];

// ============================================================
// REQUETES GET (lecture seule)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';

    try {
        switch ($action) {
            case 'benevoles_disponibles':
                $dps_id = (int)($_GET['dps_id'] ?? 0);
                $jour = $_GET['jour'] ?? 'MER';

                if (!$dps_id) {
                    throw new Exception('dps_id requis');
                }

                // Récupérer les bénévoles disponibles et non affectés pour ce DPS
                $benevoles = fdb_getBenevolesDisponiblesNuit($edition_id, $dps_id, $jour);

                // Formater pour le frontend
                $result = [];
                foreach ($benevoles as $b) {
                    $result[] = [
                        'id' => $b['id'],
                        'nom' => $b['nom'],
                        'prenom' => $b['prenom'],
                        'departement_code' => $b['departement_code'],
                        'departement_nom' => $b['departement_nom'] ?? '',
                        'competences' => $b['competences'],
                        'age' => $b['age'] ?? null,
                        'display_name' => fdb_abregeNom($b['nom'], $b['prenom']),
                        'color' => fdb_getDeptColor($b['departement_code'])
                    ];
                }

                echo json_encode(['success' => true, 'benevoles' => $result, 'count' => count($result)]);
                exit;

            case 'grille_nuits':
                $grille = fdb_getGrillePlanningNuits($edition_id);
                echo json_encode(['success' => true, 'grille' => $grille]);
                exit;

            case 'grille_jours':
                $grille = fdb_getGrillePlanningJours($edition_id);
                echo json_encode(['success' => true, 'grille' => $grille]);
                exit;

            case 'vehicules_nuits':
                $vehicules = fdb_getVehiculesParNuit($edition_id);
                echo json_encode(['success' => true, 'vehicules' => $vehicules]);
                exit;

            default:
                throw new Exception('Action GET inconnue: ' . $action);
        }
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

// ============================================================
// REQUETES POST (modifications)
// ============================================================

// Récupérer les donnees
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

try {
    switch ($action) {
        case 'create':
            $poste_id = (int)($input['poste_id'] ?? 0);
            $benevole_id = (int)($input['benevole_id'] ?? 0);

            if (!$poste_id || !$benevole_id) {
                throw new Exception('Parametres manquants');
            }

            // Vérifier que le poste existe, appartient a l'édition courante, et n'est pas deja affecte
            $poste = db_fetch_one("
                SELECT p.*, d.mineurs_autorises, d.date
                FROM fdb_postes p
                JOIN fdb_dps d ON p.dps_id = d.id
                WHERE p.id = ? AND d.edition_id = ?
            ", [$poste_id, $edition_id]);

            if (!$poste) {
                throw new Exception('Poste non trouve');
            }

            $existing = db_fetch_one("SELECT id FROM fdb_affectations WHERE poste_id = ?", [$poste_id]);
            if ($existing) {
                throw new Exception('Ce poste est deja affecte');
            }

            // Vérifier que le bénévole existe et appartient a l'édition courante
            $benevole = db_fetch_one("
                SELECT b.*,
                       TIMESTAMPDIFF(YEAR, b.date_naissance, ?) AS age_at_dps
                FROM fdb_benevoles b
                WHERE b.id = ? AND b.actif = 1 AND b.edition_id = ?
            ", [$poste['date'], $benevole_id, $edition_id]);

            if (!$benevole) {
                throw new Exception('Bénévole non trouvé ou inactif');
            }

            // Verifications metier
            $warnings = [];

            // Mineur sur DPS nuit
            if ($benevole['age_at_dps'] && $benevole['age_at_dps'] < 18 && !$poste['mineurs_autorises']) {
                throw new Exception('Les mineurs ne sont pas autorises sur ce DPS');
            }

            // Volontaire VAC requis
            if ($poste['necessite_volontaire_vac'] && !$benevole['volontaire_vac']) {
                $warnings[] = 'Ce bénévole n\'est pas volontaire VAC';
            }

            // Permis VPS requis
            if ($poste['necessite_permis_vps']) {
                $has_permis = db_fetch_one("
                    SELECT 1 FROM fdb_benevole_competences bc
                    JOIN fdb_competences c ON bc.competence_id = c.id
                    WHERE bc.benevole_id = ? AND c.code = 'P.VPS'
                ", [$benevole_id]);

                if (!$has_permis) {
                    $warnings[] = 'Ce bénévole n\'a pas le permis VPS';
                }
            }

            // Compétence requise
            if ($poste['compétence_requise_id']) {
                $has_compétence = fdb_bénévoleACompétence($benevole_id, $poste['compétence_requise_id']);
                if (!$has_compétence) {
                    $warnings[] = 'Ce bénévole n\'a pas la compétence requise';
                }
            }

            // Creer l'affectation
            $user_id = $_SESSION['fdb_user_id'] ?? null;
            db_execute("
                INSERT INTO fdb_affectations (poste_id, benevole_id, affecte_par_user_id)
                VALUES (?, ?, ?)
            ", [$poste_id, $benevole_id, $user_id]);

            $affectation_id = $pdo->lastInsertId();

            echo json_encode([
                'success' => true,
                'affectation_id' => $affectation_id,
                'warnings' => $warnings
            ]);
            break;

        case 'delete':
            $affectation_id = (int)($input['affectation_id'] ?? 0);

            if (!$affectation_id) {
                throw new Exception('ID affectation manquant');
            }

            $affectation = db_fetch_one("SELECT id FROM fdb_affectations WHERE id = ?", [$affectation_id]);
            if (!$affectation) {
                throw new Exception('Affectation non trouvee');
            }

            db_execute("DELETE FROM fdb_affectations WHERE id = ?", [$affectation_id]);

            echo json_encode(['success' => true]);
            break;

        case 'move':
            $affectation_id = (int)($input['affectation_id'] ?? 0);
            $new_poste_id = (int)($input['new_poste_id'] ?? 0);

            if (!$affectation_id || !$new_poste_id) {
                throw new Exception('Parametres manquants');
            }

            // Vérifier que le nouveau poste est libre
            $existing = db_fetch_one("SELECT id FROM fdb_affectations WHERE poste_id = ?", [$new_poste_id]);
            if ($existing) {
                throw new Exception('Le nouveau poste est deja affecte');
            }

            db_execute("UPDATE fdb_affectations SET poste_id = ? WHERE id = ?", [$new_poste_id, $affectation_id]);

            echo json_encode(['success' => true]);
            break;

        case 'get_bénévoles':
            $dps_id = (int)($input['dps_id'] ?? 0);
            $search = $input['search'] ?? '';

            $where = ["b.actif = 1", "b.edition_id = ?"];
            $params = [$edition_id];

            if ($dps_id) {
                $where[] = "b.id NOT IN (SELECT a.benevole_id FROM fdb_affectations a JOIN fdb_postes p ON a.poste_id = p.id WHERE p.dps_id = ?)";
                $params[] = $dps_id;
            }

            if (!empty($search)) {
                $where[] = "(b.nom LIKE ? OR b.prenom LIKE ?)";
                $params[] = '%' . $search . '%';
                $params[] = '%' . $search . '%';
            }

            $benevoles = db_fetch_all("
                SELECT b.id, b.nom, b.prenom, b.departement_code,
                       GROUP_CONCAT(c.code ORDER BY c.ordre_affichage SEPARATOR ', ') AS compétences
                FROM fdb_benevoles b
                LEFT JOIN fdb_benevole_competences bc ON b.id = bc.benevole_id
                LEFT JOIN fdb_competences c ON bc.competence_id = c.id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY b.id
                ORDER BY b.departement_code, b.nom
                LIMIT 50
            ", $params);

            echo json_encode(['success' => true, 'bénévoles' => $benevoles]);
            break;

        default:
            throw new Exception('Action inconnue');
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
