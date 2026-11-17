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


    <!-- =====================================================
         FAVICON
    ====================================================== -->

    <link
        href="assets/img/pita.ico"
        rel="icon"
    >

    <link
        href="assets/img/pita.png"
        rel="apple-touch-icon"
    >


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
        href="assets/vendor/bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="assets/vendor/bootstrap-icons/bootstrap-icons.css"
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

            --pita-yellow: #EFF100;

            --text-dark: #243447;

            --text-muted: #475467;

            --border: #e5e7eb;

            --light-blue: #f4f8ff;

            --site-header-height: 83px;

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

            border-bottom: 4px solid var(--pita-yellow);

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

            font-size: 12px;

            color: var(--text-muted);

            font-weight: 500;

        }


        .main-navigation {

            display: flex;

            align-items: center;

            gap: 7px;

            padding: 5px;

            border: 1px solid #e2eaf7;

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

            font-size: 13px !important;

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

            border-bottom:
                5px solid #EFF100;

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

            animation: ambient-gradient-flow 7s ease-in-out infinite alternate;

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

            animation: ambient-light-drift 8s ease-in-out infinite alternate;

        }


        .hero-light-sweep {

            position: absolute;

            inset: 0;

            z-index: 0;

            overflow: hidden;

            pointer-events: none;

        }


        .hero-light-sweep::before {

            content: "";

            position: absolute;

            top: -32%;

            bottom: -32%;

            left: -38%;

            width: 38%;

            background: linear-gradient(
                90deg,
                transparent 0%,
                rgba(116, 202, 255, 0.025) 18%,
                rgba(185, 225, 255, 0.16) 50%,
                rgba(116, 202, 255, 0.035) 82%,
                transparent 100%
            );

            opacity: 0;

            transform: translate3d(0, 0, 0) skewX(-18deg);

            animation: hero-light-sweep 18s cubic-bezier(0.45, 0, 0.55, 1) 1s infinite;

        }


        .hero::before,
        .hero::after,
        .hero-light-sweep::before,
        .hero-particles span {

            animation-play-state: paused;

        }


        .hero.is-motion-active::before,
        .hero.is-motion-active::after,
        .hero.is-motion-active .hero-light-sweep::before,
        .hero.is-motion-active .hero-particles span {

            animation-play-state: running;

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
        .hero-particles span:nth-child(11) { left: 18%; top: 48%; --particle-x: 35px; --particle-y: 10px; --particle-duration: 11s; --particle-delay: -3s; }
        .hero-particles span:nth-child(12) { left: 33%; top: 12%; --particle-x: -30px; --particle-y: 15px; --particle-duration: 9.4s; --particle-delay: -6s; }
        .hero-particles span:nth-child(13) { left: 69%; top: 26%; --particle-x: -24px; --particle-y: 30px; --particle-duration: 10.5s; --particle-delay: -5s; }
        .hero-particles span:nth-child(14) { left: 82%; top: 81%; --particle-x: 18px; --particle-y: -28px; --particle-duration: 12.2s; --particle-delay: -4s; }
        .hero-particles span:nth-child(15) { left: 93%; top: 20%; --particle-x: -18px; --particle-y: 35px; --particle-duration: 8.8s; --particle-delay: -1s; }
        .hero-particles span:nth-child(16) { left: 43%; top: 88%; --particle-x: 30px; --particle-y: -18px; --particle-duration: 11.8s; --particle-delay: -7s; }
        .hero-particles span:nth-child(17) { left: 5%; top: 35%; --particle-x: 22px; --particle-y: 20px; --particle-duration: 13s; --particle-delay: -5s; }
        .hero-particles span:nth-child(18) { left: 57%; top: 38%; --particle-x: -32px; --particle-y: -24px; --particle-duration: 9.8s; --particle-delay: -2s; }


        .hero-particles span:nth-child(2n) {

            width: 3px;

            height: 3px;

            background: #EFF100;

            box-shadow: 0 0 10px rgba(239, 241, 0, 0.72);

        }


        @keyframes hero-particle-drift {

            0%, 100% { opacity: 0.12; transform: translate3d(0, 0, 0) scale(0.7); }

            45% { opacity: 0.9; }

            55% { opacity: 0.9; transform: translate3d(var(--particle-x), var(--particle-y), 0) scale(1); }

        }


        @keyframes ambient-light-drift {

            from {

                transform: translate3d(-5%, 3%, 0) scale(0.96);

            }

            to {

                transform: translate3d(5%, -3%, 0) scale(1.08);

            }

        }


        @keyframes hero-light-sweep {

            0%, 8% {

                opacity: 0;

                transform: translate3d(0, 0, 0) skewX(-18deg);

            }

            16% {

                opacity: 0.72;

            }

            44% {

                opacity: 0.42;

                transform: translate3d(460%, 0, 0) skewX(-18deg);

            }

            52%, 100% {

                opacity: 0;

                transform: translate3d(460%, 0, 0) skewX(-18deg);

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

                transform: translate3d(-3.8%, -2%, 0) scale(1.04);

            }

            to {

                transform: translate3d(3.8%, 2.2%, 0) scale(1.10);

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

            color: #EFF100;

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

            border: 1px solid rgba(255, 255, 255, 0.68);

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

            outline: 3px solid #EFF100;

            outline-offset: 3px;

        }


        /* =====================================================
           INFORMATION BAR
        ====================================================== */

        .information-bar {

            background: #00005B;

            border-bottom:
                1px solid var(--border);

        }


        .information-item {

            min-height: 74px;

            display: flex;

            align-items: center;

            gap: 13px;

            padding:
                12px 20px;

        }


        .information-item i {

            width: 40px;

            height: 40px;

            display: flex;

            align-items: center;

            justify-content: center;

            border-radius: 5px;

            background: #00005B;

            color: #ffffff;

            font-size: 19px;

        }


        .information-item strong {

            display: block;

            color: #ffffff;

            font-size: 14px;

            font-weight: 700;

        }


        .information-item span {

            display: block;

            margin-top: 3px;

            color: #ffffff;

            font-size: 12px;

        }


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

            border: 1px solid #dce6f4;

            border-radius: 16px;

            background: #ffffff;

            box-shadow: 0 8px 22px rgba(13, 40, 90, 0.06);

            transition: transform 200ms ease, box-shadow 200ms ease, border-color 200ms ease;

        }


        .feature:hover {

            transform: translateY(-3px);

            border-color: rgba(7, 80, 192, 0.32);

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

            border: 1px solid #d9e7fb;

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

            font-size: 15px;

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

            font-size: 13px;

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

            font-size: 13px;

            font-weight: 700;

            text-transform: uppercase;

            letter-spacing: 0.8px;

        }


        .welcome-heading h2 {

            margin:
                0 0 12px;

            color: #EFF100;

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

            border: 1px solid rgba(255, 255, 255, 0.2);

            border-radius: 16px;

            background: rgba(255, 255, 255, 0.07);

            box-shadow: 0 14px 30px rgba(0, 0, 40, 0.16);

            transition: transform 220ms ease, background-color 220ms ease, border-color 220ms ease, box-shadow 220ms ease;

        }


        .welcome-highlight:hover {

            transform: translateY(-4px);

            background: rgba(255, 255, 255, 0.11);

            border-color: rgba(239, 241, 0, 0.48);

            box-shadow: 0 20px 34px rgba(0, 0, 40, 0.24);

        }


        .welcome-icon {

            flex-shrink: 0;

            width: 48px;

            height: 48px;

            display: flex;

            align-items: center;

            justify-content: center;

            border: 1px solid rgba(239, 241, 0, 0.32);

            border-radius: 13px;

            background: rgba(239, 241, 0, 0.1);

            color: #EFF100;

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

            font-size: 14px;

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

            font-size: 13px;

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

            background: #EFF100;

            box-shadow: 0 0 8px rgba(239, 241, 0, 0.6);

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

            font-size: 12px;

        }


        .schedule-preview-badge {

            display: inline-flex;

            align-items: center;

            gap: 6px;

            flex: 0 0 auto;

            padding: 6px 9px;

            border: 1px solid #dce7fa;

            border-radius: 5px;

            background: #ffffff;

            color: var(--pita-dark-blue);

            font-size: 11px;

            font-weight: 600;

        }


        .schedule-scroll {

            min-width: 0;

            overflow-x: auto;

            padding: 14px 16px 18px;

        }


        .schedule-table {

            width: 100%;

            min-width: 390px;

            border-collapse: separate;

            border-spacing: 4px;

            table-layout: fixed;

        }


        .schedule-table th {

            padding: 5px 3px;

            color: var(--text-muted);

            font-size: 12px;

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

            height: 39px;

            padding: 2px;

            border-radius: 4px;

            background: #f4f6fa;

        }


        .schedule-block {

            display: flex;

            min-height: 31px;

            align-items: center;

            justify-content: center;

            border-radius: 3px;

            color: var(--pita-dark-blue);

            font-size: 11px;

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

            font-size: 13px;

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

            border-top: 5px solid #EFF100;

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

            font-size: 13px;

            font-weight: 700;

            line-height: 1.4;

        }


        .footer-text {

            color: rgba(255, 255, 255, 0.82);

            font-size: 12px;

            line-height: 1.5;

        }


        .footer-copyright {

            text-align: right;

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

            }


            .institution-logo {

                width: 43px;

                height: 43px;

            }


            .institution-name strong {

                font-size: 13px;

            }


            .institution-name span {

                font-size: 10px;

            }


            .main-navigation {

                gap: 4px;

                padding: 4px;

            }


            .main-navigation a {

                font-size: 12px;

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

                font-size: 12px !important;


                min-height: 44px;

            }


            /* INFORMATION */

            .information-item {

                min-height: 70px;

                padding:
                    10px 5px;

            }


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
                    56px 0;

            }


            .welcome-heading {

                margin-bottom: 30px;

            }


            .welcome-heading h2 {

                font-size: 24px;

            }


            .welcome-heading p {

                font-size: 14px;

            }


            .welcome-highlights {

                grid-template-columns: 1fr;

                gap: 0;

            }


            .welcome-highlights {

                gap: 14px;

            }


            .welcome-highlight {

                min-height: 0;

                padding: 20px 18px;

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

        }


        @media (max-width: 480px) {

            :root {

                --site-header-height: 121px;

            }


            .site-header {

                position: relative;

            }


            .content-section,
            .welcome-section {

                scroll-margin-top: 0;

            }


            .header-inner {

                min-height: 0;

                flex-wrap: wrap;

                gap: 8px;

                padding: 10px 0;

            }

            .institution {

                width: 100%;

                min-width: 0;

                gap: 8px;

            }


            .institution-name {

                min-width: 0;

            }


            .institution-name strong {

                max-width: none;

                font-size: 13px;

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

                font-size: 12px;

            }


            .login-badge {

                padding: 6px 12px;

                font-size: 12px !important;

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


            .hero-light-sweep::before {

                animation: none;

                opacity: 0;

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
            min-height: 18px;
            margin: -8px 20px 8px;
            color: var(--text-muted);
            font-size: 11px;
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

    </style>

</head>


<body>


<!-- =====================================================
     HEADER
====================================================== -->

<header class="site-header">

    <div class="container">

        <div class="header-inner">


            <a
                href="index.php"
                class="institution"
                aria-label="Polytechnic Institute of Tabaco home"
            >

                <img
                    src="assets/img/pita.png"
                    alt="Polytechnic Institute of Tabaco"
                    class="institution-logo"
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


            <nav class="main-navigation" aria-label="Homepage navigation">

                <a href="#home" data-section="home" class="is-active" aria-current="location">
                    Home
                </a>

                <a href="#about" data-section="about">
                    About
                </a>

                <a href="#benefits" data-section="benefits">
                    Benefits
                </a>

                <a
                    href="login.php"
                    class="login-badge"
                >

                    Login

                </a>

            </nav>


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
        <span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span>
    </div>

    <div class="hero-light-sweep" aria-hidden="true"></div>

    <div class="container">

        <div class="hero-inner">

            <div class="hero-content">


                <h1 class="hero-title">

                    Smart Class Scheduling
                    and Conflict Detection System

                </h1>


                <p class="hero-description">

                    A centralized academic scheduling system
                    designed to assist the Polytechnic Institute
                    of Tabaco in organizing class schedules,
                    instructors, classrooms, subjects, and
                    sections while identifying possible
                    scheduling conflicts.

                </p>


                <div class="hero-buttons">

                    <a href="login.php" class="primary-button">

                        <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>

                        Sign in to the system

                    </a>

                    <a href="#about" class="secondary-button">

                        Explore the system

                    </a>

                </div>


            </div>


            <aside class="schedule-preview" aria-label="Illustrative weekly schedule layout">

                <div class="schedule-preview-header">

                    <div>

                        <h2 class="schedule-preview-title">Weekly timetable</h2>

                        <p class="schedule-preview-note">Drag a block, or tap it then a slot, to move · select slots to edit</p>

                    </div>

                    <span class="schedule-preview-badge" aria-label="Sample timetable">
                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                        Sample
                    </span>

                </div>


                <div class="schedule-scroll">

                    <table class="schedule-table" aria-label="Sample weekly timetable">

                        <thead>

                            <tr>

                                <th scope="col">Time</th>

                                <th scope="col">Mon</th>

                                <th scope="col">Tue</th>

                                <th scope="col">Wed</th>

                                <th scope="col">Thu</th>

                                <th scope="col">Fri</th>

                            </tr>

                        </thead>

                        <tbody>

                            <tr>

                                <th scope="row">8:00</th>

                                <td><span class="schedule-block is-class" data-move="down" data-sequence="1">Class</span></td>

                                <td></td>

                                <td></td>

                                <td><span class="schedule-block is-lab" data-move="down" data-sequence="2">Lab</span></td>

                                <td></td>

                            </tr>

                            <tr>

                                <th scope="row">9:00</th>

                                <td></td>

                                <td><span class="schedule-block is-class" data-move="down" data-sequence="3">Class</span></td>

                                <td></td>

                                <td></td>

                                <td><span class="schedule-block is-class" data-move="up" data-sequence="4">Class</span></td>

                            </tr>

                            <tr>

                                <th scope="row">10:00</th>

                                <td></td>

                                <td></td>

                                <td><span class="schedule-block is-lab" data-move="right" data-sequence="5">Lab</span></td>

                                <td><span class="schedule-block is-class" data-move="right" data-sequence="6">Class</span></td>

                                <td></td>

                            </tr>

                            <tr>

                                <th scope="row">11:00</th>

                                <td><span class="schedule-block is-lab" data-move="up" data-sequence="7">Lab</span></td>

                                <td></td>

                                <td><span class="schedule-block is-class" data-move="right" data-sequence="8">Class</span></td>

                                <td></td>

                                <td></td>

                            </tr>

                        </tbody>

                    </table>

                    <p class="schedule-preview-status visually-hidden" id="schedulePreviewStatus" aria-live="polite" aria-atomic="true"></p>

                </div>

            </aside>

        </div>

    </div>

</section>



<!-- =====================================================
     INFORMATION BAR
====================================================== -->

<section class="information-bar">

    <div class="container">

        <div class="row">


            <!-- INFORMATION 1 -->

            <div class="col-md-4">

                <div class="information-item">

                    <i class="bi bi-calendar3"></i>

                    <div>

                        <strong>
                            Academic Scheduling
                        </strong>

                        <span>
                            Organize classes and time schedules
                        </span>

                    </div>

                </div>

            </div>


            <!-- INFORMATION 2 -->

            <div class="col-md-4">

                <div class="information-item">

                    <i class="bi bi-building"></i>

                    <div>

                        <strong>
                            Rooms and Facilities
                        </strong>

                        <span>
                            Manage classrooms and laboratories
                        </span>

                    </div>

                </div>

            </div>


            <!-- INFORMATION 3 -->

            <div class="col-md-4">

                <div class="information-item">

                    <i class="bi bi-shield-check"></i>

                    <div>

                        <strong>
                            Conflict Detection
                        </strong>

                        <span>
                            Identify possible schedule conflicts
                        </span>

                    </div>

                </div>

            </div>


        </div>

    </div>

</section>



<!-- =====================================================
     ABOUT
====================================================== -->

<section
    id="about"
    class="content-section"
>

    <div class="container">


        <div class="section-heading">

            <h2>
                About the System
            </h2>

            <p>

                The system brings schedules and academic resources together in one workspace.
                Administrators can coordinate classes, instructors, rooms, and sections, then
                review conflicts before publishing an approved schedule.

            </p>

        </div>



        <div
            id="about-features"
            class="row g-3"
        >


            <!-- =================================================
                 FEATURE 1
            ================================================== -->

            <div class="col-md-6">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-calendar2-week"></i>

                    </div>

                    <h3>
                        Class Schedules
                    </h3>

                    <p>

                        Build and review schedules that connect subjects, sections, instructors,
                        classrooms, and time slots in one clear view.

                    </p>

                    <ul class="feature-details">
                        <li>Review weekly assignments by section.</li>
                        <li>Keep class and lab times together.</li>
                    </ul>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 2
            ================================================== -->

            <div class="col-md-6">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-exclamation-triangle"></i>

                    </div>

                    <h3>
                        Conflict Detection
                    </h3>

                    <p>

                        Check for overlapping instructors, sections, classrooms, subjects, and
                        time slots before publishing a schedule.

                    </p>

                    <ul class="feature-details">
                        <li>Catch room or instructor double-bookings early.</li>
                        <li>Review availability while drafting.</li>
                    </ul>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 3
            ================================================== -->

            <div class="col-md-6">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-people"></i>

                    </div>

                    <h3>
                        Academic Information
                    </h3>

                    <p>

                        Keep programs, year levels, sections, subjects, instructors, rooms, and
                        student records organized for scheduling.

                    </p>

                    <ul class="feature-details">
                        <li>Reuse linked academic records across schedules.</li>
                    </ul>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 4
            ================================================== -->

            <div class="col-md-6">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-person-workspace"></i>

                    </div>

                    <h3>
                        Instructor Management
                    </h3>

                    <p>

                        Maintain instructor profiles and availability as inputs to schedule
                        generation and assignment.

                    </p>

                    <ul class="feature-details">
                        <li>Match assignments to recorded availability.</li>
                    </ul>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 5
            ================================================== -->

            <div class="col-md-6">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-door-open"></i>

                    </div>

                    <h3>
                        Classroom Management
                    </h3>

                    <p>

                        Manage classrooms and labs with capacity and room requirements so
                        assignments fit the planned class.

                    </p>

                    <ul class="feature-details">
                        <li>Choose spaces that fit each class or lab.</li>
                    </ul>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 6
            ================================================== -->

            <div class="col-md-6">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-clock-history"></i>

                    </div>

                    <h3>
                        Schedule Records
                    </h3>

                    <p>

                        Keep schedule drafts, approved schedules, and activity records
                        together through each scheduling cycle.

                    </p>

                    <ul class="feature-details">
                        <li>Track changes through review and publication.</li>
                    </ul>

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

                <div class="welcome-label">

                    Key System Benefits

                </div>


                <h2>

                    Simplifying Academic Scheduling

                </h2>


                <p>

                    The Polytechnic Institute of Tabaco Smart Class
                    Scheduling and Conflict Detection System provides
                    a centralized platform for organizing academic
                    schedules, managing resources, and identifying
                    potential scheduling conflicts.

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
                            Organized Scheduling
                        </h3>

                        <p>

                            Bring class, lab, section, room, and instructor assignments together in one timetable.

                        </p>

                        <ul class="welcome-details">
                            <li>Review weekly schedules from one place.</li>
                            <li>See where classes and labs are assigned.</li>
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
                            Conflict Detection
                        </h3>

                        <p>

                            Catch overlapping instructor, room, section, subject, and time-slot assignments before publication.

                        </p>

                        <ul class="welcome-details">
                            <li>Check availability while drafting schedules.</li>
                            <li>Resolve collisions before publishing.</li>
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
                            Centralized Management
                        </h3>

                        <p>

                            Keep the academic information that drives scheduling connected in one workflow.

                        </p>

                        <ul class="welcome-details">
                            <li>Link programs, year levels, sections, and subjects.</li>
                            <li>Keep rooms, instructors, and availability together.</li>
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
                    src="assets/img/pita.png"
                    alt="Polytechnic Institute of Tabaco Logo"
                    class="footer-logo"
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

            <div class="footer-text footer-copyright">

                <?= date('Y') ?>

                Polytechnic Institute of Tabaco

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

        const hero = document.querySelector(".hero");

        if (hero) {

            let heroInView = !("IntersectionObserver" in window);

            const syncHeroMotion = () => {

                hero.classList.toggle("is-motion-active", heroInView && !document.hidden);

            };

            if ("IntersectionObserver" in window) {

                const heroObserver = new IntersectionObserver(([entry]) => {

                    heroInView = entry.isIntersecting;

                    syncHeroMotion();

                }, { threshold: 0.01 });

                heroObserver.observe(hero);

            }

            document.addEventListener("visibilitychange", syncHeroMotion);

            syncHeroMotion();

        }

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
        let draggedSlot = null;
        let selectedSlot = null;
        let ignoreNextClick = false;
        let touchMovePending = false;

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

            const sourceKind = source.dataset.kind;
            const targetKind = target.dataset.kind;
            setSlot(source, targetKind, false);
            setSlot(target, sourceKind);
            const action = targetKind === "empty" ? "moved" : "swapped";
            announce(`${sourceKind === "lab" ? "Lab" : "Class"} ${action} from ${describeSlot(source)} to ${describeSlot(target)}.`);
            clearMoveSelection();
            return true;
        };

        const updateDraggable = slot => {
            slot.draggable = slot.dataset.kind !== "empty";
        };

        const updateLabel = slot => {
            const kind = slot.dataset.kind;
            const state = kind === "empty" ? "Empty" : kind === "lab" ? "Lab" : "Class";
            slot.setAttribute("aria-label", `${slot.dataset.day}, ${slot.dataset.time}: ${state}. Activate to change this slot. Drag to move, or hold Alt and use an arrow key.`);
            slot.title = `${slot.dataset.day}, ${slot.dataset.time} · ${state}`;
        };

        const setSlot = (slot, kind, animated = true) => {
            slot.dataset.kind = kind;
            slot.replaceChildren();
            if (kind !== "empty") {
                const block = document.createElement("span");
                block.className = `schedule-block ${kind === "lab" ? "is-lab" : "is-class"}`;
                block.dataset.sequence = slot.dataset.sequence;
                block.dataset.move = slot.dataset.move;
                block.style.setProperty("--slot-delay", `${(Number(slot.dataset.sequence) - 1) * 4}s`);
                block.setAttribute("aria-hidden", "true");
                block.textContent = kind === "lab" ? "Lab" : "Class";
                if (animated) block.classList.add("slot-enter");
                slot.append(block);
            }
            updateDraggable(slot);
            updateLabel(slot);
        };

        const cycleSlot = slot => {
            const nextKind = slot.dataset.kind === "empty" ? "class" : slot.dataset.kind === "class" ? "lab" : "empty";
            setSlot(slot, nextKind);
            const state = nextKind === "empty" ? "cleared" : nextKind === "lab" ? "set to lab" : "set to class";
            announce(`${slot.dataset.day} ${slot.dataset.time} ${state}.`);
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
                slot.dataset.sequence = initialBlock?.dataset.sequence || String((rowIndex * 5 + columnIndex) % 8 + 1);
                slot.dataset.move = initialBlock?.dataset.move || (["down", "right", "up"][(rowIndex + columnIndex) % 3]);
                if (initialBlock) {
                    initialBlock.setAttribute("aria-hidden", "true");
                    slot.append(initialBlock);
                }
                updateDraggable(slot);
                cell.replaceChildren(slot);
                updateLabel(slot);
                const slotIndex = slots.length;
                slot.addEventListener("click", () => {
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
                            announce(`${slot.dataset.kind === "lab" ? "Lab" : "Class"} selected at ${describeSlot(slot)}. Tap another slot to move it.`);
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

    })();
</script>

</body>

</html>


