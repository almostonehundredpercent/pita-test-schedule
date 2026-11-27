<?php
declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$revision = getenv('RENDER_GIT_COMMIT');
if (is_string($revision) && preg_match('/^[a-f0-9]{40}$/iD', $revision)) {
    header('X-Pita-Revision: ' . substr($revision, 0, 12));
}
http_response_code(200);
echo 'ok';
