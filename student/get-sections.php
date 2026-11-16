<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

function respond(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, [
        'success' => false,
        'sections' => [],
        'message' => 'Method not allowed.'
    ]);
}

$programId = filter_input(INPUT_GET, 'program_id', FILTER_VALIDATE_INT);
$yearLevelId = filter_input(INPUT_GET, 'year_level_id', FILTER_VALIDATE_INT);

if (!$programId || !$yearLevelId || $programId < 1 || $yearLevelId < 1) {
    respond(400, [
        'success' => false,
        'sections' => [],
        'message' => 'Choose a valid program and year level.'
    ]);
}

try {
    require_once __DIR__ . '/../config/database.php';

    $stmt = $pdo->prepare("
        SELECT s.id, s.section_code, s.section_name
        FROM sections AS s
        INNER JOIN programs AS p ON p.id = s.program_id
        WHERE s.program_id = ?
          AND s.year_level_id = ?
          AND s.status = 'ACTIVE'
          AND p.status = 'ACTIVE'
          AND p.program_code IN ('BSEE', 'BSIT', 'BSBA', 'BEED')
          AND UPPER(s.section_name) IN ('A', 'B', 'C', 'D')
        ORDER BY UPPER(s.section_name), s.section_code
    ");
    $stmt->execute([$programId, $yearLevelId]);

    $sections = array_map(
        static fn(array $section): array => [
            'id' => (int)$section['id'],
            'section_code' => (string)$section['section_code'],
            'section_name' => (string)$section['section_name']
        ],
        $stmt->fetchAll(PDO::FETCH_ASSOC)
    );

    respond(200, [
        'success' => true,
        'sections' => $sections
    ]);
} catch (Throwable $error) {
    error_log('Student section lookup failed: ' . $error->getMessage());

    respond(500, [
        'success' => false,
        'sections' => [],
        'message' => 'Sections could not be loaded right now.'
    ]);
}
