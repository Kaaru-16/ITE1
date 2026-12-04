<?php
// Traveler account registration.
require __DIR__ . '/includes/page.php';

rememberNext();
if (currentCustomer()) redirect(takeNext());
$errors = [];
$values = ['full_name' => capitalizeWords(postText('full_name')), 'email' => strtolower(postText('email')),
    'phone_code' => postText('phoneCode') ?: '+63', 'phone' => postText('phone')];
$phone = postedPhone(); // saved as one number, like bookings: "+639171234567"
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    if ($nameError = fullNameError($values['full_name'])) $errors['full_name'] = $nameError;
    if ($emailError = signUpEmailError($values['email'])) {
        $errors['email'] = $emailError;
    } elseif (!emailVerified($values['email'])) {
        $errors['email'] = 'Verify this email: send a code, then enter it below.';
    }
    if ($phoneError = mobileNumberError($phone)) $errors['phone'] = $phoneError;
    $errors += newPasswordErrors();
    if (!$errors) {
        $hash = hashPassword(postPassword('password'));
        $db = db();
        $db->beginTransaction();
        try {
            // An account is a customer row with a password. The locking read holds this email's rows (and the gap
            // where a new one would go), so two sign-ups with one email cannot both succeed.
            $taken = departureQuery($db, 'SELECT 1 FROM customer_data WHERE customer_email = ? AND password_hash IS NOT NULL FOR UPDATE',
                [$values['email']])->fetchColumn();
            if (!$taken) {
                departureQuery($db, 'INSERT INTO customer_data (customer_name, customer_email, customer_cell, password_hash) VALUES (?, ?, ?, ?)',
                    [$values['full_name'], $values['email'], $phone ?: null, $hash]);
                $account = ['customer_id' => $db->lastInsertId(), 'password_hash' => $hash];
            }
            $db->commit();
        } catch (PDOException $error) {
            $db->rollBack();
            if ($error->getCode() !== '40001') throw $error; // deadlock: a parallel sign-up took this email first
            $taken = true;
        }
        if (!$taken) {
            unset($_SESSION['verified_email']);
            redirect(signInCustomer($account), 'Welcome! Your traveler account is ready.');
        }
        $errors['email'] = 'An account already uses that email. Sign in instead.';
    }
    http_response_code(422);
}

$verified = $values['email'] !== '' && emailVerified($values['email']);
pageStart('Create account', chrome: false);
?>
<section class="inquiry-dialog account-card account-narrow" aria-labelledby="form-heading">
    <form class="inquiry-panel" method="post" action="register.php" novalidate>
        <header class="inquiry-header"><h1 id="form-heading">Your traveler account</h1><p>Bookings, invoices and passenger records stay linked to this account.</p></header>
        <?= csrfField() ?>
        <div class="inquiry-fields">
            <?= input('Full name', 'full_name', $values['full_name'], $errors, 'autocomplete="name" autocapitalize="words" data-capitalize maxlength="120" required', true) ?>
            <?php // js/account.js sends the code (api/verify-email.php); the server only accepts an address verified in this session. ?>
            <div class="inquiry-field wide" data-email-verify data-verified="<?= $verified ? e($values['email']) : '' ?>">
                <label for="email">Email</label>
                <span class="account-inline">
                    <input type="email" id="email" name="email" value="<?= e($values['email']) ?>" autocomplete="email" maxlength="254" required<?= invalid($errors, 'email') ?>>
                    <button class="inquiry-secondary" type="button" data-send-code>Send code</button>
                </span>
                <span class="inquiry-hint" role="status" data-email-status><?= $verified ? 'Email verified.' : 'We will email you a 6-digit code to confirm this address.' ?></span>
                <span class="inquiry-field-error" id="email-error"><?= e($errors['email'] ?? '') ?></span>
            </div>
            <div class="inquiry-field wide" data-code-field hidden>
                <label for="email_code">Verification code</label>
                <span class="account-inline">
                    <input id="email_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6-digit code" aria-describedby="email_code-error">
                    <button class="inquiry-secondary" type="button" data-confirm-code>Confirm</button>
                </span>
                <span class="inquiry-field-error" id="email_code-error"></span>
            </div>
            <div class="inquiry-field wide" data-phone-field data-label="Mobile number (optional)" data-code="<?= e($values['phone_code']) ?>"
                data-number="<?= e($values['phone']) ?>" data-error="<?= e($errors['phone'] ?? '') ?>"></div>
            <?= passwordInput('Password', 'password', $errors, 'autocomplete="new-password" maxlength="72" required') ?>
            <?= passwordInput('Confirm password', 'confirm_password', $errors, 'autocomplete="new-password" maxlength="72" required') ?>
        </div>
        <div class="inquiry-actions"><button class="inquiry-primary" type="submit">Create account</button></div>
        <p class="inquiry-muted">Already registered? <a href="login.php">Sign in</a></p>
    </form>
</section>
<?php pageEnd();
