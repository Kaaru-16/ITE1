<?php
// Account Settings: profile, photo, password and account deletion.
require __DIR__ . '/includes/page.php';
require_once dirname(__DIR__) . '/shared/profile-photo.php';

$customer = requireCustomer();
$id = (string) $customer['customer_id'];
$errors = [];
[$code, $number] = phoneParts($customer['phone']);
$values = ['full_name' => $customer['full_name'], 'phone_code' => $code, 'phone' => $number];
$deleteBlocker = $customer['delete_after'] ? null : accountDeletionBlocker(customerBookings(db(), $id));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    if (postText('action') === 'profile') {
        $values = ['full_name' => capitalizeWords(postText('full_name')), 'phone_code' => postText('phoneCode') ?: '+63', 'phone' => postText('phone')];
        $phone = postedPhone();
        if ($nameError = fullNameError($values['full_name'])) $errors['full_name'] = $nameError;
        if ($phoneError = mobileNumberError($phone)) $errors['phone'] = $phoneError;
        // A new mobile number (or removing it) needs the code emailed to this account (js/account.js, api/verify-email.php).
        $phoneChanged = preg_replace('/\D/', '', $phone) !== preg_replace('/\D/', '', (string) $customer['phone']);
        if ($phoneChanged && !$phoneError && !emailVerified($customer['email'])) {
            $errors['phone'] = 'Confirm the new number with the code we email you.';
        }
        // '' keeps the photo, 'remove' deletes it, anything else is a new cropped photo (js/profile-photo.js).
        $photo = postText('profile_photo');
        $newPhoto = $photo === 'remove' ? null : cleanProfilePhoto($photo);
        if ($photo !== '' && $newPhoto === false) $errors['profile_photo'] = 'Choose a valid profile photo and try again.';
        if (!$errors) {
            $photoSql = $photo === '' ? '' : ', profile_photo = ?';
            departureQuery(db(), "UPDATE customer_data SET customer_name = ?, customer_cell = ?$photoSql WHERE customer_id = ?",
                [$values['full_name'], $phone ?: null, ...($photo === '' ? [] : [$newPhoto]), $id]);
            unset($_SESSION['verified_email']); // the next change needs a new code
            redirect('settings.php', 'Profile saved.');
        }
    } elseif (postText('action') === 'keep_account') {
        departureQuery(db(), 'UPDATE customer_data SET delete_after = NULL WHERE customer_id = ?', [$id]);
        redirect('settings.php', 'Account deletion cancelled. Your account stays open.');
    } elseif (postText('action') === 'delete_account') {
        $hash = departureQuery(db(), 'SELECT password_hash FROM customer_data WHERE customer_id = ?', [$id])->fetchColumn() ?: null;
        if (!checkPassword(postPassword('delete_password'), $hash)) $errors['delete_password'] = 'That is not your current password.';
        elseif ($deleteBlocker) $errors['delete_password'] = $deleteBlocker;
        if (!$errors) {
            departureQuery(db(), 'UPDATE customer_data SET delete_after = NOW() + INTERVAL ' . ACCOUNT_DELETION_DAYS . ' DAY WHERE customer_id = ?', [$id]);
            $when = deletionDateLabel(departureQuery(db(), 'SELECT delete_after FROM customer_data WHERE customer_id = ?', [$id])->fetchColumn());
            sendDeletionNotice($customer, $when);
            redirect('settings.php', 'Account deletion scheduled. We emailed you the date.');
        }
    } else {
        $oldHash = departureQuery(db(), 'SELECT password_hash FROM customer_data WHERE customer_id = ?', [$id])->fetchColumn() ?: null;
        $errors = checkPassword(postPassword('current_password'), $oldHash)
            ? newPasswordErrors() : ['current_password' => 'That is not your current password.'];
        if (!$errors) {
            $hash = hashPassword(postPassword('password'));
            departureQuery(db(), 'UPDATE customer_data SET password_hash = ? WHERE customer_id = ? AND password_hash = ?', [$hash, $id, $oldHash]);
            // Keeps this session; other sessions are signed out.
            session_regenerate_id(true);
            $_SESSION['customer_credential'] = hash('sha256', $hash);
            redirect('settings.php', 'Password changed.');
        }
    }
    http_response_code(422);
}

