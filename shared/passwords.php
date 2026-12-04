<?php
// Passwords for travelers and staff: bcrypt storage with a fixed cost on every PHP version, and the show/hide button.
// Bcrypt reads at most 72 bytes and rejects NUL bytes, so passwords are checked for both first.

const TEYVAT_BCRYPT_COST = 12;
// Verified when no account matches, so sign-in takes the same time whether or not the email exists.
const TEYVAT_DUMMY_HASH = '$2y$12$2iq7cWkuN8.9osx9dWTA4uf9mJw5uF0hHU45dwz2koKphcaMaEX.m';

function bcryptSafe(string $password): bool
{
    return strlen($password) <= 72 && !str_contains($password, "\0");
}

function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => TEYVAT_BCRYPT_COST]);
}

function checkPassword(string $password, ?string $hash): bool
{
    $matches = password_verify($password, $hash ?? TEYVAT_DUMMY_HASH);
    return $hash !== null && $matches && bcryptSafe($password);
}

/** Show/hide button for a password input; each site's script toggles the input named in aria-controls. */
function passwordVisibilityButton(string $inputId): string
{
    return '<button class="password-toggle" type="button" aria-controls="' . htmlspecialchars($inputId, ENT_QUOTES)
        . '" aria-label="Show password" title="Show password"><svg aria-hidden="true" viewBox="0 0 24 24">'
        . '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/>'
        . '<path class="eye-slash" d="m4 4 16 16"/></svg></button>';
}
