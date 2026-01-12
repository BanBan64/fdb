<?php
/**
 * FDB - Administration des catégories de DPS
 */
define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

if (!fdb_has_permission('admin')) {
    fdb_set_flash('Accès réservé aux administrateurs', 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$base_url = fdb_base_url();

// Traitement des actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $nom = trim($_POST['nom'] ?? '');
        $couleur = $_POST['couleur'] ?? '#3b82f6';
        $icone = trim($_POST['icone'] ?? 'bi-calendar-event');

        if (!empty($nom)) {
            try {
                $ordre = db_fetch_single("SELECT COALESCE(MAX(ordre_affichage), 0) + 1 FROM fdb_dps_categories");
                db_execute(
                    "INSERT INTO fdb_dps_categories (nom, couleur, icone, ordre_affichage) VALUES (?, ?, ?, ?)",
                    [$nom, $couleur, $icone, $ordre]
                );
                fdb_set_flash('Catégorie ajoutée', 'success');
            } catch (Exception $e) {
                if (strpos($e->getMessage(), "doesn't exist") !== false || strpos($e->getMessage(), "not exist") !== false) {
                    fdb_set_flash('Erreur : La table n\'existe pas. Exécutez /fdb/sql/create_dps_categories.php', 'error');
                } elseif (strpos($e->getMessage(), 'Duplicate') !== false) {
                    fdb_set_flash('Cette catégorie existe déjà', 'error');
                } else {
                    fdb_set_flash('Erreur : ' . $e->getMessage(), 'error');
                }
            }
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        $couleur = $_POST['couleur'] ?? '#3b82f6';
        $icone = trim($_POST['icone'] ?? 'bi-calendar-event');

        if ($id > 0 && !empty($nom)) {
            try {
                db_execute(
                    "UPDATE fdb_dps_categories SET nom = ?, couleur = ?, icone = ? WHERE id = ?",
                    [$nom, $couleur, $icone, $id]
                );
                fdb_set_flash('Catégorie modifiée', 'success');
            } catch (Exception $e) {
                fdb_set_flash('Erreur lors de la modification', 'error');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {
            // Vérifier si des DPS utilisent cette catégorie
            $count = db_fetch_single("SELECT COUNT(*) FROM fdb_dps WHERE categorie_id = ?", [$id]);
            if ($count > 0) {
                fdb_set_flash("Impossible de supprimer : $count DPS utilisent cette catégorie", 'error');
            } else {
                db_execute("DELETE FROM fdb_dps_categories WHERE id = ?", [$id]);
                fdb_set_flash('Catégorie supprimée', 'success');
            }
        }
    }

    header('Location: ' . $base_url . '/admin/categories_dps.php');
    exit;
}

// Récupérer les catégories avec le nombre de DPS
$table_error = false;
try {
    $categories = db_fetch_all("
        SELECT c.*, COUNT(d.id) as nb_dps
        FROM fdb_dps_categories c
        LEFT JOIN fdb_dps d ON c.id = d.categorie_id
        GROUP BY c.id
        ORDER BY c.ordre_affichage, c.nom
    ");
} catch (Exception $e) {
    $categories = [];
    $table_error = true;
}

$page_title = 'Catégories DPS';
$breadcrumb = [
    ['label' => 'Administration'],
    ['label' => 'Catégories DPS']
];

ob_start();
?>

<style>
.cat-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px; }
.cat-card {
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 8px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
}
.cat-icon {
    width: 48px;
    height: 48px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: #fff;
}
.cat-info { flex: 1; }
.cat-name { font-weight: 600; font-size: 16px; }
.cat-count { font-size: 13px; color: var(--fdb-text-muted); margin-top: 2px; }
.cat-actions { display: flex; gap: 6px; }

/* Modal */
.fdb-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
}
.fdb-modal-backdrop {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.7);
}
.fdb-modal-content {
    position: relative;
    background: var(--fdb-card-bg);
    border: 1px solid var(--fdb-border);
    border-radius: 12px;
    width: 90%;
    max-width: 500px;
    max-height: 90vh;
    overflow: hidden;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5);
}
.fdb-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 20px;
    border-bottom: 1px solid var(--fdb-border);
}
.fdb-modal-header h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
}
.fdb-modal-close {
    background: none;
    border: none;
    color: var(--fdb-text-muted);
    cursor: pointer;
    padding: 4px;
    font-size: 18px;
}
.fdb-modal-close:hover {
    color: var(--fdb-text);
}
.fdb-modal-body {
    padding: 20px;
    overflow-y: auto;
    max-height: 60vh;
}
.fdb-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    padding: 16px 20px;
    border-top: 1px solid var(--fdb-border);
    background: var(--fdb-bg);
}
.icon-grid {
    display: grid;
    grid-template-columns: repeat(8, 1fr);
    gap: 8px;
    max-height: 200px;
    overflow-y: auto;
    padding: 8px;
    background: var(--fdb-dark-bg);
    border-radius: 6px;
    margin-top: 8px;
}
.icon-option {
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    cursor: pointer;
    border: 2px solid transparent;
    font-size: 18px;
}
.icon-option:hover { background: var(--fdb-border); }
.icon-option.selected { border-color: var(--fdb-primary); background: rgba(251, 191, 36, 0.2); }
</style>

