<?php
/**
 * FDB - Formulaire Public de Disponibilités
 * Accessible sans authentification
 * Les bénévoles selectionnent leur nom dans la liste du 64
 */

define('FDB_ROOT', dirname(__DIR__));
define('PROTEC64_V2', true);
require_once FDB_ROOT . '/../shared/includes/config.php';
require_once FDB_ROOT . '/../shared/includes/db.php';
require_once FDB_ROOT . '/../shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/functions.php';

// Demarrer la session si pas deja fait
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Récupérer l'édition active (la plus recente avec statut 'active' ou 'preparation')
$edition = db_fetch_one("
    SELECT * FROM fdb_editions
    WHERE statut IN ('active', 'preparation')
    ORDER BY annee DESC LIMIT 1
");

if (!$edition) {
    $error_message = "Aucune édition active. Le formulaire n'est pas disponible pour le moment.";
}

// Récupérer les bénévoles du département 64 pour cette édition
$benevoles = [];
if ($edition) {
    $benevoles = db_fetch_all("
        SELECT id, nom, prenom, email
        FROM fdb_benevoles
        WHERE edition_id = ? AND departement_code = '64' AND actif = 1
        ORDER BY nom, prenom
    ", [$edition['id']]);
}

// Récupérer les créneaux configures pour cette édition
$creneaux_par_catégorie = [];
if ($edition) {
    $creneaux = db_fetch_all("
        SELECT * FROM fdb_disponibilites_config
        WHERE edition_id = ? AND actif = 1
        ORDER BY catégorie, ordre
    ", [$edition['id']]);

    foreach ($creneaux as $creneau) {
        $creneaux_par_catégorie[$creneau['catégorie']][] = $creneau;
    }
}

// Récupérer les catégories depuis la base de donnees
$categories_labels = [];
if ($edition) {
    try {
        $categories_db = db_fetch_all("
            SELECT code, nom FROM fdb_disponibilites_catégories
            WHERE edition_id = ? AND actif = 1
            ORDER BY ordre
        ", [$edition['id']]);
        foreach ($categories_db as $cat) {
            $categories_labels[$cat['code']] = $cat['nom'];
        }
    } catch (Exception $e) {
        // Fallback si la table n'existe pas encore
        $categories_labels = [
            'dps_nuit' => 'DPS NUIT',
            'dps_jour' => 'DPS JOURNEE',
            'logistique' => 'LOGISTIQUE',
            'universite' => 'DPS UNIVERSITE',
            'vaches' => 'COURSES DE VACHES',
            'evenement' => 'EVENEMENTS SPECIFIQUES'
        ];
    }
}

// Traitement du formulaire
$message = '';
$message_type = '';
$benevole_selectionne = null;
$disponibilités_existantes = [];

// Etape 1: Selection du bénévole
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    CsrfProtection::validateOrDie();

    if ($_POST['action'] === 'select_bénévole') {
        $benevole_id = (int)($_POST['benevole_id'] ?? 0);
        if ($benevole_id) {
            $_SESSION['fdb_dispo_benevole_id'] = $benevole_id;
            $benevole_selectionne = db_fetch_one("SELECT * FROM fdb_benevoles WHERE id = ?", [$benevole_id]);

            // Charger ses disponibilités existantes
            if ($benevole_selectionne && $edition) {
                $dispos = db_fetch_all("
                    SELECT config_id, réponse FROM fdb_disponibilites
                    WHERE edition_id = ? AND benevole_id = ?
                ", [$edition['id'], $benevole_id]);

                foreach ($dispos as $d) {
                    $disponibilités_existantes[$d['config_id']] = $d['réponse'];
                }

                // Charger le commentaire
                $commentaire = db_fetch_one("
                    SELECT * FROM fdb_disponibilites_commentaires
                    WHERE edition_id = ? AND benevole_id = ?
                ", [$edition['id'], $benevole_id]);
            }
        }
    }

    // Etape 2: Enregistrement des disponibilités
    if ($_POST['action'] === 'save_disponibilités') {
        $benevole_id = (int)($_SESSION['fdb_dispo_benevole_id'] ?? 0);

        if ($benevole_id && $edition) {
            $benevole_selectionne = db_fetch_one("SELECT * FROM fdb_benevoles WHERE id = ?", [$benevole_id]);

            try {
                // Supprimer les anciennes réponses
                db_execute("DELETE FROM fdb_disponibilites WHERE edition_id = ? AND benevole_id = ?",
                    [$edition['id'], $benevole_id]);

                // Enregistrer les nouvelles réponses
                foreach ($_POST['dispo'] ?? [] as $config_id => $réponse) {
                    if ($réponse !== '') {
                        db_execute("
                            INSERT INTO fdb_disponibilites (edition_id, benevole_id, config_id, réponse)
                            VALUES (?, ?, ?, ?)
                        ", [$edition['id'], $benevole_id, (int)$config_id, $réponse]);
                    }
                }

                // Enregistrer ou mettre a jour le commentaire
                $commentaire_texte = trim($_POST['commentaire'] ?? '');
                $email_contact = trim($_POST['email_contact'] ?? '');
                $telephone_contact = trim($_POST['telephone_contact'] ?? '');

                db_execute("DELETE FROM fdb_disponibilites_commentaires WHERE edition_id = ? AND benevole_id = ?",
                    [$edition['id'], $benevole_id]);

                if ($commentaire_texte || $email_contact || $telephone_contact) {
                    db_execute("
                        INSERT INTO fdb_disponibilites_commentaires
                        (edition_id, benevole_id, commentaire, email_contact, telephone_contact)
                        VALUES (?, ?, ?, ?, ?)
                    ", [$edition['id'], $benevole_id, $commentaire_texte, $email_contact, $telephone_contact]);
                }

                $message = "Vos disponibilités ont ete enregistrees avec succes !";
                $message_type = "success";

                // Recharger les disponibilités
                $dispos = db_fetch_all("
                    SELECT config_id, réponse FROM fdb_disponibilites
                    WHERE edition_id = ? AND benevole_id = ?
                ", [$edition['id'], $benevole_id]);

                foreach ($dispos as $d) {
                    $disponibilités_existantes[$d['config_id']] = $d['réponse'];
                }

                $commentaire = db_fetch_one("
                    SELECT * FROM fdb_disponibilites_commentaires
                    WHERE edition_id = ? AND benevole_id = ?
                ", [$edition['id'], $benevole_id]);

            } catch (Exception $e) {
                $message = "Erreur lors de l'enregistrement: " . $e->getMessage();
                $message_type = "error";
            }
        }
    }
}

// Si bénévole en session, le récupérer
if (!$benevole_selectionne && isset($_SESSION['fdb_dispo_benevole_id'])) {
    $benevole_id = $_SESSION['fdb_dispo_benevole_id'];
    $benevole_selectionne = db_fetch_one("SELECT * FROM fdb_benevoles WHERE id = ?", [$benevole_id]);

    if ($benevole_selectionne && $edition) {
        $dispos = db_fetch_all("
            SELECT config_id, réponse FROM fdb_disponibilites
            WHERE edition_id = ? AND benevole_id = ?
        ", [$edition['id'], $benevole_id]);

        foreach ($dispos as $d) {
            $disponibilités_existantes[$d['config_id']] = $d['réponse'];
        }

        $commentaire = db_fetch_one("
            SELECT * FROM fdb_disponibilites_commentaires
            WHERE edition_id = ? AND benevole_id = ?
        ", [$edition['id'], $benevole_id]);
    }
}

// Fonction pour echapper HTML
function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Disponibilités - Fêtes de Bayonne <?= $edition ? $edition['annee'] : '' ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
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
            --fdb-warning: #ffc107;
            --fdb-danger: #dc3545;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--fdb-bg);
            color: var(--fdb-text);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
            padding: 30px;
            background: var(--fdb-card-bg);
            border-radius: 12px;
            border: 1px solid var(--fdb-border);
        }

        .header-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-bottom: 10px;
        }

        .header-logo i {
            font-size: 36px;
            color: var(--fdb-primary-light);
        }

        .header h1 {
            font-size: 28px;
            font-weight: 700;
        }

        .header-year {
            font-size: 48px;
            font-weight: 800;
            color: var(--fdb-primary-light);
            margin: 10px 0;
        }

        .header-subtitle {
            color: var(--fdb-text-muted);
            font-size: 16px;
        }

        .card {
            background: var(--fdb-card-bg);
            border: 1px solid var(--fdb-border);
            border-radius: 12px;
            margin-bottom: 20px;
            overflow: hidden;
        }

        .card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--fdb-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-header h2 {
            font-size: 18px;
            font-weight: 600;
            margin: 0;
        }

        .card-header i {
            font-size: 20px;
            color: var(--fdb-primary-light);
        }

        .card-body {
            padding: 20px;
        }

        .alert {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-success {
            background: rgba(40, 167, 69, 0.2);
            color: var(--fdb-success);
            border: 1px solid rgba(40, 167, 69, 0.3);
        }

        .alert-error {
            background: rgba(220, 53, 69, 0.2);
            color: var(--fdb-danger);
            border: 1px solid rgba(220, 53, 69, 0.3);
        }

        .alert-info {
            background: rgba(0, 102, 204, 0.2);
            color: var(--fdb-primary-light);
            border: 1px solid rgba(0, 102, 204, 0.3);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-select, .form-control {
            width: 100%;
            padding: 12px 14px;
            background: var(--fdb-bg);
            border: 1px solid var(--fdb-border);
            border-radius: 8px;
            color: var(--fdb-text);
            font-size: 15px;
        }

        .form-select:focus, .form-control:focus {
            outline: none;
            border-color: var(--fdb-primary-light);
        }

        .search-input {
            position: relative;
        }

        .search-input input {
            padding-left: 40px;
        }

        .search-input i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--fdb-text-muted);
        }

        .bénévole-list {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid var(--fdb-border);
            border-radius: 8px;
            margin-top: 10px;
        }

        .bénévole-item {
            padding: 12px 16px;
            border-bottom: 1px solid var(--fdb-border);
            cursor: pointer;
            transition: background 0.2s;
        }

        .bénévole-item:last-child {
            border-bottom: none;
        }

        .bénévole-item:hover {
            background: rgba(255, 255, 255, 0.05);
        }

        .bénévole-item.selected {
            background: var(--fdb-primary);
        }

        .bénévole-name {
            font-weight: 500;
        }

        .bénévole-email {
            font-size: 12px;
            color: var(--fdb-text-muted);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }

        .btn-primary {
            background: var(--fdb-primary);
            color: white;
        }

        .btn-primary:hover {
            background: var(--fdb-primary-light);
        }

        .btn-success {
            background: var(--fdb-success);
            color: white;
        }

        .btn-success:hover {
            background: #218838;
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--fdb-border);
            color: var(--fdb-text);
        }

        .btn-outline:hover {
            background: rgba(255, 255, 255, 0.05);
        }

        .btn-block {
            width: 100%;
            justify-content: center;
        }

        /* Section catégories */
        .category-section {
            margin-bottom: 30px;
        }

        .category-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--fdb-primary-light);
            margin-bottom: 16px;
            padding-bottom: 8px;
            border-bottom: 2px solid var(--fdb-primary);
        }

        .créneaux-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 12px;
        }

        .créneau-item {
            background: var(--fdb-bg);
            border: 1px solid var(--fdb-border);
            border-radius: 8px;
            padding: 14px;
        }

        .créneau-name {
            font-weight: 500;
            margin-bottom: 4px;
        }

        .créneau-desc {
            font-size: 12px;
            color: var(--fdb-text-muted);
            margin-bottom: 10px;
        }

        .créneau-options {
            display: flex;
            gap: 8px;
        }

        .créneau-option {
            flex: 1;
            text-align: center;
        }

        .créneau-option input {
            display: none;
        }

        .créneau-option label {
            display: block;
            padding: 8px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s;
            border: 1px solid var(--fdb-border);
        }

        .créneau-option input:checked + label.oui {
            background: var(--fdb-success);
            border-color: var(--fdb-success);
            color: white;
        }

        .créneau-option input:checked + label.non {
            background: var(--fdb-danger);
            border-color: var(--fdb-danger);
            color: white;
        }

        .créneau-option input:checked + label.peut-etre {
            background: var(--fdb-warning);
            border-color: var(--fdb-warning);
            color: #333;
        }

        .créneau-option label:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        /* Bénévole selectionne */
        .selected-bénévole {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px;
            background: rgba(0, 102, 204, 0.1);
            border: 1px solid var(--fdb-primary);
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .selected-bénévole-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .selected-bénévole-avatar {
            width: 48px;
            height: 48px;
            background: var(--fdb-primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 18px;
        }

        .selected-bénévole-name {
            font-weight: 600;
            font-size: 18px;
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .footer-note {
            text-align: center;
            color: var(--fdb-text-muted);
            font-size: 13px;
            margin-top: 20px;
        }

        /* Responsive */
        @media (max-width: 600px) {
            .créneaux-grid {
                grid-template-columns: 1fr;
            }

            .header-year {
                font-size: 36px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="header-logo">
                <i class="bi bi-calendar-heart"></i>
                <h1>Fêtes de Bayonne</h1>
            </div>
            <?php if ($edition): ?>
            <div class="header-year"><?= h($edition['annee']) ?></div>
            <div class="header-subtitle">Formulaire de disponibilités - DPS PC64</div>
            <?php endif; ?>
        </div>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-error">
                <i class="bi bi-exclamation-circle"></i>
                <?= h($error_message) ?>
            </div>
        <?php elseif (empty($benevoles)): ?>
            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i>
                Aucun bénévole trouvé pour cette édition. Veuillez contacter l'administrateur.
            </div>
        <?php elseif (!$benevole_selectionne): ?>
            <!-- Etape 1: Selection du bénévole -->
            <div class="card">
                <div class="card-header">
                    <i class="bi bi-person-check"></i>
                    <h2>Identification</h2>
                </div>
                <div class="card-body">
                    <p style="margin-bottom: 20px; color: var(--fdb-text-muted);">
                        Recherchez et selectionnez votre nom dans la liste des bénévoles du département 64.
                    </p>

                    <div class="form-group">
                        <div class="search-input">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control" id="searchBénévole"
                                   placeholder="Rechercher par nom ou prenom...">
                        </div>
                    </div>

                    <form method="post" id="formSelectBénévole">
                        <?= CsrfProtection::getTokenField() ?>
                        <input type="hidden" name="action" value="select_bénévole">
                        <input type="hidden" name="benevole_id" id="selectedBénévoleId" value="">

                        <div class="bénévole-list" id="bénévoleList">
                            <?php foreach ($benevoles as $b): ?>
                            <div class="bénévole-item" data-id="<?= $b['id'] ?>"
                                 data-search="<?= h(strtolower($b['nom'] . ' ' . $b['prenom'])) ?>">
                                <div class="bénévole-name"><?= h($b['nom'] . ' ' . $b['prenom']) ?></div>
                                <?php if ($b['email']): ?>
                                <div class="bénévole-email"><?= h($b['email']) ?></div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block" id="btnContinue" style="margin-top: 20px;" disabled>
                            <i class="bi bi-arrow-right"></i>
                            Continuer
                        </button>
                    </form>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const searchInput = document.getElementById('searchBénévole');
                const bénévoleList = document.getElementById('bénévoleList');
                const items = bénévoleList.querySelectorAll('.bénévole-item');
                const selectedInput = document.getElementById('selectedBénévoleId');
                const btnContinue = document.getElementById('btnContinue');

                // Filtrage
                searchInput.addEventListener('input', function() {
                    const search = this.value.toLowerCase();
                    items.forEach(item => {
                        const match = item.dataset.search.includes(search);
                        item.style.display = match ? '' : 'none';
                    });
                });

                // Selection
                items.forEach(item => {
                    item.addEventListener('click', function() {
                        items.forEach(i => i.classList.remove('selected'));
                        this.classList.add('selected');
                        selectedInput.value = this.dataset.id;
                        btnContinue.disabled = false;
                    });
                });
            });
            </script>

        <?php else: ?>
            <!-- Etape 2: Formulaire de disponibilités -->

            <?php if ($message): ?>
            <div class="alert alert-<?= $message_type ?>">
                <i class="bi bi-<?= $message_type === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
                <?= h($message) ?>
            </div>
            <?php endif; ?>

            <div class="selected-bénévole">
                <div class="selected-bénévole-info">
                    <div class="selected-bénévole-avatar">
                        <?= h(strtoupper(substr($benevole_selectionne['prenom'], 0, 1) . substr($benevole_selectionne['nom'], 0, 1))) ?>
                    </div>
                    <div>
                        <div class="selected-bénévole-name"><?= h($benevole_selectionne['nom'] . ' ' . $benevole_selectionne['prenom']) ?></div>
                        <div style="color: var(--fdb-text-muted); font-size: 13px;">Bénévole PC64</div>
                    </div>
                </div>
                <a href="?reset=1" class="btn btn-outline" onclick="<?php unset($_SESSION['fdb_dispo_benevole_id']); ?>">
                    <i class="bi bi-arrow-left"></i>
                    Changer
                </a>
            </div>

            <form method="post">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="action" value="save_disponibilités">

                <?php foreach ($creneaux_par_catégorie as $categorie => $creneaux): ?>
                <div class="card category-section">
                    <div class="card-header">
                        <i class="bi bi-calendar-check"></i>
                        <h2><?= h($categories_labels[$categorie] ?? ucfirst($categorie)) ?></h2>
                    </div>
                    <div class="card-body">
                        <div class="créneaux-grid">
                            <?php foreach ($creneaux as $creneau): ?>
                            <div class="créneau-item">
                                <div class="créneau-name"><?= h($creneau['nom']) ?></div>
                                <?php if ($creneau['description']): ?>
                                <div class="créneau-desc"><?= h($creneau['description']) ?></div>
                                <?php endif; ?>

                                <?php if ($creneau['type_réponse'] === 'oui_non'): ?>
                                <div class="créneau-options">
                                    <div class="créneau-option">
                                        <input type="radio" name="dispo[<?= $creneau['id'] ?>]" value="oui"
                                               id="créneau_<?= $creneau['id'] ?>_oui"
                                               <?= ($disponibilités_existantes[$creneau['id']] ?? '') === 'oui' ? 'checked' : '' ?>>
                                        <label for="créneau_<?= $creneau['id'] ?>_oui" class="oui">Oui</label>
                                    </div>
                                    <div class="créneau-option">
                                        <input type="radio" name="dispo[<?= $creneau['id'] ?>]" value="non"
                                               id="créneau_<?= $creneau['id'] ?>_non"
                                               <?= ($disponibilités_existantes[$creneau['id']] ?? '') === 'non' ? 'checked' : '' ?>>
                                        <label for="créneau_<?= $creneau['id'] ?>_non" class="non">Non</label>
                                    </div>
                                </div>
                                <?php else: ?>
                                <div class="créneau-options">
                                    <div class="créneau-option">
                                        <input type="radio" name="dispo[<?= $creneau['id'] ?>]" value="oui"
                                               id="créneau_<?= $creneau['id'] ?>_oui"
                                               <?= ($disponibilités_existantes[$creneau['id']] ?? '') === 'oui' ? 'checked' : '' ?>>
                                        <label for="créneau_<?= $creneau['id'] ?>_oui" class="oui">Oui</label>
                                    </div>
                                    <div class="créneau-option">
                                        <input type="radio" name="dispo[<?= $creneau['id'] ?>]" value="peut-etre"
                                               id="créneau_<?= $creneau['id'] ?>_pe"
                                               <?= ($disponibilités_existantes[$creneau['id']] ?? '') === 'peut-etre' ? 'checked' : '' ?>>
                                        <label for="créneau_<?= $creneau['id'] ?>_pe" class="peut-etre">?</label>
                                    </div>
                                    <div class="créneau-option">
                                        <input type="radio" name="dispo[<?= $creneau['id'] ?>]" value="non"
                                               id="créneau_<?= $creneau['id'] ?>_non"
                                               <?= ($disponibilités_existantes[$creneau['id']] ?? '') === 'non' ? 'checked' : '' ?>>
                                        <label for="créneau_<?= $creneau['id'] ?>_non" class="non">Non</label>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- Section commentaires -->
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-chat-dots"></i>
                        <h2>Informations complémentaires</h2>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label class="form-label">Email de contact</label>
                            <input type="email" name="email_contact" class="form-control"
                                   value="<?= h($commentaire['email_contact'] ?? $benevole_selectionne['email'] ?? '') ?>"
                                   placeholder="votre.email@exemple.fr">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Telephone</label>
                            <input type="tel" name="telephone_contact" class="form-control"
                                   value="<?= h($commentaire['telephone_contact'] ?? '') ?>"
                                   placeholder="06 XX XX XX XX">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Commentaire / Remarques</label>
                            <textarea name="commentaire" class="form-control"
                                      placeholder="Indiquez ici toute information utile (contraintes, preferences, etc.)"><?= h($commentaire['commentaire'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-success btn-block" style="margin-top: 10px;">
                    <i class="bi bi-check-lg"></i>
                    Enregistrer mes disponibilités
                </button>
            </form>

            <p class="footer-note">
                Vous pouvez revenir modifier vos disponibilités a tout moment.
            </p>
        <?php endif; ?>
    </div>
</body>
</html>
<?php
// Gerer le reset de session
if (isset($_GET['reset'])) {
    unset($_SESSION['fdb_dispo_benevole_id']);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}
?>
