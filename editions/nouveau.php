<?php
/**
 * FDB - Créer / Modifier une édition
 * Page autonome sans menu latéral
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

// Vérifier permission admin
if (!fdb_has_permission('admin')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url());
    exit;
}

$base_url = fdb_base_url();
$user = fdb_get_current_user();
$edition = null;
$is_edit = false;
$errors = [];

// Mode édition
if (isset($_GET['id'])) {
    $edition = db_fetch_one("SELECT * FROM fdb_editions WHERE id = ?", [(int)$_GET['id']]);
    if (!$edition) {
        fdb_set_flash('Édition non trouvée', 'error');
        header('Location: ' . $base_url);
        exit;
    }
    $is_edit = true;
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    // DEBUG - Afficher ce qui est reçu
    error_log("FDB Edition POST - GET: " . print_r($_GET, true));
    error_log("FDB Edition POST - POST: " . print_r($_POST, true));
    error_log("FDB Edition POST - is_edit before: " . ($is_edit ? 'true' : 'false'));

    // Récupérer l'ID depuis le champ hidden (mode édition)
    if (!empty($_POST['edition_id'])) {
        $edition = db_fetch_one("SELECT * FROM fdb_editions WHERE id = ?", [(int)$_POST['edition_id']]);
        if ($edition) {
            $is_edit = true;
            error_log("FDB Edition POST - Edition loaded from POST: " . $edition['id']);
        }
    }

    $annee = (int)$_POST['annee'];
    $nom = trim($_POST['nom'] ?? '');
    $date_debut = $_POST['date_debut'];
    $date_fin = $_POST['date_fin'];

    // Tarifs
    $tarif_heure_is = floatval(str_replace(',', '.', $_POST['tarif_heure_is'] ?? 4.00));
    $tarif_jour_vps = floatval(str_replace(',', '.', $_POST['tarif_jour_vps'] ?? 290.00));
    $tarif_jour_vtp = floatval(str_replace(',', '.', $_POST['tarif_jour_vtp'] ?? 100.00));
    $tarif_jour_vl = floatval(str_replace(',', '.', $_POST['tarif_jour_vl'] ?? 75.00));
    $tarif_km = floatval(str_replace(',', '.', $_POST['tarif_km'] ?? 0.50));
    $km_locaux_vps_jour = (int)($_POST['km_locaux_vps_jour'] ?? 40);
    $km_locaux_vtp_jour = (int)($_POST['km_locaux_vtp_jour'] ?? 10);

    // Validations
    if ($annee < 2020 || $annee > 2050) {
        $errors[] = 'Année invalide (2020-2050)';
    }

    if (empty($date_debut) || empty($date_fin)) {
        $errors[] = 'Les dates de début et fin sont obligatoires';
    } elseif ($date_debut > $date_fin) {
        $errors[] = 'La date de début doit être avant la date de fin';
    }

    // Vérifier unicité de l'année
    $existing = db_fetch_one(
        "SELECT id FROM fdb_editions WHERE annee = ? AND id != ?",
        [$annee, $is_edit ? $edition['id'] : 0]
    );
    if ($existing) {
        $errors[] = 'Une édition existe déjà pour l\'année ' . $annee;
    }

    error_log("FDB Edition POST - Errors: " . print_r($errors, true));
    error_log("FDB Edition POST - is_edit final: " . ($is_edit ? 'true' : 'false'));

    if (empty($errors)) {
        error_log("FDB Edition POST - No errors, proceeding with save");
        $data = [
            'annee' => $annee,
            'nom' => $nom ?: "Fêtes de Bayonne $annee",
            'date_debut' => $date_debut,
            'date_fin' => $date_fin,
            'tarif_heure_is' => $tarif_heure_is,
            'tarif_jour_vps' => $tarif_jour_vps,
            'tarif_jour_vtp' => $tarif_jour_vtp,
            'tarif_jour_vl' => $tarif_jour_vl,
            'tarif_km' => $tarif_km,
            'km_locaux_vps_jour' => $km_locaux_vps_jour,
            'km_locaux_vtp_jour' => $km_locaux_vtp_jour
        ];

        // Ajouter statut seulement pour nouvelle édition
        if (!$is_edit) {
            $data['statut'] = 'preparation';
        }

        if ($is_edit) {
            $set_parts = [];
            $values = [];
            foreach ($data as $key => $value) {
                $set_parts[] = "$key = ?";
                $values[] = $value;
            }
            $values[] = $edition['id'];

            try {
                $sql = "UPDATE fdb_editions SET " . implode(', ', $set_parts) . ", updated_at = NOW() WHERE id = ?";

                // DEBUG: écrire dans un fichier pour voir ce qui se passe
                $debug_file = FDB_ROOT . '/debug_update.txt';
                file_put_contents($debug_file, date('Y-m-d H:i:s') . "\n");
                file_put_contents($debug_file, "SQL: $sql\n", FILE_APPEND);
                file_put_contents($debug_file, "Values: " . print_r($values, true) . "\n", FILE_APPEND);
                file_put_contents($debug_file, "Edition ID: " . $edition['id'] . "\n", FILE_APPEND);

                $result = db_execute($sql, $values);

                file_put_contents($debug_file, "Result (rows affected): $result\n", FILE_APPEND);

                if ($result === 0) {
                    // Vérifier si c'est parce que rien n'a changé ou si c'est une erreur
                    $check = db_fetch_one("SELECT * FROM fdb_editions WHERE id = ?", [$edition['id']]);
                    file_put_contents($debug_file, "Check after update: " . print_r($check, true) . "\n", FILE_APPEND);

                    if (!$check) {
                        $errors[] = 'Erreur: l\'édition n\'existe plus dans la base de données';
                    } else {
                        // Les données sont peut-être identiques, on considère ça comme un succès
                        fdb_set_flash('Édition ' . $annee . ' enregistrée', 'success');
                        header('Location: ' . $base_url . '/editions/voir.php?id=' . $edition['id']);
                        exit;
                    }
                } else {
                    fdb_set_flash('Édition ' . $annee . ' modifiée avec succès', 'success');
                    header('Location: ' . $base_url . '/editions/voir.php?id=' . $edition['id']);
                    exit;
                }
            } catch (Exception $e) {
                error_log("FDB Edition UPDATE - Exception: " . $e->getMessage());
                $errors[] = 'Erreur base de données: ' . $e->getMessage();
            }
        } else {
            try {
                $columns = implode(', ', array_keys($data));
                $placeholders = implode(', ', array_fill(0, count($data), '?'));
                db_execute(
                    "INSERT INTO fdb_editions ($columns) VALUES ($placeholders)",
                    array_values($data)
                );
                fdb_set_flash('Édition ' . $annee . ' créée avec succès', 'success');

                // Retourner à la page de sélection des éditions
                header('Location: ' . $base_url);
                exit;
            } catch (Exception $e) {
                $errors[] = 'Erreur base de données: ' . $e->getMessage();
            }
        }
    }
}

// Valeurs par défaut pour nouvelle édition
if (!$edition) {
    $next_year = date('Y');
    $exists = db_fetch_one("SELECT id FROM fdb_editions WHERE annee = ?", [$next_year]);
    if ($exists) {
        $next_year = date('Y') + 1;
    }

    $edition = [
        'annee' => $next_year,
        'nom' => "Fêtes de Bayonne $next_year",
        'date_debut' => $next_year . '-07-24',
        'date_fin' => $next_year . '-07-28',
        'tarif_heure_is' => 4.00,
        'tarif_jour_vps' => 290.00,
        'tarif_jour_vtp' => 100.00,
        'tarif_jour_vl' => 75.00,
        'tarif_km' => 0.50,
        'km_locaux_vps_jour' => 40,
        'km_locaux_vtp_jour' => 10
    ];
}

$page_title = $is_edit ? 'Modifier édition ' . $edition['annee'] : 'Nouvelle édition';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> - FDB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --fdb-bg: #1a1d23;
            --fdb-card-bg: #242830;
            --fdb-border: #3a3f4b;
            --fdb-text: #e0e0e0;
            --fdb-text-muted: #888;
            --fdb-primary: #004080;
            --fdb-primary-light: #0066cc;
            --fdb-success: #28a745;
            --fdb-danger: #dc3545;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--fdb-bg);
            color: var(--fdb-text);
            min-height: 100vh;
        }

        .fdb-header {
            background: var(--fdb-card-bg);
            border-bottom: 1px solid var(--fdb-border);
            padding: 16px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .fdb-header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .fdb-back {
            color: var(--fdb-text-muted);
            text-decoration: none;
            padding: 8px;
            border-radius: 6px;
            transition: all 0.2s;
        }

        .fdb-back:hover {
            background: rgba(255,255,255,0.1);
            color: var(--fdb-text);
        }

        .fdb-header h1 {
            font-size: 20px;
            font-weight: 600;
        }

        .fdb-main {
            max-width: 800px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .fdb-card {
            background: var(--fdb-card-bg);
            border: 1px solid var(--fdb-border);
            border-radius: 12px;
            margin-bottom: 24px;
        }

        .fdb-card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--fdb-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .fdb-card-header h2 {
            font-size: 16px;
            font-weight: 600;
        }

        .fdb-card-body {
            padding: 20px;
        }

        .fdb-form-row {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .fdb-form-group {
            flex: 1;
            min-width: 150px;
        }

        .fdb-label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            font-size: 14px;
        }

        .fdb-label .required {
            color: var(--fdb-danger);
        }

        .fdb-input {
            width: 100%;
            padding: 10px 12px;
            background: var(--fdb-bg);
            border: 1px solid var(--fdb-border);
            border-radius: 6px;
            color: var(--fdb-text);
            font-size: 14px;
        }

        .fdb-input:focus {
            outline: none;
            border-color: var(--fdb-primary);
        }

        .fdb-input-big {
            font-size: 32px;
            font-weight: 700;
            text-align: center;
            padding: 16px;
        }

        .fdb-help {
            font-size: 12px;
            color: var(--fdb-text-muted);
            margin-top: 4px;
        }

        .fdb-divider {
            border: none;
            border-top: 1px solid var(--fdb-border);
            margin: 20px 0;
        }

        .fdb-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            padding-top: 16px;
        }

        .fdb-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }

        .fdb-btn-primary {
            background: var(--fdb-primary);
            color: white;
        }

        .fdb-btn-primary:hover {
            background: var(--fdb-primary-light);
        }

        .fdb-btn-outline {
            background: transparent;
            border: 1px solid var(--fdb-border);
            color: var(--fdb-text);
        }

        .fdb-btn-outline:hover {
            border-color: var(--fdb-text-muted);
        }

        .fdb-alert {
            display: flex;
            gap: 12px;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
            background: rgba(220, 53, 69, 0.15);
            border: 1px solid var(--fdb-danger);
            color: #ff6b6b;
        }

        .fdb-alert ul {
            margin: 8px 0 0;
            padding-left: 20px;
        }
    </style>
</head>
<body>
    <header class="fdb-header">
        <div class="fdb-header-left">
            <a href="<?= $is_edit ? $base_url . '/editions/voir.php?id=' . $edition['id'] : $base_url ?>" class="fdb-back">
                <i class="bi bi-arrow-left"></i>
            </a>
            <h1><?= $page_title ?></h1>
        </div>
    </header>

    <main class="fdb-main">
        <?php if (isset($_GET['debug'])): ?>
        <div style="background: #1a3a1a; border: 1px solid #2a5a2a; padding: 16px; border-radius: 8px; margin-bottom: 24px; font-family: monospace; font-size: 12px;">
            <strong style="color: #4a4;">DEBUG INFO:</strong><br>
            is_edit: <?= $is_edit ? 'TRUE' : 'FALSE' ?><br>
            edition_id: <?= $edition['id'] ?? 'NULL' ?><br>
            GET: <?= fdb_h(print_r($_GET, true)) ?><br>
            POST count: <?= count($_POST) ?><br>
            <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
            POST edition_id: <?= $_POST['edition_id'] ?? 'NOT SET' ?><br>
            POST annee: <?= $_POST['annee'] ?? 'NOT SET' ?><br>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
        <div class="fdb-alert">
            <i class="bi bi-exclamation-triangle"></i>
            <div>
                <strong>Erreur(s) :</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                    <li><?= fdb_h($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>

        <form method="post" action="<?= $is_edit ? '?id=' . (int)$edition['id'] . (isset($_GET['debug']) ? '&debug=1' : '') : '' ?>">
            <?= CsrfProtection::getTokenField() ?>
            <?php if ($is_edit): ?>
            <input type="hidden" name="edition_id" value="<?= (int)$edition['id'] ?>">
            <?php endif; ?>

            <!-- Informations générales -->
            <div class="fdb-card">
                <div class="fdb-card-header">
                    <i class="bi bi-info-circle"></i>
                    <h2>Informations générales</h2>
                </div>
                <div class="fdb-card-body">
                    <div class="fdb-form-row">
                        <div class="fdb-form-group" style="flex: 0 0 180px;">
                            <label class="fdb-label">Année <span class="required">*</span></label>
                            <input type="number" name="annee" class="fdb-input fdb-input-big"
                                   value="<?= fdb_h($edition['annee']) ?>"
                                   min="2020" max="2050" required>
                        </div>
                        <div class="fdb-form-group">
                            <label class="fdb-label">Nom de l'édition</label>
                            <input type="text" name="nom" class="fdb-input"
                                   value="<?= fdb_h($edition['nom'] ?? '') ?>"
                                   placeholder="Ex: Fêtes de Bayonne 2025">
                            <div class="fdb-help">Laissez vide pour générer automatiquement</div>
                        </div>
                    </div>

                    <div class="fdb-form-row">
                        <div class="fdb-form-group">
                            <label class="fdb-label">Date de début <span class="required">*</span></label>
                            <input type="date" name="date_debut" class="fdb-input"
                                   value="<?= fdb_h($edition['date_debut']) ?>" required>
                        </div>
                        <div class="fdb-form-group">
                            <label class="fdb-label">Date de fin <span class="required">*</span></label>
                            <input type="date" name="date_fin" class="fdb-input"
                                   value="<?= fdb_h($edition['date_fin']) ?>" required>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tarifs -->
            <div class="fdb-card">
                <div class="fdb-card-header">
                    <i class="bi bi-currency-euro"></i>
                    <h2>Tarifs de remboursement</h2>
                </div>
                <div class="fdb-card-body">
                    <div class="fdb-form-row">
                        <div class="fdb-form-group">
                            <label class="fdb-label">Heure IS (€/h)</label>
                            <input type="number" name="tarif_heure_is" class="fdb-input"
                                   value="<?= number_format($edition['tarif_heure_is'], 2, '.', '') ?>"
                                   step="0.01" min="0">
                            <div class="fdb-help">Indemnités Secouriste</div>
                        </div>
                        <div class="fdb-form-group">
                            <label class="fdb-label">VPS (€/jour)</label>
                            <input type="number" name="tarif_jour_vps" class="fdb-input"
                                   value="<?= number_format($edition['tarif_jour_vps'], 2, '.', '') ?>"
                                   step="0.01" min="0">
                        </div>
                        <div class="fdb-form-group">
                            <label class="fdb-label">VTP (€/jour)</label>
                            <input type="number" name="tarif_jour_vtp" class="fdb-input"
                                   value="<?= number_format($edition['tarif_jour_vtp'], 2, '.', '') ?>"
                                   step="0.01" min="0">
                        </div>
                        <div class="fdb-form-group">
                            <label class="fdb-label">VL (€/jour)</label>
                            <input type="number" name="tarif_jour_vl" class="fdb-input"
                                   value="<?= number_format($edition['tarif_jour_vl'], 2, '.', '') ?>"
                                   step="0.01" min="0">
                        </div>
                    </div>

                    <hr class="fdb-divider">

                    <div class="fdb-form-row">
                        <div class="fdb-form-group">
                            <label class="fdb-label">Tarif kilométrique (€/km)</label>
                            <input type="number" name="tarif_km" class="fdb-input"
                                   value="<?= number_format($edition['tarif_km'], 4, '.', '') ?>"
                                   step="0.01" min="0">
                        </div>
                        <div class="fdb-form-group">
                            <label class="fdb-label">Km locaux VPS/jour</label>
                            <input type="number" name="km_locaux_vps_jour" class="fdb-input"
                                   value="<?= $edition['km_locaux_vps_jour'] ?>" min="0">
                            <div class="fdb-help">Km forfaitaires par jour</div>
                        </div>
                        <div class="fdb-form-group">
                            <label class="fdb-label">Km locaux VTP/jour</label>
                            <input type="number" name="km_locaux_vtp_jour" class="fdb-input"
                                   value="<?= $edition['km_locaux_vtp_jour'] ?>" min="0">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Boutons -->
            <div class="fdb-actions">
                <a href="<?= $is_edit ? $base_url . '/editions/voir.php?id=' . $edition['id'] : $base_url ?>" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x-lg"></i> Annuler
                </a>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-check-lg"></i>
                    <?= $is_edit ? 'Enregistrer' : 'Créer l\'édition' ?>
                </button>
            </div>
        </form>
    </main>
</body>
</html>
