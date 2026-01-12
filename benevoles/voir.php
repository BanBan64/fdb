<?php
/**
 * FDB - Fêtes de Bayonne - Fiche bénévole
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

$base_url = fdb_base_url();
$can_edit = fdb_has_permission('write');

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer le bénévole (doit appartenir a l'édition courante)
if (!isset($_GET['id'])) {
    header('Location: ' . $base_url . '/benevoles/');
    exit;
}

$benevole = db_fetch_one("
    SELECT b.*,
           d.nom AS département_nom,
           TIMESTAMPDIFF(YEAR, b.date_naissance, CURDATE()) AS age
    FROM fdb_benevoles b
    LEFT JOIN fdb_departements d ON b.departement_code = d.code
    WHERE b.id = ? AND b.edition_id = ?
", [(int)$_GET['id'], $edition_id]);

if (!$benevole) {
    fdb_set_flash('Bénévole non trouvé', 'error');
    header('Location: ' . $base_url . '/benevoles/');
    exit;
}

// Compétences du bénévole
$competences = db_fetch_all("
    SELECT c.*
    FROM fdb_competences c
    JOIN fdb_benevole_competences bc ON c.id = bc.competence_id
    WHERE bc.benevole_id = ?
    ORDER BY c.ordre_affichage
", [$benevole['id']]);

// Affectations du bénévole (pour l'édition courante)
$affectations = db_fetch_all("
    SELECT a.*, p.nom AS poste_nom, p.secteur,
           d.nom AS dps_nom, d.type AS dps_type, d.date AS dps_date,
           d.heure_debut, d.heure_fin, d.duree_forfaitaire_heures
    FROM fdb_affectations a
    JOIN fdb_postes p ON a.poste_id = p.id
    JOIN fdb_dps d ON p.dps_id = d.id
    WHERE a.benevole_id = ? AND d.edition_id = ?
    ORDER BY d.date, d.heure_debut
", [$benevole['id'], $edition_id]);

// Calculer les heures totales
$total_heures = 0;
foreach ($affectations as $aff) {
    $total_heures += $aff['duree_forfaitaire_heures'] ?? 0;
}

$page_title = $benevole['prenom'] . ' ' . $benevole['nom'];
$breadcrumb = [
    ['label' => 'Bénévoles', 'url' => $base_url . '/benevoles/'],
    ['label' => $benevole['prenom'] . ' ' . $benevole['nom']]
];

ob_start();
?>

<div class="row g-4">
    <!-- Informations principales -->
    <div class="col-lg-4">
        <div class="fdb-card">
            <div class="fdb-card-body text-center" style="padding: 32px;">
                <!-- Avatar -->
                <div style="width: 80px; height: 80px; border-radius: 50%; background: var(--fdb-blue);
                            display: flex; align-items: center; justify-content: center;
                            margin: 0 auto 16px; font-size: 32px; font-weight: 600; color: white;">
                    <?php echo strtoupper(substr($benevole['prenom'], 0, 1) . substr($benevole['nom'], 0, 1)); ?>
                </div>

                <h2 style="margin: 0; font-size: 20px; color: var(--fdb-white);">
                    <?php echo fdb_h($benevole['prenom'] . ' ' . $benevole['nom']); ?>
                </h2>

                <?php if ($benevole['departement_code']): ?>
                <div style="margin-top: 8px;">
                    <span class="fdb-badge fdb-badge-info">
                        <?php echo fdb_h($benevole['departement_code'] . ' - ' . $benevole['département_nom']); ?>
                    </span>
                </div>
                <?php endif; ?>

                <?php if (!$benevole['actif']): ?>
                <div style="margin-top: 8px;">
                    <span class="fdb-badge fdb-badge-warning">Inactif</span>
                </div>
                <?php endif; ?>

                <?php if ($can_edit): ?>
                <div style="margin-top: 20px;">
                    <a href="<?php echo $base_url; ?>/benevoles/modifier.php?id=<?php echo $benevole['id']; ?>"
                       class="fdb-btn fdb-btn-primary">
                        <i class="bi bi-pencil me-1"></i> Modifier
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Informations personnelles -->
        <div class="fdb-card mt-4">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-person me-2"></i>Informations
                </h3>
            </div>
            <div class="fdb-card-body">
                <dl style="margin: 0;">
                    <?php if ($benevole['date_naissance']): ?>
                    <dt style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 4px;">Date de naissance</dt>
                    <dd style="margin: 0 0 16px 0;">
                        <?php echo fdb_formatDateFr($benevole['date_naissance']); ?>
                        <?php if ($benevole['age']): ?>
                        <span class="text-muted">(<?php echo $benevole['age']; ?> ans)</span>
                        <?php if ($benevole['age'] < 18): ?>
                        <span class="fdb-badge fdb-badge-warning">Mineur</span>
                        <?php endif; ?>
                        <?php endif; ?>
                    </dd>
                    <?php endif; ?>

                    <dt style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 4px;">Sexe</dt>
                    <dd style="margin: 0 0 16px 0;">
                        <?php echo $benevole['sexe'] === 'F' ? 'Femme' : 'Homme'; ?>
                    </dd>

                    <?php if ($benevole['email']): ?>
                    <dt style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 4px;">Email</dt>
                    <dd style="margin: 0 0 16px 0;">
                        <a href="mailto:<?php echo fdb_h($benevole['email']); ?>">
                            <?php echo fdb_h($benevole['email']); ?>
                        </a>
                    </dd>
                    <?php endif; ?>

                    <?php if ($benevole['telephone']): ?>
                    <dt style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 4px;">Telephone</dt>
                    <dd style="margin: 0 0 16px 0;">
                        <a href="tel:<?php echo fdb_h($benevole['telephone']); ?>">
                            <?php echo fdb_h($benevole['telephone']); ?>
                        </a>
                    </dd>
                    <?php endif; ?>

                    <?php if ($benevole['volontaire_log'] || $benevole['volontaire_vac']): ?>
                    <dt style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 4px;">Volontariats</dt>
                    <dd style="margin: 0;">
                        <?php if ($benevole['volontaire_log']): ?>
                        <span class="fdb-badge fdb-badge-success">Logistique</span>
                        <?php endif; ?>
                        <?php if ($benevole['volontaire_vac']): ?>
                        <span class="fdb-badge fdb-badge-warning">Arene vaches</span>
                        <?php endif; ?>
                    </dd>
                    <?php endif; ?>
                </dl>

                <?php if ($benevole['notes']): ?>
                <hr style="border-color: var(--fdb-border); margin: 16px 0;">
                <div style="color: var(--fdb-text-muted); font-size: 13px; margin-bottom: 4px;">Notes</div>
                <p style="margin: 0; white-space: pre-line;"><?php echo fdb_h($benevole['notes']); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Colonne droite -->
    <div class="col-lg-8">
        <!-- Compétences -->
        <div class="fdb-card">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-award me-2"></i>Compétences
                </h3>
            </div>
            <div class="fdb-card-body">
                <?php if (empty($competences)): ?>
                <div class="fdb-empty-state" style="padding: 24px;">
                    <p style="color: var(--fdb-text-muted); margin: 0;">
                        Aucune compétence enregistree
                    </p>
                </div>
                <?php else: ?>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($competences as $c): ?>
                    <?php
                    $badge_class = 'fdb-badge-secondary';
                    if ($c['type'] === 'operationnel') $badge_class = 'fdb-badge-info';
                    elseif ($c['type'] === 'medical') $badge_class = 'fdb-badge-danger';
                    elseif ($c['type'] === 'permis') $badge_class = 'fdb-badge-success';
                    elseif ($c['type'] === 'specialite') $badge_class = 'fdb-badge-warning';
                    ?>
                    <span class="fdb-badge <?php echo $badge_class; ?>" style="padding: 8px 12px; font-size: 14px;">
                        <strong><?php echo fdb_h($c['code']); ?></strong>
                        <span style="opacity: 0.8;">- <?php echo fdb_h($c['libelle']); ?></span>
                    </span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Affectations -->
        <div class="fdb-card mt-4">
            <div class="fdb-card-header">
                <h3 class="fdb-card-title">
                    <i class="bi bi-calendar-check me-2"></i>Affectations
                    <span class="fdb-badge fdb-badge-secondary"><?php echo $current_edition['annee']; ?></span>
                </h3>
                <?php if ($total_heures > 0): ?>
                <span class="fdb-badge fdb-badge-info">
                    Total: <?php echo number_format($total_heures, 1, ',', ''); ?>h
                </span>
                <?php endif; ?>
            </div>
            <div class="fdb-card-body">
                <?php if (empty($affectations)): ?>
                <div class="fdb-empty-state" style="padding: 24px;">
                    <i class="bi bi-calendar-x" style="font-size: 32px; color: var(--fdb-text-muted);"></i>
                    <p style="margin: 12px 0 0 0; color: var(--fdb-text-muted);">
                        Aucune affectation pour cette édition
                    </p>
                </div>
                <?php else: ?>
                <table class="fdb-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>DPS</th>
                            <th>Poste</th>
                            <th>Horaires</th>
                            <th>Heures</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($affectations as $aff): ?>
                        <tr>
                            <td>
                                <?php echo fdb_formatDateFr($aff['dps_date']); ?>
                            </td>
                            <td>
                                <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $aff['id']; ?>">
                                    <?php echo fdb_h($aff['dps_nom']); ?>
                                </a>
                                <span class="fdb-badge fdb-badge-<?php echo $aff['dps_type'] === 'NUIT' ? 'info' : 'warning'; ?> ms-1">
                                    <?php echo $aff['dps_type']; ?>
                                </span>
                            </td>
                            <td>
                                <?php echo fdb_h($aff['poste_nom']); ?>
                                <?php if ($aff['secteur']): ?>
                                <small class="text-muted">(<?php echo fdb_h($aff['secteur']); ?>)</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo substr($aff['heure_debut'], 0, 5); ?> -
                                <?php echo substr($aff['heure_fin'], 0, 5); ?>
                            </td>
                            <td>
                                <?php if ($aff['duree_forfaitaire_heures']): ?>
                                <?php echo number_format($aff['duree_forfaitaire_heures'], 1, ',', ''); ?>h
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
require_once FDB_ROOT . '/includes/layout.php';
?>
