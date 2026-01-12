<?php
/**
 * FDB - Dashboard Pré-inscriptions Renfort
 * Liste et gestion des pré-inscriptions des organisations externes
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/includes/email_functions.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

// Variables du layout
$page_title = 'Pré-inscriptions Renfort';
$breadcrumb = [['label' => 'Renforts']];
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer les départements pour l'affichage
$departements = db_fetch_all("SELECT code, nom FROM fdb_departements WHERE actif = 1");
$dept_map = [];
foreach ($departements as $d) {
    $dept_map[$d['code']] = $d['nom'];
}

// Traitement des actions
$action_message = null;
$action_type = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    CsrfProtection::validateOrDie();
    $renfort_id = intval($_POST['renfort_id'] ?? 0);
    $action = $_POST['action'];

    if ($renfort_id > 0) {
        // Récupérer les infos de l'inscription pour l'email
        $inscription = db_fetch("
            SELECT r.*, d.nom as departement_nom
            FROM fdb_renforts r
            LEFT JOIN fdb_departements d ON d.code = r.departement
            WHERE r.id = ? AND r.edition_id = ?
        ", [$renfort_id, $edition_id]);

        if ($inscription) {
            if ($action === 'valider') {
                db_execute("UPDATE fdb_renforts SET statut = 'valide' WHERE id = ?", [$renfort_id]);

                // Créer les fiches bénévoles individuelles
                $nb_benevoles = creer_benevoles_depuis_renfort($renfort_id, $edition_id);

                // Envoyer l'email de validation
                $email_html = generer_email_decision($inscription, $current_edition, true, $dept_map);
                $result = fdb_envoyer_email(
                    $inscription['demandeur_email'],
                    "Confirmation de participation - Fêtes de Bayonne " . $current_edition['annee'],
                    $email_html
                );

                if ($result['success']) {
                    $action_message = "Pré-inscription validée. $nb_benevoles fiche(s) bénévole(s) créée(s). Email envoyé à " . $inscription['demandeur_email'];
                    $action_type = 'success';
                } else {
                    $action_message = "Pré-inscription validée ($nb_benevoles bénévoles créés) mais erreur d'envoi email : " . $result['error'];
                    $action_type = 'warning';
                }

            } elseif ($action === 'refuser') {
                $motif = trim($_POST['motif'] ?? '');
                db_execute("UPDATE fdb_renforts SET statut = 'refuse' WHERE id = ?", [$renfort_id]);

                // Envoyer l'email de refus
                $email_html = generer_email_decision($inscription, $current_edition, false, $dept_map, $motif);
                $result = fdb_envoyer_email(
                    $inscription['demandeur_email'],
                    "Réponse à votre demande - Fêtes de Bayonne " . $current_edition['annee'],
                    $email_html
                );

                if ($result['success']) {
                    $action_message = "Pré-inscription refusée. Email envoyé à " . $inscription['demandeur_email'];
                    $action_type = 'success';
                } else {
                    $action_message = "Pré-inscription refusée mais erreur d'envoi email : " . $result['error'];
                    $action_type = 'warning';
                }

            } elseif ($action === 'supprimer') {
                db_execute("DELETE FROM fdb_renforts WHERE id = ?", [$renfort_id]);
                $action_message = "Pré-inscription supprimée.";
                $action_type = 'success';
            }
        }
    }
}

/**
 * Crée les fiches bénévoles individuelles à partir d'un renfort validé
 */
