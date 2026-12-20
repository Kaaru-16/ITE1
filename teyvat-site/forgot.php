<?php
// Forgotten password: verify the account's email with a code, then set a new password.
require __DIR__ . '/includes/page.php';

rememberNext();
if (currentCustomer()) redirect(takeNext());
$errors = [];
$email = strtolower(postText('email'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    if ($emailError = resetEmailError($email)) {
        $errors['email'] = $emailError;
    } elseif (!emailVerified($email)) {
        $errors['email'] = 'Verify this email: send a code, then enter it below.';
    }
    $errors += newPasswordErrors();
    if (!$errors) {
        $hash = hashPassword(postPassword('password'));
        $account = departureQuery(db(), 'SELECT customer_id FROM customer_data WHERE customer_email = ? AND password_hash IS NOT NULL',
            [$email])->fetch();
        // A new hash signs out every other device (see signInCustomer).
        departureQuery(db(), 'UPDATE customer_data SET password_hash = ? WHERE customer_id = ?', [$hash, $account['customer_id']]);
        unset($_SESSION['verified_email']);
        redirect(signInCustomer(['customer_id' => $account['customer_id'], 'password_hash' => $hash]), 'Your password was changed.');
    }
    http_response_code(422);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $email = $_SESSION['verified_email'] ?? '';
$verified = $email !== '' && emailVerified($email);
pageStart('Reset password', chrome: false);
?>
<section class="inquiry-dialog account-card account-narrow" aria-labelledby="form-heading">
    <form class="inquiry-panel" method="post" action="forgot.php" novalidate data-draft>
        <header class="inquiry-header"><h1 id="form-heading">Reset your password</h1><p>We will email a code to your account's address, then you can choose a new password.</p></header>
        <?= csrfField() ?>
        <div class="inquiry-fields">
            <?php // js/account.js sends the code; the server checks it. ?>
            <div class="inquiry-field wide" data-email-verify data-purpose="reset" data-verified="<?= $verified ? e($email) : '' ?>">
                <label for="email">Email</label>
                <span class="account-inline">
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" maxlength="254" required<?= invalid($errors, 'email') ?>>
                    <button class="inquiry-secondary" type="button" data-send-code>Send code</button>
                </span>
                <span class="inquiry-hint" role="status" data-email-status><?= $verified ? 'Email verified.' : 'Enter the email you signed up with.' ?></span>
                <span class="inquiry-field-error" id="email-error"><?= e($errors['email'] ?? '') ?></span>
            </div>
            <?= codeBoxes('Verification code') ?>
            <?= passwordInput('New password', 'password', $errors, 'autocomplete="new-password" maxlength="72" required') ?>
            <?= passwordInput('Confirm new password', 'confirm_password', $errors, 'autocomplete="new-password" maxlength="72" required') ?>
        </div>
        <div class="inquiry-actions"><button class="inquiry-primary" type="submit">Change password</button></div>
        <p class="inquiry-muted">Remembered it? <a href="login.php">Sign in</a></p>
    </form>
</section>
<?php pageEnd();
