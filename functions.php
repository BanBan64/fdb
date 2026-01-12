<?php
/**
 * FDB - Fêtes de Bayonne - Fonctions Utilitaires
 * Regles metier, helpers et fonctions specifiques au module FDB
 */

if (!defined('PROTEC64_V2')) {
    die('Accès direct interdit');
}

// ============================================================
// CONSTANTES
// ============================================================

// Durees forfaitaires par type de DPS (en heures)
define('FDB_DUREES_FORFAITAIRES', [
    'NUIT' => 11,
    'JOUR_STANDARD' => 8,
    'LOGISTIQUE_JOUR' => 10,
    'JOURNEE_ENFANTS' => 8,
    'KARRIKALDI' => 5,
    'COURSES_VACHES' => 4,
    'DEFILE' => 3,
    'OUVERTURE' => 3,
    'ROI_LEON' => 2
]);

// Hierarchie des compétences operationnelles
// Plus le niveau est bas, plus la compétence est elevee
define('FDB_HIERARCHIE_COMPETENCES', [
    'CDD' => 1,
    'CS' => 2,
    'CP' => 3,
    'CE' => 4,
    'PSE2' => 5,
    'PSE1' => 6
]);

// ============================================================
// GESTION DES EDITIONS
// ============================================================

/**
 * Recupere l'édition active (deprecated - utiliser fdb_get_current_edition)
 */
function fdb_getEditionActive() {
    return fdb_get_current_edition();
}

/**
 * Recupere l'édition courante depuis la session
 * @return array|null Édition courante ou null
 */
function fdb_get_current_edition() {
    if (!isset($_SESSION['fdb_edition_id'])) {
        return null;
    }
    return db_fetch_one("SELECT * FROM fdb_editions WHERE id = ?", [$_SESSION['fdb_edition_id']]);
}

/**
 * Definit l'édition courante en session
 * @param int $edition_id ID de l'édition
 */
function fdb_set_current_edition($edition_id) {
    $_SESSION['fdb_edition_id'] = (int)$edition_id;
}

/**
 * Verifie qu'une edition est sélectionnée, sinon redirige
 * @return array Édition courante
 */
function fdb_require_edition() {
    $edition = fdb_get_current_edition();
    if (!$edition) {
        $base_url = fdb_base_url();
        header('Location: ' . $base_url . '/');
        exit;
    }
    return $edition;
}

/**
 * Recupere une edition par son ID
 */
function fdb_getEdition($id) {
    return db_fetch_one("SELECT * FROM fdb_editions WHERE id = ?", [$id]);
}

/**
 * Recupere toutes les editions
 */
function fdb_getEditions() {
    return db_fetch_all("SELECT * FROM fdb_editions ORDER BY annee DESC");
}

/**
 * Duplique les DPS et postes d'une edition vers une autre
 * Les dates sont adaptees a la nouvelle annee
 * Les affectations et bénévoles ne sont PAS copies
 *
 * @param int $source_edition_id ID de l'édition source
 * @param int $target_edition_id ID de l'édition cible
 * @param int $target_annee Annee de l'édition cible
 * @return int Nombre de DPS dupliques
 */