function creer_benevoles_depuis_renfort($renfort_id, $edition_id) {
    // Récupérer les infos du renfort
    $renfort = db_fetch("SELECT * FROM fdb_renforts WHERE id = ?", [$renfort_id]);
    if (!$renfort) return 0;

    // Récupérer tous les IS de ce renfort
    $is_list = db_fetch_all("SELECT * FROM fdb_renforts_is WHERE renfort_id = ? ORDER BY ordre", [$renfort_id]);

    $count = 0;
    foreach ($is_list as $is) {
        // Vérifier si le bénévole n'existe pas déjà (via renfort_is_id)
        $existing = db_fetch("SELECT id FROM fdb_benevoles WHERE renfort_is_id = ?", [$is['id']]);
        if ($existing) continue;

        // Récupérer les disponibilités
        $dispos = db_fetch_all("SELECT jour, disponible FROM fdb_renforts_disponibilites WHERE renfort_is_id = ?", [$is['id']]);
        $dispo_map = [];
        foreach ($dispos as $d) {
            $dispo_map[$d['jour']] = $d['disponible'];
        }

        // Créer le bénévole
        db_execute("
            INSERT INTO fdb_participants (
                edition_id, renfort_id, renfort_is_id, departement,
                nom, prenom, volontaire_vac, est_chef_detachement,
                dispo_mercredi, dispo_jeudi, dispo_vendredi, dispo_samedi, dispo_dimanche
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $edition_id,
            $renfort_id,
            $is['id'],
            $renfort['departement'],
            $is['nom'],
            $is['prenom'],
            $is['volontaire_arene'] ? 1 : 0,
            $is['ordre'] === 1 ? 1 : 0,
            !empty($dispo_map['mercredi']) ? 1 : 0,
            !empty($dispo_map['jeudi']) ? 1 : 0,
            !empty($dispo_map['vendredi']) ? 1 : 0,
            !empty($dispo_map['samedi']) ? 1 : 0,
            !empty($dispo_map['dimanche']) ? 1 : 0
        ]);

        $count++;
    }

    return $count;
}

/**
 * Génère l'email de décision (validation ou refus)
 */
