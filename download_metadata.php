<?php
/**
 * Download Gefen program metadata from DB
 * Deploy to: gnostocracy.com/ranking/gefen4/download_metadata.php
 *
 * Usage:
 *   ?format=json           — All metadata as JSON (default)
 *   ?format=json&manual=1  — Only manually-enriched entries
 *   ?format=csv            — All as CSV
 *   ?format=csv&manual=1   — Manual entries as CSV
 *   ?action=stats          — Quick stats
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// DB config — same as gefen4
$config = [
    'host' => 'localhost',
    'dbname' => 'yisumonimyisumat_gnostocracy',
    'user' => 'yisumonimyisumat_gnostocracy',
    'pass' => 'sdfsfSDF465jDS',
];

try {
    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['dbname']};charset=utf8mb4",
        $config['user'],
        $config['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB connection failed']);
    exit;
}

$action = $_GET['action'] ?? 'download';
$format = $_GET['format'] ?? 'json';
$manualOnly = isset($_GET['manual']) && $_GET['manual'];

// ---- STATS ----
if ($action === 'stats') {
    $total = $pdo->query("SELECT COUNT(*) FROM programs_metadata")->fetchColumn();

    // Enriched = has gemini_summary OR key_people OR operator_website
    // OR non-standard description OR score >= 4
    $enriched = $pdo->query("
        SELECT COUNT(*) FROM programs_metadata
        WHERE gemini_summary IS NOT NULL AND gemini_summary != ''
           OR key_people IS NOT NULL AND key_people != ''
           OR operator_website IS NOT NULL AND operator_website != ''
           OR (relevant_bodies IS NOT NULL AND relevant_bodies != '' AND relevant_bodies != '[]')
           OR score >= 4
           OR (description NOT LIKE 'אקדמי/STEM%'
               AND description NOT LIKE 'מילת מפתח%'
               AND description NOT LIKE 'תחום חברתי-ערכי%'
               AND description NOT LIKE 'רווחה רגשית%'
               AND description NOT LIKE 'מילת סמן%'
               AND description NOT LIKE 'סביבה%'
               AND description NOT LIKE 'אקדמיה%'
               AND description NOT LIKE 'ארגון חינוכי%'
               AND description IS NOT NULL
               AND description != '')
    ")->fetchColumn();

    $scores = $pdo->query("
        SELECT score, COUNT(*) as cnt FROM programs_metadata
        GROUP BY score ORDER BY score
    ")->fetchAll(PDO::FETCH_ASSOC);

    $hasGemini = $pdo->query("SELECT COUNT(*) FROM programs_metadata WHERE gemini_summary IS NOT NULL AND gemini_summary != ''")->fetchColumn();
    $hasKeyPeople = $pdo->query("SELECT COUNT(*) FROM programs_metadata WHERE key_people IS NOT NULL AND key_people != ''")->fetchColumn();

    echo json_encode([
        'total' => (int)$total,
        'enriched_manual' => (int)$enriched,
        'has_gemini_research' => (int)$hasGemini,
        'has_key_people' => (int)$hasKeyPeople,
        'score_distribution' => $scores,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// ---- DOWNLOAD ----
$sql = "SELECT * FROM programs_metadata";

if ($manualOnly) {
    $sql .= " WHERE (
        (gemini_summary IS NOT NULL AND gemini_summary != '')
        OR (key_people IS NOT NULL AND key_people != '')
        OR (operator_website IS NOT NULL AND operator_website != '')
        OR (relevant_bodies IS NOT NULL AND relevant_bodies != '' AND relevant_bodies != '[]')
        OR score >= 4
        OR (description NOT LIKE 'אקדמי/STEM%'
            AND description NOT LIKE 'מילת מפתח%'
            AND description NOT LIKE 'תחום חברתי-ערכי%'
            AND description NOT LIKE 'רווחה רגשית%'
            AND description NOT LIKE 'מילת סמן%'
            AND description NOT LIKE 'סביבה%'
            AND description NOT LIKE 'אקדמיה%'
            AND description NOT LIKE 'ארגון חינוכי%'
            AND description IS NOT NULL
            AND description != '')
    )";
}

$sql .= " ORDER BY CAST(score AS SIGNED) DESC, updated_at DESC";

$rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="gefen_metadata' . ($manualOnly ? '_manual' : '') . '.csv"');

    // BOM for Excel Hebrew
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    if (!empty($rows)) {
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
    }
    fclose($out);
    exit;
}

// JSON (default)
header('Content-Disposition: attachment; filename="gefen_metadata' . ($manualOnly ? '_manual' : '') . '.json"');
echo json_encode([
    'success' => true,
    'count' => count($rows),
    'filter' => $manualOnly ? 'manual_enriched' : 'all',
    'data' => $rows,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
