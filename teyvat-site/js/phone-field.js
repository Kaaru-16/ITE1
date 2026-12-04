// Mobile number field shared by the booking dialog and the sign-up page: a calling code with a searchable flag list,
// per-code digit rules from data/phone-lengths.json (the server checks the same file) and as-you-type formatting.
// phoneField(container, options) fills the container and returns { code, phone, check, report, refresh, prepare, value, close }.
window.phoneField = (() => {
    const site = new URL("..", document.currentScript.src);
    const listFormat = new Intl.ListFormat("en", { type: "disjunction" });
    const countryNames = new Intl.DisplayNames(["en"], { type: "region" });
    const countriesByCode = new Map([["63", ["PH"]]]);
    const fields = new Set();
    let rules = null;
    let rulesError = "Loading mobile number rules…";
    let loading = false;
    const digitsOf = value => value.replace(/\D/g, "");

    // libphonenumber and the digit rules load once, for every field on the page.
    function loadRules() {
        if (loading) return;
        loading = true;
        const formatter = document.createElement("script");
        formatter.src = new URL("js/vendor/libphonenumber-1.13.15/libphonenumber-min.js", site);
        formatter.addEventListener("load", () => {
            countriesByCode.clear();
            for (const country of window.libphonenumber.getCountries()) {
                const code = window.libphonenumber.getCountryCallingCode(country);
                if (!countriesByCode.has(code)) countriesByCode.set(code, []);
                countriesByCode.get(code).push(country);
            }
            fields.forEach(field => field.formatterLoaded());
        });
        document.head.append(formatter);
        fetch(new URL("data/phone-lengths.json?v=2", site), { cache: "no-cache", signal: AbortSignal.timeout(5000) })
            .then(response => {
                if (!response.ok) throw new Error("Phone metadata unavailable");
                return response.json();
            })
            .then(data => {
                const list = Object.entries(data.callingCodes).map(([code, rule]) => {
                    if (!Array.isArray(rule.lengths) || !rule.lengths.length ||
                        typeof rule.firstDigits !== "string" || typeof rule.pattern !== "string") {
                        throw new Error("Invalid mobile number rules");
                    }
                    return [code, { ...rule, pattern: new RegExp("^(?:" + rule.pattern + ")$") }];
                });
                if (!list.length) throw new Error("Mobile number rules are empty");
                rules = Object.fromEntries(list);
                fields.forEach(field => field.rulesLoaded());
            })
            .catch(() => {
                rulesError = "Mobile number rules couldn’t load. Leave the number blank to continue, or reload the page to try again.";
                fields.forEach(field => field.rulesLoaded());
            });
    }

    function paintFlag(element, country) {
        // Twemoji artwork by Twitter, Inc. and contributors, CC BY 4.0 (shared/licenses/Twemoji-CC-BY-4.0.txt).
        element.dataset.country = country || "";
        if (!country) return;
        element.style.setProperty("--flag-column", country.charCodeAt(0) - 65);
        element.style.setProperty("--flag-row", country.charCodeAt(1) - 65);
    }

    function singleCountry(code) {
        const countries = countriesByCode.get(code);
        return countries?.length === 1 ? countries[0] : null;
    }

    function allowedLengthMessage(lengths) {
        return (lengths.length === 1 ? "Enter exactly " : "Enter ") + listFormat.format(lengths.map(String)) + " digits.";
    }

    // options: id, label, code ("+63"), number, error (from the server), boundary (scrolling box that clips the list),
    // showError(input, message) when the host form shows field errors itself; otherwise the field shows its own.
    return function phoneField(container, { id = "phone", label = "Mobile number", code: startCode = "+63", number = "",
        error = "", boundary = null, showError = null } = {}) {
        container.innerHTML = `
            <label for="${id}"></label>
            <div class="inquiry-phone-controls">
                <div class="inquiry-code-picker">
                    <span class="inquiry-code-flag" aria-hidden="true"></span>
                    <input name="phoneCode" type="text" inputmode="numeric" role="combobox"
                        aria-label="Country or territory calling code" aria-autocomplete="list"
                        aria-controls="${id}-calling-codes" aria-expanded="false"
                        autocomplete="off" title="Enter a supported dialing code, such as +63.">
                    <button type="button" class="inquiry-code-toggle" tabindex="-1" aria-label="Toggle dialing codes"></button>
                    <ul id="${id}-calling-codes" class="inquiry-code-list" role="listbox" aria-label="Dialing codes" hidden></ul>
                </div>
                <input id="${id}" name="phone" type="tel" inputmode="numeric" pattern="[0-9 ]+" autocomplete="tel-national" placeholder="Mobile number" aria-describedby="${id}-hint" readonly>
            </div>
            <p class="inquiry-hint" id="${id}-hint"></p>`;
        container.querySelector("label").textContent = label;
        const picker = container.querySelector(".inquiry-code-picker");
        const flag = picker.querySelector(".inquiry-code-flag");
        const toggle = picker.querySelector(".inquiry-code-toggle");
        const list = picker.querySelector(".inquiry-code-list");
        const code = picker.querySelector("input");
        const phone = container.querySelector(`#${id}`);
        const hint = container.querySelector(`#${id}-hint`);
        code.defaultValue = startCode;
        phone.defaultValue = number;
        let chosenRegion = null;
        let query = "";
        let previousDigits = digitsOf(number);

        // Without a host form handler, the field shows its own errors under the inputs and checks them on submit.
        const standalone = !showError;
        if (standalone) {
            const errors = new Map([code, phone].map(input => {
                const element = Object.assign(document.createElement("p"), { id: input.name + "-error", className: "inquiry-field-error" });
                input.setAttribute("aria-describedby", ((input.getAttribute("aria-describedby") || "") + " " + element.id).trim());
                container.append(element);
                return [input, element];
            }));
            showError = (input, message) => {
                delete input.dataset.rejectedInput;
                if (message) input.setAttribute("aria-invalid", "true");
                else input.removeAttribute("aria-invalid");
                errors.get(input).textContent = message;
                return !message;
            };
        }

        const callingCode = () => code.value.replace(/^\+/, "");
        const rule = () => rules && Object.hasOwn(rules, callingCode()) ? rules[callingCode()] : null;
        const entryHint = () => rules ? "Choose a supported calling code to enter a mobile number." : rulesError;
        const limitMessage = max => max ? "Enter up to " + max + " digits." : entryHint();

        function inferRegion(digits) {
            if (!digits || !rule()?.lengths.includes(digits.length)) return null;
            const parsed = window.libphonenumber?.parsePhoneNumberFromString("+" + callingCode() + digits);
            return parsed?.countryCallingCode === callingCode() && parsed.isValid() ? parsed.country : null;
        }

        function updateFlag() {
            const selected = chosenRegion?.code === callingCode() ? chosenRegion.country : null;
            paintFlag(flag, selected || singleCountry(callingCode()) || inferRegion(digitsOf(phone.value)));
        }

        function formatNumber() {
            const digits = digitsOf(phone.value);
            updateFlag();
            let formatted = digits;
            const AsYouType = window.libphonenumber?.AsYouType;
            if (digits && AsYouType && rule()) {
                const prefix = "+" + callingCode();
                const international = new AsYouType().input(prefix + digits);
                if (international.startsWith(prefix)) {
                    const national = international.slice(prefix.length).replace(/\D+/g, " ").trim();
                    if (digitsOf(national) === digits) formatted = national;
                }
            }
            if (formatted === phone.value) return;
            let remaining = digitsOf(phone.value.slice(0, phone.selectionStart)).length;
            phone.value = formatted;
            let caret = 0;
            while (caret < formatted.length && remaining > 0) {
                if (formatted[caret] !== " ") remaining--;
                caret++;
            }
            if (document.activeElement === phone) phone.setSelectionRange(caret, caret);
        }

        function resize() {
            picker.style.setProperty("--calling-code-length", Math.min(4, Math.max(2, code.value.length)));
            updateFlag();
        }

        function updateHint() {
            const lengths = rule()?.lengths;
            phone.readOnly = !lengths && !phone.value;
            phone.placeholder = callingCode() === "63" ? "917 123 4567" : "Mobile number";
            formatNumber();
            if (!lengths) {
                hint.textContent = entryHint();
                return;
            }
            const allowed = listFormat.format(lengths.map(String));
            hint.textContent = lengths.length === 1
                ? "Enter exactly " + allowed + " digits after +" + callingCode() + "."
                : "Maximum " + lengths.at(-1) + " digits after +" + callingCode() + ". Allowed lengths are " + allowed + " digits.";
            if (callingCode() === "63") hint.textContent += " Start with " + listFormat.format([...rule().firstDigits]);
        }

        function mobileError(value) {
            const current = rule();
            if (!current) return entryHint();
            const digits = digitsOf(value);
            const prefix = callingCode();
            if (digits.length > current.lengths.at(-1)) return limitMessage(current.lengths.at(-1));
            if (prefix === "63" && digits.startsWith("0")) return "Omit the leading 0 after +63.";
            if (digits && !current.firstDigits.includes(digits[0])) {
                return "Mobile numbers after +" + prefix + " must start with " + listFormat.format([...current.firstDigits]) + ".";
            }
            if (!current.lengths.includes(digits.length)) return allowedLengthMessage(current.lengths);
            if (!current.pattern.test(digits)) return "Enter a valid mobile number for this calling code.";
            const country = inferRegion(digits);
            if (chosenRegion?.code === prefix && country && country !== chosenRegion.country) {
                return "This number belongs to " + countryNames.of(country) + ". Select its flag or check the number.";
            }
            return "";
        }

        /** The error message for the code or number input, or "" when it is valid. */
        function check(input) {
            if (input === code) return phone.value && !code.validity.valid ? "Enter a supported dialing code, such as +63." : "";
            const value = phone.value.trim();
            return value ? mobileError(value) || phone.validationMessage : "";
        }

        const report = input => showError(input, check(input));

        function reject(message) {
            showError(phone, message);
            phone.dataset.rejectedInput = "";
        }

        function blocksInsertion(insertedDigits) {
            if (!insertedDigits) return false;
            const max = rule()?.lengths.at(-1);
            const existing = digitsOf(phone.value).length;
            const replaced = digitsOf(phone.value.slice(phone.selectionStart, phone.selectionEnd)).length;
            const nextLength = existing - replaced + insertedDigits;
            if (max && (nextLength <= max || nextLength < existing)) return false;
            reject(limitMessage(max));
            return true;
        }

        function position() {
            if (list.hidden) return;
            const field = picker.getBoundingClientRect();
            const bounds = boundary?.getBoundingClientRect();
            const viewport = window.visualViewport;
            const viewportTop = viewport?.offsetTop ?? 0;
            const viewportBottom = viewportTop + (viewport?.height ?? window.innerHeight);
            const visibleTop = Math.max(bounds?.top ?? viewportTop, viewportTop);
            const visibleBottom = Math.min(bounds?.bottom ?? viewportBottom, viewportBottom);
            if (field.bottom <= visibleTop || field.top >= visibleBottom) {
                close();
                return;
            }
            const above = field.top - visibleTop;
            const below = visibleBottom - field.bottom;
            const openAbove = below < Math.min(list.scrollHeight + 2, 192) + 8 && above > below;
            list.classList.toggle("opens-above", openAbove);
            list.style.maxHeight = Math.max(0, Math.min(192, (openAbove ? above : below) - 8)) + "px";
        }

        function close() {
            list.hidden = true;
            code.setAttribute("aria-expanded", "false");
            code.removeAttribute("aria-activedescendant");
        }

        function showCodes(text) {
            const wasOpen = !list.hidden;
            query = text;
            const digits = text.replace(/^\+/, "");
            const entries = Object.keys(rules || {}).filter(prefix => prefix.startsWith(digits))
                .flatMap(prefix => (countriesByCode.get(prefix) || []).map(country => {
                    const option = document.createElement("li");
                    option.id = id + "-code-" + prefix + "-" + country;
                    option.dataset.code = prefix;
                    option.dataset.country = country;
                    option.setAttribute("role", "option");
                    option.setAttribute("aria-selected", "false");
                    const optionFlag = document.createElement("span");
                    optionFlag.className = "inquiry-code-flag";
                    optionFlag.setAttribute("aria-hidden", "true");
                    paintFlag(optionFlag, country);
                    option.append(optionFlag, "+" + prefix + " · " + countryNames.of(country));
                    return option;
                }));
            close();
            list.replaceChildren(...entries);
            if (!entries.length) return;
            list.hidden = false;
            list.scrollTop = 0;
            code.setAttribute("aria-expanded", "true");
            position();
            if (!wasOpen && !list.hidden) list.dispatchEvent(new Event("ui:open", { bubbles: true }));
        }

        function choose(option) {
            close();
            code.focus({ preventScroll: true });
            chosenRegion = { code: option.dataset.code, country: option.dataset.country };
            code.value = "+" + option.dataset.code;
            code.setSelectionRange(code.value.length, code.value.length);
            resize();
            updateHint();
            if (code.hasAttribute("aria-invalid")) report(code);
            if (phone.value) report(phone);
        }

        function formatCode() {
            if (/^[0-9]+$/.test(code.value)) code.value = "+" + code.value;
            resize();
        }

        function handleCodeKeys(event) {
            if (event.key === "Escape" && !list.hidden) {
                event.preventDefault();
                close();
                return;
            }
            const active = list.hidden ? null : list.querySelector('[aria-selected="true"]');
            if (event.key === "Enter" && !list.hidden) {
                event.preventDefault();
                if (active) choose(active);
                else {
                    close();
                    formatCode();
                }
                return;
            }
            if (event.key !== "ArrowDown" && event.key !== "ArrowUp") return;
            event.preventDefault();
            if (list.hidden) showCodes("");
            const down = event.key === "ArrowDown";
            const next = active
                ? (down ? active.nextElementSibling : active.previousElementSibling)
                : (down ? list.firstElementChild : list.lastElementChild);
            if (!next) return;
            active?.setAttribute("aria-selected", "false");
            next.setAttribute("aria-selected", "true");
            code.setAttribute("aria-activedescendant", next.id);
            // Scroll the list without moving the page or dialog underneath it.
            const top = next.offsetTop;
            const bottom = top + next.offsetHeight;
            if (top < list.scrollTop) list.scrollTop = top;
            else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
        }

        /** Gets the field ready for a new entry (booking dialog opened). */
        function refresh() {
            code.required = false;
            resize();
            updateHint();
        }

        /** Before submitting: the code is required once a number is typed. */
        function prepare() {
            code.required = phone.value !== "";
            formatCode();
        }

        code.addEventListener("focus", () => code.select());
        code.addEventListener("input", () => {
            chosenRegion = null;
            resize();
            updateHint();
            showCodes(code.value);
            if (code.hasAttribute("aria-invalid")) report(code);
            if (phone.value) report(phone);
        });
        code.addEventListener("change", formatCode);
        code.addEventListener("keydown", handleCodeKeys);
        picker.addEventListener("focusout", event => {
            if (!picker.contains(event.relatedTarget)) close();
        });
        toggle.addEventListener("mousedown", event => event.preventDefault());
        toggle.addEventListener("click", () => {
            code.focus();
            if (list.hidden) showCodes("");
            else close();
        });
        list.addEventListener("mousedown", event => {
            if (event.target.closest('[role="option"]')) event.preventDefault();
        });
        list.addEventListener("click", event => {
            const option = event.target.closest('[role="option"]');
            if (option) choose(option);
        });
        (boundary || window).addEventListener("scroll", position, { passive: true });
        window.addEventListener("resize", position);
        window.visualViewport?.addEventListener("resize", position);
        phone.addEventListener("beforeinput", event => {
            if (!event.cancelable) return;
            if (event.data && blocksInsertion(digitsOf(event.data).length)) {
                event.preventDefault();
                return;
            }
            const caret = phone.selectionStart;
            if (caret !== phone.selectionEnd) return;
            // Delete the adjacent digit when the caret is beside an inserted space.
            if (event.inputType === "deleteContentBackward" && phone.value[caret - 1] === " ") {
                phone.setSelectionRange(caret - 2, caret);
            } else if (event.inputType === "deleteContentForward" && phone.value[caret] === " ") {
                phone.setSelectionRange(caret, caret + 2);
            }
        });
        phone.addEventListener("paste", event => {
            if (!event.clipboardData) return;
            event.preventDefault();
            const digits = digitsOf(event.clipboardData.getData("text"));
            if (!digits || blocksInsertion(digits.length)) return;
            phone.setRangeText(digits, phone.selectionStart, phone.selectionEnd, "end");
            phone.dispatchEvent(new Event("input", { bubbles: true }));
        });
        phone.addEventListener("input", () => {
            const digits = digitsOf(phone.value);
            const current = rule();
            const max = current?.lengths.at(-1);
            // Some input methods and autofill bypass the cancellable beforeinput event.
            if (digits.length > (max ?? 0) && digits.length > previousDigits.length) {
                phone.value = previousDigits;
                phone.setSelectionRange(phone.value.length, phone.value.length);
                formatNumber();
                reject(limitMessage(max));
                return;
            }
            previousDigits = digits;
            formatNumber();
            code.required = phone.value !== "";
            if (!max && !phone.value) phone.readOnly = true;
            // Check while typing once the number is wrong at its start, full length, or already marked invalid.
            if (phone.hasAttribute("aria-invalid") ||
                (digits && current && (!current.firstDigits.includes(digits[0]) || digits.length >= max))) {
                report(phone);
            }
            if (code.hasAttribute("aria-invalid")) report(code);
        });
        for (const input of [code, phone]) {
            input.addEventListener("focusout", () => {
                if (input.hasAttribute("data-rejected-input") || (!input.hasAttribute("aria-invalid") && input.value)) report(input);
            });
        }
        const form = container.closest("form");
        form?.addEventListener("reset", () => {
            chosenRegion = null;
            previousDigits = "";
        });
        if (standalone) {
            form?.addEventListener("submit", event => {
                prepare();
                const invalid = [code, phone].filter(input => !report(input));
                if (!invalid.length) return;
                event.preventDefault();
                invalid[0].focus();
            });
        }

        const field = {
            code, phone, check, report, refresh, prepare, close,
            /** The full number to save, such as "+639171234567", or "" when none was entered. */
            value: () => phone.value ? code.value + digitsOf(phone.value) : "",
            formatterLoaded() {
                formatNumber();
                if (!list.hidden) showCodes(query);
            },
            rulesLoaded() {
                if (rules) code.pattern = "\\+?(?:" + Object.keys(rules).join("|") + ")";
                updateHint();
                if (phone.value || phone.hasAttribute("aria-invalid")) report(phone);
            },
        };
        fields.add(field);
        loadRules();
        code.value = startCode;
        phone.value = number;
        refresh();
        if (error) showError(phone, error);
        return field;
    };
})();
