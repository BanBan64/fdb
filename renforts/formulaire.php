<?php
/**
 * FDB - Formulaire public d'inscription RENFORT
 * Formulaire dynamique multi-étapes pour les organisations externes
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/includes/email_functions.php';

// Récupérer l'édition courante
$edition = fdb_require_edition();
$edition_id = $edition['id'];

// Récupérer les départements actifs
$departements = db_fetch_all("SELECT code, nom FROM fdb_departements WHERE actif = 1 ORDER BY nom");

// Traitement du formulaire
$success = false;
$errors = [];
$email_sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_final'])) {
    // Validation CSRF
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $errors[] = "Session expirée. Veuillez réessayer.";
    } else {
        // Validation des champs
        $departement = trim($_POST['departement'] ?? '');
        $demandeur_prenom = trim($_POST['demandeur_prenom'] ?? '');
        $demandeur_nom = trim($_POST['demandeur_nom'] ?? '');
        $demandeur_email = trim($_POST['demandeur_email'] ?? '');
        $numero_eprotec = trim($_POST['numero_eprotec'] ?? '');
        $jour_arrivee = $_POST['jour_arrivee'] ?? 'jour_meme';
        $jour_arrivee_date = $_POST['jour_arrivee_date'] ?? null;
        $jour_arrivee_heure = $_POST['jour_arrivee_heure'] ?? null;
        $nombre_is = intval($_POST['nombre_is'] ?? 1);
        $nb_vps = intval($_POST['nb_vps'] ?? 0);
        $nb_vtp = intval($_POST['nb_vtp'] ?? 0);
        $nb_autre_vehicule = intval($_POST['nb_autre_vehicule'] ?? 0);
        $commentaire = trim($_POST['commentaire'] ?? '');

        // Validations
        if (empty($departement)) $errors[] = "Veuillez sélectionner un département.";
        if (empty($demandeur_prenom)) $errors[] = "Le prénom du demandeur est requis.";
        if (empty($demandeur_nom)) $errors[] = "Le nom du demandeur est requis.";
        if (empty($demandeur_email) || !filter_var($demandeur_email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Email du demandeur invalide.";
        }
        if (empty($numero_eprotec)) $errors[] = "Le N° activité eProtec est requis.";
        if ($nombre_is < 1 || $nombre_is > 8) $errors[] = "Le nombre d'IS doit être entre 1 et 8.";

        // Validation des IS
        $is_data = [];
        for ($i = 1; $i <= $nombre_is; $i++) {
            $is_prenom = trim($_POST["is_{$i}_prenom"] ?? '');
            $is_nom = trim($_POST["is_{$i}_nom"] ?? '');
            $is_arene = isset($_POST["is_{$i}_arene"]) ? 1 : 0;

            if (empty($is_prenom) || empty($is_nom)) {
                $label = $i === 1 ? "Chef de détachement" : "Secouriste n°$i";
                $errors[] = "Le nom et prénom du $label sont requis.";
            }

            // Disponibilités
            $dispos = [];
            foreach (['mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'] as $jour) {
                $dispos[$jour] = isset($_POST["is_{$i}_dispo_{$jour}"]) ? 1 : 0;
            }

            $is_data[] = [
                'ordre' => $i,
                'prenom' => $is_prenom,
                'nom' => $is_nom,
                'volontaire_arene' => $is_arene,
                'disponibilites' => $dispos
            ];
        }

        // Si pas d'erreurs, enregistrer
        if (empty($errors)) {
            try {
                $pdo = db_connect();
                $pdo->beginTransaction();

                // Insérer l'inscription principale
                $stmt = $pdo->prepare("
                    INSERT INTO fdb_renforts (
                        edition_id, departement, demandeur_prenom, demandeur_nom, demandeur_email,
                        numero_eprotec, jour_arrivee, jour_arrivee_date, nombre_is,
                        nb_vps, nb_vtp, nb_autre_vehicule, commentaire, statut
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'nouveau')
                ");

                // Formater la date/heure d'arrivée si "autre"
                $date_arrivee_final = null;
                if ($jour_arrivee === 'autre' && $jour_arrivee_date) {
                    $date_arrivee_final = $jour_arrivee_date;
                    if ($jour_arrivee_heure) {
                        $date_arrivee_final .= ' ' . $jour_arrivee_heure . ':00';
                    }
                }

                $stmt->execute([
                    $edition_id, $departement, $demandeur_prenom, $demandeur_nom, $demandeur_email,
                    $numero_eprotec, $jour_arrivee, $date_arrivee_final,
                    $nombre_is, $nb_vps, $nb_vtp, $nb_autre_vehicule, $commentaire ?: null
                ]);
                $renfort_id = $pdo->lastInsertId();

                // Insérer les IS et leurs disponibilités
                $stmt_is = $pdo->prepare("
                    INSERT INTO fdb_renforts_is (renfort_id, ordre, prenom, nom, volontaire_arene)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt_dispo = $pdo->prepare("
                    INSERT INTO fdb_renforts_disponibilites (renfort_is_id, jour, disponible)
                    VALUES (?, ?, ?)
                ");

                foreach ($is_data as $is) {
                    $stmt_is->execute([$renfort_id, $is['ordre'], $is['prenom'], $is['nom'], $is['volontaire_arene']]);
                    $is_id = $pdo->lastInsertId();

                    foreach ($is['disponibilites'] as $jour => $dispo) {
                        $stmt_dispo->execute([$is_id, $jour, $dispo]);
                    }
                }

                $pdo->commit();
                $success = true;

                // Envoyer l'email de confirmation
                $email_html = generer_email_confirmation_renfort($edition, $departement, $demandeur_prenom, $demandeur_nom, $is_data, $nb_vps, $nb_vtp, $nb_autre_vehicule, $commentaire, $departements, $jour_arrivee, $jour_arrivee_date, $jour_arrivee_heure);
                $email_result = fdb_envoyer_email(
                    $demandeur_email,
                    "Confirmation - Pré-inscription Renfort Fêtes de Bayonne " . $edition['annee'],
                    $email_html
                );
                if ($email_result['success']) {
                    $email_sent = true;
                }

            } catch (PDOException $e) {
                $pdo->rollBack();
                $errors[] = "Erreur lors de l'enregistrement : " . $e->getMessage();
                error_log("FDB Renfort Error: " . $e->getMessage());
            }
        }
    }
}

// Générer un token CSRF
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Génère l'email de confirmation
 */
