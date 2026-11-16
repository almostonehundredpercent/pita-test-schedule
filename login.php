<?php

session_start();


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
             header("Location: supadmin/dashboard");
            exit;
            
        case 'SCHEDULING_ADMIN':

            header("Location: admin/dashboard");
            exit;

        case 'INSTRUCTOR':

            header("Location: instructor/dashboard");
            exit;

        case 'STUDENT':

            header("Location: student/dashboard");
            exit;
    }
}


/*
|--------------------------------------------------------------------------
| Login error
|--------------------------------------------------------------------------
*/

$error = $_SESSION['login_error'] ?? '';

unset($_SESSION['login_error']);

?>
<!DOCTYPE html>
<html lang="en">

<head>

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

    <link
        href="assets/img/pita.ico"
        rel="icon"
    >

    <link
        href="assets/img/pita.png"
        rel="icon"
    >


    <!-- =======================================================
         Google Fonts
    ======================================================== -->

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
        rel="stylesheet"
    >


    <!-- =======================================================
         Vendor CSS Files
    ======================================================== -->

    <link
        href="assets/vendor/bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="assets/vendor/bootstrap-icons/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="assets/vendor/boxicons/css/boxicons.min.css"
        rel="stylesheet"
    >

    <link
        href="assets/vendor/quill/quill.snow.css"
        rel="stylesheet"
    >

    <link
        href="assets/vendor/quill/quill.bubble.css"
        rel="stylesheet"
    >

    <link
        href="assets/vendor/remixicon/remixicon.css"
        rel="stylesheet"
    >

    <link
        href="assets/vendor/simple-datatables/style.css"
        rel="stylesheet"
    >


    <!-- =======================================================
         NiceAdmin Main CSS
    ======================================================== -->

    <link
        href="assets/css/style.css"
        rel="stylesheet"
    >


    <!-- =======================================================
         Login Custom CSS
    ======================================================== -->

    <style>

        /* -----------------------------------------------------
           Page
        ----------------------------------------------------- */

        body {
            background: #ffffff;
        }


        /* -----------------------------------------------------
           Login Section
        ----------------------------------------------------- */

        .login-section {
            min-height: 100vh;
            padding: 30px 0;
        }


        /* -----------------------------------------------------
           Logo
        ----------------------------------------------------- */

        .login-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 25px;
            text-decoration: none;
        }

        .login-logo img {
            width: 55px;
            height: 55px;
            object-fit: contain;
        }

        .login-logo span {
            font-size: 22px;
            font-weight: 700;
            color: #00005B;
        }


        /* -----------------------------------------------------
           Login Card
        ----------------------------------------------------- */

        .login-card {
            border: 0;
            border-radius: 8px;
            box-shadow: 0 5px 25px rgba(1, 41, 112, 0.08);
        }

        .login-card .card-body {
            padding: 40px;
        }


        /* -----------------------------------------------------
           Heading
        ----------------------------------------------------- */

        .login-title {
            color: #00005B;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .login-description {
            color: #899bbd;
            font-size: 14px;
            margin-bottom: 30px;
        }


        /* -----------------------------------------------------
           Logo inside card
        ----------------------------------------------------- */

        .institution-logo {
            width: 85px;
            height: 85px;
            object-fit: contain;
            margin-bottom: 15px;
        }


        /* -----------------------------------------------------
           Input
        ----------------------------------------------------- */

        .form-control {
            height: 44px;
            border-radius: 4px;
        }

        .input-group-text {
            background: #f6f9ff;
            color: #00005B;
            border-color: #ced4da;
        }


        /* -----------------------------------------------------
           Login Button
        ----------------------------------------------------- */

        .login-button {
            height: 45px;
            background: #00005B;
            border-color: #00005B;
            font-weight: 600;
            border-radius: 4px;
        }

        .login-button:hover {
            background: #3646d3;
            border-color: #3646d3;
        }


        /* -----------------------------------------------------
           Password Button
        ----------------------------------------------------- */

        .password-toggle {
            cursor: pointer;
            background: #f6f9ff;
            color: #00005B;
        }

        .password-toggle:hover {
            background: #e9edf7;
        }


        /* -----------------------------------------------------
           Links
        ----------------------------------------------------- */

        .login-link {
            color: #4154f1;
            text-decoration: none;
            font-weight: 500;
        }

        .login-link:hover {
            text-decoration: underline;
        }


        /* -----------------------------------------------------
           Footer
        ----------------------------------------------------- */

        .login-footer {
            color: #899bbd;
            font-size: 13px;
            text-align: center;
            margin-top: 25px;
        }

        .login-footer strong {
            color: #00005B;
        }


        /* -----------------------------------------------------
           Alert
        ----------------------------------------------------- */

        .login-alert {
            font-size: 14px;
        }


        /* -----------------------------------------------------
           Mobile
        ----------------------------------------------------- */

        @media (max-width: 576px) {

            .login-section {
                padding: 15px;
            }

            .login-card .card-body {
                padding: 25px 20px;
            }

            .login-logo span {
                font-size: 18px;
            }

            .login-title {
                font-size: 21px;
            }

        }

    </style>