pageStart('Account Settings', 'Your profile, contact details and password.', scripts: ['profile-photo']);
?>
<div class="account-columns account-settings">
    <section class="inquiry-dialog account-card" aria-labelledby="profile-heading">
        <form class="inquiry-panel" method="post" action="settings.php" novalidate>
            <header class="inquiry-header"><h2 id="profile-heading">Profile</h2><p>Your bookings and invoices use these details.</p></header>
            <?= csrfField() ?><input type="hidden" name="action" value="profile">
            <div class="inquiry-fields">
                <?= input('Full name', 'full_name', $values['full_name'], $errors, 'autocomplete="name" autocapitalize="words" data-capitalize maxlength="120" required', true) ?>
                <label class="wide">Email<input type="email" value="<?= e($customer['email']) ?>" readonly aria-describedby="email-note">
                    <span class="inquiry-hint" id="email-note">Your sign-in email cannot be changed here.</span></label>
                <div class="inquiry-field wide profile-photo-field" data-profile-photo>
                    <label for="profile-photo">Profile photo</label>
                    <div class="profile-photo-row">
                        <span class="avatar-circle" data-initials="<?= e(initials($customer['full_name'])) ?>" aria-hidden="true"><?= $customer['profile_photo']
                            ? '<img src="' . e($customer['profile_photo']) . '" alt="">' : e(initials($customer['full_name'])) ?></span>
                        <input id="profile-photo" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-photo-hint profile_photo-error">
                    </div>
                    <p class="profile-photo-hint" id="profile-photo-hint">JPEG, PNG, or WebP up to 5 MB.</p>
                    <span class="inquiry-field-error" id="profile_photo-error"><?= e($errors['profile_photo'] ?? '') ?></span>
                    <div class="profile-photo-actions">
                        <button type="button" data-photo-adjust aria-controls="profile-photo-editor" aria-expanded="false" hidden>Adjust photo</button>
                        <button type="button" data-photo-remove hidden>Remove photo</button>
                    </div>
                    <fieldset class="profile-photo-editor" id="profile-photo-editor" hidden>
                        <legend>Adjust photo</legend>
                        <canvas width="256" height="256" role="img" aria-label="Circular profile photo preview"></canvas>
                        <div class="profile-crop-controls">
                            <label for="profile-crop-zoom">Zoom</label>
                            <input id="profile-crop-zoom" type="range" min="1" max="3" step="0.05" value="1">
                            <label for="profile-crop-x">Horizontal position</label>
                            <input id="profile-crop-x" type="range" min="0" max="100" value="50">
                            <label for="profile-crop-y">Vertical position</label>
                            <input id="profile-crop-y" type="range" min="0" max="100" value="50">
                            <button type="button" data-crop-reset>Reset crop</button>
                        </div>
                    </fieldset>
                    <input type="hidden" name="profile_photo">
                </div>
                <div class="inquiry-field wide" data-phone-field data-label="Mobile number (optional)" data-code="<?= e($values['phone_code']) ?>"
                    data-number="<?= e($values['phone']) ?>" data-error="<?= e($errors['phone'] ?? '') ?>"></div>
                <?php // Shown once the number is changed: the code goes to the account's email. ?>
                <div class="inquiry-field wide" data-email-verify data-verify-phone data-current-phone="<?= e(preg_replace('/\D/', '', (string) $customer['phone'])) ?>" data-verified="<?= emailVerified($customer['email']) ? e($customer['email']) : '' ?>"
                    data-verified-text="Change confirmed. Save profile to keep the new number." hidden>
                    <label for="phone-confirm">Confirm the change</label>
                    <span class="account-inline">
                        <input type="email" id="phone-confirm" value="<?= e($customer['email']) ?>" readonly>
                        <button class="inquiry-secondary" type="button" data-send-code>Send code</button>
                    </span>
                    <span class="inquiry-hint" role="status" data-email-status>We will email a 6-digit code to confirm the new mobile number.</span>
                    <span class="inquiry-field-error" id="phone-confirm-error"></span>
                </div>
                <?= codeBoxes('Verification code') ?>
            </div>
            <div class="inquiry-actions"><button class="inquiry-primary" type="submit">Save profile</button></div>
        </form>
    </section>
    <section class="inquiry-dialog account-card" aria-labelledby="password-heading">
        <form class="inquiry-panel" method="post" action="settings.php" novalidate>
            <header class="inquiry-header"><h2 id="password-heading">Change password</h2><p>Other devices signed in to this account will be signed out.</p></header>
            <?= csrfField() ?><input type="hidden" name="action" value="password">
            <input type="email" value="<?= e($customer['email']) ?>" autocomplete="username" hidden>
            <div class="inquiry-fields">
                <?= passwordInput('Current password', 'current_password', $errors, 'autocomplete="current-password" maxlength="72" required') ?>
                <?= passwordInput('New password', 'password', $errors, 'autocomplete="new-password" maxlength="72" required') ?>
                <?= passwordInput('Confirm new password', 'confirm_password', $errors, 'autocomplete="new-password" maxlength="72" required') ?>
            </div>
            <div class="inquiry-actions"><button class="inquiry-primary" type="submit">Change password</button></div>
        </form>
    </section>
    <section class="inquiry-dialog account-card" aria-labelledby="delete-heading">
        <form class="inquiry-panel" method="post" action="settings.php" novalidate<?= $customer['delete_after'] ? '' : ' data-confirm="delete-confirm"' ?>>
            <header class="inquiry-header"><h2 id="delete-heading">Delete account</h2>
                <p>Your account, bookings and payment records are deleted <?= ACCOUNT_DELETION_DAYS ?> days after you confirm. You can keep the account until then.</p></header>
            <?= csrfField() ?>
