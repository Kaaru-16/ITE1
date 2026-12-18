<?php
// Traveler sign-in.
require __DIR__ . '/includes/page.php';

rememberNext();
if (currentCustomer()) redirect(takeNext());
$email = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $email = strtolower(postText('email'));
    $password = postPassword('password');
    $account = filter_var($email, FILTER_VALIDATE_EMAIL)
        ? departureQuery(db(), 'SELECT customer_id, password_hash FROM customer_data
            WHERE customer_email = ? AND password_hash IS NOT NULL', [$email])->fetch()
        : false;
    if (checkPassword($password, $account['password_hash'] ?? null)) {
        redirect(signInCustomer($account));
    }
    http_response_code(401);
    $error = 'Incorrect email or password.';
}

pageStart('Sign in', chrome: false);
?>
<section class="inquiry-dialog account-card account-narrow" aria-labelledby="form-heading">
    <form class="inquiry-panel" method="post" action="login.php" novalidate>
        <header class="inquiry-header"><h1 id="form-heading">Traveler sign in</h1><p>Book journeys and track your invoices and passenger details.</p></header>
        <?= csrfField() ?>
        <div class="inquiry-fields">
            <?= input('Email', 'email', $email, [], 'type="email" autocomplete="username" maxlength="254" required', true) ?>
            <?= passwordInput('Password', 'password', [], 'autocomplete="current-password" maxlength="72" required') ?>
            <?php if ($error !== ''): ?><p class="inquiry-field-error wide" role="alert"><?= e($error) ?></p><?php endif; ?>
        </div>
        <div class="inquiry-actions"><button class="inquiry-primary" type="submit">Sign in</button></div>
        <p class="inquiry-muted"><a href="forgot.php">Forgot password?</a> · New traveler? <a href="register.php">Create an account</a></p>
    </form>
</section>
<?php pageEnd();
