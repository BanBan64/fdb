<?php
/**
 * FDB - Import des bénévoles PC64 depuis eProtec (.xlsx)
 * Inclus depuis configurer.php
 */

// Fonction pour lire un fichier XLSX
$readXlsxFile = function($filepath) {
    $zip = new ZipArchive();
    if ($zip->open($filepath) !== true) {
        throw new Exception("Impossible d'ouvrir le fichier Excel");
    }

    $sharedStrings = [];
    $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedStringsXml) {
        $xml = simplexml_load_string($sharedStringsXml);
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $sharedStrings[] = (string)$si->t;
            } elseif (isset($si->r)) {
                $text = '';
                foreach ($si->r as $r) {
                    $text .= (string)$r->t;
                }
                $sharedStrings[] = $text;
            }
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    if (!$sheetXml) {
        $zip->close();
        throw new Exception("Impossible de lire la feuille Excel");
    }

    $xml = simplexml_load_string($sheetXml);
    $rows = [];

    foreach ($xml->sheetData->row as $row) {
        $rowData = [];
        foreach ($row->c as $cell) {
            $value = '';
            $cellType = (string)$cell['t'];

            if ($cellType === 's') {
                $index = (int)$cell->v;
                $value = $sharedStrings[$index] ?? '';
            } elseif (isset($cell->v)) {
                $value = (string)$cell->v;
            }

            $cellRef = (string)$cell['r'];
            preg_match('/([A-Z]+)/', $cellRef, $matches);
            $col = $matches[1] ?? 'A';
            $rowData[$col] = $value;
        }
        $rows[] = $rowData;
    }

    $zip->close();
    return $rows;
};

// Fonction de mapping Section → Antenne
$mapSectionToAntenne = function($section) {
    $section = trim($section);
    if (empty($section)) return null;

    $section_lower = mb_strtolower($section);

    if (strpos($section_lower, 'bearn') !== false || strpos($section_lower, 'béarn') !== false) {
        return 'Béarn';
    }
    if (strpos($section_lower, 'pays basque') !== false) {
        return 'Pays Basque';
    }
    if (strpos($section_lower, 'réserve') !== false || strpos($section_lower, 'reserve') !== false) {
        return 'Réserve';
    }

    return $section;
};

if (!isset($_FILES['xlsx_file']) || $_FILES['xlsx_file']['error'] !== UPLOAD_ERR_OK) {
    throw new Exception("Erreur lors de l'upload du fichier.");
}

$file = $_FILES['xlsx_file'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if ($ext !== 'xlsx') {
    throw new Exception("Format non supporté. Utilisez un fichier .xlsx");
}

$rows = $readXlsxFile($file['tmp_name']);

if (empty($rows)) {
    throw new Exception("Le fichier Excel est vide.");
}

$headerRow = $rows[0];

$normalizeHeader = function($h) {
    $h = trim($h);
    $h = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $h);
    $h = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $h));
    $h = preg_replace('/_+/', '_', trim($h, '_'));
    return $h;
};

$colMapping = [];
foreach ($headerRow as $col => $headerValue) {
    $colMapping[$col] = $normalizeHeader($headerValue);
}

$imported = 0;
$updated = 0;

for ($i = 1; $i < count($rows); $i++) {
    $row = $rows[$i];
    if (empty($row)) continue;

    $data = [];
    foreach ($row as $col => $value) {
        if (isset($colMapping[$col])) {
            $data[$colMapping[$col]] = $value;
        }
    }

    if (empty($data)) continue;

    $nom = strtoupper(trim($data['nom'] ?? ''));
    $prenom = ucfirst(strtolower(trim($data['prenom'] ?? '')));

    if (!$nom || !$prenom) continue;

    $email = trim($data['email'] ?? $data['mail'] ?? $data['e_mail'] ?? $data['adresse_mail'] ?? $data['adresse_de_messagerie'] ?? $data['courriel'] ?? '');
    $telephone = trim($data['telephone'] ?? $data['telephone_mobile'] ?? $data['tel'] ?? $data['portable'] ?? $data['mobile'] ?? $data['numero'] ?? '');
    $date_naissance = trim($data['date_naissance'] ?? $data['date_de_naissance'] ?? $data['naissance'] ?? $data['ddn'] ?? $data['ne_le'] ?? '');
    $section = trim($data['section'] ?? $data['antenne'] ?? $data['unite'] ?? '');

    if ($date_naissance && preg_match('#^(\d{2})[/\-](\d{2})[/\-](\d{4})$#', $date_naissance, $m)) {
        $date_naissance = "{$m[3]}-{$m[2]}-{$m[1]}";
    }

    $antenne = $mapSectionToAntenne($section);

    $existing = db_fetch_one("
        SELECT id FROM fdb_benevoles
        WHERE edition_id = ? AND nom = ? AND prenom = ?
    ", [$edition_id, $nom, $prenom]);

    if ($existing) {
        db_execute("
            UPDATE fdb_benevoles SET
                email = COALESCE(NULLIF(?, ''), email),
                telephone = COALESCE(NULLIF(?, ''), telephone),
                date_naissance = COALESCE(NULLIF(?, ''), date_naissance),
                antenne = COALESCE(NULLIF(?, ''), antenne),
                departement_code = '64'
            WHERE id = ?
        ", [$email, $telephone, $date_naissance ?: null, $antenne, $existing['id']]);
        $updated++;
    } else {
        db_execute("
            INSERT INTO fdb_benevoles
            (edition_id, nom, prenom, email, telephone, date_naissance, departement_code, antenne, actif)
            VALUES (?, ?, ?, ?, ?, ?, '64', ?, 1)
        ", [$edition_id, $nom, $prenom, $email ?: null, $telephone ?: null, $date_naissance ?: null, $antenne]);
        $imported++;
    }
}

$message = "Import terminé : $imported nouveaux, $updated mis à jour.";
$message_type = "success";
$tab = 'import';
