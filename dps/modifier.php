<?php
/**
 * FDB - Fêtes de Bayonne - Modifier un DPS
 */

define('FDB_ROOT', dirname(__DIR__));

require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';
require_once dirname(__DIR__, 2) . '/shared/includes/CsrfProtection.php';

fdb_require_login();

if (!fdb_has_permission('write')) {
    fdb_set_flash('Accès refusé', 'error');
    header('Location: ' . fdb_base_url() . '/dps/');
    exit;
}

$base_url = fdb_base_url();
$errors = [];

// Édition courante obligatoire
$current_edition = fdb_require_edition();
$edition_id = $current_edition['id'];

// Récupérer le DPS (doit appartenir a l'édition courante)
if (!isset($_GET['id'])) {
    header('Location: ' . $base_url . '/dps/');
    exit;
}

$dps = db_fetch_one("
    SELECT d.*, e.annee, e.date_debut, e.date_fin
    FROM fdb_dps d
    JOIN fdb_editions e ON d.edition_id = e.id
    WHERE d.id = ? AND d.edition_id = ?
", [(int)$_GET['id'], $edition_id]);

if (!$dps) {
    fdb_set_flash('DPS non trouve', 'error');
    header('Location: ' . $base_url . '/dps/');
    exit;
}

// Normaliser les noms de colonnes (la table peut avoir 'date' ou 'date_dps')
if (!isset($dps['date']) && isset($dps['date_dps'])) {
    $dps['date'] = $dps['date_dps'];
}
// Valeurs par défaut pour les colonnes qui pourraient ne pas exister
if (!array_key_exists('mineurs_autorises', $dps)) {
    $dps['mineurs_autorises'] = 1;
}
if (!array_key_exists('actif', $dps)) {
    $dps['actif'] = 1;
}
if (!array_key_exists('heure_rassemblement', $dps)) {
    $dps['heure_rassemblement'] = '';
}
if (!array_key_exists('adresse', $dps)) {
    $dps['adresse'] = '';
}
if (!array_key_exists('latitude', $dps)) {
    $dps['latitude'] = '';
}
if (!array_key_exists('longitude', $dps)) {
    $dps['longitude'] = '';
}
if (!array_key_exists('duree_forfaitaire_heures', $dps)) {
    $dps['duree_forfaitaire_heures'] = '';
}

// Catégories DPS
$categories = db_fetch_all("SELECT id, nom, couleur, icone FROM fdb_dps_categories ORDER BY ordre_affichage, nom");

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CsrfProtection::validateOrDie();
    $dps['nom'] = trim($_POST['nom'] ?? '');
    $dps['type'] = $_POST['type'] ?? 'NUIT';
    $dps['categorie_id'] = !empty($_POST['categorie_id']) ? (int)$_POST['categorie_id'] : null;
    $dps['date'] = $_POST['date'] ?? '';
    $dps['heure_rassemblement'] = $_POST['heure_rassemblement'] ?: null;
    $dps['heure_debut'] = $_POST['heure_debut'] ?? '';
    $dps['heure_fin'] = $_POST['heure_fin'] ?? '';
    $dps['lieu'] = trim($_POST['lieu'] ?? '');
    $dps['adresse'] = trim($_POST['adresse'] ?? '');
    $dps['latitude'] = !empty($_POST['latitude']) ? floatval($_POST['latitude']) : null;
    $dps['longitude'] = !empty($_POST['longitude']) ? floatval($_POST['longitude']) : null;
    $dps['description'] = trim($_POST['description'] ?? '');
    $dps['duree_forfaitaire_heures'] = floatval(str_replace(',', '.', $_POST['duree_forfaitaire_heures'] ?? 0));
    $dps['mineurs_autorises'] = isset($_POST['mineurs_autorises']) ? 1 : 0;
    $dps['actif'] = isset($_POST['actif']) ? 1 : 0;

    // Validations
    if (empty($dps['nom'])) {
        $errors[] = 'Le nom du DPS est obligatoire';
    }
    if (empty($dps['date'])) {
        $errors[] = 'La date est obligatoire';
    }
    if (empty($dps['heure_debut']) || empty($dps['heure_fin'])) {
        $errors[] = 'Les horaires sont obligatoires';
    }

    if (empty($errors)) {
        // Détecter les colonnes disponibles dans la table
        $tableColumns = [];
        try {
            $cols = db_fetch_all("SHOW COLUMNS FROM fdb_dps");
            foreach ($cols as $col) {
                $tableColumns[] = $col['Field'];
            }
        } catch (Exception $e) {
            $errors[] = 'Erreur diagnostic table: ' . $e->getMessage();
        }

        // Construire la requête UPDATE dynamiquement
        $updates = [];
        $params = [];

        $addUpdate = function($colName, $value) use (&$updates, &$params, $tableColumns) {
            if (in_array($colName, $tableColumns)) {
                $updates[] = "$colName = ?";
                $params[] = $value;
            }
        };

        // Colonnes à mettre à jour
        $addUpdate('nom', $dps['nom']);
        $addUpdate('type', $dps['type']);
        $addUpdate('categorie_id', $dps['categorie_id']);

        // Colonne date (peut être 'date' ou 'date_dps')
        if (in_array('date', $tableColumns)) {
            $updates[] = "date = ?";
            $params[] = $dps['date'];
        } elseif (in_array('date_dps', $tableColumns)) {
            $updates[] = "date_dps = ?";
            $params[] = $dps['date'];
        }

        $addUpdate('heure_rassemblement', $dps['heure_rassemblement']);
        $addUpdate('heure_debut', $dps['heure_debut']);
        $addUpdate('heure_fin', $dps['heure_fin']);
        $addUpdate('lieu', $dps['lieu'] ?: null);
        $addUpdate('adresse', $dps['adresse'] ?: null);
        $addUpdate('latitude', $dps['latitude']);
        $addUpdate('longitude', $dps['longitude']);
        $addUpdate('description', $dps['description'] ?: null);
        $addUpdate('duree_forfaitaire_heures', $dps['duree_forfaitaire_heures'] ?: null);
        $addUpdate('mineurs_autorises', $dps['mineurs_autorises']);
        $addUpdate('actif', $dps['actif']);

        // Ajouter l'ID pour la clause WHERE
        $params[] = $dps['id'];

        $sql = "UPDATE fdb_dps SET " . implode(', ', $updates) . " WHERE id = ?";
        db_execute($sql, $params);

        fdb_set_flash('DPS modifié avec succès', 'success');
        header('Location: ' . $base_url . '/dps/voir.php?id=' . $dps['id']);
        exit;
    }
}

