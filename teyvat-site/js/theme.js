// Dark/light theme for traveler pages, like guild-portal/js/theme.js. Loaded in <head>.
// themeSwitch(button) makes the button switch it.
window.themeSwitch = (() => {
    const root = document.documentElement;
    try {
        root.dataset.theme = localStorage.getItem("traveler_theme") === "light" ? "light" : "dark";
    } catch {
        // The default theme still works when browser storage is blocked.
        root.dataset.theme = "dark";
    }

    return button => button.addEventListener("click", () => {
        root.dataset.theme = root.dataset.theme === "dark" ? "light" : "dark";
        try {
            localStorage.setItem("traveler_theme", root.dataset.theme);
        } catch {
            // Continue using the selected theme in this tab.
        }
    });
})();