<!-- Formulaire d'ajout -->
<div class="fdb-card" style="margin-bottom: 24px;">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-plus-circle" style="margin-right: 8px;"></i>Ajouter une catégorie
        </h3>
    </div>
    <div class="fdb-card-body">
        <form method="post" id="add-form">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="add">
            <div style="display: grid; grid-template-columns: 1fr 120px 200px auto; gap: 16px; align-items: end;">
                <div>
                    <label style="display: block; margin-bottom: 6px; font-size: 13px; color: var(--fdb-text-muted);">Nom</label>
                    <input type="text" name="nom" required placeholder="Ex: Roi Léon, Courses de vaches..."
                           style="width: 100%; padding: 10px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); color: var(--fdb-text);">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 6px; font-size: 13px; color: var(--fdb-text-muted);">Couleur</label>
                    <input type="color" name="couleur" value="#3b82f6" style="width: 100%; height: 40px; padding: 4px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); cursor: pointer;">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 6px; font-size: 13px; color: var(--fdb-text-muted);">Icône</label>
                    <div style="position: relative;">
                        <button type="button" id="icon-btn" class="fdb-btn fdb-btn-outline" style="width: 100%; justify-content: flex-start;">
                            <i class="bi bi-calendar-event" id="selected-icon"></i>
                            <span style="margin-left: 8px;">Choisir</span>
                        </button>
                        <input type="hidden" name="icone" id="icone-input" value="bi-calendar-event">
                    </div>
                </div>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter
                </button>
            </div>

            <!-- Sélecteur d'icônes -->
            <div id="icon-picker" style="display: none; margin-top: 16px;">
                <div class="icon-grid">
                    <?php
                    $icons = [
                        // Calendrier
                        'bi-calendar-event', 'bi-calendar-check', 'bi-calendar-week', 'bi-calendar-date',
                        // Météo
                        'bi-sun', 'bi-moon-stars', 'bi-sunrise', 'bi-sunset',
                        // Récompenses
                        'bi-trophy', 'bi-award', 'bi-star', 'bi-heart',
                        // Musique
                        'bi-music-note-list', 'bi-music-note-beamed', 'bi-megaphone', 'bi-broadcast',
                        // Personnes
                        'bi-people', 'bi-person-arms-up', 'bi-person-walking', 'bi-person-badge',
                        // Lieux
                        'bi-flag', 'bi-geo-alt', 'bi-pin-map', 'bi-compass',
                        // Éléments
                        'bi-lightning', 'bi-fire', 'bi-droplet', 'bi-wind',
                        // Secours
                        'bi-truck', 'bi-ambulance', 'bi-cone-striped', 'bi-shield-check',
                        // Temps
                        'bi-clock', 'bi-hourglass', 'bi-stopwatch', 'bi-alarm',
                        // Divers
                        'bi-bullseye', 'bi-crosshair', 'bi-bullhorn', 'bi-bell',
                        // Fête
                        'bi-balloon', 'bi-gift', 'bi-stars', 'bi-emoji-smile',
                        // Médical
                        'bi-heart-pulse', 'bi-bandaid', 'bi-hospital', 'bi-capsule',
                        // Sport
                        'bi-bicycle', 'bi-activity', 'bi-dribbble', 'bi-ticket-perforated',
                        // Animaux (Font Awesome)
                        'fa-solid fa-cow', 'fa-solid fa-horse', 'fa-solid fa-dog', 'fa-solid fa-cat',
                        'fa-solid fa-crow', 'fa-solid fa-fish', 'fa-solid fa-dove', 'fa-solid fa-dragon',
                        // Spécial Fêtes de Bayonne
                        'fa-solid fa-crown', 'fa-solid fa-music', 'fa-solid fa-guitar', 'fa-solid fa-drum'
                    ];
                    foreach ($icons as $icon):
                        $icon_class = (strpos($icon, 'fa-') === 0) ? $icon : 'bi ' . $icon;
                    ?>
                    <div class="icon-option" data-icon="<?php echo $icon; ?>">
                        <i class="<?php echo $icon_class; ?>"></i>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Liste des catégories -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h3 class="fdb-card-title">
            <i class="bi bi-tags" style="margin-right: 8px;"></i>Catégories
            <span class="fdb-badge fdb-badge-info" style="margin-left: 8px;"><?php echo count($categories); ?></span>
        </h3>
    </div>
    <div class="fdb-card-body">
        <?php if ($table_error): ?>
        <div class="fdb-alert fdb-alert-error" style="margin-bottom: 0;">
            <i class="bi bi-exclamation-triangle" style="margin-right: 8px;"></i>
            <div>
                <strong>La table n'existe pas encore.</strong><br>
                <a href="<?php echo $base_url; ?>/sql/create_dps_categories.php" style="color: inherit; text-decoration: underline;">
                    Cliquez ici pour créer la table fdb_dps_categories
                </a>
            </div>
        </div>
        <?php elseif (empty($categories)): ?>
        <div class="fdb-empty-state" style="padding: 40px;">
            <i class="bi bi-tags" style="font-size: 48px; color: var(--fdb-text-muted);"></i>
            <p style="margin: 16px 0 0; color: var(--fdb-text-muted);">
                Aucune catégorie. Ajoutez-en une ci-dessus.
            </p>
        </div>
        <?php else: ?>
        <div class="cat-grid">
            <?php foreach ($categories as $cat):
                $cat_icone = $cat['icone'] ?: 'bi-calendar-event';
                $cat_icon_class = (strpos($cat_icone, 'fa-') === 0) ? $cat_icone : 'bi ' . $cat_icone;
            ?>
            <div class="cat-card">
                <div class="cat-icon" style="background: <?php echo fdb_h($cat['couleur']); ?>;">
                    <i class="<?php echo fdb_h($cat_icon_class); ?>"></i>
                </div>
                <div class="cat-info">
                    <div class="cat-name"><?php echo fdb_h($cat['nom']); ?></div>
                    <div class="cat-count"><?php echo $cat['nb_dps']; ?> DPS</div>
                </div>
                <div class="cat-actions">
                    <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline"
                            onclick="editCategory(<?php echo htmlspecialchars(json_encode($cat)); ?>)">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <?php if ($cat['nb_dps'] == 0): ?>
                    <form method="post" style="display: inline;" onsubmit="return confirm('Supprimer cette catégorie ?');">
                        <?= CsrfProtection::getTokenField() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo $cat['id']; ?>">
                        <button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-danger">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal d'édition -->