$page_title = 'Modifier ' . $dps['nom'];
$breadcrumb = [
    ['label' => 'DPS', 'url' => $base_url . '/dps/'],
    ['label' => $dps['nom'], 'url' => $base_url . '/dps/voir.php?id=' . $dps['id']],
    ['label' => 'Modifier']
];

ob_start();
?>
<!-- Leaflet CSS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
<style>.form-grid { display: grid; gap: 16px; }.form-grid-2 { grid-template-columns: 1fr 1fr; }.form-grid-3 { grid-template-columns: 1fr 1fr 1fr; }.form-group { display: flex; flex-direction: column; gap: 6px; }.form-group label { font-size: 13px; font-weight: 500; color: var(--fdb-text-muted); }.form-group input, .form-group select, .form-group textarea {    padding: 10px 12px;    border: 1px solid var(--fdb-border);    border-radius: 6px;    background: var(--fdb-dark-bg);    color: var(--fdb-text);    font-size: 14px;}.form-group input:focus, .form-group select:focus, .form-group textarea:focus {    outline: none;    border-color: var(--fdb-primary);    box-shadow: 0 0 0 2px rgba(251, 191, 36, 0.2);}.form-divider { border: none; border-top: 1px solid var(--fdb-border); margin: 8px 0; }.form-check-inline { display: flex; align-items: center; gap: 8px; }.form-check-inline input[type="checkbox"] { width: 18px; height: 18px; accent-color: var(--fdb-primary); }.form-check-inline label { font-size: 14px; cursor: pointer; }@media (max-width: 768px) {    .form-grid-2, .form-grid-3 { grid-template-columns: 1fr; }}
/* Map Modal */
.map-modal { position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: none; align-items: center; justify-content: center; }
.map-modal.active { display: flex; }
.map-modal-backdrop { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.8); }
.map-modal-content { position: relative; width: 90%; max-width: 900px; height: 80vh; background: var(--fdb-card-bg); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
.map-modal-header { padding: 16px 20px; border-bottom: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center; }
.map-modal-header h3 { margin: 0; font-size: 18px; }
.map-modal-body { flex: 1; position: relative; }
#map-picker { width: 100%; height: 100%; }
.map-modal-footer { padding: 12px 20px; border-top: 1px solid var(--fdb-border); display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.map-coords { font-family: monospace; font-size: 13px; color: var(--fdb-text-muted); }
.map-search { display: flex; gap: 8px; flex: 1; max-width: 400px; }
.map-search input { flex: 1; padding: 8px 12px; border: 1px solid var(--fdb-border); border-radius: 6px; background: var(--fdb-dark-bg); color: var(--fdb-text); font-size: 13px; }
</style>

<?php if (!empty($errors)): ?>
<div class="fdb-alert fdb-alert-error mb-4">
    <i class="bi bi-exclamation-triangle me-2"></i>
    <ul style="margin: 0; padding-left: 20px;">
        <?php foreach ($errors as $error): ?>
        <li><?php echo fdb_h($error); ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" id="dps-form" style="max-width: 700px;">
    <?= CsrfProtection::getTokenField() ?>
    <div class="fdb-card">
        <div class="fdb-card-header">
            <h3 class="fdb-card-title">
                <i class="bi bi-clipboard-pulse" style="margin-right: 8px;"></i>Informations DPS
            </h3>
            <span class="fdb-badge fdb-badge-info"><?php echo $dps['annee']; ?></span>
        </div>
        <div class="fdb-card-body">
            <div class="form-group" style="margin-bottom: 16px;">
                <label>Nom du DPS *</label>
                <input type="text" name="nom"
                       value="<?php echo fdb_h($dps['nom']); ?>" required
                       placeholder="Ex: Nuit Mercredi, Course de vaches Matin...">
            </div>

            <div class="form-grid form-grid-2" style="margin-bottom: 16px;">
                <div class="form-group">
                    <label>Période *</label>
                    <select name="type">
                        <option value="NUIT" <?php echo $dps['type'] === 'NUIT' ? 'selected' : ''; ?>>Nuit</option>
                        <option value="JOUR" <?php echo $dps['type'] === 'JOUR' ? 'selected' : ''; ?>>Jour</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Catégorie</label>
                    <select name="categorie_id">
                        <option value="">-- Aucune --</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>"
                                <?php echo $dps['categorie_id'] == $cat['id'] ? 'selected' : ''; ?>
                                style="color: <?php echo fdb_h($cat['couleur']); ?>;">
                            <?php echo fdb_h($cat['nom']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-grid form-grid-2" style="margin-bottom: 16px;">
                <div class="form-group">
                    <label>Date *</label>
                    <input type="date" name="date"
                           value="<?php echo fdb_h($dps['date']); ?>" required
                           min="<?php echo $dps['date_debut']; ?>"
                           max="<?php echo $dps['date_fin']; ?>">
                </div>
                <div class="form-group">
                    <label>Lieu</label>
                    <input type="text" name="lieu"
                           value="<?php echo fdb_h($dps['lieu']); ?>"
                           placeholder="Ex: Bayonne, Arènes...">
                </div>
            </div>

            <!-- Localisation précise -->
            <div class="form-group" style="margin-bottom: 16px;">
                <label>Adresse précise</label>
                <input type="text" name="adresse"
                       value="<?php echo fdb_h($dps['adresse'] ?? ''); ?>"
                       placeholder="Ex: Place de la Liberté, 64100 Bayonne">
            </div>

            <div style="margin-bottom: 16px;">
                <label style="font-size: 13px; font-weight: 500; color: var(--fdb-text-muted); display: block; margin-bottom: 8px;">
                    Coordonnées GPS
                </label>
                <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-primary" onclick="openMapPicker()" style="padding: 6px 12px; font-size: 12px; margin-bottom: 10px;">
                    <i class="bi bi-map"></i> Choisir sur la carte
                </button>
                <div class="form-grid form-grid-2">
                    <div class="form-group">
                        <input type="number" name="latitude" id="latitude"
                               value="<?php echo fdb_h($dps['latitude'] ?? ''); ?>"
                               placeholder="Latitude"
                               step="0.00000001" min="-90" max="90" readonly style="cursor: pointer;" onclick="openMapPicker()">
                    </div>
                    <div class="form-group">
                        <input type="number" name="longitude" id="longitude"
                               value="<?php echo fdb_h($dps['longitude'] ?? ''); ?>"
                               placeholder="Longitude"
                               step="0.00000001" min="-180" max="180" readonly style="cursor: pointer;" onclick="openMapPicker()">
                    </div>
                </div>
            </div>

            <hr class="form-divider">

            <div class="form-grid form-grid-3" style="margin-bottom: 16px;">
                <div class="form-group">
                    <label>Rassemblement</label>
                    <input type="time" name="heure_rassemblement"
                           value="<?php echo $dps['heure_rassemblement'] ? substr($dps['heure_rassemblement'], 0, 5) : ''; ?>">
                </div>
                <div class="form-group">
                    <label>Début *</label>
                    <input type="time" name="heure_debut"
                           value="<?php echo substr($dps['heure_debut'], 0, 5); ?>" required>
                </div>
                <div class="form-group">
                    <label>Fin *</label>
                    <input type="time" name="heure_fin"
                           value="<?php echo substr($dps['heure_fin'], 0, 5); ?>" required>
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label>Durée forfaitaire (heures)</label>
                <input type="number" name="duree_forfaitaire_heures" style="max-width: 150px;"
                       value="<?php echo $dps['duree_forfaitaire_heures']; ?>" step="0.5" min="0">
                <small style="color: var(--fdb-text-muted); font-size: 12px;">Heures comptabilisées pour le calcul des remboursements</small>
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label>Description</label>
                <textarea name="description" rows="2"><?php echo fdb_h($dps['description']); ?></textarea>
            </div>

            <hr class="form-divider">

            <div class="form-check-inline">
                <input type="checkbox" name="mineurs_autorises" id="mineurs_autorises"
                       <?php echo $dps['mineurs_autorises'] ? 'checked' : ''; ?>>
                <label for="mineurs_autorises">
                    Mineurs autorisés sur ce DPS
                </label>
            </div>
            <div class="form-check-inline" style="margin-bottom: 20px;">
                <input type="checkbox" name="actif" id="actif"
                       <?php echo $dps['actif'] ? 'checked' : ''; ?>>
                <label for="actif">
                    DPS actif
                </label>
            </div>

            <hr class="form-divider" style="margin: 16px 0;">

            <!-- Organisation -->
            <?php
            // Compter les rôles dans l'organisation
            $org_stats = ['total' => 0];
            try {
                $org_items = db_fetch_all("SELECT type, role_type FROM fdb_dps_organisation WHERE dps_id = ?", [$dps['id']]);
                foreach ($org_items as $item) {
                    if ($item['type'] === 'role') {
                        $org_stats['total']++;
                    }
                }
            } catch (Exception $e) {
                // Table n'existe peut-être pas encore
            }
            ?>
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; padding: 12px; background: var(--fdb-dark-bg); border-radius: 8px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <i class="bi bi-diagram-3" style="font-size: 20px; color: var(--fdb-primary);"></i>
                    <div>
                        <div style="font-weight: 500;">Organisation</div>
                        <div style="font-size: 12px; color: var(--fdb-text-muted);">
                            <?php echo $org_stats['total']; ?> rôle(s) configuré(s)
                        </div>
                    </div>
                </div>
                <a href="<?php echo $base_url; ?>/dps/organisation.php?id=<?php echo $dps['id']; ?>" class="fdb-btn fdb-btn-sm fdb-btn-primary">
                    <i class="bi bi-pencil" style="margin-right: 4px;"></i> Configurer
                </a>
            </div>

            <hr class="form-divider" style="margin: 16px 0;">

            <!-- Boutons -->
            <div style="display: flex; gap: 12px;">
                <button type="submit" class="fdb-btn fdb-btn-primary">
                    <i class="bi bi-check-lg" style="margin-right: 6px;"></i> Enregistrer les modifications
                </button>
                <a href="<?php echo $base_url; ?>/dps/voir.php?id=<?php echo $dps['id']; ?>" class="fdb-btn fdb-btn-outline">
                    <i class="bi bi-x-lg" style="margin-right: 6px;"></i> Annuler
                </a>
            </div>
        </div>
    </div>
</form>

<!-- Modal carte -->
<div id="map-modal" class="map-modal">
    <div class="map-modal-backdrop" onclick="closeMapPicker()"></div>
    <div class="map-modal-content">
        <div class="map-modal-header">
            <h3><i class="bi bi-geo-alt" style="margin-right: 8px;"></i>Choisir l'emplacement</h3>
            <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline" onclick="closeMapPicker()">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="map-modal-body">
            <div id="map-picker"></div>
        </div>
        <div class="map-modal-footer">
            <div class="map-search">
                <input type="text" id="map-search-input" placeholder="Rechercher une adresse...">
                <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-outline" onclick="searchAddress()">
                    <i class="bi bi-search"></i>
                </button>
            </div>
            <span class="map-coords" id="map-coords">Cliquez sur la carte</span>
            <button type="button" class="fdb-btn fdb-btn-sm fdb-btn-primary" onclick="confirmMapLocation()">
                <i class="bi bi-check-lg"></i> Valider
            </button>
        </div>
    </div>
</div>

<?php
$page_scripts = <<<JS
<script>
// Geolocation
function getGeolocation() {
    if (!navigator.geolocation) {
        alert('La géolocalisation n\'est pas supportée par votre navigateur');
        return;
    }

    const btn = event.target.closest('button');
    const originalHtml = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Localisation...';
    btn.disabled = true;

    navigator.geolocation.getCurrentPosition(
        function(position) {
            document.getElementById('latitude').value = position.coords.latitude.toFixed(8);
            document.getElementById('longitude').value = position.coords.longitude.toFixed(8);
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        },
        function(error) {
            let msg = 'Erreur de géolocalisation';
            switch(error.code) {
                case error.PERMISSION_DENIED:
                    msg = 'Autorisation de géolocalisation refusée';
                    break;
                case error.POSITION_UNAVAILABLE:
                    msg = 'Position non disponible';
                    break;
                case error.TIMEOUT:
                    msg = 'Délai de géolocalisation dépassé';
                    break;
            }
            alert(msg);
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        },
        { enableHighAccuracy: true, timeout: 10000 }
    );
}

// Map Picker
let mapPicker = null;
let mapMarker = null;
let selectedLat = null;
let selectedLng = null;

function openMapPicker() {
    const modal = document.getElementById('map-modal');
    modal.classList.add('active');

    setTimeout(() => {
        if (!mapPicker) {
            const defaultLat = parseFloat(document.getElementById('latitude').value) || 43.4929;
            const defaultLng = parseFloat(document.getElementById('longitude').value) || -1.4748;

            mapPicker = L.map('map-picker').setView([defaultLat, defaultLng], 14);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap'
            }).addTo(mapPicker);

            if (document.getElementById('latitude').value && document.getElementById('longitude').value) {
                selectedLat = defaultLat;
                selectedLng = defaultLng;
                mapMarker = L.marker([defaultLat, defaultLng]).addTo(mapPicker);
                updateCoordsDisplay();
            }

            mapPicker.on('click', function(e) {
                selectedLat = e.latlng.lat;
                selectedLng = e.latlng.lng;

                if (mapMarker) {
                    mapMarker.setLatLng(e.latlng);
                } else {
                    mapMarker = L.marker(e.latlng).addTo(mapPicker);
                }

                updateCoordsDisplay();
            });
        } else {
            mapPicker.invalidateSize();
        }
    }, 100);

    document.getElementById('map-search-input').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            searchAddress();
        }
    });
}