</head>


<body>


<!-- =========================================================
     MAIN
========================================================= -->

<main>

    <section
        class="login-section d-flex align-items-center justify-content-center"
    >

        <div class="container">

            <div class="row justify-content-center">

                <div class="col-lg-5 col-md-7 col-sm-10">


                    <!-- =================================================
                         LOGIN CARD
                    ================================================== -->

                    <div class="card login-card">

                        <div class="card-body">


                            <!-- =========================================
                                 HEADER
                            ========================================== -->

                            <div class="text-center">

                                <img
                                    src="assets/img/pita.png"
                                    alt="Polytechnic Institute of Tabaco"
                                    class="institution-logo"
                                >

                                <h5 class="login-title">

                                    Smart Class Scheduling System

                                </h5>

                                <p class="login-description">

                                    Sign in to manage and access your
                                    academic schedule.

                                </p>

                            </div>


                            <!-- =========================================
                                 LOGIN ERROR
                            ========================================== -->

                            <?php if (!empty($error)): ?>

                                <div
                                    class="alert alert-danger alert-dismissible fade show login-alert"
                                    role="alert"
                                >

                                    <i class="bi bi-exclamation-triangle-fill me-2"></i>

                                    <?= htmlspecialchars($error) ?>

                                    <button
                                        type="button"
                                        class="btn-close"
                                        data-bs-dismiss="alert"
                                        aria-label="Close"
                                    ></button>

                                </div>

                            <?php endif; ?>


                            <!-- =========================================
                                 LOGIN FORM
                            ========================================== -->

                            <form
                                action="auth/authenticate"
                                method="POST"
                                class="row g-3 needs-validation"
                                novalidate
                            >


                                <!-- =====================================
                                     USERNAME
                                ====================================== -->

                                <div class="col-12">

                                    <label
                                        for="username"
                                        class="form-label"
                                    >

                                        Username

                                    </label>

                                    <div class="input-group has-validation">

                                        <span class="input-group-text">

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


                                <!-- =====================================
                                     PASSWORD
                                ====================================== -->

                                <div class="col-12">

                                    <label
                                        for="password"
                                        class="form-label"
                                    >

                                        Password

                                    </label>

                                    <div class="input-group has-validation">

                                        <span class="input-group-text">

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
                                            class="btn btn-outline-secondary password-toggle"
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


                                <!-- =====================================
                                     LOGIN BUTTON
                                ====================================== -->

                                <div class="col-12">

                                    <button
                                        type="submit"
                                        class="btn btn-primary login-button w-100"
                                    >

                                        <i class="bi bi-box-arrow-in-right me-1"></i>

                                        Sign In

                                    </button>

                                </div>


                                <!-- =====================================
                                     BACK TO HOME
                                ====================================== -->

                                <div class="col-12 text-center">

                                    <a
                                        href="index"
                                        class="small text-muted"
                                    >

                                        <i class="bi bi-arrow-left me-1"></i>

                                        Back to homepage

                                    </a>

                                </div>

                            </form>

                        </div>

                    </div>


                    <!-- =================================================
                         FOOTER
                    ================================================== -->

                    <div class="login-footer">

                        <div>

                            <?= date('Y') ?>

                            Polytechnic Institute of Tabaco

                        </div>

                    </div>


                </div>

            </div>

        </div>

    </section>

</main>


<!-- =========================================================
     BACK TO TOP
========================================================= -->

<a
    href="#"
    class="back-to-top d-flex align-items-center justify-content-center"
>

    <i class="bi bi-arrow-up-short"></i>

</a>


<!-- =========================================================
     VENDOR JS FILES
========================================================= -->

<script src="assets/vendor/apexcharts/apexcharts.min.js"></script>

<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="assets/vendor/chart.js/chart.umd.js"></script>

<script src="assets/vendor/echarts/echarts.min.js"></script>

<script src="assets/vendor/quill/quill.js"></script>

<script src="assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="assets/vendor/tinymce/tinymce.min.js"></script>

<script src="assets/vendor/php-email-form/validate.js"></script>


<!-- =========================================================
     NICEADMIN MAIN JS
========================================================= -->

<script src="assets/js/main.js"></script>


<!-- =========================================================
     LOGIN JAVASCRIPT
========================================================= -->

<script>

document.addEventListener("DOMContentLoaded", function () {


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


    if (username) {

        username.focus();

    }

});

</script>


</body>

</html>

