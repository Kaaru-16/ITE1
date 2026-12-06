// Account Settings photo: choose, crop to a 256x256 circle or remove, like guild-portal/js/account-settings.js.
(() => {
    const field = document.querySelector("[data-profile-photo]");
    if (!field) return;
    const input = field.querySelector("input[type=file]");
    const preview = field.querySelector(".traveler-avatar");
    const saved = preview.querySelector("img")?.src || "";
    const error = field.querySelector(".inquiry-field-error");
    const adjust = field.querySelector("[data-photo-adjust]");
    const remove = field.querySelector("[data-photo-remove]");
    const editor = field.querySelector(".profile-photo-editor");
    const canvas = editor.querySelector("canvas");
    const controls = [...editor.querySelectorAll("input[type=range]")];
    const [zoom, horizontal, vertical] = controls;
    let image = null;
    let request = 0;
    let removed = false;
    let cropped = false;

    const showEditor = open => {
        editor.hidden = !open;
        adjust.setAttribute("aria-expanded", String(open));
        adjust.textContent = open ? "Hide crop controls" : "Adjust photo";
    };
    const refresh = () => {
        const photo = !removed && saved;
        preview.replaceChildren(photo ? Object.assign(document.createElement("img"), { src: photo, alt: "" }) : preview.dataset.initials);
        adjust.hidden = remove.hidden = !photo && !image;
    };
    const clear = () => {
        request++;
        image?.close();
        image = null;
        cropped = false;
        showEditor(false);
    };
    // Keeps the square crop inside the image at every zoom level.
    const draw = () => {
        if (!image) return;
        const size = Math.min(image.width, image.height) / zoom.valueAsNumber;
        const context = canvas.getContext("2d", { alpha: false });
        context.fillStyle = "#fff";
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(image, (image.width - size) * horizontal.valueAsNumber / 100, (image.height - size) * vertical.valueAsNumber / 100,
            size, size, 0, 0, canvas.width, canvas.height);
    };
    const resetCrop = () => {
        controls.forEach(control => control.value = control.defaultValue);
        draw();
    };
    // A new file, or the saved photo (an <img>, since the page may not fetch data: URLs).
    const load = async (source, isNew) => {
        clear();
        const current = request;
        try {
            if (!isNew) await source.decode();
            const bitmap = await createImageBitmap(source);
            if (current !== request) return bitmap.close();
            image = bitmap;
            cropped = isNew;
            removed = false;
            error.textContent = "";
            resetCrop();
            showEditor(true);
        } catch {
            if (current !== request) return;
            input.value = "";
            error.textContent = "The photo could not be opened. Choose another image and try again.";
        }
        refresh();
    };

    input.addEventListener("change", () => {
        const file = input.files[0];
        if (!file) return;
        if (["image/jpeg", "image/png", "image/webp"].includes(file.type) && file.size <= 5 * 1024 * 1024) return load(file, true);
        input.value = "";
        clear();
        refresh();
        error.textContent = "Choose a JPEG, PNG, or WebP image up to 5 MB.";
    });
    adjust.addEventListener("click", () => {
        if (image) showEditor(editor.hidden);
        else if (saved) load(Object.assign(new Image(), { src: saved }), false);
    });
    remove.addEventListener("click", () => {
        removed = true;
        input.value = "";
        clear();
        refresh();
    });
    controls.forEach(control => control.addEventListener("input", () => {
        cropped = true;
        draw();
    }));
    editor.querySelector("[data-crop-reset]").addEventListener("click", resetCrop);
    refresh();

    // Sends the cropped photo, "remove", or nothing to keep the saved one.
    input.form.addEventListener("submit", () => {
        const photo = image && cropped ? canvas.toDataURL("image/jpeg", 0.94) : "";
        input.form.elements.profile_photo.value = photo.length > 90000 ? canvas.toDataURL("image/jpeg", 0.82) : photo || (removed ? "remove" : "");
    });
})();
