<?php
define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';
fdb_require_login();
fdb_require_permission('admin');

$base_url = fdb_base_url();
$current_edition = fdb_require_edition();

// Créer table types si nécessaire
db_execute("CREATE TABLE IF NOT EXISTS fdb_competence_types (code VARCHAR(20) PRIMARY KEY, libelle VARCHAR(100) NOT NULL, icone VARCHAR(50) DEFAULT 'star', ordre_affichage INT DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$defaults = [['operationnel','Opérationnelles','shield-check',1],['medical','Médicales','heart-pulse',2],['permis','Permis','truck',3],['specialite','Spécialités','tools',4],['diplome','Diplômes','award',5]];
foreach ($defaults as $d) { db_execute("INSERT IGNORE INTO fdb_competence_types (code,libelle,icone,ordre_affichage) VALUES (?,?,?,?)", $d); }

// Traitement POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $action = $_POST['action'] ?? '';

    // Ajouter catégorie
    if ($action === 'add_type') {
        $code = trim($_POST['code'] ?? '');
        $libelle = trim($_POST['libelle'] ?? '');
        $icone = trim($_POST['icone'] ?? 'star');
        $ordre = (int)($_POST['ordre'] ?? 99);
        if ($code && $libelle) {
            db_execute("INSERT INTO fdb_competence_types (code, libelle, icone, ordre_affichage) VALUES (?, ?, ?, ?)", [$code, $libelle, $icone, $ordre]);
            fdb_set_flash('Catégorie ajoutée', 'success');
        }
        header('Location: '.$base_url.'/admin/competences.php');
        exit;
    }

    // Modifier catégorie
    if ($action === 'edit_type') {
        $code = $_POST['code'] ?? '';
        $libelle = trim($_POST['libelle'] ?? '');
        $icone = trim($_POST['icone'] ?? 'star');
        $ordre = (int)($_POST['ordre'] ?? 0);
        if ($code && $libelle) {
            db_execute("UPDATE fdb_competence_types SET libelle=?, icone=?, ordre_affichage=? WHERE code=?", [$libelle, $icone, $ordre, $code]);
            fdb_set_flash('Catégorie modifiée', 'success');
        }
        header('Location: '.$base_url.'/admin/competences.php');
        exit;
    }

    // Ajouter compétence
    if ($action === 'add') {
        $code = trim($_POST['code'] ?? '');
        $libelle = trim($_POST['libelle'] ?? '');
        $type = $_POST['type'] ?? 'operationnel';
        $description = trim($_POST['description'] ?? '');
        if ($code && $libelle) {
            db_execute("INSERT INTO fdb_competences (code, libelle, type, description) VALUES (?, ?, ?, ?)", [$code, $libelle, $type, $description]);
            fdb_set_flash('Compétence ajoutée', 'success');
        }
        header('Location: '.$base_url.'/admin/competences.php');
        exit;
    }

    // Modifier compétence
    if ($action === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $libelle = trim($_POST['libelle'] ?? '');
        $type = $_POST['type'] ?? 'operationnel';
        $description = trim($_POST['description'] ?? '');
        if ($id && $code && $libelle) {
            db_execute("UPDATE fdb_competences SET code=?, libelle=?, type=?, description=? WHERE id=?", [$code, $libelle, $type, $description, $id]);
            fdb_set_flash('Compétence modifiée', 'success');
        }
        header('Location: '.$base_url.'/admin/competences.php');
        exit;
    }

    // Supprimer compétence
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            db_execute("DELETE FROM fdb_competences WHERE id=?", [$id]);
            fdb_set_flash('Compétence supprimée', 'success');
        }
        header('Location: '.$base_url.'/admin/competences.php');
        exit;
    }
}

// Récupérer les types et compétences
$types = db_fetch_all("SELECT * FROM fdb_competence_types ORDER BY ordre_affichage");
$competences = db_fetch_all("SELECT c.*, t.libelle as type_libelle, t.icone as type_icone FROM fdb_competences c LEFT JOIN fdb_competence_types t ON c.type = t.code ORDER BY t.ordre_affichage, c.ordre_affichage, c.libelle");