function generer_email_decision($inscription, $edition, $accepte, $dept_map, $motif = '') {
    $dept_nom = $dept_map[$inscription['departement']] ?? $inscription['departement'];

    if ($accepte) {
        $titre = "Votre participation est confirmée !";
        $couleur = "#28a745";
        $icone = "✓";
        $message = "Nous avons le plaisir de vous informer que votre demande de participation en renfort
                    aux Fêtes de Bayonne " . $edition['annee'] . " a été <strong>acceptée</strong>.";
        $details = "
            <p>Nous vous contacterons prochainement pour vous communiquer les informations pratiques
            (lieu de rendez-vous, horaires, consignes, etc.).</p>
            <p>Merci pour votre engagement et votre soutien !</p>
        ";
    } else {
        $titre = "Réponse à votre demande";
        $couleur = "#dc3545";
        $icone = "✗";
        $message = "Nous avons le regret de vous informer que votre demande de participation en renfort
                    aux Fêtes de Bayonne " . $edition['annee'] . " n'a pas pu être retenue.";
        $details = "";
        if ($motif) {
            $details .= "<p><strong>Motif :</strong> " . nl2br(htmlspecialchars($motif)) . "</p>";
        }
        $details .= "<p>Nous vous remercions pour votre intérêt et espérons pouvoir compter sur vous lors d'un prochain événement.</p>";
    }

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; }
            .header { background: ' . $couleur . '; color: white; padding: 30px; text-align: center; }
            .header h1 { margin: 0; font-size: 24px; }
            .header .icon { font-size: 48px; margin-bottom: 10px; }
            .content { padding: 30px; }
            .info-box { background: #f5f5f5; padding: 15px; border-radius: 8px; margin: 20px 0; }
            .footer { background: #f0f0f0; padding: 15px; text-align: center; font-size: 12px; color: #666; }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="icon">' . $icone . '</div>
            <h1>' . $titre . '</h1>
        </div>
        <div class="content">
            <p>Bonjour <strong>' . htmlspecialchars($inscription['demandeur_prenom']) . '</strong>,</p>
            <p>' . $message . '</p>

            <div class="info-box">
                <p><strong>Département :</strong> ' . htmlspecialchars($dept_nom) . ' (' . htmlspecialchars($inscription['departement']) . ')</p>
                <p><strong>Équipe :</strong> ' . $inscription['nombre_is'] . ' intervenant(s) secouriste(s)</p>
            </div>

            ' . $details . '

            <p>Cordialement,<br><strong>L\'équipe Fêtes de Bayonne - PC64</strong></p>
        </div>
        <div class="footer">
            Protection Civile des Pyrénées-Atlantiques<br>
            Cet email a été envoyé automatiquement, merci de ne pas y répondre.
        </div>
    </body>
    </html>';

    return $html;
}

// Récupérer les statistiques
$stats = db_fetch("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN statut = 'nouveau' THEN 1 ELSE 0 END) as nouveaux,
        SUM(CASE WHEN statut = 'valide' THEN 1 ELSE 0 END) as valides,
        SUM(CASE WHEN statut = 'refuse' THEN 1 ELSE 0 END) as refuses,
        SUM(CASE WHEN statut = 'valide' THEN nombre_is ELSE 0 END) as total_is_valides,
        SUM(CASE WHEN statut = 'valide' THEN nb_vps ELSE 0 END) as total_vps,
        SUM(CASE WHEN statut = 'valide' THEN nb_vtp ELSE 0 END) as total_vtp
    FROM fdb_renforts
    WHERE edition_id = ?
", [$edition_id]);

// Récupérer les inscriptions avec les départements
$inscriptions = db_fetch_all("
    SELECT r.*, d.nom as departement_nom,
           (SELECT COUNT(*) FROM fdb_renforts_is WHERE renfort_id = r.id) as nb_is_enregistres
    FROM fdb_renforts r
    LEFT JOIN fdb_departements d ON d.code = r.departement
    WHERE r.edition_id = ?
    ORDER BY
        CASE r.statut WHEN 'nouveau' THEN 0 WHEN 'valide' THEN 1 ELSE 2 END,
        r.created_at DESC
", [$edition_id]);

// Contenu de la page
ob_start();
?>

<?php if ($action_message): ?>
    <div class="fdb-alert fdb-alert-<?= $action_type ?>">
        <?= htmlspecialchars($action_message) ?>
        <button type="button" class="fdb-alert-close" onclick="this.parentElement.remove()">
            <i class="bi bi-x"></i>
        </button>
    </div>
<?php endif; ?>

<!-- Statistiques -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 32px; font-weight: 700; color: var(--fdb-primary-light);"><?= $stats['total'] ?? 0 ?></div>
            <div style="font-size: 12px; color: var(--fdb-text-muted);">Pré-inscriptions</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 32px; font-weight: 700; color: var(--fdb-warning);"><?= $stats['nouveaux'] ?? 0 ?></div>
            <div style="font-size: 12px; color: var(--fdb-text-muted);">En attente</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 32px; font-weight: 700; color: var(--fdb-success);"><?= $stats['valides'] ?? 0 ?></div>
            <div style="font-size: 12px; color: var(--fdb-text-muted);">Validées</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 32px; font-weight: 700; color: var(--fdb-danger);"><?= $stats['refuses'] ?? 0 ?></div>
            <div style="font-size: 12px; color: var(--fdb-text-muted);">Refusées</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 32px; font-weight: 700; color: #17a2b8;"><?= $stats['total_is_valides'] ?? 0 ?></div>
            <div style="font-size: 12px; color: var(--fdb-text-muted);">IS confirmés</div>
        </div>
    </div>
    <div class="fdb-card">
        <div class="fdb-card-body" style="text-align: center; padding: 20px;">
            <div style="font-size: 32px; font-weight: 700; color: #6f42c1;"><?= ($stats['total_vps'] ?? 0) + ($stats['total_vtp'] ?? 0) ?></div>
            <div style="font-size: 12px; color: var(--fdb-text-muted);">Véhicules</div>
        </div>
    </div>
</div>

<!-- Actions -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
    <div>
        <span class="fdb-badge fdb-badge-info">
            <i class="bi bi-link-45deg"></i>
            Formulaire : <a href="<?= fdb_base_url() ?>/renforts/formulaire.php" target="_blank" style="color: inherit;">/renforts/formulaire.php</a>
        </span>
    </div>
    <div class="d-flex gap-2">
        <a href="voir.php" class="fdb-btn fdb-btn-outline">
            <i class="bi bi-table"></i> Grille
        </a>
    </div>
</div>

<!-- Liste des inscriptions -->
<div class="fdb-card">
    <div class="fdb-card-header">
        <h2 class="fdb-card-title">
            <i class="bi bi-list-ul"></i>
            Pré-inscriptions (<?= count($inscriptions) ?>)
        </h2>
    </div>
    <div class="fdb-card-body" style="padding: 0;">
        <?php if (empty($inscriptions)): ?>
            <div class="fdb-empty-state">
                <i class="bi bi-inbox"></i>
                <p>Aucune pré-inscription pour le moment.</p>
                <p style="font-size: 13px;">Partagez le lien du formulaire aux organisations partenaires.</p>
            </div>
        <?php else: ?>
            <div class="renfort-list">
                <?php foreach ($inscriptions as $i): ?>
                    <?php
                    $statut_class = ['nouveau' => 'warning', 'valide' => 'success', 'refuse' => 'danger'];
                    $statut_label = ['nouveau' => 'En attente', 'valide' => 'Validé', 'refuse' => 'Refusé'];
                    $vehicules = [];
                    if ($i['nb_vps'] > 0) $vehicules[] = $i['nb_vps'] . ' VPS';
                    if ($i['nb_vtp'] > 0) $vehicules[] = $i['nb_vtp'] . ' VTP';
                    if ($i['nb_autre_vehicule'] > 0) $vehicules[] = $i['nb_autre_vehicule'] . ' Autre';
                    ?>
                    <div class="renfort-card <?= $i['statut'] ?>">
                        <div class="renfort-header">
                            <div class="renfort-dept">
                                <span class="dept-code"><?= fdb_h($i['departement']) ?></span>
                                <span class="dept-name"><?= fdb_h($i['departement_nom']) ?></span>
                            </div>
                            <span class="fdb-badge fdb-badge-<?= $statut_class[$i['statut']] ?>">
                                <?= $statut_label[$i['statut']] ?>
                            </span>
                        </div>
                        <div class="renfort-body">
                            <div class="renfort-info">
                                <div class="info-item">
                                    <i class="bi bi-person"></i>
                                    <div>
                                        <strong><?= fdb_h($i['demandeur_prenom'] . ' ' . $i['demandeur_nom']) ?></strong>
                                        <a href="mailto:<?= fdb_h($i['demandeur_email']) ?>"><?= fdb_h($i['demandeur_email']) ?></a>
                                    </div>
                                </div>
                                <div class="info-row">
                                    <div class="info-chip">
                                        <i class="bi bi-people-fill"></i> <?= $i['nombre_is'] ?> IS
                                    </div>
                                    <?php if ($vehicules): ?>
                                    <div class="info-chip">
                                        <i class="bi bi-truck"></i> <?= implode(', ', $vehicules) ?>
                                    </div>
                                    <?php endif; ?>
                                    <div class="info-chip muted">
                                        <i class="bi bi-calendar3"></i> <?= date('d/m/Y H:i', strtotime($i['created_at'])) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="renfort-actions">
                                <a href="detail.php?id=<?= $i['id'] ?>" class="action-btn" title="Voir le détail">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ($i['statut'] === 'nouveau'): ?>
                                    <form method="post" style="display: contents;">
                                        <?= CsrfProtection::getTokenField() ?>
                                        <input type="hidden" name="renfort_id" value="<?= $i['id'] ?>">
                                        <input type="hidden" name="action" value="valider">
                                        <button type="submit" class="action-btn success" title="Valider"
                                                onclick="return confirm('Valider cette pré-inscription ?\nUn email de confirmation sera envoyé.');">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                    </form>
                                    <button type="button" class="action-btn danger" title="Refuser"
                                            onclick="openRefusModal(<?= $i['id'] ?>, '<?= fdb_h($i['departement_nom']) ?>')">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                <?php endif; ?>
                                <form method="post" style="display: contents;" onsubmit="return confirm('Supprimer définitivement ?');">
                                    <?= CsrfProtection::getTokenField() ?>
                                    <input type="hidden" name="renfort_id" value="<?= $i['id'] ?>">
                                    <input type="hidden" name="action" value="supprimer">
                                    <button type="submit" class="action-btn muted" title="Supprimer">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <style>
                .renfort-list {
                    display: flex;
                    flex-direction: column;
                    gap: 12px;
                    padding: 16px;
                }
                .renfort-card {
                    background: var(--fdb-bg);
                    border-radius: 10px;
                    border: 1px solid var(--fdb-border);
                    overflow: hidden;
                    transition: all 0.2s;
                }
                .renfort-card:hover {
                    border-color: var(--fdb-primary-light);
                }
                .renfort-card.nouveau {
                    border-left: 4px solid var(--fdb-warning);
                }
                .renfort-card.valide {
                    border-left: 4px solid var(--fdb-success);
                    opacity: 0.8;
                }
                .renfort-card.refuse {
                    border-left: 4px solid var(--fdb-danger);
                    opacity: 0.6;
                }
                .renfort-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    padding: 12px 16px;
                    background: rgba(0,0,0,0.2);
                    border-bottom: 1px solid var(--fdb-border);
                }
                .renfort-dept {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                }
                .dept-code {
                    font-size: 24px;
                    font-weight: 800;
                    color: var(--fdb-primary-light);
                    min-width: 50px;
                }
                .dept-name {
                    font-size: 14px;
                    color: var(--fdb-text-muted);
                }
                .renfort-body {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    padding: 16px;
                    gap: 16px;
                }
                .renfort-info {
                    flex: 1;
                }
                .info-item {
                    display: flex;
                    align-items: flex-start;
                    gap: 10px;
                    margin-bottom: 10px;
                }
                .info-item i {
                    color: var(--fdb-text-muted);
                    margin-top: 2px;
                }
                .info-item strong {
                    display: block;
                    margin-bottom: 2px;
                }
                .info-item a {
                    font-size: 13px;
                    color: var(--fdb-primary-light);
                    text-decoration: none;
                }
                .info-item a:hover {
                    text-decoration: underline;
                }
                .info-row {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 8px;
                }
                .info-chip {
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                    padding: 4px 10px;
                    background: rgba(0,102,204,0.15);
                    color: var(--fdb-primary-light);
                    border-radius: 20px;
                    font-size: 12px;
                    font-weight: 500;
                }
                .info-chip.muted {
                    background: rgba(255,255,255,0.05);
                    color: var(--fdb-text-muted);
                }
                .renfort-actions {
                    display: flex;
                    gap: 8px;
                }
                .action-btn {
                    width: 40px;
                    height: 40px;
                    border-radius: 10px;
                    border: 1px solid var(--fdb-border);
                    background: var(--fdb-card-bg);
                    color: var(--fdb-text);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    cursor: pointer;
                    transition: all 0.2s;
                    text-decoration: none;
                    font-size: 16px;
                }
                .action-btn:hover {
                    background: var(--fdb-hover);
                    border-color: var(--fdb-text-muted);
                }
                .action-btn.success {
                    border-color: var(--fdb-success);
                    color: var(--fdb-success);
                }
                .action-btn.success:hover {
                    background: var(--fdb-success);
                    color: white;
                }
                .action-btn.danger {
                    border-color: var(--fdb-danger);
                    color: var(--fdb-danger);
                }
                .action-btn.danger:hover {
                    background: var(--fdb-danger);
                    color: white;
                }
                .action-btn.muted {
                    opacity: 0.5;
                }
                .action-btn.muted:hover {
                    opacity: 1;
                    color: var(--fdb-danger);
                }
            </style>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de refus -->
<div id="refusModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: var(--fdb-card-bg); border-radius: 12px; width: 90%; max-width: 500px; overflow: hidden;">
        <div style="background: var(--fdb-danger); color: white; padding: 16px 20px; font-weight: 600;">
            <i class="bi bi-x-circle"></i> Refuser la pré-inscription
        </div>
        <form method="post" id="refusForm">
            <?= CsrfProtection::getTokenField() ?>
            <input type="hidden" name="renfort_id" id="refus_renfort_id">
            <input type="hidden" name="action" value="refuser">
            <div style="padding: 20px;">
                <p style="margin-bottom: 16px;">
                    Vous allez refuser la pré-inscription de <strong id="refus_dept_nom"></strong>.
                </p>
                <div style="margin-bottom: 16px;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 500;">
                        Motif du refus (optionnel) :
                    </label>
                    <textarea name="motif" rows="3" class="form-control"
                              placeholder="Ex: Effectifs déjà complets, dates non compatibles..."
                              style="width: 100%; padding: 10px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-bg); color: var(--fdb-text);"></textarea>
                </div>
                <p style="font-size: 13px; color: var(--fdb-text-muted);">
                    <i class="bi bi-envelope"></i> Un email sera automatiquement envoyé au demandeur.
                </p>
            </div>
            <div style="padding: 16px 20px; background: var(--fdb-bg); display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" class="fdb-btn fdb-btn-outline" onclick="closeRefusModal()">
                    Annuler
                </button>
                <button type="submit" class="fdb-btn fdb-btn-danger">
                    <i class="bi bi-x-lg"></i> Confirmer le refus
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openRefusModal(id, deptNom) {
    document.getElementById('refus_renfort_id').value = id;
    document.getElementById('refus_dept_nom').textContent = deptNom;
    document.getElementById('refusModal').style.display = 'flex';
}

function closeRefusModal() {
    document.getElementById('refusModal').style.display = 'none';
}

// Fermer la modal si on clique en dehors
document.getElementById('refusModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeRefusModal();
    }
});
</script>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
