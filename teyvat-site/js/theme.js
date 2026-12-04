// Traveler pages' dark/light theme, like the Guild Portal's (guild-portal/js/theme.js). Loaded in <head> without defer, so the
// saved theme applies before the page draws; the account menu's Appearance switch (.theme-switch, js/account.js) toggles it.
(() => {
    const root = document.documentElement;
    const key = "traveler_theme";
    try {
        root.dataset.theme = localStorage.getItem(key) === "light" ? "light" : "dark";
    } catch {
        root.dataset.theme = "dark"; // browser storage blocked: the default theme still works
    }
    document.addEventListener("click", event => {
        if (!event.target.closest(".theme-switch")) return;
        root.dataset.theme = root.dataset.theme === "dark" ? "light" : "dark";
        try {
            localStorage.setItem(key, root.dataset.theme);
        } catch {
            // Keep the chosen theme in this tab.
        }
    });
})();
