<?php
/**
 * Script de réparation COMPLÈTE des accents dans tous les fichiers FDB
 * Exécutez ce script sur le serveur: https://www.myprotec.org/fdb/repair_encoding.php
 */

header('Content-Type: text/html; charset=UTF-8');

echo "<h1>Réparation COMPLÈTE des accents FDB</h1>";
echo "<pre>";

// TOUS les fichiers PHP du module FDB
$files_to_fix = [
    // Racine
    'index.php',
    'functions.php',
    'login.php',
    'logout.php',
    // Includes
    'includes/layout.php',
    'includes/auth.php',
    // Bénévoles
    'benevoles/index.php',
    'benevoles/nouveau.php',
    'benevoles/modifier.php',
    'benevoles/voir.php',
    'benevoles/import.php',
    // Disponibilités
    'disponibilites/index.php',
    'disponibilites/admin.php',
    'disponibilites/configurer.php',
    'disponibilites/export.php',
    // Véhicules
    'vehicules/index.php',
    'vehicules/nouveau.php',
    // DPS
    'dps/index.php',
    'dps/nouveau.php',
    'dps/modifier.php',
    'dps/voir.php',
    // Planning
    'planning/index.php',
    'planning/nuits.php',
    'planning/jours.php',
    'planning/affecter.php',
    'planning/api.php',
    // Éditions
    'editions/index.php',
    'editions/nouveau.php',
    'editions/voir.php',
    // Admin
    'admin/users.php',
    'admin/competences.php',
];