function fdb_dupliquerDPS($source_edition_id, $target_edition_id, $target_annee) {
    global $pdo;

    // Récupérer l'édition source pour calculer le decalage d'annee
    $source = fdb_getEdition($source_edition_id);
    if (!$source) return 0;

    $annee_diff = $target_annee - $source['annee'];

    // Récupérer tous les DPS de l'édition source
    $dps_list = db_fetch_all("
        SELECT * FROM fdb_dps WHERE edition_id = ? ORDER BY date, heure_debut
    ", [$source_edition_id]);

    $nb_dps = 0;

    foreach ($dps_list as $dps) {
        // Calculer la nouvelle date (meme jour/mois, annee differente)
        $old_date = new DateTime($dps['date']);
        $new_date = $old_date->modify("+{$annee_diff} years")->format('Y-m-d');

        // Inserer le nouveau DPS
        db_execute("
            INSERT INTO fdb_dps (edition_id, nom, type, catégorie, date, heure_rassemblement,
                heure_debut, heure_fin, lieu, description, duree_forfaitaire_heures,
                mineurs_autorises, actif, ordre_affichage)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $target_edition_id,
            $dps['nom'],
            $dps['type'],
            $dps['catégorie'],
            $new_date,
            $dps['heure_rassemblement'],
            $dps['heure_debut'],
            $dps['heure_fin'],
            $dps['lieu'],
            $dps['description'],
            $dps['duree_forfaitaire_heures'],
            $dps['mineurs_autorises'],
            $dps['actif'],
            $dps['ordre_affichage']
        ]);

        $new_dps_id = $pdo->lastInsertId();

        // Dupliquer les postes de ce DPS
        $postes = db_fetch_all("SELECT * FROM fdb_postes WHERE dps_id = ?", [$dps['id']]);

        foreach ($postes as $poste) {
            db_execute("
                INSERT INTO fdb_postes (dps_id, nom, secteur, compétence_requise_id,
                    ordre_affichage, necessite_permis_vps, necessite_volontaire_vac,
                    véhicule_associe, description)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $new_dps_id,
                $poste['nom'],
                $poste['secteur'],
                $poste['compétence_requise_id'],
                $poste['ordre_affichage'],
                $poste['necessite_permis_vps'],
                $poste['necessite_volontaire_vac'],
                $poste['véhicule_associe'],
                $poste['description']
            ]);
        }

        $nb_dps++;
    }

    // Logger l'action
    fdb_logAction('duplicate', 'fdb_editions', $target_edition_id,
        "Duplication de {$nb_dps} DPS depuis l'édition {$source['annee']}");

    return $nb_dps;
}

// ============================================================
// GESTION DES BENEVOLES
// ============================================================

/**
 * Recupere un bénévole par son ID avec ses compétences
 */
function fdb_getBénévole($id) {
    return db_fetch_one("SELECT * FROM v_fdb_benevoles_complet WHERE id = ?", [$id]);
}

/**
 * Recupere tous les bénévoles actifs d'une edition
 */
function fdb_getBénévoles($edition_id = null, $filters = []) {
    $sql = "SELECT * FROM v_fdb_benevoles_complet WHERE actif = 1";
    $params = [];

    // Filtre par edition (obligatoire pour la nouvelle logique)
    if ($edition_id) {
        $sql .= " AND edition_id = ?";
        $params[] = $edition_id;
    }

    if (!empty($filters['département'])) {
        $sql .= " AND departement_code = ?";
        $params[] = $filters['département'];
    }

    if (!empty($filters['compétence'])) {
        $sql .= " AND compétences_codes LIKE ?";
        $params[] = '%' . $filters['compétence'] . '%';
    }

    if (isset($filters['volontaire_vac']) && $filters['volontaire_vac']) {
        $sql .= " AND volontaire_vac = 1";
    }

    $sql .= " ORDER BY nom, prenom";

    return db_fetch_all($sql, $params);
}

/**
 * Recupere les compétences d'un bénévole
 */
