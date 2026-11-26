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
            redirect('supadmin/dashboard');
            
        case 'SCHEDULING_ADMIN':
            redirect('admin/dashboard');

        case 'INSTRUCTOR':
            redirect('instructor/dashboard');

        case 'STUDENT':
            redirect('student/dashboard');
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
<html lang="en">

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

    <link
        href="assets/img/pita.ico"
        rel="icon"
    >

    <link
        href="assets/img/pita-optimized.png"
        rel="icon"
    >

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

    
        /* Homepage brand system carried into the sign-in surface */
        :root {
            --pita-blue: #0750c0;
            --pita-dark-blue: #012970;
            --pita-deep-blue: #00005B;
            --pita-yellow: #EFF100;
        }

        html, body {
            min-height: 100%;
        }

        body {
            font-family: "IBM Plex Sans", "Segoe UI", Arial, sans-serif !important;
            background: #f4f8ff !important;
            color: #17345d;
            overflow-x: clip;
        }

        .login-header {
            position: relative;
            z-index: 5;
            background: linear-gradient(100deg, #f5f8ff 0%, #fff 55%, #f8fbff 100%);
            border-bottom: 4px solid var(--pita-yellow);
            box-shadow: 0 9px 26px rgba(0, 24, 74, .11);
        }

        .login-header-inner {
            min-height: 82px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }

        .login-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--pita-deep-blue);
            text-decoration: none;
            line-height: 1.2;
        }

        .login-brand img {
            width: 50px;
            height: 50px;
            object-fit: contain;
        }

        .login-brand strong {
            display: block;
            font-size: 16px;
            font-weight: 700;
        }

        .login-brand span {
            display: block;
            margin-top: 4px;
            color: #475467;
            font-size: 12px;
            font-weight: 500;
        }

        .login-nav {
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 5px;
            border: 1px solid #e2eaf7;
            border-radius: 15px;
            background: #f3f7fd;
        }

        .login-nav a {
            min-height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 0 13px;
            border-radius: 10px;
            color: #17345d;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: background-color .18s ease, color .18s ease, transform .18s ease;
        }

        .login-nav a:hover {
            background: #fff;
            color: var(--pita-deep-blue);
        }

        .login-nav a.active {
            background: #dceaff;
            color: #0644a8;
            box-shadow: inset 0 -2px var(--pita-blue);
        }

        .login-nav a.login-nav-cta {
            min-height: 46px;
            padding: 0 15px;
            color: #fff;
            background: var(--pita-blue);
            border: 1px solid var(--pita-blue);
            box-shadow: 0 5px 14px rgba(7, 80, 192, .2);
        }

        .login-nav a.login-nav-cta.active,
        .login-nav a.login-nav-cta:hover {
            color: #fff;
            background: var(--pita-deep-blue);
            border-color: var(--pita-deep-blue);
        }

        .login-header a:focus-visible,
        .login-card a:focus-visible,
        .login-card button:focus-visible,
        .login-card input:focus-visible {
            outline: 3px solid #75a9ff;
            outline-offset: 3px;
        }

        .login-section {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            min-height: calc(100vh - 82px);
            min-height: calc(100svh - 82px);
            padding: clamp(28px, 5vh, 56px) 0;
            background:
                radial-gradient(ellipse at 76% 18%, rgba(67, 145, 255, .64), transparent 38%),
                radial-gradient(ellipse at 20% 84%, rgba(17, 91, 205, .68), transparent 42%),
                linear-gradient(118deg, #00005B 0%, #063b9d 52%, #0750c0 100%);
            border-bottom: 5px solid var(--pita-yellow);
        }

        .login-section::before {
            content: "";
            position: absolute;
            inset: -14%;
            z-index: -1;
            pointer-events: none;
            will-change: transform;
            opacity: .78;
            background:
                radial-gradient(ellipse at 26% 32%, rgba(91, 164, 255, .65), transparent 34%),
                radial-gradient(ellipse at 74% 64%, rgba(12, 98, 224, .6), transparent 38%),
                radial-gradient(ellipse at 84% 18%, rgba(151, 218, 255, .4), transparent 25%);
            animation: login-gradient-drift 10s ease-in-out infinite alternate;
        }

        .login-particle-canvas {
            position: absolute;
            inset: 0;
            z-index: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            opacity: .46;
        }

        @keyframes login-gradient-drift {
            from { transform: translate3d(-3%, 2%, 0) scale(1.02); }
            to { transform: translate3d(3%, -2%, 0) scale(1.1); }
        }

        .login-pointer-glow {
            position: absolute;
            top: 50%;
            left: 50%;
            z-index: 0;
            width: clamp(300px, 42vw, 620px);
            aspect-ratio: 1;
            border-radius: 50%;
            pointer-events: none;
            opacity: 0;
            background: radial-gradient(circle, rgba(151, 211, 255, .34) 0%, rgba(79, 151, 255, .18) 34%, rgba(28, 97, 221, .08) 52%, transparent 72%);
            filter: blur(8px);
            transform: translate3d(-50%, -50%, 0);
            transition: opacity 220ms ease;
            will-change: left, top;
        }

        .login-section.has-pointer .login-pointer-glow {
            opacity: 1;
        }

        @media (max-width: 991px) {
            .login-header.has-mobile-nav #login-navigation.is-open {
                inset-inline-end: 12px;
                width: min(350px, calc(100% - 24px));
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
            }

            #login-navigation.is-open .directory-heading {
                grid-column: 1 / -1;
            }

            #login-navigation.is-open a {
                grid-template-columns: minmax(0, 1fr) auto;
                grid-template-rows: 1fr auto;
                align-items: end;
                gap: 5px 8px;
                min-height: 76px;
                padding: 8px 10px;
            }

            #login-navigation.is-open .directory-icon {
                grid-column: 1 / -1;
                align-self: start;
            }

            #login-navigation.is-open a::after {
                align-self: center;
            }

            #login-navigation.is-open .login-nav-cta {
                margin-top: 0;
                background: var(--pita-blue);
                background-image: repeating-linear-gradient(135deg, transparent 0 8px, #fff2 8px 9px);
                border-color: var(--pita-blue);
                box-shadow: none;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .login-pointer-glow {
                display: none;
            }
        }

        .login-section > .container {
            position: relative;
            z-index: 1;
        }

        .login-logo {
            display: none;
        }

        .login-card {
            overflow: hidden;
            border: 1px solid rgba(255,255,255,.76) !important;
            border-radius: 22px !important;
            background: rgba(255,255,255,.98);
            box-shadow: 0 24px 70px rgba(0, 8, 48, .32) !important;
            animation: login-card-arrive .32s cubic-bezier(.16,1,.3,1) both;
        }

        @keyframes login-card-arrive {
            from { transform: translateY(8px) scale(.995); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .login-card .card-body {
            padding: clamp(28px, 4vw, 42px);
        }

        .institution-logo {
            width: 82px;
            height: 82px;
            padding: 5px;
            border-radius: 50%;
            background: #f4f8ff;
            filter: drop-shadow(0 5px 10px rgba(7,80,192,.14));
        }

        .login-title {
            color: var(--pita-deep-blue) !important;
            font-family: inherit;
            font-size: clamp(22px, 2vw, 27px) !important;
            letter-spacing: -.025em;
        }

        .login-description {
            max-width: 360px;
            margin: 0 auto 27px !important;
            color: #52647d !important;
            font-size: 15px !important;
            line-height: 1.55;
        }

        .login-card .form-label {
            color: #17345d;
            font-weight: 600;
        }

        .login-card .form-control {
            height: 48px;
            border-color: #d5dfec;
            border-radius: 0 11px 11px 0;
            color: #17345d;
            box-shadow: none;
        }

        .login-card .form-control:focus {
            border-color: #75a9ff;
            box-shadow: 0 0 0 3px rgba(7,80,192,.13);
        }

        .login-card .input-group-text {
            min-width: 44px;
            justify-content: center;
            border-color: #d5dfec;
            background: #f3f7fd;
        }

        .login-card .input-group > .input-group-text:first-child {
            border-radius: 11px 0 0 11px;
        }

        .login-card .password-toggle {
            border-color: #d5dfec;
            border-radius: 0 11px 11px 0;
        }

        .login-button {
            height: 49px !important;
            border: 1px solid var(--pita-blue) !important;
            border-radius: 12px !important;
            background: var(--pita-blue) !important;
            box-shadow: 0 8px 18px rgba(7,80,192,.2);
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
        }

        .login-button:hover {
            background: var(--pita-deep-blue) !important;
            border-color: var(--pita-deep-blue) !important;
            box-shadow: 0 11px 24px rgba(0,8,48,.24);
            transform: translateY(-1px);
        }

        .login-card .alert {
            border-radius: 12px;
        }

        .login-link,
        .login-card a.small {
            color: #0750c0 !important;
            text-decoration: none;
            font-weight: 600;
        }

        .login-card a.small:hover {
            color: var(--pita-deep-blue) !important;
            text-decoration: underline;
        }

        .login-footer {
            color: rgba(255,255,255,.88) !important;
            font-size: 13px;
            font-weight: 500;
            text-align: center;
        }

        .login-footer strong {
            color: var(--pita-yellow) !important;
        }

        @media (max-width: 767px) {
            .login-header-inner {
                min-height: 72px;
            }

            .login-brand img {
                width: 44px;
                height: 44px;
            }

            .login-brand strong {
                font-size: 14px;
            }

            .login-brand span {
                font-size: 11px;
            }

            .login-nav a {
                min-height: 40px;
                padding: 0 10px;
                font-size: 13px;
            }

            .login-nav a[href*="#about"],
            .login-nav a[href*="#benefits"] {
                display: none;
            }

            .login-section {
                min-height: calc(100vh - 72px);
                min-height: calc(100svh - 72px);
                padding: 24px 0;
            }
        }

        @media (max-width: 420px) {
            .login-header-inner {
                gap: 8px;
            }

            .login-brand {
                gap: 8px;
            }

            .login-brand strong {
                font-size: 12px;
            }

            .login-brand span {
                font-size: 10px;
            }

            .login-nav {
                gap: 2px;
                padding: 3px;
            }

            .login-nav a {
                padding: 0 8px;
            }

            .login-card .card-body {
                padding: 26px 20px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
        }

        @media (max-width: 767px) {
            body {
                display: flex;
                flex-direction: column;
                min-height: 100vh;
                min-height: 100svh;
            }

            body > main {
                display: flex;
                flex: 1 0 auto;
            }

            .login-section {
                width: 100%;
                min-height: 0;
                padding-block: 12px;
            }

            .login-card .card-body {
                padding: 18px 16px;
            }

            /* The header already shows the school seal on phones. */
            .login-card .institution-logo {
                display: none;
            }

            .login-title {
                font-size: 20px !important;
                line-height: 1.2;
                margin-bottom: 6px;
            }

            .login-description {
                margin-bottom: 14px !important;
                font-size: 14px !important;
                line-height: 1.4;
            }

            .login-card form.row {
                --bs-gutter-y: 10px;
            }

            .login-card .form-label {
                margin-bottom: 4px;
            }

            .login-card .form-control,
            .login-button {
                height: 44px !important;
            }

            .login-card .password-toggle {
                min-width: 44px;
            }

            .login-footer {
                margin-top: 10px;
            }
        }

        @media (max-width: 767px) and (max-height: 620px) {
            .login-section {
                padding-block: 8px;
            }

            .login-card {
                margin-bottom: 0;
            }

            .login-card .card-body {
                padding: 12px;
            }

            .login-card form.row {
                --bs-gutter-y: 8px;
            }

            .login-card .form-label {
                line-height: 1.25;
            }

            .login-card form .small {
                font-size: 13px;
                line-height: 1.35;
            }
        }

    </style>

<link rel="stylesheet" href="/css/mobile-directory.css?v=3">
</head>


<body>

<div id="pita-navigation-progress" class="pita-navigation-progress" aria-hidden="true"></div>
<p id="pita-navigation-status" class="pita-navigation-status" role="status" aria-live="polite"></p>

<header class="login-header pita-directory" data-theme-before-nav>
    <div class="container login-header-inner">
        <a class="login-brand" href="/index.php" aria-label="Polytechnic Institute of Tabaco home">
            <img src="/img/pita-optimized.webp" alt="" width="50" height="50">
            <span><strong>Polytechnic Institute of Tabaco</strong><span>Smart Class Scheduling</span></span>
        </a>
        <div class="pita-header-actions">
            <button
                class="navigation-toggle"
                type="button"
                aria-expanded="false"
                aria-controls="login-navigation"
                aria-label="Open navigation menu"
                hidden
            >
                <span class="navigation-toggle-label">Menu</span>
                <span class="nav-glyph" aria-hidden="true"><span></span><span></span><span></span></span>
            </button>
            <nav class="login-nav directory-nav" id="login-navigation" aria-label="Main navigation">
                <span class="directory-heading" aria-hidden="true">Explore PITA</span>
                <a href="/index.php#home"><i class="directory-icon bi bi-house-door" aria-hidden="true"></i><span>Home</span></a>
                <a href="/index.php#about"><i class="directory-icon bi bi-compass" aria-hidden="true"></i><span>About</span></a>
                <a href="/index.php#benefits"><i class="directory-icon bi bi-calendar-check" aria-hidden="true"></i><span>Benefits</span></a>
                <a class="login-nav-cta active" href="/login" aria-current="page"><i class="directory-icon bi bi-box-arrow-in-right" aria-hidden="true"></i><span>Login</span></a>
            </nav>
        </div>
    </div>
</header>



<!-- =========================================================
     MAIN
========================================================= -->

<main>

    <section
        class="login-section d-flex align-items-center justify-content-center"
    >

        <canvas class="login-particle-canvas" aria-hidden="true"></canvas>
        <span class="login-pointer-glow" aria-hidden="true"></span>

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
                                    src="/img/pita-optimized.webp"
                                    alt="Polytechnic Institute of Tabaco"
                                    class="institution-logo"
                                    width="82"
                                    height="82"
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

                                        Sign in

                                    </button>

                                </div>


                                <div class="col-12 text-center">
                                    <p class="small mb-1">
                                        New student?
                                        <a href="student/register.php" class="fw-semibold">Create a student account</a>
                                    </p>
                                    <p class="small text-muted mb-0">
                                        Instructor and administrator accounts are created by the scheduling administrator.
                                    </p>
                                </div>

                                <!-- =====================================
                                     BACK TO HOME
                                ====================================== -->

                                <div class="col-12 text-center">

                                    <a
                                        href="/index.php"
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

<?php if ($error !== ''): ?>
<script src="/assets/vendor/bootstrap/js/bootstrap.bundle.min.js" defer></script>
<?php endif; ?>


<!-- =========================================================
     NICEADMIN MAIN JS
========================================================= -->

<script src="assets/js/main.min.js?v=2"></script>


<!-- =========================================================
     LOGIN JAVASCRIPT
========================================================= -->

<script>

document.addEventListener("DOMContentLoaded", function () {

    const loginSection = document.querySelector(".login-section");
    const pointerGlow = loginSection?.querySelector(".login-pointer-glow");
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const finePointer = window.matchMedia("(pointer: fine)").matches;

    const particleCanvas = loginSection?.querySelector(".login-particle-canvas");
    const particleContext = particleCanvas?.getContext("2d");
    let pointerX = 0;
    let pointerY = 0;
    let pointerActive = false;

    if (loginSection && pointerGlow) {
        if (finePointer && !reducedMotion) {
            let pointerFrame = 0;

            loginSection.addEventListener("pointermove", function (event) {
                const bounds = loginSection.getBoundingClientRect();
                pointerX = event.clientX - bounds.left;
                pointerY = event.clientY - bounds.top;

                if (!pointerFrame) {
                    pointerFrame = window.requestAnimationFrame(function () {
                        pointerGlow.style.left = pointerX + "px";
                        pointerGlow.style.top = pointerY + "px";
                        loginSection.classList.add("has-pointer");
                        pointerFrame = 0;
                    });
                }
                pointerActive = true;
            }, { passive: true });

            loginSection.addEventListener("pointerleave", function () {
                pointerActive = false;
                loginSection.classList.remove("has-pointer");
            }, { passive: true });
        }

        if (particleCanvas && particleContext) {
            const spacing = 34;
            let particles = [];
            let canvasWidth = 0;
            let canvasHeight = 0;
            let pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
            const startedAt = performance.now();

            function resizeParticleCanvas() {
                const bounds = loginSection.getBoundingClientRect();
                canvasWidth = bounds.width;
                canvasHeight = bounds.height;
                pixelRatio = Math.min(window.devicePixelRatio || 1, 2);

                particleCanvas.width = Math.round(canvasWidth * pixelRatio);
                particleCanvas.height = Math.round(canvasHeight * pixelRatio);
                particleContext.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);

                particles = [];
                for (let y = -spacing; y < canvasHeight + spacing; y += spacing) {
                    for (let x = -spacing; x < canvasWidth + spacing; x += spacing) {
                        particles.push({ x, y, drawX: x, drawY: y });
                    }
                }
            }

            function animateParticles(now) {
                particleContext.clearRect(0, 0, canvasWidth, canvasHeight);
                const drift = ((now - startedAt) * 0.0011) % spacing;
                const driftY = (spacing - drift) % spacing;

                for (const particle of particles) {
                    let baseX = particle.x + drift;
                    let baseY = particle.y + driftY;

                    if (baseX > canvasWidth + spacing) baseX -= canvasWidth + spacing * 2;
                    if (baseY > canvasHeight + spacing) baseY -= canvasHeight + spacing * 2;

                    let targetX = baseX;
                    let targetY = baseY;

                    if (pointerActive) {
                        const dx = baseX - pointerX;
                        const dy = baseY - pointerY;
                        const distance = Math.sqrt(dx * dx + dy * dy);
                        const influence = Math.pow(Math.max(0, 1 - distance / 300), 2);
                        const compression = 1 - influence * 0.42;

                        targetX = pointerX + dx * compression;
                        targetY = pointerY + dy * compression;
                    }

                    particle.drawX += (targetX - particle.drawX) * 0.12;
                    particle.drawY += (targetY - particle.drawY) * 0.12;

                    const dx = pointerActive ? particle.drawX - pointerX : 0;
                    const dy = pointerActive ? particle.drawY - pointerY : 0;
                    const distance = Math.sqrt(dx * dx + dy * dy);
                    const focus = pointerActive ? Math.max(0, 1 - distance / 300) : 0;
                    const alpha = 0.42 + focus * 0.28;

                    particleContext.beginPath();
                    particleContext.arc(particle.drawX, particle.drawY, 1.05 + focus * 0.22, 0, Math.PI * 2);
                    particleContext.fillStyle = "rgba(255, 255, 255, " + alpha + ")";
                    particleContext.fill();
                }

                if (!reducedMotion) {
                    window.requestAnimationFrame(animateParticles);
                }
            }

            resizeParticleCanvas();
            window.addEventListener("resize", resizeParticleCanvas, { passive: true });
            window.requestAnimationFrame(animateParticles);
        }
    }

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


<script src="/js/theme-mode.min.js?v=23"></script>
<script src="/js/mobile-directory.js?v=1" defer></script>
<script src="/js/loading.min.js?v=1" defer></script>
</body>

</html>

