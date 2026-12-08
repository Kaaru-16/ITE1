(() => {
    const trigger = document.querySelector("[data-inquiry-package]");
    // Rates come from the database through api/account.php, so Guild Portal price edits show here.
    const packages = {
        mondstadt: { name: "Mondstadt", days: 3, nights: 2 },
        liyue: { name: "Liyue", days: 4, nights: 3 },
        inazuma: { name: "Inazuma", days: 4, nights: 3 },
        sumeru: { name: "Sumeru", days: 3, nights: 2 },
        fontaine: { name: "Fontaine", days: 5, nights: 4 },
        natlan: { name: "Natlan", days: 4, nights: 3, activities: "Guided highlights and cultural stops" },
        snezhnaya: { name: "Snezhnaya", days: 5, nights: 4 },
    };
    if (!trigger || !window.HTMLDialogElement) return;

    const departure = trigger.dataset.departureId ? trigger.dataset : null;

    const page = new URL(window.location.href);
    const apiUrl = new URL("api/submit-inquiry.php", page);
    const paymentUrl = new URL(apiUrl);
    paymentUrl.searchParams.set("action", "payment_preference");
    const accountUrl = new URL("api/account.php", page);
    // Booking needs sign-in; api/account.php also gives the CSRF token and add-ons.
    let account = { signedIn: false, addons: {} };
    const money = new Intl.NumberFormat("en-PH", { maximumFractionDigits: 2 });
    const philippinesDate = new Intl.DateTimeFormat("en", {
        timeZone: "Asia/Manila", year: "numeric", month: "2-digit", day: "2-digit",
    });
    const dateLabel = new Intl.DateTimeFormat("en-PH", { dateStyle: "long", timeZone: "UTC" });
    const isoDate = /^\d{4}-\d{2}-\d{2}$/;
    const price = amount => Number.isFinite(amount) ? "PHP " + money.format(amount) : "—";
    const duration = pkg => pkg.days + " Days / " + pkg.nights + " Nights";
    const dialog = document.createElement("dialog");
    dialog.className = "inquiry-dialog";
    dialog.id = "booking-inquiry";
    dialog.innerHTML = `
        <form class="inquiry-panel" data-panel="form" novalidate>
            <button type="button" class="inquiry-close" data-close aria-label="Close inquiry">
                <img src="image/inquiry-close.svg" alt="">
            </button>
            <header class="inquiry-header">
                <h2 id="inquiry-title" tabindex="-1"></h2>
                <p>Share your plans and review a sample quote for your group.</p>
            </header>
            <section class="inquiry-summary" aria-label="Selected package and estimate">
                <div class="inquiry-summary-row">
                    <div>
                        <p class="inquiry-eyebrow">Selected package</p>
                        <h3 data-package-name></h3>
                    </div>
                    <button type="button" class="inquiry-change">Change package</button>
                </div>
                <div class="inquiry-summary-row">
                    <p data-duration></p>
                    <p><strong data-rate></strong> <span class="inquiry-muted">per person</span></p>
                </div>
                <p class="inquiry-muted" data-accommodation></p>
                <p class="inquiry-muted">Scheduled local transfers · <span data-activities></span></p>
                <div class="inquiry-addon-lines" data-addon-lines></div>
                <div class="inquiry-summary-row inquiry-estimate" aria-live="polite">
                    <p>Estimated package total <span data-estimate-count></span></p>
                    <strong data-total></strong>
                </div>
                <p class="inquiry-hint">Your itemized invoice is issued when you submit. The Director confirms seats and dates.</p>
            </section>
            <div class="inquiry-fields">
                <div class="inquiry-field">
                    <label for="inquiry-traveler">Lead Traveler Name *</label>
                    <input id="inquiry-traveler" name="traveler" autocomplete="name" placeholder="Enter full name" required>
                </div>
                <div class="inquiry-field">
                    <label for="inquiry-email">Personal Email Address *</label>
                    <input id="inquiry-email" name="email" type="email" autocomplete="email" placeholder="name@example.com" required>
                </div>
                <div class="inquiry-field inquiry-phone-field"></div>
                <div class="inquiry-field">
                    <label for="inquiry-date">Preferred Travel Date *</label>
                    <input id="inquiry-date" name="date" type="date" aria-describedby="inquiry-date-hint inquiry-return-date" required>
                    <p class="inquiry-hint" id="inquiry-date-hint">Choose tomorrow or later (Philippine time). Availability requires confirmation.</p>
                    <p class="inquiry-hint" id="inquiry-return-date" aria-live="polite" hidden></p>
                </div>
                <div class="inquiry-field">
                    <label for="inquiry-travelers">Number of Travelers *</label>
                    <input id="inquiry-travelers" name="travelers" type="number" min="1" max="1000000" step="1" required>
                </div>
                <div class="inquiry-field">
                    <label for="inquiry-requests">Special requests (optional)</label>
                    <textarea id="inquiry-requests" name="requests" rows="1" placeholder="Dietary needs, accessibility..."></textarea>
                </div>
                <fieldset class="inquiry-field inquiry-addons" data-addons hidden>
                    <legend>Optional add-ons</legend>
                </fieldset>
            </div>
            <p class="inquiry-hint">* Required fields. Your booking is saved to your traveler account, where you can track it in My Bookings.</p>
            <div class="inquiry-actions">
                <p class="inquiry-feedback" role="alert" data-submit-error></p>
                <button class="inquiry-primary" type="submit">Submit Inquiry</button>
            </div>
        </form>
        <section class="inquiry-panel inquiry-picker" data-panel="packages" hidden>
            <h2 id="inquiry-packages-title" tabindex="-1">Choose your nation</h2>
            <p class="inquiry-muted">Sample prices per person. Final quote requires review.</p>
            <div class="inquiry-options"></div>
            <button type="button" class="inquiry-keep">Keep current package</button>
        </section>
        <section class="inquiry-panel inquiry-received" data-panel="signin" hidden>
            <button type="button" class="inquiry-close" data-close aria-label="Close inquiry">
                <img src="image/inquiry-confirm-close.svg" alt="">
            </button>
            <h2 id="inquiry-signin-title" tabindex="-1">Sign in to book</h2>
            <p>Your bookings, invoices and passenger details are saved to your traveler account.</p>
            <div class="inquiry-payment-actions">
                <a class="inquiry-primary" data-account-page="login.php">Sign in</a>
                <a class="inquiry-secondary" data-account-page="register.php">Create account</a>
            </div>
        </section>
        <section class="inquiry-panel inquiry-received" data-panel="received" hidden>
            <button type="button" class="inquiry-close" data-close aria-label="Close inquiry">
                <img src="image/inquiry-confirm-close.svg" alt="">
            </button>
            <h2 id="inquiry-received-title" tabindex="-1">Booking received</h2>
            <p class="inquiry-status">Awaiting availability review</p>
            <p>Your booking was saved to your account. The Director confirms seats and dates.</p>
            <p class="inquiry-reference">Booking reference <strong data-booking-reference></strong></p>
            <p class="inquiry-reference">Invoice <strong data-invoice-number></strong></p>
            <div class="inquiry-summary">
                <h3 data-receipt-package></h3>
                <p data-review-details></p>
                <div class="inquiry-addon-lines" data-receipt-lines></div>
                <strong class="inquiry-review-total" data-receipt-total></strong>
                <p class="inquiry-muted" data-receipt-due></p>
            </div>
            <a class="inquiry-change" data-booking-link href="bookings.php">View booking &amp; add passengers</a>
            <section class="inquiry-payment" aria-labelledby="inquiry-payment-heading" hidden>
                <h3 id="inquiry-payment-heading">Payment preference</h3>
                <p class="inquiry-muted">Request payment instructions after availability is confirmed, or save your inquiry and pay later.</p>
                <div class="inquiry-payment-actions">
                    <button type="button" class="inquiry-primary" data-payment-choice="instructions" aria-pressed="false">Request payment instructions</button>
                    <button type="button" class="inquiry-secondary" data-payment-choice="later" aria-pressed="false">Pay later</button>
                </div>
                <form class="inquiry-payment-method" hidden>
                    <label for="inquiry-payment-method">Preferred payment method</label>
                    <div class="inquiry-payment-actions">
                        <select id="inquiry-payment-method" name="method" required>
                            <option value="">Choose a method</option>
                        </select>
                        <button type="submit" class="inquiry-secondary">Save payment method</button>
                    </div>
                </form>
                <p class="inquiry-payment-notice" role="status"></p>
            </section>
            <details class="inquiry-review">
                <summary>Review inquiry details</summary>
                <dl>
                    <div><dt>Lead traveler</dt><dd data-submitted="traveler"></dd></div>
                    <div><dt>Email</dt><dd data-submitted="email"></dd></div>
                    <div><dt>Phone</dt><dd data-submitted="phone"></dd></div>
                    <div><dt>Special requests</dt><dd data-submitted="requests"></dd></div>
                </dl>
            </details>
        </section>`;

    const form = dialog.querySelector("form");
    const packageOptions = dialog.querySelector(".inquiry-options");
    const panels = [...dialog.querySelectorAll("[data-panel]")];
    const count = form.elements.travelers;
    const date = form.elements.date;
    const returnDateHint = form.querySelector("#inquiry-return-date");
    const email = form.elements.email;
    emailField.suggest(email); // "Did you mean ...?" hint
    // Mobile number field (js/phone-field.js).
    const mobile = phoneField(form.querySelector(".inquiry-phone-field"),
        { id: "inquiry-phone", label: "Mobile Number", boundary: form, showError: showFieldError });
    const { phone, code: phoneCode } = mobile;
    const changePackageButton = dialog.querySelector(".inquiry-change");
    const submitButton = form.querySelector('button[type="submit"]');
    const submitError = form.querySelector("[data-submit-error]");
    const fieldErrors = new Map();
    const encoder = new TextEncoder();
    const receipt = dialog.querySelector('[data-panel="received"]');
    const paymentPanel = receipt.querySelector(".inquiry-payment");
    const paymentNotice = paymentPanel.querySelector("[role=status]");
    const paymentChoices = [...paymentPanel.querySelectorAll("[data-payment-choice]")];
    const paymentMethodForm = paymentPanel.querySelector("form");
    const paymentMethod = paymentMethodForm.elements.method;
    const saveMethod = paymentMethodForm.querySelector("button");
    const addonsField = form.querySelector("[data-addons]");
    const addonList = form.querySelector("[data-addon-lines]");
    let bookingId = "";
    let savedPaymentMethod = "";
    let savingPayment = false;
    const review = receipt.querySelector(".inquiry-review");
    const reviewFields = Object.fromEntries(
        [...review.querySelectorAll("[data-submitted]")].map(field => [field.dataset.submitted, field])
    );
    let selected = trigger.dataset.inquiryPackage;
    let submitting = false;
    let savedWhileClosed = false;

    if (departure) {
        changePackageButton.hidden = true;
        date.readOnly = true;
        form.querySelector('label[for="inquiry-date"]').textContent = "Scheduled departure date";
        form.querySelector("#inquiry-date-hint").textContent = "This date is set by the scheduled departure.";
        count.max = departure.departureSlots;
        form.querySelector(".inquiry-summary .inquiry-hint").textContent =
            departure.departureCode + " · " + price(Number(departure.departureDownpayment)) +
            " down payment per traveler. Seats are confirmed after staff review.";
    }

    // Sign-in links come back with the dialog open.
    const returnPage = new URL(page);
    returnPage.searchParams.set("booking", "open");
    for (const link of dialog.querySelectorAll("[data-account-page]")) {
        link.href = link.dataset.accountPage + "?next=" + encodeURIComponent(returnPage.pathname.split("/").pop() + returnPage.search);
    }

    for (const field of form.querySelectorAll(".inquiry-fields :is(input, textarea)")) {
        const error = document.createElement("p");
        error.id = "inquiry-error-" + field.name;
        error.className = "inquiry-field-error";
        const description = field.getAttribute("aria-describedby");
        field.setAttribute("aria-describedby", description ? description + " " + error.id : error.id);
        field.closest(".inquiry-field").append(error);
        fieldErrors.set(field, error);
    }
    for (const [id, pkg] of Object.entries(packages)) {
        const button = document.createElement("button");
        button.type = "button";
        button.dataset.package = id;
        button.innerHTML = `
            <span><b>${pkg.name}</b><small>${duration(pkg)}</small></span>
            <strong>${price(pkg.rate)}</strong>`;
        packageOptions.append(button);
    }

    function summaryRow(label, value) {
        const row = document.createElement("div");
        row.className = "inquiry-summary-row";
        row.append(Object.assign(document.createElement("p"), { textContent: label }),
            Object.assign(document.createElement("strong"), { textContent: value }));
        return row;
    }

    function renderAddons() {
        for (const [code, addon] of Object.entries(account.addons || {})) {
            const label = document.createElement("label");
            const box = Object.assign(document.createElement("input"), { type: "checkbox", name: "addons", value: code });
            box.addEventListener("change", updateEstimate);
            label.append(box, `${addon.label} · ${price(Number(addon.price))} per ${addon.per}`);
            addonsField.append(label);
        }
        addonsField.hidden = !addonsField.querySelector("input");
    }

    // Chosen add-ons as [label, amount]; the server checks the prices.
    function addonLines(travelers) {
        return [...form.querySelectorAll('[name="addons"]:checked')].map(box => {
            const addon = account.addons[box.value];
            const quantity = addon.per === "traveler" ? travelers : 1;
            return [`${addon.label} × ${quantity}`, quantity * Number(addon.price)];
        });
    }

    function updateEstimate() {
        const travelers = count.valueAsNumber;
        const validCount = count.validity.valid && Number.isFinite(travelers * packages[selected].rate);
        const group = travelers + (travelers === 1 ? " traveler" : " travelers");
        form.querySelector("[data-estimate-count]").textContent = validCount ? "· " + group : "";
        const extras = validCount ? addonLines(travelers) : [];
        addonList.replaceChildren(...extras.map(([label, amount]) => summaryRow(label, price(amount))));
        const total = validCount
            ? price(extras.reduce((sum, [, amount]) => sum + amount, travelers * packages[selected].rate)) : "—";
        for (const element of dialog.querySelectorAll("[data-total]")) element.textContent = total;
        return group;
    }

    function selectPackage(id) {
        selected = id;
        const pkg = packages[id];
        dialog.querySelector("#inquiry-title").textContent = pkg.name + " Booking Inquiry";
        for (const element of dialog.querySelectorAll("[data-package-name]")) element.textContent = pkg.name;
        form.querySelector("[data-duration]").textContent = departure
            ? departure.departureDate + " to " + departure.departureEnd : duration(pkg);
        form.querySelector("[data-rate]").textContent = price(pkg.rate);
        form.querySelector("[data-accommodation]").textContent = pkg.nights + " nights of accommodation";
        form.querySelector("[data-activities]").textContent = pkg.activities || "Guided activities";
        packageOptions.querySelectorAll("button").forEach(button => {
            button.setAttribute("aria-pressed", String(button.dataset.package === id));
        });
        updateEstimate();
        updateReturnDate();
    }

    function showPanel(name, focusTarget) {
        mobile.close();
        if (name !== "form" && phone.hasAttribute("data-rejected-input")) validateField(phone);
        const panel = panels.find(element => element.dataset.panel === name);
        const heading = panel.querySelector("h2");
        panels.forEach(element => { element.hidden = element !== panel; });
        dialog.dataset.view = name;
        dialog.setAttribute("aria-labelledby", heading.id);
        const wasOpen = dialog.open;
        if (!wasOpen) dialog.showModal();
        panel.scrollTop = 0;
        (focusTarget || heading).focus({ preventScroll: true });
        (wasOpen ? panel : dialog).dispatchEvent(new Event("ui:open", { bubbles: true }));
    }

    function updateDateMinimum() {
        const parts = Object.fromEntries(philippinesDate.formatToParts(new Date()).map(part => [part.type, part.value]));
        date.min = addTravelDays(parts.year + "-" + parts.month + "-" + parts.day, 1);
    }

    function addTravelDays(value, days) {
        const scheduledDate = new Date(value + "T00:00:00Z");
        scheduledDate.setUTCDate(scheduledDate.getUTCDate() + days);
        return scheduledDate.toISOString().split("T")[0];
    }

    function estimatedReturnDate() {
        if (!isoDate.test(date.value) || !date.valueAsDate || date.value < date.min) return null;
        return departure ? departure.departureEnd : addTravelDays(date.value, packages[selected].days - 1);
    }

    function updateReturnDate() {
        const value = estimatedReturnDate();
        returnDateHint.hidden = !value;
        returnDateHint.textContent = value
            ? (departure ? "Scheduled return: " : "Estimated return: ") + dateLabel.format(new Date(value + "T00:00:00Z"))
            : "";
    }

    function showFieldError(field, message) {
        delete field.dataset.rejectedInput;
        if (message) field.setAttribute("aria-invalid", "true");
        else field.removeAttribute("aria-invalid");
        fieldErrors.get(field).textContent = message;
        return !message;
    }

    function emailError(value) {
        if (!value) return "Enter your email address.";
        const [name, domain] = value.split("@");
        if (value.length > 254 || name.length > 64) return "Enter a shorter email address.";
        if (email.validity.typeMismatch || !domain?.includes(".") || emailField.invalidDots(name)) {
            return "Enter a complete email address, such as name@example.com.";
        }
        return emailField.schoolDomain.test(domain) ? "Use a personal email address. School email addresses are not accepted." : "";
    }

    function fieldError(field) {
        const value = field.value.trim();
        if (field.name === "traveler") {
            if (!value) return "Enter the lead traveler’s name.";
            if (/\p{N}/u.test(value)) return "Enter a name without numbers.";
            if (encoder.encode(value).length > 120) return "Enter a shorter name.";
        }
        if (field === phoneCode || field === phone) return mobile.check(field);
        if (field === date && value) {
            if (!isoDate.test(value)) return "Enter a valid travel date.";
            if (value < date.min) return "Choose tomorrow or a later date (Philippine time).";
        }
        if (field === count && departure && field.validity.rangeOverflow) {
            return "Only " + departure.departureSlots + " seats are available for this departure.";
        }
        if (field === email) return emailError(value) || field.validationMessage;
        if (field.name === "requests" && encoder.encode(value).length > 65535) return "Shorten your special requests.";
        return field.validationMessage;
    }

    function validateField(field) {
        return showFieldError(field, fieldError(field));
    }

    function focusInvalidField() {
        form.querySelector('[aria-invalid="true"]')?.focus();
    }

    async function loadAccount() {
        try {
            const response = await fetch(accountUrl, { cache: "no-store", signal: AbortSignal.timeout(8000) });
            if (response.ok) account = { addons: {}, ...await response.json() };
        } catch {
            // Keep the signed-out state; the sign-in panel explains what to do.
        }
        if (!addonsField.querySelector("input")) renderAddons();
        showRates();
        return account.signedIn;
    }

    // A scheduled departure keeps its own rate; the page price box keeps its text if a rate is missing.
    function showRates() {
        for (const [id, pkg] of Object.entries(packages)) pkg.rate = account.rates?.[id];
        if (departure) packages[trigger.dataset.inquiryPackage].rate = Number(departure.departureRate);
        for (const button of packageOptions.querySelectorAll("[data-package]")) {
            button.querySelector("strong").textContent = price(packages[button.dataset.package].rate);
        }
        for (const element of document.querySelectorAll("[data-package-price]")) {
            const rate = packages[element.dataset.packagePrice]?.rate;
            if (Number.isFinite(rate)) element.textContent = price(rate);
        }
    }

    async function openInquiry() {
        trigger.focus();
        if (savedWhileClosed) {
            savedWhileClosed = false;
            showPanel("received");
            return;
        }
        if (submitting) {
            showPanel("form");
            return;
        }
        if (!await loadAccount()) {
            showPanel("signin");
            return;
        }
        form.reset();
        form.elements.traveler.value = account.name || "";
        email.value = account.email || "";
        form.elements.traveler.readOnly = email.readOnly = true; // billed to the signed-in account
        submitError.textContent = "";
        mobile.refresh();
        updateDateMinimum();
        if (departure) date.value = departure.departureDate;
        selectPackage(trigger.dataset.inquiryPackage);
        showPanel("form");
    }

    trigger.addEventListener("click", openInquiry);
    changePackageButton.addEventListener("click", () => showPanel("packages"));
    packageOptions.addEventListener("click", event => {
        const button = event.target.closest("[data-package]");
        if (!button) return;
        selectPackage(button.dataset.package);
        showPanel("form", changePackageButton);
    });
    dialog.querySelector(".inquiry-keep").addEventListener("click", () => showPanel("form", changePackageButton));
    dialog.querySelectorAll("[data-close]").forEach(button => {
        button.addEventListener("click", () => dialog.close());
    });
    dialog.addEventListener("cancel", event => {
        if (dialog.dataset.view !== "packages") return;
        event.preventDefault();
        showPanel("form", changePackageButton);
    });
    dialog.addEventListener("close", () => {
        if (dialog.open) return;
        mobile.close();
        if (!submitting) form.reset();
        if (!savedWhileClosed) {
            Object.values(reviewFields).forEach(field => { field.textContent = ""; });
        }
        trigger.focus({ preventScroll: true });
    });
    count.addEventListener("input", updateEstimate);
    date.addEventListener("focus", updateDateMinimum);
    date.addEventListener("input", updateReturnDate);
    form.addEventListener("reset", () => {
        returnDateHint.hidden = true;
        returnDateHint.textContent = "";
        for (const field of fieldErrors.keys()) showFieldError(field, "");
    });
    // Phone inputs check themselves (js/phone-field.js).
    const ownField = field => fieldErrors.has(field) && field !== phone && field !== phoneCode;
    form.addEventListener("input", event => {
        const field = event.target;
        if (ownField(field) && ((field.name === "traveler" && field.value) || field.hasAttribute("aria-invalid"))) validateField(field);
    });
    form.addEventListener("focusout", event => {
        const field = event.target;
        if (!ownField(field)) return;
        if (field.hasAttribute("data-rejected-input") ||
            (!field.hasAttribute("aria-invalid") && (field.value || field.validity.badInput))) {
            validateField(field);
        }
    });
    function showPaymentNotice(message, error = false) {
        paymentNotice.textContent = message;
        paymentNotice.classList.toggle("is-error", error);
    }

    function updatePaymentControls() {
        for (const choice of paymentChoices) choice.disabled = savingPayment;
        paymentMethod.disabled = savingPayment;
        saveMethod.disabled = savingPayment || !paymentMethod.value || paymentMethod.value === savedPaymentMethod;
    }

    function postJson(url, data, timeout) {
        return fetch(url, {
            method: "POST",
            headers: { "Content-Type": "application/json", "X-CSRF-Token": account.csrf || "" },
            body: JSON.stringify(data),
            signal: timeout ? AbortSignal.timeout(timeout) : undefined
        });
    }

    async function savePaymentPreference(preference, method) {
        const order = bookingId;
        if (!order || savingPayment) return;
        savingPayment = true;
        updatePaymentControls();
        showPaymentNotice("Saving your payment preference…");
        let focusMethod = false;
        try {
            const response = await postJson(paymentUrl, { order, preference, method }, 15000);
            const result = await response.json();
            if (order !== bookingId) return;
            if (!response.ok || !result.success) {
                showPaymentNotice(result.message || "We could not save your payment preference. Try again.", true);
                return;
            }
            for (const choice of paymentChoices) {
                choice.setAttribute("aria-pressed", String(choice.dataset.paymentChoice === preference));
            }
            if (preference === "later") {
                paymentMethodForm.hidden = true;
                savedPaymentMethod = "";
                paymentMethod.value = "";
                showPaymentNotice("Pay later selected. Keep your booking reference for follow-up.");
            } else {
                focusMethod = paymentMethodForm.hidden;
                if (method) savedPaymentMethod = method;
                paymentMethod.replaceChildren(new Option("Choose a method", ""));
                for (const [value, label] of Object.entries(result.methods)) paymentMethod.add(new Option(label, value));
                paymentMethod.value = savedPaymentMethod;
                paymentMethodForm.hidden = false;
                showPaymentNotice(savedPaymentMethod
                    ? `${result.methods[savedPaymentMethod]} selected. Staff can send instructions after reviewing availability.`
                    : "Request saved. Choose how you’d prefer to pay after availability is confirmed.");
            }
        } catch {
            if (order === bookingId) showPaymentNotice("We could not save your payment preference. Try again.", true);
        } finally {
            if (order === bookingId) {
                savingPayment = false;
                updatePaymentControls();
                if (focusMethod && dialog.open) paymentMethod.focus();
            }
        }
    }
    for (const button of paymentChoices) {
        button.addEventListener("click", () => savePaymentPreference(button.dataset.paymentChoice));
    }
    paymentMethod.addEventListener("change", updatePaymentControls);
    paymentMethodForm.addEventListener("submit", event => {
        event.preventDefault();
        savePaymentPreference("instructions", paymentMethod.value);
    });
    form.addEventListener("submit", async event => {
        event.preventDefault();
        if (submitting || !dialog.open || dialog.dataset.view !== "form") return;

        mobile.prepare();
        updateDateMinimum();
        submitError.textContent = "";
        const allFieldsValid = [...fieldErrors.keys()].map(validateField).every(Boolean);
        if (!allFieldsValid) {
            focusInvalidField();
            return;
        }

        // Capture the exact submission before the request so the receipt reflects what was sent.
        const formData = {
            traveler: form.elements.traveler.value.trim(),
            email: email.value.trim(),
            phone: mobile.value(),
            package: selected,
            date: date.value,
            travelers: count.valueAsNumber,
            requests: form.elements.requests.value.trim(),
            addons: [...form.querySelectorAll('[name="addons"]:checked')].map(box => box.value)
        };
        if (departure) formData.departure = departure.departureId;
        const pkg = packages[formData.package];
        const group = updateEstimate();
        const startLabel = dateLabel.format(date.valueAsDate);
        const returnEstimate = estimatedReturnDate();

        submitting = true;
        changePackageButton.disabled = true;
        submitButton.disabled = true;
        submitButton.textContent = "Submitting...";

        try {
            const response = await postJson(apiUrl, formData);
            let result;

            try {
                result = await response.json();
            } catch {
                if (response.status >= 500) {
                    throw new Error("The booking server is unavailable. Please try again later.");
                }
                throw new Error("The booking service returned an unexpected response. Open the site through a PHP server such as XAMPP Apache and try again.");
            }

            if (!response.ok || !result?.success) {
                if (response.status === 401 && result?.signIn) {
                    showPanel("signin");
                    return;
                }
                if (response.status === 422 && result?.errors) {
                    let unhandledError = false;
                    for (const [name, message] of Object.entries(result.errors)) {
                        const field = form.elements.namedItem(name);
                        if (fieldErrors.has(field)) showFieldError(field, message);
                        else unhandledError = true;
                    }
                    if (dialog.open) focusInvalidField();
                    if (!unhandledError) return;
                }
                throw new Error(result?.message || "Unable to submit inquiry.");
            }

            receipt.querySelector("[data-booking-reference]").textContent = result.id ?? "Unavailable";
            receipt.querySelector("[data-invoice-number]").textContent = result.invoice_no;
            receipt.querySelector("[data-booking-link]").href = "booking.php?ref=" + encodeURIComponent(result.id);
            bookingId = String(result.id);
            paymentPanel.hidden = false;
            paymentMethodForm.hidden = true;
            paymentMethod.value = "";
            savedPaymentMethod = "";
            savingPayment = false;
            updatePaymentControls();
            showPaymentNotice("");
            for (const choice of paymentChoices) {
                choice.setAttribute("aria-pressed", "false");
            }
            receipt.querySelector("[data-receipt-package]").textContent = pkg.name;
            const returnDate = result.return_date || returnEstimate;
            const returnLabel = returnDate
                ? " · " + (departure ? "Return " : "Estimated return ") + dateLabel.format(new Date(returnDate + "T00:00:00Z"))
                : "";
            receipt.querySelector("[data-review-details]").textContent = group + " · Depart " + startLabel + returnLabel;
            receipt.querySelector("[data-receipt-lines]").replaceChildren(...result.lines.map(line =>
                summaryRow(`${line.description} × ${line.quantity}`, price(Number(line.amount)))));
            receipt.querySelector("[data-receipt-total]").textContent = "Total " + price(Number(result.total));
            receipt.querySelector("[data-receipt-due]").textContent = "Payment due by " +
                dateLabel.format(new Date(result.due_date + "T00:00:00Z")) + ". Track the balance and add passengers in My Bookings.";
            Object.entries(reviewFields).forEach(([name, field]) => {
                field.textContent = formData[name] || "Not provided";
            });
            review.open = false;
            form.reset();
            if (dialog.open) {
                showPanel("received");
            } else {
                savedWhileClosed = true;
            }
        } catch (error) {
            submitError.textContent = error instanceof TypeError
                ? "Could not reach the booking service. Check your connection and try again."
                : error.message;
        } finally {
            submitting = false;
            changePackageButton.disabled = false;
            submitButton.disabled = false;
            submitButton.textContent = "Submit Inquiry";
        }
    });

    document.body.append(dialog);
    trigger.hidden = false;
    loadAccount();
    if (page.searchParams.get("booking") === "open") {
        page.searchParams.delete("booking");
        window.history.replaceState(window.history.state, "", page);
        openInquiry();
    }
})();