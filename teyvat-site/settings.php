<?php
// Account Settings for travelers, like the Guild Portal's: profile (name, mobile number) and password.
require __DIR__ . '/includes/page.php';

$customer = requireCustomer();
$id = (string) $customer['customer_id'];
$errors = [];
[$code, $number] = phoneParts($customer['phone']);
$values = ['full_name' => $customer['full_name'], 'phone_code' => $code, 'phone' => $number];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    if (postText('action') === 'profile') {
        $values = ['full_name' => capitalizeWords(postText('full_name')), 'phone_code' => postText('phoneCode') ?: '+63', 'phone' => postText('phone')];
        $phone = postedPhone();
        if ($nameError = fullNameError($values['full_name'])) $errors['full_name'] = $nameError;
        if ($phoneError = mobileNumberError($phone)) $errors['phone'] = $phoneError;
        if (!$errors) {
            departureQuery(db(), 'UPDATE customer_data SET customer_name = ?, customer_cell = ? WHERE customer_id = ?',
                [$values['full_name'], $phone ?: null, $id]);
            redirect('settings.php', 'Profile saved.');
        }
    } else {
        $oldHash = departureQuery(db(), 'SELECT password_hash FROM customer_data WHERE customer_id = ?', [$id])->fetchColumn() ?: null;
        $errors = checkPassword(postPassword('current_password'), $oldHash)
            ? newPasswordErrors() : ['current_password' => 'That is not your current password.'];
        if (!$errors) {
            $hash = hashPassword(postPassword('password'));
            departureQuery(db(), 'UPDATE customer_data SET password_hash = ? WHERE customer_id = ? AND password_hash = ?', [$hash, $id, $oldHash]);
            // This session stays signed in; any other session ends, because its credential no longer matches.
            session_regenerate_id(true);
            $_SESSION['customer_credential'] = hash('sha256', $hash);
            redirect('settings.php', 'Password changed.');
        }
    }
    http_response_code(422);
}

pageStart('Account Settings', 'Your account');
?>
<div class="account-columns">
    <section class="inquiry-dialog account-card" aria-labelledby="profile-heading">
        <form class="inquiry-panel" method="post" action="settings.php" novalidate>
            <header class="inquiry-header"><h2 id="profile-heading">Profile</h2><p>Your bookings and invoices use these details.</p></header>
            <?= csrfField() ?><input type="hidden" name="action" value="profile">
            <div class="inquiry-fields">
                <?= input('Full name', 'full_name', $values['full_name'], $errors, 'autocomplete="name" autocapitalize="words" data-capitalize maxlength="120" required', true) ?>
                <label class="wide">Email<input type="email" value="<?= e($customer['email']) ?>" readonly aria-describedby="email-note">
                    <span class="inquiry-hint" id="email-note">Your sign-in email cannot be changed here.</span></label>
                <div class="inquiry-field wide" data-phone-field data-label="Mobile number (optional)" data-code="<?= e($values['phone_code']) ?>"
                    data-number="<?= e($values['phone']) ?>" data-error="<?= e($errors['phone'] ?? '') ?>"></div>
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
</div>
<?php pageEnd();
