<?php
/**
 * FDB - Fêtes de Bayonne - Gestion des utilisateurs
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

if (!fdb_has_permission('admin')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$base_url = fdb_base_url();
$errors = [];
$success = null;
$edit_user = null;

// Mode edition
if (isset($_GET['edit'])) {
    $edit_user = db_fetch_one("SELECT * FROM fdb_users WHERE id = ?", [(int)$_GET['edit']]);
}

// Traitement formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        $email = strtolower(trim($_POST['email'] ?? ''));
        $nom = strtoupper(trim($_POST['nom'] ?? ''));
        $prenom = ucfirst(strtolower(trim($_POST['prenom'] ?? '')));
        $role = $_POST['role'] ?? 'lecteur';
        $password = $_POST['password'] ?? '';
        $actif = isset($_POST['actif']) ? 1 : 0;

        // Validations
        if (empty($email)) $errors[] = 'Email obligatoire';
        if (empty($nom)) $errors[] = 'Nom obligatoire';
        if (empty($prenom)) $errors[] = 'Prenom obligatoire';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email invalide';

        // Vérifier doublon email
        $existing = db_fetch_one("SELECT id FROM fdb_users WHERE email = ? AND id != ?", [$email, $user_id]);
        if ($existing) $errors[] = 'Cet email est deja utilise';

        if ($action === 'create' && empty($password)) {
            $errors[] = 'Mot de passe obligatoire pour un nouvel utilisateur';
        }

        if (empty($errors)) {
            if ($action === 'create') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                db_execute("
                    INSERT INTO fdb_users (email, password_hash, nom, prenom, role, actif)
                    VALUES (?, ?, ?, ?, ?, ?)
                ", [$email, $hash, $nom, $prenom, $role, $actif]);
                $success = 'Utilisateur créé avec succès';
            } else {
                if (!empty($password)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    db_execute("
                        UPDATE fdb_users SET email = ?, password_hash = ?, nom = ?, prenom = ?, role = ?, actif = ?
                        WHERE id = ?
                    ", [$email, $hash, $nom, $prenom, $role, $actif, $user_id]);
                } else {
                    db_execute("
                        UPDATE fdb_users SET email = ?, nom = ?, prenom = ?, role = ?, actif = ?
                        WHERE id = ?
                    ", [$email, $nom, $prenom, $role, $actif, $user_id]);
                }
                $success = 'Utilisateur modifié avec succès';
            }
            header('Location: ' . $base_url . '/admin/users.php');
            exit;
        }
    }

    if ($action === 'delete' && isset($_POST['user_id'])) {
        $user_id = (int)$_POST['user_id'];
        // Ne pas supprimer son propre compte
        if ($user_id == $_SESSION['fdb_user_id']) {
            $errors[] = 'Vous ne pouvez pas supprimer votre propre compte';
        } else {
            db_execute("DELETE FROM fdb_users WHERE id = ?", [$user_id]);
            $success = 'Utilisateur supprime';
            header('Location: ' . $base_url . '/admin/users.php');
            exit;
        }
    }
}

// Liste utilisateurs
$users = db_fetch_all("SELECT * FROM fdb_users ORDER BY nom, prenom");

$page_title = 'Utilisateurs';
$breadcrumb = [
    ['label' => 'Administration'],
    ['label' => 'Utilisateurs']
];

ob_start();
?>

<?php if (!empty($errors)): ?>
<div class="fdb-alert fdb-alert-error mb-4">
    <ul style="margin: 0; padding-left: 20px;">
        <?php foreach ($errors as $e): ?>
        <li><?php echo fdb_h($e); ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="fdb-alert fdb-alert-success mb-4">
    <i class="bi bi-check-circle me-2"></i><?php echo fdb_h($success); ?>
</div>
<?php endif; ?>

<div class="row g-4">
    <!-- Liste -->
    <div class="col-lg-7">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-person-gear me-2"></i>Utilisateurs FDB
                    <span class="fdb-badge fdb-badge-info ms-2"><?php echo count($users); ?></span>
                </h3>
            </div>
            <div class="fdb-card-body">
                <table class="fdb-table">
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Statut</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                        <tr class="<?php echo !$u['actif'] ? 'opacity-50' : ''; ?>">
                            <td>
                                <strong><?php echo fdb_h($u['prenom'] . ' ' . $u['nom']); ?></strong>
                            </td>
                            <td style="font-size: 13px;"><?php echo fdb_h($u['email']); ?></td>
                            <td>
                                <?php
                                $role_class = 'secondary';
                                if ($u['role'] === 'admin') $role_class = 'danger';
                                elseif ($u['role'] === 'adjoint') $role_class = 'warning';
                                ?>
                                <span class="fdb-badge fdb-badge-<?php echo $role_class; ?>">
                                    <?php echo ucfirst($u['role']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($u['actif']): ?>
                                <span class="fdb-badge fdb-badge-success">Actif</span>
                                <?php else: ?>
                                <span class="fdb-badge fdb-badge-secondary">Inactif</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <div class="d-flex gap-2 justify-content-end">
                                    <a href="?edit=<?php echo $u['id']; ?>" class="fdb-btn fdb-btn-sm fdb-btn-outline">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <?php if ($u['id'] != $_SESSION['fdb_user_id']): ?>
                                    <form method="post" style="display: inline;" onsubmit="return confirm('Supprimer cet utilisateur ?');">
                                        <?= CsrfProtection::getTokenField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                        <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-danger">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Formulaire -->
    <div class="col-lg-5">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-<?php echo $edit_user ? 'pencil' : 'plus-circle'; ?> me-2"></i>
                    <?php echo $edit_user ? 'Modifier' : 'Nouvel utilisateur'; ?>
                </h3>
                <?php if ($edit_user): ?>
                <a href="<?php echo $base_url; ?>/admin/users.php" class="fdb-btn fdb-btn-sm fdb-btn-outline">
                    <i class="bi bi-plus-lg"></i> Nouveau
                </a>
                <?php endif; ?>
            </div>
            <div class="fdb-card-body">
                <form method="post">
                    <?= CsrfProtection::getTokenField() ?>
                    <input type="hidden" name="action" value="<?php echo $edit_user ? 'update' : 'create'; ?>">
                    <?php if ($edit_user): ?>
                    <input type="hidden" name="user_id" value="<?php echo $edit_user['id']; ?>">
                    <?php endif; ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Prenom *</label>
                            <input type="text" name="prenom" class="form-control"
                                   value="<?php echo fdb_h($edit_user['prenom'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nom *</label>
                            <input type="text" name="nom" class="form-control"
                                   value="<?php echo fdb_h($edit_user['nom'] ?? ''); ?>" required
                                   style="text-transform: uppercase;">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control"
                               value="<?php echo fdb_h($edit_user['email'] ?? ''); ?>" required>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Mot de passe <?php echo $edit_user ? '(laisser vide pour ne pas changer)' : '*'; ?></label>
                        <input type="password" name="password" class="form-control"
                               <?php echo !$edit_user ? 'required' : ''; ?>>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Role *</label>
                        <select name="role" class="form-select" required>
                            <option value="lecteur" <?php echo ($edit_user['role'] ?? '') === 'lecteur' ? 'selected' : ''; ?>>
                                Lecteur - Consultation seule
                            </option>
                            <option value="adjoint" <?php echo ($edit_user['role'] ?? '') === 'adjoint' ? 'selected' : ''; ?>>
                                Adjoint - Gestion des affectations
                            </option>
                            <option value="admin" <?php echo ($edit_user['role'] ?? '') === 'admin' ? 'selected' : ''; ?>>
                                Admin - Acces complet
                            </option>
                        </select>
                    </div>

                    <div class="mt-3">
                        <div class="form-check">
                            <input type="checkbox" name="actif" id="actif" class="form-check-input"
                                   <?php echo ($edit_user['actif'] ?? 1) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="actif">Compte actif</label>
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="submit" class="fdb-btn fdb-btn-primary">
                            <i class="bi bi-check-lg me-1"></i>
                            <?php echo $edit_user ? 'Enregistrer' : 'Creer'; ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Aide roles -->
        <div class="fdb-card mt-4">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-info-circle me-2"></i>Roles
                </h3>
            </div>
            <div class="fdb-card-body">
                <dl style="margin: 0; font-size: 13px;">
                    <dt>Lecteur</dt>
                    <dd style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        Peut consulter le planning, les bénévoles et les rapports
                    </dd>
                    <dt>Adjoint</dt>
                    <dd style="color: var(--fdb-text-muted); margin-bottom: 12px;">
                        Lecteur + gestion des affectations, bénévoles, inscriptions
                    </dd>
                    <dt>Admin</dt>
                    <dd style="color: var(--fdb-text-muted); margin: 0;">
                        Acces complet: editions, utilisateurs, parametres
                    </dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
