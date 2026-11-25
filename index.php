<?php
if (PHP_SAPI !== 'cli' && getenv('PITA_PROFILE_REQUESTS') === '1') {
    require_once __DIR__ . '/config/request-timing.php';
}
$contactEmail = getenv('CONTACT_EMAIL') ?: 'registrar@example.com';
?>
<!DOCTYPE html>
<html lang="en">

<head>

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

    <link rel="preload" as="image" href="/img/pita-optimized.png">
    <link rel="preload" as="style" href="/css/style.min.css">
    <link rel="stylesheet" href="/css/loading.min.css?v=1">


    <!-- =====================================================
         TYPEFACE
    ====================================================== -->

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >


    <!-- =====================================================
         BOOTSTRAP
    ====================================================== -->

    <link
        href="/bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="/bootstrap-icons/bootstrap-icons.css"
        rel="stylesheet"
    >


    <!-- =====================================================
         CUSTOM STYLE
    ====================================================== -->

    <style>

        :root {

            --pita-blue: #0750c0;

            --pita-dark-blue: #012970;

            --pita-deep-blue: #00005B;

            --pita-highlight: #EFF100;

            --pita-highlight-rgb: 239, 241, 0;

            --text-dark: #243447;

            --text-muted: #475467;

            --border: #74839a;

            --light-blue: #f4f8ff;

            --site-header-height: 83px;

        }

        html[data-theme="dark"] body {
            --pita-highlight: #62c6f2;
            --pita-highlight-rgb: 98, 198, 242;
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

            box-shadow: 0 0 10px rgba(var(--pita-highlight-rgb), 0.72);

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

            animation: header-arrive 600ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        .hero-title {

            animation: hero-copy-arrive 760ms 90ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        .hero-description {

            animation: hero-copy-arrive 760ms 210ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        .hero-buttons {

            animation: hero-copy-arrive 760ms 330ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        .schedule-preview {

            animation: schedule-card-arrive 900ms 180ms cubic-bezier(0.16, 1, 0.3, 1) both;

        }


        @keyframes header-arrive {

            from { opacity: 0; transform: translateY(-12px); }

            to { opacity: 1; transform: translateY(0); }

        }


        @keyframes hero-copy-arrive {

            from { opacity: 0; transform: translateY(24px); }

            to { opacity: 1; transform: translateY(0); }

        }


        @keyframes schedule-card-arrive {

            from { opacity: 0; transform: translate3d(0, 28px, 0) scale(0.97); }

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


        .welcome-box {

            max-width: 1180px;

            margin:
                0 auto;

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


        .welcome-heading h2 {

            margin:
                0 0 12px;

            color: var(--pita-highlight);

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

            border-color: rgba(var(--pita-highlight-rgb), 0.48);

            box-shadow: 0 20px 34px rgba(0, 0, 40, 0.24);

        }


        .welcome-icon {

            flex-shrink: 0;

            width: 48px;

            height: 48px;

            display: flex;

            align-items: center;

            justify-content: center;

            border: 1px solid rgba(var(--pita-highlight-rgb), 0.32);

            border-radius: 13px;

            background: rgba(var(--pita-highlight-rgb), 0.1);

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

            position: relative;

            padding-left: 17px;

            color: rgba(255, 255, 255, 0.88);

            font-size: 14px;

            line-height: 1.55;

        }


        .welcome-details li::before {

            content: "";

            position: absolute;

            left: 0;

            top: 0.58em;

            width: 6px;

            height: 6px;

            border-radius: 50%;

            background: var(--pita-highlight);

            box-shadow: 0 0 8px rgba(var(--pita-highlight-rgb), 0.6);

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


        .schedule-preview {

            min-width: 0;

            width: min(100%, 560px);

            justify-self: end;

            overflow: hidden;

            border: 0;

            border-radius: 12px;

            background: #ffffff;

            color: var(--text-dark);

            box-shadow: 0 16px 36px rgba(17, 24, 39, 0.12);

        }


        .schedule-preview-header {

            display: flex;

            align-items: flex-start;

            justify-content: space-between;

            gap: 14px;

            padding: 20px 22px 16px;

            border-bottom: 1px solid var(--border);

            background: var(--light-blue);

        }


        .schedule-preview-title {

            margin: 0 0 4px;

            color: var(--pita-deep-blue);

            font-size: 16px;

            font-weight: 700;

        }


        .schedule-preview-note {

            margin: 0;

            color: var(--text-muted);

            font-size: 14px;

        }


        .schedule-preview-badge {

            display: inline-flex;

            align-items: center;

            gap: 6px;

            flex: 0 0 auto;

            padding: 6px 9px;

            border: 1px solid #74839a;

            border-radius: 5px;

            background: #ffffff;

            color: var(--pita-dark-blue);

            font-size: 14px;

            font-weight: 600;

        }


        .schedule-scroll {

            min-width: 0;

            overflow-x: auto;

            padding: 14px 16px 18px;

        }


        .schedule-table {

            width: 100%;

            min-width: 430px;

            border-collapse: separate;

            border-spacing: 4px;

            table-layout: fixed;

        }


        .schedule-table th {

            padding: 5px 3px;

            color: var(--text-muted);

            font-size: 14px;

            font-weight: 600;

            text-align: center;

        }


        .schedule-table th:first-child {

            width: 58px;

            text-align: left;

        }


        .schedule-table tbody th {

            color: var(--pita-dark-blue);

            font-variant-numeric: tabular-nums;

        }


        .schedule-table td {

            min-height: 68px;

            padding: 4px;

            border-radius: 4px;

            background: #f4f6fa;

        }


        .schedule-block {

            display: flex;

            min-height: 60px;

            align-items: center;

            justify-content: center;

            border-radius: 3px;

            color: var(--pita-dark-blue);

            padding: 4px;

            font-size: 14px;

            line-height: 1.25;

            overflow-wrap: anywhere;

            font-weight: 600;

            position: relative;

            z-index: 1;

            animation: schedule-slot-shift 32s cubic-bezier(0.16, 1, 0.3, 1) infinite;

            animation-play-state: paused;

        }


        .schedule-preview.is-in-view:not(.is-page-hidden) .schedule-block {

            animation-play-state: running;

        }


        .schedule-block[data-move="down"] {

            --schedule-shift-x: 0px;

            --schedule-shift-y: calc(100% + 12px);

        }


        .schedule-block[data-move="up"] {

            --schedule-shift-x: 0px;

            --schedule-shift-y: calc(-100% - 12px);

        }


        .schedule-block[data-move="right"] {

            --schedule-shift-x: calc(100% + 8px);

            --schedule-shift-y: 0px;

        }


        .schedule-block[data-sequence="2"] { animation-delay: 4s; }

        .schedule-block[data-sequence="3"] { animation-delay: 8s; }

        .schedule-block[data-sequence="4"] { animation-delay: 12s; }

        .schedule-block[data-sequence="5"] { animation-delay: 16s; }

        .schedule-block[data-sequence="6"] { animation-delay: 20s; }

        .schedule-block[data-sequence="7"] { animation-delay: 24s; }

        .schedule-block[data-sequence="8"] { animation-delay: 28s; }


        @keyframes schedule-slot-shift {

            0%, 4%, 16%, 100% {

                transform: translate3d(0, 0, 0);

            }


            8%, 12% {

                transform: translate3d(var(--schedule-shift-x, 0px), var(--schedule-shift-y, 0px), 0);

            }

        }


        .schedule-block.is-class {

            background: #dfeaff;

        }


        .schedule-block.is-lab {

            background: #f5f7b7;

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


            .schedule-preview {

                width: min(100%, 640px);

                margin: 0 auto;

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


            .schedule-preview-header {

                padding: 16px 14px 13px;

            }


            .schedule-scroll {

                padding: 12px 10px 14px;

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
            .hero-buttons,
            .schedule-preview {

                animation: none;

            }


            .schedule-block {

                animation: none !important;

            }


            *,
            *::before,
            *::after {

                transition-duration: 0.01ms !important;

            }

        }

    
        /* Interactive timetable controls and editable schedule slots */
        .schedule-preview-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 7px;
            flex-wrap: wrap;
        }

        .schedule-action {
            min-height: 34px;
            font: inherit;
            cursor: pointer;
            transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease, transform .18s ease;
        }

        .schedule-action:hover {
            background: #eaf2ff;
            border-color: #a9c7f8;
            box-shadow: 0 4px 10px rgba(7, 80, 192, .12);
            transform: translateY(-1px);
        }

        .schedule-action:focus-visible,
        .schedule-slot:focus-visible {
            outline: 3px solid #4f8ff7;
            outline-offset: 2px;
            position: relative;
            z-index: 3;
        }

        .schedule-slot {
            width: 100%;
            min-height: 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-radius: 4px;
            background: transparent;
            color: var(--pita-dark-blue);
            cursor: pointer;
        }

        .schedule-slot:hover {
            background: rgba(7, 80, 192, .08);
        }

        .schedule-slot .schedule-block {
            width: 100%;
            pointer-events: none;
            transition: opacity .16s ease, filter .16s ease;
        }

        .schedule-slot[draggable="true"] {
            cursor: grab;
        }

        .schedule-slot.is-dragging {
            opacity: .45;
            cursor: grabbing;
        }

        .schedule-slot.is-drop-target {
            outline: 2px dashed #0750c0;
            outline-offset: -2px;
            background: #eaf2ff;
        }

        .schedule-slot.is-move-selected {
            outline: 2px solid #0750c0;
            outline-offset: -2px;
            background: #eaf2ff;
        }

        .schedule-slot:active {
            transform: scale(.97);
        }

        .schedule-preview.is-animation-paused .schedule-block {
            animation-play-state: paused !important;
        }

        .schedule-slot .schedule-block.slot-enter {
            animation-name: schedule-slot-enter, schedule-slot-shift;
            animation-duration: .24s, 32s;
            animation-timing-function: ease-out, cubic-bezier(0.16, 1, 0.3, 1);
            animation-delay: 0s, var(--slot-delay, 0s);
            animation-iteration-count: 1, infinite;
        }

        @keyframes schedule-slot-enter {
            from { opacity: 0; transform: translateY(5px) scale(.86); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .schedule-preview-status {
            min-height: 20px;
            margin: 8px 0 0;
            color: var(--text-muted);
            font-size: 12px;
        }

        @media (max-width: 575px) {
            .schedule-preview-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .schedule-preview-actions {
                width: 100%;
                justify-content: flex-start;
            }

            .schedule-preview-status {
                margin: -6px 16px 8px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .schedule-action,
            .schedule-slot,
            .schedule-slot .schedule-block {
                transition-duration: .01ms !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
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
            box-shadow: 0 0 5px rgba(var(--pita-highlight-rgb), 0.85) !important;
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

        .schedule-preview {
            width: min(100%, 560px);
            max-width: 560px;
        }

        .schedule-preview-header {
            display: block;
            padding: 20px 22px 16px;
        }

        .schedule-preview-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .schedule-preview-title {
            margin: 0;
        }

        .schedule-preview-note {
            margin-top: 8px;
            font-size: 12px;
            line-height: 1.4;
        }

        .schedule-preview-badge {
            flex: 0 0 auto;
            gap: 6px;
            padding: 4px 8px;
            border: 1px solid var(--text-muted);
            border-radius: 999px;
            background: var(--theme-surface, #ffffff);
            color: var(--text-muted);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            cursor: default;
        }

        .schedule-scroll {
            min-width: 0;
            padding: 14px 16px 18px;
            overflow-x: auto;
            overscroll-behavior-inline: contain;
        }

        .schedule-table {
            display: block;
            width: 100%;
            min-width: 390px;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
        }

        .schedule-table thead,
        .schedule-table tbody {
            display: block;
        }

        .schedule-table tbody {
            display: grid;
            gap: 6px;
        }

        .schedule-table tr {
            display: grid;
            grid-template-columns: 64px repeat(5, minmax(0, 1fr));
            grid-auto-rows: 39px;
            gap: 6px;
            min-width: 0;
        }

        .schedule-table th,
        .schedule-table td {
            display: flex;
            align-items: center;
            justify-content: center;
            width: auto;
            height: 39px;
            min-width: 0;
            min-height: 0;
            padding: 4px;
            overflow: hidden;
        }

        .schedule-table th:first-child {
            width: auto;
            justify-content: flex-start;
            text-align: left;
        }

        .schedule-table tbody th {
            color: var(--pita-dark-blue);
            font-variant-numeric: tabular-nums;
        }

        .schedule-table td {
            padding: 0;
            border: 0 !important;
            border-radius: 6px;
            background: #f4f6fa;
            outline: 1px solid var(--text-muted);
            outline-offset: -1px;
        }

        .schedule-preview-header {
            border-bottom-color: var(--text-muted) !important;
        }

        html[data-theme="dark"] body .schedule-preview {
            --schedule-class-background: #2f67b5;
            --schedule-class-color: #f7faff;
            --schedule-lab-background: #137786;
            --schedule-lab-color: #effbff;
            --schedule-cell-outline: #596574;
        }

        html[data-theme="dark"] body .schedule-preview .schedule-table th {
            background-color: transparent !important;
        }

        html[data-theme="dark"] body .schedule-preview .schedule-table td {
            outline-color: var(--schedule-cell-outline);
        }

        html[data-theme="dark"] body .schedule-preview .schedule-block.is-class {
            color: var(--schedule-class-color) !important;
            background-color: var(--schedule-class-background) !important;
        }

        html[data-theme="dark"] body .schedule-preview .schedule-block.is-lab {
            color: var(--schedule-lab-color) !important;
            background-color: var(--schedule-lab-background) !important;
        }

        .schedule-slot {
            width: 100%;
            height: 100%;
            min-height: 39px;
            align-items: stretch;
            justify-content: stretch;
            overflow: hidden;
        }

        .schedule-block {
            display: flex;
            width: 100%;
            height: 100%;
            min-height: 0;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2px;
            padding: 2px 4px;
            border-radius: 5px;
            overflow: hidden;
            text-align: center;
            overflow-wrap: normal;
            white-space: normal;
        }

        .schedule-block-course,
        .schedule-block-details {
            display: block;
            width: 100%;
            min-width: 0;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        .schedule-block-course {
            font-size: 12px;
            font-weight: 600;
            line-height: 1.15;
        }

        .schedule-block-details {
            display: none;
        }

        .schedule-legend {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-top: 8px;
            color: var(--text-muted);
            font-size: 12px;
        }

        .schedule-legend-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .schedule-legend-swatch {
            width: 12px;
            height: 12px;
            border: 1px solid #74839a;
            border-radius: 3px;
            background: #dfeaff;
        }

        .schedule-legend-swatch.is-lab {
            background: #f5f7b7;
        }

        .schedule-tooltip {
            position: fixed;
            z-index: 12000;
            max-width: min(280px, calc(100vw - 24px));
            padding: 8px 12px;
            border: 1px solid var(--theme-border, #74839a);
            border-radius: 8px;
            background: var(--theme-surface, #ffffff);
            color: var(--theme-text, #142b4c);
            box-shadow: 0 6px 18px rgba(0, 0, 0, .2);
            font-size: 13px;
            font-weight: 600;
            line-height: 1.4;
            text-align: center;
            pointer-events: none;
            transform: translate(-50%, -100%);
        }

        .schedule-tooltip[hidden] {
            display: none;
        }

        .schedule-tooltip::after {
            position: absolute;
            top: 100%;
            left: 50%;
            width: 0;
            height: 0;
            border: 7px solid transparent;
            border-top-color: var(--theme-surface, #ffffff);
            content: "";
            transform: translateX(-50%);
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

            .schedule-preview {
                justify-self: center;
                margin: 0 auto;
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

            .schedule-preview {
                width: min(100%, 560px);
            }

        }

        @media (max-width: 575px) {
            .schedule-preview-header {
                padding: 10px 12px;
            }

            .schedule-scroll {
                padding: 6px 10px 10px;
            }

            .schedule-preview-heading {
                gap: 8px;
            }

            .schedule-preview-title {
                font-size: 16px;
            }

            .schedule-preview-badge {
                padding: 3px 6px;
            }

            .schedule-preview-note {
                margin-top: 4px;
            }

            .schedule-table {
                min-width: 0;
            }

            .schedule-table tbody {
                gap: 4px;
            }

            .schedule-table tr {
                grid-template-columns: 36px repeat(5, minmax(0, 1fr));
                grid-auto-rows: 44px;
                gap: 4px;
            }

            .schedule-table thead tr {
                grid-auto-rows: 26px;
            }

            .schedule-table th {
                height: auto;
                padding: 2px;
                font-size: 12px;
            }

            .schedule-table td,
            .schedule-slot {
                height: 44px;
            }

            .schedule-slot {
                min-height: 44px;
            }

            .schedule-block-course {
                font-size: 11px;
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
            .secondary-button,
            .schedule-slot,
            .schedule-block {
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

        #about > .container {
            max-width: 1000px;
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


<body>

<div id="pita-page-loader" class="pita-page-loader" role="status" aria-live="polite" aria-busy="true">
    <div class="pita-loading-card">
        <img class="pita-loading-logo" src="/img/pita-optimized.png" width="56" height="56" alt="Polytechnic Institute of Tabaco">
        <span class="pita-loading-spinner" aria-hidden="true"></span>
        <p class="pita-loading-message">Loading Smart Class Scheduling…</p>
        <p class="pita-loading-note">First visits may take up to a minute while the free service starts.</p>
    </div>
</div>
<div id="pita-navigation-progress" class="pita-navigation-progress" aria-hidden="true"></div>
<p id="pita-navigation-status" class="pita-navigation-status" role="status" aria-live="polite"></p>

<!-- =====================================================
     HEADER
====================================================== -->

<header class="site-header" data-theme-before-nav>

    <div class="container">

        <div class="header-inner">


            <a
                href="/index.php"
                class="institution"
                aria-label="Polytechnic Institute of Tabaco home"
            >

                <img
                    src="/img/pita-optimized.png"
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
                    <a href="/login.php" class="login-badge"><i class="directory-icon bi bi-box-arrow-in-right" aria-hidden="true"></i><span>Login</span></a>
                </nav>
            </div>


        </div>

    </div>

</header>



<!-- =====================================================
     HERO
====================================================== -->

<section class="hero" id="home">

    <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="container">

        <div class="hero-inner">

            <div class="hero-content">


                <h1 class="hero-title">

                    Smart Class Scheduling
                    and Conflict Detection System

                </h1>


                <p class="hero-description">

                    Plan class schedules, instructors, rooms, and sections in one place. Check for conflicts before publishing.

                </p>


                <div class="hero-buttons">
                    <a href="/login.php" class="primary-button">

                        <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>

                        Sign in to the system

                    </a>

                    <a href="/index.php#about" class="secondary-button">

                        Explore the system

                    </a>

                </div>

                <p class="hero-help">
                    Need an account? Email the registrar:
                    <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a>.
                </p>

                <p class="hero-audience">
                    For administrators, instructors, and students. View published schedules after signing in.
                </p>

            </div>


            <aside class="schedule-preview" aria-label="Illustrative weekly schedule layout">

                <div class="schedule-preview-header">
                    <div class="schedule-preview-heading">
                        <h2 class="schedule-preview-title">Weekly timetable</h2>
                        <span class="schedule-preview-badge" aria-label="Sample timetable">
                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                        Sample
                        </span>
                    </div>
                    <p class="schedule-preview-note">Sample timetable · select a slot to edit · changes are not saved.</p>
                </div>


                <div class="schedule-scroll">

                    <table class="schedule-table" role="table" aria-label="Sample weekly timetable">
                        <caption class="visually-hidden">Sample timetable for demonstration only. These entries are not connected to the schedule database.</caption>

                        <thead role="rowgroup">

                            <tr role="row">

                                <th scope="col" role="columnheader">Time</th>

                                <th scope="col" role="columnheader">Mon</th>

                                <th scope="col" role="columnheader">Tue</th>

                                <th scope="col" role="columnheader">Wed</th>

                                <th scope="col" role="columnheader">Thu</th>

                                <th scope="col" role="columnheader">Fri</th>

                            </tr>

                        </thead>

                        <tbody role="rowgroup">
                            <tr role="row"><th scope="row" role="rowheader">8:00</th><td role="cell"><span class="schedule-block is-lab" data-move="down" data-sequence="1">Lab · ITL 101 · BSIT-1A · LAB A</span></td><td role="cell"></td><td role="cell"><span class="schedule-block is-class" data-move="down" data-sequence="2">Class · IT 101 · BSIT-1A · 104</span></td><td role="cell"><span class="schedule-block is-lab" data-move="down" data-sequence="3">Lab · CSL 102 · BSIT-1A · LAB B</span></td><td role="cell"></td></tr>
                            <tr role="row"><th scope="row" role="rowheader">9:00</th><td role="cell"><span class="schedule-block is-class" data-move="down" data-sequence="4">Class · MATH 101 · BSIT-1A · 203</span></td><td role="cell"></td><td role="cell"></td><td role="cell"></td><td role="cell"><span class="schedule-block is-class" data-move="up" data-sequence="5">Class · ENG 101 · BSED-1A · 201</span></td></tr>
                            <tr role="row"><th scope="row" role="rowheader">10:00</th><td role="cell"><span class="schedule-block is-class" data-move="down" data-sequence="6">Class · PE 101 · BSIT-1A · GYM</span></td><td role="cell"><span class="schedule-block is-class" data-move="right" data-sequence="7">Class · IT 102 · BSIT-1A · 105</span></td><td role="cell"><span class="schedule-block is-lab" data-move="right" data-sequence="8">Lab · ITL 102 · BSIT-1A · LAB A</span></td><td role="cell"><span class="schedule-block is-class" data-move="down" data-sequence="1">Class · ENG 102 · BSED-1A · 202</span></td><td role="cell"></td></tr>
                            <tr role="row"><th scope="row" role="rowheader">11:00</th><td role="cell"><span class="schedule-block is-lab" data-move="down" data-sequence="2">Lab · CSL 101 · BSIT-1A · LAB B</span></td><td role="cell"></td><td role="cell"><span class="schedule-block is-class" data-move="right" data-sequence="3">Class · IT 103 · BSIT-1A · 104</span></td><td role="cell"></td><td role="cell"></td></tr>
                        </tbody>

                    </table>

                    <p class="schedule-preview-status visually-hidden" id="schedulePreviewStatus" aria-live="polite" aria-atomic="true"></p>

                </div>

            </aside>

        </div>

    </div>

</section>



<!-- =====================================================
     ABOUT
====================================================== -->

<section id="about" class="content-section" aria-labelledby="about-title">
    <div class="container">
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

    <div class="container">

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

                        <i class="bi bi-calendar-check"></i>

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

                        <i class="bi bi-shield-check"></i>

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

                        <i class="bi bi-diagram-3"></i>

                    </div>

                    <div>

                        <h3>
                            One Current Schedule Source
                        </h3>

                        <p>

                            Keep the approved timetable in one place so administrators, instructors, and students see the same published information.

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

<footer class="site-footer">

    <div class="container">

        <div class="footer-inner">


            <!-- FOOTER INSTITUTION -->

            <div class="footer-institution">

                <img
                    src="/img/pita-optimized.png"
                    alt="Polytechnic Institute of Tabaco Logo"
                    class="footer-logo"
                    width="48"
                    height="48"
                    loading="lazy"
                >

                <div>

                    <div class="footer-title">

                        Polytechnic Institute of Tabaco

                    </div>

                    <div class="footer-text">

                        Smart Class Scheduling and Conflict Detection System

                    </div>

                </div>

            </div>



            <!-- FOOTER COPYRIGHT -->

            <div class="footer-meta">
                <nav class="footer-nav" aria-label="Footer navigation">
                    <a href="/index.php#home">Home</a>
                    <a href="/index.php#about">About</a>
                    <a href="/index.php#benefits">Benefits</a>
                    <a href="/login.php">Login</a>
                </nav>
                <p class="footer-text footer-contact">
                    Contact: <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a>
                </p>
                <div class="footer-text footer-copyright">
                    © <?= date('Y') ?> Polytechnic Institute of Tabaco
                </div>
            </div>


        </div>

    </div>

</footer>



<!-- =====================================================
     BOOTSTRAP
====================================================== -->

<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>


<script>

    (() => {

        const schedulePreview = document.querySelector(".schedule-preview");

        if (!schedulePreview || !("IntersectionObserver" in window)) {

            return;

        }


        const observer = new IntersectionObserver(([entry]) => {

            schedulePreview.classList.toggle("is-in-view", entry.isIntersecting);

        }, { threshold: 0.12 });

        observer.observe(schedulePreview);


        const syncVisibility = () => {

            schedulePreview.classList.toggle("is-page-hidden", document.hidden);

        };

        syncVisibility();

        document.addEventListener("visibilitychange", syncVisibility);

    })();

</script>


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
            let currentSection = sections[0];

            for (const section of sections) {

                const bounds = section.getBoundingClientRect();

                if (bounds.top <= marker) currentSection = section;

                if (bounds.top <= marker && bounds.bottom > marker) {

                    currentSection = section;

                    break;

                }

            }

            setActiveSection(currentSection.id);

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



<script>
    (() => {
        const preview = document.querySelector(".schedule-preview");
        const table = preview?.querySelector(".schedule-table");
        const status = document.getElementById("schedulePreviewStatus");
        if (!preview || !table) return;

        const rows = Array.from(table.tBodies[0].rows);
        const dayNames = Array.from(table.tHead.rows[0].cells).slice(1).map(cell => cell.textContent.trim());
        const slots = [];
        const sampleEntries = {
            class: [
                "Class · IT 101 · BSIT-1A · 104",
                "Class · MATH 101 · BSIT-1A · 203",
                "Class · ENG 101 · BSED-1A · 201",
                "Class · PE 101 · BSIT-1A · GYM"
            ],
            lab: [
                "Lab · ITL 101 · BSIT-1A · LAB A",
                "Lab · CSL 102 · BSIT-1A · LAB B"
            ]
        };
        let draggedSlot = null;
        let selectedSlot = null;
        let ignoreNextClick = false;
        let touchMovePending = false;
        let tooltipTimer = null;
        let activeTooltipSlot = null;
        const tooltip = document.createElement("div");
        tooltip.className = "schedule-tooltip";
        tooltip.id = "schedulePreviewTooltip";
        tooltip.setAttribute("role", "tooltip");
        tooltip.hidden = true;
        document.body.append(tooltip);

        const announce = message => { if (status) status.textContent = message; };

        const describeSlot = slot => `${slot.dataset.day} ${slot.dataset.time}`;

        const clearMoveSelection = () => {
            if (!selectedSlot) return;
            selectedSlot.classList.remove("is-move-selected");
            selectedSlot.setAttribute("aria-pressed", "false");
            selectedSlot = null;
        };

        const moveSlot = (source, target) => {
            if (!source || !target || source === target || source.dataset.kind === "empty") return false;

            hideTooltip();
            const sourceKind = source.dataset.kind;
            const targetKind = target.dataset.kind;
            const sourceEntry = source.dataset.entry;
            const targetEntry = target.dataset.entry;
            setSlot(source, targetKind, targetEntry, false);
            setSlot(target, sourceKind, sourceEntry);
            const action = targetKind === "empty" ? "moved" : "swapped";
            announce(sourceEntry + " " + action + " from " + describeSlot(source) + " to " + describeSlot(target) + ".");
            clearMoveSelection();
            return true;
        };

        const updateDraggable = slot => {
            slot.draggable = slot.dataset.kind !== "empty";
        };

        const updateLabel = slot => {
            const kind = slot.dataset.kind;
            const state = kind === "empty" ? "Empty" : slot.dataset.entry;
            slot.setAttribute("aria-label", slot.dataset.day + ", " + slot.dataset.time + ": " + state + ". Press Enter to cycle this sample slot. Drag to move, or hold Alt and use an arrow key.");
            slot.dataset.tooltip = kind === "empty" ? "" : slot.dataset.day + ", " + slot.dataset.time + " · " + state;
        };

        const hideTooltip = () => {
            window.clearTimeout(tooltipTimer);
            tooltipTimer = null;
            if (activeTooltipSlot) activeTooltipSlot.removeAttribute("aria-describedby");
            activeTooltipSlot = null;
            tooltip.hidden = true;
            tooltip.textContent = "";
        };

        const showTooltip = slot => {
            if (slot.dataset.kind === "empty" || !slot.dataset.tooltip) return;
            hideTooltip();
            activeTooltipSlot = slot;
            tooltip.textContent = slot.dataset.tooltip;
            tooltip.hidden = false;
            slot.setAttribute("aria-describedby", tooltip.id);
            const block = slot.querySelector(".schedule-block") || slot;
            const bounds = block.getBoundingClientRect();
            const halfWidth = tooltip.offsetWidth / 2;
            const x = Math.max(halfWidth + 12, Math.min(window.innerWidth - halfWidth - 12, bounds.left + bounds.width / 2));
            const y = Math.max(tooltip.offsetHeight + 12, bounds.top - 8);
            tooltip.style.left = x + "px";
            tooltip.style.top = y + "px";
        };

        const scheduleTooltip = slot => {
            hideTooltip();
            if (slot.dataset.kind === "empty") return;
            tooltipTimer = window.setTimeout(() => showTooltip(slot), 300);
        };

        const setSlot = (slot, kind, entry = "", animated = true) => {
            slot.dataset.kind = kind;
            slot.dataset.entry = kind === "empty" ? "" : entry || sampleEntries[kind][Number(slot.dataset.index) % sampleEntries[kind].length];
            slot.replaceChildren();
            if (kind !== "empty") {
                const block = document.createElement("span");
                block.className = `schedule-block ${kind === "lab" ? "is-lab" : "is-class"}`;
                block.dataset.sequence = slot.dataset.sequence;
                block.dataset.move = slot.dataset.move;
                block.style.setProperty("--slot-delay", `${(Number(slot.dataset.sequence) - 1) * 4}s`);
                block.setAttribute("aria-hidden", "true");
                const [course, ...details] = slot.dataset.entry.split(" · ");
                const courseLabel = document.createElement("span");
                courseLabel.className = "schedule-block-course";
                courseLabel.textContent = course;
                const detailLabel = document.createElement("span");
                detailLabel.className = "schedule-block-details";
                detailLabel.textContent = details.join(" · ");
                block.append(courseLabel, detailLabel);
                if (animated) block.classList.add("slot-enter");
                slot.append(block);
            }
            updateDraggable(slot);
            updateLabel(slot);
        };

        const cycleSlot = slot => {
            const nextKind = slot.dataset.kind === "empty" ? "class" : slot.dataset.kind === "class" ? "lab" : "empty";
            setSlot(slot, nextKind);
            const state = nextKind === "empty" ? "cleared" : "set to " + slot.dataset.entry;
            announce(slot.dataset.day + " " + slot.dataset.time + " " + state + ".");
        };

        rows.forEach((row, rowIndex) => {
            const time = row.cells[0].textContent.trim();
            Array.from(row.cells).slice(1).forEach((cell, columnIndex) => {
                const initialBlock = cell.querySelector(".schedule-block");
                const initialKind = initialBlock?.classList.contains("is-lab") ? "lab" : initialBlock ? "class" : "empty";
                const slot = document.createElement("button");
                slot.type = "button";
                slot.className = "schedule-slot";
                slot.dataset.day = dayNames[columnIndex] || `Day ${columnIndex + 1}`;
                slot.dataset.time = time;
                slot.dataset.kind = initialKind;
                slot.dataset.entry = initialBlock?.textContent.trim() || "";
                slot.dataset.sequence = initialBlock?.dataset.sequence || String((rowIndex * 5 + columnIndex) % 8 + 1);
                slot.dataset.move = initialBlock?.dataset.move || (["down", "right", "up"][(rowIndex + columnIndex) % 3]);
                slot.setAttribute("aria-pressed", "false");
                if (initialBlock) {
                    initialBlock.setAttribute("aria-hidden", "true");
                }
                setSlot(slot, initialKind, slot.dataset.entry, false);
                cell.replaceChildren(slot);
                slot.addEventListener("pointerenter", () => scheduleTooltip(slot));
                slot.addEventListener("pointerleave", hideTooltip);
                slot.addEventListener("focus", () => scheduleTooltip(slot));
                slot.addEventListener("blur", hideTooltip);
                const slotIndex = slots.length;
                slot.addEventListener("click", () => {
                    hideTooltip();
                    if (ignoreNextClick) {
                        ignoreNextClick = false;
                        return;
                    }

                    if (touchMovePending) {
                        touchMovePending = false;
                        if (selectedSlot) {
                            if (slot === selectedSlot) {
                                clearMoveSelection();
                                cycleSlot(slot);
                            } else if (!moveSlot(selectedSlot, slot)) {
                                clearMoveSelection();
                            }
                            return;
                        }
                        if (slot.dataset.kind !== "empty") {
                            selectedSlot = slot;
                            slot.classList.add("is-move-selected");
                            slot.setAttribute("aria-pressed", "true");
                            announce(slot.dataset.entry + " selected at " + describeSlot(slot) + ". Tap another slot to move it.");
                            return;
                        }
                    }

                    if (selectedSlot) {
                        if (slot !== selectedSlot) moveSlot(selectedSlot, slot);
                        return;
                    }

                    cycleSlot(slot);
                });
                slot.addEventListener("pointerdown", event => {
                    if (event.pointerType === "touch") touchMovePending = true;
                });
                slot.addEventListener("pointercancel", () => { touchMovePending = false; });
                slot.addEventListener("dragstart", event => {
                    hideTooltip();
                    if (slot.dataset.kind === "empty") {
                        event.preventDefault();
                        return;
                    }
                    touchMovePending = false;
                    draggedSlot = slot;
                    clearMoveSelection();
                    slot.classList.add("is-dragging");
                    event.dataTransfer.effectAllowed = "move";
                    event.dataTransfer.setData("text/plain", slot.dataset.index);
                });
                slot.addEventListener("dragover", event => {
                    if (!draggedSlot || draggedSlot === slot) return;
                    event.preventDefault();
                    event.dataTransfer.dropEffect = "move";
                    slot.classList.add("is-drop-target");
                });
                slot.addEventListener("dragleave", event => {
                    if (!slot.contains(event.relatedTarget)) slot.classList.remove("is-drop-target");
                });
                slot.addEventListener("drop", event => {
                    if (!draggedSlot) return;
                    event.preventDefault();
                    moveSlot(draggedSlot, slot);
                    ignoreNextClick = true;
                    window.setTimeout(() => { ignoreNextClick = false; }, 500);
                });
                slot.addEventListener("dragend", () => {
                    slot.classList.remove("is-dragging");
                    slots.forEach(item => item.classList.remove("is-drop-target"));
                    touchMovePending = false;
                    draggedSlot = null;
                });
                slot.addEventListener("keydown", event => {
                    const directions = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -dayNames.length, ArrowDown: dayNames.length };
                    if (!event.altKey || !(event.key in directions) || slot.dataset.kind === "empty") return;
                    event.preventDefault();
                    const index = Number(slot.dataset.index);
                    const columnCount = dayNames.length;
                    const rowIndex = Math.floor(index / columnCount);
                    const columnIndex = index % columnCount;
                    if ((event.key === "ArrowLeft" && columnIndex === 0)
                        || (event.key === "ArrowRight" && columnIndex === columnCount - 1)
                        || (event.key === "ArrowUp" && rowIndex === 0)
                        || (event.key === "ArrowDown" && rowIndex === rows.length - 1)) return;
                    const target = slots[index + directions[event.key]];
                    if (target && moveSlot(slot, target)) target.focus();
                });
                slot.dataset.index = String(slotIndex);
                slots.push(slot);
            });
        });

        window.addEventListener("scroll", hideTooltip, true);
        window.addEventListener("resize", hideTooltip, { passive: true });

    })();
</script>

<script src="/js/theme-mode.min.js?v=22"></script>
<script src="/js/loading.min.js?v=1" defer></script>
</body>

</html>


