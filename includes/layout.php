<?php
/**
 * FDB - Fêtes de Bayonne - Layout Principal
 * Template avec menu lateral edition-centrique
 */

if (!defined('FDB_ROOT')) {
    define('FDB_ROOT', dirname(__DIR__));
}

require_once FDB_ROOT . '/includes/auth.php';

// Variables par defaut
$page_title = $page_title ?? 'FDB - Fêtes de Bayonne';
$page_subtitle = $page_subtitle ?? '';
$breadcrumb = $breadcrumb ?? [];

// Édition courante (obligatoire pour ce layout)
$current_edition = $current_edition ?? fdb_get_current_edition();
if (!$current_edition) {
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

// Récupérer l'utilisateur courant
$current_user = fdb_get_current_user();
$user_initials = '';
if ($current_user) {
    $user_initials = strtoupper(substr($current_user['prenom'] ?? '', 0, 1) . substr($current_user['nom'] ?? '', 0, 1));
}

// Determiner la page active
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));

// Base URL
$base_url = fdb_base_url();
$edition_id = $current_edition['id'];

// Labels de statut
$statut_labels = [
    'preparation' => 'En preparation',
    'active' => 'Active',
    'terminee' => 'Terminee',
    'archivee' => 'Archivee'
];
$statut_colors = [
    'preparation' => '#ffc107',
    'active' => '#28a745',
    'terminee' => '#6c757d',
    'archivee' => '#495057'
];
$edition_statut = $current_edition['statut'] ?? 'preparation';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= fdb_h($page_title) ?> - FDB <?= $current_edition['annee'] ?></title>

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Font Awesome (pour icônes animaux) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="<?= $base_url ?>/assets/css/utilities.css" rel="stylesheet">

    <style>
        :root {
            --fdb-bg: #1a1d23;
            --fdb-card-bg: #242830;
            --fdb-sidebar-bg: #1e2128;
            --fdb-border: #3a3f4b;
            --fdb-text: #e0e0e0;
            --fdb-text-muted: #888;
            --fdb-primary: #004080;
            --fdb-primary-light: #0066cc;
            --fdb-success: #28a745;
            --fdb-warning: #ffc107;
            --fdb-danger: #dc3545;
            --fdb-hover: rgba(255,255,255,0.05);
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
        }

        /* Sidebar */
        .fdb-sidebar {
            width: 260px;
            background: var(--fdb-sidebar-bg);
            border-right: 1px solid var(--fdb-border);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            z-index: 100;
        }

        .fdb-sidebar-header {
            padding: 20px;
            border-bottom: 1px solid var(--fdb-border);
        }

        .fdb-sidebar-logo {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--fdb-text);
            font-weight: 700;
            font-size: 18px;
            margin-bottom: 16px;
        }

        .fdb-sidebar-logo i {
            font-size: 24px;
            color: var(--fdb-primary-light);
        }

        .fdb-edition-info {
            background: var(--fdb-bg);
            border-radius: 8px;
            padding: 12px;
            text-align: center;
        }

        .fdb-edition-year {
            font-size: 28px;
            font-weight: 800;
            color: var(--fdb-primary-light);
        }

        .fdb-edition-dates {
            font-size: 12px;
            color: var(--fdb-text-muted);
            margin-top: 4px;
        }

        .fdb-edition-status {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            margin-top: 8px;
            background: <?= $statut_colors[$edition_statut] ?>22;
            color: <?= $statut_colors[$edition_statut] ?>;
        }

        /* Navigation */
        .fdb-sidebar-nav {
            flex: 1;
            padding: 16px 12px;
            overflow-y: auto;
        }

        .fdb-nav-section {
            margin-bottom: 24px;
        }

        .fdb-nav-section-title {
            font-size: 11px;
            font-weight: 600;
            color: var(--fdb-text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 0 12px;
            margin-bottom: 8px;
        }

        .fdb-nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 8px;
            color: var(--fdb-text);
            text-decoration: none;
            font-size: 14px;
            transition: all 0.2s;
        }

        .fdb-nav-item:hover {
            background: var(--fdb-hover);
        }

        .fdb-nav-item.active {
            background: var(--fdb-primary);
            color: white;
        }

        .fdb-nav-item i {
            font-size: 18px;
            width: 24px;
            text-align: center;
        }

        /* Sidebar Footer */
        .fdb-sidebar-footer {
            padding: 16px;
            border-top: 1px solid var(--fdb-border);
        }

        .fdb-user-card {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            background: var(--fdb-bg);
            border-radius: 8px;
            margin-bottom: 12px;
        }

        .fdb-user-avatar {
            width: 36px;
            height: 36px;
            background: var(--fdb-primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 14px;
        }

        .fdb-user-info {
            flex: 1;
            min-width: 0;
        }

        .fdb-user-name {
            font-weight: 500;
            font-size: 14px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .fdb-user-role {
            font-size: 12px;
            color: var(--fdb-text-muted);
        }

        .fdb-sidebar-actions {
            display: flex;
            gap: 8px;
        }

        .fdb-sidebar-actions a {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px;
            border-radius: 6px;
            font-size: 12px;
            text-decoration: none;
            color: var(--fdb-text-muted);
            background: var(--fdb-bg);
            transition: all 0.2s;
        }

        .fdb-sidebar-actions a:hover {
            color: var(--fdb-text);
            background: var(--fdb-hover);
        }

        /* Main Content */
        .fdb-main {
            flex: 1;
            margin-left: 260px;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .fdb-topbar {
            background: var(--fdb-card-bg);
            border-bottom: 1px solid var(--fdb-border);
            padding: 16px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .fdb-topbar h1 {
            font-size: 20px;
            font-weight: 600;
            margin: 0;
        }

        .fdb-breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--fdb-text-muted);
            margin-top: 4px;
        }

        .fdb-breadcrumb a {
            color: var(--fdb-text-muted);
            text-decoration: none;
        }

        .fdb-breadcrumb a:hover {
            color: var(--fdb-text);
        }

        .fdb-content {
            flex: 1;
            padding: 24px;
        }

        /* Alerts */
        .fdb-alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .fdb-alert-success { background: rgba(40, 167, 69, 0.2); color: var(--fdb-success); }
        .fdb-alert-warning { background: rgba(255, 193, 7, 0.2); color: var(--fdb-warning); }
        .fdb-alert-error { background: rgba(220, 53, 69, 0.2); color: var(--fdb-danger); }
        .fdb-alert-info { background: rgba(0, 102, 204, 0.2); color: var(--fdb-primary-light); }

        .fdb-alert-close {
            background: none;
            border: none;
            color: inherit;
            cursor: pointer;
            padding: 4px;
        }

        /* Cards */
        .fdb-card {
            background: var(--fdb-card-bg);
            border: 1px solid var(--fdb-border);
            border-radius: 12px;
            overflow: hidden;
        }

        .fdb-card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--fdb-border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .fdb-card-title {
            font-size: 16px;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .fdb-card-body {
            padding: 20px;
        }

        /* Tables */
        .fdb-table {
            width: 100%;
            border-collapse: collapse;
        }

        .fdb-table th,
        .fdb-table td {
            padding: 12px 16px;
            text-align: left;
            border-bottom: 1px solid var(--fdb-border);
        }

        .fdb-table th {
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            color: var(--fdb-text-muted);
        }

        .fdb-table tbody tr:hover {
            background: var(--fdb-hover);
        }

        /* Buttons */
        .fdb-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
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
            background: var(--fdb-hover);
            border-color: var(--fdb-text-muted);
        }

        .fdb-btn-sm {
            padding: 6px 10px;
            font-size: 13px;
        }

        .fdb-btn-danger {
            background: var(--fdb-danger);
            color: white;
        }

        /* Badges */
        .fdb-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }

        .fdb-badge-primary { background: rgba(0, 102, 204, 0.2); color: var(--fdb-primary-light); }
        .fdb-badge-success { background: rgba(40, 167, 69, 0.2); color: var(--fdb-success); }
        .fdb-badge-warning { background: rgba(255, 193, 7, 0.2); color: var(--fdb-warning); }
        .fdb-badge-danger { background: rgba(220, 53, 69, 0.2); color: var(--fdb-danger); }
        .fdb-badge-secondary { background: rgba(108, 117, 125, 0.2); color: #adb5bd; }
        .fdb-badge-info { background: rgba(23, 162, 184, 0.2); color: #17a2b8; }
        .fdb-badge-dark { background: rgba(73, 80, 87, 0.2); color: #6c757d; }

        /* Forms */
        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 6px;
            color: var(--fdb-text);
        }

        .form-control,
        .form-select {
            width: 100%;
            padding: 10px 12px;
            background: var(--fdb-bg);
            border: 1px solid var(--fdb-border);
            border-radius: 6px;
            color: var(--fdb-text);
            font-size: 14px;
        }

        .form-control:focus,
        .form-select:focus {
            outline: none;
            border-color: var(--fdb-primary);
        }

        /* Empty state */
        .fdb-empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--fdb-text-muted);
        }

        .fdb-empty-state i {
            font-size: 48px;
            margin-bottom: 16px;
            display: block;
        }

        /* Utilities */
        .mb-4 { margin-bottom: 24px; }
        .ms-2 { margin-left: 8px; }
        .me-1 { margin-right: 4px; }
        .me-2 { margin-right: 8px; }
        .d-flex { display: flex; }
        .gap-2 { gap: 8px; }
        .justify-content-end { justify-content: flex-end; }
        .align-items-end { align-items: flex-end; }
        .text-muted { color: var(--fdb-text-muted); }
        .text-danger { color: var(--fdb-danger); }
        .opacity-50 { opacity: 0.5; }
        .table-responsive { overflow-x: auto; }
        .row { display: flex; flex-wrap: wrap; margin: -8px; }
        .col-md-2, .col-md-3 { padding: 8px; }
        .col-md-2 { flex: 0 0 16.666%; max-width: 16.666%; }
        .col-md-3 { flex: 0 0 25%; max-width: 25%; }
        .g-3 { gap: 16px; }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <aside class="fdb-sidebar">
        <div class="fdb-sidebar-header">
            <a href="<?= $base_url ?>/" class="fdb-sidebar-logo">
                <i class="bi bi-calendar-heart"></i>
                <span>FDB</span>
            </a>
            <div class="fdb-edition-info">
                <div class="fdb-edition-year"><?= $current_edition['annee'] ?></div>
                <div class="fdb-edition-dates">
                    <?= fdb_formatDateFr($current_edition['date_debut']) ?> - <?= fdb_formatDateFr($current_edition['date_fin']) ?>
                </div>
                <span class="fdb-edition-status"><?= $statut_labels[$edition_statut] ?></span>
            </div>
        </div>

        <nav class="fdb-sidebar-nav">
            <div class="fdb-nav-section">
                <div class="fdb-nav-section-title">Navigation</div>
                <a href="<?= $base_url ?>/editions/voir.php?id=<?= $edition_id ?>" class="fdb-nav-item <?= $current_page === 'voir.php' && $current_dir === 'editions' ? 'active' : '' ?>">
                    <i class="bi bi-speedometer2"></i> Tableau de bord
                </a>
                <a href="<?= $base_url ?>/dps/" class="fdb-nav-item <?= $current_dir === 'dps' ? 'active' : '' ?>">
                    <i class="bi bi-calendar-event"></i> DPS
                </a>
                <a href="<?= $base_url ?>/planning/" class="fdb-nav-item <?= $current_dir === 'planning' ? 'active' : '' ?>">
                    <i class="bi bi-calendar3"></i> Planning
                </a>
                <a href="<?= $base_url ?>/vehicules/" class="fdb-nav-item <?= $current_dir === 'vehicules' ? 'active' : '' ?>">
                    <i class="bi bi-truck"></i> Véhicules
                </a>
            </div>

            <div class="fdb-nav-section">
                <div class="fdb-nav-section-title">Disponibilités PC64</div>
                <a href="<?= $base_url ?>/disponibilites64/" class="fdb-nav-item <?= $current_dir === 'disponibilites64' && $current_page === 'index.php' ? 'active' : '' ?>">
                    <i class="bi bi-clipboard-check"></i> Réponses
                </a>
                <a href="<?= $base_url ?>/disponibilites64/configurer.php" class="fdb-nav-item <?= $current_dir === 'disponibilites64' && $current_page === 'configurer.php' ? 'active' : '' ?>">
                    <i class="bi bi-sliders"></i> Configuration
                </a>
            </div>

            <div class="fdb-nav-section">
                <div class="fdb-nav-section-title">Renforts Externes</div>
                <a href="<?= $base_url ?>/renforts/" class="fdb-nav-item <?= $current_dir === 'renforts' && $current_page === 'index.php' ? 'active' : '' ?>">
                    <i class="bi bi-hourglass-split"></i> Pré-inscriptions
                </a>
                <a href="<?= $base_url ?>/renforts/voir.php" class="fdb-nav-item <?= $current_dir === 'renforts' && $current_page === 'voir.php' ? 'active' : '' ?>">
                    <i class="bi bi-table"></i> Grille validés
                </a>
            </div>

            <div class="fdb-nav-section">
                <div class="fdb-nav-section-title">Effectifs</div>
                <a href="<?= $base_url ?>/participants/" class="fdb-nav-item <?= $current_dir === 'participants' ? 'active' : '' ?>">
                    <i class="bi bi-people-fill"></i> Participants
                </a>
            </div>

            <div class="fdb-nav-section">
                <div class="fdb-nav-section-title">Rapports</div>
                <a href="<?= $base_url ?>/rapports/" class="fdb-nav-item <?= $current_dir === 'rapports' ? 'active' : '' ?>">
                    <i class="bi bi-file-earmark-bar-graph"></i> Récapitulatifs
                </a>
            </div>

            <?php if (fdb_has_permission('admin')): ?>
            <div class="fdb-nav-section">
                <div class="fdb-nav-section-title">Administration</div>
                <a href="<?= $base_url ?>/admin/competences.php" class="fdb-nav-item <?= $current_page === 'competences.php' && $current_dir === 'admin' ? 'active' : '' ?>">
                    <i class="bi bi-mortarboard"></i> Compétences
                </a>
                <a href="<?= $base_url ?>/admin/categories_dps.php" class="fdb-nav-item <?= $current_page === 'categories_dps.php' && $current_dir === 'admin' ? 'active' : '' ?>">
                    <i class="bi bi-tags"></i> Catégories DPS
                </a>
                <a href="<?= $base_url ?>/editions/nouveau.php?id=<?= $edition_id ?>" class="fdb-nav-item <?= $current_page === 'nouveau.php' && $current_dir === 'editions' ? 'active' : '' ?>">
                    <i class="bi bi-gear"></i> Paramètres
                </a>
            </div>
            <?php endif; ?>
        </nav>

        <div class="fdb-sidebar-footer">
            <?php if ($current_user): ?>
            <div class="fdb-user-card">
                <div class="fdb-user-avatar"><?= fdb_h($user_initials) ?></div>
                <div class="fdb-user-info">
                    <div class="fdb-user-name"><?= fdb_h(($current_user['prenom'] ?? '') . ' ' . ($current_user['nom'] ?? '')) ?></div>
                    <div class="fdb-user-role"><?= fdb_h(ucfirst($current_user['role'] ?? '')) ?></div>
                </div>
            </div>
            <?php endif; ?>
            <div class="fdb-sidebar-actions">
                <a href="<?= $base_url ?>/" title="Changer d'édition">
                    <i class="bi bi-arrow-left-right"></i>
                    Editions
                </a>
                <a href="<?= $base_url ?>/logout.php" title="Déconnexion">
                    <i class="bi bi-box-arrow-right"></i>
                    Quitter
                </a>
            </div>
            <div style="text-align: center; margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--fdb-border);">
                <a href="<?= dirname($base_url) ?>/politique-confidentialite.php" target="_blank" style="font-size: 11px; color: var(--fdb-text-muted); text-decoration: none;">Politique de confidentialité</a>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="fdb-main">
        <header class="fdb-topbar">
            <div>
                <h1><?= fdb_h($page_title) ?></h1>
                <?php if (!empty($breadcrumb)): ?>
                <nav class="fdb-breadcrumb">
                    <a href="<?= $base_url ?>/editions/voir.php?id=<?= $edition_id ?>">FDB <?= $current_edition['annee'] ?></a>
                    <?php foreach ($breadcrumb as $item): ?>
                    <span>/</span>
                    <?php if (isset($item['url'])): ?>
                    <a href="<?= fdb_h($item['url']) ?>"><?= fdb_h($item['label']) ?></a>
                    <?php else: ?>
                    <span><?= fdb_h($item['label']) ?></span>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
                <?php endif; ?>
            </div>
        </header>

        <div class="fdb-content">
            <?php
            // Afficher les messages flash
            $flash_messages = fdb_get_flash();
            foreach ($flash_messages as $msg):
            ?>
            <div class="fdb-alert fdb-alert-<?= fdb_h($msg['type']) ?>">
                <?= fdb_h($msg['message']) ?>
                <button type="button" class="fdb-alert-close" onclick="this.parentElement.remove()">
                    <i class="bi bi-x"></i>
                </button>
            </div>
            <?php endforeach; ?>

            <?= $page_content ?? '' ?>
        </div>
    </main>

    <?php if (isset($page_scripts)): ?>
    <?= $page_scripts ?>
    <?php endif; ?>
</body>
</html>
