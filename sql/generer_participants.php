<?php
/**
 * Génère les participants depuis les données existantes :
 * - PC64 : membres ayant répondu au formulaire de disponibilités
 * - Renforts : départements extérieurs dont la pré-inscription a été validée
 */

require_once dirname(__DIR__) . '/includes/auth.php';

echo "<h1>Génération des Participants</h1>";

try {
    $pdo = db_connect();

    // Vérifier que les tables existent
    $tables_check = $pdo->query("SHOW TABLES LIKE 'fdb_participants'")->fetch();
    if (!$tables_check) {
        echo "<p style='color: orange;'>Les tables n'existent pas encore. <a href='create_participants.php'>Créer les tables d'abord</a></p>";
        exit;
    }

    // Récupérer l'édition active
    $edition = db_fetch("SELECT * FROM fdb_editions WHERE statut = 'active' LIMIT 1");
    if (!$edition) {
        $edition = db_fetch("SELECT * FROM fdb_editions ORDER BY annee DESC LIMIT 1");
    }

    if (!$edition) {
        echo "<p style='color: red;'>Aucune édition trouvée.</p>";
        exit;
    }

    $edition_id = $edition['id'];
    echo "<p>Édition : <strong>" . $edition['annee'] . "</strong></p>";

    $total_pc64 = 0;
    $total_renforts = 0;
    $skipped = 0;

    // =========================================================================
    // 1. PARTICIPANTS PC64 (membres ayant répondu au formulaire)
    // =========================================================================
    echo "<h2>1. Membres PC64 ayant répondu au formulaire</h2>";

    // Récupérer les répondants uniques
    $repondants = db_fetch_all("
        SELECT DISTINCT b.id, b.nom, b.prenom, b.email, b.telephone, b.date_naissance, b.antenne
        FROM fdb_benevoles b
        INNER JOIN fdb_formulaire_reponses r ON r.benevole_id = b.id AND r.edition_id = ?
        WHERE b.edition_id = ? AND b.actif = 1 AND b.departement_code = '64'
    ", [$edition_id, $edition_id]);

    echo "<p>Répondants trouvés : <strong>" . count($repondants) . "</strong></p>";

    if (!empty($repondants)) {
        // Récupérer les questions pour extraire les disponibilités
        $questions = db_fetch_all("
            SELECT q.id, q.titre, c.id as choix_id, c.libelle
            FROM fdb_questions q
            JOIN fdb_choix c ON c.question_id = q.id
            WHERE q.edition_id = ? AND q.actif = 1 AND c.actif = 1
            ORDER BY q.ordre, c.ordre
        ", [$edition_id]);

        // Mapper les choix de disponibilités
        $dispo_map = [];
        foreach ($questions as $q) {
            $libelle_lower = mb_strtolower($q['libelle']);
            if (strpos($libelle_lower, 'mercredi') !== false) {
                $dispo_map[$q['choix_id']] = 'mercredi';
            } elseif (strpos($libelle_lower, 'jeudi') !== false) {
                $dispo_map[$q['choix_id']] = 'jeudi';
            } elseif (strpos($libelle_lower, 'vendredi') !== false) {
                $dispo_map[$q['choix_id']] = 'vendredi';
            } elseif (strpos($libelle_lower, 'samedi') !== false) {
                $dispo_map[$q['choix_id']] = 'samedi';
            } elseif (strpos($libelle_lower, 'dimanche') !== false) {
                $dispo_map[$q['choix_id']] = 'dimanche';
            }
        }

        echo "<ul>";
        foreach ($repondants as $r) {
            // Vérifier si déjà créé
            $existing = db_fetch("
                SELECT id FROM fdb_participants
                WHERE edition_id = ? AND source_type = 'pc64' AND source_benevole_id = ?
            ", [$edition_id, $r['id']]);

            if ($existing) {
                echo "<li style='color: gray;'>" . htmlspecialchars($r['prenom'] . ' ' . $r['nom']) . " - déjà existant</li>";
                $skipped++;
                continue;
            }

            // Récupérer les réponses de ce bénévole
            $reponses = db_fetch_all("
                SELECT choix_id FROM fdb_formulaire_reponses
                WHERE edition_id = ? AND benevole_id = ? AND choix_id IS NOT NULL
            ", [$edition_id, $r['id']]);

            $dispos = [
                'mercredi' => 0,
                'jeudi' => 0,
                'vendredi' => 0,
                'samedi' => 0,
                'dimanche' => 0
            ];

            foreach ($reponses as $rep) {
                if (isset($dispo_map[$rep['choix_id']])) {
                    $dispos[$dispo_map[$rep['choix_id']]] = 1;
                }
            }

            // Créer le participant
            db_execute("
                INSERT INTO fdb_participants (
                    edition_id, source_type, source_benevole_id, departement, antenne,
                    nom, prenom, date_naissance, email, telephone,
                    dispo_mercredi, dispo_jeudi, dispo_vendredi, dispo_samedi, dispo_dimanche
                ) VALUES (?, 'pc64', ?, '64', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $edition_id,
                $r['id'],
                $r['antenne'],
                $r['nom'],
                $r['prenom'],
                $r['date_naissance'],
                $r['email'],
                $r['telephone'],
                $dispos['mercredi'],
                $dispos['jeudi'],
                $dispos['vendredi'],
                $dispos['samedi'],
                $dispos['dimanche']
            ]);

            echo "<li style='color: green;'>" . htmlspecialchars($r['prenom'] . ' ' . $r['nom']) . " - créé</li>";
            $total_pc64++;
        }
        echo "</ul>";
    }

    // =========================================================================
    // 2. PARTICIPANTS RENFORTS (départements extérieurs validés)
    // =========================================================================
    echo "<h2>2. Renforts extérieurs validés</h2>";

    $renforts = db_fetch_all("
        SELECT r.*, d.nom as departement_nom
        FROM fdb_renforts r
        LEFT JOIN fdb_departements d ON d.code = r.departement
        WHERE r.edition_id = ? AND r.statut = 'valide'
    ", [$edition_id]);

    echo "<p>Renforts validés : <strong>" . count($renforts) . "</strong></p>";

    foreach ($renforts as $renfort) {
        echo "<h3>Département " . htmlspecialchars($renfort['departement']) . " - " . htmlspecialchars($renfort['departement_nom']) . "</h3>";

        // Récupérer les IS de ce renfort
        $is_list = db_fetch_all("SELECT * FROM fdb_renforts_is WHERE renfort_id = ? ORDER BY ordre", [$renfort['id']]);

        echo "<ul>";
        foreach ($is_list as $is) {
            // Vérifier si déjà créé
            $existing = db_fetch("
                SELECT id FROM fdb_participants
                WHERE edition_id = ? AND source_type = 'renfort' AND source_renfort_is_id = ?
            ", [$edition_id, $is['id']]);

            if ($existing) {
                echo "<li style='color: gray;'>" . htmlspecialchars($is['prenom'] . ' ' . $is['nom']) . " - déjà existant</li>";
                $skipped++;
                continue;
            }

            // Récupérer les disponibilités
            $dispos_db = db_fetch_all("
                SELECT jour, disponible FROM fdb_renforts_disponibilites
                WHERE renfort_is_id = ?
            ", [$is['id']]);

            $dispos = [
                'mercredi' => 0,
                'jeudi' => 0,
                'vendredi' => 0,
                'samedi' => 0,
                'dimanche' => 0
            ];

            foreach ($dispos_db as $d) {
                if (isset($dispos[$d['jour']])) {
                    $dispos[$d['jour']] = $d['disponible'] ? 1 : 0;
                }
            }

            // Créer le participant
            db_execute("
                INSERT INTO fdb_participants (
                    edition_id, source_type, source_renfort_id, source_renfort_is_id, departement,
                    nom, prenom, email, telephone,
                    est_chef_detachement, volontaire_vac,
                    dispo_mercredi, dispo_jeudi, dispo_vendredi, dispo_samedi, dispo_dimanche
                ) VALUES (?, 'renfort', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $edition_id,
                $renfort['id'],
                $is['id'],
                $renfort['departement'],
                $is['nom'],
                $is['prenom'],
                $is['email'] ?? null,
                $is['telephone'] ?? null,
                $is['ordre'] === 1 ? 1 : 0,
                $is['volontaire_arene'] ? 1 : 0,
                $dispos['mercredi'],
                $dispos['jeudi'],
                $dispos['vendredi'],
                $dispos['samedi'],
                $dispos['dimanche']
            ]);

            echo "<li style='color: green;'>" . htmlspecialchars($is['prenom'] . ' ' . $is['nom']) . " - créé</li>";
            $total_renforts++;
        }
        echo "</ul>";
    }

    // =========================================================================
    // RÉSUMÉ
    // =========================================================================
    echo "<hr>";
    echo "<h2>Résumé</h2>";
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr><td>Participants PC64 créés</td><td><strong>$total_pc64</strong></td></tr>";
    echo "<tr><td>Participants Renforts créés</td><td><strong>$total_renforts</strong></td></tr>";
    echo "<tr><td>Total créés</td><td><strong>" . ($total_pc64 + $total_renforts) . "</strong></td></tr>";
    echo "<tr><td>Déjà existants (ignorés)</td><td>$skipped</td></tr>";
    echo "</table>";

    echo "<p style='margin-top: 20px;'><a href='../participants/' style='padding: 10px 20px; background: #0066cc; color: white; text-decoration: none; border-radius: 6px;'>Voir la liste des participants</a></p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>Erreur : " . htmlspecialchars($e->getMessage()) . "</p>";
}
