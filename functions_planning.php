<?php
/**
 * FDB - Fonctions Planning et Disponibilites
 * Extension de functions.php pour la gestion avancee du planning
 */

if (!defined('PROTEC64_V2')) {
    die('Acces direct interdit');
}

// ============================================================
// DISPONIBILITES
// ============================================================

/**
 * Recupere les disponibilites d'un benevole pour une edition
 */
function fdb_getDisponibilites($benevole_id, $edition_id) {
    return db_fetch_one("
        SELECT * FROM fdb_disponibilites
        WHERE benevole_id = ? AND edition_id = ?
    ", [$benevole_id, $edition_id]);
}

/**
 * Definit les disponibilites d'un benevole pour une edition
 */
function fdb_setDisponibilites($benevole_id, $edition_id, $dispos) {
    $existing = fdb_getDisponibilites($benevole_id, $edition_id);

    $data = [
        'benevole_id' => $benevole_id,
        'edition_id' => $edition_id,
        'dispo_mercredi' => $dispos['mercredi'] ?? 1,
        'dispo_jeudi' => $dispos['jeudi'] ?? 1,
        'dispo_vendredi' => $dispos['vendredi'] ?? 1,
        'dispo_samedi' => $dispos['samedi'] ?? 1,
        'dispo_dimanche' => $dispos['dimanche'] ?? 1,
        'notes' => $dispos['notes'] ?? null
    ];

    if ($existing) {
        db_execute("
            UPDATE fdb_disponibilites SET
                dispo_mercredi = ?, dispo_jeudi = ?, dispo_vendredi = ?,
                dispo_samedi = ?, dispo_dimanche = ?, notes = ?
            WHERE id = ?
        ", [
            $data['dispo_mercredi'], $data['dispo_jeudi'], $data['dispo_vendredi'],
            $data['dispo_samedi'], $data['dispo_dimanche'], $data['notes'],
            $existing['id']
        ]);
        return $existing['id'];
    } else {
        return db_insert('fdb_disponibilites', $data);
    }
}

/**
 * Verifie si un benevole est disponible un jour donne
 */
function fdb_estDisponible($benevole_id, $edition_id, $jour) {
    $dispos = fdb_getDisponibilites($benevole_id, $edition_id);
    if (!$dispos) return true; // Par defaut disponible

    $mapping = [
        'MER' => 'dispo_mercredi',
        'JEU' => 'dispo_jeudi',
        'VEN' => 'dispo_vendredi',
        'SAM' => 'dispo_samedi',
        'DIM' => 'dispo_dimanche'
    ];

    $col = $mapping[strtoupper($jour)] ?? null;
    return $col ? (bool)$dispos[$col] : true;
}

/**
 * Recupere les benevoles disponibles pour un jour donne
 */
function fdb_getBenevolesDisponibles($edition_id, $jour, $filters = []) {
    $jour_map = [
        'MER' => 'mercredi', 'JEU' => 'jeudi', 'VEN' => 'vendredi',
        'SAM' => 'samedi', 'DIM' => 'dimanche'
    ];
    $jour_col = 'dispo_' . ($jour_map[strtoupper($jour)] ?? 'mercredi');

    $sql = "
        SELECT b.*, d.nom AS departement_nom,
               GROUP_CONCAT(c.code ORDER BY c.ordre_affichage SEPARATOR ', ') AS competences,
               TIMESTAMPDIFF(YEAR, b.date_naissance, CURDATE()) AS age,
               COALESCE(disp.{$jour_col}, 1) AS est_disponible
        FROM fdb_benevoles b
        LEFT JOIN fdb_departements d ON b.departement_code = d.code
        LEFT JOIN fdb_benevole_competences bc ON b.id = bc.benevole_id
        LEFT JOIN fdb_competences c ON bc.competence_id = c.id
        LEFT JOIN fdb_disponibilites disp ON b.id = disp.benevole_id AND disp.edition_id = ?
        WHERE b.actif = 1
    ";
    $params = [$edition_id];

    if (!empty($filters['disponibles_only'])) {
        $sql .= " AND COALESCE(disp.{$jour_col}, 1) = 1";
    }

    if (!empty($filters['departement'])) {
        $sql .= " AND b.departement_code = ?";
        $params[] = $filters['departement'];
    }

    $sql .= " GROUP BY b.id ORDER BY b.departement_code, b.nom, b.prenom";

    return db_fetch_all($sql, $params);
}

// ============================================================
// PLANNING NUITS
// ============================================================

/**
 * Recupere les DPS de type NUIT pour une edition
 */