<div id="edit-modal" class="fdb-modal" style="display: none;">
    <div class="fdb-modal-backdrop" onclick="closeEditModal()"></div>
    <div class="fdb-modal-content">
        <div class="fdb-modal-header">
            <h3><i class="bi bi-pencil" style="margin-right: 8px;"></i>Modifier la catégorie</h3>
            <button type="button" class="fdb-modal-close" onclick="closeEditModal()">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <form method="post" id="edit-form">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <input type="hidden" name="icone" id="edit-icone-input" value="bi-calendar-event">
            <div class="fdb-modal-body">
                <!-- Prévisualisation -->
                <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 20px; padding: 16px; background: var(--fdb-bg); border-radius: 8px;">
                    <div id="edit-preview-icon" style="width: 56px; height: 56px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 28px; color: #fff; background: #3b82f6;">
                        <i class="bi bi-calendar-event"></i>
                    </div>
                    <div style="flex: 1;">
                        <div id="edit-preview-name" style="font-weight: 600; font-size: 18px;">Nom de la catégorie</div>
                        <div style="font-size: 13px; color: var(--fdb-text-muted);">Prévisualisation</div>
                    </div>
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display: block; margin-bottom: 6px; font-size: 13px; color: var(--fdb-text-muted);">Nom</label>
                    <input type="text" name="nom" id="edit-nom" required
                           style="width: 100%; padding: 10px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); color: var(--fdb-text);"
                           oninput="document.getElementById('edit-preview-name').textContent = this.value || 'Nom de la catégorie'">
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display: block; margin-bottom: 6px; font-size: 13px; color: var(--fdb-text-muted);">Couleur</label>
                    <input type="color" name="couleur" id="edit-couleur"
                           style="width: 100%; height: 44px; padding: 4px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); cursor: pointer;"
                           onchange="document.getElementById('edit-preview-icon').style.background = this.value">
                </div>

                <div>
                    <label style="display: block; margin-bottom: 6px; font-size: 13px; color: var(--fdb-text-muted);">Icône</label>
                    <div class="icon-grid" id="edit-icon-grid">
                        <?php foreach ($icons as $icon):
                            $icon_class = (strpos($icon, 'fa-') === 0) ? $icon : 'bi ' . $icon;
                        ?>
                        <div class="icon-option" data-icon="<?php echo $icon; ?>" onclick="selectEditIcon('<?php echo $icon; ?>')">
                            <i class="<?php echo $icon_class; ?>"></i>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="fdb-modal-footer">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeEditModal()">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-check-lg" style="margin-right: 6px;"></i>Enregistrer
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Fonction pour obtenir la classe CSS d'une icône (Bootstrap Icons ou Font Awesome)
function getIconClass(icon) {
    return icon.startsWith('fa-') ? icon : 'bi ' + icon;
}

