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

if (session_status() === PHP_SESSION_ACTIVE) {
    unset($_SESSION['login_error']);
    session_write_close();
}

?>
<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <?php require __DIR__ . '/config/deployment-meta.php'; ?>

    <meta charset="utf-8">

    <meta
        content="width=device-width, initial-scale=1.0"
        name="viewport"
    >

    <title>
        Login | Smart Class Scheduling System
    </title>

    <meta
        content="Smart Class Scheduling and Conflict Detection System of Polytechnic Institute of Tabaco"
        name="description"
    >

    <meta
        content="Polytechnic Institute of Tabaco"
        name="author"
    >


    <!-- =======================================================
         Favicons
    ======================================================== -->

    <link rel="icon" href="/img/pita.ico">

    <link rel="preload" as="image" href="/img/pita-optimized.webp" type="image/webp">
    <link rel="preload" as="style" href="/assets/css/style.min.css">
    <link rel="stylesheet" href="/css/loading.min.css?v=1">


    <!-- =======================================================
         Google Fonts
    ======================================================== -->

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Nunito:400,500,600,700&display=swap"
        rel="stylesheet"
    >


    <link rel="stylesheet" href="/css/ibm-plex-sans-v23.css">

    <!-- =======================================================
         Vendor CSS Files
    ======================================================== -->

    <link
        href="assets/vendor/bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="/bootstrap-icons/portal-icons.css?v=1"
        rel="stylesheet"
    >


    <!-- =======================================================
         NiceAdmin Main CSS
    ======================================================== -->

    <link
        href="assets/css/style.min.css"
        rel="stylesheet"
    >


    <!-- =======================================================
         Login Custom CSS
    ======================================================== -->


<link rel="stylesheet" href="/css/public-header.css?v=1">
<link rel="stylesheet" href="/css/theme-mode.min.css?v=38">
<link rel="stylesheet" href="/css/public-transitions.css?v=3">
<script src="/js/public-transitions.js?v=1" defer></script>
</head>


<body class="home-hero login-page">

<div id="pita-navigation-progress" class="pita-navigation-progress" aria-hidden="true"></div>
<p id="pita-navigation-status" class="pita-navigation-status" role="status" aria-live="polite"></p>

<?php $publicLoginHeader = true; require __DIR__ . '/includes/public-header.php'; ?>



<!-- =========================================================
     MAIN
========================================================= -->

<main>

    <section class="login-section" aria-labelledby="login-title">
        <?php require __DIR__ . '/includes/hero-stars.php'; ?>

        <div class="container pita-content-width login-layout" data-public-page-content>
            <div class="login-copy">
                <p class="login-eyebrow">Administrator sign-in</p>
                <h1 id="login-title" tabindex="-1" class="login-title">
                    Sign in
                    <em class="pressure-hero__accent">to Smart Class Scheduling</em>
                </h1>
                <p class="login-description">Sign in to manage and access your academic schedule.</p>
            </div>

            <form
                action="auth/authenticate"
                method="POST"
                class="login-form needs-validation"
                novalidate
            >
                <div class="col-12">
                    <label
                        for="username"
                        class="form-label"
                    >
                        Username
                    </label>
                    <div class="login-field">
                        <span class="login-field-icon" aria-hidden="true">
                            <i class="bi bi-person"></i>
                        </span>
                        <input
                            type="text"
                            name="username"
                            id="username"
                            class="form-control"
                            value=""
                            placeholder="Enter your username"
                            autocomplete="off"
                            autocapitalize="none"
                            spellcheck="false"
                            required
                        >
                        <div class="invalid-feedback">
                            Please enter your username.
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <label
                        for="password"
                        class="form-label"
                    >
                        Password
                    </label>
                    <div class="login-field">
                        <span class="login-field-icon" aria-hidden="true">
                            <i class="bi bi-lock"></i>
                        </span>
                        <input
                            type="password"
                            name="password"
                            id="password"
                            class="form-control"
                            placeholder="Enter your password"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="password-toggle"
                            id="togglePassword"
                            aria-label="Show password"
                        >
                            <i
                                class="bi bi-eye"
                                id="passwordIcon"
                            ></i>
                        </button>
                        <div class="invalid-feedback">
                            Please enter your password.
                        </div>
                    </div>
                </div>
            <?php if (!empty($error)): ?>
                <div
                    class="login-alert"
                    role="alert"
                >
                    <?= htmlspecialchars($error) ?>
                    <button
                        type="button"
                        class="btn-close"
                        aria-label="Close"
                    ></button>
                </div>
            <?php endif; ?>
                <div class="col-12">
                    <button
                        type="submit"
                        class="btn primary-button login-button w-100" data-public-primary-cta
                        data-loading-label="Signing in…"
                    >
                        Sign in <span class="btn-arrow" aria-hidden="true">→</span>
                    </button>
                </div>
                <div class="login-footnotes">
                    <p>For scheduling administrators only</p>
                    <a href="/index.php"><span aria-hidden="true">←</span> Back to homepage</a>
                </div>
            </form>
        </div>
    </section>

</main>
<?php require __DIR__ . '/includes/footer.php'; ?>


<!-- =========================================================
     BACK TO TOP
========================================================= -->




<!-- =========================================================
     VENDOR JS FILES
========================================================= -->



<!-- =========================================================
     NICEADMIN MAIN JS
========================================================= -->

<script src="assets/js/main.min.js?v=2"></script>


<!-- =========================================================
     LOGIN JAVASCRIPT
========================================================= -->

<script>

document.addEventListener("DOMContentLoaded", function () {

    const loginAlert = document.querySelector(".login-alert");
    loginAlert?.querySelector(".btn-close")?.addEventListener("click", () => {
        loginAlert.remove();
        document.getElementById("username")?.focus();
    });

    /*
    |--------------------------------------------------------------------------
    | Password Show / Hide
    |--------------------------------------------------------------------------
    */

    const togglePassword =
        document.getElementById("togglePassword");

    const password =
        document.getElementById("password");

    const passwordIcon =
        document.getElementById("passwordIcon");


    if (togglePassword && password && passwordIcon) {

        togglePassword.addEventListener("click", function () {

            if (password.type === "password") {

                password.type = "text";

                passwordIcon.classList.remove("bi-eye");

                passwordIcon.classList.add("bi-eye-slash");

                togglePassword.setAttribute(
                    "aria-label",
                    "Hide password"
                );

            } else {

                password.type = "password";

                passwordIcon.classList.remove("bi-eye-slash");

                passwordIcon.classList.add("bi-eye");

                togglePassword.setAttribute(
                    "aria-label",
                    "Show password"
                );

            }

        });

    }


    /*
    |--------------------------------------------------------------------------
    | Bootstrap Form Validation
    |--------------------------------------------------------------------------
    */

    const forms =
        document.querySelectorAll(".needs-validation");


    Array.from(forms).forEach(function (form) {

        form.addEventListener(
            "submit",
            function (event) {

                if (!form.checkValidity()) {

                    event.preventDefault();

                    event.stopPropagation();

                }

                form.classList.add("was-validated");

            },
            false
        );

    });


    /*
    |--------------------------------------------------------------------------
    | Auto Focus Username
    |--------------------------------------------------------------------------
    */

    const username =
        document.getElementById("username");


    if (username && !window.matchMedia("(max-width: 767px)").matches) {

        username.focus();

    }

});

</script>



<script src="/js/home-header.js?v=3" defer></script>
<script src="/js/loading.min.js?v=1" defer></script>
</body>

</html>