function fdb_getCompétencesBénévole($benevole_id) {
    return db_fetch_all("
        SELECT c.*
        FROM fdb_benevole_competences bc
        JOIN fdb_competences c ON bc.competence_id = c.id
        WHERE bc.benevole_id = ?
        ORDER BY c.ordre_affichage
    ", [$benevole_id]);
}

/**
 * Verifie si un bénévole est mineur a une date donnee
 */
function fdb_estMineur($date_naissance, $date_reference = null) {
    if (!$date_naissance) return false;

    $date_ref = $date_reference ? new DateTime($date_reference) : new DateTime();
    $naissance = new DateTime($date_naissance);
    $age = $naissance->diff($date_ref)->y;

    return $age < 18;
}

/**
 * Calcule l'age d'un bénévole
 */
function fdb_calculerAge($date_naissance, $date_reference = null) {
    if (!$date_naissance) return null;

    $date_ref = $date_reference ? new DateTime($date_reference) : new DateTime();
    $naissance = new DateTime($date_naissance);

    return $naissance->diff($date_ref)->y;
}

// ============================================================
// GESTION DES COMPETENCES
// ============================================================

/**
 * Recupere toutes les compétences
 */
function fdb_getCompétences() {
    return db_fetch_all("SELECT * FROM fdb_competences ORDER BY ordre_affichage");
}

/**
 * Recupere une compétence par son code
 */
function fdb_getCompétenceByCode($code) {
    return db_fetch_one("SELECT * FROM fdb_competences WHERE code = ?", [$code]);
}

/**
 * Verifie si une compétence A peut remplacer une compétence B (hierarchie)
 * Retourne true si la compétence A est de niveau egal ou superieur a B
 */
function fdb_compétencePeutRemplacer($competence_a, $competence_b) {
    $hierarchie = FDB_HIERARCHIE_COMPETENCES;

    // Si B n'est pas dans la hierarchie (specialite), A doit etre exactement B
    if (!isset($hierarchie[$competence_b])) {
        return $competence_a === $competence_b;
    }

    // Si A n'est pas dans la hierarchie, il ne peut pas remplacer B
    if (!isset($hierarchie[$competence_a])) {
        return false;
    }

    // A peut remplacer B si son niveau est inferieur ou egal (plus petit = plus haut)
    return $hierarchie[$competence_a] <= $hierarchie[$competence_b];
}

/**
 * Verifie si un bénévole a la compétence requise pour un poste
 */
function fdb_bénévoleACompétenceRequise($benevole_id, $competence_requise_code) {
    if (!$competence_requise_code) return true;

    $competences = fdb_getCompétencesBénévole($benevole_id);

    foreach ($competences as $comp) {
        if (fdb_compétencePeutRemplacer($comp['code'], $competence_requise_code)) {
            return true;
        }
    }

    return false;
}

// ============================================================
// GESTION DES DPS
// ============================================================

/**
 * Recupere un DPS par son ID avec statistiques
 */
function fdb_getDps($id) {
    return db_fetch_one("SELECT * FROM v_fdb_dps_stats WHERE id = ?", [$id]);
}

/**
 * Recupere les DPS d'une edition
 */
function fdb_getDpsParEdition($edition_id, $type = null) {
    $sql = "SELECT * FROM v_fdb_dps_stats WHERE edition_id = ?";
    $params = [$edition_id];

    if ($type) {
        $sql .= " AND type = ?";
        $params[] = $type;
    }

    $sql .= " ORDER BY date, heure_debut";

    return db_fetch_all($sql, $params);
}

/**
 * Recupere les postes d'un DPS
 */
function fdb_getPostesDps($dps_id) {
    return db_fetch_all("
        SELECT p.*, c.code AS compétence_code, c.libelle AS compétence_libelle,
               a.id AS affectation_id, a.benevole_id,
               b.nom AS bénévole_nom, b.prenom AS bénévole_prenom, b.departement_code
        FROM fdb_postes p
        LEFT JOIN fdb_competences c ON p.compétence_requise_id = c.id
        LEFT JOIN fdb_affectations a ON p.id = a.poste_id
        LEFT JOIN fdb_benevoles b ON a.benevole_id = b.id
        WHERE p.dps_id = ?
        ORDER BY p.ordre_affichage, p.secteur, p.nom
    ", [$dps_id]);
}

/**
 * Recupere la duree forfaitaire d'un DPS selon sa catégorie
 */
function fdb_getDureeForfaitaire($categorie, $type = 'JOUR') {
    $durees = FDB_DUREES_FORFAITAIRES;

    // Mapping des catégories vers les cles de durees
    $mapping = [
        'Courses de vaches' => 'COURSES_VACHES',
        'Karrikaldi' => 'KARRIKALDI',
        'Roi Leon' => 'ROI_LEON',
        'Ouverture' => 'OUVERTURE',
        'Defile' => 'DEFILE',
        'Journee des enfants' => 'JOURNEE_ENFANTS',
        'Logistique' => 'LOGISTIQUE_JOUR'
    ];

    if ($type === 'NUIT') {
        return $durees['NUIT'];
    }

    if (isset($mapping[$categorie])) {
        return $durees[$mapping[$categorie]];
    }

    return $durees['JOUR_STANDARD'];
}

// ============================================================
// GESTION DES AFFECTATIONS
// ============================================================

/**
 * Affecte un bénévole a un poste
 */
function fdb_affecterBénévole($poste_id, $benevole_id, $user_id = null, $notes = null) {
    // Supprimer l'ancienne affectation si elle existe
    db_execute("DELETE FROM fdb_affectations WHERE poste_id = ?", [$poste_id]);

    // Creer la nouvelle affectation
    return db_insert('fdb_affectations', [
        'poste_id' => $poste_id,
        'benevole_id' => $benevole_id,
        'affecte_par_user_id' => $user_id,
        'notes' => $notes,
        'date_affectation' => date('Y-m-d H:i:s')
    ]);
}

/**
 * Supprime une affectation
 */
function fdb_supprimerAffectation($affectation_id) {
    return db_execute("DELETE FROM fdb_affectations WHERE id = ?", [$affectation_id]);
}

/**
 * Recupere les affectations d'un bénévole pour une edition
 */
function fdb_getAffectationsBénévole($benevole_id, $edition_id = null) {
    $sql = "SELECT * FROM v_fdb_affectations_bénévole WHERE benevole_id = ?";
    $params = [$benevole_id];

    if ($edition_id) {
        $sql .= " AND dps_id IN (SELECT id FROM fdb_dps WHERE edition_id = ?)";
        $params[] = $edition_id;
    }

    return db_fetch_all($sql, $params);
}

// ============================================================
// VERIFICATIONS ET ALERTES
// ============================================================

/**
 * Verifie les contraintes pour une affectation
 * Retourne un tableau d'alertes (vide si tout est OK)
 */
function fdb_vérifierContraintesAffectation($benevole_id, $poste_id) {
    $alertes = [];

    // Récupérer les infos
    $benevole = fdb_getBénévole($benevole_id);
    $poste = db_fetch_one("
        SELECT p.*, d.type AS dps_type, d.date AS dps_date, d.mineurs_autorises,
               c.code AS compétence_code
        FROM fdb_postes p
        JOIN fdb_dps d ON p.dps_id = d.id
        LEFT JOIN fdb_competences c ON p.compétence_requise_id = c.id
        WHERE p.id = ?
    ", [$poste_id]);

    if (!$benevole || !$poste) {
        return ['Bénévole ou poste introuvable'];
    }

    // 1. Vérifier compétence
    if ($poste['compétence_code'] && !fdb_bénévoleACompétenceRequise($benevole_id, $poste['compétence_code'])) {
        $alertes[] = "Compétence insuffisante (requise: {$poste['compétence_code']})";
    }

    // 2. Vérifier mineur sur DPS nuit
    if ($benevole['est_mineur'] && $poste['dps_type'] === 'NUIT') {
        $alertes[] = "Mineur interdit sur DPS de nuit";
    }

    // 3. Vérifier mineur si non autorise sur ce DPS
    if ($benevole['est_mineur'] && !$poste['mineurs_autorises']) {
        $alertes[] = "Mineurs non autorisés sur ce DPS";
    }

    // 4. Vérifier permis VPS pour chauffeur
    if ($poste['necessite_permis_vps']) {
        $competences = explode(', ', $benevole['compétences_codes'] ?? '');
        if (!in_array('P.VPS', $competences)) {
            $alertes[] = "Permis VPS requis";
        }
    }

    // 5. Vérifier volontaire arene vaches
    if ($poste['necessite_volontaire_vac'] && !$benevole['volontaire_vac']) {
        $alertes[] = "Volontaire arène vaches requis";
    }

    return $alertes;
}

/**
 * Verifie le temps de repos entre deux DPS pour un bénévole
 */
function fdb_vérifierRepos($benevole_id, $dps_id, $min_heures = 6) {
    $dps = fdb_getDps($dps_id);
    if (!$dps) return true;

    $dps_debut = new DateTime($dps['date'] . ' ' . $dps['heure_debut']);
    $dps_fin = new DateTime($dps['date'] . ' ' . $dps['heure_fin']);

    // Si fin < debut, c'est un DPS qui passe minuit
    if ($dps_fin < $dps_debut) {
        $dps_fin->modify('+1 day');
    }

    // Chercher les autres affectations du bénévole
    $affectations = db_fetch_all("
        SELECT d.date, d.heure_debut, d.heure_fin
        FROM fdb_affectations a
        JOIN fdb_postes p ON a.poste_id = p.id
        JOIN fdb_dps d ON p.dps_id = d.id
        WHERE a.benevole_id = ? AND d.id != ?
    ", [$benevole_id, $dps_id]);

    foreach ($affectations as $aff) {
        $aff_debut = new DateTime($aff['date'] . ' ' . $aff['heure_debut']);
        $aff_fin = new DateTime($aff['date'] . ' ' . $aff['heure_fin']);

        if ($aff_fin < $aff_debut) {
            $aff_fin->modify('+1 day');
        }

        // Calculer l'ecart
        $diff1 = $dps_debut->diff($aff_fin);
        $diff2 = $aff_debut->diff($dps_fin);

        $heures1 = ($diff1->days * 24) + $diff1->h + ($diff1->i / 60);
        $heures2 = ($diff2->days * 24) + $diff2->h + ($diff2->i / 60);

        // Prendre le minimum positif
        $ecart = min(
            $diff1->invert ? PHP_INT_MAX : $heures1,
            $diff2->invert ? PHP_INT_MAX : $heures2
        );

        if ($ecart < $min_heures && $ecart >= 0) {
            return false;
        }
    }

    return true;
}

// ============================================================
// STATISTIQUES
// ============================================================

/**
 * Statistiques globales d'une edition
 */
function fdb_getStatistiquesEdition($edition_id) {
    $stats = [];

    // Nombre de bénévoles
    $stats['nb_bénévoles'] = db_fetch_single("
        SELECT COUNT(DISTINCT b.id)
        FROM fdb_benevoles b
        JOIN fdb_benevole_competences bc ON b.id = bc.benevole_id
        WHERE b.actif = 1
    ") ?: 0;

    // Nombre de départements
    $stats['nb_départements'] = db_fetch_single("
        SELECT COUNT(DISTINCT departement_code)
        FROM fdb_benevoles
        WHERE actif = 1 AND departement_code IS NOT NULL
    ") ?: 0;

    // Nombre de DPS
    $stats['nb_dps'] = db_fetch_single("
        SELECT COUNT(*) FROM fdb_dps WHERE edition_id = ? AND actif = 1
    ", [$edition_id]) ?: 0;

    // Postes pourvu / total
    $postes = db_fetch_one("
        SELECT
            COUNT(p.id) AS total_postes,
            COUNT(a.id) AS postes_pourvus
        FROM fdb_dps d
        JOIN fdb_postes p ON d.id = p.dps_id
        LEFT JOIN fdb_affectations a ON p.id = a.poste_id
        WHERE d.edition_id = ? AND d.actif = 1
    ", [$edition_id]);

    $stats['total_postes'] = $postes['total_postes'] ?: 0;
    $stats['postes_pourvus'] = $postes['postes_pourvus'] ?: 0;
    $stats['postes_vides'] = $stats['total_postes'] - $stats['postes_pourvus'];
    $stats['taux_remplissage'] = $stats['total_postes'] > 0
        ? round($stats['postes_pourvus'] * 100 / $stats['total_postes'], 1)
        : 0;

    // Inscriptions en attente
    $stats['inscriptions_attente'] = db_fetch_single("
        SELECT COUNT(*) FROM fdb_inscriptions
        WHERE edition_id = ? AND statut = 'EN_ATTENTE'
    ", [$edition_id]) ?: 0;

    return $stats;
}

/**
 * Calcul des heures et remboursements pour un département
 */
function fdb_calculerRemboursementDépartement($departement_code, $edition_id) {
    $edition = fdb_getEdition($edition_id);
    if (!$edition) return null;

    $dept = db_fetch_one("SELECT * FROM fdb_departements WHERE code = ?", [$departement_code]);
    if (!$dept) return null;

    // Total heures IS
    $heures = db_fetch_single("
        SELECT COALESCE(SUM(d.duree_forfaitaire_heures), 0)
        FROM fdb_affectations a
        JOIN fdb_benevoles b ON a.benevole_id = b.id
        JOIN fdb_postes p ON a.poste_id = p.id
        JOIN fdb_dps d ON p.dps_id = d.id
        WHERE b.departement_code = ? AND d.edition_id = ?
    ", [$departement_code, $edition_id]) ?: 0;

    // Jours véhicules
    $vehicules = db_fetch_one("
        SELECT
            SUM(CASE WHEN v.type IN ('VPS', 'VPSP') THEN 1 ELSE 0 END) AS jours_vps,
            SUM(CASE WHEN v.type = 'VTP' THEN 1 ELSE 0 END) AS jours_vtp,
            SUM(CASE WHEN v.type = 'VL' THEN 1 ELSE 0 END) AS jours_vl
        FROM fdb_véhicule_dps vd
        JOIN fdb_vehicules v ON vd.véhicule_id = v.id
        JOIN fdb_dps d ON vd.dps_id = d.id
        WHERE v.departement_code = ? AND d.edition_id = ?
    ", [$departement_code, $edition_id]);

    $jours_vps = $vehicules['jours_vps'] ?: 0;
    $jours_vtp = $vehicules['jours_vtp'] ?: 0;
    $jours_vl = $vehicules['jours_vl'] ?: 0;

    // Calculs
    $montant_heures = $heures * $edition['tarif_heure_is'];
    $montant_vps = $jours_vps * $edition['tarif_jour_vps'];
    $montant_vtp = $jours_vtp * $edition['tarif_jour_vtp'];
    $montant_vl = $jours_vl * $edition['tarif_jour_vl'];

    // Kilometres
    $km_aller_retour = $dept['km_aller'] * 2;
    $km_locaux = ($jours_vps * $edition['km_locaux_vps_jour']) + ($jours_vtp * $edition['km_locaux_vtp_jour']);
    $km_total = $km_aller_retour + $km_locaux;
    $montant_km = $km_total * $edition['tarif_km'];

    return [
        'département' => $dept,
        'heures_is' => $heures,
        'montant_heures' => $montant_heures,
        'jours_vps' => $jours_vps,
        'jours_vtp' => $jours_vtp,
        'jours_vl' => $jours_vl,
        'montant_vps' => $montant_vps,
        'montant_vtp' => $montant_vtp,
        'montant_vl' => $montant_vl,
        'km_aller_retour' => $km_aller_retour,
        'km_locaux' => $km_locaux,
        'km_total' => $km_total,
        'montant_km' => $montant_km,
        'total' => $montant_heures + $montant_vps + $montant_vtp + $montant_vl + $montant_km
    ];
}

// ============================================================
// FORMATAGE ET AFFICHAGE
// ============================================================

/**
 * Formate un montant en euros
 */
function fdb_formatMontant($montant) {
    return number_format($montant, 2, ',', ' ') . ' EUR';
}

/**
 * Formate une date en francais
 */
function fdb_formatDateFr($date, $avec_jour = false) {
    if (!$date) return '';

    $jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
    $mois = ['', 'janvier', 'fevrier', 'mars', 'avril', 'mai', 'juin',
             'juillet', 'aout', 'septembre', 'octobre', 'novembre', 'decembre'];

    $timestamp = strtotime($date);
    $jour_num = date('w', $timestamp);
    $jour = date('j', $timestamp);
    $mois_num = (int)date('n', $timestamp);
    $annee = date('Y', $timestamp);

    if ($avec_jour) {
        return $jours[$jour_num] . ' ' . $jour . ' ' . $mois[$mois_num] . ' ' . $annee;
    }

    return $jour . '/' . sprintf('%02d', $mois_num) . '/' . $annee;
}

/**
 * Formate une heure
 */
function fdb_formatHeure($heure) {
    if (!$heure) return '';
    return substr($heure, 0, 5);
}

/**
 * Badge HTML pour le type de DPS
 */
function fdb_getBadgeTypeDps($type) {
    $classes = [
        'NUIT' => 'fdb-badge fdb-badge-primary',
        'JOUR' => 'fdb-badge fdb-badge-warning'
    ];

    $class = $classes[$type] ?? 'fdb-badge fdb-badge-secondary';
    return '<span class="' . $class . '">' . h($type) . '</span>';
}

/**
 * Badge HTML pour le statut d'inscription
 */
function fdb_getBadgeStatutInscription($statut) {
    $classes = [
        'EN_ATTENTE' => 'fdb-badge fdb-badge-warning',
        'VALIDEE' => 'fdb-badge fdb-badge-success',
        'REFUSEE' => 'fdb-badge fdb-badge-danger'
    ];

    $labels = [
        'EN_ATTENTE' => 'En attente',
        'VALIDEE' => 'Validee',
        'REFUSEE' => 'Refusee'
    ];

    $class = $classes[$statut] ?? 'fdb-badge fdb-badge-secondary';
    $label = $labels[$statut] ?? $statut;

    return '<span class="' . $class . '">' . h($label) . '</span>';
}

// ============================================================
// LOGGING
// ============================================================

/**
 * Enregistre une action dans le journal
 */
function fdb_logAction($action, $table, $record_id, $details = null) {
    $user = get_current_user_data();

    return db_insert('fdb_logs', [
        'user_id' => $user ? $user['id'] : null,
        'action' => $action,
        'table_name' => $table,
        'record_id' => $record_id,
        'details' => $details,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        'created_at' => date('Y-m-d H:i:s')
    ]);
}
