<?php
require_once __DIR__ . '/config/session.php';

// A fresh sign-in form needs no session. The sign-in POST creates one.
header('Cache-Control: private, no-store');
if (hasApplicationSession()) {
    startApplicationSession();
}


if (isset($_COOKIE['remember_username'])) {

    setcookie(
        'remember_username',
        '',
        time() - 3600,
        '/',
        '',
        false,
        true
    );

    unset($_COOKIE['remember_username']);
}


/*
|--------------------------------------------------------------------------
| Redirect already logged-in users
|--------------------------------------------------------------------------
*/

if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {

    switch ($_SESSION['role']) {

        case 'SUPER_ADMIN':
        case 'SCHEDULING_ADMIN':
            redirect('admin/dashboard');

        default:
            unset($_SESSION['user_id'], $_SESSION['role']);
    }
}


/*
|--------------------------------------------------------------------------
| Login error
|--------------------------------------------------------------------------
*/

$error = $_SESSION['login_error'] ?? '';
$previousUsername = $error !== '' ? ($_SESSION['login_error_username'] ?? '') : '';

if (session_status() === PHP_SESSION_ACTIVE) {
    unset($_SESSION['login_error'], $_SESSION['login_error_username']);
    session_write_close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/config/deployment-meta.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in | Smart Class Scheduling</title>
    <link rel="icon" href="/img/pita.ico">
    <link rel="stylesheet" href="/css/ibm-plex-sans-v23.css">
    <link rel="stylesheet" href="/css/public-pages.css?v=5">
</head>
<body class="page-login">
<?php $publicLoginHeader = true; require __DIR__ . '/includes/public-header.php'; ?>
<main class="public-container public-section">
    <div class="public-login">
        <h1 id="login-title" tabindex="-1">Log in</h1>
        <p>Use the username and password you were given.</p>
        <?php if (!empty($error)): ?>
            <p class="login-alert" role="alert">Problem: <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form action="auth/authenticate" method="POST" class="login-form needs-validation">
            <div>
                <label for="username">Username</label>
                <input type="text" name="username" id="username" value="<?= htmlspecialchars($previousUsername, ENT_QUOTES, 'UTF-8') ?>" placeholder="Enter your username" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus required aria-describedby="username-error">
                <p id="username-error" class="invalid-feedback">Please enter your username.</p>
            </div>
            <div>
                <label for="password">Password</label>
                <div class="public-password">
                    <input type="password" name="password" id="password" placeholder="Enter your password" autocomplete="current-password" required aria-describedby="password-error">
                    <button type="button" id="togglePassword" aria-label="Show password" aria-pressed="false" aria-controls="password" hidden><span id="passwordIcon">Show</span></button>
                </div>
                <p id="password-error" class="invalid-feedback">Please enter your password.</p>
            </div>
            <button type="submit" class="public-button public-primary" data-loading-label="Logging in...">Log in</button>
        </form>
        <div class="public-login-notes">
            <p>Only for scheduling administrators.</p>
            <p>Forgot your password? Email the school at <a href="mailto:<?= $publicContactEmail ?>"><?= $publicContactEmail ?></a>.</p>
            <a class="public-back" href="/index.php">&larr; Back to home</a>
        </div>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script>
const form = document.querySelector('.login-form');
const password = document.getElementById('password');
const toggle = document.getElementById('togglePassword');
const submit = form.querySelector('[type="submit"]');

toggle.hidden = false;
toggle.addEventListener('click', () => {
    const show = password.type === 'password';
    password.type = show ? 'text' : 'password';
    document.getElementById('passwordIcon').textContent = show ? 'Hide' : 'Show';
    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    toggle.setAttribute('aria-pressed', String(show));
});

form.noValidate = true;
form.addEventListener('submit', event => {
    if (!form.checkValidity()) {
        event.preventDefault();
        form.classList.add('was-validated');
        form.querySelector('input:invalid').focus();
        return;
    }
    submit.disabled = true;
    submit.textContent = submit.dataset.loadingLabel;
});
window.addEventListener('pageshow', () => {
    submit.disabled = false;
    submit.textContent = 'Log in';
});
</script>
</body>
</html>
