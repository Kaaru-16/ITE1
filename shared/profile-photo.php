<?php
// Profile photo for the Guild Portal and traveler Account Settings: the field, and the check of the photo it sends.
// The browser crops the photo to a 256x256 JPEG data URL (shared/js/photo-editor.js; the look is in shared/css/profile.css).

// $unsaved: the photo (or 'remove') sent with a form that comes back because of an error, so it is not lost.
// The Guild Portal's script fills in the photo, so it only passes the class.
function photoField(string $class, ?string $photo = null, string $initials = '', string $unsaved = '', ?string $error = null): string
{
    if ($unsaved) $photo = $unsaved === 'remove' ? null : $unsaved;
    [$photo, $initials, $unsaved] = array_map(static fn(?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES), [$photo, $initials, $unsaved]);
    $avatar = $photo ? '<img src="' . $photo . '" alt="">' : $initials;
    $hint = $error ?: 'JPEG, PNG, or WebP up to 5 MB.';
    $wrong = $error ? ' wrong' : '';
    return <<<HTML
        <div class="$class profile-photo-field" role="group" aria-labelledby="profile-photo-label">
            <label for="profile-photo" id="profile-photo-label">Profile photo</label>
            <div class="profile-photo-row">
                <span class="profile-photo-pick" data-photo="choose" aria-hidden="true">
                    <span class="avatar-circle" data-initials="$initials">$avatar</span>
                    <svg viewBox="0 0 24 24"><path d="M4 8h3.5L9 5.5h6L16.5 8H20v11H4z"/><circle cx="12" cy="13" r="3"/></svg>
                </span>
                <div>
                    <div class="profile-photo-actions">
                        <button type="button" data-photo="choose">Choose photo</button>
                        <button type="button" data-photo="adjust">Adjust</button>
                        <button type="button" data-photo="remove">Remove</button>
                    </div>
                    <p class="profile-photo-hint$wrong" role="status">$hint</p>
                </div>
            </div>
            <input id="profile-photo" type="file" accept="image/jpeg,image/png,image/webp" hidden>
            <input type="hidden" name="profile_photo" value="$unsaved">
        </div>
        HTML;
}

// The cleaned data URL, or false when it is not a valid photo.
function cleanProfilePhoto(mixed $photo): string|false
{
    $prefix = 'data:image/jpeg;base64,';
    $bytes = is_string($photo) && strlen($photo) <= 90000 && str_starts_with($photo, $prefix)
        ? base64_decode(substr($photo, strlen($prefix)), true) : false;
    $size = $bytes ? @getimagesizefromstring($bytes) : false;
    return $size && $size[2] === IMAGETYPE_JPEG && $size[0] === 256 && $size[1] === 256 ? $prefix . base64_encode($bytes) : false;
}
