<?php
/**
 * FDB - Fetes de Bayonne - Validation d'une Inscription
 * Cree automatiquement les benevoles et vehicules
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash("Vous n'avez pas la permission de valider les inscriptions.", 'error');
    header('Location: ' . fdb_base_url() . '/inscriptions/');
    exit;
}

$edition = fdb_require_edition();
$base_url = fdb_base_url();
$user = fdb_get_current_user();

// Recuperer l'inscription
$inscription_id = (int)($_GET['id'] ?? 0);
$inscription = db_fetch_one("
    SELECT * FROM fdb_inscriptions
    WHERE id = ? AND edition_id = ? AND statut = 'EN_ATTENTE'
", [$inscription_id, $edition['id']]);

if (!$inscription) {
    fdb_set_flash("Inscription introuvable ou deja traitee.", 'error');
    header('Location: ' . $base_url . '/inscriptions/');
    exit;
}

// Recuperer les benevoles declares
$benevoles_declares = db_fetch_all("
    SELECT * FROM fdb_inscription_benevoles WHERE inscription_id = ?
", [$inscription_id]);

try {
    global $pdo;
    $pdo->beginTransaction();

    // 1. Creer les benevoles
    $nb_benevoles_crees = 0;
    foreach ($benevoles_declares as $bd) {
        // Verifier si le benevole existe deja (meme nom/prenom dans cette edition)
        $existing = db_fetch_one("
            SELECT id FROM fdb_benevoles
            WHERE nom = ? AND prenom = ? AND departement_code = ?
        ", [$bd['nom'], $bd['prenom'], $inscription['departement_code']]);

        if ($existing) {
            $benevole_id = $existing['id'];
        } else {
            // Creer le benevole
            $benevole_id = db_insert('fdb_benevoles', [
                'nom' => $bd['nom'],
                'prenom' => $bd['prenom'],
                'departement_code' => $inscription['departement_code'],
                'volontaire_vac' => $bd['volontaire_vac'],
                'actif' => 1,
                'notes' => 'Inscrit via formulaire renforts ' . $edition['annee'],
                'created_at' => date('Y-m-d H:i:s')
            ]);
            $nb_benevoles_crees++;
        }

        // Mettre a jour le lien dans inscription_benevoles
        db_execute("
            UPDATE fdb_inscription_benevoles SET benevole_id = ? WHERE id = ?
        ", [$benevole_id, $bd['id']]);
    }

    // 2. Creer les vehicules si declares
    $nb_vehicules_crees = 0;

    // VPS
    for ($i = 0; $i < $inscription['nb_vps']; $i++) {
        db_insert('fdb_vehicules', [
            'departement_code' => $inscription['departement_code'],
            'type' => 'VPS',
            'indicatif' => $inscription['departement_code'] . '-VPS-' . ($i + 1),
            'actif' => 1,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        $nb_vehicules_crees++;
    }

    // VTP
    for ($i = 0; $i < $inscription['nb_vtp']; $i++) {
        db_insert('fdb_vehicules', [
            'departement_code' => $inscription['departement_code'],
            'type' => 'VTP',
            'indicatif' => $inscription['departement_code'] . '-VTP-' . ($i + 1),
            'actif' => 1,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        $nb_vehicules_crees++;
    }

    // 3. Mettre a jour l'inscription
    db_execute("
        UPDATE fdb_inscriptions
        SET statut = 'VALIDEE',
            validee_par_user_id = ?,
            date_validation = NOW()
        WHERE id = ?
    ", [$user['id'], $inscription_id]);

    // 4. Logger l'action
    fdb_logAction('validation', 'fdb_inscriptions', $inscription_id,
        "Validation inscription {$inscription['departement_code']} - {$nb_benevoles_crees} benevoles crees, {$nb_vehicules_crees} vehicules crees");

    $pdo->commit();

    fdb_set_flash(
        "Inscription validee ! {$nb_benevoles_crees} benevole(s) et {$nb_vehicules_crees} vehicule(s) crees.",
        'success'
    );

} catch (Exception $e) {
    $pdo->rollBack();
    fdb_set_flash("Erreur lors de la validation : " . $e->getMessage(), 'error');
}

header('Location: ' . $base_url . '/inscriptions/voir.php?id=' . $inscription_id);
exit;
