<?php
// Profile photo check for the Guild Portal and traveler Account Settings.
// The browser crops the photo to a 256x256 JPEG data URL.

// The cleaned data URL, or false when it is not a valid photo.
function cleanProfilePhoto(mixed $photo): string|false
{
    $prefix = 'data:image/jpeg;base64,';
    $bytes = is_string($photo) && strlen($photo) <= 90000 && str_starts_with($photo, $prefix)
        ? base64_decode(substr($photo, strlen($prefix)), true) : false;
    $size = $bytes ? @getimagesizefromstring($bytes) : false;
    return $size && $size[2] === IMAGETYPE_JPEG && $size[0] === 256 && $size[1] === 256 ? $prefix . base64_encode($bytes) : false;
}
