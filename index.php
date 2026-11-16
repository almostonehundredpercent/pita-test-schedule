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
         LOCAL FONT
    ====================================================== -->

    <style>

        @font-face {
            font-family: "Poppins";
            src: url("assets/fonts/Poppins-Regular.woff2") format("woff2");
            font-weight: 400;
            font-style: normal;
            font-display: swap;
        }

        @font-face {
            font-family: "Poppins";
            src: url("assets/fonts/Poppins-Medium.woff2") format("woff2");
            font-weight: 500;
            font-style: normal;
            font-display: swap;
        }

        @font-face {
            font-family: "Poppins";
            src: url("assets/fonts/Poppins-SemiBold.woff2") format("woff2");
            font-weight: 600;
            font-style: normal;
            font-display: swap;
        }

        @font-face {
            font-family: "Poppins";
            src: url("assets/fonts/Poppins-Bold.woff2") format("woff2");
            font-weight: 700;
            font-style: normal;
            font-display: swap;
        }

    </style>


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

            --text-muted: #667085;

            --border: #e5e7eb;

            --light-blue: #f4f8ff;

        }


        * {

            box-sizing: border-box;

        }


        html {

            scroll-behavior: smooth;

        }


        body {

            margin: 0;

            font-family: "Poppins", sans-serif;

            color: var(--text-dark);

            background: #ffffff;

        }


        /* =====================================================
           HEADER
        ====================================================== */

        .site-header {

            background: #ffffff;

            border-bottom:
                1px solid var(--border);

            position: relative;

            z-index: 100;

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

            font-size: 15px;

            font-weight: 700;

        }


        .institution-name span {

            display: block;

            margin-top: 3px;

            color: #667085;

            font-size: 10px;

            font-weight: 500;

        }


        .main-navigation {

            display: flex;

            align-items: center;

            gap: 28px;

        }


        .main-navigation a {

            color: #475467;

            font-size: 13px;

            font-weight: 500;

            text-decoration: none;

            transition: 0.2s ease;

        }


        .main-navigation a:hover {

            color: #00005B;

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

            border-radius: 5px;

            background: #0750c0;

            color: #ffffff !important;

            font-size: 12px !important;

            font-weight: 600 !important;

            text-decoration: none;

            transition: 0.2s ease;

        }


        .login-badge:hover {

            background: #00005B;

            border-color: #00005B;

            color: #ffffff !important;

        }


        /* =====================================================
           HERO
           BLUE BACKGROUND + IMAGE OVERLAY
        ====================================================== */

        .hero {

            position: relative;

            min-height: 620px;

            display: flex;

            align-items: center;

            background-color: #00005B;

            color: #ffffff;

            border-bottom:
                5px solid #EFF100;

            overflow: hidden;

        }


        /* =====================================================
           HERO BACKGROUND IMAGE
        ====================================================== */

        .hero::before {

            content: "";

            position: absolute;

            inset: 0;

            background-image:
                url("assets/img/");

            background-size: cover;

            background-position: center;

            background-repeat: no-repeat;

            opacity: 0.25;

            z-index: 0;

        }


        /* =====================================================
           BLUE IMAGE OVERLAY
        ====================================================== */

        .hero::after {

            content: "";

            position: absolute;

            inset: 0;

            background: rgba(0, 0, 91, 0.80);

            z-index: 1;

        }


        /* =====================================================
           HERO INNER
        ====================================================== */

        .hero-inner {

            position: relative;

            z-index: 2;

            min-height: 620px;

            display: flex;

            align-items: center;

            justify-content: center;

            text-align: center;

        }


        /* =====================================================
           HERO CONTENT
        ====================================================== */

        .hero-content {

            position: relative;

            z-index: 3;

            width: 100%;

            max-width: 900px;

            margin: 0 auto;

            padding: 70px 20px;

        }


        /* =====================================================
           HERO LABEL
        ====================================================== */

        .hero-label {

            display: inline-block;

            margin-bottom: 17px;

            color: #ffffff;

            font-size: 12px;

            font-weight: 700;

            text-transform: uppercase;

            letter-spacing: 1px;

        }


        /* =====================================================
           HERO TITLE
        ====================================================== */

        .hero-title {

            max-width: 850px;

            margin:
                0 auto 22px;

            color: #EFF100;

            font-size:
                clamp(34px, 5vw, 54px);

            line-height: 1.2;

            font-weight: 700;

        }


        /* =====================================================
           HERO DESCRIPTION
        ====================================================== */

        .hero-description {

            max-width: 720px;

            margin:
                0 auto 30px;

            color:
                rgba(255, 255, 255, 0.94);

            font-size: 14px;

            line-height: 1.8;

        }


        /* =====================================================
           HERO BUTTONS
        ====================================================== */

        .hero-buttons {

            display: flex;

            align-items: center;

            justify-content: center;

            gap: 10px;

            flex-wrap: wrap;

        }


        .primary-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 7px;

            padding:
                11px 21px;

            border:
                1px solid #ffffff;

            border-radius: 5px;

            background: #ffffff;

            color: #00005B;

            font-size: 13px;

            font-weight: 600;

            text-decoration: none;

            transition: 0.2s ease;

        }


        .primary-button:hover {

            background:
                #e8e8ff;

            border-color:
                #e8e8ff;

            color:
                #00005B;

        }


        .secondary-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 7px;

            padding:
                10px 20px;

            border:
                1px solid
                rgba(255, 255, 255, 0.80);

            border-radius: 5px;

            background:
                rgba(255, 255, 255, 0.08);

            color: #ffffff;

            font-size: 13px;

            font-weight: 600;

            text-decoration: none;

            transition: 0.2s ease;

        }


        .secondary-button:hover {

            border-color:
                #ffffff;

            background:
                #ffffff;

            color:
                #0000F7;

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

            min-height: 82px;

            display: flex;

            align-items: center;

            gap: 13px;

            padding:
                15px 20px;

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

            font-size: 12px;

            font-weight: 700;

        }


        .information-item span {

            display: block;

            margin-top: 3px;

            color: #ffffff;

            font-size: 10px;

        }


        /* =====================================================
           ABOUT / FEATURES
        ====================================================== */

        .content-section {

            padding:
                70px 0;

        }


        .section-heading {

            margin-bottom: 40px;

            text-align: center;

        }


        .section-heading h2 {

            margin-bottom: 10px;

            color: #00005B;

            font-size: 28px;

            font-weight: 700;

        }


        .section-heading p {

            max-width: 650px;

            margin:
                0 auto;

            color: #667085;

            font-size: 13px;

            line-height: 1.7;

        }


        .feature {

            height: 100%;

            padding: 25px;

            border:
                1px solid var(--border);

            background: #ffffff;

        }


        .feature-icon {

            width: 45px;

            height: 45px;

            display: flex;

            align-items: center;

            justify-content: center;

            margin-bottom: 17px;

            border-radius: 5px;

            background: #edf4ff;

            color: var(--pita-blue);

            font-size: 20px;

        }


        .feature h3 {

            margin-bottom: 9px;

            color: #00005B;

            font-size: 15px;

            font-weight: 700;

        }


        .feature p {

            margin: 0;

            color: #667085;

            font-size: 11px;

            line-height: 1.8;

        }


        /* =====================================================
           WELCOME / HIGHLIGHTS
        ====================================================== */

        .welcome-section {

            padding:
                65px 0;

            background: #00005B;

            border-top:
                1px solid var(--border);

            border-bottom:
                1px solid var(--border);

        }


        .welcome-box {

            max-width: 1050px;

            margin:
                0 auto;

        }


        .welcome-heading {

            max-width: 760px;

            margin:
                0 auto 42px;

            text-align: center;

        }


        .welcome-label {

            margin-bottom: 9px;

            color: #ffffff;

            font-size: 11px;

            font-weight: 700;

            text-transform: uppercase;

            letter-spacing: 0.8px;

        }


        .welcome-heading h2 {

            margin:
                0 0 12px;

            color: #EFF100;

            font-size: 28px;

            font-weight: 700;

            line-height: 1.3;

        }


        .welcome-heading p {

            margin: 0;

            color: #ffffff;

            font-size: 13px;

            line-height: 1.8;

        }


        .welcome-highlights {

            display: grid;

            grid-template-columns:
                repeat(3, 1fr);

            gap: 25px;

        }


        .welcome-highlight {

            display: flex;

            align-items: flex-start;

            gap: 15px;

            padding: 22px;

            background: #00005B;

        }


        .welcome-icon {

            flex-shrink: 0;

            width: 44px;

            height: 44px;

            display: flex;

            align-items: center;

            justify-content: center;

            border-radius: 5px;

            color: #ffffff;

            font-size: 19px;

        }


        .welcome-highlight h3 {

            margin:
                1px 0 7px;

            color: #ffffff;

            font-size: 14px;

            font-weight: 700;

        }


        .welcome-highlight p {

            margin: 0;

            color: #ffffff;

            font-size: 11px;

            line-height: 1.7;

        }


        /* =====================================================
           STUDENT REGISTER BUTTON
        ====================================================== */

        .hero-buttons {

            display: flex;

            align-items: center;

            justify-content: center;

            margin-top: 25px;

        }


        .student-register-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 8px;

            padding: 11px 20px;

            border: 1px solid #ffffff;

            border-radius: 5px;

            background: #ffffff;

            color: #00005B;

            font-size: 13px;

            font-weight: 600;

            text-decoration: none;

            transition: 0.2s ease;

        }


        .student-register-button:hover {

            background: #0750c0;

            border-color: #0750c0;

            color: #ffffff;

        }


        /* =====================================================
           FOOTER
        ====================================================== */

        .site-footer {

            padding:
                22px 0;

            background: #ffffff;

            border-top:
                1px solid var(--border);

        }


        .footer-inner {

            min-height: 60px;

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

            color: #00005B;

            font-size: 12px;

            font-weight: 700;

            line-height: 1.4;

        }


        .footer-text {

            color: #98a2b3;

            font-size: 10px;

            line-height: 1.5;

        }


        .footer-copyright {

            text-align: right;

        }


        /* =====================================================
           MOBILE
        ====================================================== */

        @media (max-width: 767px) {


            .header-inner {

                min-height: 70px;

            }


            .institution-logo {

                width: 43px;

                height: 43px;

            }


            .institution-name strong {

                font-size: 12px;

            }


            .institution-name span {

                font-size: 8px;

            }


            .main-navigation {

                gap: 8px;

            }


            .main-navigation a {

                font-size: 11px;

            }


            /* HERO */

            .hero {

                min-height: 620px;

            }


            .hero::before {

                background-position: center;

                opacity: 0.20;

            }


            .hero::after {

                background:
                    rgba(0, 0, 91, 0.84);

            }


            .hero-inner {

                min-height: 620px;

            }


            .hero-content {

                padding:
                    50px 15px;

            }


            .hero-label {

                font-size: 10px;

                letter-spacing: 0.8px;

            }


            .hero-title {

                font-size: 31px;

            }


            .hero-description {

                font-size: 12px;

                line-height: 1.75;

            }


            .hero-buttons {

                justify-content: center;

            }


            /* LOGIN */

            .login-badge {

                display: inline-flex !important;

                align-items: center;

                justify-content: center;

                gap: 6px;

                padding: 7px 14px;

                border: 1px solid #0750c0;

                border-radius: 5px;

                background: #0750c0;

                color: #ffffff !important;

                font-size: 12px !important;

                font-weight: 600 !important;

                text-decoration: none;

                transition: 0.2s ease;

            }


            .login-badge:hover {

                background: #00005B;

                border-color: #00005B;

                color: #ffffff !important;

            }


            /* INFORMATION */

            .information-item {

                min-height: 65px;

                padding:
                    10px 5px;

            }


            /* CONTENT */

            .content-section {

                padding:
                    55px 0;

            }


            .section-heading h2 {

                font-size: 24px;

            }


            /* WELCOME */

            .welcome-section {

                padding:
                    55px 0;

            }


            .welcome-heading {

                margin-bottom: 30px;

            }


            .welcome-heading h2 {

                font-size: 24px;

            }


            .welcome-heading p {

                font-size: 12px;

            }


            .welcome-highlights {

                grid-template-columns: 1fr;

                gap: 15px;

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
                        100 Panal, Tabaco City, Albay
                    </span>

                </div>

            </a>


            <nav class="main-navigation">

                <a href="#about">
                    About
                </a>

                <a href="#benefits">
                    Benefits
                </a>

                <a
                    href="login.php"
                    class="login-badge"
                >

                    <i class="bi bi-box-arrow-in-right"></i>

                    Login

                </a>

            </nav>


        </div>

    </div>

</header>



<!-- =====================================================
     HERO
====================================================== -->

<section class="hero">

    <div class="container">

        <div class="hero-inner">

            <div class="hero-content">


                <div class="hero-label">

                    Polytechnic Institute of Tabaco

                </div>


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


            </div>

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

                The Smart Class Scheduling and Conflict Detection
                System provides a centralized platform for managing
                academic scheduling activities at the
                Polytechnic Institute of Tabaco.

            </p>

        </div>



        <div
            id="about-features"
            class="row g-4"
        >


            <!-- =================================================
                 FEATURE 1
            ================================================== -->

            <div class="col-md-6 col-lg-4">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-calendar2-week"></i>

                    </div>

                    <h3>
                        Class Schedules
                    </h3>

                    <p>

                        Manage subjects, sections, instructors,
                        classrooms, and assigned time slots through
                        a centralized scheduling system.

                    </p>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 2
            ================================================== -->

            <div class="col-md-6 col-lg-4">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-exclamation-triangle"></i>

                    </div>

                    <h3>
                        Conflict Detection
                    </h3>

                    <p>

                        Identify overlapping schedules involving
                        instructors, sections, classrooms, and
                        other scheduling requirements.

                    </p>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 3
            ================================================== -->

            <div class="col-md-6 col-lg-4">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-people"></i>

                    </div>

                    <h3>
                        Academic Information
                    </h3>

                    <p>

                        Maintain programs, year levels, sections,
                        subjects, instructors, rooms, and student
                        academic information.

                    </p>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 4
            ================================================== -->

            <div class="col-md-6 col-lg-4">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-person-workspace"></i>

                    </div>

                    <h3>
                        Instructor Management
                    </h3>

                    <p>

                        Manage instructor information and availability
                        as part of the academic scheduling process.

                    </p>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 5
            ================================================== -->

            <div class="col-md-6 col-lg-4">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-door-open"></i>

                    </div>

                    <h3>
                        Classroom Management
                    </h3>

                    <p>

                        Record classrooms and laboratories together
                        with their capacity and room requirements.

                    </p>

                </div>

            </div>



            <!-- =================================================
                 FEATURE 6
            ================================================== -->

            <div class="col-md-6 col-lg-4">

                <div class="feature">

                    <div class="feature-icon">

                        <i class="bi bi-clock-history"></i>

                    </div>

                    <h3>
                        Schedule Records
                    </h3>

                    <p>

                        Maintain scheduling records and activity
                        information throughout the academic scheduling
                        process.

                    </p>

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

                            Organize class schedules, subjects, sections,
                            instructors, classrooms, and time slots
                            in one centralized platform.

                        </p>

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

                            Identify potential conflicts involving
                            instructors, classrooms, sections, subjects,
                            and assigned time periods.

                        </p>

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

                            Keep academic scheduling information organized
                            in one system for administrators, instructors,
                            and students.

                        </p>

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


</body>

</html>

