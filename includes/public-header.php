<?php $publicContactEmail = 'pita.educ.888@gmail.com'; ?>
<header class="public-header">
    <div class="public-container public-header-inner">
        <a class="public-brand" href="/index.php">
            <img src="/img/pita-optimized.webp" alt="Polytechnic Institute of Tabaco logo" width="44" height="44">
            <span><strong>Polytechnic Institute of Tabaco</strong><small>Smart Class Scheduling</small></span>
        </a>
        <nav id="homepage-navigation" aria-label="Main navigation">
            <a href="/index.php#home"<?= empty($publicLoginHeader) ? ' aria-current="page"' : '' ?>>Home</a>
            <a href="/index.php#how">How it works</a>
            <a href="/login" class="public-button public-primary"<?= !empty($publicLoginHeader) ? ' aria-current="page"' : '' ?>>Log in</a>
        </nav>
    </div>
</header>