// Grouper par type
$grouped = [];
foreach ($types as $t) {
    $grouped[$t['code']] = ['type' => $t, 'items' => []];
}
foreach ($competences as $c) {
    $type = $c['type'] ?? 'operationnel';
    if (isset($grouped[$type])) {
        $grouped[$type]['items'][] = $c;
    }
}

$page_title = 'Gestion des compétences';
$breadcrumb = [['label' => 'Administration'], ['label' => 'Compétences']];
ob_start();
?>

<div style="display:flex;gap:24px;flex-wrap:wrap;">
    <!-- Colonne gauche : liste des compétences -->
    <div style="flex:2;min-width:500px;">
        <?php foreach ($grouped as $code => $group): ?>
        <div class="fdb-card" style="margin-bottom:20px;">
            <div class="fdb-card-header" style="display:flex;justify-content:space-between;align-items:center;">
                <h3 class="fdb-card-title">
                    <i class="bi bi-<?=fdb_h($group['type']['icone'])?>"></i>
                    <?=fdb_h($group['type']['libelle'])?>
                    <span style="font-weight:normal;font-size:14px;color:var(--fdb-text-muted);">(<?=count($group['items'])?>)</span>
                </h3>
                <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline" onclick="openTypeModal('<?=fdb_h($code)?>', '<?=fdb_h(addslashes($group['type']['libelle']))?>', '<?=fdb_h($group['type']['icone'])?>', <?=$group['type']['ordre_affichage']?>)">
                    <i class="bi bi-pencil"></i> Renommer
                </button>
            </div>
            <div class="fdb-card-body" style="padding:0;">
                <?php if (empty($group['items'])): ?>
                <p style="padding:16px;color:var(--fdb-text-muted);margin:0;">Aucune compétence dans cette catégorie</p>
                <?php else: ?>
                <table style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr style="background:rgba(0,0,0,0.1);">
                            <th style="padding:8px 12px;text-align:left;width:70px;">Code</th>
                            <th style="padding:8px 12px;text-align:left;">Libellé</th>
                            <th style="padding:8px 12px;width:70px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($group['items'] as $c): ?>
                        <tr style="border-bottom:1px solid var(--fdb-border);">
                            <td style="padding:8px 12px;"><strong><?=fdb_h($c['code'])?></strong></td>
                            <td style="padding:8px 12px;"><?=fdb_h($c['libelle'])?></td>
                            <td style="padding:8px 12px;white-space:nowrap;">
                                <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline" style="padding:4px 8px;" onclick="openEditModal(<?=$c['id']?>, '<?=fdb_h(addslashes($c['code']))?>', '<?=fdb_h(addslashes($c['libelle']))?>', '<?=fdb_h($c['type'])?>', '<?=fdb_h(addslashes($c['description'] ?? ''))?>')" title="Modifier"><i class="bi bi-pencil"></i></button>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Supprimer ?');"><?= CsrfProtection::getTokenField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$c['id']?>"><button type="submit" class="fdb-btn fdb-btn-sm fdb-btn-outline" style="padding:4px 8px;color:var(--fdb-danger);" title="Supprimer"><i class="bi bi-trash"></i></button></form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Colonne droite : formulaire ajout -->
    <div style="flex:1;min-width:300px;">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title"><i class="bi bi-plus-circle"></i> Ajouter une compétence</h3>
            </div>
            <div class="fdb-card-body">
                <form method="post">
                    <?= CsrfProtection::getTokenField() ?>
                    <input type="hidden" name="action" value="add">
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Code *</label>
                        <input type="text" name="code" class="form-control" required placeholder="Ex: PSE1">
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Libellé *</label>
                        <input type="text" name="libelle" class="form-control" required placeholder="Ex: Secouriste">
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Catégorie</label>
                        <select name="type" class="form-control">
                            <?php foreach ($types as $t): ?>
                            <option value="<?=fdb_h($t['code'])?>"><?=fdb_h($t['libelle'])?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Description</label>
                        <textarea name="description" class="form-control" rows="3" placeholder="Description optionnelle"></textarea>
                    </div>
                    <button type="submit" class="fdb-btn fdb-btn-primary" style="width:100%;">
                        <i class="bi bi-plus-lg"></i> Ajouter
                    </button>
                </form>
            </div>
        </div>

        <!-- Formulaire ajout catégorie -->
        <div class="fdb-card" style="margin-top:20px;">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title"><i class="bi bi-folder-plus"></i> Ajouter une catégorie</h3>
            </div>
            <div class="fdb-card-body">
                <form method="post" id="addTypeForm">
                    <?= CsrfProtection::getTokenField() ?>
                    <input type="hidden" name="action" value="add_type">
                    <input type="hidden" name="icone" id="newTypeIcone" value="star">
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Code *</label>
                        <input type="text" name="code" class="form-control" required placeholder="Ex: formation">
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Libellé *</label>
                        <input type="text" name="libelle" class="form-control" required placeholder="Ex: Formations">
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Icône</label>
                        <div style="display:flex;flex-wrap:wrap;gap:4px;">
                            <?php
                            $icones_cat = ['star','shield-check','heart-pulse','truck','tools','award','person','people','clipboard-check','calendar-check','bookmark','lightning','trophy','gift','gear','mortarboard'];
                            foreach ($icones_cat as $ic): ?>
                            <button type="button" class="new-icon-btn" data-icon="<?=$ic?>" onclick="selectNewTypeIcon('<?=$ic?>')" style="width:32px;height:32px;border:2px solid var(--fdb-border);border-radius:4px;background:var(--fdb-bg);color:var(--fdb-text);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:14px;" title="<?=$ic?>">
                                <i class="bi bi-<?=$ic?>"></i>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div style="margin-bottom:16px;">
                        <label style="display:block;margin-bottom:6px;font-weight:500;">Ordre</label>
                        <input type="number" name="ordre" class="form-control" value="<?=count($types)+1?>" style="width:80px;">
                    </div>
                    <button type="submit" class="fdb-btn fdb-btn-primary" style="width:100%;">
                        <i class="bi bi-plus-lg"></i> Ajouter
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal modification catégorie -->
<div id="typeModal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:1000;justify-content:center;align-items:center;">
    <div style="background:var(--fdb-card-bg);border-radius:12px;padding:24px;max-width:400px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.3);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
            <h3 style="margin:0;"><i class="bi bi-folder"></i> Modifier la catégorie</h3>
            <button type="button" onclick="closeTypeModal()" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--fdb-text);">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="edit_type">
            <input type="hidden" name="code" id="typeCode">
            <div style="margin-bottom:16px;">
                <label style="display:block;margin-bottom:6px;font-weight:500;">Libellé *</label>
                <input type="text" name="libelle" id="typeLibelle" class="form-control" required>
            </div>
            <div style="margin-bottom:16px;">
                <label style="display:block;margin-bottom:6px;font-weight:500;">Icône</label>
                <input type="hidden" name="icone" id="typeIcone" value="star">
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    <?php
                    $icones = ['shield-check','heart-pulse','truck','tools','award','star','person','people','clipboard-check','calendar-check','geo-alt','telephone','envelope','flag','bookmark','lightning','fire','water','sun','moon-stars','eye','hand-thumbs-up','chat','megaphone','camera','music-note','trophy','gift','house','gear'];
                    foreach ($icones as $ic): ?>
                    <button type="button" class="icon-btn" data-icon="<?=$ic?>" onclick="selectIcon('<?=$ic?>')" style="width:36px;height:36px;border:2px solid var(--fdb-border);border-radius:6px;background:var(--fdb-bg);color:var(--fdb-text);cursor:pointer;display:flex;align-items:center;justify-content:center;" title="<?=$ic?>">
                        <i class="bi bi-<?=$ic?>"></i>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div style="margin-bottom:20px;">
                <label style="display:block;margin-bottom:6px;font-weight:500;">Ordre</label>
                <input type="number" name="ordre" id="typeOrdre" class="form-control" style="width:80px;">
            </div>
            <div style="display:flex;gap:12px;">
                <button type="button" onclick="closeTypeModal()" class="fdb-btn fdb-btn-outline" style="flex:1;">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary" style="flex:1;"><i class="bi bi-check-lg"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal modification compétence -->
