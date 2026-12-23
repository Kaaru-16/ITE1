const byId = id => document.getElementById(id);

// The photo, or the initials of the name. The photo field shows the initials again when its photo is removed (shared/js/photo-editor.js).
export function paintAvatar(target, name, photo) {
    target.dataset.initials = name.trim().split(/\s+/u).slice(0, 2).map(word => Array.from(word)[0]).join('').toUpperCase();
    target.replaceChildren(photo ? Object.assign(new Image(), { src: photo, alt: '' }) : target.dataset.initials);
}

export function bindProfileForms({ getUser, updateUser, post, showMessage }) {
    const form = byId('profileForm');
    const nameInput = byId('profileName');
    const avatar = form.querySelector('.avatar-circle');

    function resetProfileForms() {
        const user = getUser();
        form.reset();
        byId('passwordForm').reset();
        nameInput.value = user.name;
        byId('profileEmail').value = user.email;
        byId('passwordUsername').value = user.email;
        paintAvatar(avatar, user.name, user.profile_photo);
        showMessage('profileMessage');
        showMessage('passwordMessage');
    }

    nameInput.addEventListener('input', () => {
        if (!avatar.querySelector('img')) paintAvatar(avatar, nameInput.value);
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('[type="submit"]');
        const photo = form.elements.profile_photo.value;
        const payload = { name: nameInput.value };
        if (photo) payload.profile_photo = photo === 'remove' ? null : photo;
        button.disabled = true;
        const result = await post('update_profile', payload);
        button.disabled = false;
        if (result.success) {
            updateUser(result.user);
            resetProfileForms();
        }
        showMessage('profileMessage', result.success ? 'Profile saved.' : (result.error || 'The profile could not be saved.'), result.success);
    });

    const passwordForm = byId('passwordForm');
    passwordForm.addEventListener('submit', async event => {
        event.preventDefault();
        const button = passwordForm.querySelector('[type="submit"]');
        button.disabled = true;
        const result = await post('change_password', {
            current_password: byId('currentPassword').value,
            new_password: byId('newPassword').value,
            confirm_password: byId('confirmPassword').value
        });
        button.disabled = false;
        if (result.success) {
            passwordForm.reset();
            byId('passwordUsername').value = getUser().email;
        }
        showMessage('passwordMessage', result.success ? 'Password changed.' : (result.error || 'The password could not be changed.'), result.success);
    });

    return resetProfileForms;
}