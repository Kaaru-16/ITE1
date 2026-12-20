// Account pages: password toggle, phone field, email codes, delete confirmation, profile menu and countdowns.
(() => {
    // Opened as a file or on another port: reload it from XAMPP.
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

    // Sign-up draft: typed values (never passwords) survive a refresh, in this tab only.
    const draftForm = document.querySelector("form[data-draft]");
    const draftKey = `teyvat-draft:${location.pathname}`;
    const draft = JSON.parse(sessionStorage.getItem(draftKey) || "{}");
    const saveDraft = changes => draftForm && sessionStorage.setItem(draftKey, JSON.stringify(Object.assign(draft, changes)));
    if (draftForm) {
        // Sign-up has both fields; password reset only the email.
        const fields = ["full_name", "email"].map(name => draftForm.elements[name]).filter(Boolean);
        // Values the server sent back (after a failed submit) win over the draft.
        fields.forEach(field => field.value ||= draft[field.name] ?? "");
        draftForm.addEventListener("input", () => saveDraft(Object.fromEntries(fields.map(field => [field.name, field.value]))));
        // On the document, so this runs after the email check, which can still stop the submit.
        document.addEventListener("submit", event => event.target === draftForm && !event.defaultPrevented && sessionStorage.removeItem(draftKey));
    }

    // Mobile number field (js/phone-field.js).
    document.querySelectorAll("[data-phone-field]").forEach(field => window.phoneField(field, field.dataset));

    // Capitalize each word while typing.
    document.querySelectorAll("input[data-capitalize]").forEach(input => input.addEventListener("input", () => {
        const caret = input.selectionStart;
        input.value = input.value.replace(/(^|[\s'-])(\p{Ll})/gu, (match, before, letter) => before + letter.toUpperCase());
        input.setSelectionRange(caret, caret);
    }));

    // Email codes (api/verify-email.php): sign-up and password reset (data-purpose="reset") verify the email;
    // Account Settings ([data-verify-phone]) confirms a new mobile number with a code sent to the account's email.
    const verify = document.querySelector("[data-email-verify]");
    if (verify) {
        const email = verify.querySelector("input");
        const form = email.form;
        const phoneMode = "verifyPhone" in verify.dataset;
        const verifiedText = verify.dataset.verifiedText || "Email verified.";
        const send = verify.querySelector("[data-send-code]");
        const status = verify.querySelector("[data-email-status]");
        const emailError = verify.querySelector(".inquiry-field-error");
        const codeField = document.querySelector("[data-code-field]");
        const boxes = [...codeField.querySelectorAll("input")];
        const codeError = codeField.querySelector(".inquiry-field-error");
        const intro = status.textContent;
        let verified = verify.dataset.verified;
        let checking = false;
        let wait = 0;
        let timer;

        const address = () => email.value.trim().toLowerCase();
        const isVerified = () => verified !== "" && verified === address();
        // Settings: the code is needed only while the number differs from the saved one ("" when removed).
        const phoneDigits = () => {
            const number = form.elements.phone?.value.replace(/\D/g, "");
            return number ? form.elements.phoneCode.value.replace(/\D/g, "") + number : "";
        };
        const needed = () => !phoneMode || phoneDigits() !== verify.dataset.currentPhone;
        const showError = (input, box, message) => {
            box.textContent = message;
            if (!message) return input.removeAttribute("aria-invalid");
            input.setAttribute("aria-invalid", "true");
            input.setAttribute("aria-describedby", box.id);
        };
        // Code boxes: "ok" turns them green, "bad" red.
        const code = () => boxes.map(box => box.value).join("");
        const markCode = (state = "", message = "") => {
            boxes.forEach(box => {
                box.dataset.state = state;
                box.readOnly = state === "ok";
            });
            showError(boxes[0], codeError, message);
            if (state !== "bad") boxes[0].removeAttribute("aria-invalid"); // the message can stay while they retype
            saveDraft({ code: code(), codeFor: address() });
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
            headers: { "Content-Type": "application/json", "X-CSRF-Token": form.elements.csrf.value },
            body: JSON.stringify({ ...body, email: address(), purpose: verify.dataset.purpose }),
        }).then(response => response.json()).catch(() => ({ message: "Could not reach the server. Check your connection and try again." }));

        if (!email.readOnly) window.emailField.suggest(email, email.parentElement);
        if (phoneMode) {
            const showVerify = () => {
                verify.hidden = !needed();
                if (verify.hidden) codeField.hidden = true;
            };
            ["input", "change"].forEach(type => form.addEventListener(type, showVerify));
            showVerify();
        }
        email.addEventListener("input", () => {
            // A new address needs a new code.
            clearInterval(timer);
            wait = 0;
            codeField.hidden = true;
            showError(email, emailError, "");
            setStatus(isVerified() ? verifiedText : intro, isVerified());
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
                boxes.forEach(box => box.value = "");
                markCode();
                showError(email, emailError, "");
                setStatus(reply.message);
                boxes[0].focus();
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
        // The code is checked as soon as all 6 digits are in.
        const check = async () => {
            if (checking || !/^\d{6}$/.test(code())) return;
            checking = true;
            const reply = await post({ action: "confirm", code: code() });
            checking = false;
            if (!reply.success) {
                // Wrong code: the digits clear for the next attempt.
                boxes.forEach(box => box.value = "");
                markCode("bad", reply.message);
                if (!reply.newCode) return boxes[0].focus();
                // Code used up: the boxes stay locked until Resend code sends a new one.
                boxes.forEach(box => box.readOnly = true);
                return document.activeElement.blur();
            }
            verified = address();
            markCode("ok");
            document.activeElement.blur(); // show the green, not the focus ring
            showError(email, emailError, "");
            setStatus(verifiedText, true);
            render();
        };
        boxes.forEach((box, i) => {
            box.addEventListener("focus", () => box.select());
            // Typing or pasting fills this box and the ones after it.
            box.addEventListener("input", () => {
                const digits = box.value.replace(/\D/g, "").slice(0, boxes.length - i);
                box.value = "";
                [...digits].forEach((digit, n) => boxes[i + n].value = digit);
                boxes[Math.min(i + digits.length, boxes.length - 1)].focus();
                markCode("", codeError.textContent); // the red clears; "attempts left" stays
                check();
            });
            box.addEventListener("keydown", event => {
                const move = { ArrowLeft: -1, ArrowRight: 1, Backspace: box.value ? 0 : -1 }[event.key];
                if (event.key === "Enter") event.preventDefault();
                if (!move || box.readOnly || !boxes[i + move]) return;
                event.preventDefault();
                if (event.key === "Backspace") boxes[i + move].value = "";
                boxes[i + move].focus();
            });
        });
        form.addEventListener("submit", event => {
            if (isVerified() || !needed()) return;
            event.preventDefault();
            showError(email, emailError, phoneMode ? "Confirm the new number: send a code, then enter it below."
                : "Verify this email: send a code, then enter it below.");
            (codeField.hidden ? send : boxes[0]).focus();
        });
        // After a refresh: show the code boxes again for the address the code was sent to.
        if (draft.codeFor && draft.codeFor === address()) {
            codeField.hidden = false;
            [...(draft.code ?? "")].forEach((digit, i) => boxes[i] && (boxes[i].value = digit));
            markCode(isVerified() ? "ok" : "");
        }
        setStatus(isVerified() ? verifiedText : status.textContent, isVerified());
        render();
    }

    // Account deletion: ask "Do you want to continue?" before the form is sent.
    document.querySelectorAll("form[data-confirm]").forEach(form => {
        const dialog = document.getElementById(form.dataset.confirm);
        let confirmed = false;
        form.addEventListener("submit", event => {
            if (confirmed) return;
            event.preventDefault();
            dialog.showModal();
        });
        dialog.addEventListener("click", event => {
            const choice = event.target.closest("button")?.value;
            if (!choice && event.target !== dialog) return; // a click on the backdrop cancels
            dialog.close();
            if (choice !== "confirm") return;
            confirmed = true;
            form.requestSubmit();
        });
    });

    // Profile icon menu, like the Guild Portal's.
    const icon = paths => `<svg aria-hidden="true" viewBox="0 0 24 24">${paths}</svg>`;
    const travelerPages = [
        ["bookings.php", "My Bookings", icon('<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4m8-4v4M4 10h16m-12 4h4m-4 3h7"/>')],
        ["departures.php", "Tour departures", icon('<path d="M4 4h16v16H4zM4 9h16m-11 4h6m-6 3h4"/>')],
        ["settings.php", "Account Settings", icon('<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>')],
    ];
    function travelerMenu(link, name, csrf, photo) {
        const menu = Object.assign(document.createElement("div"), { className: "traveler-menu" });
        // Appearance switch (js/theme.js) where the page has one.
        const appearance = window.themeSwitch ? `<span>Appearance</span>
                    <button class="theme-switch" type="button" aria-label="Switch color theme">
                        <span class="sun-icon"><img src="../shared/image/portal-sun.svg" alt=""></span>
                        <span class="moon-icon"><img src="../shared/image/portal-moon.svg" alt=""></span>
                    </button>` : "";
        menu.innerHTML = `<div class="traveler-box profile-menu">
            <button class="sidebar-trigger" type="button" aria-expanded="false" aria-controls="traveler-panel"><span class="avatar-circle" aria-hidden="true"></span></button>
            <div class="sidebar-menu" id="traveler-panel" hidden>
                <div class="sidebar-identity"><strong></strong><span>Traveler</span></div>
                <nav class="sidebar-links" aria-label="Your account"></nav>
                <div class="sidebar-footer">${appearance}
                    <form method="post" action="logout.php"><input type="hidden" name="csrf">
                        <button class="sidebar-link" type="submit">${icon('<path d="M11 4H5v16h6m-2-8h12m-4-4 4 4-4 4"/>')}Sign out</button></form>
                </div>
            </div></div>`;
        const box = menu.firstElementChild;
        const trigger = menu.querySelector(".sidebar-trigger");
        const panel = menu.querySelector(".sidebar-menu");
        const avatar = menu.querySelector(".avatar-circle");
        if (photo) avatar.append(Object.assign(document.createElement("img"), { src: photo, alt: "" }));
        else avatar.textContent = name.trim().split(/\s+/u).slice(0, 2).map(word => Array.from(word)[0]).join("").toUpperCase();
        menu.querySelector(".sidebar-identity strong").textContent = name;
        menu.querySelector("[name=csrf]").value = csrf;
        const here = location.pathname.split("/").pop();
        menu.querySelector("nav").append(...travelerPages.map(([href, label, svg]) => {
            const page = Object.assign(document.createElement("a"), { className: "sidebar-link", href, innerHTML: svg });
            page.append(label);
            if (href === here) page.setAttribute("aria-current", "page");
            return page;
        }));
        if (appearance) window.themeSwitch(menu.querySelector(".theme-switch"));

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
        travelerMenu(accountLink, accountLink.dataset.name, accountLink.dataset.csrf, accountLink.dataset.photo);
    } else if (accountLink) {
        fetch(new URL("api/account.php", document.baseURI), { cache: "no-store" })
            .then(response => response.ok ? response.json() : null)
            .then(account => account?.signedIn && travelerMenu(accountLink, account.name, account.csrf, account.photo))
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