<?php if ($customer['delete_after']): ?>
            <input type="hidden" name="action" value="keep_account">
            <p class="inquiry-status" role="status">Your account will be deleted on <?= e(deletionDateLabel($customer['delete_after'])) ?>.</p>
            <div class="inquiry-actions"><button class="inquiry-primary" type="submit">Keep my account</button></div>
<?php elseif ($deleteBlocker): ?>
            <p class="inquiry-status" role="status"><?= e($deleteBlocker) ?></p>
<?php else: ?>
            <input type="hidden" name="action" value="delete_account">
            <input type="email" value="<?= e($customer['email']) ?>" autocomplete="username" hidden>
            <div class="inquiry-fields">
                <?= passwordInput('Current password', 'delete_password', $errors, 'autocomplete="current-password" maxlength="72" required') ?>
            </div>
            <div class="inquiry-actions"><button class="inquiry-secondary account-danger" type="submit">Delete account</button></div>
<?php endif; ?>
        </form>
    </section>
</div>
<dialog class="inquiry-dialog account-confirm" id="delete-confirm" aria-labelledby="delete-confirm-heading">
    <div class="inquiry-panel">
        <header class="inquiry-header"><h2 id="delete-confirm-heading">Do you want to continue?</h2>
            <p>Your account, bookings and payment records will be deleted in <?= ACCOUNT_DELETION_DAYS ?> days. We will email you, and you can keep the account by signing in before then.</p></header>
        <div class="inquiry-actions">
            <button class="inquiry-secondary" type="button" value="cancel" autofocus>Cancel</button>
            <button class="inquiry-secondary account-danger" type="button" value="confirm">Continue</button>
        </div>
    </div>
</dialog>
<?php pageEnd();
