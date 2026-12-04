const root = document.documentElement;
try {
    root.dataset.theme = localStorage.getItem('guild_theme') === 'light' ? 'light' : 'dark';
} catch {
    // The current theme still works when browser storage is blocked.
}

for (const button of document.querySelectorAll('.theme-switch')) {
    button.addEventListener('click', () => {
        root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        try {
            localStorage.setItem('guild_theme', root.dataset.theme);
        } catch {
            // Continue using the selected theme in this tab.
        }
    });
}
