<?php
/**
 * FDB - Fetes de Bayonne - Formulaire Public d'Inscription
 * Formulaire pour les renforts exterieurs (sans authentification)
 */

define('PROTEC64_V2', true);
define('FDB_ROOT', dirname(__DIR__));

// Includes necessaires
require_once FDB_ROOT . '/../shared/includes/config.php';
require_once FDB_ROOT . '/../shared/includes/db.php';
require_once FDB_ROOT . '/../shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/functions.php';

// Recuperer l'edition active ou en preparation
$edition = db_fetch_one("
    SELECT * FROM fdb_editions
    WHERE statut IN ('active', 'preparation')
    ORDER BY annee DESC
    LIMIT 1
");

if (!$edition) {
    $error_message = "Aucune edition n'est actuellement ouverte aux inscriptions.";
}

// Recuperer les departements
$departements = db_fetch_all("SELECT * FROM fdb_departements ORDER BY nom");

// Traitement du formulaire
$success = false;
$errors = [];
$form_data = [
    'departement_code' => '',
    'nom_demandeur' => '',
    'email_demandeur' => '',
    'telephone_demandeur' => '',
    'numero_eprotec' => '',
    'jour_arrivee' => '',
    'nb_vps' => 0,
    'nb_vtp' => 0,
    'nb_autres_vehicules' => 0,
    'benevoles' => []
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $edition) {
    // Verifier CSRF
    if (!CsrfProtection::validateToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Token de securite invalide. Veuillez recharger la page.";
    } else {
        // Recuperer les donnees
        $form_data = [
            'departement_code' => trim($_POST['departement_code'] ?? ''),
            'nom_demandeur' => trim($_POST['nom_demandeur'] ?? ''),
            'email_demandeur' => trim($_POST['email_demandeur'] ?? ''),
            'telephone_demandeur' => trim($_POST['telephone_demandeur'] ?? ''),
            'numero_eprotec' => trim($_POST['numero_eprotec'] ?? ''),
            'jour_arrivee' => trim($_POST['jour_arrivee'] ?? ''),
            'nb_vps' => (int)($_POST['nb_vps'] ?? 0),
            'nb_vtp' => (int)($_POST['nb_vtp'] ?? 0),
            'nb_autres_vehicules' => (int)($_POST['nb_autres_vehicules'] ?? 0),
            'benevoles' => []
        ];

        // Recuperer les benevoles
        if (isset($_POST['benevoles']) && is_array($_POST['benevoles'])) {
            foreach ($_POST['benevoles'] as $b) {
                if (!empty($b['nom']) && !empty($b['prenom'])) {
                    $form_data['benevoles'][] = [
                        'nom' => strtoupper(trim($b['nom'])),
                        'prenom' => ucfirst(strtolower(trim($b['prenom']))),
                        'role' => trim($b['role'] ?? ''),
                        'est_chef_detachement' => isset($b['est_chef_detachement']) ? 1 : 0,
                        'dispo_mercredi' => isset($b['dispo_mercredi']) ? 1 : 0,
                        'dispo_jeudi' => isset($b['dispo_jeudi']) ? 1 : 0,
                        'dispo_vendredi' => isset($b['dispo_vendredi']) ? 1 : 0,
                        'dispo_samedi' => isset($b['dispo_samedi']) ? 1 : 0,
                        'dispo_dimanche' => isset($b['dispo_dimanche']) ? 1 : 0,
                        'volontaire_vac' => isset($b['volontaire_vac']) ? 1 : 0
                    ];
                }
            }
        }

        // Validations
        if (empty($form_data['departement_code'])) {
            $errors[] = "Veuillez selectionner votre departement.";
        }
        if (empty($form_data['nom_demandeur'])) {
            $errors[] = "Le nom du demandeur est obligatoire.";
        }
        if (empty($form_data['email_demandeur']) || !filter_var($form_data['email_demandeur'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Une adresse email valide est obligatoire.";
        }
        if (empty($form_data['benevoles'])) {
            $errors[] = "Veuillez ajouter au moins un benevole.";
        }

        // Si pas d'erreurs, inserer en base
        if (empty($errors)) {
            try {
                // Inserer l'inscription
                $inscription_id = db_insert('fdb_inscriptions', [
                    'edition_id' => $edition['id'],
                    'departement_code' => $form_data['departement_code'],
                    'nom_demandeur' => $form_data['nom_demandeur'],
                    'email_demandeur' => $form_data['email_demandeur'],
                    'telephone_demandeur' => $form_data['telephone_demandeur'],
                    'numero_eprotec' => $form_data['numero_eprotec'],
                    'jour_arrivee' => $form_data['jour_arrivee'],
                    'nb_vps' => $form_data['nb_vps'],
                    'nb_vtp' => $form_data['nb_vtp'],
                    'nb_autres_vehicules' => $form_data['nb_autres_vehicules'],
                    'statut' => 'EN_ATTENTE',
                    'date_soumission' => date('Y-m-d H:i:s')
                ]);

                // Inserer les benevoles
                foreach ($form_data['benevoles'] as $benevole) {
                    db_insert('fdb_inscription_benevoles', [
                        'inscription_id' => $inscription_id,
                        'nom' => $benevole['nom'],
                        'prenom' => $benevole['prenom'],
                        'role' => $benevole['role'],
                        'est_chef_detachement' => $benevole['est_chef_detachement'],
                        'dispo_mercredi' => $benevole['dispo_mercredi'],
                        'dispo_jeudi' => $benevole['dispo_jeudi'],
                        'dispo_vendredi' => $benevole['dispo_vendredi'],
                        'dispo_samedi' => $benevole['dispo_samedi'],
                        'dispo_dimanche' => $benevole['dispo_dimanche'],
                        'volontaire_vac' => $benevole['volontaire_vac']
                    ]);
                }

                $success = true;

            } catch (Exception $e) {
                $errors[] = "Une erreur est survenue lors de l'enregistrement. Veuillez reessayer.";
            }
        }
    }
}

$csrf_token = CsrfProtection::generateToken();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription Renforts - Fetes de Bayonne <?= $edition ? $edition['annee'] : '' ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --primary: #004080;
            --primary-light: #0066cc;
            --success: #28a745;
            --warning: #ffc107;
            --danger: #dc3545;
            --bg: #f5f7fa;
            --card-bg: #ffffff;
            --border: #dee2e6;
            --text: #212529;
            --text-muted: #6c757d;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
        }

        .header {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            padding: 40px 20px;
            text-align: center;
        }

        .header h1 { font-size: 28px; margin-bottom: 8px; }
        .header p { opacity: 0.9; font-size: 16px; }

        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }

        .card {
            background: var(--card-bg);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 24px;
            overflow: hidden;
        }

        .card-header {
            background: var(--bg);
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body { padding: 20px; }

        .form-group { margin-bottom: 20px; }

        .form-label {
            display: block;
            font-weight: 500;
            margin-bottom: 6px;
            color: var(--text);
        }

        .form-label .required { color: var(--danger); }

        .form-control, .form-select {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.2s;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(0, 64, 128, 0.1);
        }

        .row { display: flex; gap: 16px; flex-wrap: wrap; }
        .col-6 { flex: 1; min-width: 200px; }
        .col-4 { flex: 0 0 calc(33.333% - 11px); min-width: 100px; }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover { background: var(--primary-light); }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
            padding: 8px 12px;
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--border);
            color: var(--text);
        }

        .btn-outline:hover { background: var(--bg); }

        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .alert-danger {
            background: rgba(220, 53, 69, 0.1);
            color: var(--danger);
            border: 1px solid rgba(220, 53, 69, 0.2);
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.2);
        }

        .alert ul { margin: 8px 0 0 20px; }

        /* Benevoles */
        .benevole-item {
            background: var(--bg);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 12px;
            position: relative;
        }

        .benevole-item .remove-btn {
            position: absolute;
            top: 12px;
            right: 12px;
        }

        .benevole-header {
            font-weight: 600;
            margin-bottom: 12px;
            color: var(--primary);
        }

        .checkbox-group {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            margin-top: 8px;
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .checkbox-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .success-message {
            text-align: center;
            padding: 60px 20px;
        }

        .success-icon {
            width: 80px;
            height: 80px;
            background: rgba(40, 167, 69, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
            font-size: 40px;
            color: var(--success);
        }

        .success-message h2 { margin-bottom: 12px; }
        .success-message p { color: var(--text-muted); }

        .info-box {
            background: rgba(0, 102, 204, 0.1);
            border: 1px solid rgba(0, 102, 204, 0.2);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 20px;
            color: var(--primary);
        }

        .info-box i { margin-right: 8px; }

        @media (max-width: 600px) {
            .row { flex-direction: column; }
            .col-6, .col-4 { flex: 1 1 100%; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1><i class="bi bi-calendar-heart me-2"></i> Inscription Renforts</h1>
        <p>Fetes de Bayonne <?= $edition ? $edition['annee'] : '' ?></p>
    </div>

    <div class="container">
        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?>
            </div>
        <?php elseif ($success): ?>
            <div class="card">
                <div class="card-body success-message">
                    <div class="success-icon">
                        <i class="bi bi-check-lg"></i>
                    </div>
                    <h2>Inscription enregistree !</h2>
                    <p>Votre demande d'inscription a bien ete enregistree.<br>
                    Vous recevrez un email de confirmation apres validation par l'equipe.</p>
                    <br>
                    <a href="formulaire.php" class="btn btn-outline">
                        <i class="bi bi-plus"></i> Nouvelle inscription
                    </a>
                </div>
            </div>
        <?php else: ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong><i class="bi bi-exclamation-triangle"></i> Erreurs :</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="info-box">
                <i class="bi bi-info-circle"></i>
                <strong>Inscription pour les renforts exterieurs</strong><br>
                Ce formulaire est destine aux departements souhaitant participer aux Fetes de Bayonne <?= $edition['annee'] ?>.
            </div>

            <form method="post" id="inscription-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                <!-- Informations Departement -->
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-building"></i> Informations Departement
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label">Departement <span class="required">*</span></label>
                            <select name="departement_code" class="form-select" required>
                                <option value="">-- Selectionnez --</option>
                                <?php foreach ($departements as $dept): ?>
                                    <option value="<?= htmlspecialchars($dept['code']) ?>" <?= $form_data['departement_code'] === $dept['code'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dept['code'] . ' - ' . $dept['nom']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-6">
                                <div class="form-group">
                                    <label class="form-label">Nom du demandeur <span class="required">*</span></label>
                                    <input type="text" name="nom_demandeur" class="form-control"
                                           value="<?= htmlspecialchars($form_data['nom_demandeur']) ?>"
                                           placeholder="President ou DDO" required>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-group">
                                    <label class="form-label">Numero eProtec</label>
                                    <input type="text" name="numero_eprotec" class="form-control"
                                           value="<?= htmlspecialchars($form_data['numero_eprotec']) ?>"
                                           placeholder="Optionnel">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-6">
                                <div class="form-group">
                                    <label class="form-label">Email <span class="required">*</span></label>
                                    <input type="email" name="email_demandeur" class="form-control"
                                           value="<?= htmlspecialchars($form_data['email_demandeur']) ?>" required>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="form-group">
                                    <label class="form-label">Telephone</label>
                                    <input type="tel" name="telephone_demandeur" class="form-control"
                                           value="<?= htmlspecialchars($form_data['telephone_demandeur']) ?>">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Jour d'arrivee prevu</label>
                            <select name="jour_arrivee" class="form-select">
                                <option value="">-- Selectionnez --</option>
                                <option value="Mercredi" <?= $form_data['jour_arrivee'] === 'Mercredi' ? 'selected' : '' ?>>Mercredi</option>
                                <option value="Jeudi" <?= $form_data['jour_arrivee'] === 'Jeudi' ? 'selected' : '' ?>>Jeudi</option>
                                <option value="Vendredi" <?= $form_data['jour_arrivee'] === 'Vendredi' ? 'selected' : '' ?>>Vendredi</option>
                                <option value="Samedi" <?= $form_data['jour_arrivee'] === 'Samedi' ? 'selected' : '' ?>>Samedi</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Vehicules -->
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-truck"></i> Vehicules
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-4">
                                <div class="form-group">
                                    <label class="form-label">Nombre de VPS</label>
                                    <input type="number" name="nb_vps" class="form-control"
                                           value="<?= $form_data['nb_vps'] ?>" min="0">
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                    <label class="form-label">Nombre de VTP</label>
                                    <input type="number" name="nb_vtp" class="form-control"
                                           value="<?= $form_data['nb_vtp'] ?>" min="0">
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="form-group">
                                    <label class="form-label">Autres vehicules</label>
                                    <input type="number" name="nb_autres_vehicules" class="form-control"
                                           value="<?= $form_data['nb_autres_vehicules'] ?>" min="0">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Benevoles -->
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-people"></i> Benevoles <span class="required">*</span>
                    </div>
                    <div class="card-body">
                        <div id="benevoles-container">
                            <!-- Les benevoles seront ajoutes ici par JS -->
                        </div>

                        <button type="button" class="btn btn-outline" onclick="ajouterBenevole()">
                            <i class="bi bi-plus"></i> Ajouter un benevole
                        </button>
                    </div>
                </div>

                <!-- Submit -->
                <div style="text-align: center; margin-top: 24px;">
                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="bi bi-send"></i> Envoyer l'inscription
                    </button>
                </div>
            </form>

        <?php endif; ?>
    </div>

    <script>
        let benevoleIndex = 0;

        function ajouterBenevole(data = null) {
            const container = document.getElementById('benevoles-container');
            const index = benevoleIndex++;

            const html = `
                <div class="benevole-item" id="benevole-${index}">
                    <button type="button" class="btn btn-danger remove-btn" onclick="supprimerBenevole(${index})">
                        <i class="bi bi-trash"></i>
                    </button>
                    <div class="benevole-header">Benevole ${index + 1}</div>

                    <div class="row">
                        <div class="col-6">
                            <div class="form-group">
                                <label class="form-label">Nom <span class="required">*</span></label>
                                <input type="text" name="benevoles[${index}][nom]" class="form-control"
                                       value="${data ? data.nom : ''}" required>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="form-group">
                                <label class="form-label">Prenom <span class="required">*</span></label>
                                <input type="text" name="benevoles[${index}][prenom]" class="form-control"
                                       value="${data ? data.prenom : ''}" required>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-6">
                            <div class="form-group">
                                <label class="form-label">Role / Competence</label>
                                <input type="text" name="benevoles[${index}][role]" class="form-control"
                                       value="${data ? data.role : ''}" placeholder="Ex: PSE2, CE, Chauffeur...">
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="form-group">
                                <label class="form-label">&nbsp;</label>
                                <div class="checkbox-item" style="margin-top: 8px;">
                                    <input type="checkbox" name="benevoles[${index}][est_chef_detachement]"
                                           id="chef-${index}" ${data && data.est_chef_detachement ? 'checked' : ''}>
                                    <label for="chef-${index}">Chef de detachement</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Disponibilites</label>
                        <div class="checkbox-group">
                            <div class="checkbox-item">
                                <input type="checkbox" name="benevoles[${index}][dispo_mercredi]"
                                       id="mer-${index}" ${!data || data.dispo_mercredi ? 'checked' : ''}>
                                <label for="mer-${index}">Mercredi</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" name="benevoles[${index}][dispo_jeudi]"
                                       id="jeu-${index}" ${!data || data.dispo_jeudi ? 'checked' : ''}>
                                <label for="jeu-${index}">Jeudi</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" name="benevoles[${index}][dispo_vendredi]"
                                       id="ven-${index}" ${!data || data.dispo_vendredi ? 'checked' : ''}>
                                <label for="ven-${index}">Vendredi</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" name="benevoles[${index}][dispo_samedi]"
                                       id="sam-${index}" ${!data || data.dispo_samedi ? 'checked' : ''}>
                                <label for="sam-${index}">Samedi</label>
                            </div>
                            <div class="checkbox-item">
                                <input type="checkbox" name="benevoles[${index}][dispo_dimanche]"
                                       id="dim-${index}" ${!data || data.dispo_dimanche ? 'checked' : ''}>
                                <label for="dim-${index}">Dimanche</label>
                            </div>
                        </div>
                    </div>

                    <div class="checkbox-item">
                        <input type="checkbox" name="benevoles[${index}][volontaire_vac]"
                               id="vac-${index}" ${data && data.volontaire_vac ? 'checked' : ''}>
                        <label for="vac-${index}">Volontaire pour l'arene (courses de vaches)</label>
                    </div>
                </div>
            `;

            container.insertAdjacentHTML('beforeend', html);
            updateBenevoleNumbers();
        }

        function supprimerBenevole(index) {
            const element = document.getElementById('benevole-' + index);
            if (element) {
                element.remove();
                updateBenevoleNumbers();
            }
        }

        function updateBenevoleNumbers() {
            const items = document.querySelectorAll('.benevole-item');
            items.forEach((item, i) => {
                const header = item.querySelector('.benevole-header');
                if (header) {
                    header.textContent = 'Benevole ' + (i + 1);
                }
            });
        }

        // Initialiser avec les donnees existantes ou un benevole vide
        document.addEventListener('DOMContentLoaded', function() {
            <?php if (!empty($form_data['benevoles'])): ?>
                <?php foreach ($form_data['benevoles'] as $b): ?>
                    ajouterBenevole(<?= json_encode($b) ?>);
                <?php endforeach; ?>
            <?php else: ?>
                ajouterBenevole();
            <?php endif; ?>
        });
    </script>
</body>
</html>
