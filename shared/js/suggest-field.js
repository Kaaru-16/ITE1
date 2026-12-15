// Type-to-find lists (public site and Guild Portal): an <input list="…"> shows its <datalist> matches in the
// site's own dropdown (shared/css/card.css) instead of the browser's pop-up. Typing "fil" shows Filipino; free text is still allowed.
// Set up on first focus, so fields in pages loaded later (Guild Portal sections) work too.
(() => {
    let count = 0;
    document.addEventListener("focusin", event => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || !input.list) return;
        const names = [...input.list.options].map(option => option.value);
        const box = document.createElement("span");
        const list = document.createElement("ul");
        box.className = "suggest-field";
        list.className = "suggest-list";
        list.id = `suggest-${++count}`;
        list.setAttribute("role", "listbox");
        list.hidden = true;
        input.removeAttribute("list");
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-controls", list.id);
        input.setAttribute("aria-expanded", "false");
        input.before(box);
        box.append(input, list);
        input.focus(); // moving the input drops its focus

        const active = () => list.querySelector('[aria-selected="true"]');
        const close = () => {
            list.hidden = true;
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
        };
        const mark = option => {
            active()?.setAttribute("aria-selected", "false");
            option.setAttribute("aria-selected", "true");
            input.setAttribute("aria-activedescendant", option.id);
            option.scrollIntoView({ block: "nearest" });
        };
        let picking = false;
        const choose = option => {
            input.value = option.textContent;
            picking = true; // other scripts still hear "input"; the list stays closed
            input.dispatchEvent(new Event("input", { bubbles: true }));
            picking = false;
            close();
        };
        // Names starting with the typed text come first, then names containing it.
        const show = () => {
            if (picking) return;
            const typed = input.value.trim().toLowerCase();
            const starts = names.filter(name => name.toLowerCase().startsWith(typed));
            const found = typed ? [...starts, ...names.filter(name => !starts.includes(name) && name.toLowerCase().includes(typed))] : names;
            list.replaceChildren(...found.map((name, at) => {
                const option = Object.assign(document.createElement("li"), { id: `${list.id}-${at}`, textContent: name });
                option.setAttribute("role", "option");
                option.setAttribute("aria-selected", "false");
                return option;
            }));
            const exact = found.length === 1 && found[0].toLowerCase() === typed;
            list.hidden = !found.length || exact;
            input.setAttribute("aria-expanded", String(!list.hidden));
            list.scrollTop = 0;
        };

        input.addEventListener("input", show);
        input.addEventListener("focus", show);
        input.addEventListener("blur", close);
        input.addEventListener("keydown", event => {
            if (list.hidden) {
                if (event.key === "ArrowDown") show();
                return;
            }
            const current = active();
            if (event.key === "Escape") close();
            else if (event.key === "Enter" && current) choose(current);
            else if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                const down = event.key === "ArrowDown";
                const next = current ? (down ? current.nextElementSibling : current.previousElementSibling)
                    : (down ? list.firstElementChild : list.lastElementChild);
                if (next) mark(next);
            } else return;
            event.preventDefault();
        });
        // mousedown keeps the focus in the input, so blur does not close the list first.
        list.addEventListener("mousedown", event => event.preventDefault());
        list.addEventListener("click", event => event.target.closest("li") && choose(event.target.closest("li")));
        show();
    });
})();
