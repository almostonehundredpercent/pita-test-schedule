<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$commit = (string) (getenv('RENDER_GIT_COMMIT') ?: '');
echo json_encode(['commit' => preg_match('/^[a-f0-9]{40}$/i', $commit) ? $commit : '']);
