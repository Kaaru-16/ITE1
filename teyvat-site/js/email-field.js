// Email helpers shared by the booking dialog and the sign-up page: "Did you mean …?" domain suggestions
// (emailField.suggest(input)) and the school-domain and dot rules the forms check addresses with.
window.emailField = (() => {
    const site = new URL("..", document.currentScript.src);
    const typos = new Map([
        ["gmal.com", "gmail.com"],
        ["gmaol.com", "gmail.com"],
        ["gmial.com", "gmail.com"],
        ["gmai.com", "gmail.com"],
        ["gmail.con", "gmail.com"],
        ["hotmial.com", "hotmail.com"],
        ["outlok.com", "outlook.com"],
        ["yaahoo.com", "yahoo.com"],
        ["yaho.com", "yahoo.com"],
    ]);
    // Keep this domain check in sync with schoolEmail() in includes/customer.php.
    const schoolDomain = /(?:^|\.)(?:edu(?:\.[a-z]{2})?|(?:ac|sch)\.[a-z]{2}|k12\.[a-z]{2}\.us|school|deped\.gov\.ph)$/i;
    const invalidDots = name => name.startsWith(".") || name.endsWith(".") || name.includes("..");
    const updates = new Set();
    let domains = [];
    let loading = false;

    function editDistance(typed, provider) {
        const distances = [Array.from({ length: provider.length + 1 }, (_, index) => index)];
        for (let row = 1; row <= typed.length; row++) {
            const previous = distances[row - 1];
            const current = [row];
            for (let column = 1; column <= provider.length; column++) {
                const cost = typed[row - 1] === provider[column - 1] ? 0 : 1;
                current[column] = Math.min(previous[column] + 1, current[column - 1] + 1, previous[column - 1] + cost);
                if (row > 1 && column > 1 &&
                    typed[row - 1] === provider[column - 2] && typed[row - 2] === provider[column - 1]) {
                    current[column] = Math.min(current[column], distances[row - 2][column - 2] + 1);
                }
            }
            distances.push(current);
        }
        return distances[typed.length][provider.length];
    }

    function suggestDomain(domain) {
        const normalized = domain.replace(/[,;]/g, ".").replace(/\.{2,}/g, ".").replace(/^\.|\.$/g, "");
        if (normalized.length < 4 || schoolDomain.test(normalized) || domains.includes(domain)) return "";
        if (domains.includes(normalized)) return normalized;
        if (typos.has(normalized)) return typos.get(normalized);

        const [name, ...suffixLabels] = normalized.split(".");
        const suffix = suffixLabels.join(".");
        if (!suffix) {
            const exactNames = domains.filter(provider => provider.startsWith(name + "."));
            if (exactNames.length === 1) return exactNames[0];
        }
        let match = "";
        let bestDistance = Infinity;
        for (const provider of domains) {
            if (Math.abs(normalized.length - provider.length) > 3) continue;
            const distance = editDistance(normalized, provider);
            if (distance > 3 || distance > bestDistance) continue;
            if (distance > 1) {
                const [providerName, ...providerSuffixLabels] = provider.split(".");
                const nameDistance = editDistance(name, providerName);
                const suffixDistance = editDistance(suffix, providerSuffixLabels.join("."));
                const closeParts = nameDistance <= (providerName.length >= 5 ? 2 : 1) &&
                    suffixDistance <= (nameDistance === 0 ? 2 : 1);
                const missingDot = !suffix && distance === 2 && editDistance(normalized, provider.replaceAll(".", "")) <= 1;
                if (!closeParts && !missingDot) continue;
            }
            // Equal matches are ambiguous, so leave the address as entered.
            match = distance === bestDistance ? "" : provider;
            bestDistance = distance;
        }
        return match;
    }

    /** Adds a "Did you mean name@gmail.com?" hint after `place` (the input itself by default); choosing it fixes the address. */
    function suggest(input, place = input) {
        const hint = Object.assign(document.createElement("span"), { className: "inquiry-hint", hidden: true });
        const correction = Object.assign(document.createElement("button"), { type: "button", className: "inquiry-email-correction" });
        hint.append("Did you mean ", correction, "?");
        place.after(hint);
        const update = () => {
            const parts = input.value.trim().match(/^([a-z0-9.!#$%&'*+/=?^_\x60{|}~-]{1,64})(@+\s*)([a-z0-9.,;-]{1,63})$/i);
            let fixed = "";
            if (parts && !invalidDots(parts[1])) {
                const domain = parts[3].toLowerCase();
                const provider = suggestDomain(domain) || (parts[2] !== "@" && domains.includes(domain) ? domain : "");
                if (provider) fixed = parts[1] + "@" + provider;
            }
            hint.hidden = !fixed;
            correction.textContent = fixed;
        };
        input.addEventListener("input", update);
        input.addEventListener("change", update);
        correction.addEventListener("click", () => {
            input.value = correction.textContent;
            input.focus();
            input.dispatchEvent(new Event("input", { bubbles: true }));
        });
        input.form?.addEventListener("reset", () => {
            hint.hidden = true;
            correction.textContent = "";
        });
        updates.add(update);
        if (!loading) {
            loading = true;
            fetch(new URL("data/email-domains.json", site))
                .then(response => response.ok ? response.json() : null)
                .then(data => {
                    if (!Array.isArray(data?.domains)) return;
                    domains = data.domains;
                    updates.forEach(run => run());
                })
                .catch(() => {});
        }
    }

    return { suggest, schoolDomain, invalidDots };
})();
