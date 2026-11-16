<?php

session_start();

// =====================================================
// AUTHENTICATION CHECK
// =====================================================

if (!isset($_SESSION['user_id'])) {

    header('Location: ../login.php');

    exit;
}


// =====================================================
// LOGGED-IN USER INFORMATION
// =====================================================

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';

$username = $_SESSION['username'] ?? '';

$role = $_SESSION['role'] ?? '';


// =====================================================
// DISPLAY ROLE
// =====================================================

switch ($role) {
    case 'SCHEDULING_ADMIN':
        $roleDisplay = 'Scheduling Administrator';
        break;

    default:
        $roleDisplay = $role;
        break;
}


// =====================================================
// FIRST NAME
// =====================================================

$nameParts = preg_split('/\s+/', trim($fullname));

$firstName = $nameParts[0] ?? $fullname;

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
        Dashboard - Smart Class Scheduling System
    </title>


    <meta
        name="description"
        content="Smart Class Scheduling System for Polytechnic Institute of Tabaco"
    >

    <meta
        name="keywords"
        content="class scheduling, Polytechnic Institute of Tabaco, scheduling system"
    >


    <!-- =====================================================
         FAVICONS
    ====================================================== -->

    <link
        href="../assets/img/pita.ico"
        rel="icon"
    >

    <link
        href="../assets/img/pita.png"
        rel="apple-touch-icon"
    >


    <!-- =====================================================
         GOOGLE FONTS
    ====================================================== -->

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
        rel="stylesheet"
    >


    <!-- =====================================================
         VENDOR CSS
    ====================================================== -->

    <link
        href="../assets/vendor/bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/bootstrap-icons/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/boxicons/css/boxicons.min.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/quill/quill.snow.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/quill/quill.bubble.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/remixicon/remixicon.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/simple-datatables/style.css"
        rel="stylesheet"
    >


    <!-- =====================================================
         NICEADMIN CSS
    ====================================================== -->

    <link
        href="../assets/css/style.css"
        rel="stylesheet"
    >


    <!-- =====================================================
         CUSTOM DASHBOARD DESIGN
    ====================================================== -->

    <style>

        /* =================================================
           GLOBAL
        ================================================= */

        body {

            background: #f6f9ff;

        }


        .main {

            padding-top: 90px;

        }


        .pagetitle h1 {

            font-weight: 700;

            color: #012970;

        }


        /* =================================================
           HEADER
        ================================================= */

        .header {

            box-shadow:
                0 2px 12px
                rgba(1, 41, 112, 0.08);

        }


        .header .logo img {

            max-height: 38px;

            margin-right: 8px;

        }


        .header .logo span {

            font-size: 18px;

            font-weight: 700;

            color: #012970;

        }



        .sidebar {

            box-shadow:
                0 0 20px
                rgba(1, 41, 112, 0.05);

        }


        .sidebar-nav .nav-link {

            margin: 5px 10px;

            border-radius: 8px;

            font-weight: 600;

        }


        .sidebar-nav .nav-link i {

            font-size: 18px;

        }


        /* =================================================
           WELCOME CARD
        ================================================= */

        .welcome-card {

            border: 0;

            border-radius: 14px;

            overflow: hidden;

            background:
                linear-gradient(
                    135deg,
                    #012970 0%,
                    #0d6efd 100%
                );

            color: #fff;

            box-shadow:
                0 6px 20px
                rgba(1, 41, 112, 0.12);

        }


        .welcome-card .card-body {

            padding: 30px;

        }


        .welcome-title {

            font-size: 25px;

            font-weight: 700;

            margin-bottom: 8px;

            color: #fff;

        }


        .welcome-subtitle {

            margin: 0;

            color:
                rgba(255, 255, 255, 0.85);

            font-size: 14px;

        }


        .welcome-icon {

            width: 70px;

            height: 70px;

            border-radius: 50%;

            background:
                rgba(255, 255, 255, 0.15);

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 32px;

            color: #fff;

        }


        /* =================================================
           DASHBOARD STAT CARDS
        ================================================= */

        .dashboard-card {

            border: 0;

            border-radius: 14px;

            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);

            transition:
                all 0.2s ease;

            height: 100%;

        }


        .dashboard-card:hover {

            transform:
                translateY(-3px);

            box-shadow:
                0 8px 24px
                rgba(1, 41, 112, 0.10);

        }


        .dashboard-card .card-body {

            padding: 22px;

        }


        .dashboard-card .card-title {

            padding: 0;

            margin:
                0 0 18px 0;

            font-size: 14px;

            font-weight: 600;

            color: #6c757d;

        }


        .stat-icon {

            width: 52px;

            height: 52px;

            border-radius: 12px;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 23px;

            flex-shrink: 0;

        }


        .stat-icon.blue {

            background: #eaf2ff;

            color: #0d6efd;

        }


        .stat-icon.yellow {

            background: #fff7df;

            color: #f6b900;

        }


        .stat-icon.green {

            background: #e9f8f0;

            color: #198754;

        }


        .stat-icon.purple {

            background: #f3eaff;

            color: #6f42c1;

        }


        .stat-number {

            font-size: 27px;

            font-weight: 700;

            color: #012970;

            margin: 0;

            line-height: 1;

        }


        .stat-label {

            font-size: 12px;

            color: #899bbd;

            margin-top: 6px;

            display: block;

        }


        /* =================================================
           SECTION CARDS
        ================================================= */

        .section-card {

            border: 0;

            border-radius: 14px;

            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);

            height: 100%;

        }


        .section-card .card-body {

            padding: 24px;

        }


        .section-title {

            font-size: 16px;

            font-weight: 700;

            color: #012970;

            margin-bottom: 20px;

        }


        /* =================================================
           QUICK ACTIONS
        ================================================= */

        .quick-action {

            min-height: 58px;

            border-radius: 10px;

            font-weight: 600;

            display: flex;

            align-items: center;

            justify-content: center;

            gap: 8px;

            transition:
                all 0.2s ease;

        }


        .quick-action i {

            font-size: 20px;

        }


        .quick-action:hover {

            transform:
                translateY(-2px);

        }


        /* =================================================
           WORKFLOW
        ================================================= */

        .workflow-item {

            height: 100%;

            padding: 20px 12px;

            border:
                1px solid #e7edf5;

            border-radius: 12px;

            background: #fff;

            transition:
                all 0.2s ease;

        }


        .workflow-item:hover {

            border-color: #c9d9f5;

            box-shadow:
                0 4px 15px
                rgba(1, 41, 112, 0.06);

            transform:
                translateY(-2px);

        }


        .workflow-icon {

            width: 50px;

            height: 50px;

            border-radius: 50%;

            display: flex;

            align-items: center;

            justify-content: center;

            margin:
                0 auto 12px;

            font-size: 22px;

        }


        .workflow-icon.blue {

            background: #eaf2ff;

            color: #0d6efd;

        }


        .workflow-icon.yellow {

            background: #fff7df;

            color: #f6b900;

        }


        .workflow-icon.info {

            background: #e6f7fb;

            color: #0dcaf0;

        }


        .workflow-icon.green {

            background: #e9f8f0;

            color: #198754;

        }


        .workflow-title {

            font-size: 14px;

            font-weight: 700;

            color: #012970;

            margin-bottom: 5px;

        }


        .workflow-description {

            font-size: 12px;

            color: #899bbd;

        }


        /* =================================================
           ACCOUNT
        ================================================= */

        .account-profile {

            display: flex;

            align-items: center;

            gap: 15px;

        }


        .account-profile img {

            width: 62px;

            height: 62px;

            object-fit: cover;

        }


        .account-name {

            font-size: 15px;

            font-weight: 700;

            color: #012970;

            margin-bottom: 3px;

        }


        .account-role {

            font-size: 12px;

            color: #6c757d;

        }


        .account-username {

            font-size: 12px;

            color: #899bbd;

        }


        .account-actions {

            margin-top: 22px;

        }


        /* =================================================
           PROFILE DROPDOWN
        ================================================= */

        .profile-name {

            max-width: 180px;

            overflow: hidden;

            text-overflow: ellipsis;

            white-space: nowrap;

        }


        /* =================================================
           FOOTER
        ================================================= */

        .footer {

            margin-top: 30px;

        }


        /* =================================================
           RESPONSIVE
        ================================================= */

        @media (max-width: 767px) {

            .main {

                padding-top: 80px;

            }


            .welcome-card .card-body {

                padding: 22px;

            }


            .welcome-title {

                font-size: 21px;

            }


            .welcome-icon {

                width: 55px;

                height: 55px;

                font-size: 25px;

            }


            .quick-action {

                min-height: 52px;

            }


            .workflow-item {

                margin-bottom: 10px;

            }

        }

    </style>

