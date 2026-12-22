<?php if (defined('PITA_FOOTER_RENDERED')) return; define('PITA_FOOTER_RENDERED', true); ?>
<footer class="public-footer">
    <div class="public-container">
        <p>&copy; 2026 Polytechnic Institute of Tabaco</p>
        <nav aria-label="Footer navigation">
            <a href="/index.php#home">Home</a><span aria-hidden="true">&middot;</span>
            <a href="/index.php#how">How it works</a><span aria-hidden="true">&middot;</span>
            <a href="/login">Log in</a><span aria-hidden="true">&middot;</span>
            <a href="mailto:<?= $publicContactEmail ?>"><?= $publicContactEmail ?></a>
        </nav>
    </div>
</footer>