// TOUS les remplacements nécessaires
$replacements = [
    // ============ ÉDITION ============
    'Configuration edition' => 'Configuration édition',
    "Changer d'edition" => "Changer d'édition",
    'Aucune edition active' => 'Aucune édition active',
    'Aucune edition selectionnee' => 'Aucune édition sélectionnée',
    'cette edition' => 'cette édition',
    'Edition courante' => 'Édition courante',
    'edition courante' => 'édition courante',
    "l'edition" => "l'édition",
    "L'edition" => "L'édition",
    '>Edition<' => '>Édition<',

    // ============ DÉCONNEXION ============
    'Deconnexion' => 'Déconnexion',
    'deconnexion' => 'déconnexion',

    // ============ BÉNÉVOLE ============
    'Liste des benevoles' => 'Liste des bénévoles',
    'Creer un benevole' => 'Créer un bénévole',
    'Modifier un benevole' => 'Modifier un bénévole',
    'Fiche benevole' => 'Fiche bénévole',
    'Nouveau benevole' => 'Nouveau bénévole',
    'Creer le benevole' => 'Créer le bénévole',
    'Aucun benevole trouve' => 'Aucun bénévole trouvé',
    'benevole avec ce nom' => 'bénévole avec ce nom',
    'Un benevole avec' => 'Un bénévole avec',
    'Un autre benevole' => 'Un autre bénévole',
    'Benevole cree avec succes' => 'Bénévole créé avec succès',
    'Benevole modifie avec succes' => 'Bénévole modifié avec succès',
    'Benevole non trouve' => 'Bénévole non trouvé',
    'Benevole actif' => 'Bénévole actif',
    'Recuperer le benevole' => 'Récupérer le bénévole',
    'Importer des benevoles' => 'Importer des bénévoles',
    'Benevoles ont repondu' => 'Bénévoles ont répondu',
    'Reponses des benevoles' => 'Réponses des bénévoles',
    'Benevole affecte' => 'Bénévole affecté',
    'Benevole ou poste introuvable' => 'Bénévole ou poste introuvable',
    '>Benevoles<' => '>Bénévoles<',
    '</i>Benevoles' => '</i>Bénévoles',
    "'label' => 'Benevoles'" => "'label' => 'Bénévoles'",
    "page_title = 'Benevoles'" => "page_title = 'Bénévoles'",

    // ============ VÉHICULE ============
    'Liste des vehicules' => 'Liste des véhicules',
    'Nouveau vehicule' => 'Nouveau véhicule',
    'Modifier le vehicule' => 'Modifier le véhicule',
    'Aucun vehicule enregistre' => 'Aucun véhicule enregistré',
    'Vehicule enregistre avec succes' => 'Véhicule enregistré avec succès',
    'Vehicule modifie avec succes' => 'Véhicule modifié avec succès',
    'Vehicule supprime avec succes' => 'Véhicule supprimé avec succès',
    '>Vehicules<' => '>Véhicules<',
    '</i>Vehicules' => '</i>Véhicules',
    "'label' => 'Vehicules'" => "'label' => 'Véhicules'",
    "page_title = 'Vehicules'" => "page_title = 'Véhicules'",

    // ============ DÉPARTEMENT ============
    '>Departement<' => '>Département<',
    'prenom et departement' => 'prénom et département',

    // ============ COMPÉTENCE ============
    '>Competence<' => '>Compétence<',
    '>Competences<' => '>Compétences<',
    'Competences actuelles' => 'Compétences actuelles',
    'Competence insuffisante' => 'Compétence insuffisante',
    "'label' => 'Competences'" => "'label' => 'Compétences'",
    "page_title = 'Competences'" => "page_title = 'Compétences'",
    "['label' => 'Competences']" => "['label' => 'Compétences']",

    // ============ CATÉGORIE ============
    '>Categorie<' => '>Catégorie<',
    'Ajouter une categorie' => 'Ajouter une catégorie',
    'Modifier la categorie' => 'Modifier la catégorie',
    'Supprimer la categorie' => 'Supprimer la catégorie',

    // ============ CRÉNEAU ============
    'Ajouter un creneau' => 'Ajouter un créneau',
    'Modifier le creneau' => 'Modifier le créneau',
    'Supprimer le creneau' => 'Supprimer le créneau',
    'Aucun creneau configure' => 'Aucun créneau configuré',
    'Configurer les creneaux' => 'Configurer les créneaux',
    'Statistiques par creneau' => 'Statistiques par créneau',
    'Creneaux configures' => 'Créneaux configurés',
    'Dupliquer les creneaux' => 'Dupliquer les créneaux',

    // ============ PRÉNOM ============
    '>Prenom<' => '>Prénom<',
    'label>Prenom' => 'label>Prénom',
    'Le prenom est obligatoire' => 'Le prénom est obligatoire',
    'Nom, prenom, email' => 'Nom, prénom, email',

    // ============ ÂGE ============
    '>Age<' => '>Âge<',

    // ============ LIBELLÉ ============
    '>Libelle<' => '>Libellé<',

    // ============ RÉPONSE ============
    'Aucune reponse enregistree' => 'Aucune réponse enregistrée',
    'Taux de reponse' => 'Taux de réponse',

    // ============ DISPONIBILITÉ ============
    'Formulaire de disponibilites' => 'Formulaire de disponibilités',
    'Informations complementaires' => 'Informations complémentaires',

    // ============ OPÉRATIONNELLES / MÉDICALES / SPÉCIALITÉS ============
    '>Operationnelles<' => '>Opérationnelles<',
    '>Medicales<' => '>Médicales<',
    '>Specialites<' => '>Spécialités<',

    // ============ STATISTIQUES ============
    'Statistiques generales' => 'Statistiques générales',

    // ============ DIVERS ============
    'Acces refuse' => 'Accès refusé',
    'Acces direct interdit' => 'Accès direct interdit',
    'Volontaire equipe' => 'Volontaire équipe',
    'Volontaire arene' => 'Volontaire arène',
    'Valeurs par defaut' => 'Valeurs par défaut',
    'existe deja' => 'existe déjà',
    'Verifier doublon' => 'Vérifier doublon',
    'Mettre a jour' => 'Mettre à jour',
    'Construire la requete' => 'Construire la requête',
    'Donnees pour les filtres' => 'Données pour les filtres',
    'Donnees de reference' => 'Données de référence',
    'Mineurs non autorises' => 'Mineurs non autorisés',
    'Import termine' => 'Import terminé',
    'Edition source manquante' => 'Édition source manquante',
    'Fetes de Bayonne' => 'Fêtes de Bayonne',

    // ============ MESSAGES DE SUCCÈS ============
    'enregistre avec succes' => 'enregistré avec succès',
    'modifie avec succes' => 'modifié avec succès',
    'supprime avec succes' => 'supprimé avec succès',
    'cree avec succes' => 'créé avec succès',

    // ============ MOTS GÉNÉRIQUES (ORDRE IMPORTANT - du plus long au plus court) ============
    'Disponibilites' => 'Disponibilités',
    'disponibilites' => 'disponibilités',
    'Vehicules' => 'Véhicules',
    'vehicules' => 'véhicules',
    'Vehicule' => 'Véhicule',
    'vehicule' => 'véhicule',
    'Benevoles' => 'Bénévoles',
    'benevoles' => 'bénévoles',
    'Benevole' => 'Bénévole',
    'benevole' => 'bénévole',
    'Competences' => 'Compétences',
    'competences' => 'compétences',
    'Competence' => 'Compétence',
    'competence' => 'compétence',
    'Departement' => 'Département',
    'departement' => 'département',
    'Categories' => 'Catégories',
    'categories' => 'catégories',
    'Categorie' => 'Catégorie',
    'categorie' => 'catégorie',
    'Creneaux' => 'Créneaux',
    'creneaux' => 'créneaux',
    'Creneau' => 'Créneau',
    'creneau' => 'créneau',
    'Generale' => 'Générale',
    'generale' => 'générale',
    'Generales' => 'Générales',
    'generales' => 'générales',
    'Numero' => 'Numéro',
    'numero' => 'numéro',
    'Reponse' => 'Réponse',
    'reponse' => 'réponse',
    'Recuperer' => 'Récupérer',
    'recuperer' => 'récupérer',
    'Verifier' => 'Vérifier',
    'verifier' => 'vérifier',
    'Generer' => 'Générer',
    'generer' => 'générer',
    'selectionnee' => 'sélectionnée',
    'Selectionnee' => 'Sélectionnée',

    // ============ CORRECTION DES CHEMINS (ne pas remplacer les dossiers) ============
    '/disponibilités/' => '/disponibilites/',
    '/véhicules/' => '/vehicules/',
    '/bénévoles/' => '/benevoles/',
    '/compétences/' => '/competences/',
    '/catégories/' => '/categories/',
    '/créneaux/' => '/creneaux/',
    '/éditions/' => '/editions/',

    // ============ CORRECTION DES NOMS DE TABLES SQL ============
    'fdb_bénévoles' => 'fdb_benevoles',
    'fdb_véhicules' => 'fdb_vehicules',
    'fdb_compétences' => 'fdb_competences',
    'fdb_éditions' => 'fdb_editions',
    'fdb_catégories' => 'fdb_categories',
    'fdb_départements' => 'fdb_departements',
    'fdb_bénévole_compétences' => 'fdb_benevole_competences',
    'fdb_disponibilités' => 'fdb_disponibilites',
    'fdb_disponibilités_config' => 'fdb_disponibilites_config',
    'fdb_disponibilités_catégories' => 'fdb_disponibilites_categories',
    'fdb_disponibilités_commentaires' => 'fdb_disponibilites_commentaires',

    // ============ CORRECTION DES NOMS DE COLONNES SQL ============
    'département_code' => 'departement_code',
    'compétence_id' => 'competence_id',
    'bénévole_id' => 'benevole_id',
    'catégorie_id' => 'categorie_id',
    'édition_id' => 'edition_id',

    // ============ CORRECTION DES NOMS DE VARIABLES ============
    '$bénévole' => '$benevole',
    '$véhicule' => '$vehicule',
    '$compétence' => '$competence',
    '$édition' => '$edition',
    '$catégorie' => '$categorie',
    '$créneau' => '$creneau',
    '$département' => '$departement',

    // ============ CORRECTION DES PARAMETRES GET/POST ============
    "\$_GET['département']" => "\$_GET['departement']",
    "\$_GET['compétence']" => "\$_GET['competence']",
    "\$_POST['département']" => "\$_POST['departement']",
    "\$_POST['compétence']" => "\$_POST['competence']",
    'filter_département' => 'filter_departement',
    'filter_compétence' => 'filter_competence',

    // ============ CARACTÈRES CORROMPUS (U+FFFD sequences) ============
    'F' . "\xEF\xBF\xBD" . 'tes' => 'Fêtes',
    'b' . "\xEF\xBF\xBD" . 'n' . "\xEF\xBF\xBD" . 'voles' => 'bénévoles',
    'B' . "\xEF\xBF\xBD" . 'n' . "\xEF\xBF\xBD" . 'voles' => 'Bénévoles',
    "\xEF\xBF\xBD" . 'dition' => 'Édition',
    'requ' . "\xEF\xBF\xBD" . 'te' => 'requête',
    'Donn' . "\xEF\xBF\xBD" . 'es' => 'Données',
    'D' . "\xEF\xBF\xBD" . 'partement' => 'Département',
    'Comp' . "\xEF\xBF\xBD" . 'tence' => 'Compétence',
    'Comp' . "\xEF\xBF\xBD" . 'tences' => 'Compétences',
    'pr' . "\xEF\xBF\xBD" . 'nom' => 'prénom',
    'Pr' . "\xEF\xBF\xBD" . 'nom' => 'Prénom',
    'trouv' . "\xEF\xBF\xBD" => 'trouvé',
    "\xEF\xBF\xBD" . 'ge' => 'Âge',
    'Op' . "\xEF\xBF\xBD" . 'rationnelles' => 'Opérationnelles',
    'M' . "\xEF\xBF\xBD" . 'dicales' => 'Médicales',
    'Sp' . "\xEF\xBF\xBD" . 'cialit' . "\xEF\xBF\xBD" . 's' => 'Spécialités',
    'V' . "\xEF\xBF\xBD" . 'hicule' => 'Véhicule',
    'v' . "\xEF\xBF\xBD" . 'hicule' => 'véhicule',
];

