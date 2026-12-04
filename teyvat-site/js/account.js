// Public site account helpers: the navigation shows "My Bookings" once signed in, password fields can be shown
// (like the Guild Portal sign-in), and booking countdowns stay live. Text is set with textContent only (XSS-safe).
(() => {
    // Opened as a file or from another local server (neither runs PHP): load the same page from XAMPP Apache.
    const local = ["localhost", "127.0.0.1", "[::1]"].includes(location.hostname) && location.port !== "";
    if (location.protocol === "file:" || local) {
        const htdocs = location.pathname.toLowerCase().indexOf("/xampp/htdocs/");
        const xampp = location.protocol === "file:" && htdocs !== -1
            ? new URL(location.pathname.slice(htdocs + "/xampp/htdocs".length), "http://localhost")
            : new URL(location.pathname.split("/").pop(), "http://localhost/ITelect/ITE1/teyvat-site/");
        xampp.search = location.search;
        xampp.hash = location.hash;
        location.replace(xampp);
        return;
    }

    document.querySelectorAll(".password-toggle").forEach(button => button.addEventListener("click", () => {
        const input = document.getElementById(button.getAttribute("aria-controls"));
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        button.title = show ? "Hide password" : "Show password";
        button.setAttribute("aria-label", button.title);
    }));

    // Sign-up mobile number: the booking dialog's calling code, flag and digit rules (js/phone-field.js).
    document.querySelectorAll("[data-phone-field]").forEach(field => window.phoneField(field, field.dataset));

    // Names capitalize each word as typed ("john carl" → "John Carl"); the server does the same (capitalizeWords).
    document.querySelectorAll("input[data-capitalize]").forEach(input => input.addEventListener("input", () => {
        const caret = input.selectionStart;
        input.value = input.value.replace(/(^|[\s'-])(\p{Ll})/gu, (match, before, letter) => before + letter.toUpperCase());
        input.setSelectionRange(caret, caret);
    }));

    // Sign-up email: the booking form's "Did you mean …?" hint, then a 6-digit code (api/verify-email.php) that proves the
    // address before the account is made. The server checks the same thing, so this only saves a round trip.
    const verify = document.querySelector("[data-email-verify]");
    if (verify) {
        const email = verify.querySelector("input");
        const send = verify.querySelector("[data-send-code]");
        const status = verify.querySelector("[data-email-status]");
        const emailError = verify.querySelector(".inquiry-field-error");
        const codeField = document.querySelector("[data-code-field]");
        const code = codeField.querySelector("input");
        const confirm = codeField.querySelector("[data-confirm-code]");
        const codeError = codeField.querySelector(".inquiry-field-error");
        const intro = status.textContent;
        let verified = verify.dataset.verified;
        let wait = 0;
        let timer;

        const address = () => email.value.trim().toLowerCase();
        const isVerified = () => verified !== "" && verified === address();
        const showError = (input, box, message) => {
            box.textContent = message;
            if (!message) return input.removeAttribute("aria-invalid");
            input.setAttribute("aria-invalid", "true");
            input.setAttribute("aria-describedby", box.id);
        };
        const setStatus = (text, ok = false) => {
            status.textContent = text;
            status.classList.toggle("account-verified", ok);
        };
        const render = () => {
            send.hidden = isVerified();
            send.disabled = wait > 0;
            send.textContent = wait > 0 ? `Resend in ${wait}s` : codeField.hidden ? "Send code" : "Resend code";
        };
        const post = body => fetch(new URL("api/verify-email.php", document.baseURI), {
            method: "POST",
            headers: { "Content-Type": "application/json", "X-CSRF-Token": email.form.elements.csrf.value },
            body: JSON.stringify({ ...body, email: address() }),
        }).then(response => response.json()).catch(() => ({ message: "Could not reach the server. Check your connection and try again." }));

        window.emailField.suggest(email, email.parentElement);
        email.addEventListener("input", () => {
            // A code belongs to the address it was sent to, so editing the address starts over.
            clearInterval(timer);
            wait = 0;
            codeField.hidden = true;
            showError(email, emailError, "");
            setStatus(isVerified() ? "Email verified." : intro, isVerified());
            render();
        });
        send.addEventListener("click", async () => {
            if (!email.checkValidity() || !address()) {
                showError(email, emailError, "Enter a valid email address.");
                return email.focus();
            }
            send.disabled = true;
            send.textContent = "Sending…";
            const reply = await post({ action: "send" });
            if (reply.success) {
                codeField.hidden = false;
                code.value = "";
                showError(code, codeError, "");
                showError(email, emailError, "");
                setStatus(reply.message);
                code.focus();
                wait = 60;
                timer = setInterval(() => {
                    if (--wait <= 0) clearInterval(timer);
                    render();
                }, 1000);
            } else {
                showError(email, emailError, reply.message);
            }
            render();
        });
        code.addEventListener("input", () => {
            code.value = code.value.replace(/\D/g, "").slice(0, 6);
            showError(code, codeError, "");
        });
        code.addEventListener("keydown", event => {
            if (event.key !== "Enter") return;
            event.preventDefault(); // Enter confirms the code instead of submitting the form
            confirm.click();
        });
        confirm.addEventListener("click", async () => {
            if (!/^\d{6}$/.test(code.value)) {
                showError(code, codeError, "Enter the 6-digit code from the email.");
                return code.focus();
            }
            confirm.disabled = true;
            const reply = await post({ action: "confirm", code: code.value });
            confirm.disabled = false;
            if (!reply.success) {
                showError(code, codeError, reply.message);
                return code.focus();
            }
            verified = address();
            codeField.hidden = true;
            showError(email, emailError, "");
            setStatus("Email verified.", true);
            render();
        });
        email.form.addEventListener("submit", event => {
            if (isVerified()) return;
            event.preventDefault();
            showError(email, emailError, "Verify this email: send a code, then enter it below.");
            (codeField.hidden ? send : code).focus();
        });
        setStatus(status.textContent, isVerified());
        render();
    }

    // Signed in, the header link becomes a profile icon with a menu like the Guild Portal's: hover or click opens it,
    // a click pins it, and a click outside or Escape closes it. PHP pages pass the name; static pages ask api/account.php.
    // Its pages: My Bookings, Tour departures and Account Settings (settings.php). Traveler pages (js/theme.js) add the
    // Guild Portal's Appearance switch for the dark/light theme.
    const icon = paths => `<svg aria-hidden="true" viewBox="0 0 24 24">${paths}</svg>`;
    const travelerPages = [
        ["bookings.php", "My Bookings", icon('<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4m8-4v4M4 10h16m-12 4h4m-4 3h7"/>')],
        ["departures.php", "Tour departures", icon('<path d="M4 4h16v16H4zM4 9h16m-11 4h6m-6 3h4"/>')],
        ["settings.php", "Account Settings", icon('<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>')],
    ];
    function travelerMenu(link, name, csrf) {
        const menu = Object.assign(document.createElement("div"), { className: "traveler-menu" });
        menu.innerHTML = `<div class="traveler-box">
            <button class="traveler-trigger" type="button" aria-expanded="false" aria-controls="traveler-panel"><span class="traveler-avatar" aria-hidden="true"></span></button>
            <div class="traveler-panel" id="traveler-panel" hidden>
                <div class="traveler-identity"><strong></strong><span>Traveler</span></div>
                <nav aria-label="Your account"></nav>${document.documentElement.dataset.theme ? `
                <div class="traveler-theme"><span>Appearance</span><button class="theme-switch" type="button" aria-label="Switch color theme">
                    <span class="sun-icon"><img src="../shared/image/portal-sun.svg" alt=""></span><span class="moon-icon"><img src="../shared/image/portal-moon.svg" alt=""></span></button></div>` : ""}
                <form method="post" action="logout.php"><input type="hidden" name="csrf">
                    <button class="traveler-link" type="submit">${icon('<path d="M11 4H5v16h6m-2-8h12m-4-4 4 4-4 4"/>')}Sign out</button></form>
            </div></div>`;
        const box = menu.firstElementChild;
        const trigger = menu.querySelector(".traveler-trigger");
        const panel = menu.querySelector(".traveler-panel");
        menu.querySelector(".traveler-avatar").textContent = name.trim().split(/\s+/u).slice(0, 2).map(word => Array.from(word)[0]).join("").toUpperCase();
        menu.querySelector(".traveler-identity strong").textContent = name;
        menu.querySelector("[name=csrf]").value = csrf;
        const here = location.pathname.split("/").pop();
        menu.querySelector("nav").append(...travelerPages.map(([href, label, svg]) => {
            const page = Object.assign(document.createElement("a"), { className: "traveler-link", href, innerHTML: svg });
            page.append(label);
            if (href === here) page.setAttribute("aria-current", "page");
            return page;
        }));

        let pinned = false;
        const setOpen = open => {
            trigger.setAttribute("aria-expanded", String(open));
            trigger.setAttribute("aria-label", `${open ? "Close" : "Open"} account menu for ${name}`);
            box.classList.toggle("expanded", open);
            panel.hidden = !open;
        };
        const close = () => {
            pinned = false;
            setOpen(false);
        };
        trigger.addEventListener("click", () => setOpen(pinned = !pinned));
        box.addEventListener("pointerenter", event => event.pointerType === "mouse" && setOpen(true));
        box.addEventListener("pointerleave", () => !pinned && !box.contains(document.activeElement) && close());
        box.addEventListener("focusout", event => !pinned && !box.contains(event.relatedTarget) && !box.matches(":hover") && close());
        document.addEventListener("pointerdown", event => !menu.contains(event.target) && close());
        document.addEventListener("keydown", event => {
            if (event.key !== "Escape" || !box.classList.contains("expanded")) return;
            if (box.contains(document.activeElement)) trigger.focus();
            close();
        });
        setOpen(false);
        link.replaceWith(menu);
    }

    const accountLink = document.querySelector(".account-link");
    if (accountLink?.dataset.name) {
        travelerMenu(accountLink, accountLink.dataset.name, accountLink.dataset.csrf);
    } else if (accountLink) {
        fetch(new URL("api/account.php", document.baseURI), { cache: "no-store" })
            .then(response => response.ok ? response.json() : null)
            .then(account => account?.signedIn && travelerMenu(accountLink, account.name, account.csrf))
            .catch(() => {});
    }

    const pad = n => String(n).padStart(2, "0");
    const countdowns = [...document.querySelectorAll("[data-countdown]:not(.overdue)")];
    const tick = () => countdowns.forEach(el => {
        const left = Date.parse(el.dataset.countdown) - Date.now();
        if (!(left > 0)) {
            el.textContent = "Passed";
            el.classList.add("overdue");
            return;
        }
        const days = Math.floor(left / 86400000);
        el.textContent = `${days}d ${pad(Math.floor(left / 3600000) % 24)}h ${pad(Math.floor(left / 60000) % 60)}m ${pad(Math.floor(left / 1000) % 60)}s`;
    });
    if (countdowns.length) {
        tick();
        setInterval(tick, 1000);
    }
})();