<div id="editModal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:1000;justify-content:center;align-items:center;">
    <div style="background:var(--fdb-card-bg);border-radius:12px;padding:24px;max-width:450px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.3);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
            <h3 style="margin:0;"><i class="bi bi-pencil"></i> Modifier la compétence</h3>
            <button type="button" onclick="closeEditModal()" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--fdb-text);">&times;</button>
        </div>
        <form method="post">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="editId">
            <div style="margin-bottom:16px;">
                <label style="display:block;margin-bottom:6px;font-weight:500;">Code *</label>
                <input type="text" name="code" id="editCode" class="form-control" required>
            </div>
            <div style="margin-bottom:16px;">
                <label style="display:block;margin-bottom:6px;font-weight:500;">Libellé *</label>
                <input type="text" name="libelle" id="editLibelle" class="form-control" required>
            </div>
            <div style="margin-bottom:16px;">
                <label style="display:block;margin-bottom:6px;font-weight:500;">Catégorie</label>
                <select name="type" id="editType" class="form-control">
                    <?php foreach ($types as $t): ?>
                    <option value="<?=fdb_h($t['code'])?>"><?=fdb_h($t['libelle'])?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="margin-bottom:20px;">
                <label style="display:block;margin-bottom:6px;font-weight:500;">Description</label>
                <textarea name="description" id="editDescription" class="form-control" rows="3"></textarea>
            </div>
            <div style="display:flex;gap:12px;">
                <button type="button" onclick="closeEditModal()" class="fdb-btn fdb-btn-outline" style="flex:1;">Annuler</button>
                <button type="submit" class="fdb-btn fdb-btn-primary" style="flex:1;"><i class="bi bi-check-lg"></i> Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<style>