$total_changes = 0;
$files_changed = 0;

foreach ($files_to_fix as $file) {
    $path = __DIR__ . '/' . $file;
    if (file_exists($path)) {
        $content = file_get_contents($path);
        $original = $content;

        // Appliquer les remplacements textuels
        foreach ($replacements as $search => $replace) {
            $content = str_replace($search, $replace, $content);
        }

        // Remplacer aussi les patterns avec le caractère de remplacement via regex
        $regex_patterns = [
            '/Aucun b\xEF\xBF\xBDn\xEF\xBF\xBDvole trouv\xEF\xBF\xBD/' => 'Aucun bénévole trouvé',
            '/b\xEF\xBF\xBDn\xEF\xBF\xBDvole/' => 'bénévole',
            '/B\xEF\xBF\xBDn\xEF\xBF\xBDvole/' => 'Bénévole',
            '/\xEF\xBF\xBD/' => '?', // Remplacer les caractères isolés par ?
        ];

        foreach ($regex_patterns as $pattern => $replacement) {
            $content = preg_replace($pattern, $replacement, $content);
        }

        if ($content !== $original) {
            file_put_contents($path, $content);
            $changes = strlen($original) - strlen($content);
            echo "✓ Corrigé: $file\n";
            $files_changed++;
            $total_changes++;
        } else {
            echo "- Pas de changement: $file\n";
        }
    } else {
        echo "✗ Non trouvé: $file\n";
    }
}

