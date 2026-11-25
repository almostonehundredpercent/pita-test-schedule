(() => {

    const header = document.querySelector(".pita-directory");
    const navigation = header?.querySelector(".directory-nav");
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
