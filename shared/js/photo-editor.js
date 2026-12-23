// Profile photo in Account Settings (traveler site and Guild Portal): choose a picture, fit it into the circle, or remove it.
// The form sends profile_photo: "" keeps the saved photo, "remove" deletes it, anything else is the new 256x256 JPEG.
(() => {
    const field = document.querySelector(".profile-photo-field");
    if (!field) return;
    const [file, result] = field.querySelectorAll("input");
    const avatar = field.querySelector(".avatar-circle");
    const hint = field.querySelector(".profile-photo-hint");
    const rules = hint.textContent;
    const CIRCLE = .8; // width of the circle in the picture area, as in shared/css/profile.css

    const dialog = document.createElement("dialog");
    dialog.className = "photo-dialog";
    dialog.setAttribute("aria-labelledby", "photo-dialog-title");
    dialog.innerHTML = `
        <h2 id="photo-dialog-title">Adjust photo</h2>
        <p>Drag the photo to fit it in the circle.</p>
        <div class="photo-stage"><canvas width="640" height="640" tabindex="0" role="application" aria-label="Photo. The arrow keys move it."></canvas></div>
        <div class="photo-zoom">
            <button type="button" data-photo="smaller" aria-label="Zoom out">−</button>
            <input type="range" min="0" step="any" aria-label="Zoom">
            <button type="button" data-photo="larger" aria-label="Zoom in">+</button>
        </div>
        <div class="photo-dialog-actions">
            <button type="button" data-photo="reset">Reset</button>
            <button type="button" data-photo="cancel">Cancel</button>
            <button type="button" data-photo="use">Use photo</button>
        </div>`;
    document.body.append(dialog);
    const canvas = dialog.querySelector("canvas");
    const zoom = dialog.querySelector("input"); // each step of 1 doubles the size
    let view = null; // the picture in the dialog and its point in the middle of the circle: { image, x, y, zoom }
    let used = null; // the view on the form, so it can be adjusted again

    // Side of the chosen square, in pixels of the picture.
    const side = () => Math.min(view.image.width, view.image.height) / 2 ** zoom.valueAsNumber;
    // Draws the picture so that the chosen square is `size` wide, in the middle of the canvas.
    const paint = (canvas, size) => {
        const { image, x, y } = view;
        const context = canvas.getContext("2d");
        const scale = size / side();
        const place = [canvas.width / 2 - x * scale, canvas.height / 2 - y * scale, image.width * scale, image.height * scale];
        context.clearRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = "#fff"; // under see-through pictures
        context.fillRect(...place);
        context.imageSmoothingQuality = "high";
        context.drawImage(image, ...place);
    };
    // Moves the picture by pixels on the screen; the circle always stays filled.
    const move = (right = 0, down = 0) => {
        const half = side() / 2;
        const step = side() / (canvas.clientWidth * CIRCLE);
        view.x = Math.min(Math.max(view.x - right * step, half), view.image.width - half);
        view.y = Math.min(Math.max(view.y - down * step, half), view.image.height - half);
        paint(canvas, canvas.width * CIRCLE);
    };
    const resize = by => {
        zoom.valueAsNumber += by;
        move();
    };

    // The line under the buttons: what went wrong, what is left to do, or the rules.
    const tell = (error = "") => {
        hint.textContent = error || (result.value ? `Save profile to ${result.value === "remove" ? "remove the photo" : "keep the new photo"}.` : rules);
        hint.classList.toggle("wrong", !!error);
        hint.classList.toggle("unsaved", !error && !!result.value);
    };
    const open = next => {
        view = { ...next };
        zoom.max = Math.max(1.6, Math.log2(Math.min(view.image.width, view.image.height) / 256)); // any closer is blurred
        zoom.value = view.zoom;
        if (!dialog.open) dialog.showModal();
        move();
        tell();
    };
    const middle = image => ({ image, x: image.width / 2, y: image.height / 2, zoom: 0 });
    // A new file or the saved photo.
    const load = async source => {
        const image = await createImageBitmap(source).catch(() => null);
        if (image) open(middle(image));
        else tell("The photo could not be opened. Choose another one.");
    };
    const choose = picture => {
        if (!picture) return;
        if (file.accept.split(",").includes(picture.type) && picture.size <= 5 * 1024 * 1024) load(picture);
        else tell("Choose a JPEG, PNG, or WebP image up to 5 MB.");
    };

    if (result.value) tell(); // the form came back with an unsaved photo

    const actions = {
        choose: () => file.click(),
        adjust: () => used ? open(used) : load(avatar.querySelector("img")),
        remove() {
            used = null;
            result.value = "remove";
            avatar.textContent = avatar.dataset.initials;
            field.querySelector("button").focus(); // the Remove button is gone now
            tell();
        },
        smaller: () => resize(-.2),
        larger: () => resize(.2),
        reset: () => open(middle(view.image)),
        cancel: () => dialog.close(),
        use() {
            const small = Object.assign(document.createElement("canvas"), { width: 256, height: 256 });
            paint(small, 256);
            const photo = small.toDataURL("image/jpeg", .94);
            result.value = photo.length > 90000 ? small.toDataURL("image/jpeg", .82) : photo;
            avatar.replaceChildren(Object.assign(new Image(), { src: result.value, alt: "" }));
            used = { ...view, zoom: zoom.value };
            tell();
            dialog.close();
        }
    };
    for (const part of [field, dialog]) part.addEventListener("click", ({ target }) => actions[target.closest("[data-photo]")?.dataset.photo]?.());

    file.addEventListener("change", () => {
        choose(file.files[0]);
        file.value = ""; // the same file can be chosen again
    });
    field.addEventListener("dragover", event => event.preventDefault());
    field.addEventListener("drop", event => {
        event.preventDefault();
        choose(event.dataTransfer.files[0]);
    });
    // The Guild Portal resets its form each time the page opens and after saving.
    result.form.addEventListener("reset", () => {
        used = null;
        result.value = "";
        tell();
    });

    // One finger or the mouse moves the photo, two fingers also zoom it.
    const fingers = new Map();
    const spread = () => {
        const [a, b] = fingers.values();
        return b ? Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY) : 1;
    };
    canvas.addEventListener("pointerdown", event => {
        canvas.setPointerCapture(event.pointerId);
        fingers.set(event.pointerId, event);
    });
    canvas.addEventListener("pointermove", event => {
        const last = fingers.get(event.pointerId);
        if (!last) return;
        const before = spread();
        fingers.set(event.pointerId, event);
        zoom.valueAsNumber += Math.log2(spread() / before);
        move((event.clientX - last.clientX) / fingers.size, (event.clientY - last.clientY) / fingers.size);
    });
    canvas.addEventListener("lostpointercapture", event => fingers.delete(event.pointerId));
    canvas.addEventListener("wheel", event => {
        event.preventDefault();
        resize(-event.deltaY / 600);
    }, { passive: false });
    zoom.addEventListener("input", () => move());
    const arrows = { ArrowLeft: [-8, 0], ArrowRight: [8, 0], ArrowUp: [0, -8], ArrowDown: [0, 8] };
    canvas.addEventListener("keydown", event => {
        if (!arrows[event.key]) return;
        event.preventDefault();
        move(...arrows[event.key]);
    });
})();
