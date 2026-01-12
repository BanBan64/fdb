<?php
/**
 * FDB - Fetes de Bayonne - Detail d'une Inscription
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('inscriptions')) {
    fdb_set_flash("Vous n'avez pas la permission d'acceder aux inscriptions.", 'error');
    header('Location: ' . fdb_base_url() . '/');
    exit;
}

$edition = fdb_require_edition();
$base_url = fdb_base_url();

// Recuperer l'inscription
$inscription_id = (int)($_GET['id'] ?? 0);
$inscription = db_fetch_one("
    SELECT i.*,
           d.nom AS departement_nom
    FROM fdb_inscriptions i
    LEFT JOIN fdb_departements d ON i.departement_code = d.code
    WHERE i.id = ? AND i.edition_id = ?
", [$inscription_id, $edition['id']]);

if (!$inscription) {
    fdb_set_flash("Inscription introuvable.", 'error');
    header('Location: ' . $base_url . '/inscriptions/');
    exit;
}

// Recuperer les benevoles de l'inscription
$benevoles = db_fetch_all("
    SELECT * FROM fdb_inscription_benevoles
    WHERE inscription_id = ?
    ORDER BY est_chef_detachement DESC, nom, prenom
", [$inscription_id]);

// Info validateur si validee/refusee
$validateur = null;
if ($inscription['validee_par_user_id']) {
    $validateur = db_fetch_one("SELECT * FROM fdb_users WHERE id = ?", [$inscription['validee_par_user_id']]);
}

$can_edit = fdb_has_permission('write') && $inscription['statut'] === 'EN_ATTENTE';

ob_start();
?>

<div class="row" style="display: flex; gap: 24px; flex-wrap: wrap;">
    <!-- Colonne gauche : Infos -->
    <div style="flex: 1; min-width: 300px;">
        <!-- Infos Demandeur -->
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-person-badge me-2"></i>Demandeur
                </h3>
                <?= fdb_getBadgeStatutInscription($inscription['statut']) ?>
            </div>
            <div class="fdb-card-body">
                <dl style="display: grid; grid-template-columns: 140px 1fr; gap: 8px 16px;">
                    <dt style="color: var(--fdb-text-muted);">Departement</dt>
                    <dd>
                        <span class="fdb-badge fdb-badge-info"><?= fdb_h($inscription['departement_code']) ?></span>
                        <?= fdb_h($inscription['departement_nom']) ?>
                    </dd>

                    <dt style="color: var(--fdb-text-muted);">Nom</dt>
                    <dd><strong><?= fdb_h($inscription['nom_demandeur']) ?></strong></dd>

                    <dt style="color: var(--fdb-text-muted);">Email</dt>
                    <dd>
                        <a href="mailto:<?= fdb_h($inscription['email_demandeur']) ?>" style="color: var(--fdb-primary-light);">
                            <?= fdb_h($inscription['email_demandeur']) ?>
                        </a>
                    </dd>

                    <?php if ($inscription['telephone_demandeur']): ?>
                    <dt style="color: var(--fdb-text-muted);">Telephone</dt>
                    <dd><?= fdb_h($inscription['telephone_demandeur']) ?></dd>
                    <?php endif; ?>

                    <?php if ($inscription['numero_eprotec']): ?>
                    <dt style="color: var(--fdb-text-muted);">N° eProtec</dt>
                    <dd><?= fdb_h($inscription['numero_eprotec']) ?></dd>
                    <?php endif; ?>

                    <?php if ($inscription['jour_arrivee']): ?>
                    <dt style="color: var(--fdb-text-muted);">Arrivee prevue</dt>
                    <dd><?= fdb_h($inscription['jour_arrivee']) ?></dd>
                    <?php endif; ?>

                    <dt style="color: var(--fdb-text-muted);">Date soumission</dt>
                    <dd><?= fdb_formatDateFr($inscription['date_soumission'], true) ?></dd>
                </dl>
            </div>
        </div>

        <!-- Vehicules -->
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-truck me-2"></i>Vehicules declares
                </h3>
            </div>
            <div class="fdb-card-body">
                <div style="display: flex; gap: 24px; text-align: center;">
                    <div>
                        <div style="font-size: 28px; font-weight: 700; color: var(--fdb-primary-light);">
                            <?= $inscription['nb_vps'] ?>
                        </div>
                        <div style="font-size: 12px; color: var(--fdb-text-muted);">VPS</div>
                    </div>
                    <div>
                        <div style="font-size: 28px; font-weight: 700; color: var(--fdb-warning);">
                            <?= $inscription['nb_vtp'] ?>
                        </div>
                        <div style="font-size: 12px; color: var(--fdb-text-muted);">VTP</div>
                    </div>
                    <div>
                        <div style="font-size: 28px; font-weight: 700; color: var(--fdb-text-muted);">
                            <?= $inscription['nb_autres_vehicules'] ?>
                        </div>
                        <div style="font-size: 12px; color: var(--fdb-text-muted);">Autres</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Historique -->
        <?php if ($inscription['statut'] !== 'EN_ATTENTE'): ?>
        <div class="fdb-card mb-4">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-clock-history me-2"></i>Historique
                </h3>
            </div>
            <div class="fdb-card-body">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <?php if ($inscription['statut'] === 'VALIDEE'): ?>
                        <i class="bi bi-check-circle" style="color: var(--fdb-success); font-size: 24px;"></i>
                        <div>
                            <strong>Validee</strong>
                            <?php if ($validateur): ?>
                                par <?= fdb_h($validateur['prenom'] . ' ' . $validateur['nom']) ?>
                            <?php endif; ?>
                            <br>
                            <span style="font-size: 12px; color: var(--fdb-text-muted);">
                                <?= fdb_formatDateFr($inscription['date_validation'], true) ?>
                            </span>
                        </div>
                    <?php else: ?>
                        <i class="bi bi-x-circle" style="color: var(--fdb-danger); font-size: 24px;"></i>
                        <div>
                            <strong>Refusee</strong>
                            <?php if ($validateur): ?>
                                par <?= fdb_h($validateur['prenom'] . ' ' . $validateur['nom']) ?>
                            <?php endif; ?>
                            <br>
                            <span style="font-size: 12px; color: var(--fdb-text-muted);">
                                <?= fdb_formatDateFr($inscription['date_validation'], true) ?>
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($inscription['notes_admin']): ?>
                    <div style="margin-top: 12px; padding: 12px; background: var(--fdb-bg); border-radius: 8px;">
                        <strong>Notes :</strong><br>
                        <?= nl2br(fdb_h($inscription['notes_admin'])) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Actions -->
        <?php if ($can_edit): ?>
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-lightning me-2"></i>Actions
                </h3>
            </div>
            <div class="fdb-card-body">
                <div style="display: flex; gap: 12px;">
                    <a href="<?= $base_url ?>/inscriptions/valider.php?id=<?= $inscription['id'] ?>"
                       class="fdb-btn fdb-btn-primary"
                       onclick="return confirm('Valider cette inscription ? Les benevoles seront crees automatiquement.');">
                        <i class="bi bi-check-lg"></i> Valider
                    </a>
                    <a href="<?= $base_url ?>/inscriptions/refuser.php?id=<?= $inscription['id'] ?>"
                       class="fdb-btn fdb-btn-outline"
                       style="color: var(--fdb-danger); border-color: var(--fdb-danger);">
                        <i class="bi bi-x-lg"></i> Refuser
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Colonne droite : Benevoles -->
    <div style="flex: 2; min-width: 400px;">
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-people me-2"></i>Benevoles declares
                    <span class="fdb-badge fdb-badge-info ms-2"><?= count($benevoles) ?></span>
                </h3>
            </div>
            <div class="fdb-card-body" style="padding: 0;">
                <?php if (empty($benevoles)): ?>
                    <div class="fdb-empty-state">
                        <i class="bi bi-people"></i>
                        <p>Aucun benevole declare</p>
                    </div>
                <?php else: ?>
                    <table class="fdb-table">
                        <thead>
                            <tr>
                                <th>Nom</th>
                                <th>Role</th>
                                <th>Disponibilites</th>
                                <th>VAC</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($benevoles as $b): ?>
                                <tr>
                                    <td>
                                        <strong><?= fdb_h($b['nom'] . ' ' . $b['prenom']) ?></strong>
                                        <?php if ($b['est_chef_detachement']): ?>
                                            <span class="fdb-badge fdb-badge-warning ms-2">Chef</span>
                                        <?php endif; ?>
                                        <?php if ($b['benevole_id']): ?>
                                            <br>
                                            <a href="<?= $base_url ?>/benevoles/voir.php?id=<?= $b['benevole_id'] ?>"
                                               style="font-size: 11px; color: var(--fdb-primary-light);">
                                                <i class="bi bi-link-45deg"></i> Voir fiche
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= fdb_h($b['role']) ?: '<span class="text-muted">-</span>' ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                            <?php
                                            $jours = [
                                                'dispo_mercredi' => 'Mer',
                                                'dispo_jeudi' => 'Jeu',
                                                'dispo_vendredi' => 'Ven',
                                                'dispo_samedi' => 'Sam',
                                                'dispo_dimanche' => 'Dim'
                                            ];
                                            foreach ($jours as $col => $label):
                                                $class = $b[$col] ? 'fdb-badge-success' : 'fdb-badge-secondary opacity-50';
                                            ?>
                                                <span class="fdb-badge <?= $class ?>" style="font-size: 10px; padding: 2px 6px;">
                                                    <?= $label ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php if ($b['volontaire_vac']): ?>
                                            <i class="bi bi-check-circle" style="color: var(--fdb-success);"></i>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
$page_title = "Inscription #" . $inscription['id'];
$breadcrumb = [
    ['label' => 'Inscriptions', 'url' => $base_url . '/inscriptions/'],
    ['label' => $inscription['departement_code'] . ' - ' . $inscription['nom_demandeur']]
];

require_once FDB_ROOT . '/includes/layout.php';
