<?php if (defined('PITA_FOOTER_RENDERED')) return; define('PITA_FOOTER_RENDERED', true); ?>
<footer class="pita-footer<?= basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'admin' ? ' footer' : '' ?>" aria-label="PITA site footer">
  <div class="pita-footer__inner pita-content-width">
    <div class="pita-footer__top">
      <div class="pita-footer__brand">
        <img src="/img/pita-optimized.webp" alt="" width="28" height="28" loading="lazy" decoding="async">
        <div><strong>Polytechnic Institute of Tabaco</strong>
          <p>Smart Class Scheduling and Conflict Detection System</p>
        </div>
      </div>
      <nav class="pita-footer__links" aria-label="Footer navigation">
        <div><h2>System</h2><ul>
          <li><a href="/index.php#home">Home</a></li>
          <li><a href="/index.php#about">About</a></li>
          <li><a href="/index.php#benefits">Benefits</a></li>
        </ul></div>
        <div><h2>Access</h2><ul>
          <li><a href="/login">Login</a></li>
          <li><a href="/login">Sign in to the system</a></li>
        </ul></div>
        <div><h2>Contact</h2><ul>
          <li><a href="mailto:registrar@example.com">registrar@example.com</a></li>
        </ul></div>
      </nav>
    </div>
    <div class="pita-footer__bar">
      <small>&copy; 2026 Polytechnic Institute of Tabaco</small>
      <div class="pita-footer__tools">
        <span>Tabaco City <time data-footer-clock></time></span>
        <button type="button" data-footer-top hidden>Back to top
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false"><path d="M12 19V5m-6 6 6-6 6 6"/></svg>
        </button>
      </div>
    </div>
  </div>
  <div class="pita-content-width">
  <div class="pita-footer__wordmark" aria-hidden="true">
    <div class="pita-footer__letters">
      <span class="pita-footer__rest">PITA</span>
      <span class="pita-footer__glow">PITA</span>
    </div>
    <span class="pita-footer__measure">PITA</span>
  </div>
  </div>
</footer>
<script defer src="/js/footer-wordmark.js?v=3"></script>
