<?php
/**
 * FDB - Page d'accueil
 * Sélection de l'édition (sans menu latéral)
 */

define('FDB_ROOT', __DIR__);

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$base_url = fdb_base_url();
$can_edit = fdb_has_permission('admin');

// Récupérer les éditions
// nb_bénévoles = uniquement ceux qui ont au moins une affectation sur un DPS
$editions = db_fetch_all("
    SELECT e.*,
           (SELECT COUNT(DISTINCT a.benevole_id)
            FROM fdb_affectations a
            JOIN fdb_postes p ON a.poste_id = p.id
            JOIN fdb_dps d ON p.dps_id = d.id
            WHERE d.edition_id = e.id) as nb_bénévoles,
           (SELECT COUNT(*) FROM fdb_dps WHERE edition_id = e.id) as nb_dps
    FROM fdb_editions e
    ORDER BY e.annee DESC
");

$user = fdb_get_current_user();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FDB - Fêtes de Bayonne</title>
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
            display: flex;
            flex-direction: column;
        }

        /* Header simple */
        .fdb-header {
            background: var(--fdb-card-bg);
            border-bottom: 1px solid var(--fdb-border);
            padding: 16px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .fdb-logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 20px;
            font-weight: 700;
            color: var(--fdb-text);
        }

        .fdb-logo-icon {
            width: 40px;
            height: 40px;
            background: var(--fdb-primary);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .fdb-user {
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--fdb-text-muted);
        }

        .fdb-user-logout {
            color: var(--fdb-text-muted);
            text-decoration: none;
            padding: 8px 12px;
            border-radius: 6px;
            transition: all 0.2s;
        }

        .fdb-user-logout:hover {
            background: rgba(255,255,255,0.1);
            color: var(--fdb-text);
        }

        /* Contenu principal */
        .fdb-main {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }

        .fdb-title {
            text-align: center;
            margin-bottom: 48px;
        }

        .fdb-title h1 {
            font-size: 32px;
            margin-bottom: 8px;
        }

        .fdb-title p {
            color: var(--fdb-text-muted);
            font-size: 16px;
        }

        /* Grille des éditions */
        .fdb-editions {
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
            justify-content: center;
            max-width: 1000px;
        }

        .fdb-edition-card {
            background: var(--fdb-card-bg);
            border: 2px solid var(--fdb-border);
            border-radius: 16px;
            padding: 32px;
            width: 280px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            color: inherit;
        }

        .fdb-edition-card:hover {
            border-color: var(--fdb-primary);
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0, 64, 128, 0.3);
        }

        .fdb-edition-card.active {
            border-color: var(--fdb-success);
        }

        .fdb-edition-year {
            font-size: 48px;
            font-weight: 800;
            color: var(--fdb-primary-light);
            margin-bottom: 8px;
        }

        .fdb-edition-card.active .fdb-edition-year {
            color: var(--fdb-success);
        }

        .fdb-edition-dates {
            color: var(--fdb-text-muted);
            font-size: 14px;
            margin-bottom: 16px;
        }

        .fdb-edition-stats {
            display: flex;
            justify-content: center;
            gap: 24px;
            margin-bottom: 16px;
        }

        .fdb-edition-stat {
            text-align: center;
        }

        .fdb-edition-stat-value {
            font-size: 24px;
            font-weight: 700;
            color: var(--fdb-text);
        }

        .fdb-edition-stat-label {
            font-size: 11px;
            color: var(--fdb-text-muted);
            text-transform: uppercase;
        }

        .fdb-edition-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .fdb-edition-badge.active {
            background: rgba(40, 167, 69, 0.2);
            color: var(--fdb-success);
        }

        .fdb-edition-badge.preparation {
            background: rgba(255, 193, 7, 0.2);
            color: #ffc107;
        }

        .fdb-edition-badge.terminee {
            background: rgba(108, 117, 125, 0.2);
            color: #6c757d;
        }

        /* Carte nouvelle édition */
        .fdb-edition-new {
            background: transparent;
            border: 2px dashed var(--fdb-border);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }

        .fdb-edition-new:hover {
            border-color: var(--fdb-primary);
            background: rgba(0, 64, 128, 0.1);
        }

        .fdb-edition-new i {
            font-size: 48px;
            color: var(--fdb-text-muted);
        }

        .fdb-edition-new:hover i {
            color: var(--fdb-primary-light);
        }

        .fdb-edition-new span {
            font-size: 16px;
            color: var(--fdb-text-muted);
        }

        /* Message vide */
        .fdb-empty {
            text-align: center;
            padding: 60px;
        }

        .fdb-empty i {
            font-size: 80px;
            color: var(--fdb-border);
            margin-bottom: 24px;
        }

        .fdb-empty h2 {
            margin-bottom: 8px;
            color: var(--fdb-text);
        }

        .fdb-empty p {
            color: var(--fdb-text-muted);
            margin-bottom: 24px;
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
    </style>
</head>
<body>
    <header class="fdb-header">
        <div class="fdb-logo">
            <div class="fdb-logo-icon">
                <i class="bi bi-calendar-heart"></i>
            </div>
            <span>FDB - Fêtes de Bayonne</span>
        </div>
        <div class="fdb-user">
            <span><?= fdb_h($user['prenom'] . ' ' . $user['nom']) ?></span>
            <a href="<?= $base_url ?>/logout.php" class="fdb-user-logout">
                <i class="bi bi-box-arrow-right"></i> Déconnexion
            </a>
        </div>
    </header>

    <main class="fdb-main">
        <div class="fdb-title">
            <h1>Choisir une édition</h1>
            <p>Sélectionnez l'année sur laquelle vous souhaitez travailler</p>
        </div>

        <?php if (empty($editions) && !$can_edit): ?>
        <div class="fdb-empty">
            <i class="bi bi-calendar-x"></i>
            <h2>Aucune édition disponible</h2>
            <p>Contactez un administrateur pour créer une édition.</p>
        </div>
        <?php else: ?>
        <div class="fdb-editions">
            <?php foreach ($editions as $edition): ?>
            <?php
                $statut_class = $edition['statut'] ?? 'preparation';
                $statut_labels = [
                    'preparation' => 'En préparation',
                    'active' => 'Active',
                    'terminee' => 'Terminée',
                    'archivee' => 'Archivée'
                ];
            ?>
            <a href="<?= $base_url ?>/editions/voir.php?id=<?= $edition['id'] ?>"
               class="fdb-edition-card <?= $statut_class ?>">
                <div class="fdb-edition-year"><?= $edition['annee'] ?></div>
                <div class="fdb-edition-dates">
                    <?= fdb_formatDateFr($edition['date_debut']) ?> → <?= fdb_formatDateFr($edition['date_fin']) ?>
                </div>
                <div class="fdb-edition-stats">
                    <div class="fdb-edition-stat">
                        <div class="fdb-edition-stat-value"><?= $edition['nb_bénévoles'] ?></div>
                        <div class="fdb-edition-stat-label">Bénévoles</div>
                    </div>
                    <div class="fdb-edition-stat">
                        <div class="fdb-edition-stat-value"><?= $edition['nb_dps'] ?></div>
                        <div class="fdb-edition-stat-label">DPS</div>
                    </div>
                </div>
                <span class="fdb-edition-badge <?= $statut_class ?>">
                    <?= $statut_labels[$statut_class] ?? $statut_class ?>
                </span>
            </a>
            <?php endforeach; ?>

            <?php if ($can_edit): ?>
            <a href="<?= $base_url ?>/editions/nouveau.php" class="fdb-edition-card fdb-edition-new">
                <i class="bi bi-plus-circle"></i>
                <span>Nouvelle édition</span>
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </main>
</body>
</html>
