<?php
/**
 * Génère les fiches bénévoles à partir des renforts déjà validés
 */

require_once dirname(__DIR__) . '/includes/auth.php';

echo "<h1>Génération des bénévoles depuis les renforts validés</h1>";

try {
    $pdo = db_connect();

    // Vérifier que les tables existent
    $tables = $pdo->query("SHOW TABLES LIKE 'fdb_benevoles'")->fetchAll();
    if (empty($tables)) {
        echo "<p style='color: orange;'>⚠️ Les tables n'existent pas encore. <a href='create_benevoles.php'>Créer les tables d'abord</a></p>";
        exit;
    }

    // Récupérer l'édition active
    $edition = db_fetch("SELECT * FROM fdb_editions WHERE statut = 'active' LIMIT 1");
    if (!$edition) {
        $edition = db_fetch("SELECT * FROM fdb_editions ORDER BY annee DESC LIMIT 1");
    }

    if (!$edition) {
        echo "<p style='color: red;'>❌ Aucune édition trouvée.</p>";
        exit;
    }

    echo "<p>Édition : <strong>" . $edition['annee'] . "</strong></p>";

    // Récupérer tous les renforts validés
    $renforts = db_fetch_all("
        SELECT r.*, d.nom as departement_nom
        FROM fdb_renforts r
        LEFT JOIN fdb_departements d ON d.code = r.departement
        WHERE r.edition_id = ? AND r.statut = 'valide'
    ", [$edition['id']]);

    echo "<p>Renforts validés trouvés : <strong>" . count($renforts) . "</strong></p>";

    if (empty($renforts)) {
        echo "<p style='color: orange;'>⚠️ Aucun renfort validé à traiter.</p>";
        exit;
    }

    $total_created = 0;
    $total_skipped = 0;

    foreach ($renforts as $renfort) {
        echo "<h3>Département " . htmlspecialchars($renfort['departement']) . " - " . htmlspecialchars($renfort['departement_nom']) . "</h3>";

        // Récupérer tous les IS de ce renfort
        $is_list = db_fetch_all("SELECT * FROM fdb_renforts_is WHERE renfort_id = ? ORDER BY ordre", [$renfort['id']]);

        echo "<ul>";
        foreach ($is_list as $is) {
            // Vérifier si le bénévole existe déjà
            $existing = db_fetch("SELECT id FROM fdb_benevoles WHERE renfort_is_id = ?", [$is['id']]);

            if ($existing) {
                echo "<li style='color: gray;'>⏭️ " . htmlspecialchars($is['prenom'] . ' ' . $is['nom']) . " - déjà existant</li>";
                $total_skipped++;
                continue;
            }

            // Récupérer les disponibilités
            $dispos = db_fetch_all("SELECT jour, disponible FROM fdb_renforts_disponibilites WHERE renfort_is_id = ?", [$is['id']]);
            $dispo_map = [];
            foreach ($dispos as $d) {
                $dispo_map[$d['jour']] = $d['disponible'];
            }

            // Créer le bénévole
            db_execute("
                INSERT INTO fdb_benevoles (
                    edition_id, renfort_id, renfort_is_id, departement,
                    nom, prenom, volontaire_vac, est_chef_detachement,
                    dispo_mercredi, dispo_jeudi, dispo_vendredi, dispo_samedi, dispo_dimanche
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $edition['id'],
                $renfort['id'],
                $is['id'],
                $renfort['departement'],
                $is['nom'],
                $is['prenom'],
                $is['volontaire_arene'] ? 1 : 0,
                $is['ordre'] === 1 ? 1 : 0,
                !empty($dispo_map['mercredi']) ? 1 : 0,
                !empty($dispo_map['jeudi']) ? 1 : 0,
                !empty($dispo_map['vendredi']) ? 1 : 0,
                !empty($dispo_map['samedi']) ? 1 : 0,
                !empty($dispo_map['dimanche']) ? 1 : 0
            ]);

            echo "<li style='color: green;'>✅ " . htmlspecialchars($is['prenom'] . ' ' . $is['nom']) . " - créé</li>";
            $total_created++;
        }
        echo "</ul>";
    }

    echo "<hr>";
    echo "<h2>Résumé</h2>";
    echo "<p>✅ Bénévoles créés : <strong>$total_created</strong></p>";
    echo "<p>⏭️ Déjà existants (ignorés) : <strong>$total_skipped</strong></p>";

    echo "<p style='margin-top: 20px;'><a href='../benevoles/' style='padding: 10px 20px; background: #0066cc; color: white; text-decoration: none; border-radius: 6px;'>Voir la liste des bénévoles</a></p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ Erreur : " . htmlspecialchars($e->getMessage()) . "</p>";
}
