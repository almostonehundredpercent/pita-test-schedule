<?php
$pitaRenderedCommit = (string) getenv('RENDER_GIT_COMMIT');
if (preg_match('/\A[a-f0-9]{40}\z/i', $pitaRenderedCommit)) {
    echo '<meta name="pita-deployment" content="' . $pitaRenderedCommit . '">' . PHP_EOL;
}

// Vercel Speed Insights
require __DIR__ . '/speed-insights.php';
