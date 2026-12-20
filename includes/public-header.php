<header class="site-header">

    <div class="container pita-content-width">

        <div class="header-inner">


            <a
                href="/index.php"
                class="institution"
                aria-label="Polytechnic Institute of Tabaco home"
            >

                <img
                    src="/img/pita-optimized.webp"
                    alt="Polytechnic Institute of Tabaco"
                    class="institution-logo"
                    width="52"
                    height="52"
                    fetchpriority="high"
                >

                <div class="institution-name">

                    <strong>
                        Polytechnic Institute of Tabaco
                    </strong>

                    <span>
                        Smart Class Scheduling
                    </span>

                </div>

            </a>


            <div class="pita-header-actions">
                <button
                    class="navigation-toggle"
                    type="button"
                    aria-expanded="false"
                    aria-controls="homepage-navigation"
                    aria-label="Open navigation menu"
                    hidden
                >
                    <span class="navigation-toggle-label">Menu</span>
                    <span class="nav-glyph" aria-hidden="true"><span></span><span></span><span></span></span>
                </button>

                <nav class="main-navigation" id="homepage-navigation" aria-label="Homepage navigation">
                    <span class="directory-heading" aria-hidden="true">Explore PITA</span>
                    <a href="/index.php#home" data-section="home" <?= empty($publicLoginHeader) ? 'class="is-active" aria-current="location"' : '' ?>><i class="directory-icon bi bi-house-door" aria-hidden="true"></i><span>Home</span></a>
                    <a href="/index.php#about" data-section="about"><i class="directory-icon bi bi-compass" aria-hidden="true"></i><span>About</span></a>
                    <a href="/index.php#benefits" data-section="benefits"><i class="directory-icon bi bi-calendar-check" aria-hidden="true"></i><span>Benefits</span></a>
                    <a href="/login" class="login-badge btn btn-login"<?= !empty($publicLoginHeader) ? ' aria-current="page"' : '' ?>><i class="directory-icon bi bi-box-arrow-in-right" aria-hidden="true"></i><span>Login</span></a>
                </nav>
            </div>


        </div>

    </div>

</header>

<script>

    (() => {

        const header = document.querySelector(".site-header");
        const navigation = document.getElementById("homepage-navigation");
        const toggle = header?.querySelector(".navigation-toggle");
        const label = toggle?.querySelector(".navigation-toggle-label");
        const mobileQuery = window.matchMedia("(max-width: 991px)");
        if (!header || !navigation || !toggle || !label) return;

        const setExpanded = expanded => {
            navigation.classList.toggle("is-open", expanded);
            toggle.setAttribute("aria-expanded", String(expanded));
            toggle.setAttribute("aria-label", expanded ? "Close navigation menu" : "Open navigation menu");
            label.textContent = expanded ? "Close" : "Menu";
        };

        const updateForViewport = () => {
            header.classList.add("has-mobile-nav");
            toggle.hidden = !mobileQuery.matches;
            if (!mobileQuery.matches) setExpanded(false);
        };

        toggle.addEventListener("click", () => {
            setExpanded(toggle.getAttribute("aria-expanded") !== "true");
        });

        navigation.addEventListener("click", event => {
            if (mobileQuery.matches && event.target.closest("a")) setExpanded(false);
        });

        document.addEventListener("pointerdown", event => {
            if (mobileQuery.matches && !header.contains(event.target)) setExpanded(false);
        });

        document.addEventListener("keydown", event => {
            if (event.key === "Escape" && toggle.getAttribute("aria-expanded") === "true") {
                setExpanded(false);
                toggle.focus();
            }
        });

        if (typeof mobileQuery.addEventListener === "function") {
            mobileQuery.addEventListener("change", updateForViewport);
        } else {
            mobileQuery.addListener(updateForViewport);
        }

        updateForViewport();

    })();

</script>
