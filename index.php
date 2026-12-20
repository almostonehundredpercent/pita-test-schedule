<?php
if (PHP_SAPI !== 'cli' && getenv('PITA_PROFILE_REQUESTS') === '1') {
    require_once __DIR__ . '/config/request-timing.php';
}
$contactEmail = getenv('CONTACT_EMAIL') ?: 'registrar@example.com';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <?php require __DIR__ . '/config/deployment-meta.php'; ?>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Smart Class Scheduling System | Polytechnic Institute of Tabaco
    </title>

    <meta
        name="description"
        content="Smart Class Scheduling and Conflict Detection System of the Polytechnic Institute of Tabaco."
    >

    <link rel="canonical" href="https://pita-scheduling-test.onrender.com/index.php">
    <meta property="og:title" content="Smart Class Scheduling System | Polytechnic Institute of Tabaco">
    <meta property="og:description" content="Smart Class Scheduling and Conflict Detection System of the Polytechnic Institute of Tabaco.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://pita-scheduling-test.onrender.com/index.php">
    <meta property="og:image" content="https://pita-scheduling-test.onrender.com/img/pita-optimized.png">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="Smart Class Scheduling System | Polytechnic Institute of Tabaco">
    <meta name="twitter:description" content="Smart Class Scheduling and Conflict Detection System of the Polytechnic Institute of Tabaco.">
    <meta name="twitter:image" content="https://pita-scheduling-test.onrender.com/img/pita-optimized.png">
    <meta name="theme-color" content="#00005B">

    <!-- =====================================================
         FAVICON
    ====================================================== -->

    <link
        href="/img/pita.ico"
        rel="icon"
    >

    <link
        href="/img/pita-optimized.png"
        rel="apple-touch-icon"
    >

    <link rel="preload" as="image" href="/img/pita-optimized.webp" type="image/webp">
    <link rel="stylesheet" href="/css/loading.min.css?v=1">


    <!-- =====================================================
         TYPEFACE
    ====================================================== -->



    <link rel="stylesheet" href="/css/ibm-plex-sans-v23.css">


    <!-- =====================================================
         BOOTSTRAP
    ====================================================== -->

    <link
        href="/bootstrap/css/bootstrap-reboot.min.css"
        rel="stylesheet"
    >

    <link
        href="/bootstrap-icons/homepage-icons.css?v=1"
        rel="stylesheet"
    >


    <!-- =====================================================
         CUSTOM STYLE
    ====================================================== -->

    <style>

        /* Keep text available to assistive technology. */
        .visually-hidden {
            width: 1px !important;
            height: 1px !important;
            padding: 0 !important;
            margin: -1px !important;
            overflow: hidden !important;
            clip: rect(0, 0, 0, 0) !important;
            white-space: nowrap !important;
            border: 0 !important;
        }

        .visually-hidden:not(caption) {
            position: absolute !important;
        }

        :root {

            --pita-blue: #0750c0;

            --pita-dark-blue: #012970;

            --pita-deep-blue: #00005B;

            --pita-highlight: var(--accent);


            --text-dark: #243447;

            --text-muted: #475467;

            --border: #74839a;

            --light-blue: #f4f8ff;

            --site-header-height: 83px;

        }

        html[data-theme="dark"] body {
            --pita-highlight: #62c6f2;

        }


        * {

            box-sizing: border-box;

        }


        html {

            scroll-behavior: smooth;

        }


        body {

            margin: 0;

            font-family: "IBM Plex Sans", "Segoe UI", Arial, sans-serif;

            font-size: 16px;

            line-height: 1.6;

            color: var(--text-dark);

            background: #ffffff;

        }


        /* =====================================================
           HEADER
        ====================================================== */











































        :where(a, button, [role="button"], input, select, textarea):focus-visible {
            outline: 3px solid #0750c0;
            outline-offset: 3px;
        }

        .hero :where(a, button):focus-visible,
        .site-footer :where(a, button):focus-visible {
            outline-color: var(--pita-highlight);
        }


        /* =====================================================
           LOGIN BADGE
        ====================================================== */







        .login-badge:active,
        .primary-button:active,
        .secondary-button:active,
        .student-register-button:active {

            transform: translateY(0);

        }


        /* =====================================================
           HERO
           BRAND COLOR AND ACCENT RULE
        ====================================================== */

        .hero {

            position: relative;

            display: flex;

            align-items: center;

            min-height: calc(100vh - var(--site-header-height));

            min-height: calc(100svh - var(--site-header-height));

            padding: 36px 0;

            animation: hero-gradient-arrive 850ms cubic-bezier(0.16, 1, 0.3, 1) both;

            color: #ffffff;

            overflow: hidden;

        }







        .hero-title {

            animation: hero-copy-arrive 330ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        .hero-description {

            animation: hero-copy-arrive 330ms 40ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        .hero-buttons {

            animation: hero-copy-arrive 330ms 75ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        @keyframes header-arrive {

            from { transform: translateY(-6px); }

            to { opacity: 1; transform: translateY(0); }

        }


        @keyframes hero-copy-arrive {

            from { transform: translateY(8px); }

            to { opacity: 1; transform: translateY(0); }

        }


        @keyframes schedule-card-arrive {

            from { transform: translate3d(0, 10px, 0) scale(0.99); }

            to { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }

        }



        @keyframes hero-gradient-arrive {

            from {

                background-position: center, center, 100% 50%;

            }

            to {

                background-position: center, center, 0% 50%;

            }

        }


        /* =====================================================
           HERO INNER
        ====================================================== */

        .hero > .container {

            position: relative;

            z-index: 1;

            width: 100%;

        }


        .hero-inner {

            position: relative;

            width: 100%;

            min-height: calc(100vh - var(--site-header-height) - 77px);

            min-height: calc(100svh - var(--site-header-height) - 77px);

            display: grid;

            grid-template-columns: minmax(0, 1.12fr) minmax(340px, 0.88fr);

            align-items: center;

            gap: clamp(28px, 3vw, 48px);

        }


        /* =====================================================
           HERO CONTENT
        ====================================================== */

        .hero-content {

            position: relative;

            width: 100%;

            max-width: 680px;

        }


        /* =====================================================
           HERO TITLE
        ====================================================== */

        .hero-title {

            max-width: 680px;

            margin: 0 0 22px;

            color: var(--pita-highlight);

            font-size:
                clamp(38px, 4.1vw, 56px);

            line-height: 1.12;

            font-weight: 700;

        }


        /* =====================================================
           HERO DESCRIPTION
        ====================================================== */

        .hero-description {

            max-width: 620px;

            margin: 0 0 30px;

            color: rgba(255, 255, 255, 0.94);

            font-size: 17px;

            line-height: 1.7;

        }


        /* =====================================================
           HERO BUTTONS
        ====================================================== */

        .hero-buttons {

            display: flex;

            align-items: center;

            justify-content: flex-start;

            gap: 12px;

            flex-wrap: wrap;

        }

        .hero-signin-group {
            display: grid;
            gap: 6px;
        }

        .hero-help,
        .hero-audience {
            margin: 0;
            color: #ffffff;
            font-size: 14px;
            line-height: 1.6;
        }

        .hero-help a {
            color: var(--pita-highlight);
            font-weight: 600;
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .hero-audience {
            max-width: 68ch;
            margin-top: 16px;
            font-size: 16px;
        }


        .primary-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 7px;

            padding:
                12px 22px;

            border: 1px solid rgba(255, 255, 255, 0.88);

            border-radius: 12px;

            min-height: 52px;

            background: #ffffff;

            color: #00005B;

            font-size: 14px;

            font-weight: 600;

            text-decoration: none;

            transition: transform 180ms ease, box-shadow 180ms ease, background-color 180ms ease;

            box-shadow: 0 9px 22px rgba(0, 8, 48, 0.24);

        }


        .primary-button:hover {

            background: #f4f7ff;

            border-color: #f4f7ff;

            color: #00005B;

            box-shadow: 0 13px 26px rgba(0, 8, 48, 0.3);

            transform: translateY(-2px);

        }


        .secondary-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 7px;

            padding: 12px 18px;

            border: 1px solid #ffffff;

            border-radius: 12px;

            min-height: 52px;

            background: rgba(255, 255, 255, 0.08);

            color: #ffffff;

            font-size: 14px;

            font-weight: 600;

            text-decoration: none;

            transition: transform 180ms ease, box-shadow 180ms ease, background-color 180ms ease;

            box-shadow: 0 7px 18px rgba(0, 8, 48, 0.15);

        }


        .secondary-button:hover {

            border-color: #ffffff;

            background: rgba(255, 255, 255, 0.16);

            color: #ffffff;

            box-shadow: 0 11px 22px rgba(0, 8, 48, 0.24);

            transform: translateY(-2px);

        }


        .primary-button:focus-visible,
        .secondary-button:focus-visible {

            outline: 3px solid var(--pita-highlight);

            outline-offset: 3px;

        }


        /* =====================================================
           INFORMATION BAR
        ====================================================== */






        /* =====================================================
           ABOUT / FEATURES
        ====================================================== */

        .content-section {

            scroll-margin-top: calc(var(--site-header-height) + 8px);

            min-height: 58vh;

            min-height: 58svh;

            display: flex;

            align-items: center;

            padding: 68px 0;

            background: #f7f9fd;

        }


        .content-section > .container {

            width: 100%;

        }


        .section-heading {

            max-width: 900px;

            margin: 0 0 38px;

            text-align: left;

        }


        .section-heading h2 {

            margin-bottom: 10px;

            color: #00005B;

            font-size: 32px;

            font-weight: 700;

            line-height: 1.25;

        }


        .section-heading p {

            max-width: 720px;

            margin: 0;

            color: var(--text-muted);

            font-size: 16px;

            line-height: 1.75;

        }


        .feature {

            height: 100%;

            min-height: 192px;

            display: grid;

            grid-template-columns: 48px minmax(0, 1fr);

            align-content: start;

            column-gap: 17px;

            padding: 24px;

            border: 1px solid #74839a;

            border-radius: 16px;

            background: #ffffff;

            box-shadow: 0 8px 22px rgba(13, 40, 90, 0.06);

            transition: transform 200ms ease, box-shadow 200ms ease, border-color 200ms ease;

        }


        .feature:hover {

            transform: translateY(-3px);

            border-color: #0750c0;

            box-shadow: 0 14px 28px rgba(13, 40, 90, 0.11);

        }


        .feature-icon {

            width: 48px;

            height: 48px;

            display: flex;

            align-items: center;

            justify-content: center;

            grid-column: 1;

            grid-row: 1 / span 3;

            border: 1px solid #74839a;

            border-radius: 13px;

            background: #edf4ff;

            color: var(--pita-blue);

            font-size: 20px;

        }


        .feature h3 {

            grid-column: 2;

            margin: 0 0 7px;

            color: #00005B;

            font-size: 17px;

            font-weight: 700;

        }


        .feature p {

            grid-column: 2;

            margin: 0;

            color: var(--text-muted);

            font-size: 16px;

            line-height: 1.7;

        }


        .feature-details {

            grid-column: 2;

            display: grid;

            gap: 6px;

            margin: 12px 0 0;

            padding: 0;

            list-style: none;

        }


        .feature-details li {

            position: relative;

            padding-left: 16px;

            color: #475467;

            font-size: 14px;

            line-height: 1.5;

        }


        .feature-details li::before {

            content: "";

            position: absolute;

            left: 0;

            top: 0.55em;

            width: 6px;

            height: 6px;

            border-radius: 50%;

            background: #0750c0;

        }


        /* =====================================================
           STUDENT REGISTER BUTTON
        ====================================================== */

        .hero-buttons {

            display: flex;

            align-items: center;

            justify-content: flex-start;

            margin-top: 18px;

        }


        .student-register-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 8px;

            padding: 11px 20px;

            border: 1px solid #ffffff;

            border-radius: 12px;

            min-height: 48px;

            background: #ffffff;

            color: #00005B;

            font-size: 16px;

            font-weight: 600;

            text-decoration: none;

            transition: 0.2s ease;

            box-shadow: 0 7px 18px rgba(0, 8, 48, 0.16);

        }


        .student-register-button:hover {

            background: #0750c0;

            border-color: #0750c0;

            color: #ffffff;

            box-shadow: 0 11px 22px rgba(0, 8, 48, 0.24);

            transform: translateY(-2px);

        }


        /* =====================================================
           FOOTER
        ====================================================== */

        .site-footer {

            padding: 30px 0;

            background: linear-gradient(118deg, #00005B 0%, #08277e 55%, #073f9f 100%);

        }


        .footer-inner {

            min-height: 68px;

            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 25px;

        }


        .footer-institution {

            display: flex;

            align-items: center;

            gap: 12px;

        }


        .footer-logo {

            width: 48px;

            height: 48px;

            object-fit: contain;

        }


        .footer-title {

            color: #ffffff;

            font-size: 16px;

            font-weight: 700;

            line-height: 1.4;

        }


        .footer-text {

            color: rgba(255, 255, 255, 0.82);

            font-size: 14px;

            line-height: 1.5;

        }


        .footer-copyright {

            text-align: right;

        }

        .footer-meta {
            display: grid;
            justify-items: end;
            gap: 8px;
        }

        .footer-nav {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px 16px;
        }

        .footer-nav a,
        .footer-contact a {
            color: #ffffff;
            font-size: 14px;
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .footer-meta p {
            margin: 0;
        }


        /* =====================================================
           MOBILE
        ====================================================== */

        @media (max-width: 991px) {



            .hero-inner {

                grid-template-columns: minmax(0, 1fr);

                gap: 28px;

            }


            .hero-content {

                max-width: 760px;

            }

        }


        @media (max-width: 767px) {

            :root {

                --site-header-height: 71px;

            }

























            /* HERO */

            .hero {

                padding: 36px 0;

            }



            .hero-inner {

                gap: 28px;

            }


            .hero-content {

                margin: 0 auto;

                padding: 0 8px;

                text-align: center;

            }


            .hero-title {

                margin: 0 auto 18px;

                font-size: clamp(30px, 8vw, 38px);

            }


            .hero-description {

                margin: 0 auto 22px;

                font-size: 15px;

                line-height: 1.75;

            }


            .hero-buttons {

                justify-content: center;

                margin-top: 0;

            }


            /* LOGIN */




            /* INFORMATION */


            /* CONTENT */

            .content-section {

                padding:
                    42px 0;

            }


            .section-heading h2 {

                font-size: 27px;

            }


            .content-section {

                min-height: auto;

                padding: 52px 0;

            }


            .feature {

                min-height: 0;

                padding: 20px;

            }


            /* FOOTER */

            .footer-inner {

                flex-direction: column;

                justify-content: center;

                text-align: center;

                gap: 15px;

            }


            .footer-institution {

                justify-content: center;

                text-align: left;

            }


            .footer-copyright {

                text-align: center;

            }

            .footer-meta {
                justify-items: center;
            }

            .footer-nav {
                justify-content: center;
            }

        }


        @media (max-width: 480px) {

            :root {

                --site-header-height: 72px;

            }




















            .hero-buttons {

                flex-direction: column;

                align-items: stretch;

            }


            .hero-buttons > a {

                min-height: 44px;

            }

        }


        @media (prefers-reduced-motion: reduce) {

            html {

                scroll-behavior: auto;

            }


            .hero {

                animation: none;

                background-position: center, center, 0% 50%;

            }


            .hero::before {

                animation: none;

                transform: none;

            }


            .hero::after {

                animation: none;

                transform: none;

            }


            .hero-particles span {

                animation: none;

                opacity: 0.35;

            }


            .site-header,
            .hero-title,
            .hero-description,
            .hero-buttons {

                animation: none;

            }


            *,
            *::before,
            *::after {

                transition-duration: 0.01ms !important;

            }

        }



        /* Homepage layout alignment */
        .container {
            width: 100%;
            max-width: 1200px;
            margin-inline: auto;
            padding-inline: 24px;
        }





















        html[data-theme="dark"] body .hero .hero-title {
            color: var(--pita-highlight) !important;
        }



        html[data-theme="dark"] body .site-header :where(a, button, [role="button"], input, select, textarea):focus-visible,
        html[data-theme="dark"] body .hero :where(a, button, [role="button"], input, select, textarea):focus-visible,
        html[data-theme="dark"] body .site-footer :where(a, button, [role="button"], input, select, textarea):focus-visible {
            outline-color: var(--pita-highlight) !important;
        }





















        .hero {
            padding-block: 72px;
        }

        .hero-inner {
            min-height: 0;
            gap: clamp(48px, 5vw, 64px);
        }

        .hero-title {
            max-width: 100%;
            font-size: clamp(2.5rem, 4.15vw, 3.625rem);
            letter-spacing: -0.03em;
            text-align: left;
            text-wrap: balance;
        }

        .hero-description {
            max-width: 60ch;
            margin-bottom: 24px;
            line-height: 1.6;
        }

        .hero-buttons {
            align-items: center;
            gap: 16px;
        }

        .primary-button,
        .secondary-button {
            width: auto;
            min-width: 200px;
            height: 48px;
            min-height: 48px;
            padding: 0 24px;
            border-radius: 12px;
            font-size: 16px;
            flex: 0 0 auto;
        }

        .hero-help {
            max-width: 60ch;
            margin-top: 8px;
            color: rgba(255, 255, 255, .94);
            font-size: 14px;
        }

        .hero-audience {
            max-width: 60ch;
            margin-top: 16px;
            color: rgba(255, 255, 255, .92);
            font-size: 15px;
        }











        @media (prefers-reduced-motion: reduce) {



        }

        @media (max-width: 991px) {


































            .hero {
                padding-block: 64px;
            }

            .hero-inner {
                grid-template-columns: minmax(0, 1fr);
                align-items: start;
                gap: 48px;
            }

            .hero-content {
                max-width: 720px;
            }
        }

        @media (max-width: 767px) {




            .hero-content {
                padding-inline: 0;
                text-align: left;
            }

            .hero-title,
            .hero-description {
                margin-inline: 0;
            }

            .hero-title {
                font-size: clamp(2.375rem, 8vw, 2.625rem);
            }

            .hero-buttons {
                justify-content: flex-start;
            }

        }


        @media (max-width: 480px) {


















            .hero {
                min-height: 0;
                padding-block: 64px;
            }

            .hero-inner {
                min-height: 0;
                gap: 48px;
            }

            .hero-content {
                min-height: clamp(30rem, 70svh, 38rem);
                display: flex;
                flex-direction: column;
                justify-content: center;
            }

            .hero-title {
                margin-bottom: 16px;
                font-size: clamp(2.125rem, 9vw, 2.5rem);
                line-height: 1.12;
            }

            .hero-description {
                max-width: 46ch;
                margin-bottom: 24px;
                font-size: 15px;
                line-height: 1.6;
            }

            .hero-buttons {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .hero-buttons > a {
                width: auto;
                min-width: 220px;
                max-width: 100%;
                min-height: 48px;
                align-self: flex-start;
            }

            .hero-help {
                margin-inline: 0;
                margin-top: 8px;
                font-size: 14px;
            }

            .hero-audience {
                margin: 16px 0 0;
                font-size: 15px;
                line-height: 1.6;
            }

            .hero-help a {
                overflow-wrap: anywhere;
            }
        }

        @media (max-width: 360px) {

        }

        @media (prefers-reduced-motion: reduce) {
            .main-navigation a,
            .primary-button,
            .secondary-button {
                transition-duration: .01ms !important;
            }
        }

    </style>

<link rel="stylesheet" href="/css/public-header.css?v=1">
<link rel="stylesheet" href="/css/public-transitions.css?v=3">
<script src="/js/public-transitions.js?v=1" defer></script>
</head>


<body id="home" class="home-hero">

<div id="pita-navigation-progress" class="pita-navigation-progress" aria-hidden="true"></div>
<p id="pita-navigation-status" class="pita-navigation-status" role="status" aria-live="polite"></p>

<!-- =====================================================
     HEADER
====================================================== -->

<?php require __DIR__ . '/includes/public-header.php'; ?>



<!-- =====================================================
     HERO
====================================================== -->

<section class="hero pressure-hero" aria-labelledby="pita-hero-title">

    <?php require __DIR__ . '/includes/hero-stars.php'; ?>

    <div class="container pita-content-width">

        <div class="hero-inner" data-public-page-content>

            <div class="hero-content">


                <h1 class="hero-title" id="pita-hero-title" tabindex="-1">
                    <span data-pressure-title>Smart Class Scheduling</span>
                    <em class="pressure-hero__accent">and Conflict Detection System</em>
                </h1>
                <div class="pressure-hero__details">
                <p class="hero-description">

                    Plan class schedules, instructors, rooms, and sections in one place. Check for conflicts before publishing.

                </p>


                    <div class="pressure-hero__actions">
                <div class="hero-buttons">
                    <a href="/index.php#about" class="primary-button btn">
                        Explore the system <span class="btn-arrow" aria-hidden="true">→</span>
                    </a>
                    <a href="/login" class="secondary-button btn" data-public-primary-cta>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" focusable="false"><path d="M14 4h5v16h-5M3 12h12m-4-4 4 4-4 4"/></svg>
                        Sign in to the system
                    </a>
                </div>

                    </div>
                </div>

            </div>

        </div>

    </div>

    <a class="pressure-hero__scroll" href="/index.php#about" aria-label="Scroll to About section">
        <span>Scroll</span>
        <span class="pressure-hero__scroll-line" aria-hidden="true"></span>
    </a>
</section>



<!-- =====================================================
     ABOUT
====================================================== -->

<section id="about" class="pita-editorial pita-editorial--about" aria-labelledby="about-title">
    <div class="container pita-content-width pita-editorial__split">
        <header class="pita-editorial__head" data-section-reveal>
            <p class="pita-editorial__eyebrow">About the system</p>
            <h2 id="about-title">About the <em>system</em></h2>
            <p class="pita-editorial__intro">Plan classes, check for conflicts, and publish an approved timetable from one workspace.</p>
        </header>
        <ol id="about-features" class="pita-editorial__rows" role="list">
            <li data-section-reveal>
                <span class="pita-editorial__index" aria-hidden="true">01</span>
                <div><h3>Class Schedules</h3><p>Build and review the weekly timetable by section.</p></div>
            </li>
            <li data-section-reveal>
                <span class="pita-editorial__index" aria-hidden="true">02</span>
                <div><h3>Conflict Detection</h3><p>Catch overlaps before publishing.</p></div>
            </li>
            <li data-section-reveal>
                <span class="pita-editorial__index" aria-hidden="true">03</span>
                <div><h3>Academic Records</h3><p>Keep programs, sections, and subjects together.</p></div>
            </li>
            <li data-section-reveal>
                <span class="pita-editorial__index" aria-hidden="true">04</span>
                <div><h3>Instructors and Rooms</h3><p>Match available instructors and spaces to each class.</p></div>
            </li>
        </ol>
    </div>
</section>

<section id="benefits" class="pita-editorial pita-editorial--benefits" aria-labelledby="benefits-title">
    <div class="container pita-content-width">
        <header class="pita-editorial__head" data-section-reveal>
            <p class="pita-editorial__eyebrow">Key System Benefits</p>
            <h2 id="benefits-title">Simplifying Academic <em>Scheduling</em></h2>
            <p class="pita-editorial__intro">Clearer handoffs help staff prepare each term, confirm room and instructor assignments, and share one approved timetable with the campus.</p>
        </header>
        <ol class="pita-editorial__columns" role="list">
            <li data-section-reveal>
                <span class="pita-editorial__number" aria-hidden="true">1</span>
                <h3>Fewer Double-Bookings</h3>
                <p>Spot room and instructor overlaps before a timetable is published, reducing last-minute changes.</p>
                <ul role="list">
                    <li>Protect class and lab teaching time.</li>
                    <li>Resolve clashes before they reach students.</li>
                </ul>
            </li>
            <li data-section-reveal>
                <span class="pita-editorial__number" aria-hidden="true">2</span>
                <h3>Faster Schedule Creation</h3>
                <p>Reuse linked academic, instructor, and room records to prepare schedules with fewer repeated steps.</p>
                <ul role="list">
                    <li>Start with current subject and section details.</li>
                    <li>Spend less time rechecking assignments.</li>
                </ul>
            </li>
            <li data-section-reveal>
                <span class="pita-editorial__number" aria-hidden="true">3</span>
                <h3>One Current Schedule Source</h3>
                <p>Print the final schedule by block, instructor or room from one saved timetable.</p>
                <ul role="list">
                    <li>View the latest schedule after signing in.</li>
                    <li>Reduce confusion from outdated copies.</li>
                </ul>
            </li>
        </ol>
    </div>
</section>



<!-- =====================================================
     FOOTER
====================================================== -->

<?php require __DIR__ . '/includes/footer.php'; ?>



<!-- =====================================================
     BOOTSTRAP
====================================================== -->






<script>

    (() => {

        const navigationLinks = Array.from(
            document.querySelectorAll(".main-navigation [data-section]")
        );

        const sections = navigationLinks
            .filter(link => link.dataset.section !== "home")
            .map(link => document.getElementById(link.dataset.section))
            .filter(Boolean);

        if (!navigationLinks.length || !sections.length) return;

        const setActiveSection = sectionId => {

            navigationLinks.forEach(link => {

                const active = link.dataset.section === sectionId;

                link.classList.toggle("is-active", active);

                if (active) {

                    link.setAttribute("aria-current", "location");

                } else {

                    link.removeAttribute("aria-current");

                }

            });

        };

        const updateActiveSection = () => {

            const marker = window.innerHeight * 0.44;
            let currentSection = "home";

            for (const section of sections) {

                const bounds = section.getBoundingClientRect();

                if (bounds.top <= marker) currentSection = section.id;

                if (bounds.top <= marker && bounds.bottom > marker) {

                    currentSection = section.id;

                    break;

                }

            }

            setActiveSection(currentSection);

        };

        let updateQueued = false;

        window.addEventListener("scroll", () => {

            if (updateQueued) return;

            updateQueued = true;

            window.requestAnimationFrame(() => {

                updateActiveSection();

                updateQueued = false;

            });

        }, { passive: true });

        window.addEventListener("resize", updateActiveSection, { passive: true });

        window.addEventListener("hashchange", updateActiveSection);

        updateActiveSection();

    })();

</script>



<script>document.documentElement.dataset.theme="light";</script><link rel="stylesheet" href="/css/theme-mode.min.css?v=37">
<script src="/js/loading.min.js?v=1" defer></script>
<script src="/js/hero-pressure.js?v=1" defer></script>
<script src="/js/home-header.js?v=3" defer></script>
<script src="/js/home-sections.js?v=1" defer></script>
</body>

</html>