function generer_email_confirmation_renfort($edition, $departement, $prenom, $nom, $is_data, $nb_vps, $nb_vtp, $nb_autre, $commentaire, $departements, $jour_arrivee, $jour_arrivee_date, $jour_arrivee_heure) {
    $dept_nom = '';
    foreach ($departements as $d) {
        if ($d['code'] === $departement) {
            $dept_nom = $d['nom'];
            break;
        }
    }

    $arrivee_labels = [
        'jour_meme' => 'Le jour même (mercredi) avant 16h',
        'veille' => 'La veille (mardi)',
        'autre' => 'Autre'
    ];
    $arrivee_text = $arrivee_labels[$jour_arrivee] ?? $jour_arrivee;
    if ($jour_arrivee === 'autre' && $jour_arrivee_date) {
        $arrivee_text = date('d/m/Y', strtotime($jour_arrivee_date));
        if ($jour_arrivee_heure) {
            $arrivee_text .= ' à ' . $jour_arrivee_heure;
        }
    }

    $jours = ['mercredi' => 'Mer', 'jeudi' => 'Jeu', 'vendredi' => 'Ven', 'samedi' => 'Sam', 'dimanche' => 'Dim'];

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; }
            .header { background: #003d7a; color: white; padding: 20px; text-align: center; }
            .header h1 { margin: 0; font-size: 20px; }
            .content { padding: 15px; }
            .section { margin-bottom: 15px; background: #f5f5f5; padding: 12px; border-radius: 8px; }
            .section-title { font-weight: bold; color: #003d7a; margin-bottom: 10px; border-bottom: 2px solid #003d7a; padding-bottom: 5px; font-size: 14px; }
            .footer { background: #f0f0f0; padding: 15px; text-align: center; font-size: 11px; color: #666; }
            .is-card { background: white; border-radius: 6px; padding: 10px; margin-bottom: 8px; border-left: 3px solid #003d7a; }
            .is-card:last-child { margin-bottom: 0; }
            .is-name { font-weight: bold; color: #003d7a; margin-bottom: 6px; }
            .is-role { font-size: 11px; background: #003d7a; color: white; padding: 2px 8px; border-radius: 10px; margin-left: 8px; }
            .is-dispos { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px; }
            .dispo-badge { font-size: 11px; padding: 3px 8px; border-radius: 4px; background: #e8f5e9; color: #2e7d32; }
            .dispo-badge.arene { background: #fff3e0; color: #e65100; }
            .no-dispo { font-size: 11px; color: #999; font-style: italic; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>Fêtes de Bayonne ' . $edition['annee'] . '</h1>
            <p style="margin: 5px 0 0; opacity: 0.9; font-size: 14px;">Confirmation de pré-inscription Renfort</p>
        </div>
        <div class="content">
            <p>Bonjour <strong>' . htmlspecialchars($prenom) . '</strong>,</p>
            <p>Nous avons bien enregistré votre <strong>pré-inscription</strong> pour les Fêtes de Bayonne ' . $edition['annee'] . '.</p>
            <p style="background: #fff3cd; padding: 10px; border-radius: 6px; color: #856404; font-size: 13px;">
                <strong>⚠️ Attention :</strong> Il s\'agit d\'une pré-inscription. Vous recevrez un email ultérieur
                vous confirmant si votre demande a été retenue.
            </p>

            <div class="section">
                <div class="section-title">Organisation</div>
                <p style="margin: 5px 0; font-size: 13px;"><strong>Département :</strong> ' . htmlspecialchars($dept_nom) . ' (' . htmlspecialchars($departement) . ')</p>
                <p style="margin: 5px 0; font-size: 13px;"><strong>Contact :</strong> ' . htmlspecialchars($prenom . ' ' . $nom) . '</p>
                <p style="margin: 5px 0; font-size: 13px;"><strong>Arrivée prévue :</strong> ' . htmlspecialchars($arrivee_text) . '</p>
            </div>

            <div class="section">
                <div class="section-title">Équipe (' . count($is_data) . ' IS)</div>';

    foreach ($is_data as $is) {
        $role = $is['ordre'] === 1 ? 'Chef' : 'IS ' . $is['ordre'];

        // Collecter les jours disponibles
        $jours_dispos = [];
        foreach ($jours as $code => $label) {
            if (!empty($is['disponibilites'][$code])) {
                $jours_dispos[] = $label;
            }
        }

        $html .= '<div class="is-card">';
        $html .= '<div class="is-name">' . htmlspecialchars($is['prenom'] . ' ' . $is['nom']) . ' <span class="is-role">' . $role . '</span></div>';
        $html .= '<div class="is-dispos">';

        if (!empty($jours_dispos)) {
            foreach ($jours_dispos as $j) {
                $html .= '<span class="dispo-badge">' . $j . '</span>';
            }
        } else {
            $html .= '<span class="no-dispo">Aucun jour sélectionné</span>';
        }

        if ($is['volontaire_arene']) {
            $html .= '<span class="dispo-badge arene">Arène</span>';
        }

        $html .= '</div></div>';
    }
    $html .= '</div>';

    if ($nb_vps || $nb_vtp || $nb_autre) {
        $html .= '<div class="section"><div class="section-title">Véhicules</div>';
        $html .= '<div style="display: flex; flex-wrap: wrap; gap: 8px;">';
        if ($nb_vps) $html .= '<span style="background: #e3f2fd; color: #1565c0; padding: 4px 12px; border-radius: 4px; font-size: 13px;">' . $nb_vps . ' VPS</span>';
        if ($nb_vtp) $html .= '<span style="background: #e8f5e9; color: #2e7d32; padding: 4px 12px; border-radius: 4px; font-size: 13px;">' . $nb_vtp . ' VTP</span>';
        if ($nb_autre) $html .= '<span style="background: #fce4ec; color: #c2185b; padding: 4px 12px; border-radius: 4px; font-size: 13px;">' . $nb_autre . ' Autre</span>';
        $html .= '</div></div>';
    }

    if ($commentaire) {
        $html .= '<div class="section"><div class="section-title">Commentaire</div><p style="font-size: 13px; margin: 0;">' . nl2br(htmlspecialchars($commentaire)) . '</p></div>';
    }

    $html .= '
            <p style="margin-top: 25px;">Nous reviendrons vers vous pour confirmer votre participation.</p>
            <p>À très bientôt !<br><strong>L\'équipe Fêtes de Bayonne - PC64</strong></p>
        </div>
        <div class="footer">
            Protection Civile des Pyrénées-Atlantiques<br>
            Cet email a été envoyé automatiquement, merci de ne pas y répondre.
        </div>
    </body>
    </html>';

    return $html;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription Renfort - Fêtes de Bayonne <?= $edition['annee'] ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --primary: #003d7a;
            --primary-light: #0066cc;
            --success: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --bg: #f5f7fa;
            --card-bg: #ffffff;
            --text: #333;
            --text-muted: #666;
            --border: #ddd;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
        }

        .header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 30px 20px;
            text-align: center;
        }

        .header h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .header p {
            opacity: 0.9;
            font-size: 16px;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        /* Stepper */
        .stepper {
            display: flex;
            justify-content: center;
            margin-bottom: 30px;
            gap: 0;
        }

        .step {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            background: #e0e0e0;
            color: #666;
            font-weight: 500;
            position: relative;
        }

        .step:first-child {
            border-radius: 8px 0 0 8px;
        }

        .step:last-child {
            border-radius: 0 8px 8px 0;
        }

        .step.active {
            background: var(--primary);
            color: white;
        }

        .step.completed {
            background: var(--success);
            color: white;
        }

        .step-number {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: rgba(255,255,255,0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
        }

        .step.active .step-number,
        .step.completed .step-number {
            background: white;
            color: var(--primary);
        }

        .step.completed .step-number {
            color: var(--success);
        }

        .card {
            background: var(--card-bg);
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            margin-bottom: 24px;
            overflow: hidden;
        }

        .card-header {
            background: var(--primary);
            color: white;
            padding: 16px 20px;
            font-weight: 600;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 24px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            font-weight: 500;
            margin-bottom: 8px;
            color: var(--text);
        }

        .form-label .required {
            color: var(--danger);
        }

        .form-control, .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 15px;
            transition: border-color 0.2s;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }

        .form-row-3 {
            grid-template-columns: repeat(3, 1fr);
        }

        .radio-group {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .radio-item {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            padding: 12px 16px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px solid transparent;
            transition: all 0.2s;
        }

        .radio-item:hover {
            background: #e9ecef;
        }

        .radio-item input:checked + span {
            font-weight: 600;
        }

        .radio-item:has(input:checked) {
            border-color: var(--primary);
            background: #e8f4fd;
        }

        .radio-item input {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        /* Section dynamique IS */
        .is-section {
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            margin-bottom: 16px;
            overflow: hidden;
        }

        .is-header {
            background: #f0f4f8;
            padding: 12px 16px;
            font-weight: 600;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .is-header .badge {
            background: var(--primary);
            color: white;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
        }

        .is-body {
            padding: 16px;
        }

        /* Tableau disponibilités */
        .dispo-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
        }

        .dispo-table th,
        .dispo-table td {
            padding: 12px 8px;
            text-align: center;
            border: 1px solid #ddd;
        }

        .dispo-table th {
            background: var(--primary);
            color: white;
            font-weight: 600;
        }

        .dispo-table th.day-header {
            min-width: 70px;
        }

        .dispo-table td.name-cell {
            text-align: left;
            font-weight: 500;
            background: #f8f9fa;
        }

        .dispo-table td.role-cell {
            background: #f0f4f8;
            font-size: 12px;
            color: var(--primary);
            font-weight: 600;
        }

        .dispo-table input[type="checkbox"] {
            width: 24px;
            height: 24px;
            cursor: pointer;
        }

        /* Message info */
        .info-box {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 20px;
        }

        .info-box strong {
            color: #856404;
            display: block;
            margin-bottom: 8px;
        }

        .info-box p {
            color: #856404;
            margin: 0;
            font-size: 14px;
            line-height: 1.5;
        }

        /* Boutons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 14px 28px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background: var(--primary-light);
        }

        .btn-outline {
            background: white;
            color: var(--primary);
            border: 2px solid var(--primary);
        }

        .btn-outline:hover {
            background: #f0f4f8;
        }

        .btn-lg {
            padding: 16px 40px;
            font-size: 18px;
        }

        .btn-group {
            display: flex;
            gap: 16px;
            justify-content: center;
            margin-top: 30px;
        }

        /* Alertes */
        .alert {
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        /* Success state */
        .success-container {
            text-align: center;
            padding: 60px 20px;
        }

        .success-icon {
            width: 80px;
            height: 80px;
            background: var(--success);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
        }

        .success-icon i {
            font-size: 40px;
            color: white;
        }

        /* Responsive */
        @media (max-width: 600px) {
            .form-row-3 {
                grid-template-columns: 1fr;
            }

            .stepper {
                flex-direction: column;
                align-items: stretch;
            }

            .step {
                border-radius: 0;
            }

            .step:first-child {
                border-radius: 8px 8px 0 0;
            }

            .step:last-child {
                border-radius: 0 0 8px 8px;
            }

            .btn-group {
                flex-direction: column;
            }
        }

        /* Hidden */
        .hidden { display: none !important; }

        /* Date/Time row */
        .datetime-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-top: 12px;
        }

        /* Liste arène */
        .arene-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .arene-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px solid transparent;
            transition: all 0.2s;
            cursor: pointer;
        }

        .arene-item:hover {
            background: #e9ecef;
        }

        .arene-item:has(input:checked) {
            border-color: var(--warning);
            background: #fff8e6;
        }

        .arene-item input[type="checkbox"] {
            width: 22px;
            height: 22px;
            cursor: pointer;
        }

        .arene-item .arene-name {
            font-weight: 500;
            flex: 1;
        }

        .arene-item .arene-role {
            font-size: 12px;
            color: var(--primary);
            background: #e8f4fd;
            padding: 4px 10px;
            border-radius: 12px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1><i class="bi bi-people-fill"></i> Pré-inscription Renfort</h1>
        <p>Fêtes de Bayonne <?= $edition['annee'] ?></p>
    </div>

    <div class="container">
        <?php if ($success): ?>
            <div class="card">
                <div class="card-body success-container">
                    <div class="success-icon" style="background: var(--warning);">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <h2 style="margin-bottom: 16px; color: var(--warning);">Pré-inscription enregistrée !</h2>
                    <p style="font-size: 18px; margin-bottom: 24px;">
                        Merci pour votre demande de participation aux Fêtes de Bayonne <?= $edition['annee'] ?>.
                    </p>
                    <div class="alert alert-warning" style="text-align: left;">
                        <strong><i class="bi bi-exclamation-triangle"></i> Important :</strong><br>
                        Votre pré-inscription va être étudiée par notre équipe. Vous recevrez un email de confirmation
                        vous informant si votre demande a été retenue ou non.
                    </div>
                    <?php if ($email_sent): ?>
                        <div class="alert alert-info" style="text-align: left;">
                            <i class="bi bi-envelope-check"></i>
                            Un email récapitulatif de votre pré-inscription vous a été envoyé.
                        </div>
                    <?php endif; ?>
                    <p style="color: var(--text-muted); margin-top: 20px;">
                        Merci de votre patience.<br>
                        À très bientôt !
                    </p>
                </div>
            </div>
        <?php else: ?>
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong><i class="bi bi-exclamation-triangle"></i> Erreur(s) :</strong>
                    <ul style="margin: 10px 0 0 20px;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Message pré-inscription -->
            <div class="alert alert-info" style="margin-bottom: 24px;">
                <strong><i class="bi bi-info-circle"></i> Pré-inscription</strong><br>
                Ce formulaire vous permet de soumettre une demande de participation en renfort aux Fêtes de Bayonne.
                Votre demande sera étudiée par notre équipe et vous recevrez un email vous confirmant si elle a été retenue.
            </div>

            <!-- Stepper -->
            <div class="stepper">
                <div class="step active" id="step-indicator-1">
                    <span class="step-number">1</span>
                    <span>Organisation & Équipe</span>
                </div>
                <div class="step" id="step-indicator-2">
                    <span class="step-number">2</span>
                    <span>Disponibilités</span>
                </div>
                <div class="step" id="step-indicator-3">
                    <span class="step-number">3</span>
                    <span>Véhicules & Validation</span>
                </div>
            </div>

            <form method="post" id="renfortForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

                <!-- ÉTAPE 1: Organisation & Équipe -->
                <div id="step-1" class="step-content">
                    <!-- Organisation -->
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-building"></i> Organisation
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Département (APC) <span class="required">*</span></label>
                                <select name="departement" class="form-select" required>
                                    <option value="">-- Sélectionnez votre département --</option>
                                    <?php foreach ($departements as $d): ?>
                                        <option value="<?= $d['code'] ?>" <?= ($_POST['departement'] ?? '') === $d['code'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($d['nom']) ?> (<?= $d['code'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Prénom du demandeur <span class="required">*</span></label>
                                    <input type="text" name="demandeur_prenom" class="form-control" required
                                           value="<?= htmlspecialchars($_POST['demandeur_prenom'] ?? '') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Nom du demandeur <span class="required">*</span></label>
                                    <input type="text" name="demandeur_nom" class="form-control" required
                                           value="<?= htmlspecialchars($_POST['demandeur_nom'] ?? '') ?>">
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Email <span class="required">*</span></label>
                                <input type="email" name="demandeur_email" class="form-control" required
                                       value="<?= htmlspecialchars($_POST['demandeur_email'] ?? '') ?>">
                            </div>

                            <div class="form-group">
                                <label class="form-label">N° activité eProtec dans votre département <span class="required">*</span></label>
                                <input type="text" name="numero_eprotec" class="form-control" required
                                       value="<?= htmlspecialchars($_POST['numero_eprotec'] ?? '') ?>"
                                       placeholder="Ex: 12345">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Jour d'arrivée prévu <span class="required">*</span></label>
                                <div class="radio-group">
                                    <label class="radio-item">
                                        <input type="radio" name="jour_arrivee" value="jour_meme" <?= ($_POST['jour_arrivee'] ?? 'jour_meme') === 'jour_meme' ? 'checked' : '' ?>>
                                        <span>Le jour même (mercredi) avant 16h</span>
                                    </label>
                                    <label class="radio-item">
                                        <input type="radio" name="jour_arrivee" value="veille" <?= ($_POST['jour_arrivee'] ?? '') === 'veille' ? 'checked' : '' ?>>
                                        <span>La veille (mardi)</span>
                                    </label>
                                    <label class="radio-item">
                                        <input type="radio" name="jour_arrivee" value="autre" id="arrivee_autre" <?= ($_POST['jour_arrivee'] ?? '') === 'autre' ? 'checked' : '' ?>>
                                        <span>Autre</span>
                                    </label>
                                </div>
                                <div id="date_arrivee_container" class="<?= ($_POST['jour_arrivee'] ?? '') !== 'autre' ? 'hidden' : '' ?>">
                                    <div class="datetime-row">
                                        <div>
                                            <label class="form-label" style="font-size: 13px;">Date</label>
                                            <input type="date" name="jour_arrivee_date" class="form-control"
                                                   value="<?= htmlspecialchars($_POST['jour_arrivee_date'] ?? '') ?>">
                                        </div>
                                        <div>
                                            <label class="form-label" style="font-size: 13px;">Heure</label>
                                            <input type="time" name="jour_arrivee_heure" class="form-control"
                                                   value="<?= htmlspecialchars($_POST['jour_arrivee_heure'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Équipe -->
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-people"></i> Composition de l'équipe
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Nombre d'IS (Intervenants Secouristes) <span class="required">*</span></label>
                                <select name="nombre_is" id="nombre_is" class="form-select" required>
                                    <?php for ($i = 1; $i <= 8; $i++): ?>
                                        <option value="<?= $i ?>" <?= intval($_POST['nombre_is'] ?? 1) === $i ? 'selected' : '' ?>><?= $i ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>

                            <div id="is_identity_container">
                                <!-- Champs identité générés par JS -->
                            </div>
                        </div>
                    </div>

                    <div class="btn-group">
                        <button type="button" class="btn btn-primary btn-lg" onclick="goToStep(2)">
                            Continuer <i class="bi bi-arrow-right"></i>
                        </button>
                    </div>
                </div>

                <!-- ÉTAPE 2: Disponibilités -->
                <div id="step-2" class="step-content hidden">
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-calendar-check"></i> Disponibilités
                        </div>
                        <div class="card-body">
                            <div class="info-box">
                                <strong><i class="bi bi-info-circle"></i> DISPONIBILITÉS</strong>
                                <p>
                                    AFIN DE FACILITER LA GESTION DES PLANNINGS, IL VOUS EST DEMANDÉ DE PARTICIPER À TOUTES LES NUITS DE LA MANIFESTATION.
                                    Si toutefois vous désirez une nuit de repos, ne cochez pas la case correspondante à cette nuit.
                                </p>
                            </div>

                            <p style="margin-bottom: 16px; color: var(--text-muted);">
                                Cochez les jours de disponibilité pour chaque intervenant :
                            </p>

                            <table class="dispo-table" id="dispo_table">
                                <thead>
                                    <tr>
                                        <th style="width: 80px;">Rôle</th>
                                        <th style="text-align: left;">Nom</th>
                                        <th class="day-header">Mer</th>
                                        <th class="day-header">Jeu</th>
                                        <th class="day-header">Ven</th>
                                        <th class="day-header">Sam</th>
                                        <th class="day-header">Dim</th>
                                    </tr>
                                </thead>
                                <tbody id="dispo_tbody">
                                    <!-- Lignes générées par JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Section Arène -->
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-trophy"></i> Courses de vaches
                        </div>
                        <div class="card-body">
                            <p style="margin-bottom: 16px; font-weight: 500;">
                                Volontaires pour participer à l'équipe qui rentre dans l'arène pendant les courses de vaches :
                            </p>
                            <div id="arene_container" class="arene-list">
                                <!-- Checkboxes générées par JS -->
                            </div>
                        </div>
                    </div>

                    <div class="btn-group">
                        <button type="button" class="btn btn-outline" onclick="goToStep(1)">
                            <i class="bi bi-arrow-left"></i> Retour
                        </button>
                        <button type="button" class="btn btn-primary btn-lg" onclick="goToStep(3)">
                            Continuer <i class="bi bi-arrow-right"></i>
                        </button>
                    </div>
                </div>

                <!-- ÉTAPE 3: Véhicules & Validation -->
                <div id="step-3" class="step-content hidden">
                    <!-- Véhicules -->
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-truck"></i> Véhicules
                        </div>
                        <div class="card-body">
                            <div class="form-row form-row-3">
                                <div class="form-group">
                                    <label class="form-label">Nombre de VPS</label>
                                    <select name="nb_vps" class="form-select">
                                        <?php for ($i = 0; $i <= 5; $i++): ?>
                                            <option value="<?= $i ?>" <?= intval($_POST['nb_vps'] ?? 0) === $i ? 'selected' : '' ?>><?= $i ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Nombre de VTP</label>
                                    <select name="nb_vtp" class="form-select">
                                        <?php for ($i = 0; $i <= 5; $i++): ?>
                                            <option value="<?= $i ?>" <?= intval($_POST['nb_vtp'] ?? 0) === $i ? 'selected' : '' ?>><?= $i ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Autre véhicule</label>
                                    <select name="nb_autre_vehicule" class="form-select">
                                        <?php for ($i = 0; $i <= 5; $i++): ?>
                                            <option value="<?= $i ?>" <?= intval($_POST['nb_autre_vehicule'] ?? 0) === $i ? 'selected' : '' ?>><?= $i ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Commentaire -->
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-chat-text"></i> Commentaire
                        </div>
                        <div class="card-body">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Remarques, contraintes, informations complémentaires</label>
                                <textarea name="commentaire" class="form-control" rows="4"
                                          placeholder="Précisez ici toute information utile..."><?= htmlspecialchars($_POST['commentaire'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="btn-group">
                        <button type="button" class="btn btn-outline" onclick="goToStep(2)">
                            <i class="bi bi-arrow-left"></i> Retour
                        </button>
                        <button type="submit" name="submit_final" value="1" class="btn btn-primary btn-lg">
                            <i class="bi bi-check-circle"></i> Envoyer l'inscription
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
        let currentStep = 1;

        document.addEventListener('DOMContentLoaded', function() {
            const nombreIs = document.getElementById('nombre_is');
            const dateArriveeContainer = document.getElementById('date_arrivee_container');
            const radiosArrivee = document.querySelectorAll('input[name="jour_arrivee"]');

            // Gestion affichage date d'arrivée
            radiosArrivee.forEach(radio => {
                radio.addEventListener('change', function() {
                    if (this.value === 'autre') {
                        dateArriveeContainer.classList.remove('hidden');
                    } else {
                        dateArriveeContainer.classList.add('hidden');
                    }
                });
            });

            // Génération dynamique des champs identité
            function generateIdentityFields() {
                const count = parseInt(nombreIs.value);
                const container = document.getElementById('is_identity_container');
                container.innerHTML = '';

                for (let i = 1; i <= count; i++) {
                    const label = i === 1 ? 'Chef de détachement' : `Secouriste n°${i}`;
                    const badge = i === 1 ? '<span class="badge">Chef</span>' : `<span class="badge">IS ${i}</span>`;

                    const html = `
                        <div class="is-section">
                            <div class="is-header">
                                <i class="bi bi-person"></i>
                                ${label}
                                ${badge}
                            </div>
                            <div class="is-body">
                                <div class="form-row">
                                    <div class="form-group" style="margin-bottom: 0;">
                                        <label class="form-label">Prénom <span class="required">*</span></label>
                                        <input type="text" name="is_${i}_prenom" class="form-control is-prenom" data-index="${i}" required>
                                    </div>
                                    <div class="form-group" style="margin-bottom: 0;">
                                        <label class="form-label">Nom <span class="required">*</span></label>
                                        <input type="text" name="is_${i}_nom" class="form-control is-nom" data-index="${i}" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    container.insertAdjacentHTML('beforeend', html);
                }
            }

            // Génération du tableau de disponibilités
            window.generateDispoTable = function() {
                const count = parseInt(nombreIs.value);
                const tbody = document.getElementById('dispo_tbody');
                const areneContainer = document.getElementById('arene_container');
                tbody.innerHTML = '';
                areneContainer.innerHTML = '';

                for (let i = 1; i <= count; i++) {
                    const prenomInput = document.querySelector(`input[name="is_${i}_prenom"]`);
                    const nomInput = document.querySelector(`input[name="is_${i}_nom"]`);
                    const prenom = prenomInput ? prenomInput.value : '';
                    const nom = nomInput ? nomInput.value : '';
                    const roleLabel = i === 1 ? 'Chef' : `IS ${i}`;

                    // Ligne du tableau de disponibilités (sans "checked")
                    const row = document.createElement('tr');
                    row.innerHTML = `
                        <td class="role-cell">${roleLabel}</td>
                        <td class="name-cell">${prenom} ${nom}</td>
                        <td><input type="checkbox" name="is_${i}_dispo_mercredi" value="1"></td>
                        <td><input type="checkbox" name="is_${i}_dispo_jeudi" value="1"></td>
                        <td><input type="checkbox" name="is_${i}_dispo_vendredi" value="1"></td>
                        <td><input type="checkbox" name="is_${i}_dispo_samedi" value="1"></td>
                        <td><input type="checkbox" name="is_${i}_dispo_dimanche" value="1"></td>
                    `;
                    tbody.appendChild(row);

                    // Élément de la liste arène
                    const areneItem = document.createElement('label');
                    areneItem.className = 'arene-item';
                    areneItem.innerHTML = `
                        <input type="checkbox" name="is_${i}_arene" value="1">
                        <span class="arene-name">${prenom} ${nom}</span>
                        <span class="arene-role">${roleLabel}</span>
                    `;
                    areneContainer.appendChild(areneItem);
                }
            };

            // Écouter les changements du nombre d'IS
            nombreIs.addEventListener('change', generateIdentityFields);

            // Générer initialement
            generateIdentityFields();
        });

        // Navigation entre étapes
        function goToStep(step) {
            // Validation avant de passer à l'étape suivante
            if (step > currentStep) {
                if (!validateCurrentStep()) {
                    return;
                }
            }

            // Si on passe à l'étape 2, générer le tableau
            if (step === 2) {
                generateDispoTable();
            }

            // Cacher l'étape actuelle
            document.getElementById(`step-${currentStep}`).classList.add('hidden');
            document.getElementById(`step-indicator-${currentStep}`).classList.remove('active');
            if (step > currentStep) {
                document.getElementById(`step-indicator-${currentStep}`).classList.add('completed');
            } else {
                document.getElementById(`step-indicator-${currentStep}`).classList.remove('completed');
            }

            // Afficher la nouvelle étape
            currentStep = step;
            document.getElementById(`step-${currentStep}`).classList.remove('hidden');
            document.getElementById(`step-indicator-${currentStep}`).classList.add('active');

            // Scroll en haut
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function validateCurrentStep() {
            if (currentStep === 1) {
                // Valider les champs obligatoires de l'étape 1
                const departement = document.querySelector('select[name="departement"]');
                const demandeurPrenom = document.querySelector('input[name="demandeur_prenom"]');
                const demandeurNom = document.querySelector('input[name="demandeur_nom"]');
                const demandeurEmail = document.querySelector('input[name="demandeur_email"]');
                const numeroEprotec = document.querySelector('input[name="numero_eprotec"]');

                if (!departement.value) {
                    alert('Veuillez sélectionner un département.');
                    departement.focus();
                    return false;
                }
                if (!demandeurPrenom.value.trim()) {
                    alert('Veuillez saisir le prénom du demandeur.');
                    demandeurPrenom.focus();
                    return false;
                }
                if (!demandeurNom.value.trim()) {
                    alert('Veuillez saisir le nom du demandeur.');
                    demandeurNom.focus();
                    return false;
                }
                if (!demandeurEmail.value.trim() || !demandeurEmail.validity.valid) {
                    alert('Veuillez saisir un email valide.');
                    demandeurEmail.focus();
                    return false;
                }
                if (!numeroEprotec.value.trim()) {
                    alert('Veuillez saisir le N° activité eProtec.');
                    numeroEprotec.focus();
                    return false;
                }

                // Valider les IS
                const nombreIs = parseInt(document.getElementById('nombre_is').value);
                for (let i = 1; i <= nombreIs; i++) {
                    const prenom = document.querySelector(`input[name="is_${i}_prenom"]`);
                    const nom = document.querySelector(`input[name="is_${i}_nom"]`);
                    const label = i === 1 ? 'Chef de détachement' : `Secouriste n°${i}`;

                    if (!prenom.value.trim()) {
                        alert(`Veuillez saisir le prénom du ${label}.`);
                        prenom.focus();
                        return false;
                    }
                    if (!nom.value.trim()) {
                        alert(`Veuillez saisir le nom du ${label}.`);
                        nom.focus();
                        return false;
                    }
                }
            }
            return true;
        }
    </script>
</body>
</html>
