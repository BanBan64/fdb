<?php
/**
 * FDB - Export CSV Disponibilites PC64
 */

define('FDB_ROOT', dirname(__DIR__));
require_once FDB_ROOT . '/includes/auth.php';
require_once FDB_ROOT . '/functions.php';

fdb_require_login();

if (!fdb_has_permission('read')) {
    die('Acces refuse');
}

$edition = fdb_require_edition();
$edition_id = $edition['id'];

// Recuperer toutes les reponses
$reponses = db_fetch_all("
    SELECT
        b.nom,
        b.prenom,
        b.email AS membre_email,
        b.telephone AS membre_tel,
        b.numero_eprotec,
        r.dispo_mercredi,
        r.dispo_jeudi,
        r.dispo_vendredi,
        r.dispo_samedi,
        r.dispo_dimanche,
        CASE WHEN r.pref_nuit = 1 THEN 'Nuit' WHEN r.pref_jour = 1 THEN 'Jour' ELSE 'Indifferent' END AS preference,
        r.volontaire_vac,
        r.volontaire_log,
        r.competence_pse1,
        r.competence_pse2,
        r.competence_ci,
        r.competence_chef_equipe,
        r.competence_chef_secteur,
        r.competence_chef_dispositif,
        r.permis_vps,
        r.commentaires,
        r.email_contact,
        r.telephone_contact,
        r.created_at
    FROM fdb_reponses_dispo_64 r
    JOIN fdb_benevoles b ON r.benevole_id = b.id
    WHERE r.edition_id = ?
    ORDER BY b.nom, b.prenom
", [$edition_id]);

// Headers CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="disponibilites_pc64_' . $edition['annee'] . '_' . date('Ymd') . '.csv"');

// BOM UTF-8 pour Excel
echo "\xEF\xBB\xBF";

$output = fopen('php://output', 'w');

// En-tetes
fputcsv($output, [
    'Nom',
    'Prenom',
    'Email',
    'Telephone',
    'N° eProtec',
    'Mercredi',
    'Jeudi',
    'Vendredi',
    'Samedi',
    'Dimanche',
    'Preference',
    'VAC',
    'Logistique',
    'PSE1',
    'PSE2',
    'CI',
    'Chef Equipe',
    'Chef Secteur',
    'Chef Dispositif',
    'Permis VPS',
    'Commentaires',
    'Date reponse'
], ';');

// Donnees
foreach ($reponses as $r) {
    fputcsv($output, [
        $r['nom'],
        $r['prenom'],
        $r['email_contact'] ?: $r['membre_email'],
        $r['telephone_contact'] ?: $r['membre_tel'],
        $r['numero_eprotec'],
        $r['dispo_mercredi'] ? 'Oui' : 'Non',
        $r['dispo_jeudi'] ? 'Oui' : 'Non',
        $r['dispo_vendredi'] ? 'Oui' : 'Non',
        $r['dispo_samedi'] ? 'Oui' : 'Non',
        $r['dispo_dimanche'] ? 'Oui' : 'Non',
        $r['preference'],
        $r['volontaire_vac'] ? 'Oui' : 'Non',
        $r['volontaire_log'] ? 'Oui' : 'Non',
        $r['competence_pse1'] ? 'Oui' : 'Non',
        $r['competence_pse2'] ? 'Oui' : 'Non',
        $r['competence_ci'] ? 'Oui' : 'Non',
        $r['competence_chef_equipe'] ? 'Oui' : 'Non',
        $r['competence_chef_secteur'] ? 'Oui' : 'Non',
        $r['competence_chef_dispositif'] ? 'Oui' : 'Non',
        $r['permis_vps'] ? 'Oui' : 'Non',
        $r['commentaires'],
        date('d/m/Y H:i', strtotime($r['created_at']))
    ], ';');
}

fclose($output);
