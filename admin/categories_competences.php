<?php
define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';
fdb_require_login();
fdb_require_permission('admin');

$base_url = fdb_base_url();

// Creer table
db_execute("CREATE TABLE IF NOT EXISTS fdb_competence_types (code VARCHAR(20) PRIMARY KEY, libelle VARCHAR(100) NOT NULL, icone VARCHAR(50) DEFAULT 'star', ordre_affichage INT DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$defaults = [['operationnel','Operationnelles','shield-check',1],['medical','Medicales','heart-pulse',2],['permis','Permis','truck',3],['specialite','Specialites','tools',4],['diplome','Diplomes','award',5]];
foreach ($defaults as $d) { db_execute("INSERT IGNORE INTO fdb_competence_types (code,libelle,icone,ordre_affichage) VALUES (?,?,?,?)", $d); }

$edit = isset($_GET['edit']) ? db_fetch_one("SELECT * FROM fdb_competence_types WHERE code = ?", [$_GET['edit']]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $code = $_POST['code'] ?? '';
    $libelle = trim($_POST['libelle'] ?? '');
    $icone = trim($_POST['icone'] ?? 'star');
    $ordre = (int)($_POST['ordre'] ?? 0);
    if ($code && $libelle) {
        db_execute("UPDATE fdb_competence_types SET libelle=?, icone=?, ordre_affichage=? WHERE code=?", [$libelle, $icone, $ordre, $code]);
        fdb_set_flash('Categorie modifiee', 'success');
    }
    header('Location: '.$base_url.'/admin/categories_competences.php');
    exit;
}

$types = db_fetch_all("SELECT t.*, (SELECT COUNT(*) FROM fdb_competences WHERE type=t.code) as nb FROM fdb_competence_types t ORDER BY ordre_affichage");
$page_title = 'Categories de competences';
$breadcrumb = [['label'=>'Administration'],['label'=>'Categories']];
$current_edition = fdb_require_edition();
ob_start();
?>
<div style="display:flex;gap:24px;flex-wrap:wrap;">
<div style="flex:2;min-width:400px;">
<div class="fdb-card">
<div class="fdb-card-header"><h3 class="fdb-card-title"><i class="bi bi-folder"></i> Categories de competences</h3></div>
<div class="fdb-card-body" style="padding:0;">
<table style="width:100%;border-collapse:collapse;">
<thead><tr style="background:rgba(0,0,0,0.15);">
<th style="padding:12px;text-align:left;width:60px;">Ordre</th>
<th style="padding:12px;text-align:left;width:50px;">Icone</th>
<th style="padding:12px;text-align:left;">Libelle</th>
<th style="padding:12px;text-align:left;width:80px;">Competences</th>
<th style="padding:12px;width:80px;"></th>
</tr></thead>
<tbody>
<?php foreach($types as $t): ?>
<tr style="border-bottom:1px solid var(--fdb-border);">
<td style="padding:12px;"><?=$t['ordre_affichage']?></td>
<td style="padding:12px;"><i class="bi bi-<?=fdb_h($t['icone'])?>"></i></td>
<td style="padding:12px;"><strong><?=fdb_h($t['libelle'])?></strong><br><small style="color:var(--fdb-text-muted);">Code: <?=fdb_h($t['code'])?></small></td>
<td style="padding:12px;"><?=$t['nb']?></td>
<td style="padding:12px;"><a href="?edit=<?=fdb_h($t['code'])?>" class="fdb-btn fdb-btn-sm fdb-btn-outline"><i class="bi bi-pencil"></i></a></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</div>
<?php if($edit): ?>
<div style="flex:1;min-width:300px;">
<div class="fdb-card">
<div class="fdb-card-header" style="display:flex;justify-content:space-between;align-items:center;">
<h3 class="fdb-card-title"><i class="bi bi-pencil"></i> Modifier</h3>
<a href="<?=$base_url?>/admin/categories_competences.php" class="fdb-btn fdb-btn-sm fdb-btn-outline"><i class="bi bi-x-lg"></i></a>
</div>
<div class="fdb-card-body">
<form method="post">
<?= CsrfProtection::getTokenField() ?>
<input type="hidden" name="code" value="<?=fdb_h($edit['code'])?>">
<div style="margin-bottom:16px;">
<label style="display:block;margin-bottom:6px;font-weight:500;">Code</label>
<input type="text" class="form-control" value="<?=fdb_h($edit['code'])?>" disabled style="background:var(--fdb-bg);">
</div>
<div style="margin-bottom:16px;">
<label style="display:block;margin-bottom:6px;font-weight:500;">Libelle *</label>
<input type="text" name="libelle" class="form-control" value="<?=fdb_h($edit['libelle'])?>" required>
</div>
<div style="display:flex;gap:12px;margin-bottom:16px;">
<div style="flex:1;">
<label style="display:block;margin-bottom:6px;font-weight:500;">Icone Bootstrap</label>
<div style="display:flex;">
<span style="padding:8px 12px;background:var(--fdb-bg);border:1px solid var(--fdb-border);border-right:none;border-radius:6px 0 0 6px;"><i class="bi bi-<?=fdb_h($edit['icone'])?>"></i></span>
<input type="text" name="icone" class="form-control" value="<?=fdb_h($edit['icone'])?>" style="border-radius:0 6px 6px 0;">
</div>
<small style="color:var(--fdb-text-muted);">Ex: star, heart, shield-check, award, tools, truck</small>
</div>
<div style="width:80px;">
<label style="display:block;margin-bottom:6px;font-weight:500;">Ordre</label>
<input type="number" name="ordre" class="form-control" value="<?=$edit['ordre_affichage']?>">
</div>
</div>
<button type="submit" class="fdb-btn fdb-btn-primary"><i class="bi bi-check-lg"></i> Enregistrer</button>
</form>
</div>
</div>
</div>
<?php endif; ?>
</div>
<style>
.form-control{width:100%;padding:8px 12px;border:1px solid var(--fdb-border);border-radius:6px;background:var(--fdb-bg);color:var(--fdb-text);font-size:14px;}
.form-control:focus{outline:none;border-color:var(--fdb-primary);}
</style>
<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
