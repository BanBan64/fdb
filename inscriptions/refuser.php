<?php
/**
 * FDB - Fetes de Bayonne - Refus d'une Inscription
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once dirname(FDB_ROOT) . '/shared/includes/CsrfProtection.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash("Vous n'avez pas la permission de refuser les inscriptions.", 'error');
    header('Location: ' . fdb_base_url() . '/inscriptions/');
    exit;
}

$edition = fdb_require_edition();
$base_url = fdb_base_url();
$user = fdb_get_current_user();

// Recuperer l'inscription
$inscription_id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$inscription = db_fetch_one("
    SELECT i.*, d.nom AS departement_nom
    FROM fdb_inscriptions i
    LEFT JOIN fdb_departements d ON i.departement_code = d.code
    WHERE i.id = ? AND i.edition_id = ? AND i.statut = 'EN_ATTENTE'
", [$inscription_id, $edition['id']]);

if (!$inscription) {
    fdb_set_flash("Inscription introuvable ou deja traitee.", 'error');
    header('Location: ' . $base_url . '/inscriptions/');
    exit;
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $motif = trim($_POST['motif'] ?? '');

    try {
        // Mettre a jour l'inscription
        db_execute("
            UPDATE fdb_inscriptions
            SET statut = 'REFUSEE',
                validee_par_user_id = ?,
                date_validation = NOW(),
                notes_admin = ?
            WHERE id = ?
        ", [$user['id'], $motif ?: null, $inscription_id]);

        // Logger l'action
        fdb_logAction('refus', 'fdb_inscriptions', $inscription_id,
            "Refus inscription {$inscription['departement_code']}" . ($motif ? " - Motif: {$motif}" : ''));

        fdb_set_flash("Inscription refusee.", 'success');
        header('Location: ' . $base_url . '/inscriptions/voir.php?id=' . $inscription_id);
        exit;

    } catch (Exception $e) {
        fdb_set_flash("Erreur lors du refus : " . $e->getMessage(), 'error');
    }
}

// Afficher le formulaire de refus
ob_start();
?>

<div style="max-width: 500px; margin: 0 auto;">
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-x-circle me-2" style="color: var(--fdb-danger);"></i>
                Refuser l'inscription
            </h3>
        </div>
        <div class="fdb-card-body">
            <div style="background: var(--fdb-bg); padding: 16px; border-radius: 8px; margin-bottom: 20px;">
                <strong><?= fdb_h($inscription['departement_code']) ?> - <?= fdb_h($inscription['departement_nom']) ?></strong><br>
                <span style="color: var(--fdb-text-muted);">
                    Demandeur : <?= fdb_h($inscription['nom_demandeur']) ?>
                </span>
            </div>

            <form method="post">
                <?= CsrfProtection::getTokenField() ?>
                <input type="hidden" name="id" value="<?= $inscription_id ?>">

                <div class="form-group">
                    <label class="form-label">Motif du refus (optionnel)</label>
                    <textarea name="motif" class="form-control" rows="4"
                              placeholder="Expliquez la raison du refus..."></textarea>
                </div>

                <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                    <a href="<?= $base_url ?>/inscriptions/voir.php?id=<?= $inscription_id ?>"
                       class="fdb-btn fdb-btn-outline">
                        Annuler
                    </a>
                    <button type="submit" class="fdb-btn" style="background: var(--fdb-danger); color: white;">
                        <i class="bi bi-x-lg"></i> Confirmer le refus
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
$page_title = "Refuser l'inscription";
$breadcrumb = [
    ['label' => 'Inscriptions', 'url' => $base_url . '/inscriptions/'],
    ['label' => 'Inscription #' . $inscription_id, 'url' => $base_url . '/inscriptions/voir.php?id=' . $inscription_id],
    ['label' => 'Refuser']
];

require_once FDB_ROOT . '/includes/layout.php';
