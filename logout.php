<?php
/**
 * FDB - Fêtes de Bayonne - Déconnexion
 */

define('FDB_ROOT', __DIR__);

require_once __DIR__ . '/includes/auth.php';

fdb_logout();

header('Location: ' . fdb_base_url() . '/login.php');
exit;
