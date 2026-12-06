<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$user = require_login();

$where = [];
$params = [];

if ($user['role'] === 'coordinator') {
    $where[] = 'z.id = ?';
    $params[] = (int) $user['zone_id'];
} elseif ($user['role'] === 'area_agent') {
    $where[] = 'a.id = ?';
    $params[] = (int) $user['area_id'];
} elseif ($user['role'] === 'reader' && !empty($user['zone_id'])) {
    $where[] = 'z.id = ?';
    $params[] = (int) $user['zone_id'];
}

$sql = "
    SELECT
        z.name AS zone_name,
        a.name AS area_name,
        r.period_start,
        r.period_end,
        r.status,
        u.full_name AS author,
        i.category,
        i.label AS indicator,
        i.unit,
        v.numeric_value,
        r.summary_note,
        r.review_comment
    FROM reports r
    INNER JOIN health_areas a ON a.id = r.area_id
    INNER JOIN health_zones z ON z.id = a.zone_id
    INNER JOIN users u ON u.id = r.created_by
    LEFT JOIN report_values v ON v.report_id = r.id
    LEFT JOIN indicators i ON i.id = v.indicator_id
";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY z.name, a.name, r.period_start DESC, i.sort_order';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

audit($pdo, (int) $user['id'], 'reports_exported', 'report', null,
    'Export CSV de ' . count($rows) . ' ligne(s).');

$filename = 'sigsas_rapports_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('Impossible de générer le fichier CSV.');
}

// BOM UTF-8 pour une ouverture correcte des accents dans les tableurs.
fwrite($output, "\xEF\xBB\xBF");

$csvSafe = static function ($value): string {
    $value = (string) ($value ?? '');
    // Neutralise les formules lors de l'ouverture du CSV dans un tableur.
    if ($value !== '' && preg_match('/^[=+@\\-\\t\\r]/u', $value)) {
        return "'" . $value;
    }
    return $value;
};

fputcsv($output, [
    'Zone de Santé',
    'Aire de Santé',
    'Début de période',
    'Fin de période',
    'Statut',
    'Auteur',
    'Catégorie',
    'Indicateur',
    'Valeur',
    'Unité',
    'Observation',
    'Commentaire de contrôle',
], ';', '"', '\\');

foreach ($rows as $row) {
    fputcsv($output, [
        $csvSafe($row['zone_name']),
        $csvSafe($row['area_name']),
        $csvSafe($row['period_start']),
        $csvSafe($row['period_end']),
        $csvSafe($row['status']),
        $csvSafe($row['author']),
        $csvSafe($row['category']),
        $csvSafe($row['indicator']),
        $csvSafe($row['numeric_value']),
        $csvSafe($row['unit']),
        $csvSafe($row['summary_note']),
        $csvSafe($row['review_comment']),
    ], ';', '"', '\\');
}

fclose($output);
exit;
