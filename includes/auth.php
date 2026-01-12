<?php
/**
 * FDB - Fêtes de Bayonne - Systeme d'authentification independant
 */

if (!defined('FDB_ROOT')) {
    define('FDB_ROOT', dirname(__DIR__));
}

// Definir la constante pour autoriser l'inclusion des fichiers partages
if (!defined('PROTEC64_V2')) {
    define('PROTEC64_V2', true);
}

// Inclure la configuration de la base de donnees
require_once FDB_ROOT . '/../shared/includes/config.php';
require_once FDB_ROOT . '/../shared/includes/db.php';

// Demarrer la session si pas deja fait
if (session_status() === PHP_SESSION_NONE) {
    // SECURITE: Configuration cookies de session (29/12/2024)
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', 1);
    ini_set('session.cookie_samesite', 'Strict');
    ini_set('session.use_strict_mode', 1);

    session_name('FDB_SESSION');
    session_start();
}

/**
 * Verifie si l'utilisateur est connecte
 */
function fdb_is_logged_in() {
    return isset($_SESSION['fdb_user_id']) && !empty($_SESSION['fdb_user_id']);
}

/**
 * Recupere les donnees de l'utilisateur connecte
 */
function fdb_get_current_user() {
    if (!fdb_is_logged_in()) {
        return null;
    }

    return db_fetch_one("SELECT * FROM fdb_users WHERE id = ? AND actif = 1", [$_SESSION['fdb_user_id']]);
}

/**
 * Connecte un utilisateur
 */
function fdb_login($email, $password) {
    $user = db_fetch_one("SELECT * FROM fdb_users WHERE email = ? AND actif = 1", [$email]);

    if (!$user) {
        return ['success' => false, 'error' => 'Email ou mot de passe incorrect'];
    }

    if (!password_verify($password, $user['password_hash'])) {
        return ['success' => false, 'error' => 'Email ou mot de passe incorrect'];
    }

    // Connexion reussie
    $_SESSION['fdb_user_id'] = $user['id'];
    $_SESSION['fdb_user_role'] = $user['role'];
    $_SESSION['fdb_user_nom'] = $user['nom'];
    $_SESSION['fdb_user_prenom'] = $user['prenom'];

    // Mettre à jour la derniere connexion
    db_execute("UPDATE fdb_users SET derniere_connexion = NOW() WHERE id = ?", [$user['id']]);

    return ['success' => true, 'user' => $user];
}

/**
 * Deconnecte l'utilisateur
 */
function fdb_logout() {
    unset($_SESSION['fdb_user_id']);
    unset($_SESSION['fdb_user_role']);
    unset($_SESSION['fdb_user_nom']);
    unset($_SESSION['fdb_user_prenom']);
    session_destroy();
}

/**
 * Requiert une connexion - redirige vers login si non connecte
 */
function fdb_require_login() {
    if (!fdb_is_logged_in()) {
        header('Location: ' . fdb_base_url() . '/login.php');
        exit;
    }
}

/**
 * Verifie si l'utilisateur a un role specifique
 */
function fdb_has_role($role) {
    if (!fdb_is_logged_in()) {
        return false;
    }

    $user_role = $_SESSION['fdb_user_role'] ?? 'lecteur';

    // Hierarchie: admin > adjoint > lecteur
    $roles_hierarchy = ['admin' => 3, 'adjoint' => 2, 'lecteur' => 1];

    $user_level = $roles_hierarchy[$user_role] ?? 0;
    $required_level = $roles_hierarchy[$role] ?? 0;

    return $user_level >= $required_level;
}

/**
 * Verifie une permission specifique
 */
function fdb_has_permission($permission) {
    if (!fdb_is_logged_in()) {
        return false;
    }

    $role = $_SESSION['fdb_user_role'] ?? 'lecteur';

    // Permissions par role
    $permissions = [
        'admin' => ['read', 'write', 'admin', 'inscriptions', 'rapports', 'users'],
        'adjoint' => ['read', 'write', 'inscriptions', 'rapports'],
        'lecteur' => ['read', 'rapports']
    ];

    $user_permissions = $permissions[$role] ?? [];

    return in_array($permission, $user_permissions);
}

/**
 * Retourne l'URL de base de FDB
 */
function fdb_base_url() {
    // Detecter si on est en HTTPS
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    return $protocol . '://' . $host . '/fdb';
}

/**
 * Echappe une chaine pour l'affichage HTML
 */
function fdb_h($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Messages flash
 */
function fdb_set_flash($message, $type = 'info') {
    $_SESSION['fdb_flash'][] = ['message' => $message, 'type' => $type];
}

function fdb_get_flash() {
    $messages = $_SESSION['fdb_flash'] ?? [];
    unset($_SESSION['fdb_flash']);
    return $messages;
}

/**
 * Requiert une permission specifique - redirige si non autorise
 */
function fdb_require_permission($permission) {
    fdb_require_login();

    if (!fdb_has_permission($permission)) {
        fdb_set_flash('Vous n\'avez pas les droits necessaires pour acceder a cette page.', 'error');
        header('Location: ' . fdb_base_url() . '/');
        exit;
    }
}

/**
 * Genere un hash de mot de passe
 */
function fdb_hash_password($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Inclure les fonctions metier FDB
require_once FDB_ROOT . '/functions.php';
