(() => {
    const commitPattern = /^[a-f0-9]{40}$/i;
    const renderedCommit = document.querySelector('meta[name="pita-deployment"]')?.content || '';
    let currentCommit = commitPattern.test(renderedCommit) ? renderedCommit : null;
    let checking = false;
    let formChanged = false;

    document.addEventListener('input', (event) => {
        if (event.target.closest('form')) formChanged = true;
    }, true);
    document.addEventListener('change', (event) => {
        if (event.target.closest('form')) formChanged = true;
    }, true);

    async function checkVersion() {
        if (checking || document.hidden) return;
        checking = true;
        try {
            const response = await fetch('/version.php', { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) return;
            const data = await response.json();
            const nextCommit = typeof data.commit === 'string' ? data.commit : '';
            if (!commitPattern.test(nextCommit)) return;
            if (currentCommit === null) {
                currentCommit = nextCommit;
            } else if (nextCommit !== currentCommit && !formChanged) {
                window.location.reload();
            }
        } catch (_) {
            // Retry on the next check if the deployment is still starting.
        } finally {
            checking = false;
        }
    }

    if (currentCommit === null) checkVersion();
    window.setInterval(checkVersion, 20000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) checkVersion();
    });
})();
