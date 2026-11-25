(() => {
    const building = document.getElementById('building');
    const summary = document.getElementById('buildingOccupancySummary');
    const retry = document.getElementById('buildingRetry');
    if (!building || !summary || !retry) return;

    const rendererUrl = '/js/building-preview.js?v=28';
    let loading = false;
    let loaded = false;

    async function loadBuilding() {
        if (loading || loaded) return;
        loading = true;
        retry.hidden = true;
        summary.textContent = 'Loading building…';

        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 15000);
        let dataNode;
        let preload;

        try {
            const url = new URL(window.location.href);
            url.searchParams.set('view', 'building-data');
            url.hash = '';
            preload = document.createElement('link');
            preload.rel = 'preload';
            preload.as = 'script';
            preload.href = rendererUrl;
            document.head.append(preload);

            const response = await fetch(url, { signal: controller.signal });
            if (!response.ok) throw new Error('Building data unavailable');
            const data = await response.json();
            if (!Array.isArray(data.rooms) || !Array.isArray(data.schedules)) {
                throw new Error('Invalid building data');
            }

            dataNode = document.createElement('script');
            dataNode.type = 'application/json';
            dataNode.id = 'buildingOccupancyData';
            dataNode.textContent = JSON.stringify(data);
            document.body.append(dataNode);

            await new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = rendererUrl;
                script.onload = resolve;
                script.onerror = () => {
                    script.remove();
                    reject(new Error('Building preview unavailable'));
                };
                document.body.append(script);
            });
            loaded = true;
        } catch {
            dataNode?.remove();
            summary.textContent = 'Building preview could not load.';
            retry.hidden = false;
        } finally {
            preload?.remove();
            window.clearTimeout(timeout);
            loading = false;
        }
    }

    retry.addEventListener('click', loadBuilding);
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            if (!entries.some(entry => entry.isIntersecting)) return;
            observer.disconnect();
            loadBuilding();
        }, { rootMargin: '240px' });
        observer.observe(building);
    } else {
        loadBuilding();
    }
})();
