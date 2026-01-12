<?php
/**
 * FDB - Formulaire Public de Disponibilités
 * Généré dynamiquement depuis les questions configurées
 */

define('PROTEC64_V2', true);
define('FDB_ROOT', dirname(__DIR__));

// Démarrer la session pour la protection CSRF
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once dirname(FDB_ROOT) . '/shared/includes/config.php';
require_once dirname(FDB_ROOT) . '/shared/includes/db.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/includes/email_functions.php';



// Récupérer l'édition active
$edition = db_fetch_one("
    SELECT * FROM fdb_editions
    WHERE statut IN ('active', 'preparation')
    ORDER BY CASE statut WHEN 'active' THEN 1 WHEN 'preparation' THEN 2 END, annee DESC
    LIMIT 1
");

if (!$edition) {
    die("Aucune édition active.");
}

$edition_id = $edition['id'];
$errors = [];
$success = false;
$email_sent = false;
$step = 1;
$membre = null;
$existing_responses = [];

// Récupérer les questions actives avec leurs choix
$questions = db_fetch_all("
    SELECT * FROM fdb_questions
    WHERE edition_id = ? AND actif = 1
    ORDER BY ordre
", [$edition_id]);

foreach ($questions as &$q) {
    $q['choix'] = db_fetch_all("
        SELECT * FROM fdb_choix
        WHERE question_id = ? AND actif = 1
        ORDER BY ordre
    ", [$q['id']]);
}
unset($q);

// API de recherche (AJAX)
if (isset($_GET['action']) && $_GET['action'] === 'search') {
    header('Content-Type: application/json');
    $query = trim($_GET['q'] ?? '');

    if (strlen($query) < 2) {
        echo json_encode(['results' => []]);
        exit;
    }

    $results = db_fetch_all("
        SELECT id, nom, prenom
        FROM fdb_benevoles
        WHERE actif = 1 AND edition_id = ? AND departement_code = '64'
          AND (prenom LIKE ? OR nom LIKE ? OR CONCAT(prenom, ' ', nom) LIKE ?)
        ORDER BY prenom, nom
        LIMIT 15
    ", [$edition_id, "%$query%", "%$query%", "%$query%"]);

    echo json_encode(['results' => $results]);
    exit;
}

// Sélection d'un membre
if (isset($_POST['membre_id']) && !isset($_POST['submit_form'])) {
    CsrfProtection::validateOrDie();
    $membre_id = (int)$_POST['membre_id'];
    $membre = db_fetch_one("SELECT * FROM fdb_benevoles WHERE id = ? AND actif = 1 AND edition_id = ?", [$membre_id, $edition_id]);

    if ($membre) {
        $step = 2;
        // Charger les réponses existantes
        $responses = db_fetch_all("
            SELECT question_id, choix_id, valeur_texte
            FROM fdb_formulaire_reponses
            WHERE edition_id = ? AND benevole_id = ?
        ", [$edition_id, $membre_id]);

        foreach ($responses as $r) {
            if ($r['choix_id']) {
                $existing_responses[$r['question_id']][$r['choix_id']] = true;
            } else {
                $existing_responses[$r['question_id']]['text'] = $r['valeur_texte'];
            }
        }
    }
}

// Soumission du formulaire
if (isset($_POST['submit_form']) && isset($_POST['membre_id'])) {
    CsrfProtection::validateOrDie();
    $membre_id = (int)$_POST['membre_id'];
    $membre = db_fetch_one("SELECT * FROM fdb_benevoles WHERE id = ? AND actif = 1 AND edition_id = ?", [$membre_id, $edition_id]);

    if (!$membre) {
        $errors[] = "Bénévole non trouvé.";
    } else {
        $step = 2;

        // Validation des questions obligatoires
        foreach ($questions as $q) {
            if ($q['obligatoire']) {
                $field_name = 'q_' . $q['id'];

                if ($q['type'] === 'text') {
                    if (empty(trim($_POST[$field_name] ?? ''))) {
                        $errors[] = "La question \"" . $q['titre'] . "\" est obligatoire.";
                    }
                } else {
                    if (empty($_POST[$field_name])) {
                        $errors[] = "La question \"" . $q['titre'] . "\" est obligatoire.";
                    }
                }
            }
        }

        if (empty($errors)) {
            // Supprimer les anciennes réponses
            db_execute("DELETE FROM fdb_formulaire_reponses WHERE edition_id = ? AND benevole_id = ?",
                [$edition_id, $membre_id]);

            // Enregistrer les nouvelles réponses
            foreach ($questions as $q) {
                $field_name = 'q_' . $q['id'];

                if ($q['type'] === 'text') {
                    $value = trim($_POST[$field_name] ?? '');
                    if ($value) {
                        db_execute("
                            INSERT INTO fdb_formulaire_reponses (edition_id, benevole_id, question_id, valeur_texte)
                            VALUES (?, ?, ?, ?)
                        ", [$edition_id, $membre_id, $q['id'], $value]);
                    }
                } elseif ($q['type'] === 'radio') {
                    $choix_id = (int)($_POST[$field_name] ?? 0);
                    if ($choix_id) {
                        db_execute("
                            INSERT INTO fdb_formulaire_reponses (edition_id, benevole_id, question_id, choix_id)
                            VALUES (?, ?, ?, ?)
                        ", [$edition_id, $membre_id, $q['id'], $choix_id]);
                    }
                } else { // checkbox
                    $choix_ids = $_POST[$field_name] ?? [];
                    if (is_array($choix_ids)) {
                        foreach ($choix_ids as $choix_id) {
                            db_execute("
                                INSERT INTO fdb_formulaire_reponses (edition_id, benevole_id, question_id, choix_id)
                                VALUES (?, ?, ?, ?)
                            ", [$edition_id, $membre_id, $q['id'], (int)$choix_id]);
                        }
                    }
                }
            }

            $success = true;
            $step = 3;

            // Envoyer email de confirmation si le bénévole a un email
            if (!empty($membre['email'])) {
                // Recharger les réponses pour l'email
                $reponses_email = [];
                $responses_db = db_fetch_all("
                    SELECT question_id, choix_id, valeur_texte
                    FROM fdb_formulaire_reponses
                    WHERE edition_id = ? AND benevole_id = ?
                ", [$edition_id, $membre_id]);

                foreach ($responses_db as $r) {
                    if ($r['choix_id']) {
                        $reponses_email[$r['question_id']][$r['choix_id']] = true;
                    } else {
                        $reponses_email[$r['question_id']]['text'] = $r['valeur_texte'];
                    }
                }

                // Générer et envoyer l'email
                $email_html = fdb_generer_email_confirmation($membre, $questions, $reponses_email, $edition['annee']);
                $email_result = fdb_envoyer_email(
                    $membre['email'],
                    "Confirmation - Disponibilités Fêtes de Bayonne " . $edition['annee'],
                    $email_html
                );

                if ($email_result['success']) {
                    $email_sent = true;
                } else {
                    error_log("FDB: Échec envoi email confirmation à " . $membre['email']);
                }
            }
        }
    }
}

// Vérifier si le formulaire est configuré
$has_questions = !empty($questions);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Disponibilités Fêtes de Bayonne <?= $edition['annee'] ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --primary: #003d7a;
            --primary-light: #0066cc;
            --success: #28a745;
            --danger: #dc3545;
            --bg: #f5f7fa;
            --card-bg: #ffffff;
            --text: #333;
            --text-muted: #6c757d;
            --border: #dee2e6;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--primary) 0%, #001f3f 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container { max-width: 600px; margin: 0 auto; }

        .card {
            background: var(--card-bg);
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            overflow: hidden;
        }

        .card-header {
            background: var(--primary);
            color: white;
            padding: 24px;
            text-align: center;
        }

        .card-header h1 { font-size: 24px; margin-bottom: 8px; }
        .card-header p { opacity: 0.8; font-size: 14px; }

        .card-body { padding: 24px; }

        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-bottom: 24px;
        }

        .step-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--border);
        }

        .step-dot.active { background: var(--primary); }
        .step-dot.completed { background: var(--success); }

        .form-group { margin-bottom: 24px; }

        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--text);
            font-size: 15px;
        }

        .form-label .required { color: var(--danger); }

        .form-description {
            font-size: 13px;
            color: var(--text-muted);
            margin-top: -6px;
            margin-bottom: 10px;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 16px;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-light);
        }

        .search-results {
            background: white;
            border: 1px solid var(--border);
            border-radius: 8px;
            max-height: 300px;
            overflow-y: auto;
            display: none;
        }

        .search-result {
            padding: 12px 16px;
            cursor: pointer;
            border-bottom: 1px solid var(--border);
        }

        .search-result:hover { background: var(--bg); }
        .search-result:last-child { border-bottom: none; }

        /* Grille de choix style moderne */
        .choices-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .choice-item {
            position: relative;
        }

        .choice-item input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .choice-label {
            display: inline-block;
            padding: 12px 20px;
            background: var(--bg);
            border: 2px solid var(--border);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 14px;
            font-weight: 500;
        }

        .choice-item input:checked + .choice-label {
            background: var(--primary);
            border-color: var(--primary);
            color: white;
        }

        .choice-label:hover {
            border-color: var(--primary-light);
        }

        /* Radio style */
        .radio-choices {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .radio-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            background: var(--bg);
            border: 2px solid var(--border);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .radio-item:hover {
            border-color: var(--primary-light);
        }

        .radio-item.selected {
            background: rgba(0, 61, 122, 0.1);
            border-color: var(--primary);
        }

        .radio-item input {
            display: none;
        }

        .radio-dot {
            width: 20px;
            height: 20px;
            border: 2px solid var(--border);
            border-radius: 50%;
            position: relative;
        }

        .radio-item.selected .radio-dot {
            border-color: var(--primary);
        }

        .radio-item.selected .radio-dot::after {
            content: '';
            position: absolute;
            top: 4px;
            left: 4px;
            width: 8px;
            height: 8px;
            background: var(--primary);
            border-radius: 50%;
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .btn {
            display: inline-block;
            padding: 14px 28px;
            font-size: 16px;
            font-weight: 600;
            text-align: center;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
            width: 100%;
        }

        .btn-primary:hover { background: var(--primary-light); }

        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .alert-error {
            background: #fee2e2;
            color: #dc2626;
        }

        .member-badge {
            background: var(--primary);
            color: white;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .member-badge i { font-size: 24px; }

        .success-icon {
            font-size: 64px;
            color: var(--success);
            margin-bottom: 16px;
        }

        .empty-message {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-muted);
        }

        .empty-message i {
            font-size: 48px;
            display: block;
            margin-bottom: 16px;
        }

        @media (max-width: 480px) {
            .choices-grid { gap: 8px; }
            .choice-label { padding: 10px 14px; font-size: 13px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header">
                <h1><i class="bi bi-calendar-check"></i> Fêtes de Bayonne <?= $edition['annee'] ?></h1>
                <p>Formulaire de disponibilités - Protection Civile 64</p>
            </div>

            <div class="card-body">
                <?php if (!$has_questions): ?>
                <div class="empty-message">
                    <i class="bi bi-exclamation-circle"></i>
                    <p>Le formulaire n'est pas encore configuré.</p>
                </div>

                <?php else: ?>

                <div class="step-indicator">
                    <div class="step-dot <?= $step >= 1 ? ($step > 1 ? 'completed' : 'active') : '' ?>"></div>
                    <div class="step-dot <?= $step >= 2 ? ($step > 2 ? 'completed' : 'active') : '' ?>"></div>
                    <div class="step-dot <?= $step >= 3 ? 'active' : '' ?>"></div>
                </div>

                <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $e): ?>
                    <div><i class="bi bi-exclamation-circle"></i> <?= htmlspecialchars($e) ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if ($step === 1): ?>
                <!-- ÉTAPE 1 : Recherche -->
                <div class="form-group">
                    <label class="form-label">Recherchez votre nom</label>
                    <input type="text" id="search-input" class="form-control"
                           placeholder="Commencez à taper votre prénom..." autocomplete="off">
                    <div id="search-results" class="search-results"></div>
                </div>

                <form method="post" id="select-form" style="display: none;">
                    <?= CsrfProtection::getTokenField() ?>
                    <input type="hidden" name="membre_id" id="selected-membre-id">
                    <p style="margin-bottom: 16px; color: var(--text-muted);">
                        Sélectionné : <strong id="selected-name"></strong>
                    </p>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-arrow-right"></i> Continuer
                    </button>
                </form>

                <p style="margin-top: 24px; font-size: 13px; color: var(--text-muted); text-align: center;">
                    <i class="bi bi-info-circle"></i>
                    Vous ne trouvez pas votre nom ? Contactez votre responsable.
                </p>

                <script>
                const searchInput = document.getElementById('search-input');
                const searchResults = document.getElementById('search-results');
                const selectForm = document.getElementById('select-form');
                let debounceTimer;

                searchInput.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    const query = this.value.trim();

                    if (query.length < 2) {
                        searchResults.style.display = 'none';
                        return;
                    }

                    debounceTimer = setTimeout(() => {
                        fetch('?action=search&q=' + encodeURIComponent(query))
                            .then(r => r.json())
                            .then(data => {
                                if (data.results.length > 0) {
                                    searchResults.innerHTML = data.results.map(r =>
                                        `<div class="search-result" data-id="${r.id}" data-name="${r.prenom} ${r.nom}">
                                            <strong>${r.prenom}</strong> ${r.nom}
                                        </div>`
                                    ).join('');
                                } else {
                                    searchResults.innerHTML = '<div class="search-result" style="color: var(--text-muted);">Aucun résultat</div>';
                                }
                                searchResults.style.display = 'block';
                            });
                    }, 300);
                });

                searchResults.addEventListener('click', function(e) {
                    const result = e.target.closest('.search-result');
                    if (result && result.dataset.id) {
                        document.getElementById('selected-membre-id').value = result.dataset.id;
                        document.getElementById('selected-name').textContent = result.dataset.name;
                        searchResults.style.display = 'none';
                        searchInput.style.display = 'none';
                        selectForm.style.display = 'block';
                    }
                });

                document.addEventListener('click', function(e) {
                    if (!searchResults.contains(e.target) && e.target !== searchInput) {
                        searchResults.style.display = 'none';
                    }
                });
                </script>

                <?php elseif ($step === 2 && $membre): ?>
                <!-- ÉTAPE 2 : Formulaire -->
                <div class="member-badge">
                    <i class="bi bi-person-circle"></i>
                    <strong><?= htmlspecialchars($membre['prenom'] . ' ' . $membre['nom']) ?></strong>
                </div>

                <?php if (!empty($existing_responses)): ?>
                <div style="background: #fef3c7; color: #92400e; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px;">
                    <i class="bi bi-info-circle"></i> Vous avez déjà répondu. Vos réponses sont pré-remplies.
                </div>
                <?php endif; ?>

                <form method="post">
                    <?= CsrfProtection::getTokenField() ?>
                    <input type="hidden" name="membre_id" value="<?= $membre['id'] ?>">
                    <input type="hidden" name="submit_form" value="1">

                    <?php foreach ($questions as $q): ?>
                    <div class="form-group">
                        <label class="form-label">
                            <?= htmlspecialchars($q['titre']) ?>
                            <?php if ($q['obligatoire']): ?><span class="required">*</span><?php endif; ?>
                        </label>

                        <?php if ($q['description']): ?>
                        <p class="form-description"><?= htmlspecialchars($q['description']) ?></p>
                        <?php endif; ?>

                        <?php if ($q['type'] === 'text'): ?>
                            <textarea name="q_<?= $q['id'] ?>" class="form-control"
                                      placeholder="Votre réponse..."><?= htmlspecialchars($existing_responses[$q['id']]['text'] ?? '') ?></textarea>

                        <?php elseif ($q['type'] === 'radio'): ?>
                            <div class="radio-choices">
                                <?php foreach ($q['choix'] as $c): ?>
                                <?php $checked = isset($existing_responses[$q['id']][$c['id']]); ?>
                                <label class="radio-item <?= $checked ? 'selected' : '' ?>">
                                    <input type="radio" name="q_<?= $q['id'] ?>" value="<?= $c['id'] ?>"
                                           <?= $checked ? 'checked' : '' ?>
                                           onchange="this.closest('.radio-choices').querySelectorAll('.radio-item').forEach(el => el.classList.remove('selected')); this.closest('.radio-item').classList.add('selected');">
                                    <span class="radio-dot"></span>
                                    <span><?= htmlspecialchars($c['libelle']) ?></span>
                                </label>
                                <?php endforeach; ?>
                            </div>

                        <?php else: // checkbox ?>
                            <div class="choices-grid">
                                <?php foreach ($q['choix'] as $c): ?>
                                <?php $checked = isset($existing_responses[$q['id']][$c['id']]); ?>
                                <div class="choice-item">
                                    <input type="checkbox" name="q_<?= $q['id'] ?>[]" value="<?= $c['id'] ?>"
                                           id="c_<?= $c['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                    <label class="choice-label" for="c_<?= $c['id'] ?>">
                                        <?= htmlspecialchars($c['libelle']) ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg"></i> Envoyer
                    </button>
                </form>

                <?php elseif ($step === 3): ?>
                <!-- ÉTAPE 3 : Confirmation -->
                <div style="text-align: center; padding: 20px;">
                    <div class="success-icon"><i class="bi bi-check-circle-fill"></i></div>
                    <h2 style="margin-bottom: 16px;">Merci !</h2>
                    <p style="color: var(--text-muted); margin-bottom: 16px;">
                        Vos disponibilités ont été enregistrées avec succès.
                    </p>
                    <?php if ($email_sent): ?>
                    <p style="background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 8px; margin-bottom: 24px; font-size: 14px;">
                        <i class="bi bi-envelope-check"></i> Un récapitulatif a été envoyé à votre adresse email.
                    </p>
                    <?php elseif (!empty($membre['email'])): ?>
                    <p style="background: #fef3c7; color: #92400e; padding: 12px 16px; border-radius: 8px; margin-bottom: 24px; font-size: 14px;">
                        <i class="bi bi-exclamation-triangle"></i> L'envoi de l'email de confirmation a échoué.
                    </p>
                    <?php endif; ?>
                    <a href="formulaire.php" class="btn btn-primary" style="background: var(--border); color: var(--text);">
                        <i class="bi bi-arrow-left"></i> Nouvelle réponse
                    </a>
                </div>
                <?php endif; ?>

                <?php endif; ?>
            </div>
        </div>

        <p style="text-align: center; color: rgba(255,255,255,0.6); margin-top: 20px; font-size: 13px;">
            Protection Civile 64 - Fêtes de Bayonne <?= $edition['annee'] ?>
        </p>
    </div>
</body>
</html>
