<?php
/**
 * FDB - Fêtes de Bayonne - Page de connexion
 */

define('FDB_ROOT', __DIR__);

require_once __DIR__ . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';

// Si deja connecte, rediriger vers le dashboard
if (fdb_is_logged_in()) {
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$error = null;

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Veuillez remplir tous les champs';
    } else {
        $result = fdb_login($email, $password);

        if ($result['success']) {
            header('Location: ' . fdb_base_url() . '/');
            exit;
        } else {
            $error = $result['error'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - FDB Fêtes de Bayonne</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --fdb-blue: #004080;
            --fdb-blue-light: #0066cc;
            --fdb-blue-dark: #002d5a;
            --fdb-orange: #F08700;
            --fdb-dark-bg: #1a1d23;
            --fdb-dark-card: #252932;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--fdb-blue-dark) 0%, var(--fdb-blue) 50%, var(--fdb-dark-bg) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 20px;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
        }

        .login-card {
            background: var(--fdb-dark-card);
            border-radius: 16px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
        }

        .login-header {
            text-align: center;
            margin-bottom: 32px;
        }

        .login-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-bottom: 8px;
        }

        .login-logo i {
            font-size: 36px;
            color: var(--fdb-orange);
        }

        .login-logo span {
            font-size: 32px;
            font-weight: 700;
            color: #fff;
        }

        .login-subtitle {
            color: rgba(255, 255, 255, 0.6);
            font-size: 14px;
        }

        .form-label {
            color: #e4e6eb;
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-control {
            background: var(--fdb-dark-bg);
            border: 1px solid #3a3f4b;
            color: #e4e6eb;
            padding: 12px 16px;
            font-size: 14px;
            border-radius: 8px;
        }

        .form-control:focus {
            background: var(--fdb-dark-bg);
            border-color: var(--fdb-blue-light);
            color: #e4e6eb;
            box-shadow: 0 0 0 3px rgba(0, 102, 204, 0.2);
        }

        .form-control::placeholder {
            color: #6c757d;
        }

        .btn-login {
            background: var(--fdb-blue);
            border: none;
            color: #fff;
            padding: 14px 24px;
            font-size: 15px;
            font-weight: 600;
            border-radius: 8px;
            width: 100%;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-login:hover {
            background: var(--fdb-blue-light);
            transform: translateY(-1px);
        }

        .alert-danger {
            background: rgba(220, 53, 69, 0.15);
            border: 1px solid #dc3545;
            color: #dc3545;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 13px;
            margin-bottom: 20px;
        }

        .login-footer {
            text-align: center;
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid #3a3f4b;
        }

        .login-footer a {
            color: var(--fdb-blue-light);
            text-decoration: none;
            font-size: 13px;
        }

        .login-footer a:hover {
            color: var(--fdb-orange);
        }

        .input-group-text {
            background: var(--fdb-dark-bg);
            border: 1px solid #3a3f4b;
            border-right: none;
            color: #6c757d;
        }

        .input-group .form-control {
            border-left: none;
        }

        .input-group:focus-within .input-group-text {
            border-color: var(--fdb-blue-light);
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="login-logo">
                    <i class="bi bi-calendar-event"></i>
                    <span>FDB</span>
                </div>
                <div class="login-subtitle">Fêtes de Bayonne - Gestion des plannings</div>
            </div>

            <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle me-2"></i><?php echo fdb_h($error); ?>
            </div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <?= CsrfProtection::getTokenField() ?>
                <div class="mb-3">
                    <label class="form-label">Adresse email</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                        <input type="email" name="email" class="form-control" placeholder="votre@email.fr" value="<?php echo fdb_h($_POST['email'] ?? ''); ?>" required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">Mot de passe</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" name="password" class="form-control" placeholder="Votre mot de passe" required>
                    </div>
                </div>

                <button type="submit" class="btn-login">
                    <i class="bi bi-box-arrow-in-right me-2"></i>Se connecter
                </button>
            </form>

            <div class="login-footer">
                <a href="/"><i class="bi bi-arrow-left me-1"></i>Retour a MyProtec</a>
            </div>
        </div>
    </div>
</body>
</html>