function fdb_getDpsNuits($edition_id) {
    return db_fetch_all("
        SELECT d.*, e.annee,
               COUNT(p.id) AS total_postes,
               COUNT(a.id) AS postes_pourvus
        FROM fdb_dps d
        JOIN fdb_editions e ON d.edition_id = e.id
        LEFT JOIN fdb_postes p ON d.id = p.dps_id
        LEFT JOIN fdb_affectations a ON p.id = a.poste_id
        WHERE d.edition_id = ? AND d.type = 'NUIT' AND d.actif = 1
        GROUP BY d.id
        ORDER BY d.date, d.heure_debut
    ", [$edition_id]);
}

/**
 * Recupere les DPS de type JOUR groupes par categorie
 */
function fdb_getDpsJoursParCategorie($edition_id) {
    $dps_list = db_fetch_all("
        SELECT d.*, e.annee,
               COUNT(p.id) AS total_postes,
               COUNT(a.id) AS postes_pourvus
        FROM fdb_dps d
        JOIN fdb_editions e ON d.edition_id = e.id
        LEFT JOIN fdb_postes p ON d.id = p.dps_id
        LEFT JOIN fdb_affectations a ON p.id = a.poste_id
        WHERE d.edition_id = ? AND d.type = 'JOUR' AND d.actif = 1
        GROUP BY d.id
        ORDER BY d.categorie, d.date, d.heure_debut
    ", [$edition_id]);

    $grouped = [];
    foreach ($dps_list as $dps) {
        $cat = $dps['categorie'] ?: 'Autres';
        if (!isset($grouped[$cat])) {
            $grouped[$cat] = [];
        }
        $grouped[$cat][] = $dps;
    }

    return $grouped;
}

/**
 * Recupere la grille de planning (postes x nuits)
 */
function fdb_getGrillePlanningNuits($edition_id) {
    $nuits = fdb_getDpsNuits($edition_id);

    $secteurs = [];
    foreach ($nuits as $nuit) {
        $postes = fdb_getPostesDps($nuit['id']);
        foreach ($postes as $p) {
            $secteur = $p['secteur'] ?: 'GENERAL';
            if (!isset($secteurs[$secteur])) {
                $secteurs[$secteur] = [];
            }
            $key = $p['nom'];
            if (!isset($secteurs[$secteur][$key])) {
                $secteurs[$secteur][$key] = [
                    'nom' => $p['nom'],
                    'competence_code' => $p['competence_code'] ?? null,
                    'nuits' => []
                ];
            }
            $secteurs[$secteur][$key]['nuits'][$nuit['id']] = [
                'poste_id' => $p['id'],
                'affectation_id' => $p['affectation_id'] ?? null,
                'benevole_id' => $p['benevole_id'] ?? null,
                'benevole_nom' => $p['benevole_nom'] ?? null,
                'benevole_prenom' => $p['benevole_prenom'] ?? null,
                'departement_code' => $p['departement_code'] ?? null
            ];
        }
    }

    return ['nuits' => $nuits, 'secteurs' => $secteurs];
}

/**
 * Recupere les benevoles deja affectes a une nuit specifique
 */
function fdb_getBenevolesAffectesNuit($dps_id) {
    return db_fetch_all("
        SELECT DISTINCT a.benevole_id
        FROM fdb_affectations a
        JOIN fdb_postes p ON a.poste_id = p.id
        WHERE p.dps_id = ?
    ", [$dps_id]);
}

/**
 * Recupere les benevoles disponibles et non affectes pour une nuit
 */
function fdb_getBenevolesDisponiblesNuit($edition_id, $dps_id, $jour) {
    $affectes = array_column(fdb_getBenevolesAffectesNuit($dps_id), 'benevole_id');

    $tous = fdb_getBenevolesDisponibles($edition_id, $jour, ['disponibles_only' => true]);

    return array_filter($tous, function($b) use ($affectes) {
        return !in_array($b['id'], $affectes);
    });
}

// ============================================================
// PLANNING JOURS
// ============================================================

/**
 * Recupere la grille de planning jour par categorie
 */
function fdb_getGrillePlanningJours($edition_id) {
    $categories = fdb_getDpsJoursParCategorie($edition_id);

    $grille = [];
    foreach ($categories as $cat => $dps_list) {
        $grille[$cat] = [
            'dps' => $dps_list,
            'postes' => []
        ];

        foreach ($dps_list as $dps) {
            $postes = fdb_getPostesDps($dps['id']);
            foreach ($postes as $p) {
                $key = $p['nom'];
                if (!isset($grille[$cat]['postes'][$key])) {
                    $grille[$cat]['postes'][$key] = [
                        'nom' => $p['nom'],
                        'competence_code' => $p['competence_code'] ?? null,
                        'dps' => []
                    ];
                }
                $grille[$cat]['postes'][$key]['dps'][$dps['id']] = [
                    'poste_id' => $p['id'],
                    'affectation_id' => $p['affectation_id'] ?? null,
                    'benevole_id' => $p['benevole_id'] ?? null,
                    'benevole_nom' => $p['benevole_nom'] ?? null,
                    'benevole_prenom' => $p['benevole_prenom'] ?? null,
                    'departement_code' => $p['departement_code'] ?? null
                ];
            }
        }
    }

    return $grille;
}

// ============================================================
// VEHICULES
// ============================================================

/**
 * Recupere les vehicules affectes aux nuits
 */
function fdb_getVehiculesParNuit($edition_id) {
    $nuits = fdb_getDpsNuits($edition_id);

    $grille = [];
    foreach ($nuits as $nuit) {
        $vehicules = db_fetch_all("
            SELECT vd.*, v.type, v.indicatif, v.immatriculation, v.departement_code
            FROM fdb_vehicule_dps vd
            JOIN fdb_vehicules v ON vd.vehicule_id = v.id
            WHERE vd.dps_id = ?
            ORDER BY vd.numero_vps
        ", [$nuit['id']]);

        $grille[$nuit['id']] = [
            'dps' => $nuit,
            'vehicules' => $vehicules,
            'reserves' => array_filter($vehicules, fn($v) => $v['en_reserve'])
        ];
    }

    return $grille;
}

/**
 * Recupere les vehicules disponibles (non affectes a une nuit)
 */
function fdb_getVehiculesDisponibles($edition_id, $dps_id = null) {
    $sql = "
        SELECT v.*
        FROM fdb_vehicules v
        WHERE v.actif = 1
    ";
    $params = [];

    if ($dps_id) {
        $sql .= " AND v.id NOT IN (
            SELECT vehicule_id FROM fdb_vehicule_dps WHERE dps_id = ?
        )";
        $params[] = $dps_id;
    }

    $sql .= " ORDER BY v.departement_code, v.type, v.indicatif";

    return db_fetch_all($sql, $params);
}

/**
 * Affecte un vehicule a un DPS
 */
function fdb_affecterVehicule($vehicule_id, $dps_id, $numero_vps = null, $en_reserve = false) {
    // Supprimer l'ancienne affectation si elle existe
    db_execute("DELETE FROM fdb_vehicule_dps WHERE vehicule_id = ? AND dps_id = ?",
        [$vehicule_id, $dps_id]);

    return db_insert('fdb_vehicule_dps', [
        'vehicule_id' => $vehicule_id,
        'dps_id' => $dps_id,
        'numero_vps' => $numero_vps,
        'en_reserve' => $en_reserve ? 1 : 0
    ]);
}

// ============================================================
// HELPERS
// ============================================================

/**
 * Convertit une date en jour de semaine
 */
function fdb_dateToJour($date) {
    $mapping = [
        'Wednesday' => 'MER', 'Thursday' => 'JEU', 'Friday' => 'VEN',
        'Saturday' => 'SAM', 'Sunday' => 'DIM', 'Monday' => 'LUN', 'Tuesday' => 'MAR'
    ];
    return $mapping[date('l', strtotime($date))] ?? 'MER';
}

/**
 * Nom du jour en francais
 */
function fdb_jourFr($jour) {
    $mapping = ['MER' => 'Mercredi', 'JEU' => 'Jeudi', 'VEN' => 'Vendredi', 'SAM' => 'Samedi', 'DIM' => 'Dimanche'];
    return $mapping[strtoupper($jour)] ?? $jour;
}

/**
 * Abrege un nom (DUPONT Jean -> DUPONT J.)
 */
function fdb_abregeNom($nom, $prenom) {
    if (!$nom) return '';
    $prenom_init = $prenom ? mb_substr($prenom, 0, 1) . '.' : '';
    $nom_court = mb_strlen($nom) > 8 ? mb_substr($nom, 0, 7) . '.' : $nom;
    return $nom_court . ' ' . $prenom_init;
}

/**
 * Couleur de badge par departement
 */
function fdb_getDeptColor($dept_code) {
    $colors = [
        '64' => '#003d7a',  // Bleu PC64
        '25' => '#e74c3c',
        '26' => '#9b59b6',
        '31' => '#e67e22',
        '44' => '#1abc9c',
        '49' => '#3498db',
        '52' => '#f39c12',
        '57' => '#2ecc71',
        '58' => '#e91e63',
        '69' => '#00bcd4',
        '77' => '#795548',
        '81' => '#ff5722',
        '82' => '#607d8b',
        '85' => '#8bc34a',
        '87' => '#673ab7'
    ];
    return $colors[$dept_code] ?? '#6c757d';
}