.form-control {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid var(--fdb-border);
    border-radius: 6px;
    background: var(--fdb-bg);
    color: var(--fdb-text);
    font-size: 14px;
}
.form-control:focus {
    outline: none;
    border-color: var(--fdb-primary);
}
</style>

<script>
function openTypeModal(code, libelle, icone, ordre) {
    document.getElementById('typeCode').value = code;
    document.getElementById('typeLibelle').value = libelle;
    document.getElementById('typeIcone').value = icone;
    document.getElementById('typeOrdre').value = ordre;
    selectIcon(icone);
    document.getElementById('typeModal').style.display = 'flex';
}

function closeTypeModal() {
    document.getElementById('typeModal').style.display = 'none';
}

function selectIcon(icone) {
    document.getElementById('typeIcone').value = icone;
    document.querySelectorAll('.icon-btn').forEach(function(btn) {
        btn.style.borderColor = 'var(--fdb-border)';
        btn.style.background = 'var(--fdb-bg)';
    });
    var selected = document.querySelector('.icon-btn[data-icon="' + icone + '"]');
    if (selected) {
        selected.style.borderColor = 'var(--fdb-primary)';
        selected.style.background = 'rgba(0, 102, 204, 0.2)';
    }
}

function selectNewTypeIcon(icone) {
    document.getElementById('newTypeIcone').value = icone;
    document.querySelectorAll('.new-icon-btn').forEach(function(btn) {
        btn.style.borderColor = 'var(--fdb-border)';
        btn.style.background = 'var(--fdb-bg)';
    });
    var selected = document.querySelector('.new-icon-btn[data-icon="' + icone + '"]');
    if (selected) {
        selected.style.borderColor = 'var(--fdb-primary)';
        selected.style.background = 'rgba(0, 102, 204, 0.2)';
    }
}

function openEditModal(id, code, libelle, type, description) {
    document.getElementById('editId').value = id;
    document.getElementById('editCode').value = code;
    document.getElementById('editLibelle').value = libelle;
    document.getElementById('editType').value = type;
    document.getElementById('editDescription').value = description;
    document.getElementById('editModal').style.display = 'flex';
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}

// Fermer modales avec Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeTypeModal();
        closeEditModal();
    }
});

// Fermer modales en cliquant à côté
document.getElementById('typeModal').addEventListener('click', function(e) {
    if (e.target === this) closeTypeModal();
});
document.getElementById('editModal').addEventListener('click', function(e) {
    if (e.target === this) closeEditModal();
});
</script>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