// Sélecteur d'icônes (formulaire ajout)
document.getElementById('icon-btn').addEventListener('click', function() {
    const picker = document.getElementById('icon-picker');
    picker.style.display = picker.style.display === 'none' ? 'block' : 'none';
});

document.querySelectorAll('#icon-picker .icon-option').forEach(opt => {
    opt.addEventListener('click', function() {
        const icon = this.dataset.icon;
        document.getElementById('icone-input').value = icon;
        document.getElementById('selected-icon').className = getIconClass(icon);
        document.querySelectorAll('#icon-picker .icon-option').forEach(o => o.classList.remove('selected'));
        this.classList.add('selected');
        document.getElementById('icon-picker').style.display = 'none';
    });
});

// Modal d'édition
function editCategory(cat) {
    const icone = cat.icone || 'bi-calendar-event';
    const couleur = cat.couleur || '#3b82f6';

    document.getElementById('edit-id').value = cat.id;
    document.getElementById('edit-nom').value = cat.nom;
    document.getElementById('edit-couleur').value = couleur;
    document.getElementById('edit-icone-input').value = icone;

    // Mettre à jour la prévisualisation
    document.getElementById('edit-preview-name').textContent = cat.nom;
    document.getElementById('edit-preview-icon').style.background = couleur;
    document.getElementById('edit-preview-icon').innerHTML = '<i class="' + getIconClass(icone) + '"></i>';

    // Marquer l'icône sélectionnée
    document.querySelectorAll('#edit-icon-grid .icon-option').forEach(opt => {
        opt.classList.remove('selected');
        if (opt.dataset.icon === icone) {
            opt.classList.add('selected');
        }
    });

    document.getElementById('edit-modal').style.display = 'flex';
}

function selectEditIcon(icon) {
    document.getElementById('edit-icone-input').value = icon;
    document.getElementById('edit-preview-icon').innerHTML = '<i class="' + getIconClass(icon) + '"></i>';

    document.querySelectorAll('#edit-icon-grid .icon-option').forEach(opt => {
        opt.classList.remove('selected');
        if (opt.dataset.icon === icon) {
            opt.classList.add('selected');
        }
    });
}

function closeEditModal() {
    document.getElementById('edit-modal').style.display = 'none';
}

// Fermer modal avec Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeEditModal();
});
</script>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