</head>


<body>


<!-- =====================================================
     HEADER
====================================================== -->

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
>


    <!-- =================================================
         LOGO
    ================================================== -->

    <div
        class="d-flex align-items-center justify-content-between"
    >

        <a
            href="dashboard.php"
            class="logo d-flex align-items-center"
        >

            <img
                src="../assets/img/pita.png"
                alt="Polytechnic Institute of Tabaco Logo"
            >

            <span class="d-none d-lg-block">

                PITA - Smart Scheduler

            </span>

        </a>


        <i
            class="bi bi-list toggle-sidebar-btn"
        ></i>

    </div>


</header>




<?php

include __DIR__ . '/includes/sidebar.php';

?>



<!-- =====================================================
     MAIN
====================================================== -->

<main
    id="main"
    class="main"
>


    <!-- =================================================
         PAGE TITLE
    ================================================== -->

    <div class="pagetitle">

        <h1>

            Dashboard

        </h1>


        <nav>

            <ol class="breadcrumb">

                <li class="breadcrumb-item">

                    <a href="dashboard.php">

                        Home

                    </a>

                </li>


                <li class="breadcrumb-item active">

                    Dashboard

                </li>

            </ol>

        </nav>

    </div>



    <!-- =================================================
         DASHBOARD
    ================================================== -->

    <section class="section dashboard">


        <!-- =================================================
             WELCOME
        ================================================== -->

        <div class="row">

            <div class="col-12">

                <div class="card welcome-card">

                    <div class="card-body">

                        <div
                            class="d-flex align-items-center justify-content-between"
                        >

                            <div>

                                <h2 class="welcome-title">

                                    Welcome,

                                    <?= htmlspecialchars($firstName) ?>!

                                </h2>


                                <p class="welcome-subtitle">

                                    Polytechnic Institute
                                    of Tabaco Smart Class Scheduling System.

                                </p>

                            </div>



                            <div
                                class="welcome-icon d-none d-sm-flex"
                            >

                                <i class="bi bi-calendar2-week"></i>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>


       

    </section>

</main>



<!-- =====================================================
     FOOTER
====================================================== -->

<footer
    id="footer"
    class="footer"
>

    <div class="copyright">

        <strong>

            <span>

                Smart Class Scheduling and
                Conflict Detection System

            </span>

        </strong>

    </div>


    <div class="credits">

        Polytechnic Institute of Tabaco

    </div>

</footer>



<!-- =====================================================
     BACK TO TOP
====================================================== -->

<a
    href="#"
    class="back-to-top d-flex align-items-center justify-content-center"
>

    <i class="bi bi-arrow-up-short"></i>

</a>



<!-- =====================================================
     VENDOR JS
====================================================== -->

<script src="../assets/vendor/apexcharts/apexcharts.min.js"></script>

<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/chart.js/chart.umd.js"></script>

<script src="../assets/vendor/echarts/echarts.min.js"></script>

<script src="../assets/vendor/quill/quill.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../assets/vendor/tinymce/tinymce.min.js"></script>

<script src="../assets/vendor/php-email-form/validate.js"></script>



<!-- =====================================================
     NICEADMIN MAIN JS
====================================================== -->

<script src="../assets/js/main.js"></script>

</body>

</html>