function closeMapPicker() {
    document.getElementById('map-modal').classList.remove('active');
}

function updateCoordsDisplay() {
    if (selectedLat && selectedLng) {
        document.getElementById('map-coords').textContent = selectedLat.toFixed(6) + ', ' + selectedLng.toFixed(6);
    }
}

function searchAddress() {
    const query = document.getElementById('map-search-input').value.trim();
    if (!query) return;

    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(query) + '&limit=1')
        .then(response => response.json())
        .then(data => {
            if (data && data.length > 0) {
                const result = data[0];
                selectedLat = parseFloat(result.lat);
                selectedLng = parseFloat(result.lon);

                mapPicker.setView([selectedLat, selectedLng], 16);

                if (mapMarker) {
                    mapMarker.setLatLng([selectedLat, selectedLng]);
                } else {
                    mapMarker = L.marker([selectedLat, selectedLng]).addTo(mapPicker);
                }

                updateCoordsDisplay();
            } else {
                alert('Adresse non trouvée');
            }
        })
        .catch(err => {
            alert('Erreur de recherche');
            console.error(err);
        });
}

function confirmMapLocation() {
    if (selectedLat && selectedLng) {
        document.getElementById('latitude').value = selectedLat.toFixed(8);
        document.getElementById('longitude').value = selectedLng.toFixed(8);
    }
    closeMapPicker();
}
</script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
JS;
?>

<?php
$page_content = ob_get_clean();
require_once FDB_ROOT . '/includes/layout.php';
?>
