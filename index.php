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

        .site-header {

            background: linear-gradient(100deg, #f5f8ff 0%, #ffffff 42%, #ffffff 100%);

            position: sticky;

            top: 0;

            z-index: 100;

            box-shadow: 0 9px 26px rgba(0, 24, 74, 0.11);

        }


        .header-inner {

            min-height: 82px;

            display: flex;

            align-items: center;

            justify-content: space-between;

        }


        .institution {

            display: flex;

            align-items: center;

            gap: 13px;

            color: var(--text-dark);

            text-decoration: none;

        }


        .institution:hover {

            color: var(--text-dark);

        }


        .institution-logo {

            width: 52px;

            height: 52px;

            object-fit: contain;

        }


        .institution-name {

            line-height: 1.25;

        }


        .institution-name strong {

            display: block;

            color: #00005B;

            font-size: 16px;

            font-weight: 700;

        }


        .institution-name span {

            display: block;

            margin-top: 3px;

            font-size: 14px;

            color: var(--text-muted);

            font-weight: 500;

        }


        .main-navigation {

            display: flex;

            align-items: center;

            gap: 7px;

            padding: 5px;

            border: 1px solid #74839a;

            border-radius: 15px;

            background: #f3f7fd;

        }


        .main-navigation a {

            min-height: 44px;

            display: inline-flex;

            align-items: center;

            padding: 0 13px;

            border-radius: 10px;

            color: #17345d;

            font-size: 14px;

            font-weight: 600;

            text-decoration: none;

            transition: background-color 180ms ease, color 180ms ease, transform 180ms ease;

        }


        .main-navigation a:not(.login-badge):hover {

            background: #ffffff;

            color: #00005B;

        }


        .main-navigation a.is-active:not(.login-badge) {

            background: #dceaff;

            color: #0644a8;

            box-shadow: inset 0 -2px #0750c0;

        }


        .main-navigation a:focus-visible,
        .institution:focus-visible {

            border-radius: 6px;

            outline: 3px solid #0750c0;

            outline-offset: 3px;

        }

        .navigation-toggle {
            display: none;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 0 14px;
            border: 1px solid #74839a;
            border-radius: 10px;
            background: #ffffff;
            color: #17345d;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        .navigation-toggle[hidden] {
            display: none !important;
        }

        :where(a, button, [role="button"], input, select, textarea):focus-visible {
            outline: 3px solid #0750c0;
            outline-offset: 3px;
        }

        .hero :where(a, button):focus-visible,
        .welcome-section :where(a, button):focus-visible,
        .site-footer :where(a, button):focus-visible {
            outline-color: var(--pita-highlight);
        }


        /* =====================================================
           LOGIN BADGE
        ====================================================== */

        .login-badge {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 6px;

            padding: 7px 14px;

            border: 1px solid #0750c0;

            border-radius: 11px;

            min-height: 46px;

            background: #0750c0;

            color: #ffffff !important;

            font-size: 14px !important;

            font-weight: 600 !important;

            text-decoration: none;

            transition: 0.2s ease;

            box-shadow: 0 5px 14px rgba(7, 80, 192, 0.2);

        }


        .login-badge:hover {

            background: #00005B;

            border-color: #00005B;

            color: #ffffff !important;

            box-shadow: 0 8px 18px rgba(7, 80, 192, 0.28);

            transform: translateY(-1px);

        }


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

            background:
                radial-gradient(ellipse at 82% 20%, rgba(7, 80, 192, 0.28) 0%, rgba(7, 80, 192, 0) 38%),
                radial-gradient(ellipse at 38% 90%, rgba(20, 93, 205, 0.30) 0%, rgba(20, 93, 205, 0) 44%),
                linear-gradient(118deg, #00005B 0%, #063b9d 48%, #0750c0 100%);

            background-size: 100% 100%, 100% 100%, 220% 220%;

            background-position: center, center, 100% 50%;

            animation: hero-gradient-arrive 850ms cubic-bezier(0.16, 1, 0.3, 1) both;

            color: #ffffff;

            overflow: hidden;

        }


        .hero::before {

            content: "";

            position: absolute;

            inset: -8%;

            z-index: 0;

            pointer-events: none;

            opacity: 0.78;

            will-change: transform;

            background:
                radial-gradient(ellipse at 24% 32%, rgba(63, 143, 255, 0.58) 0%, rgba(63, 143, 255, 0) 34%),
                radial-gradient(ellipse at 72% 64%, rgba(7, 80, 192, 0.58) 0%, rgba(7, 80, 192, 0) 38%),
                radial-gradient(ellipse at 83% 16%, rgba(116, 202, 255, 0.38) 0%, rgba(116, 202, 255, 0) 25%);

            transform: translate3d(-3.8%, -2%, 0) scale(1.04);

            animation: ambient-gradient-flow 9s ease-in-out infinite alternate;

        }


        .hero::after {

            content: "";

            position: absolute;

            inset: -28%;

            z-index: 0;

            pointer-events: none;

            opacity: 0.88;

            background:
                radial-gradient(ellipse at 18% 76%, rgba(7, 80, 192, 0.60) 0%, rgba(7, 80, 192, 0) 23%),
                radial-gradient(ellipse at 84% 34%, rgba(116, 202, 255, 0.48) 0%, rgba(116, 202, 255, 0) 25%),
                radial-gradient(ellipse at 53% 52%, rgba(44, 119, 255, 0.42) 0%, rgba(44, 119, 255, 0) 29%);

            filter: blur(22px);

            transform: translate3d(-5%, 3%, 0) scale(0.96);

            animation: ambient-light-drift 12s ease-in-out infinite alternate;

        }

        html[data-theme="dark"] body .hero.hero::before {
            opacity: .38 !important;
        }

        html[data-theme="dark"] body .hero.hero::after {
            opacity: .22 !important;
        }


        .hero-particles {

            position: absolute;

            inset: 0;

            z-index: 0;

            overflow: hidden;

            pointer-events: none;

        }


        .hero-particles span {

            position: absolute;

            width: 4px;

            height: 4px;

            border-radius: 50%;

            background: rgba(205, 231, 255, 0.92);

            box-shadow: 0 0 11px rgba(116, 202, 255, 0.9);

            opacity: 0;

            will-change: transform, opacity;

            animation: hero-particle-drift var(--particle-duration, 7s) ease-in-out var(--particle-delay, 0s) infinite;

        }


        .hero-particles span:nth-child(1) { left: 12%; top: 22%; --particle-x: 23px; --particle-y: -28px; --particle-duration: 6s; }
        .hero-particles span:nth-child(2) { left: 28%; top: 74%; --particle-x: -18px; --particle-y: -34px; --particle-duration: 7.4s; --particle-delay: -2s; }
        .hero-particles span:nth-child(3) { left: 47%; top: 18%; --particle-x: 15px; --particle-y: -24px; --particle-duration: 5.6s; --particle-delay: -3s; }
        .hero-particles span:nth-child(4) { left: 61%; top: 82%; --particle-x: 21px; --particle-y: -25px; --particle-duration: 8s; --particle-delay: -1s; }
        .hero-particles span:nth-child(5) { left: 76%; top: 23%; --particle-x: -24px; --particle-y: -32px; --particle-duration: 6.7s; --particle-delay: -4s; }
        .hero-particles span:nth-child(6) { left: 89%; top: 68%; --particle-x: -14px; --particle-y: -27px; --particle-duration: 5.9s; --particle-delay: -2.5s; }
        .hero-particles span:nth-child(7) { left: 37%; top: 46%; --particle-x: -16px; --particle-y: -36px; --particle-duration: 7.8s; --particle-delay: -5s; }
        .hero-particles span:nth-child(8) { left: 55%; top: 59%; --particle-x: 23px; --particle-y: -21px; --particle-duration: 6.3s; --particle-delay: -1.5s; }
        .hero-particles span:nth-child(9) { left: 7%; top: 66%; --particle-x: 14px; --particle-y: -23px; --particle-duration: 7.1s; --particle-delay: -3.5s; }
        .hero-particles span:nth-child(10) { left: 95%; top: 41%; --particle-x: -20px; --particle-y: -30px; --particle-duration: 8.2s; --particle-delay: -2.8s; }
        .hero-particles span:nth-child(11) { left: 18%; top: 42%; --particle-x: 48px; --particle-y: -42px; --particle-duration: 9s; --particle-delay: -4s; }
        .hero-particles span:nth-child(12) { left: 34%; top: 86%; --particle-x: -38px; --particle-y: -44px; --particle-duration: 8s; --particle-delay: -6s; }
        .hero-particles span:nth-child(13) { left: 73%; top: 91%; --particle-x: 32px; --particle-y: -52px; --particle-duration: 10s; --particle-delay: -3s; }
        .hero-particles span:nth-child(14) { left: 88%; top: 17%; --particle-x: -45px; --particle-y: 28px; --particle-duration: 9s; --particle-delay: -6s; }


        .hero-particles span:nth-child(2n) {

            width: 3px;

            height: 3px;

            background: var(--pita-highlight);

            box-shadow: 0 0 10px color-mix(in srgb, var(--pita-highlight) 72%, transparent);

        }


        @keyframes hero-particle-drift {

            0%, 100% { opacity: 0.12; transform: translate3d(0, 0, 0) scale(0.7); }

            45% { opacity: 0.9; }

            55% { opacity: 0.9; transform: translate3d(var(--particle-x), var(--particle-y), 0) scale(1); }

        }


        @keyframes ambient-light-drift {

            from {

                transform: translate3d(-12%, 7%, 0) rotate(-8deg) scale(.96);

            }

            to {

                transform: translate3d(12%, -7%, 0) rotate(8deg) scale(1.08);

            }

        }


        .site-header {

            animation: header-arrive 300ms cubic-bezier(0.16, 1, 0.3, 1) both;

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


        @keyframes ambient-gradient-flow {

            from {

                transform: translate3d(-9%, -6%, 0) scale(1.12);

            }

            to {

                transform: translate3d(9%, 6%, 0) scale(1.18);

            }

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
           WELCOME / HIGHLIGHTS
        ====================================================== */

        .welcome-section {

            scroll-margin-top: calc(var(--site-header-height) + 8px);

            min-height: 58vh;

            min-height: 58svh;

            display: flex;

            align-items: center;

            padding:
                68px 0;

            background: #00005B;

            border-top:
                1px solid var(--border);

            border-bottom:
                1px solid var(--border);

        }


        .welcome-section > .container {

            width: 100%;

        }




        .welcome-heading {

            max-width: 900px;

            margin:
                0 auto 38px;

            text-align: center;

        }


        .welcome-label {

            margin-bottom: 9px;

            color: #ffffff;

            font-size: 14px;

            font-weight: 700;

            text-transform: uppercase;

            letter-spacing: 0.8px;

        }


        #benefits .welcome-heading h2 {

            margin:
                0 0 12px;

            color: #fff;

            font-size: clamp(32px, 2.6vw, 36px);

            font-weight: 700;

            line-height: 1.25;

        }


        .welcome-heading p {

            margin: 0;

            color: #ffffff;

            font-size: 16px;

            line-height: 1.75;

        }


        .welcome-highlights {

            display: grid;

            grid-template-columns:
                repeat(3, minmax(0, 1fr));

            gap: 20px;

        }


        .welcome-highlight {

            display: flex;

            align-items: flex-start;

            gap: 17px;

            min-height: 220px;

            padding: 24px 22px;

            border: 1px solid #8998ad;

            border-radius: 16px;

            background: rgba(255, 255, 255, 0.07);

            box-shadow: 0 14px 30px rgba(0, 0, 40, 0.16);

            transition: transform 220ms ease, background-color 220ms ease, border-color 220ms ease, box-shadow 220ms ease;

        }


        .welcome-highlight:hover {

            transform: translateY(-4px);

            background: rgba(255, 255, 255, 0.11);

            border-color: color-mix(in srgb, var(--pita-highlight) 48%, transparent);

            box-shadow: 0 20px 34px rgba(0, 0, 40, 0.24);

        }


        .welcome-icon {

            flex-shrink: 0;

            width: 48px;

            height: 48px;

            display: flex;

            align-items: center;

            justify-content: center;

            border: 1px solid color-mix(in srgb, var(--pita-highlight) 32%, transparent);

            border-radius: 13px;

            background: color-mix(in srgb, var(--pita-highlight) 10%, transparent);

            color: var(--pita-highlight);

            font-size: 23px;

        }


        .welcome-highlight h3 {

            margin:
                1px 0 7px;

            color: #ffffff;

            font-size: 17px;

            font-weight: 700;

        }


        .welcome-highlight p {

            margin: 0;

            color: #ffffff;

            font-size: 16px;

            line-height: 1.7;

        }


        .welcome-details {

            display: grid;

            gap: 9px;

            margin: 14px 0 0;

            padding: 0;

            list-style: none;

        }


        .welcome-details li {

            display: grid;
            grid-template-columns: 6px minmax(0, 1fr);
            column-gap: 10px;

            padding: 0;

            color: rgba(255, 255, 255, 0.88);

            font-size: 14px;

            line-height: 1.55;

        }


        .welcome-details li::before {

            content: "";

            margin-top: .58em;

            width: 6px;

            height: 6px;

            border-radius: 50%;

            background: var(--accent);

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


            .header-inner {

                min-height: 70px;
                flex-wrap: wrap;
                gap: 8px;

            }


            .institution-logo {

                width: 43px;

                height: 43px;

            }


            .institution-name strong {

                font-size: 14px;

            }


            .institution-name span {

                font-size: 14px;

            }


            .main-navigation {

                width: 100%;
                flex-wrap: wrap;
                justify-content: flex-end;
                gap: 6px;

            }

            .main-navigation .navigation-toggle {
                display: inline-flex;
                min-width: 104px;
            }

            .site-header.has-mobile-nav .main-navigation:not(.is-open) a {
                display: none;
            }

            .main-navigation.is-open a {
                width: 100%;
                justify-content: flex-start;
                font-size: 14px;
            }

            .main-navigation.is-open .login-badge {
                justify-content: center;
                font-size: 14px !important;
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

            .login-badge {

                padding: 6px 12px;

                font-size: 14px !important;


                min-height: 44px;

            }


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


            /* WELCOME */

            .welcome-section {

                min-height: auto;

                padding:
                    32px 0;

            }


            .welcome-heading {

                margin-bottom: 18px;

            }


            .welcome-heading h2 {

                font-size: 24px;

            }


            .welcome-heading p {

                font-size: 14px;
                line-height: 1.5;

            }


            .welcome-highlights {

                grid-template-columns: 1fr;

                gap: 10px;

            }


            .welcome-highlight {

                min-height: 0;

                gap: 10px;
                padding: 12px;
                border-radius: 12px;

            }

            .welcome-icon {
                width: 34px;
                height: 34px;
                border-radius: 9px;
                font-size: 18px;
            }

            .welcome-highlight h3 {
                margin-bottom: 4px;
                font-size: 16px;
            }

            .welcome-highlight p {
                font-size: 14px;
                line-height: 1.5;
            }

            .welcome-details {
                gap: 3px;
                margin-top: 8px;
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


            .institution-name {

                min-width: 0;

            }


            .institution-name strong {

                max-width: none;

                font-size: 14px;

                line-height: 1.15;

            }


            .institution-name span {

                display: block;

            }


            .main-navigation {

                width: 100%;

                justify-content: flex-end;

                gap: 8px;

                padding-top: 4px;

                border-top: 1px solid var(--border);

            }


            .main-navigation a {

                min-height: 44px;

                padding: 0 8px;

                font-size: 14px;

            }


            .login-badge {

                padding: 6px 12px;

                font-size: 14px !important;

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

        .header-inner {
            min-height: 82px;
            gap: 24px;
        }

        .institution-name strong {
            white-space: nowrap;
        }

        .site-header .pita-header-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 16px;
            min-width: 0;
            margin-inline-start: auto;
        }

        .main-navigation {
            display: flex;
            align-items: center;
            gap: 24px;
            padding: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
        }

        html[data-theme] body .site-header .main-navigation {
            padding: 0 !important;
            border: 0 !important;
            background: transparent !important;
        }

        .main-navigation a:not(.login-badge) {
            position: relative;
            min-height: 40px;
            padding: 0;
            border-radius: 0;
            background: transparent;
            color: #17345d;
        }

        .main-navigation a.is-active:not(.login-badge) {
            color: #0644a8;
            background: transparent;
            box-shadow: inset 0 -3px var(--pita-blue);
        }

        html[data-theme] body .site-header .main-navigation a.is-active:not(.login-badge),
        html[data-theme] body .site-header .main-navigation a:not(.login-badge):hover {
            color: var(--theme-text, #17345d) !important;
            background: transparent !important;
        }

        html[data-theme] body .site-header .main-navigation a.is-active:not(.login-badge) {
            box-shadow: inset 0 -3px var(--pita-blue);
        }

        html[data-theme="dark"] body .site-header .main-navigation a.is-active:not(.login-badge) {
            box-shadow: inset 0 -3px var(--pita-highlight);
        }

        html[data-theme="dark"] body .hero .hero-title {
            color: var(--pita-highlight) !important;
        }

        html[data-theme="dark"] body .site-header .navigation-toggle {
            border-color: #8fb8e7;
            background: var(--theme-surface, #0b0e13);
            color: var(--theme-text, #f1f4f8);
        }

        html[data-theme="dark"] body .site-header :where(a, button, [role="button"], input, select, textarea):focus-visible,
        html[data-theme="dark"] body .hero :where(a, button, [role="button"], input, select, textarea):focus-visible,
        html[data-theme="dark"] body .welcome-section :where(a, button, [role="button"], input, select, textarea):focus-visible,
        html[data-theme="dark"] body .site-footer :where(a, button, [role="button"], input, select, textarea):focus-visible {
            outline-color: var(--pita-highlight) !important;
        }

        .login-badge {
            width: auto;
            min-width: 0;
            height: 40px;
            min-height: 40px;
            padding: 0 16px;
            border-radius: 10px;
            font-size: 16px !important;
        }

        .navigation-toggle {
            min-height: 44px;
        }

        .site-header .pita-theme-control {
            height: 40px;
            gap: 4px;
            margin: 0;
            padding: 0 !important;
            border: 0 !important;
            border-radius: 0;
            background: transparent !important;
            box-shadow: none !important;
        }

        .site-header .pita-theme-switch {
            width: 68px;
            height: 40px;
            flex-basis: 68px;
            border: 2px solid #17345d;
        }

        .site-header .pita-theme-thumb {
            top: 5px;
            left: 5px;
        }

        .site-header .pita-theme-control[data-mode="dark"] .pita-theme-thumb {
            transform: translateX(28px);
        }

        html[data-theme="dark"] body .site-header .pita-theme-label {
            color: #c3cfde !important;
        }

        html[data-theme="dark"] body .site-header .pita-theme-control[data-mode="dark"] .pita-theme-label[data-theme-label="dark"] {
            color: #f1f4f8 !important;
        }

        html[data-theme="dark"] body .site-header .pita-theme-switch {
            border-color: var(--pita-highlight) !important;
        }

        html[data-theme="dark"] body .site-header .pita-theme-star {
            background: #b8e9ff !important;
            box-shadow: 0 0 5px color-mix(in srgb, var(--pita-highlight) 85%, transparent) !important;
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

        .directory-heading,
        .directory-icon {
            display: none;
        }

        .nav-glyph {
            display: grid;
            gap: 4px;
            width: 18px;
        }

        .nav-glyph span {
            height: 2px;
            border-radius: 2px;
            background: currentColor;
            transition: transform 220ms ease, opacity 150ms ease;
        }

        @keyframes directory-open {
            from { opacity: 0; transform: translateY(-6px) scale(.96); }
            to { opacity: 1; transform: none; }
        }

        @keyframes directory-link-in {
            from { opacity: 0; transform: translateX(8px); }
            to { opacity: 1; transform: none; }
        }

        @media (prefers-reduced-motion: reduce) {
            .site-header.has-mobile-nav .main-navigation.is-open,
            .site-header.has-mobile-nav .main-navigation.is-open a {
                animation: none;
            }

            .nav-glyph span {
                transition: none;
            }
        }

        @media (max-width: 991px) {
            .header-inner {
                position: relative;
                gap: 16px;
            }

            .site-header.has-mobile-nav .main-navigation {
                display: none;
            }

            .site-header.has-mobile-nav .navigation-toggle:not([hidden]) {
                display: inline-grid;
                grid-auto-flow: column;
                place-items: center;
            }

            .navigation-toggle {
                min-width: 44px;
                padding-inline: 10px;
            }

            .navigation-toggle[aria-expanded="true"] .nav-glyph span:first-child {
                transform: translateY(6px) rotate(45deg);
            }

            .navigation-toggle[aria-expanded="true"] .nav-glyph span:nth-child(2) {
                transform: scaleX(0);
                opacity: 0;
            }

            .navigation-toggle[aria-expanded="true"] .nav-glyph span:last-child {
                transform: translateY(-6px) rotate(-45deg);
            }

            .site-header.has-mobile-nav .main-navigation.is-open {
                --directory-accent: #0750c0;
                --directory-soft: #e8f1ff;
                --directory-line: #c3d3eb;
                position: absolute;
                top: calc(100% + 8px);
                inset-inline-end: 0;
                z-index: 110;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                justify-content: stretch;
                align-items: stretch;
                width: min(350px, 100%);
                max-height: min(440px, 72svh);
                overflow: auto;
                gap: 8px;
                padding: 12px !important;
                border: 1px solid var(--directory-line) !important;
                border-radius: 16px;
                background: var(--theme-surface, #fff) !important;
                box-shadow: 0 18px 42px rgba(6, 23, 67, .24);
                transform-origin: top right;
                animation: directory-open 280ms cubic-bezier(.2, .8, .3, 1) both;
            }

            html[data-theme="dark"] body .site-header.has-mobile-nav .main-navigation.is-open {
                --directory-accent: #8dd8ff;
                --directory-soft: #1b324d;
                --directory-line: #52718d;
            }

            .site-header.has-mobile-nav .main-navigation.is-open .directory-heading {
                display: block;
                grid-column: 1 / -1;
                padding: 4px 8px 8px;
                border-bottom: 1px solid var(--directory-line);
                color: var(--directory-accent);
                font-size: 13px;
                font-weight: 700;
            }

            .site-header.has-mobile-nav .main-navigation.is-open a {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                grid-template-rows: 1fr auto;
                align-items: end;
                gap: 5px 8px;
                width: 100%;
                min-height: 76px;
                padding: 8px 10px;
                border-radius: 9px;
                animation: directory-link-in 240ms ease-out both;
            }

            .site-header.has-mobile-nav .main-navigation.is-open a:nth-of-type(2) { animation-delay: 35ms; }
            .site-header.has-mobile-nav .main-navigation.is-open a:nth-of-type(3) { animation-delay: 70ms; }
            .site-header.has-mobile-nav .main-navigation.is-open a:nth-of-type(4) { animation-delay: 105ms; }

            .site-header.has-mobile-nav .main-navigation.is-open .directory-icon {
                display: grid;
                grid-column: 1 / -1;
                align-self: start;
                place-items: center;
                width: 30px;
                height: 30px;
                border-radius: 7px;
                background: var(--directory-soft);
                color: var(--directory-accent);
            }

            .site-header.has-mobile-nav .main-navigation.is-open a.is-active:not(.login-badge) {
                box-shadow: inset 0 0 0 1px var(--directory-line);
            }

            .site-header.has-mobile-nav .main-navigation.is-open a::after {
                content: "";
                width: 7px;
                height: 7px;
                margin-inline-end: 6px;
                align-self: center;
                border-top: 1px solid currentColor;
                border-right: 1px solid currentColor;
                transform: rotate(45deg);
            }

            .site-header.has-mobile-nav .main-navigation.is-open .login-badge {
                height: auto;
                background-image: repeating-linear-gradient(135deg, transparent 0 8px, #fff2 8px 9px);
            }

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
            html[data-theme] body .site-header .header-inner {
                padding-bottom: 0 !important;
            }

            html[data-theme] body .site-header .pita-theme-control--in-header {
                position: static !important;
                inset: auto !important;
            }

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
            html[data-theme] body .site-header .header-inner {
                min-height: 0;
                display: grid;
                grid-template-columns: minmax(0, 1fr) max-content;
                align-items: center;
                width: max-content;
                max-width: 100%;
                margin-inline: auto;
                gap: 12px;
                padding-block: 10px !important;
            }

            .institution {
                width: auto;
                min-width: 0;
                gap: 8px;
            }

            .institution-logo {
                width: 40px;
                height: 40px;
                flex: none;
            }

            .institution-name {
                min-width: 0;
            }

            .institution-name strong {
                white-space: normal;
                font-size: 12px;
            }

            .institution-name span {
                margin-top: 2px;
                font-size: 11px;
            }

            .site-header .header-inner > .pita-header-actions {
                width: auto;
                min-width: 0;
                gap: 8px;
                justify-content: flex-end;
                margin-inline-start: 0;
            }

            .navigation-toggle {
                width: 44px;
                min-width: 44px;
                padding: 0;
            }

            .navigation-toggle-label {
                display: none;
            }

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
            .institution-name span {
                display: none;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .main-navigation a,
            .primary-button,
            .secondary-button {
                transition-duration: .01ms !important;
            }
        }

        #about {
            --about-ink: #07184b;
            --about-muted: #374d69;
            --about-line: #c3d0e2;
            --about-icon: #0750c0;
            --about-panel: #0a2764;
            --about-grid: #f4f7ff;
            --about-grid-ink: #142b4c;
            --about-grid-line: #d0ddf0;
            --about-class: #a4cdfb;
            --about-lab: #ffe78a;
        }

        html[data-theme="dark"] #about {
            --about-ink: #f1f5fd;
            --about-muted: #bdcce0;
            --about-line: #485c76;
            --about-icon: #91c8ff;
            --about-panel: #122b52;
            --about-grid: #101d31;
            --about-grid-ink: #edf4ff;
            --about-grid-line: #3b506e;
            --about-class: #4a84c5;
            --about-lab: #d9b751;
        }


        .about-intro {
            margin-bottom: clamp(22px, 4vw, 36px);
        }

        .about-intro h2 {
            margin: 0 0 10px;
            color: var(--about-ink);
            font-size: clamp(1.75rem, 4vw, 2.75rem);
            line-height: 1.12;
        }

        .about-intro p,
        .about-feature p {
            margin: 0;
            color: var(--about-muted);
        }

        .about-layout {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: clamp(18px, 4vw, 40px);
        }

        .about-schedules {
            padding: clamp(16px, 4vw, 32px);
            border-radius: 14px;
            background: var(--about-panel);
        }

        .about-feature {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            align-items: start;
            gap: 14px;
        }

        .about-feature > i {
            display: grid;
            width: 44px;
            height: 44px;
            place-items: center;
            border: 1px solid currentColor;
            border-radius: 10px;
            color: var(--about-icon);
            font-size: 20px;
        }

        .about-feature h3 {
            margin: 0 0 4px;
            color: var(--about-ink);
            font-size: clamp(1.125rem, 2.1vw, 1.4rem);
            line-height: 1.2;
        }

        #about .about-schedules .about-feature :is(h3, i) {
            color: #fff;
        }

        .about-schedules .about-feature p {
            color: #e2edff;
        }

        .about-feature-list {
            display: grid;
        }

        .about-feature-list > .about-feature {
            align-content: center;
            padding-block: 16px;
        }

        .about-feature-list > .about-feature + .about-feature {
            border-top: 1px solid var(--about-line);
        }

        .about-timetable {
            width: 100%;
            margin-top: 20px;
            overflow: hidden;
            border-collapse: separate;
            border-spacing: 0;
            border-radius: 8px;
            table-layout: fixed;
            background: var(--about-grid);
            color: var(--about-grid-ink);
            font-size: clamp(.75rem, 1.8vw, .875rem);
            text-align: center;
        }

        .about-timetable :is(th, td) {
            height: 32px;
            padding: 3px;
        }

        .about-timetable tbody :is(th, td) {
            border-top: 1px solid var(--about-grid-line);
        }

        .about-timetable tr > * + * {
            border-inline-start: 1px solid var(--about-grid-line);
        }

        .about-timetable tbody td::before {
            display: block;
            height: 19px;
            border-radius: 4px;
            content: "";
        }

        .about-timetable td.about-class::before { background: var(--about-class); }
        .about-timetable td.about-lab::before { background: var(--about-lab); }

        @media (max-width: 767px) {
            .about-layout {
                grid-template-columns: minmax(0, 1fr);
                gap: 4px;
            }

            .about-feature > i {
                width: 38px;
                height: 38px;
                font-size: 18px;
            }
        }

    </style>

</head>


<body id="home" class="home-hero">

<div id="pita-navigation-progress" class="pita-navigation-progress" aria-hidden="true"></div>
<p id="pita-navigation-status" class="pita-navigation-status" role="status" aria-live="polite"></p>

<!-- =====================================================
     HEADER
====================================================== -->

<header class="site-header">

    <div class="container pita-content-width">

        <div class="header-inner">


            <a
                href="/index.php"
                class="institution"
                aria-label="Polytechnic Institute of Tabaco home"
            >

                <img
                    src="/img/pita-optimized.webp"
                    alt="Polytechnic Institute of Tabaco"
                    class="institution-logo"
                    width="52"
                    height="52"
                    fetchpriority="high"
                >

                <div class="institution-name">

                    <strong>
                        Polytechnic Institute of Tabaco
                    </strong>

                    <span>
                        Smart Class Scheduling
                    </span>

                </div>

            </a>


            <div class="pita-header-actions">
                <button
                    class="navigation-toggle"
                    type="button"
                    aria-expanded="false"
                    aria-controls="homepage-navigation"
                    aria-label="Open navigation menu"
                    hidden
                >
                    <span class="navigation-toggle-label">Menu</span>
                    <span class="nav-glyph" aria-hidden="true"><span></span><span></span><span></span></span>
                </button>

                <nav class="main-navigation" id="homepage-navigation" aria-label="Homepage navigation">
                    <span class="directory-heading" aria-hidden="true">Explore PITA</span>
                    <a href="/index.php#home" data-section="home" class="is-active" aria-current="location"><i class="directory-icon bi bi-house-door" aria-hidden="true"></i><span>Home</span></a>
                    <a href="/index.php#about" data-section="about"><i class="directory-icon bi bi-compass" aria-hidden="true"></i><span>About</span></a>
                    <a href="/index.php#benefits" data-section="benefits"><i class="directory-icon bi bi-calendar-check" aria-hidden="true"></i><span>Benefits</span></a>
                    <a href="/login" class="login-badge btn btn-login"><i class="directory-icon bi bi-box-arrow-in-right" aria-hidden="true"></i><span>Login</span></a>
                </nav>
            </div>


        </div>

    </div>

</header>



<!-- =====================================================
     HERO
====================================================== -->

<section class="hero pressure-hero" aria-labelledby="pita-hero-title">

    <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="container pita-content-width">

        <div class="hero-inner">

            <div class="hero-content">


                <h1 class="hero-title" id="pita-hero-title">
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
                    <a href="/login" class="secondary-button btn">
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

<section id="about" class="content-section" aria-labelledby="about-title">
    <div class="container pita-content-width">
        <div class="about-intro">
            <h2 id="about-title">About the System</h2>
            <p>Plan classes, check for conflicts, and publish an approved timetable from one workspace.</p>
        </div>

        <div id="about-features" class="about-layout">
            <div class="about-schedules">
                <div class="about-feature">
                    <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                    <div><h3>Class Schedules</h3><p>Build and review the weekly timetable by section.</p></div>
                </div>

                <table class="about-timetable" aria-hidden="true">
                    <thead>
                        <tr><td></td><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th></tr>
                    </thead>
                    <tbody>
                        <tr><th>8:00</th><td class="about-class"></td><td></td><td class="about-lab"></td><td class="about-class"></td></tr>
                        <tr><th>9:00</th><td></td><td class="about-class"></td><td class="about-class"></td><td></td></tr>
                        <tr><th>10:00</th><td class="about-lab"></td><td></td><td></td><td class="about-lab"></td></tr>
                    </tbody>
                </table>
            </div>

            <div class="about-feature-list">
                <div class="about-feature">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    <div><h3>Conflict Detection</h3><p>Catch overlaps before publishing.</p></div>
                </div>
                <div class="about-feature">
                    <i class="bi bi-people" aria-hidden="true"></i>
                    <div><h3>Academic Records</h3><p>Keep programs, sections, and subjects together.</p></div>
                </div>
                <div class="about-feature">
                    <i class="bi bi-person-workspace" aria-hidden="true"></i>
                    <div><h3>Instructors and Rooms</h3><p>Match available instructors and spaces to each class.</p></div>
                </div>
            </div>
        </div>
    </div>
</section>



<!-- =====================================================
     KEY SYSTEM BENEFITS
====================================================== -->

<section
    id="benefits"
    class="welcome-section"
>

    <div class="container pita-content-width">

        <div class="welcome-box">


            <!-- =================================================
                 BENEFITS HEADING
            ================================================== -->

            <div class="welcome-heading">

                <p class="welcome-label">

                    Key System Benefits

                </p>


                <h2>

                    Simplifying Academic Scheduling

                </h2>


                <p>

                    Clearer handoffs help staff prepare each term, confirm room and instructor
                    assignments, and share one approved timetable with the campus.

                </p>

            </div>



            <!-- =================================================
                 BENEFITS
            ================================================== -->

            <div class="welcome-highlights">


                <!-- BENEFIT 1 -->

                <div class="welcome-highlight">

                    <div class="welcome-icon">

                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7 3v4m10-4v4M4 10h16m-9 5 2 2 4-4M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z"/></svg>

                    </div>

                    <div>

                        <h3>
                            Fewer Double-Bookings
                        </h3>

                        <p>

                            Spot room and instructor overlaps before a timetable is published, reducing last-minute changes.

                        </p>

                        <ul class="welcome-details">
                            <li>Protect class and lab teaching time.</li>
                            <li>Resolve clashes before they reach students.</li>
                        </ul>

                    </div>

                </div>



                <!-- BENEFIT 2 -->

                <div class="welcome-highlight">

                    <div class="welcome-icon">

                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 22s7-4 7-11V6l-7-3-7 3v5c0 7 7 11 7 11Zm-3-10 2 2 4-4"/></svg>

                    </div>

                    <div>

                        <h3>
                            Faster Schedule Creation
                        </h3>

                        <p>

                            Reuse linked academic, instructor, and room records to prepare schedules with fewer repeated steps.

                        </p>

                        <ul class="welcome-details">
                            <li>Start with current subject and section details.</li>
                            <li>Spend less time rechecking assignments.</li>
                        </ul>

                    </div>

                </div>



                <!-- BENEFIT 3 -->

                <div class="welcome-highlight">

                    <div class="welcome-icon">

                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 8v4m-7 4v-4h14v4M10 3h4v5h-4zM3 16h4v5H3zm14 0h4v5h-4z"/></svg>

                    </div>

                    <div>

                        <h3>
                            One Current Schedule Source
                        </h3>

                        <p>

                            Print the final schedule by block, instructor or room from one saved timetable.

                        </p>

                        <ul class="welcome-details">
                            <li>View the latest schedule after signing in.</li>
                            <li>Reduce confusion from outdated copies.</li>
                        </ul>

                    </div>

                </div>


            </div>

        </div>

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

        const header = document.querySelector(".site-header");
        const navigation = document.getElementById("homepage-navigation");
        const toggle = header?.querySelector(".navigation-toggle");
        const label = toggle?.querySelector(".navigation-toggle-label");
        const mobileQuery = window.matchMedia("(max-width: 991px)");
        if (!header || !navigation || !toggle || !label) return;

        const setExpanded = expanded => {
            navigation.classList.toggle("is-open", expanded);
            toggle.setAttribute("aria-expanded", String(expanded));
            toggle.setAttribute("aria-label", expanded ? "Close navigation menu" : "Open navigation menu");
            label.textContent = expanded ? "Close" : "Menu";
        };

        const updateForViewport = () => {
            header.classList.add("has-mobile-nav");
            toggle.hidden = !mobileQuery.matches;
            if (!mobileQuery.matches) setExpanded(false);
        };

        toggle.addEventListener("click", () => {
            setExpanded(toggle.getAttribute("aria-expanded") !== "true");
        });

        navigation.addEventListener("click", event => {
            if (mobileQuery.matches && event.target.closest("a")) setExpanded(false);
        });

        document.addEventListener("pointerdown", event => {
            if (mobileQuery.matches && !header.contains(event.target)) setExpanded(false);
        });

        document.addEventListener("keydown", event => {
            if (event.key === "Escape" && toggle.getAttribute("aria-expanded") === "true") {
                setExpanded(false);
                toggle.focus();
            }
        });

        if (typeof mobileQuery.addEventListener === "function") {
            mobileQuery.addEventListener("change", updateForViewport);
        } else {
            mobileQuery.addListener(updateForViewport);
        }

        updateForViewport();

    })();

</script>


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



<script>document.documentElement.dataset.theme="light";</script><link rel="stylesheet" href="/css/theme-mode.min.css?v=33">
<script src="/js/loading.min.js?v=1" defer></script>
<script src="/js/hero-pressure.js?v=1" defer></script>
<script src="/js/home-header.js?v=2" defer></script>
</body>

</html>