// Correction spéciale pour import.php - ajouter le nettoyage de session sur GET
$import_file = __DIR__ . '/benevoles/import.php';
if (file_exists($import_file)) {
    $content = file_get_contents($import_file);

    // Vérifier si le fix n'est pas déjà appliqué
    if (strpos($content, "REQUEST_METHOD'] === 'GET'") === false) {
        // Ajouter le nettoyage de session après $import_done = false;
        $search = '$import_done = false;

// Mapping des sections';
        $replace = '$import_done = false;

// Si c\'est un GET (arrivée fraîche sur la page), nettoyer les anciennes données de session
if ($_SERVER[\'REQUEST_METHOD\'] === \'GET\') {
    unset($_SESSION[\'fdb_import_data\']);
}

// Mapping des sections';

        $content = str_replace($search, $replace, $content);
        file_put_contents($import_file, $content);
        echo "✓ Fix session import.php appliqué\n";
        $files_changed++;
    } else {
        echo "- Fix session import.php déjà présent\n";
    }

    // Corriger aussi département_code -> departement_code dans le SQL
    $content = file_get_contents($import_file);
    if (strpos($content, 'département_code') !== false) {
        $content = str_replace('département_code', 'departement_code', $content);
        file_put_contents($import_file, $content);
        echo "✓ Fix colonne SQL departement_code appliqué\n";
    }

    // Ajouter redirection après import réussi
    $content = file_get_contents($import_file);
    $old_import_success = '$import_done = true;

                $message = "$imported bénévole(s) importe(s)";
                if ($skipped > 0) {
                    $message .= ", $skipped ignore(s) (deja existants)";
                }
                $message_type = "success";';

    $new_import_success = '// Message de succès et redirection
                $success_msg = "$imported bénévole(s) importé(s)";
                if ($skipped > 0) {
                    $success_msg .= ", $skipped ignoré(s) (déjà existants)";
                }
                fdb_set_flash($success_msg, \'success\');
                header(\'Location: index.php\');
                exit;';

    if (strpos($content, '$import_done = true;') !== false) {
        $content = str_replace($old_import_success, $new_import_success, $content);
        file_put_contents($import_file, $content);
        echo "✓ Fix redirection après import appliqué\n";
    }
}

echo "\n";
echo "═══════════════════════════════════════\n";
echo "RÉSUMÉ: $files_changed fichiers modifiés\n";
echo "═══════════════════════════════════════\n";
echo "</pre>";

echo "<p><strong>Terminé!</strong></p>";
echo "<p>Vérifiez les pages suivantes:</p>";
echo "<ul>";
echo "<li><a href='/fdb/benevoles/'>Bénévoles</a></li>";
echo "<li><a href='/fdb/vehicules/'>Véhicules</a></li>";
echo "<li><a href='/fdb/dps/'>DPS</a></li>";
echo "<li><a href='/fdb/editions/'>Éditions</a></li>";
echo "<li><a href='/fdb/disponibilites/admin.php'>Disponibilités</a></li>";
echo "<li><a href='/fdb/admin/competences.php'>Compétences</a></li>";
echo "</ul>";
echo "<p><a href='/fdb/repair_encoding.php'>Relancer la réparation</a></p>";
?>

